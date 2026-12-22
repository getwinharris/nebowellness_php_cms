<?php
declare(strict_types=1);

header('Content-Type: application/json');
$publicRead = str_starts_with((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/api/v1/public/');
$allowedOrigin = rtrim((string)(getenv('APP_URL') ?: ''), '/');
if ($allowedOrigin !== '') {
    header('Access-Control-Allow-Origin: ' . $allowedOrigin);
    header('Access-Control-Allow-Methods: ' . ($publicRead ? 'GET, HEAD, OPTIONS' : 'GET, POST, OPTIONS'));
    header('Access-Control-Allow-Headers: Content-Type');
    header('Vary: Origin');
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($publicRead && !in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, OPTIONS');
    echo json_encode(['error'=>'Read-only operation']);
    exit;
}

try {
    require __DIR__ . '/../app/bootstrap.php';
} catch (\Throwable $e) {
    error_log('[api-bootstrap-failed] ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['error' => 'Service temporarily unavailable']);
    exit;
}

$routes = require __DIR__ . '/../app/routes.php';
$method = $publicRead && $_SERVER['REQUEST_METHOD']==='HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = rtrim((string)$uri, '/') ?: '/';

$matched = false;
foreach ($routes as $route) {
    if ($route['method'] !== $method) continue;
    $matches = \App\Router::matchPath($route['path'], $path);
    if ($matches === null) continue;
    [$class, $action] = explode('@', $route['controller']);
    $fqcn = 'App\\Controllers\\' . $class;
    try {
        $controller = new $fqcn();
        $controller->{$action}(...$matches);
    } catch (\Throwable $e) {
        error_log('[api-request-failed] ' . $e->getMessage());
        http_response_code(503);
        echo json_encode(['error' => 'Service temporarily unavailable']);
    }
    $matched = true;
    break;
}

if (!$matched) {
    http_response_code(404);
    echo json_encode(['error' => 'Not found']);
}
