<?php
$text = ['schema' => ['type' => 'string']];
$profile=(new \App\Services\SiteProfileService())->published();
header('Cache-Control: no-store');
try {
    if ($profile['mode']==='unavailable') throw new \RuntimeException('Site information unavailable.');
    $reads=\App\Services\PublicDiscoveryService::readOperations();
} catch (\Throwable) {
    http_response_code(503);
    echo json_encode(['error'=>'Public information temporarily unavailable']);
    return;
}
echo json_encode([
    'openapi' => '3.1.0',
    'info' => ['title' => $profile['name'].' public discovery', 'version' => '1.1.0'],
    'servers' => [['url' => \App\Services\SeoService::publicUrl('/')]],
    'externalDocs' => ['description' => 'Guide for AI assistants', 'url' => \App\Services\SeoService::publicUrl('/ai-assistants')],
    'paths' => [
        '/' => ['get' => [
            'operationId' => 'getClinicOverview',
            'summary' => 'Read the site overview and links to available public services',
            'responses' => ['200' => ['description' => 'HTML by default. Request text/markdown with the Accept header for Markdown.', 'content' => ['text/markdown' => $text, 'text/html' => $text]]],
        ]],
        '/llms.txt' => ['get' => [
            'operationId' => 'getPublicDirectory',
            'summary' => 'Find public services, pages and assistant guidance',
            'responses' => ['200' => ['description' => 'Plain-text directory', 'content' => ['text/plain' => $text]], '503' => ['description' => 'Public information unavailable']],
        ]],
        '/ai-assistants.txt' => ['get' => [
            'operationId' => 'getAssistantInstructions',
            'summary' => 'Read discovery, authentication and action limits',
            'responses' => ['200' => ['description' => 'Plain-text guide', 'content' => ['text/plain' => $text]], '503' => ['description' => 'Guide unavailable']],
        ]],
        '/sitemap.xml' => ['get' => [
            'operationId' => 'getPublicSitemap',
            'summary' => 'Find published pages and enabled services',
            'responses' => ['200' => ['description' => 'XML sitemap', 'content' => ['application/xml' => $text]], '503' => ['description' => 'Temporary error reading public content']],
        ]],
    ] + $reads,
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
