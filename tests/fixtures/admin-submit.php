<?php
declare(strict_types=1);

use App\Services\{BrandAssetService, SiteProfileService};

if (PHP_SAPI !== 'cli' || getenv('BAPX_TEST_MODE') !== '1') exit(2);
$view = $argv[1] ?? '';
if (!in_array($view, ['site-profile', 'appearance', 'cms-pages', '_cashfree'], true)) exit(2);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/admin/' . $view;
$_SERVER['HTTP_HOST'] = 'fixture.test';
require __DIR__ . '/../../app/bootstrap.php';
$_SESSION['csrf_token'] = 'fixture-csrf';
$_SESSION['user'] = ['role' => 'admin', 'email' => 'fixture@example.test'];

$publishedProfile = array_replace(array_fill_keys(array_keys(SiteProfileService::FIELDS), ''), [
    'name' => 'Studio', 'short_name' => 'Studio', 'admin_name' => 'Studio admin', 'organization_type' => 'Organization',
]);
$draft = array_replace($publishedProfile, ['name' => 'New studio']);
if ($view === 'cms-pages') {
    $schemaReady = true;
    $pageError = '';
    $pages = [];
    $draft = ['title' => 'Example', 'description' => '', 'sections' => [[
        'id' => 'example', 'type' => 'hero', 'visible' => true,
        'content' => ['heading' => 'Welcome', 'body' => 'Example'],
    ]]];
}
$editor = ['revision' => 'fixture-revision', 'values' => $draft,
    'state' => ['id' => 'example', 'draft' => $draft, 'published' => null, 'can_restore' => true]];
$appearance_revision = 'fixture-revision';
extract(BrandAssetService::effectivePalette([]));
$secrets = ['cashfree_revision' => 'fixture-revision'];
$viewFile = app_path('views/admin/' . $view . '.php');
require app_path('views/layouts/admin.php');
