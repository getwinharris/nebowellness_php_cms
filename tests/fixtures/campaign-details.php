<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('BAPX_TEST_MODE') !== '1') exit(2);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/admin/campaigns';
$_SERVER['HTTP_HOST'] = 'fixture.test';
require __DIR__ . '/../../app/bootstrap.php';
$_SESSION['csrf_token'] = 'fixture-csrf';
$_SESSION['user'] = ['role'=>'admin', 'email'=>'fixture@example.test'];
$collection = 'campaign_pages';
$title = $pageTitle = 'Campaign Pages';
$fields = (new App\Services\SchemaService())->adminFields($collection, []);
$items = [
    [
        'id'=>'sample', 'slug'=>'sample', 'title'=>'Sample', 'status'=>'draft', 'body'=>'Original **body**',
        'payment_enabled'=>true, 'payment_fee_paise'=>15000,
        'form_fields'=>[['key'=>'goal','type'=>'text','label'=>'Goal','required'=>false,'options'=>[]]],
        'detail_sections'=>[[
            'id'=>'1234567890abcdef', 'type'=>'rich_text', 'visible'=>true,
            'content'=>['heading'=>'Existing heading','body'=>'Stored paragraph'],
        ]],
    ],
    ['id'=>'legacy', 'slug'=>'legacy', 'title'=>'Legacy', 'status'=>'published', 'body'=>'Legacy text'],
];
$viewFile = app_path('views/admin/resource.php');
require app_path('views/layouts/admin.php');
