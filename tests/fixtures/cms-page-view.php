<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli'||getenv('BAPX_TEST_MODE')!=='1') exit(2);
$path=$argv[1]??'';
if(!in_array($path,['/admin/pages','/pages/fixture','/campaigns/first-coaching'],true))exit(2);
$_SERVER['REQUEST_METHOD']='GET';$_SERVER['REQUEST_URI']=$path;$_SERVER['HTTP_HOST']='cms-fixture.test';
require __DIR__.'/../../app/bootstrap.php';
$_SESSION['csrf_token']='fixture-token';
$service=App\Services\CmsPageService::class;
$r=$service::newRecord('fixture','Reusable page fixture');
$r=$service::transition($r,'add:hero',$r['draft']);
$d=$r['draft'];$d['sections'][0]['content']=['heading'=>'Visible hero','body'=>'Initial public body'];
$r=$service::transition($r,'add:faq',$d);$d=$r['draft'];$d['sections'][1]['content']=['heading'=>'Fixture question','body'=>'**Fixture answer**'];
foreach (['team'=>'Team fixture','programmes'=>'Programmes fixture','fee_table'=>'Fees fixture'] as $type=>$heading) {
    $r=$service::transition($r,'add:'.$type,$d);$d=$r['draft'];
    $d['sections'][count($d['sections'])-1]['content']=['heading'=>$heading,'body'=>'Live source introduction','display_limit'=>'2'];
}
$r=$service::transition($r,'save',$d);$r=$service::transition($r,'publish');
$d=$service::editDocument($r);$d['sections'][0]['content']['body']='Private draft body';
$r=$service::transition($r,'save',$d);
$pageTitle='Reusable page fixture';$metaDescription='';$metaRobots='noindex';$seo=[];
$withForms=str_starts_with($argv[2]??'', 'forms');
$booking=($argv[2]??'')==='forms-booking';
if ($booking) {
    (new ReflectionProperty(App\Services\SettingsService::class,'cache'))->setValue(null,[
        'booking_schedule'=>['enabled'=>true]+App\Services\BookingSchedule::fromSettings([]),
        'consultation_fees'=>[['id'=>'intro','badge'=>'','display_order'=>0,'payment_enabled'=>false,'inclusions'=>['Review'],'title'=>'Initial visit','description'=>'Initial visit','currency'=>'INR',
            'amount_minor'=>100000,'min_minutes'=>75,'max_minutes'=>75,'status'=>'published','bookable'=>true]],
    ]);
}
if ($withForms) {
    $first=['id'=>'first','slug'=>'first-coaching','status'=>'published','title'=>'Individual coaching',
        'form_phone'=>'hidden','form_message'=>'optional','form_require_otp'=>true,
        'form_fields'=>[['key'=>'time','type'=>'select','required'=>true,'label'=>'Preferred time','options'=>['Morning','Afternoon']]],
        'payment_enabled'=>true,'payment_fee_paise'=>123405];
    $second=array_replace($first,['id'=>'second','slug'=>'another-service','title'=>'Creative business mentoring',
        'form_fields'=>[['key'=>'agree','type'=>'checkbox','label'=>'Contact me','required'=>true]], 'payment_enabled'=>false]);
    $pageForms=App\Services\CampaignPageService::indexForms([$first,$second]);
    if ($argv[2]==='forms-missing') unset($pageForms['second']);
    if ($argv[2]==='forms-unavailable') $pageForms=null;
    $_SESSION['campaign_form']=['slug'=>'first-coaching','values'=>['name'=>'Never expose private values']];
    $r=$service::newRecord('fixture','Visit us');
    foreach (['first','second','hidden'] as $i=>$id) {
        $r=$service::transition($r,'add:enquiry_form',$r['draft']);
        $r['draft']['sections'][$i]['content']=['campaign_id'=>$id];
        $r['draft']['sections'][$i]['visible']=$i<2;
    }
    $r=$service::transition($r,'publish');
}
if ($path==='/campaigns/first-coaching') {
    if (!$withForms) exit(2);
    $campaign=$first + ['form_intro'=>str_repeat('word',55),'form_button'=>str_repeat('send',20)];
    $campaign['form_fields'][0]['options'][]=str_repeat('choice',13);
    unset($_SESSION['campaign_form']);
    $view='public/campaign';
    $viewFile=app_path('views/public/campaign.php');
    require app_path('views/layouts/app.php');
    exit;
}
if($path==='/admin/pages'){
    $_SESSION['user']=['role'=>'admin','email'=>'fixture@example.test'];
    $pages=[['slug'=>'fixture','title'=>$service::editDocument($r)['title'],'published'=>true,'draft'=>true]];
    $editor=['state'=>$r,'revision'=>App\Services\ResourceService::revision($r)];$pageError='';$schemaReady=true;
    if (!$withForms && isset($argv[2])) {
        foreach (['A garden','Second description'] as $alt) {
            $s=App\Services\CmsSectionRegistry::fresh('image_text');
            $s['content']['image_alt']=$alt;
            $editor['state']['draft']['sections'][]=$s;
        }
        $pageImages=(new App\Services\MediaService())->pageImages();
        if ($argv[2]==='offline') $pageImages=null;
        if ($argv[2]==='empty') $pageImages=[];
        if ($argv[2]==='gallery') {
            $pageImages['/assets/images/blog/fixture-cover.webp']='fixture-cover.webp';
            for ($i=0;$i<16;$i++) $pageImages['/assets/images/blog/test-'.$i.'.webp']=str_repeat('Landscape',6).'-'.$i.'.webp';
        }
    }
    $viewFile=app_path('views/admin/cms-pages.php');require app_path('views/layouts/admin.php');
}else{
    $document=$service::publishedDocument($r);$viewFile=app_path('views/public/cms-page.php');require app_path('views/layouts/app.php');
}
if ($withForms && (!isset($_SESSION['campaign_form']) || (($booking || $path==='/admin/pages') && !empty($_SESSION['campaign_tokens'])))) {
    throw new RuntimeException('Preview changed session state or an embed consumed form answers');
}
