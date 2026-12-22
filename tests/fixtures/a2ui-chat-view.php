<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli'||getenv('BAPX_TEST_MODE')!=='1') exit(2);
$surface=$argv[1]??'';
if (!in_array($surface,['support','admin'],true)) exit(2);
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']=$surface==='admin'?'/admin/agent':'/support';
$_SERVER['HTTP_HOST']='nebo-fixture.test';
require __DIR__.'/../../app/bootstrap.php';
$_SESSION['csrf_token']='fixture-token';
if (isset($argv[2])) {
    $settings=['id'=>'app_settings','module_campaigns'=>$argv[2]==='off'?'0':'1','module_blog'=>'1'];
    (new ReflectionProperty(App\Services\SettingsService::class,'cache'))->setValue(null,$settings);
    if ($surface==='support' && $argv[2]==='customer') {
        $_SESSION['user']=['role'=>'customer','sub'=>'sample','email'=>'customer@example.test'];
    }
}
if ($surface==='admin') $_SESSION['user']=['role'=>'admin','email'=>'fixture@example.test'];
(new App\Router(require app_path('app/routes.php')))->dispatch('GET',$_SERVER['REQUEST_URI']);
