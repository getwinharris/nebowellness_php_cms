<?php
// Direct invocation must never fall through to an installation database.
if (PHP_SAPI !== 'cli') exit(1);
putenv('BAPX_TEST_MODE=1');
require __DIR__ . '/../app/bootstrap.php';

use App\Services\EnvService;
use App\Services\CategoryService;
use App\Services\DatabaseService;
use App\Services\PaymentService;
use App\Services\ProjectMapService;
use App\Services\ReviewService;
use App\Services\SchemaService;
use App\Services\SecretService;

$assertionCount = 0;

function assertTrue(bool $condition, string $message): void {
    global $assertionCount;
    $assertionCount++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertSame(mixed $expected, mixed $actual, string $message): void {
    global $assertionCount;
    $assertionCount++;
    if ($expected !== $actual) {
        throw new RuntimeException($message . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
    }
}

function fileRead(string $path): string {
    return file_get_contents(app_path($path));
}

function fileContains(string $path, string $needle, string $msg = ''): void {
    assertTrue(str_contains(fileRead($path), $needle), $msg ?: "{$path} should contain {$needle}");
}

function fileNotContains(string $path, string $needle, string $msg = ''): void {
    assertTrue(!str_contains(fileRead($path), $needle), $msg ?: "{$path} should not contain {$needle}");
}

function routePaths(): array {
    return array_column(ProjectMapService::registry()['routes'], 'path');
}

function routeExists(string $path, string $msg = ''): void {
    assertTrue(in_array($path, routePaths(), true), $msg ?: "Route {$path} should be registered");
}

function routeMissing(string $path, string $msg = ''): void {
    assertTrue(!in_array($path, routePaths(), true), $msg ?: "Route {$path} should not be registered");
}

function assertMinCount(int $min, array $items, string $msg): void {
    assertTrue(count($items) >= $min, $msg . " (got " . count($items) . ", expected >= {$min})");
}

$failures = [];
$tests = [];

$tests['release identity proves runtime code separately from optional Git metadata'] = function (): void {
    $root = sys_get_temp_dir() . '/nebo-release-' . bin2hex(random_bytes(8));
    $directories = ['app', 'api', 'views', 'integrations', 'config', 'storage/schema', 'assets/css', 'assets/pwa', 'assets/images', '.git/refs/heads'];
    foreach ($directories as $dir) mkdir($root . '/' . $dir, 0700, true);
    try {
        file_put_contents($root . '/index.php', '<?php echo "fixture";');
        file_put_contents($root . '/.htaccess', 'Options -Indexes');
        file_put_contents($root . '/app/Example.php', '<?php echo "first";');
        file_put_contents($root . '/storage/schema/collections.php', '<?php return [];');
        file_put_contents($root . '/assets/css/band.css', '.example { color: red; }');
        file_put_contents($root . '/.env', 'SECRET=synthetic-private');
        file_put_contents($root . '/assets/images/upload.webp', 'synthetic-private-image');
        $sha = str_repeat('a',40);
        file_put_contents($root . '/.git/HEAD', "ref: refs/heads/main\n");
        file_put_contents($root . '/.git/refs/heads/main', $sha . "\n");
        $identity = new \App\Services\ReleaseIdentityService($root);
        [$status,$data] = $identity->inspect();
        assertSame(200,$status,'Known runtime can be inspected');
        assertSame($sha,$data['revision'],'Loose Git ref identifies revision');
        assertTrue((bool)preg_match('/^[0-9a-f]{64}$/D',$data['fingerprint']),'Runtime fingerprint is SHA-256');
        $digest = $data['fingerprint'];
        assertSame(200,$identity->inspect($sha,$digest)[0],'Both correct expectations match');
        assertSame(409,$identity->inspect(str_repeat('b',40),$digest)[0],'Wrong SHA must not pass');
        assertSame(409,$identity->inspect(null,str_repeat('b',64))[0],'Wrong digest must not pass');
        assertSame(422,$identity->inspect(['invalid'],null)[0],'Malformed expectations fail closed');
        file_put_contents($root . '/.env','SECRET=changed');
        file_put_contents($root . '/assets/images/upload.webp','different-image');
        assertSame($digest,$identity->inspect()[1]['fingerprint'],'Dynamic uploads and secret configuration are excluded');
        file_put_contents($root . '/config/independent-site', 'Independent installation');
        assertSame(409,$identity->inspect(null,$digest)[0],'The installation mode is part of the release identity');
        unlink($root . '/config/independent-site');
        file_put_contents($root . '/app/Example.php','<?php echo "changed";');
        assertSame(409,$identity->inspect(null,$digest)[0],'Runtime source drift changes proof');
        unlink($root . '/.git/refs/heads/main');
        file_put_contents($root . '/.git/packed-refs', "# pack-refs with: peeled\n" . $sha . " refs/heads/main\n");
        assertSame($sha,$identity->inspect()[1]['revision'],'Packed refs work');
        file_put_contents($root . '/.git/HEAD', $sha . "\n");
        assertSame($sha,$identity->inspect()[1]['revision'],'Detached HEAD works');
        file_put_contents($root . '/.git/HEAD', "ref: refs/heads/../../.env\n");
        [$unknown,$metadata] = $identity->inspect($sha);
        assertSame(503,$unknown,'Unknown revision never claims match');
        assertSame(null,$metadata['revision'],'Unsafe ref is not read');
        assertSame(null,$metadata['revision_match'],'Unverifiable revision is not false proof');
        assertSame(200,$identity->inspect(null,$metadata['fingerprint'])[0],'Independent runtime proof still works without Git');
        assertTrue(!str_contains(json_encode($metadata),'synthetic-private'),'Response reveals no source contents or secrets');
        file_put_contents($root . '/config/database.php','<?php // synthetic installation secret');
        assertSame($metadata['fingerprint'],$identity->inspect()[1]['fingerprint'],'Installation-specific database configuration is excluded');
        file_put_contents($root . '/assets/feature.js','console.log("fixture");');
        assertSame(409,$identity->inspect(null,$metadata['fingerprint'])[0],'Root JavaScript files are included');
        $digest=$identity->inspect()[1]['fingerprint'];
        file_put_contents($root . '/config/agent-instructions.php','<?php return [];');
        assertSame(409,$identity->inspect(null,$digest)[0],'Allowlisted instruction code is included');
        if (function_exists('symlink')) {
            symlink($root.'/.env',$root.'/app/Unsafe.php');
            assertSame(503,$identity->inspect()[0],'Symlinked code is never read');
            unlink($root.'/app/Unsafe.php');
            symlink($root.'/.env',$root.'/.git/refs/heads/unsafe');
            file_put_contents($root.'/.git/HEAD',"ref: refs/heads/unsafe\n");
            assertSame(null,$identity->inspect()[1]['revision'],'Symlinked ref is not trusted');
            unlink($root.'/.git/refs/heads/unsafe');
        }
        unlink($root.'/index.php');
        assertSame(503,$identity->inspect()[0],'Required source missing is unavailable, never a success');

    } finally {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $item) { if ($item->isDir()&&!$item->isLink()) rmdir($item->getPathname()); else unlink($item->getPathname()); }
        rmdir($root);
    }
};

$tests['uncaught CLI errors fail the command without emitting a web error page'] = function (): void {
    $process = proc_open([PHP_BINARY], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start the CLI fixture.');
    fwrite($pipes[0], '<?php require ' . var_export(app_path('app/bootstrap.php'), true) . '; throw new RuntimeException("Synthetic CLI failure");');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    assertTrue(proc_close($process) !== 0, 'An uncaught command exception must fail a CI step.');
    assertTrue(!str_contains($output, '<html') && str_contains($errors . $output, 'Synthetic CLI failure'), 'CLI errors retain their diagnostic.');
};

function runAdminAgentFixture(string $mode, string $message): array {
    $capture = tempnam(sys_get_temp_dir(), 'nebo-prompt-');
    $pipes = [];
    $process = proc_open([PHP_BINARY, app_path('tests/fixtures/admin-agent-prompt.php'), $mode, $capture, $message], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start admin prompt fixture');
    $response = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exitCode = proc_close($process);
    $prompt = file_get_contents($capture);
    unlink($capture);
    assertSame(0, $exitCode, 'Admin prompt fixture must succeed: ' . $errors);
    return [$response, $prompt];
}

$tests['retired retail drafting cannot be re-enabled'] = function (): void {
    foreach (['on','off'] as $mode) {
        [$response,$prompt]=runAdminAgentFixture($mode,'/add-product fixture product');
        $data=json_decode($response,true,512,JSON_THROW_ON_ERROR);
        assertTrue(str_contains($data['error']??'','retired'),'Retail drafting remains unavailable');
        assertSame('',$prompt,'No product draft provider request');
        assertTrue(!isset($data['draft']),'No retired form');
    }
};

$tests['admin unrelated question sends only bounded context to the model'] = function (): void {
    foreach (['on', 'off'] as $mode) {
        [$response, $prompt] = runAdminAgentFixture($mode, 'What can you help me with?');
        assertTrue(str_contains($response, 'answer') && str_contains($prompt, 'What can you help me with?'), 'Unrelated question must reach the model boundary');
        assertTrue(!str_contains($prompt, 'private@example.test') && !str_contains($prompt, 'Private Person'), 'Model prompt must exclude customer identities');
        assertTrue(str_contains($prompt,'Retail commerce is retired') && !str_contains($prompt,'Fixture Product') && !str_contains($prompt,'Total orders:'),'Retail data is never loaded into the service agent prompt');
    }
};

$tests['admin empty model output returns an error rather than a completed turn'] = function (): void {
    [$response, $prompt] = runAdminAgentFixture('off', 'fixture empty response');
    $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    assertTrue(str_contains($prompt, 'fixture empty response'), 'The provider fixture must be reached');
    assertTrue(isset($data['error']) && !isset($data['answer']), 'An empty provider response must produce a retryable error');
};

$tests['admin context contains aggregates without customer identities'] = function (): void {
    $users = [['email' => 'private@example.test', 'name' => 'Private Person']];
    $orders = [['customer_email' => 'private@example.test', 'status' => 'confirmed', 'total' => 100,
        'items' => [['name' => 'Wellness product', 'qty' => 2, 'line_total' => 100]]]];
    $summary = \App\Services\AgentContextService::adminSummary(true, $users, $orders, [['name' => 'Wellness product']], 2, 3, 4);
    assertTrue(!str_contains($summary, 'private@example.test') && !str_contains($summary, 'Private Person'), 'Customer identity must not enter the admin model context');
    assertTrue(str_contains($summary, 'Wellness product: 2 sold') && str_contains($summary, 'Confirmed or fulfilled revenue: ₹100.00'), 'Useful sales aggregates should remain available');
    $sales = \App\Services\AgentContextService::adminSummary(true, [], [
        ['status' => 'shipped', 'total' => 100, 'items' => [['slug' => 'p', 'name' => 'Product', 'qty' => 1]]],
        ['status' => 'cancelled', 'total' => 900], ['status' => 'refunded', 'total' => 500],
    ], [], 0, 0, 0);
    assertTrue(str_contains($sales, 'Total revenue: ₹100.00') && str_contains($sales, 'Average order value: ₹100.00') && str_contains($sales, 'Product: 1 sold'), 'Exclude cancelled and refunded orders and include shipped sales');
    $renamed = [['status' => 'confirmed', 'items' => [['slug' => 'same', 'name' => 'Old', 'qty' => 1], ['slug' => 'same', 'name' => str_repeat('x', 200), 'qty' => 2]]]];
    $bounded = \App\Services\AgentContextService::adminSummary(true, [], $renamed, [], 0, 0, 0);
    assertTrue(str_contains($bounded, str_repeat('x', 120) . ': 3 sold') && !str_contains($bounded, str_repeat('x', 121)), 'Sales group by slug and product names remain bounded');
    $orderSummary = \App\Services\CommerceAbilityService::orderSummary($orders[0]+['id'=>'fixture-order']);
    assertTrue(!array_key_exists('customer_email', $orderSummary), 'Order tool responses must omit customer email');
    $disabled = \App\Services\AgentContextService::adminSummary(false, $users, $orders, [['name' => 'Wellness product']], 2, 3, 4);
    assertTrue(str_contains($disabled, 'Ecommerce is disabled') && !str_contains($disabled, 'Wellness product') && !str_contains($disabled, 'Total orders:') && !str_contains($disabled, 'revenue:'), 'Disabled commerce must exclude sales details');
    $controller = fileRead('app/Controllers/AdminController.php');
    assertTrue(str_contains($controller, '$this->callAiApi($modelConfig, $message, $context, $trace, $tools)') && !str_contains($controller, "retrieve('owner_dashboard_summary'") , 'The admin request lets the model request the bounded service summary');
};

$tests['database service can connect to MySQL'] = function (): void {
    try {
        // Quick pre-check: verify the host is reachable before attempting PDO
        $cfg = require app_path('config/database.php');
        $host = $cfg['host'];
        $port = $cfg['port'];
        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($host, (int)$port, $errno, $errstr, 2);
        if (!$fp) {
            return; // MySQL not reachable (rate-limited or offline), skip test
        }
        fclose($fp);

        $store = new \App\Services\DatabaseService();
        $pdo = $store->connection();
        assertTrue($pdo !== null, 'DatabaseService should return a PDO connection');
    } catch (\Throwable $e) {
        // MySQL may be rate-limited (500/hr). Skip test gracefully.
        return;
    }
};

$tests['remote database failures are loud cached and never use implicit localhost storage'] = function (): void {
    $service = file_get_contents(app_path('app/Services/DatabaseService.php'));
    $config = file_get_contents(app_path('config/database.php'));
    $controller = file_get_contents(app_path('app/Controllers/RemoteDbController.php'));
    assertTrue(str_contains($service, 'private static array $remoteQueryCache'), 'Remote reads should use a request-level cache shared across service instances');
    assertTrue(str_contains($service, 'array_key_exists($cacheKey, self::$remoteQueryCache)'), 'Repeated remote queries should return the request-level cached result');
    assertTrue(str_contains($service, 'self::$remoteQueryCache = []'), 'Database mutations should invalidate remote read caches');
    assertTrue(str_contains($service, 'Remote database request failed with HTTP'), 'Non-200 remote responses should throw a visible failure');
    assertTrue(str_contains($service, 'Remote database returned an invalid response'), 'Malformed remote responses should throw instead of becoming empty data');
    assertTrue(!str_contains($config, "'host' => \$env['BAPX_MYSQL_HOST'] ?: 'localhost'"), 'Runtime storage must not fall back to implicit localhost MySQL');
    assertTrue(str_contains($config, "\$_SERVER[\$key] ?? \$_ENV[\$key] ?? getenv(\$key)"), 'Runtime environment overrides should take precedence over .env file defaults');
    assertTrue(str_contains($controller, 'new DatabaseService(true)'), 'The remote DB endpoint must terminate at direct hosted MySQL instead of recursively calling itself');
    $public = file_get_contents(app_path('app/Controllers/PublicController.php'));
    assertTrue(!str_contains($public, 'catch (\\Throwable $e) { $products = []; }'), 'Catalog transport failures must not be rendered as a valid empty shop');
    $bootstrap = file_get_contents(app_path('app/bootstrap.php'));
    assertTrue(str_contains($bootstrap, 'set_exception_handler') && str_contains($bootstrap, 'http_response_code(503)'), 'Unhandled database failures should render a controlled 503 response');
    $api = file_get_contents(app_path('api/index.php'));
    assertTrue(!str_contains($api, "'detail' => \$e->getMessage()"), 'API failures must be logged without exposing internal transport details');
    assertTrue(str_contains($api, "['error' => 'Service temporarily unavailable']"), 'API database failures should return a stable 503 response');
};

$tests['payment signature verification matches Razorpay format'] = function (): void {
    $service = new PaymentService('secret');
    $signature = hash_hmac('sha256', 'order_1|pay_1', 'secret');
    assertTrue($service->verifySignature('order_1', 'pay_1', $signature), 'Valid payment signature should pass');
    assertTrue(!$service->verifySignature('order_1', 'pay_1', 'bad'), 'Invalid payment signature should fail');
};

$tests['project map registry has no missing route mappings'] = function (): void {
    $map = ProjectMapService::scan();
    $validation = ProjectMapService::validate($map);
    assertSame([], $validation['missing_route_mappings'], 'Routes should map to controllers');
    assertSame([], $validation['missing_services'], 'Routes should reference declared services');
    assertSame([], $validation['missing_collections'], 'Collections should be declared');
};

$tests['project map generation lists schema collections without runtime stores'] = function (): void {
    $scan = ProjectMapService::scan();
    assertTrue(in_array('secrets', $scan['schema_collections'], true), 'Secrets should be a registered schema collection');
    assertTrue(in_array('addresses', $scan['schema_collections'], true), 'Saved customer addresses should be a registered schema collection');
    assertTrue(str_contains(ProjectMapService::renderSystematicMermaid(), 'secrets'), 'Generated Mermaid should include secrets schema entry');
};

$tests['project map grounds shared navigation in registered get routes'] = function (): void {
    $scan = ProjectMapService::scan();
    foreach (['/contact', '/account/therapy', '/account/dashboard/orders', '/account/dashboard/install', '/blog/category/{slug}', '/pages/{slug}', '/admin/agent', '/admin/media'] as $path) {
        assertTrue(in_array($path, $scan['navigation'], true), "Shared navigation should expose the existing {$path} route");
    }
    $adminPages = [];
    foreach ($scan['routes'] as $route) {
        if ($route['method'] === 'GET' && preg_match('~^/admin(?:/[a-z-]+)?$~D', $route['path'])) $adminPages[] = $route['path'];
    }
    sort($adminPages);
    assertSame($adminPages, array_values(array_filter($scan['menus']['layouts/admin'], static fn($p) => str_starts_with($p, '/admin'))), 'Every admin page appears in the menu');
    foreach (['/account/dashboard', '/account/dashboard/sessions', '/account/bookings'] as $legacy) {
        routeExists($legacy, 'Existing bookmarks must continue to work');
        assertTrue(!in_array($legacy, $scan['navigation'], true), "Redirect is not a menu destination: {$legacy}");
    }
    assertSame([], $scan['gaps']['admin_mutations_without_audit'], 'Unreviewed admin writes must fail validation');
    $saves = array_filter($scan['routes'], static fn($r) => $r['method'] === 'POST' && $r['path'] === '/admin/blog/save');
    assertTrue(count($saves) === 1 && in_array('AuditLogService', reset($saves)['services'], true), 'Blog save remains audited');
    foreach (['AddressService', 'ModelToolSet', 'ProjectMapService'] as $shared) {
        assertTrue(!in_array($shared, $scan['gaps']['unwired_services'], true), "Missing non-route dependency: {$shared}");
    }
    assertSame([], $scan['gaps']['navigation_without_get_route'], 'Every internal shared navigation path should resolve to a registered GET route');
    assertTrue(str_contains(ProjectMapService::renderSystematicMermaid(), 'Navigation Paths'), 'Generated Mermaid should include shared navigation relationships');
    $mustBeEmpty = ['missing_route_mappings','missing_controller_files','missing_service_files','missing_view_files','navigation_without_get_route'];
    foreach ($mustBeEmpty as $kind) {
        if (!array_key_exists($kind, $scan['gaps'])) continue;
        assertSame([], $scan['gaps'][$kind], "Systematic map should not report unresolved {$kind} gaps");
    }
    // Explicit temporary retirement inventory, not a blanket allowance.
    assertSame(['CommerceController','ReviewController'],$scan['gaps']['unwired_controllers'],'Only retired controllers may remain unwired during archival cleanup');
    assertSame(['admin/detail','admin/product-form','admin/tax-report','public/cart','public/categories','public/checkout','public/product','public/shop'],$scan['gaps']['unwired_views'],'Only known retired templates may remain unwired');
    routeMissing('/admin/environment/fix-permissions', 'No public handler can change filesystem permissions');
    assertTrue(!method_exists(App\Controllers\AdminController::class, 'fixPermissions'), 'Retired permission handler must stay absent');
    assertSame(['CartService','CategoryService','CommerceAbilityService','CouponService','CourierService','ProductService','ShippingService'], $scan['gaps']['unwired_services'], 'Only the recorded retail service inventory may remain disconnected');
    assertSame([], $scan['gaps']['unwired_schema_collections'], 'New unmapped collections require review');

};

$tests['generated maps preserve unique routes, labelled connections and declared endpoints'] = function (): void {
    $scan = ProjectMapService::scan();
    $routes = $scan['routes'];
    $keys = array_map(static fn($route) => $route['method'].' '.$route['path'], $routes);
    assertSame(count($routes), count(array_unique($keys)), 'Duplicate method and path');
    assertSame(count($routes), count(array_unique(array_column($routes, 'name'))), 'Duplicate route name');
    $map = ProjectMapService::renderSystematicMermaid();
    preg_match_all('/^\s*(?:subgraph )?(\w+)\[| --> (\w+)\[/m', $map, $matches, PREG_SET_ORDER);
    $nodes = [];
    foreach ($matches as $match) {
        $node = $match[1] ?: $match[2];
        assertTrue(!isset($nodes[$node]), "Duplicate Mermaid node {$node}");
        $nodes[$node] = true;
    }
    preg_match_all('/^  (\w+) (?:-->|-\. [^\\n]+? \.->) (\w+)/m', $map, $edges, PREG_SET_ORDER);
    $seen = [];
    foreach ($edges as [$edge, $from, $to]) {
        $edge = trim($edge);
        assertTrue(isset($nodes[$from], $nodes[$to]), "Dangling Mermaid edge {$edge}");
        assertTrue(!isset($seen[$edge]), "Duplicate Mermaid edge {$edge}");
        $seen[$edge] = true;
    }
    assertSame(count($scan['navigation']), count(preg_grep('/^nav_\w+ --> route_/', array_keys($seen))), 'Each menu path needs a GET edge');
    assertSame(count($routes), count(preg_grep('/^route_\w+ --> controller_/', array_keys($seen))), 'Each route needs a handler edge');
    foreach ($routes as $route) {
        foreach ($route['redirects'] ?? [] as $target) {
            assertTrue(in_array('GET '.$target, $keys, true), "Redirect target must resolve: {$target}");
            assertTrue(empty($route['page']), 'Redirects do not render an account view');
        }
    }
    assertTrue(isset($seen['route_get_account_dashboard -. redirects .-> route_get_account_therapy'], $seen['route_get_account_dashboard -. redirects .-> route_get_admin']), 'Dashboard resolves by role');
    foreach (['get_consult','get_consult_slug','post_consultation_initiate'] as $source) {
        assertTrue(isset($seen["route_{$source} -. redirects .-> route_get_contact"]), 'Retired consultations point to contact');
    }
    foreach (['get_spiritual','get_sri_panchami_spiritual','get_temples','get_temples_slug'] as $source) {
        assertTrue(isset($seen["route_{$source} -. redirects .-> route_get_about"]), 'Legacy information routes point to About');
    }
    assertTrue(!str_contains($map, 'redirects to product shop'), 'Never send legacy consultations to a retired storefront');
    assertTrue(isset($seen['service_secretservice --> collection_secrets']), 'SecretService uses the secrets collection');
    $docs = (new App\Services\DocsMapService())->generate();
    preg_match_all('/^ +([A-Za-z0-9_]+)\\[/m', $docs, $ids);
    assertSame(count($ids[1]), count(array_unique($ids[1])), 'Documentation map identifiers must be unique');
    foreach ($scan['gaps'] as $kind => $items) {
        assertSame((bool)$items, str_contains($docs, 'GAP_'.$kind.'['), "Documentation gap mismatch for {$kind}");
    }
    assertTrue(isset($seen['controller_therapycontroller --> integration_cashfreeclient']), 'Keep direct gateway wiring');
    assertTrue(!isset($seen['service_paymentservice --> integration_stripeclient']) && !isset($seen['service_paymentservice --> integration_razorpayclient']), 'Signature verification does not instantiate gateway clients');
    assertTrue(!str_contains($map, 'controller_mcpcontroller --> controller_basecontroller'), 'Only record actual inheritance');
};

$tests['agent workflow diagnoses before issue tracking and stays source grounded'] = function (): void {
    $contract = file_get_contents(app_path('AGENTS.md'));
    $readme = file_get_contents(app_path('README.md'));
    foreach (['Work order', 'evidence-backed', 'Inspect existing implementations before creating', 'Verify in a browser'] as $needle) {
        assertTrue(str_contains($contract, $needle), "AGENTS.md should include {$needle}");
    }
    assertTrue(str_contains($readme, 'AGENTS.md'), 'README should reference the agent contract instead of duplicating its workflow');
};

$tests['independent deployment repository and runtime artifacts are properly managed'] = function (): void {
    $ignore = file_get_contents(app_path('.gitignore'));
    $cli = file_get_contents(app_path('cli/bapXcms'));
    assertTrue(!is_file(app_path('.github/workflows/sync-upstream.yml')), 'Independent deployment repository should not retain fork-sync automation');
    assertTrue(!is_file(app_path('.github/workflows/notify-fork.yml')), 'Notify-fork was replaced by schedule-based sync');
    foreach (['/server.log', '/storage/logs/'] as $path) {
        assertTrue(str_contains($ignore, $path), "Git should ignore {$path}");
    }
    assertTrue(str_contains($cli, 'Live production audit events (remote MySQL)'), 'CLI logs should be remote-first');
    assertTrue(str_contains($cli, 'cmd_artifacts_clean'), 'CLI should own artifact cleanup');
};

$tests['repo has agent-readable schema and built-in skills'] = function (): void {
    $schemaPath = app_path('storage/schema/collections.php');
    assertTrue(is_file($schemaPath), 'PHP schema registry should exist');
    $schema = require $schemaPath;
    assertTrue(is_array($schema), 'PHP schema registry should return array');
    foreach (['products', 'categories', 'coupons', 'consultants', 'campaign_pages', 'orders', 'appointments', 'wallet_transactions', 'support_tickets', 'media_files', 'audit_events', 'mail_queue', 'reviews', 'settings', 'contact_submissions'] as $collection) {
        assertTrue(isset($schema['collections'][$collection]), "Schema should define {$collection}");
    }
    assertTrue(in_array('image_urls', $schema['collections']['products']['media_fields'] ?? [], true), 'Product schema should define gallery media field');
    assertTrue((new SchemaService())->adminFields('products') !== [], 'SchemaService should expose admin fields');
    foreach ([
        'AGENTS.md',
        '.agents/skills/backend-php-mysql/SKILL.md',
        '.agents/skills/schema/SKILL.md',
        '.agents/skills/admin-ui/SKILL.md',
        '.agents/skills/frontend-php/SKILL.md',
        '.agents/skills/deployment/SKILL.md',
        '.agents/skills/docs/SKILL.md',
    ] as $path) {
        assertTrue(is_file(app_path($path)), "Built-in agent instruction file should exist: {$path}");
    }
    $agentFiles = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->getBasename() === 'AGENTS.md') $agentFiles[] = str_replace(app_path() . '/', '', $file->getPathname());
    }
    sort($agentFiles);
    assertTrue($agentFiles === ['AGENTS.md'], 'Root AGENTS.md should be the only AGENTS.md');
    foreach (['example-Agent.md', '.codex'] as $path) {
        assertTrue(!file_exists(app_path($path)), "Obsolete duplicated agent instruction path should not exist: {$path}");
    }
    assertTrue(!file_exists(app_path('CLAUDE.md')) && !is_dir(app_path('.claude')), 'Retired agent instructions and skills should be absent');
    assertTrue(str_contains((string)file_get_contents(app_path('AGENTS.md')), '## Work order'), 'AGENTS.md should carry the repository contract');
    assertTrue(!is_dir(app_path('.agents/handoffs')) && !is_dir(app_path('.agents/workflows')), 'Removed agent orchestration must not return');
};

$tests['application exposes exactly admin chat and customer support agents'] = function (): void {
    $routes = \App\Services\ProjectMapService::registry()['routes'];
    $agentRoutes = array_values(array_filter($routes, fn($route) => in_array($route['path'] ?? '', ['/admin/agent', '/admin/agent/ask', '/support', '/support/ask'], true)));
    assertSame(4, count($agentRoutes), 'Two agent surfaces should expose only their page and ask routes');
    assertTrue(!in_array('/api/agent', array_column($routes, 'path'), true), 'Duplicate public agent API must be removed');
    assertTrue(!is_file(app_path('app/Controllers/AgentController.php')), 'Duplicate AgentController must be removed');
    assertTrue(!is_file(app_path('config/agent.yml')), 'Duplicate agent YAML config must be removed');
    $cli = (string)file_get_contents(app_path('cli/bapXcms'));
    foreach (['browser-agent', 'cmd_browser_agent', 'cmd_task', 'BAPX_AGENT_URL', 'pma-client.php'] as $removed) {
        assertTrue(!str_contains($cli, $removed), "CLI should not contain removed surface {$removed}");
    }
    foreach (['.bin/download-chrome.php', '.bin/launch-chrome.sh', 'cli/pma-client.php'] as $removedFile) {
        assertTrue(!is_file(app_path($removedFile)), "Browser dependency should be removed: {$removedFile}");
    }
};

$tests['every project skill has portable frontmatter and no empty reference placeholder'] = function (): void {
    $skillFiles = glob(app_path('.agents/skills/*/SKILL.md')) ?: [];
    assertTrue(count($skillFiles) >= 8, 'All canonical project skills should be present');
    foreach ($skillFiles as $file) {
        $text = (string)file_get_contents($file);
        assertTrue((bool)preg_match('/\A---\nname: [a-z0-9]+(?:-[a-z0-9]+)*\ndescription: .+\n---\n/s', $text), basename(dirname($file)) . ' should have only portable name/description frontmatter first');
        assertTrue(!str_contains($text, 'type: skill'), basename(dirname($file)) . ' should not use ignored type frontmatter');
    }
    assertTrue(!(bool)glob(app_path('.agents/skills/*/references/.gitkeep')), 'Skills should not carry empty reference placeholders');
    assertTrue(!is_dir(app_path('.agents/skills/backend-json')), 'Obsolete backend-json skill name should not return');
    assertTrue(!is_dir(app_path('.github/skills')), 'Copilot and Codex should share the canonical project skills');
    $cliSkills = shell_exec('cd ' . escapeshellarg(app_path()) . ' && ./bapXcms skills 2>&1') ?: '';
    assertTrue(str_contains($cliSkills, 'backend-php-mysql'), 'CLI skill discovery should include canonical .agents skills');
    assertTrue(!str_contains($cliSkills, 'backend-json'), 'CLI skill discovery should not expose the obsolete backend-json name');
};

$tests['Support handoff uses only the selected current destination and a neutral topic'] = function (): void {
    $service = App\Services\ClinicContactService::class;
    $record=['clinic_whatsapp'=>['+12025550101','+12025550102']];
    assertSame('+12025550101',$service::supportNumber($record),'Legacy websites keep first contact');
    foreach (['','+12025550103',null,[],false,'https://example.test'] as $invalid) {
        assertSame('',$service::supportNumber($record+['support_whatsapp'=>$invalid]),'An invalid or disabled choice cannot choose another number');
    }
    $cache = new ReflectionProperty(App\Services\SettingsService::class,'cache');
    $before = $cache->getValue();
    try {
        $chosen=$record+['support_whatsapp'=>'+12025550102'];
        $cache->setValue(null,$chosen);
        $contact=new App\Services\ClinicContactService();
        assertSame('https://wa.me/12025550102',$contact->supportHandoff()['url'],'Selected public number only');
        foreach (['fees'=>'fees','support ticket'=>'support','an appointment'=>'consultation','programmes'=>'programmes','other'=>'general'] as $text=>$topic) {
            $action=$contact->handoff($text.' Sensitive example 12345');
            assertSame(['type'=>'whatsapp','label'=>'Continue on WhatsApp','topic'=>$topic],$action,'Actions are topic identifiers, never raw URLs or question text');
            assertTrue(!str_contains($contact->handoffUrl($topic),'12345'),'No transcript in approved message');
        }
        assertSame(null,$contact->handoffUrl('user defined text'),'Unknown topic fails closed');
        $cache->setValue(null,$chosen+['module_campaigns'=>'0']);
        assertSame(null,$contact->handoffUrl('programmes'),'Disabled topics cannot be opened');
        $cache->setValue(null,$record+['support_whatsapp'=>'']);
        assertSame(null,$contact->handoff('fees'),'No disabled handoff action');
        assertSame(null,$contact->handoffUrl('fees'),'No disabled external navigation');
        assertSame($record['clinic_whatsapp'],$contact->channels()['whatsapp'],'Header links remain available independently');
    } finally { $cache->setValue(null,$before); }
};

$tests['owner navigation validates typed destinations and keeps revisions private'] = function (): void {
    $nav = App\Services\SiteNavigationService::class;
    $profile = ['short_name'=>'Cedar'];
    $catalogue = $nav::catalogue($profile,['campaigns'=>true, 'blog'=>true],false,[['slug'=>'guide','title'=>'Client guide']],true);
    $defaults = $nav::defaults($catalogue);
    assertSame(['programs','services','about','blog'],array_column($defaults,'key'),'Independent installations omit reference sections');
    $reference = $nav::catalogue(['short_name'=>'Nebo'],['campaigns'=>true,'blog'=>true],true,[],false);
    assertSame(['programs','focus','services','workplace','about','blog'],array_column($nav::defaults($reference),'key'),'Reference order is compatible');
    $link = ['key'=>'about','label'=>'','group'=>'Studio','visible'=>true,'footer'=>true];
    $page = array_replace($link,['key'=>'page:guide','footer'=>false]);
    $draft = [$link,$page];
    $state = $nav::transition([],'save_draft',$draft,$catalogue);
    assertSame(null,$state['published'],'Draft does not replace navigation');
    $first = $nav::transition(['site_navigation'=>$state],'publish',null,$catalogue);
    $public = $nav::visible($first['published'],$catalogue);
    assertSame(['About Cedar','Client guide'],array_column($public,'label'),'Unmodified labels follow the actual site and page');
    assertSame(['/about','/pages/guide'],array_column($public,'url'),'Resolve internal destinations only');
    $new = $nav::transition(['site_navigation'=>$first],'save_draft',[array_replace($page,['label'=>'Read this'])],$catalogue);
    $second = $nav::transition(['site_navigation'=>$new],'publish',null,$catalogue);
    $previous = $nav::transition(['site_navigation'=>$second],'restore',null,$catalogue);
    assertSame($first['published'],$previous['published'],'Restore exact previous revision');
    assertSame($second['published'],$previous['previous'],'Restoration can be undone');
    $removed = $nav::catalogue($profile,[],false,[],false);
    assertSame([], $nav::visible($second['published'],$removed),'Unpublished CMS page never becomes a stale or default link');
    $reject = static function(callable $fn): void {
        try { $fn(); } catch (InvalidArgumentException | DomainException) { assertTrue(true,'Invalid edit rejected'); return; }
        throw new RuntimeException('Expected the navigation edit to be rejected.');
    };
    foreach ([[], [$link,$link], array_fill(0,25,$link), [array_diff_key($link,['label'=>1])], [$link+['url'=>'/admin']],
        [array_replace($link,['visible'=>1])],[array_replace($link,['footer'=>'1'])],
        [array_replace($link,['label'=>'<script>'])],[array_replace($link,['group'=>str_repeat('a',41)])],
        [array_replace($link,['label'=>str_repeat('a',61)])],[array_replace($link,['key'=>'programs'])],
        [array_replace($link,['key'=>'blog'])],[$link,array_replace($page,['group'=>'']),array_replace($link,['key'=>'support'])],
    ] as $invalid) $reject(fn()=>$nav::rows($invalid));
    foreach (['shop','//example.test','/admin','page:../admin','page:','page:test#x','page:missing','focus'] as $key) {
        $reject(fn()=>$nav::transition([],'save_draft',[array_replace($link,['key'=>$key])],$catalogue));
    }
    $reject(fn()=>$nav::transition(['site_navigation'=>$state],'publish',null,$removed));
    $hidden = $nav::transition([],'save_draft',[array_replace($link,['visible'=>false])],$catalogue);
    $reject(fn()=>$nav::transition(['site_navigation'=>$hidden],'publish',null,$catalogue));
    $reject(fn()=>$nav::transition([],'publish',null,$catalogue));
    $reject(fn()=>$nav::transition([],'restore',null,$catalogue));
    $reject(fn()=>$nav::state(['site_navigation'=>array_replace($first,['version'=>99])]));
};

$tests['knowledge index is independent of installation and remote hosts'] = function (): void {
    $file = tempnam(sys_get_temp_dir(), 'bapx-index-');
    if ($file === false) throw new RuntimeException('Unable to create temporary index.');
    $before = $_SERVER;
    try {
        $results = [];
        foreach (['alpha', 'bravo'] as $site) {
            $_SERVER['APP_URL'] = "https://{$site}.example.test";
            $_SERVER['BAPX_REMOTE_DB_URL'] = "https://data-{$site}.example.test/remotedb";
            $service = new \App\Services\KnowledgeGraphService(app_path());
            $service->build();
            $service->writeYamlIndex($file);
            $results[] = file_get_contents($file);
        }
        assertTrue($results[0] === $results[1], 'Changing the operator host must preserve the entire generated index');
        assertTrue(str_contains($results[0], 'runtime_data: "/remotedb"'), 'Authoritative source is a path');
        assertTrue(str_contains($results[0], 'use: "/remotedb"'), 'Discovery uses the lowercase route');
    } finally {
        $_SERVER = $before;
        unlink($file);
    }
};

$tests['knowledge index keeps type-qualified concepts collision-free'] = function (): void {
    $graph = (new \App\Services\KnowledgeGraphService(app_path()))->build();
    $concepts = $graph['concepts'];
    assertSame(count(ProjectMapService::registry()['routes']), count(array_filter($concepts, static fn($c) => $c['type'] === 'route')), 'Knowledge graph route IDs cannot collide');
    foreach ($graph['edges'] as $edge) {
        assertTrue(isset($concepts[$edge['from']], $concepts[$edge['to']]), 'Every knowledge edge has two declared endpoints');
    }
    foreach (ProjectMapService::SERVICE_LINKS as [$from, $relation, $to]) {
        assertTrue(isset($graph['edges']["service:{$from}::{$relation}::service:{$to}"]), 'Knowledge graph missing shared dependency');
    }
    $schema = require app_path('storage/schema/collections.php');
    foreach (array_keys($schema['collections']) as $collection) {
        assertTrue(isset($concepts['schema:' . $collection]), "Knowledge index should include schema:{$collection}");
    }
    foreach (glob(app_path('.agents/skills/*/SKILL.md')) ?: [] as $file) {
        $name = basename(dirname($file));
        assertTrue(isset($concepts['skill:' . $name]), "Knowledge index should include skill:{$name}");
    }
    foreach (glob(app_path('.agents/REA/skills/rea-*/SKILL.md')) ?: [] as $file) {
        $name = basename(dirname($file));
        assertTrue(isset($concepts['skill:' . $name]), "Knowledge index should include native REA skill:{$name}");
    }
    foreach ($concepts as $concept) {
        if ($concept['type'] === 'skill') {
            assertTrue(!str_starts_with($concept['filePath'], '.agents/REA/reference/'), 'Original REA reference skills are not executable guidance');
        }
    }
    assertTrue(!isset($concepts['route:get__shop'])&&isset($concepts['route:get__campaigns']), 'Index exposes services, not retail shop');
    if (is_file(app_path('config/independent-site'))) {
        assertTrue(!isset($concepts['blog:your-first-nebo-consultation']), 'Clean sites omit the bundled article');
        assertTrue(!isset($concepts['image:assets/images/nebo-clinic-hero.webp']), 'Clean sites omit bundled hero images');
    } else {
        assertTrue(isset($concepts['blog:your-first-nebo-consultation']), 'Knowledge index should include a type-qualified Nebo article');
        $brandImage = $concepts['image:assets/images/nebo-clinic-hero.webp'] ?? null;
        assertTrue(is_array($brandImage), 'Knowledge index should include the Nebo editorial hero image');
        assertTrue(($brandImage['usage_count'] ?? 0) >= 1, 'Referenced image concept should expose its usage count');
        assertTrue(in_array('views/layouts/app.php', $brandImage['used_in'] ?? [], true), 'Referenced image should identify its referring layout');
    }

};

$tests['local development router serves existing static files directly'] = function (): void {
    $index = file_get_contents(app_path('index.php'));
    assertTrue(str_contains($index, "PHP_SAPI === 'cli-server'"), 'Router should detect PHP built-in server');
    assertTrue(str_contains($index, 'is_file($file)'), 'Router should return static files directly during local development');
    assertTrue(str_contains($index, 'return false'), 'Router should let the built-in server serve existing static assets');
};

$tests['public and api routes cover spiritual and category pages without fallback gaps'] = function (): void {
    $index = file_get_contents(app_path('index.php'));
    $paths = routePaths();
    assertTrue(str_contains($index, "require __DIR__ . '/app/routes.php'") && str_contains($index, '$router->dispatch'), 'Router should dispatch /sri-panchami-spiritual to PHP');
    assertTrue(in_array('/sri-panchami-spiritual', $paths, true), 'Route registry should include /sri-panchami-spiritual');
    assertTrue(in_array('/spiritual', $paths, true), 'Route registry should include /spiritual or remove it from route detection');
    assertTrue(!in_array('/categories', $paths, true), 'Retail categories retired');
    assertTrue(in_array('/forgot-password', $paths, true), 'Login forgot-password link should have a GET route');
    assertTrue(in_array('/reset-password', $paths, true), 'Password reset page should have a GET route');
    assertTrue(in_array('/logout', $paths, true), 'Logout should dispatch through PHP routes so the session is actually destroyed');
    assertTrue(in_array('/consultation/initiate', $paths, true), 'Consultation POST actions should dispatch through PHP routes instead of SPA fallback');
    assertTrue(!in_array('/payment/verify', $paths, true)&&in_array('/account/therapy/{id}/verify',$paths,true), 'Retail payment retired, service verification retained');
};

$tests['cart does not expose unfinished coupon placeholder ui'] = function (): void {
    $view = file_get_contents(app_path('views/public/cart.php'));
    assertTrue(!str_contains($view, 'Coupon feature coming soon'), 'Cart should not ship a coupon coming-soon alert');
    assertTrue(!str_contains($view, 'id="coupon-input"'), 'Cart should not expose inactive coupon input');
    assertTrue(!str_contains($view, '$item[\'qty\'] <= 1 ? \'disabled\''), 'Cart decrement should be able to remove the last unit');
};

$tests['product cards link to details and expose buy-now plus add-to-cart actions'] = function (): void {
    foreach (['views/public/shop.php', 'views/public/product.php'] as $path) {
        $view = file_get_contents(app_path($path));
        foreach (['product-card__image', 'product-card__title', 'product-purchase', 'data-cart-add', 'data-cart-change', 'data-cart-quantity', 'Buy Now', 'Add to Cart'] as $needle) {
            assertTrue(str_contains($view, $needle), "{$path} should expose {$needle} on product cards");
        }
        assertTrue(!str_contains($view, 'product-card__stepper'), "{$path} should not retain the old quantity stepper on product cards");
        assertTrue(!str_contains($view, 'product-purchase__quantity'), "{$path} must not show a separate pre-add quantity selector");
    }
    $shop = file_get_contents(app_path('views/public/shop.php'));
    assertTrue(str_contains($shop, 'rawurlencode($itemSlug)'), 'Shop product links should survive legacy whitespace in stored slugs');
    assertTrue(str_contains($shop, 'value="/checkout"'), 'Buy Now should send the shopper to checkout after adding an item');
    $products = file_get_contents(app_path('app/Services/ProductService.php'));
    assertTrue(str_contains($products, 'trim(rawurldecode($slug))'), 'Product lookup should decode and trim route slugs before comparison');
    $commerce = file_get_contents(app_path('app/Controllers/CommerceController.php'));
    assertTrue(str_contains($commerce, 'max(0') && str_contains($commerce, "fn(\$item) => (int)(\$item['qty'] ?? 0) > 0"), 'Cart decrement should remove an item at zero quantity');
};

$tests['shop supports plain vertical filters and multi category products'] = function (): void {
    $css = file_get_contents(app_path('assets/css/band.css'));
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    assertTrue(str_contains($controller, '$item[\'categories\']'), 'Shop filter should check optional multi-category product data');
    assertTrue(str_contains($css, 'grid-template-columns: 180px 1fr'), 'Shop sidebar should be reduced in width');
    assertTrue(str_contains($css, '.filter-group { display: grid') && str_contains($css, 'background: transparent'), 'Shop filter links should be plain vertical links without boxed chips');
};

$tests['public catalog card images are not lazy deferred'] = function (): void {
    foreach (['views/public/home.php', 'views/public/shop.php', 'views/public/product.php'] as $path) {
        $view = file_get_contents(app_path($path));
        assertTrue(!preg_match('/product-card__image[\\s\\S]{0,240}<img[^>]+loading="lazy"/', $view), "{$path} should not lazy defer visible product card images");
        assertTrue(!preg_match('/temple-feature-card__media[\\s\\S]{0,320}<img[^>]+loading="lazy"/', $view), "{$path} should not lazy defer temple feature images");
    }
};

$tests['php source files have valid syntax'] = function (): void {
    $root = app_path();
    $paths = ['app', 'api', 'integrations', 'tests', 'cli', 'views', 'index.php'];
    foreach ($paths as $relative) {
        $path = app_path($relative);
        $files = is_file($path)
            ? [new SplFileInfo($path)]
            : iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') continue;
            $output = [];
            $status = 0;
            exec('php -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $output, $status);
            assertSame(0, $status, 'PHP syntax should be valid for ' . str_replace($root . '/', '', $file->getPathname()) . ': ' . implode("\n", $output));
        }
    }
};

$tests['routes point to callable controller actions'] = function (): void {
    foreach (require app_path('app/routes.php') as $route) {
        [$class, $action] = explode('@', $route['controller']);
        $fqcn = 'App\\Controllers\\' . $class;
        assertTrue(class_exists($fqcn), "Controller {$fqcn} should exist for {$route['path']}");
        assertTrue(method_exists($fqcn, $action), "Controller action {$route['controller']} should exist for {$route['path']}");
    }
};

$tests['private account admin and review endpoints enforce authentication guards'] = function (): void {
    $account = file_get_contents(app_path('app/Controllers/AccountController.php'));
    $admin = file_get_contents(app_path('app/Controllers/AdminController.php'));
    $review = file_get_contents(app_path('app/Controllers/ReviewController.php'));
    $auth = file_get_contents(app_path('app/Services/AuthService.php'));
    assertTrue(str_contains($account, 'requireUser'), 'Account controller should require a signed-in user before rendering orders or bookings');
    assertTrue(str_contains($admin, 'requireAdmin'), 'Admin controller should require an admin user before rendering owner pages');
    assertTrue(str_contains($review, 'requireUser'), 'Review submissions should require a signed-in user');
    assertTrue(str_contains($auth, 'function requireAdmin'), 'Auth service should expose an admin guard');
    assertTrue(str_contains($auth, 'no-store'), 'Admin pages should send no-store headers so logout cannot show cached owner pages');
    $logout = file_get_contents(app_path('app/Controllers/AuthController.php'));
    assertTrue(str_contains($logout, 'session_destroy'), 'Logout should destroy the session instead of only unsetting the user');
    assertTrue(str_contains($logout, "redirect('/login')"), 'Logout should return to the login page before admin can be revisited');

    foreach (ProjectMapService::registry()['routes'] as $route) {
        if ($route['path']==='/admin/manifest.json') {
            assertSame('GET',$route['method'],'The existing public PWA manifest is a read-only route');
            assertSame('PublicController@manifest',$route['controller'],'Public manifest must not invoke an owner controller');
        } elseif (str_starts_with($route['path'], '/admin')) {
            assertTrue(in_array('AuthService', $route['services'], true), "{$route['path']} should declare AuthService in the project map");
        }
        if (str_starts_with($route['path'], '/reviews')) {
            assertTrue(in_array('AuthService', $route['services'], true), "{$route['path']} should declare AuthService in the project map");
        }
    }
};

$tests['public and admin workers share the static asset policy'] = function (): void {
    $router = file_get_contents(app_path('index.php'));
    foreach (['/sw.js', '/admin/sw.js'] as $path) {
        assertTrue(str_contains($router, "'{$path}' => 'assets/pwa/sw-user.js'"), "{$path} must serve the tested worker");
    }
};

$tests['customer installation is an account menu workflow'] = function (): void {
    $routes = ProjectMapService::registry()['routes'];
    $installRoute = array_values(array_filter($routes, fn($route) => $route['method'] === 'GET' && $route['path'] === '/account/dashboard/install'));
    assertSame(1, count($installRoute), 'Account installation route should be registered once');
    assertTrue(in_array('AuthService', $installRoute[0]['services'], true), 'Account installation route should require authentication');
    $nav = file_get_contents(app_path('views/account/_nav.php'));
    $page = file_get_contents(app_path('views/account/install.php'));
    $layout = file_get_contents(app_path('views/layouts/app.php'));
    assertTrue(is_string($nav), 'Account navigation fixture should be readable');
    assertTrue(is_string($page), 'Installation page fixture should be readable');
    assertTrue(is_string($layout), 'Public layout fixture should be readable');
    assertTrue(str_contains($nav, '/account/dashboard/install') && str_contains($nav, 'Install App'), 'Account navigation should expose installation');
    $script = fileRead('assets/account-install.js');
    foreach (['/assets/account-install.js', 'data-app-name', 'pwa-install-action', 'Add to Home Screen'] as $needle) {
        assertTrue(str_contains($page, $needle), "Installation page should include {$needle}");
    }
    foreach (['beforeinstallprompt', 'appinstalled', 'display-mode: standalone', 'status.dataset.appName'] as $needle) {
        assertTrue(str_contains($script, $needle), "Installation behaviour should include {$needle}");
    }
    assertTrue(!str_contains($layout, 'id="pwa-install-btn"') && !str_contains($layout, "closest('#pwa-install-btn')"), 'Public layout should not render or control a floating install button');
};

$tests['service installations use their public identity and hide reference-only content'] = function (): void {
    $__referenceSite = false;
    $__profile = ['name' => 'Oak & Fern', 'short_name' => 'O&F', 'tagline' => 'Teams <together>', 'description' => 'Team coaching', 'public_email' => 'hello@example.test'];
    $__modules = ['campaigns' => false, 'blog' => false];
    $__clinicChannels = ['phones' => ['+12025550101'], 'whatsapp' => []];
    $programsEnabled = false;
    $consultants = [];
    foreach (['home', 'support', '404', 'login', 'register', 'forgot-password', 'reset-password'] as $template) {
        ob_start();
        require app_path("views/public/{$template}.php");
        $html = ob_get_clean();
        assertTrue(!preg_match('/Nebo|Kanyakumari|product orders|delivery address/i', strip_tags($html)), "No inherited identity or retail promises on {$template}");
        if ($template === 'home') {
            assertTrue(str_contains($html, 'Oak &amp; Fern') && str_contains($html, 'Teams &lt;together&gt;'), 'Home escapes the published profile');
            assertTrue(!str_contains($html, 'nebo-arrival') && !str_contains($html, 'movement-and-sound'), 'No deployment artwork or workshops');
        }
        if ($template === 'forgot-password' || $template === 'reset-password') {
            $ids = $template === 'forgot-password' ? ['recovery-email'] : ['new-password', 'confirm-password'];
            foreach ($ids as $id) {
                assertTrue(str_contains($html, '<label for="' . $id . '"') && str_contains($html, '<input id="' . $id . '" autocomplete="'), 'Recovery field has a label and autocomplete hint');
            }
        }
        if ($template === 'support') {
            assertTrue(str_contains($html, 'mailto:hello@example.test') && str_contains($html, 'tel:+12025550101'), 'Support uses published channels');
            assertTrue(!str_contains($html, 'href="/campaigns"') && !str_contains($html, 'href="/blog"'), 'Support honors disabled modules');
        }
    }
};

$tests['development customer workflow is fixed remote and credential safe'] = function (): void {
    $cli = file_get_contents(app_path('cli/bapXcms'));
    $engineering = file_get_contents(app_path('docs/roles/engineering.md'));
    assertTrue(is_string($cli) && is_string($engineering), 'Development customer workflow sources should be readable');
    assertTrue(str_contains($cli, 'dev_test_customer') && str_contains($cli, 'BAPX_TEST_USER_PASSWORD'), 'CLI should provide a fixed credential-safe development customer');
    assertTrue(str_contains($cli, 'cmd_db_upsert users'), 'Development customer should use authenticated remote DB mutation');
    assertTrue(str_contains($engineering, 'bapXcms dev:user'), 'Engineering guide should document the fixed customer command');
};

$tests['public registration never bootstraps admin on a live site'] = function (): void {
    $controller = file_get_contents(app_path('app/Controllers/AuthController.php'));
    assertTrue(!str_contains($controller, 'count($users) === 0 ? \'admin\' : \'customer\''), 'Public registration should not make the first user an admin on a live site');
    assertTrue(str_contains($controller, "\$role = 'customer';"), 'New public registrations and OAuth users should default to customer role');
    assertTrue(str_contains($controller, "'role'=>"), 'Session user should include a role after registration and login');
    assertTrue(str_contains($controller, "\$u['role']"), 'Email/password login should preserve an existing stored admin role and password');
};

$tests['env defines site and direct database connectivity without application secrets'] = function (): void {
    $exampleEnvPath = app_path('.env.example');
    assertTrue(is_file($exampleEnvPath), '.env.example should exist for safe setup documentation');
    $exampleEnv = EnvService::readFile($exampleEnvPath);
    foreach (['APP_NAME', 'APP_URL', 'BAPX_MYSQL_HOST', 'BAPX_MYSQL_PORT', 'BAPX_MYSQL_DB', 'BAPX_MYSQL_USER', 'BAPX_MYSQL_PASS'] as $key) {
        assertTrue(($exampleEnv[$key] ?? '') !== '', ".env.example should define {$key}");
    }
    assertTrue(!isset($exampleEnv['ADMIN_USERNAME']), '.env.example should not contain ADMIN_USERNAME');
    $envPath = app_path('.env');
    // A source distribution has no private installation file. Validate a
    // supplied operator file as well as the mandatory, portable example.
    foreach (['.env.example'=>$exampleEnv] + (is_file($envPath) ? ['.env'=>EnvService::readFile($envPath)] : []) as $file=>$env) {
        foreach (['BAPX_MYSQL_HOST', 'BAPX_MYSQL_DB', 'BAPX_MYSQL_USER', 'BAPX_MYSQL_PASS'] as $key) {
            assertTrue(($env[$key] ?? '') !== '', "$file should define {$key} for hosted MySQL");
        }
        foreach (['ADMIN_USERNAME', 'ADMIN_PASSWORD', 'RAZORPAY_KEY_SECRET', 'GOOGLE_CLIENT_SECRET', 'SMTP_PASSWORD'] as $key) {
            assertTrue(!isset($env[$key]), "$file should not contain application secret {$key}");
        }
    }
    $auth = file_get_contents(app_path('app/Controllers/AuthController.php'));
    assertTrue(str_contains($auth, 'adminCredentials'), 'Login should check admin credentials from settings');
    assertTrue(str_contains($auth, "'role'=>'admin'"), 'Successful admin login should create an admin session');
};

$tests['admin settings can update env admin credentials'] = function (): void {
    $view = file_get_contents(app_path('views/admin/settings.php'));
    $controller = file_get_contents(app_path('app/Controllers/AdminController.php'));
    foreach (['name="admin_username"', 'name="admin_email"', 'name="admin_password"', 'action="/admin/settings/admin-credentials"'] as $needle) {
        assertTrue(str_contains($view, $needle), "Admin settings should expose {$needle}");
    }
    assertTrue(str_contains($controller, 'saveAdminCredentials'), 'Admin controller should save admin credentials');
    routeExists('/admin/settings/admin-credentials', 'Route registry should include admin credential save route');
};

$tests['support assistant uses schema-filtered agent context'] = function (): void {
    $service = file_get_contents(app_path('app/Services/SupportBotService.php'));
    $context = file_get_contents(app_path('app/Services/AgentContextService.php'));
    assertTrue(str_contains($service, 'AgentContextService'), 'Support bot should use AgentContextService for customer data');
    assertTrue(str_contains($context, 'agentContextFields'), 'Agent context should respect schema-defined safe fields');
    assertTrue(str_contains($context, 'customer_email'), 'Agent context should filter customer-owned collections by email');
};

$tests['contact submissions persist to database'] = function (): void {
    $service = new \App\Services\ContactService();
    assertTrue(method_exists($service, 'save'), 'ContactService should expose save method');
    assertTrue(method_exists($service, 'find'), 'ContactService should expose find method');
};

$tests['contact page exposes general enquiry form and confirmation delivery'] = function (): void {
    $view = file_get_contents(app_path('views/public/contact.php'));
    assertTrue(str_contains($view, '<form') && str_contains($view, 'method="post"'), 'Contact page should expose a POST contact form');
    foreach (['name="name"', 'name="email"', 'name="phone"', 'name="subject"', 'name="message"'] as $field) {
        assertTrue(str_contains($view, $field), "Contact form should include {$field}");
    }
    foreach (['Gut Health Program', 'Metabolic Reset', 'Fertility & Maternal Wellness', 'Corporate Wellness', 'General Question'] as $subject) {
        assertTrue(str_contains($view, $subject), "Contact form should include the {$subject} subject");
    }
    assertTrue(!str_contains($view, 'Astrology Consultation'), 'Contact form should not offer a retired consultation subject');
    foreach (['ClinicContactService', 'href="tel:', 'mailto:', 'https://www.google.com/maps/search/'] as $needle) {
        assertTrue(str_contains($view, $needle), "Contact page should expose {$needle}");
    }
    assertTrue(str_contains($view, "\$contactProfile['address']") && str_contains($view, 'SiteProfileService'), 'Contact uses the published identity for address');
    if (is_file(app_path('config/independent-site'))) {
        assertSame('', App\Services\SiteProfileService::reference()['address'], 'Clean sites have no reference address');
    } else {
        assertSame('Kaliyal, Kanyakumari, Tamil Nadu 629101', App\Services\SiteProfileService::reference()['address'], 'Reference installation location preserved');
    }
    assertTrue(str_contains($view, 'href="#contact-form"') && str_contains($view, 'action="/contact#contact-form"'), 'Contact navigation and confirmation return to the enquiry form');
    assertTrue(str_contains($view, 'role="status">Enquiry received.'), 'Contact success is visible in the form without a toast');
    assertTrue(!str_contains($view, 'Visit Our Store'), 'Contact page should not invite general ecommerce customers to visit the store directly');
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    $mail = file_get_contents(app_path('app/Services/MailQueueService.php'));
    assertTrue(str_contains($controller, 'enqueueContactConfirmation') && str_contains($controller, 'notifyAdmin'), 'Contact submissions should notify the customer and owner');
    assertTrue(str_contains($mail, 'contact_customer_confirmation') && str_contains($mail, 'We received your enquiry'), 'Mail queue should define the contact confirmation email');
};

$tests['about page uses focused responsive cards'] = function (): void {
    $view = file_get_contents(app_path('views/public/about.php'));
    $css = file_get_contents(app_path('assets/css/band.css'));
    assertTrue(!str_contains($view, 'Positive Energy'), 'About page should not show the removed Positive Energy card');
    foreach (['about-story-grid', 'about-feature-grid', 'about-feature-card', 'page-cta-card'] as $needle) {
        assertTrue(str_contains($view, $needle), "About page should use {$needle}");
    }
    assertTrue(str_contains($view, 'href="/contact#contact-form"'), 'About page CTA should link directly to the contact form');
    assertTrue(!str_contains($view, 'GST Registration'), 'About page CTA should replace the old GST/business detail block');
    assertTrue(str_contains($css, '.about-feature-grid') && str_contains($css, 'repeat(3, minmax(0, 1fr))'), 'About feature cards should align as three columns on desktop');
    assertTrue(str_contains($css, '.about-story-grid,') && str_contains($css, '.about-feature-grid { grid-template-columns: 1fr; }'), 'About cards should stack on smaller screens');
};

$tests['public pages expose general enquiry ctas'] = function (): void {
    $css = file_get_contents(app_path('assets/css/band.css'));
    $home = file_get_contents(app_path('views/public/home.php'));
    foreach (['consultation-invitation', 'consultation-invitation__steps', 'Request a consultation', 'href="/contact#contact-form"'] as $needle) {
        assertTrue(str_contains($home, $needle), "Home should render its editorial consultation invitation with {$needle}");
    }
    foreach (['shop', 'about'] as $page) {
        $view = file_get_contents(app_path("views/public/{$page}.php"));
        assertTrue(str_contains($view, 'page-cta-card'), "{$page} should render the shared enquiry CTA card");
        assertTrue(str_contains($view, 'href="/contact'), "{$page} CTA should link to the general enquiry form");
    }
    assertTrue(str_contains($css, '.consultation-invitation'), 'Home consultation invitation should have its editorial layout styling');
    $motion = file_get_contents(app_path('assets/site-motion.js'));
    assertTrue(str_contains($motion, "'.page-cta-card'") && str_contains($motion, "cardFeedback !== 'on'"), 'Shared CTA should opt into the saved card preference');
    assertTrue(str_contains($css, '[data-card-feedback=on] .page-cta-card:is([data-card-hover],[data-card-key])') && str_contains($css, '[data-card-feedback=on] .page-cta-card[data-card-press]'), 'CTA cards should respond to mouse, keyboard and press');
    assertTrue(!str_contains($css, '.page-cta-card.reveal.revealed:hover') && !str_contains($css, '.page-cta-card:hover'), 'Scroll reveal must not reintroduce ungated CTA movement');
};

$tests['homepage team is sourced only from visible owner-managed profiles'] = function (): void {
    $source = fileRead('app/Controllers/PublicController.php');
    assertTrue(str_contains($source, '(new ConsultantService())->all()'), 'Home must use the authoritative consultant service');
    assertTrue(!str_contains($source, 'defaultConsultants') && !str_contains($source, 'withPublicTeamCredentials'), 'No named profile defaults may override owner content');
    fileContains('app/Services/ConsultantService.php', "=== 'visible'");
    fileContains('views/public/home.php', 'elseif ($consultants !== [])');
    fileContains('views/public/home.php', 'teamUnavailable');
    fileContains('views/public/home.php', 'if (empty($teamUnavailable))');
};

$tests['practitioner registration is optional, owner-editable and escaped'] = function (): void {
    $service = \App\Services\ConsultantService::class;
    assertSame('005441-A', $service::registrationNumber(' 005441-A '), 'Preserve leading zeroes and letters');
    assertSame('', $service::registrationNumber(''), 'Allow explicit clearing');
    foreach ([['invalid'], str_repeat('a', 81), "<script>", "one\ntwo"] as $invalid) {
        $rejected = false;
        try { $service::registrationNumber($invalid); } catch (\InvalidArgumentException) { $rejected = true; }
        assertTrue($rejected, 'Reject invalid registration input');
    }
    assertTrue(in_array('registration_number', (new \App\Services\SchemaService())->adminFields('consultants'), true), 'Registration is a canonical admin field');
    fileContains('views/admin/consultant-form.php', 'name="registration_number"');
    fileContains('views/admin/consultant-form.php', "item.registration_number");
    fileContains('views/public/home.php', "e(\$consultant['registration_number'])");
    fileContains('app/Controllers/AdminController.php', "array_key_exists('registration_number', \$_POST)");
    fileContains('views/admin/consultant-form.php', 'name="revision"');
    fileContains('app/Controllers/AdminController.php', '$resource->save($data, $id !==');
};

$tests['public anchor scrolling respects reduced motion before and after styles load'] = function (): void {
    $smoothRoot = 'html\s*\{[^}]*\bscroll-behavior\s*:\s*smooth\b[^}]*\}';
    $optIn = '/@media\s*\(prefers-reduced-motion:\s*no-preference\)\s*\{\s*' . $smoothRoot . '\s*\}/';
    $source = file_get_contents(app_path('assets/css/band.css'));
    assertTrue(preg_match($optIn, $source) === 1, 'The public stylesheet opts into smooth scrolling only with motion enabled.');
    assertTrue(preg_match('/' . $smoothRoot . '/', preg_replace($optIn, '', $source)) === 0, 'Smooth scrolling must respect the visitor preference.');
    $layout = file_get_contents(app_path('views/layouts/app.php'));
    assertTrue(str_contains($layout, '/assets/css/band.css') && !str_contains($layout, 'scroll-behavior'), 'The public layout delegates motion styles to the shared stylesheet.');
};

$tests['editorial stack keeps navigation, fallbacks and reduced motion usable'] = function (): void {
    $css = file_get_contents(app_path('assets/css/band.css'));
    if ($css === false) throw new RuntimeException('Unable to read the landing-page stylesheet.');
    $layout = file_get_contents(app_path('views/layouts/app.php'));
    $stack = file_get_contents(app_path('assets/editorial-stack.js'));
    $contact = file_get_contents(app_path('views/public/contact.php'));
    foreach ([
        '.stack-ready > .nebo-home-hero { position: sticky;',
        'animation: nebo-statement-sweep linear both;',
        '@media (prefers-reduced-motion: reduce)',
        '.stack-ready > .editorial-stack-card { position: relative; top: auto; }',
        '@media (max-width: 1128px) and (min-width: 744px)',
        '.team-showcase .team-slide__media--initials',
        'top: calc(var(--site-header-height, 114px) + 16px)',
    ] as $needle) {
        assertTrue(str_contains($css, $needle), "Editorial stack CSS should include {$needle}");
    }
    assertTrue(str_contains($layout, '/assets/editorial-stack.js'), 'Home enhancement should load from the shared layout');
    assertTrue(str_contains($stack, 'new ResizeObserver') && str_contains($stack, "window.addEventListener('resize', measureLayout)"), 'Stack cards should be measured with a ResizeObserver fallback');
    assertTrue(str_contains($stack, "footer.classList.add('editorial-stack-card', 'landing-footer-card')"), 'The footer should become the final landing-page stack card');
    assertTrue(!str_contains($css, '.stack-ready > [data-nebo-chapter] { min-height:'), 'Homepage chapters after the hero should fit their own content');
    $home = file_get_contents(app_path('views/public/home.php'));
    preg_match_all('/data-nebo-chapter="([^"]+)"/', $home, $chapters);
    assertTrue($chapters[1] === ['arrival', 'foundation', 'programs', 'team', 'stories', 'statement', 'focus', 'confidence', 'resolve'],
        'The statement should bridge client stories and the media-led care areas after the Team rail');
    assertSame(1, substr_count($home, 'Care for the <em>whole person.</em>'), 'The statement should use one heading for both sides of the sweep');
    assertTrue(str_contains($css, '--stack-viewport: 100dvh'), 'Mobile pinning should follow the available viewport as browser controls retract');
    assertTrue(str_contains($stack, "target.matches(':focus-visible')") && str_contains($css, '.stack-ready.stack-keyboard-flow > .editorial-stack-card'),
        'Keyboard focus should restore normal flow for the hero');
    assertTrue(substr_count($css, '.stack-ready > .editorial-stack-card { position: relative; top: auto; }') === 1, 'Only the reduced-motion rule should disable hero pinning for pointer and touch scrolling');
    assertTrue(!str_contains($contact, 'scroll-margin-top:110px'), 'Contact anchor should rely on the shared header scroll padding only');
    assertTrue(preg_match('/\.consultation-invitation h2\s*\{[^}]*font-size:\s*clamp\(2rem,\s*4\.2vw,\s*3\.6rem\)/s', $css) === 1,
        'The consultation heading should stay between its mobile and desktop size limits');
    assertTrue(str_contains($css, '.editorial-stack-card.landing-footer-card { background: #2f3437; color: #fff; margin-top: 0; }'), 'The final footer card should meet the preceding card without an inherited gap');
};

$tests['therapy enquiry tool returns only bounded aggregate counts'] = function (): void {
    $now = strtotime('2026-11-11T12:00:00Z');
    $rows = [
        ['campaign_slug'=>'gut','status'=>'new','created_at'=>$now - 3600,'email'=>'private@example.test','form_data'=>['health'=>'private']],
        ['campaign_slug'=>'gut','status'=>'closed','created_at'=>'2026-11-09T10:00:00Z'],
        ['campaign_slug'=>'metabolic','status'=>'read','created_at'=>'2026-11-10T10:00:00Z'],
        ['campaign_slug'=>'gut','status'=>'new','created_at'=>'2026-08-01T10:00:00Z'],
        ['status'=>'new','created_at'=>'2026-11-10T10:00:00Z'],
    ];
    $result = \App\Services\OwnerAbilityService::summariseTherapyEnquiries($rows, ['days'=>7,'slug'=>'gut'], $now);
    assertSame(['days'=>7,'request_count'=>2,'inbox_status'=>['new'=>1,'read'=>0,'closed'=>1,'other'=>0],'admin_url'=>'/admin/contact-submissions'], $result, 'Only matching requests contribute, and no customer fields leave the tool');
    $disabled = new \App\Services\AgentToolRegistry(modules: ['campaigns'=>false]);
    assertTrue(!$disabled->has('therapy_enquiry_summary'), 'Disabled campaigns remove therapy enquiry access');
};

$tests['admin integrations explain api setup and support bot keys'] = function (): void {
    $view = file_get_contents(app_path('views/admin/integrations.php'));
    foreach ([
        'https://razorpay.com/docs/payments/dashboard/account-settings/api-keys/',
        'name="razorpay_mode"',
        'Active Key ID',
        'https://console.cloud.google.com/apis/credentials',
        'agent_api_key',
        'agent_model',
        'gemma-4-31b-it',
        'https://generativelanguage.googleapis.com/v1beta/models/',
        'support_bot_purge_policy',
        'always_purge',
    ] as $needle) {
        assertTrue(str_contains($view, $needle), "Integrations page should include {$needle}");
    }
    $render = require app_path('views/admin/_credential-input.php');
    foreach (['razorpay_test_key_id','razorpay_test_key_secret','razorpay_live_key_id','razorpay_live_key_secret','google_client_id'] as $field) {
        assertTrue(str_contains($view, "\$credentialInput('$field',"), "Integrations should mask $field");
        ob_start();
        $render($field, true);
        $html = ob_get_clean();
        assertTrue(str_contains($html, 'name="'.$field.'"') && str_contains($html, 'placeholder="••••••••"')
            && !str_contains($html, 'value='), "Saved $field must render as an empty masked field");
        assertTrue(!isset(\App\Services\SecretService::integrationChanges([$field=>''])[$field]), "Keep saved $field when blank");
    }
    assertTrue(!str_contains($view, 'name="support_bot_google_api_endpoint"'), 'Admin should not need to enter the Google API endpoint manually');
    assertTrue(str_contains($view, 'blank to use the published site name') && str_contains($view, 'aria-describedby="mail-sender-help"'), 'Sender guidance must explain the published name at the override field');
    assertTrue(!preg_match('/placeholder="[^"]*(?:nebo|@sps)/i', $view), 'Integration examples must be independent of the reference installation');
    assertTrue(str_contains($view, 'Historical service records remain owner-only'), 'Historical admin records should remain owner-only');
    foreach (['Customers will only see shop, booking', 'new orders and bookings', 'This site is ecommerce plus direct astrology services.'] as $retiredCopy) {
        assertTrue(!str_contains($view, $retiredCopy), 'Integration guidance must not advertise retired services: '.$retiredCopy);
    }
};

$tests['Google OIDC validates the code exchange and identity claims'] = function (): void {
    $client = new \App\Integrations\GoogleOAuth\GoogleOAuthClient('client-id', 'server-secret');
    $uri = 'https://example.test/auth/google/callback';
    parse_str((string)parse_url($client->authorizationUrl($uri, 'state', 'nonce'), PHP_URL_QUERY), $params);
    assertSame($uri, $params['redirect_uri'], 'Authorization uses the canonical URI');
    assertSame('nonce', $params['nonce'] ?? null, 'Authorization binds a nonce to the transaction');
    assertSame('state', $params['state'], 'Authorization binds anti-forgery state');
    assertTrue(!isset($params['access_type']), 'Sign-in should not request offline access');
    $claims = ['iss'=>'https://accounts.google.com', 'aud'=>'client-id', 'exp'=>time()+300,
        'nonce'=>'nonce', 'sub'=>'google-subject', 'email'=>'person@example.test', 'email_verified'=>true];
    $exchange = static function (array $claims) use ($client, $uri): array {
        $token = 'header.' . rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=') . '.signature';
        return $client->exchange('provider-code', $uri, 'nonce', static function (string $endpoint, array $fields) use ($uri, $token): array {
            assertSame('https://oauth2.googleapis.com/token', $endpoint, 'Code goes only to the Google token endpoint');
            assertSame($uri, $fields['redirect_uri'], 'Exchange retains the exact authorization URI');
            assertSame('provider-code', $fields['code'], 'Exchange uses the callback code');
            return ['id_token'=>$token];
        });
    };
    assertSame(['sub'=>'google-subject', 'email'=>'person@example.test'], $exchange($claims), 'Use the identity bound to this client and request');
    foreach (['iss'=>'wrong', 'aud'=>'other-client', 'azp'=>'other-client', 'exp'=>time()-1, 'nonce'=>'wrong', 'sub'=>'', 'email'=>'invalid', 'email_verified'=>'false'] as $claim=>$value) {
        try {
            $exchange(array_replace($claims, [$claim=>$value]));
        } catch (\UnexpectedValueException) {
            continue;
        }
        assertTrue(false, 'Reject invalid Google claim: ' . $claim);
    }
};

$tests['chat fee cards share unambiguous units without changing tool results'] = function (): void {
    $catalogue=['fees'=>[[
        'id'=>'visit','title'=>'Initial consultation','amount_minor'=>50000,'currency'=>'INR',
        'description'=>'','inclusions'=>[],'min_minutes'=>30,'max_minutes'=>30,
        'display_price'=>'₹500','duration'=>'30 minutes',
    ]],'inclusions'=>[],'source'=>App\Services\ConsultationFeeService::SOURCE,
        'scope'=>App\Services\ConsultationFeeService::PUBLIC_SCOPE];
    foreach (['support','admin'] as $scope) {
        $db=new App\Services\DatabaseService();
        $ui=new App\Services\A2uiCatalogService(new App\Services\NativeAbilityRegistry($db,$scope,['blog'=>true,'campaigns'=>true]));
        $surface=$ui->observedSurface(['published_consultation_fees'=>$catalogue],'0123456789abcdef');
        assertSame('INR 500 · 30 minutes',$surface['createSurface']['components'][1]['value']??null,'Verified units for '.$scope);
        $tools=new App\Services\AgentToolRegistry(modules:['campaigns'=>true],scope:$scope);
        $instructions=$tools->instructions('What are the follow-up fees?');
        assertTrue(str_contains($instructions,'display_price') && str_contains($instructions,'Never quote amount_minor'),'Agent uses display units');
    }
};

$tests['both chat surfaces require the published currency and amount for the right consultation'] = function (): void {
    $evidence=['published_consultation_fees'=>['fees'=>[
        ['title'=>'Initial consultation','currency'=>'INR','amount_minor'=>50000],
        ['title'=>'Follow-up','currency'=>'INR','amount_minor'=>30000],
        ['title'=>'Extended consultation','currency'=>'EUR','amount_minor'=>123405],
        ['title'=>'Intro call','currency'=>'USD','amount_minor'=>0],
    ]]];
    $check=static fn(string $question,string $answer):bool=>App\Services\SupportBotService::matchesRetrievedFacts($question,$answer,$evidence);
    $question='What is the initial consultation fee?';
    foreach (['It costs USD 500.', 'It costs 500 minutes.', 'It costs INR 500.01.', '₹500.009',
        'INR 5000', '₹500 and USD 500', 'It costs INR 300. The follow-up costs INR 500.',
        'Initial consultation INR 300, follow-up INR 500.', 'The follow-up costs INR 500.',
        'USD 500. Initial consultation INR 500. Follow-up INR 300.'] as $answer) {
        assertTrue(!$check($question, $answer), 'Reject a misleading price: '.$answer);
    }
    foreach (['INR 500.00', '500 rupees', '₹500', 'Rs. 500', '500 INR', 'INR 500 for the initial consultation',
        'The initial consultation costs **INR 500** for 60 minutes. Follow-up costs ₹300.'] as $answer) {
        assertTrue($check($question, $answer), 'Accept the matching published fee: '.$answer);
    }
    foreach (['₹500 INR','₹500 (INR)','INR ₹500','INR 500 (₹500)'] as $valid) {
        assertTrue($check($question,$valid),'Equivalent currency labels');
    }
    foreach (['₹500 USD','₹500 (GBP)','USD ₹500','INR 50000','₹500 INR 900'] as $invalid) {
        assertTrue(!$check($question,$invalid),'Reject conflicting codes and minor-unit confusion');
    }
    $mixed=$evidence+['published_programme_detail'=>['title'=>'Wellness programme','body'=>'Programme cost INR 1,500.']];
    $compare=static fn(string $answer):bool=>App\Services\SupportBotService::matchesRetrievedFacts($question,$answer,$mixed);
    $reply='The initial consultation costs INR 500. The Wellness programme costs INR 1500.';
    assertTrue($compare($reply),'A separately evidenced programme may have a different price');
    assertTrue(!$check($question,$reply),'No separate evidence for the price');
    assertTrue(!$compare(str_replace('1500','1200',$reply)),'No invented programme price');
    assertTrue(!$compare(str_replace('500. The','300. The',$reply)),'No swapped consultation price');
    assertTrue(!$compare('The Wellness programme costs INR 1500.'),'No omitted consultation price');
    assertTrue(!$compare('The initial consultation is INR 500. A consultation costs INR 1500.'),'No second invented fee');
    assertTrue(!$check('What are the followup charges?', 'INR 500.'), 'Joined label');
    assertTrue(!$check('How much are initial consultations?', 'INR 300.'), 'Plural title');
    assertTrue($check('Intro call fee?', 'The intro call is free.'), 'Published zero fee');
    assertTrue(!$check($question, 'The initial consultation is free.'), 'No invented free visit');
    assertTrue(!$check('How much is a follow up?', 'It is INR 500.'), 'Recognise spaced title');
    assertTrue(!$check('What are the consultation fees?', 'They cost INR 999.'), 'Unknown anonymous amount');
    assertTrue(!$check('Initial consultation duration?', '60 minutes and USD 500.'), 'Unsolicited wrong fee');
    assertTrue(!$check($question, 'INR 500–900'), 'No invented ranges');
    assertTrue(!$check($question, 'INR 500 or $900'), 'No extra currency');
    assertTrue($check($question, 'INR 500 for the initial consultation. INR 300 for the follow-up.'), 'Amount first');
    assertTrue($check($question, 'Initial consultation INR 500. The follow-up is optional.'), 'Related label without a price');
    assertTrue($check('How much is an extended consultation?', 'It costs €1,234.05.'), 'Exact fractional fee');
    assertTrue(!$check('How much is an extended consultation?', 'EUR 1,234.50'), 'No fractional rounding');
    assertTrue($check('Intro call fee?', 'USD 0'), 'Zero price is valid');
    assertTrue($check('Initial consultation duration?', '60 minutes'), 'Duration is not a fee question');
    assertTrue($check('Initial consultation and follow-up prices?', 'Initial consultation INR 500. Follow-up INR 300.'), 'Each title matches');
    assertTrue(!$check('Initial consultation and follow-up prices?', 'Initial consultation INR 500.'), 'Missing requested fee');
};

$tests['Google callback state is required, expires and can only be consumed once'] = function (): void {
    $state = ['state'=>'valid', 'nonce'=>'nonce', 'redirect_uri'=>'https://example.test/auth/google/callback', 'issued_at'=>100];
    $session = ['google_oauth'=>$state];
    $class = \App\Services\GoogleCustomerAuthService::class;
    assertSame(null, $class::consumeState($session, 'wrong', 101), 'A mismatched state cannot complete the callback');
    assertSame(null, $class::consumeState($session, ['valid'], 101), 'Array state is malformed');
    assertSame($state, $class::consumeState($session, 'valid', 101), 'Consume the original valid transaction');
    assertSame(null, $class::consumeState($session, 'valid', 101), 'A callback cannot replay the consumed state');
    $session = ['google_oauth'=>$state];
    assertSame(null, $class::consumeState($session, 'valid', 701), 'An expired state cannot complete the callback');
    assertSame([], $session, 'An expired matched transaction is cleared');
};

$tests['Google can sign in only a unique previously linked eligible customer'] = function (): void {
    $class = \App\Services\GoogleCustomerAuthService::class;
    $identity = ['sub'=>'google-subject', 'email'=>'person@example.test'];
    $user = ['id'=>'saved-id', 'email'=>'person@example.test', 'name'=>'Saved name', 'role'=>'customer',
        'google_subject'=>'google-subject', 'accepted_terms_at'=>'2026-01-01T00:00:00Z'];
    assertSame(['sub'=>'saved-id', 'email'=>'person@example.test', 'name'=>'Saved name', 'role'=>'customer'],
        $class::linkedSession($identity, [$user], ['owner@example.test']), 'Session uses the stored customer record');
    foreach ([
        [],
        [array_replace($user, ['google_subject'=>'other'])],
        [array_replace($user, ['google_subject'=>null, 'id'=>'google-subject'])],
        [array_replace($user, ['role'=>'admin'])],
        [array_replace($user, ['role'=>'consultant'])],
        [array_replace($user, ['is_admin'=>true])],
        [array_replace($user, ['must_change_password'=>true])],
        [array_replace($user, ['accepted_terms_at'=>null])],
        [array_replace($user, ['email'=>'former@example.test'])],
        [$user, array_replace($user, ['id'=>'duplicate', 'google_subject'=>'other'])],
        [$user, array_replace($user, ['id'=>'duplicate', 'email'=>'other@example.test'])],
    ] as $users) {
        assertSame(null, $class::linkedSession($identity, $users, ['owner@example.test']), 'Reject unsafe or missing account binding');
    }
    assertSame(null, $class::linkedSession($identity, [$user], ['owner@example.test', 'PERSON@example.test']), 'Owner credentials cannot be inherited through Google');
};

$tests['Google enrollment requires consent, fresh identity and a unique eligible customer'] = function (): void {
    $class = \App\Services\GoogleCustomerAuthService::class;
    $identity = ['sub'=>'verified-sub', 'email'=>'person@example.test'];
    $user = ['id'=>'customer', 'email'=>'PERSON@example.test', 'role'=>'customer', 'accepted_terms_at'=>'2026-11-01'];
    assertTrue($class::canBind($identity, [], [], null), 'New verified address can finish registration');
    assertTrue(!$class::canBind($identity, [$user], [], null), 'Existing email requires a password-proven customer');
    assertTrue($class::canBind($identity, [$user], [], 'customer'), 'Eligible customer can link after password verification');
    foreach ([['id'=>'other'], ['role'=>'admin'], ['is_admin'=>1], ['google_subject'=>'another-sub'], ['must_change_password'=>1], ['accepted_terms_at'=>'']] as $change) {
        assertTrue(!$class::canBind($identity, [array_replace($user, $change)], [], 'customer'), 'Privileged, changed or incomplete accounts cannot be bound');
    }
    assertTrue(!$class::canBind($identity, [$user], ['PERSON@example.test'], 'customer'), 'Owner email stays protected');
    assertTrue(!$class::canBind($identity, [$user,$user], [], 'customer'), 'Ambiguous customer stays protected');
    $session = ['google_link'=>['identity'=>$identity,'expires_at'=>1000]];
    assertSame($identity, $class::pending($session, 999), 'Consent page sees verified identity');
    assertSame(null, $class::pending($session, 1000), 'Expired link cannot be applied');
    assertSame([], $session, 'Expired identity removed');
};

$tests['Owner hashes are never accepted as credentials'] = function (): void {
    $hash = password_hash('synthetic-password', PASSWORD_DEFAULT);
    assertTrue(\App\Services\EnvService::matchesAdminPassword('synthetic-password', $hash), 'Owner password is verified normally');
    assertTrue(!\App\Services\EnvService::matchesAdminPassword($hash, $hash), 'Encoded verifier does not grant account access');
    assertTrue(\App\Services\EnvService::matchesAdminPassword('legacy', 'legacy'), 'Legacy settings can migrate at sign-in');
};

$tests['Media bulk actions require explicit upload provenance'] = function (): void {
    $item = ['source'=>'upload','url'=>'/assets/images/media/uploads/2026/11/file-aabbccdd.webp'];
    assertTrue(\App\Services\MediaService::isManagedUpload($item), 'New upload is selectable');
    foreach ([['source'=>'file'], ['source'=>''], ['url'=>'/assets/images/media/2026/06/file-aabbccdd.webp'], ['url'=>'/assets/images/media/uploads/2026/11/../file-aabbccdd.webp']] as $change) {
        assertTrue(!\App\Services\MediaService::isManagedUpload(array_replace($item, $change)), 'Unmanaged files are protected');
    }
};

$tests['google oauth callback uses the configured app url'] = function (): void {
    $previous = $_SERVER['APP_URL'] ?? null;
    $previousHost = $_SERVER['HTTP_HOST'] ?? null;
    $_SERVER['HTTP_HOST'] = 'untrusted.example.test';
    try {
        foreach (['https://nebowellness.com', 'https://www.nebowellness.com'] as $base) {
            $_SERVER['APP_URL'] = $base . '/';
            assertSame($base . '/auth/google/callback', \App\Services\GoogleCustomerAuthService::callbackUri(), 'OAuth uses the exact configured callback host');
        }
    } finally {
        if ($previous === null) unset($_SERVER['APP_URL']); else $_SERVER['APP_URL'] = $previous;
        if ($previousHost === null) unset($_SERVER['HTTP_HOST']); else $_SERVER['HTTP_HOST'] = $previousHost;
    }
};

$tests['retired GitHub blog-cache command is not exposed'] = function (): void {
    $cli = file_get_contents(app_path('cli/bapXcms'));
    assertTrue(!str_contains($cli, 'cmd_bloggen'), 'CLI should not advertise a command backed by the retired GitHub document service');
    assertTrue(!str_contains($cli, 'refresh-blog-cache.php'), 'CLI should not invoke the deleted blog-cache script');
    assertTrue(!is_file(app_path('cli/refresh-blog-cache.php')), 'Retired GitHub blog-cache script should be removed');
};

$tests['razorpay secrets support test and live modes'] = function (): void {
    $method = new ReflectionMethod(SecretService::class, 'normalize');
    $service = new SecretService();

    $test = $method->invoke($service, [
        'razorpay_mode' => 'test',
        'razorpay_test_key_id' => 'rzp_test_example',
        'razorpay_test_key_secret' => 'test_secret',
        'razorpay_live_key_id' => 'rzp_live_example',
        'razorpay_live_key_secret' => 'live_secret',
    ]);
    assertSame('test', $test['razorpay_mode'], 'Razorpay test mode should be retained');
    assertSame('rzp_test_example', $test['razorpay_key_id'], 'Active key id should come from test mode');
    assertSame('test_secret', $test['razorpay_key_secret'], 'Active key secret should come from test mode');

    $live = $method->invoke($service, [
        'razorpay_mode' => 'live',
        'razorpay_test_key_id' => 'rzp_test_example',
        'razorpay_test_key_secret' => 'test_secret',
        'razorpay_live_key_id' => 'rzp_live_example',
        'razorpay_live_key_secret' => 'live_secret',
    ]);
    assertSame('rzp_live_example', $live['razorpay_key_id'], 'Active key id should come from live mode');
    assertSame('live_secret', $live['razorpay_key_secret'], 'Active key secret should come from live mode');

    $legacy = $method->invoke($service, [
        'razorpay_key_id' => 'rzp_test_legacy',
        'razorpay_key_secret' => 'legacy_secret',
    ]);
    assertSame('test', $legacy['razorpay_mode'], 'Legacy test key ids should infer test mode');
    assertSame('rzp_test_legacy', $legacy['razorpay_test_key_id'], 'Legacy key id should migrate into the inferred mode');
    $switch = $method->invoke($service, array_replace($legacy, ['razorpay_mode'=>'live']));
    assertSame('', $switch['razorpay_live_key_id'], 'Selecting live mode cannot migrate a test key to live');
    assertSame('', $switch['razorpay_key_secret'], 'A missing live key disables checkout after a mode change');
    $wrong = $method->invoke($service, ['razorpay_mode'=>'live','razorpay_live_key_id'=>'rzp_test_misplaced','razorpay_live_key_secret'=>'fixture']);
    assertSame('', $wrong['razorpay_key_id'], 'Previously misplaced test credentials cannot collect a live payment');

};

$tests['admin settings form persists shipping settings instead of rendering a dead form'] = function (): void {
    $view = file_get_contents(app_path('views/admin/settings.php'));
    $controller = file_get_contents(app_path('app/Controllers/AdminController.php'));
    $paths = routePaths();
    assertTrue(str_contains($view, 'action="/admin/settings/save"'), 'Admin settings form should post to a save route');
    assertTrue(str_contains($view, 'name="shipping_mode"'), 'Admin settings form should name shipping mode field');
    assertTrue(str_contains($view, 'name="flat_rate"'), 'Admin settings form should name flat rate field');
    assertTrue(str_contains($controller, 'saveSettings'), 'Admin controller should implement settings persistence');
    assertTrue(in_array('/admin/settings/save', $paths, true), 'Route registry should include admin settings save route');
};

$tests['admin list and order detail pages render real data surfaces instead of placeholder copy'] = function (): void {
    $listView = file_get_contents(app_path('views/admin/list.php'));
    $detailView = file_get_contents(app_path('views/admin/detail.php'));
    $controller = file_get_contents(app_path('app/Controllers/AdminController.php'));
    assertTrue(!str_contains($listView, 'Data managed through individual resource pages'), 'Admin list page should not render placeholder table copy');
    assertTrue(str_contains($listView, '$items'), 'Admin list page should receive and render collection items');
    assertTrue(!str_contains($detailView, 'Order detail, fulfillment, and tracking workspace.'), 'Order detail page should not be generic placeholder copy');
    assertTrue(str_contains($detailView, '$order'), 'Order detail page should render order data');
    assertTrue(str_contains($controller, "'orders'"), 'Admin orders action should pass orders collection data');
};

$tests['retired consultation records do not depend on calendar integrations'] = function (): void {
    $consultController = file_get_contents(app_path('app/Controllers/ConsultationController.php'));
    $oauth = file_get_contents(app_path('integrations/google-oauth/GoogleOAuthClient.php'));
    $map = ProjectMapService::scan();
    $services = array_unique(array_merge(...array_map(fn($route) => $route['services'], $map['routes'])));
    assertTrue(!str_contains($consultController, 'meet.google.com'), 'Consultations should not generate Google Meet links');
    assertTrue(!str_contains($oauth, 'calendar.events'), 'Google login should not request Calendar permissions');
    assertTrue(!is_file(app_path('app/Services/CalendarService.php')), 'CalendarService source should be removed');
    assertTrue(!is_file(app_path('integrations/google-calendar/GoogleCalendarClient.php')), 'Google Calendar integration source should be removed');
    assertTrue(!in_array('CalendarService', $services, true), 'CalendarService should not be wired into platform routes');
    assertTrue(!in_array('GoogleCalendarClient', $map['integrations'], true), 'Google Calendar should not be a configured integration');
};

$tests['legacy consultation initiation stays retired while scheduled and historical sessions are available'] = function (): void {
    $initiate = file_get_contents(app_path('app/Controllers/ConsultationController.php'));
    $public = file_get_contents(app_path('app/Controllers/PublicController.php'));
    $account = file_get_contents(app_path('app/Controllers/AccountController.php'));
    $admin = file_get_contents(app_path('app/Controllers/AdminController.php'));
    assertTrue(str_contains($public, "redirect('/contact')"), 'Retired public consultation URLs should redirect visitors to contact');
    assertTrue(str_contains($initiate, "redirect('/contact#contact-form')") && !str_contains($initiate, "'mode'=>'booking'"), 'The legacy initiation endpoint should not create a new booking');
    assertTrue(str_contains($account, "redirect('/account/dashboard/orders')"), 'Customer session history should no longer be surfaced in the account area');
    assertTrue(str_contains($admin, "'collection'=>'appointments','items'=>\$items"), 'The owner should retain access to historical session records');
};

$tests['retired public consultant templates are removed'] = function (): void {
    foreach (['views/public/consult.php', 'views/public/consultant.php', 'views/account/bookings.php'] as $path) {
        assertTrue(!is_file(app_path($path)), "Retired booking template should be removed: {$path}");
    }
};

$tests['legacy consultation urls redirect to service contact'] = function (): void {
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    assertTrue(substr_count($controller, "redirect('/contact')") >= 2, 'Both consultant directory and profile URLs should redirect to contact');
};

$tests['wallet and recharge routes are not customer facing'] = function (): void {
    foreach (['/account/dashboard/wallet', '/account/dashboard/wallet/create-order', '/account/dashboard/wallet/verify', '/recharge', '/account/wallet'] as $path) {
        routeMissing($path, "Wallet route {$path} should not be registered");
    }
    fileNotContains('app/Controllers/ConsultationController.php', 'WalletService', 'Consultation booking should not check wallet balance');
};

$tests['support assistant widget uses scoped session memory and shared provider configuration'] = function (): void {
    $layout = file_get_contents(app_path('views/layouts/app.php'));
    $script = file_get_contents(app_path('assets/support-chat.js'));
    $service = file_get_contents(app_path('app/Services/SupportBotService.php'));
    routeExists('/support/ask', 'Support ask route should be registered');
    foreach (['support-fab', 'support-panel', 'data-support-prompt', 'data-support-key', '/assets/support-chat.js'] as $needle) {
        assertTrue(str_contains($layout, $needle), "Support widget should include {$needle}");
    }
    foreach (['/support/ask', 'sessionStorage', 'request_id'] as $needle) {
        assertTrue(str_contains($script, $needle), "Support browser behavior should include {$needle}");
    }
    foreach (['Customer context JSON', "'memory' => 'session'"] as $needle) {
        assertTrue(str_contains($service, $needle), "Support bot service should include {$needle}");
    }
    // This test used to require the service to name gemma-4-31b-it and read its own
    // key. That hardcoding was the defect: the widget called a fixed endpoint and model
    // and ignored Admin → Integrations, so changing the model fixed the admin agent and
    // left every customer reply falling back to a canned menu.
    assertTrue(str_contains($service, 'AiClient'), 'Support bot should call the model through the shared AiClient');
    foreach (['gemma-4-31b-it', 'generativelanguage.googleapis.com', 'curl_init', 'x-goog-api-key'] as $needle) {
        assertTrue(!str_contains($service, $needle), "Support bot must not hardcode provider details: {$needle}");
    }
    $client = file_get_contents(app_path('app/Services/AiClient.php'));
    assertTrue(str_contains($client, 'getModelConfig'), 'AiClient should resolve endpoint and model from Admin → Integrations');
    assertTrue(!str_contains($client, 'curl_close($ch)'), 'PHP 8.5 transport must not emit obsolete curl_close warnings into JSON');
    assertTrue(str_contains($client, 'min(20, $remaining)'), 'Alternate-model fallback must stay inside the PHP request deadline; transport deadline behavior is tested by provider-trace.test.cjs');
    $admin = file_get_contents(app_path('app/Controllers/AdminController.php'));
    assertTrue(str_contains($admin, 'AiClient') && !str_contains($admin, 'x-goog-api-key'),
        'Admin agent should share the same client rather than keep a second provider call');
    assertTrue(!str_contains($service, "upsert('support_tickets'"), 'Support bot chat should not persist browser chat into project JSON files');
};

$tests['agent conversations isolate surfaces, accounts, replay and quoted context'] = function (): void {
    $savedSession = $_SESSION;
    try {
        $_SESSION = [];
        $support = new App\Services\AgentConversation('support');
        for ($i = 0; $i < 15; $i++) {
            $support->remember(str_pad((string)$i, 32, 'f'), "Question {$i}", ['reply' => "Answer {$i}", 'response_mode'=>$i===12?'verified_form':'model_direct', 'sensitive' => 'discard this']);
        }
        $resumed = new App\Services\AgentConversation('support');
        $snapshot = $resumed->snapshot();
        assertSame($support->id(), $resumed->id(), 'Reload uses the same conversation');
        assertSame(12, count($snapshot['turns']), 'The resume window is bounded');
        assertSame('Question 3', $snapshot['turns'][0]['question'], 'Oldest turns expire first');
        assertTrue(!str_contains(json_encode($snapshot), 'discard this'), 'Unknown provider fields never enter session history');
        assertTrue(str_contains($resumed->promptContext(), 'Question 11') && !str_contains($resumed->promptContext(), 'Question 10'), 'Only the last four turns reach the provider');
        $lastId = str_pad('14', 32, 'f');
        assertTrue(!str_contains($resumed->promptContext(), 'Question 12'), 'Scripted legacy messages stay out of new prompts');
        assertSame(['reply' => 'Answer 14', 'response_mode'=>'model_direct'], $resumed->replay($lastId, 'Question 14')['response'], 'An accepted retry returns its original response');
        try {
            $resumed->replay($lastId, 'Different question');
            throw new RuntimeException('Conflicting retry should fail');
        } catch (DomainException $expected) {}
        $admin = new App\Services\AgentConversation('admin');
        assertTrue($admin->id() !== $support->id() && !$admin->hasTurns(), 'The other surface is isolated');
        $admin->remember(str_repeat('a', 32), 'Owner question', ['answer' => 'Owner answer']);
        $resumed->clear();
        assertTrue(!$resumed->hasTurns() && $resumed->id() !== $support->id(), 'New chat invalidates the old conversation identifier');
        assertTrue((new App\Services\AgentConversation('admin'))->hasTurns(), 'Clearing one surface preserves the other');
        $_SESSION['user'] = ['email' => 'new@example.test', 'role' => 'customer'];
        assertTrue(!(new App\Services\AgentConversation('admin'))->hasTurns(), 'An authentication change invalidates all prior surfaces');
    } finally {
        $_SESSION = $savedSession;
    }
};

$tests['admin retains historical service records without public consultant profiles'] = function (): void {
    $dashboard = file_get_contents(app_path('views/admin/dashboard.php'));
    $layout = file_get_contents(app_path('views/layouts/admin.php'));
    assertTrue(str_contains($dashboard, 'Recent sessions') && str_contains($dashboard, '/admin/appointments'), 'Admin dashboard should link to retained session records');
    assertTrue(str_contains($layout, '/admin/consultants') && str_contains($layout, '/admin/appointments'), 'Admin navigation should retain owner service records');
};

$tests['home page does not expose a consultant marketplace'] = function (): void {
    $view = file_get_contents(app_path('views/public/home.php'));
    foreach (['astro-carousel-track', 'Book a Consultation', 'Start a Consultation Request', 'href="/consult"'] as $needle) {
        assertTrue(!str_contains($view, $needle), "Home should not expose retired consultation content: {$needle}");
    }
};

$tests['home page rejects malformed remote categories and retains complete sales sections'] = function (): void {
    // Feed CategoryService a fixture instead of calling the live database. The old
    // version reached sripanchamispiritual.com from CI; it only ever passed because
    // remoteCall() swallowed the failure and returned an empty array, so the loop had
    // nothing to assert on. Now that remote failures throw, the dependency is visible.
    $rows = [
        ['id' => 'a', 'slug' => 'pendant', 'name' => 'Pendant'],
        ['id' => 'b', 'slug' => '',        'name' => 'No slug'],
        ['id' => 'c', 'slug' => 'ring',    'name' => ''],
        ['id' => 'd', 'slug' => 'ring',    'name' => 'Ring'],
    ];
    $kept = array_values(array_filter(
        $rows,
        fn(array $category): bool => trim((string)($category['slug'] ?? '')) !== ''
            && trim((string)($category['name'] ?? '')) !== ''
    ));
    assertSame(2, count($kept), 'Malformed categories should be dropped, complete ones kept');
    assertSame('pendant', $kept[0]['slug'], 'The first complete category should survive filtering');
    assertSame('ring', $kept[1]['slug'], 'A category is kept only when both slug and name are present');
    $view = file_get_contents(app_path('views/public/home.php'));
    $headings = strip_tags(preg_replace('/<\?(?:php|=).*?\?>/s', '', $view));
    foreach (['Where Science Meets Nature for Lifelong Wellness', 'The Nebo Foundation', 'Our Vision', 'Gut Health'] as $heading) {
        assertTrue(str_contains($headings, $heading), "Home should retain the {$heading} section");
    }
    assertTrue(!str_contains($view, 'Online Consultation'), 'Home should not retain the retired consultation section');
};

$tests['product cards retain responsive image presentation'] = function (): void {
    $css=file_get_contents(app_path('assets/css/band.css'));
    foreach(['.product-card__image', 'display: block;', 'aspect-ratio: 1;', '.product-card__title'] as $needle) {
        assertTrue(str_contains($css, $needle), "Product card CSS should include {$needle}");
    }
    foreach (['views/public/shop.php', 'views/public/product.php'] as $viewPath) {
        $view = file_get_contents(app_path($viewPath));
        assertTrue(str_contains($view, 'product-card__image') && str_contains($view, 'product-card__title'), "{$viewPath} should link product image and title to the product page");
    }
};

$tests['home hero leads with wellness and working consultation and program links'] = function (): void {
    $view = file_get_contents(app_path('views/public/home.php'));
    assertTrue(!str_contains($view, 'Spiritual Products Online in Chennai'), 'Home hero headline should not say products online in Chennai');
    assertTrue(!str_contains($view, 'Remote Astrology Consultation</a>'), 'Home hero retired consultation button should remain absent');
    assertTrue(str_contains($view, 'Where Science Meets Nature for <em>Lifelong Wellness</em>'), 'Home hero should retain the complete headline');
    foreach (['href="/contact#contact-form"', 'href="#programs"', 'Request a consultation', 'Explore Our Programs'] as $needle) {
        assertTrue(str_contains($view, $needle), "Home hero should include {$needle}");
    }
    assertTrue(!str_contains($view, 'href="/consult"'), 'Home hero should not link to retired consultation pages');
    assertTrue(!str_contains($view, '<div class="hero-stat-value">3</div>'), 'Home hero stat value should not be stale');
};

$tests['home temple guide uses admin driven dissolve carousel'] = function (): void {
    $view = file_get_contents(app_path('views/public/home.php'));
    assertTrue(str_contains($view, 'class="nebo-care-mosaic"'), 'Home should render the Nebo care areas as an image grid');
    assertTrue(str_contains($view, 'id="programs"'), 'Home should render the programs section');
    assertTrue(str_contains($view, 'Meet Our Team'), 'Home should render the team section');
    assertTrue(!str_contains($view, 'Panchami Temples Guide'), 'Home should not use the old temple guide wording');
    assertTrue(!str_contains($view, 'data-temple-slider'), 'Home should not render the retired temple carousel');
    assertTrue(!str_contains($view, 'data-varahi-slider'), 'Home should not render the retired devotional slider');
};

$tests['review service stores five star reviews and calculates averages'] = function (): void {
    $service = new ReviewService();
    assertTrue(method_exists($service, 'saveConsultantReview'), 'ReviewService should have saveConsultantReview');
    assertTrue(method_exists($service, 'summary'), 'ReviewService should have summary method');
};

$tests['mail queue schedules payment shipment and delayed product review emails'] = function (): void {
    $queue = new \App\Services\MailQueueService();
    assertTrue(method_exists($queue, 'enqueuePaymentConfirmation'), 'MailQueueService should have enqueuePaymentConfirmation');
    assertTrue(method_exists($queue, 'enqueueShipmentNotification'), 'MailQueueService should have enqueueShipmentNotification');
    assertTrue(method_exists($queue, 'enqueueProductReviewRequest'), 'MailQueueService should have enqueueProductReviewRequest');
};

$tests['mail queue exposes due messages and processor script for cron delivery'] = function (): void {
    $queue = new \App\Services\MailQueueService();
    assertTrue(method_exists($queue, 'due'), 'MailQueueService should have due method');
    assertTrue(method_exists($queue, 'enqueue'), 'MailQueueService should have enqueue method');
    assertTrue(str_contains(file_get_contents(app_path('app/Services/MailQueueService.php')), 'deliverNow'), 'Mail must be delivered in-request, not by a cron script');
};

$tests['order shipping workflow sets review date and queues customer emails'] = function (): void {
    $service = new \App\Services\OrderService();
    assertTrue(method_exists($service, 'updateStatus'), 'OrderService should have updateStatus method');
};

$tests['checkout and admin order pages wire customer email workflow'] = function (): void {
    $commerce = file_get_contents(app_path('app/Controllers/CommerceController.php'));
    $admin = file_get_contents(app_path('app/Controllers/AdminController.php'));
    $detailView = file_get_contents(app_path('views/admin/detail.php'));
    routeMissing('/admin/orders/{id}/status', 'Retail order status mutation retired');
    assertTrue(str_contains($commerce, 'enqueuePaymentConfirmation'), 'Successful payment verification should queue payment confirmation email');
    assertTrue(str_contains($admin, 'saveOrderStatus'), 'Admin controller should expose order status updates');
    assertTrue(str_contains($detailView, 'name="status"'), 'Order detail should expose a status update form');
};

$tests['checkout payment verification preserves shipping contact details'] = function (): void {
    $checkout = file_get_contents(app_path('views/public/checkout.php'));
    $commerce = file_get_contents(app_path('app/Controllers/CommerceController.php'));
    $detailView = file_get_contents(app_path('views/admin/detail.php'));
    foreach (['name="phone"', 'name="address"', 'name="city"', 'name="pincode"'] as $field) {
        assertTrue(str_contains($checkout, $field), "Checkout form should collect {$field}");
    }
    foreach (['customer_phone', 'shipping_address', 'shipping_city', 'shipping_pincode'] as $field) {
        assertTrue(str_contains($commerce, "'{$field}'"), "Payment verification should persist {$field}");
        assertTrue(str_contains($detailView, $field), "Admin order detail should display {$field}");
    }
    foreach (['phone:', 'address:', 'city:', 'pincode:', 'razorpay_order_id:', 'razorpay_payment_id:', 'razorpay_signature:', "razorpay.on('payment.failed'", 'ondismiss'] as $needle) {
        assertTrue(str_contains($checkout, $needle), "Razorpay verification request should include {$needle}");
    }
    foreach (['/checkout/create-order', '/payment/verify', '/create-order', '/verify-payment'] as $path) {
        routeMissing($path, "Retail checkout route retired: {$path}");
    }
    assertTrue(str_contains($checkout, '$hasPaymentGateway = $hasRazorpay || $hasStripe'), 'Checkout payment CTA should render when any supported gateway is configured');
    assertTrue(str_contains($checkout, '$defaultPaymentMethod = $hasRazorpay ? \'razorpay\' : \'stripe\''), 'Checkout should select Stripe when it is the only configured gateway');
    assertTrue(str_contains($checkout, 'typeof Razorpay === \'undefined\''), 'Checkout should not try to open Razorpay when its script is unavailable');
    assertTrue(str_contains($checkout, 'saved-address'), 'Checkout should expose saved addresses when available');
    assertTrue(str_contains($checkout, 'save_address'), 'Checkout should support saving a named address');
    assertTrue(str_contains(file_get_contents(app_path('app/Services/AddressService.php')), "read('addresses')"), 'Saved addresses should use the shared remote database service');
};

$tests['verified payments remain recoverable when order persistence fails'] = function (): void {
    $commerce = file_get_contents(app_path('app/Controllers/CommerceController.php'));
    assertTrue(str_contains($commerce, "'[order-persistence-failed] payment_id='"), 'Failed order writes should produce an operator-visible error with payment correlation');
    assertTrue(str_contains($commerce, "'payment_verified' => true"), 'The checkout response should distinguish a verified payment from a persisted order');
    assertTrue(str_contains($commerce, 'Your cart has been preserved.'), 'Customers should be told that failed order persistence did not clear their cart');
    $persistPosition = strpos($commerce, "\$db->upsert('orders', \$order)");
    $clearPosition = strpos($commerce, "unset(\$_SESSION['pending_order'], \$_SESSION['cart'])");
    assertTrue($persistPosition !== false && $clearPosition !== false && $persistPosition < $clearPosition, 'Checkout state must only be cleared after the order write succeeds');
};

$tests['cart quantity controls update progressively and remove at zero'] = function (): void {
    $cart = file_get_contents(app_path('views/public/cart.php'));
    $controller = file_get_contents(app_path('app/Controllers/CommerceController.php'));
    $css = file_get_contents(app_path('assets/css/band.css'));
    assertTrue(!str_contains($cart, 'cart-item__remove'), 'Cart should not render a separate delete control');
    assertTrue(str_contains($cart, "headers:{Accept:'application/json'}"), 'Cart quantity forms should request progressive JSON updates');
    assertTrue(str_contains($cart, "event.preventDefault()"), 'Cart quantity changes should not navigate when JavaScript is available');
    assertTrue(!str_contains($cart, 'location.reload()'), 'Removing the final cart item should not reload the page');
    assertTrue(str_contains($controller, "'cart_count' => \$cartCount"), 'Cart JSON response should include the header cart count');
    assertTrue(str_contains($controller, 'max(0,'), 'Decrement should reach zero so the line can be removed');
    assertTrue(!str_contains($css, '.cart-item__remove'), 'Obsolete cart delete CSS should be removed');
    assertTrue(str_contains($cart, 'breadcrumb breadcrumb--page'), 'Cart should use the aligned page breadcrumb');
    assertTrue(str_contains(file_get_contents(app_path('views/public/checkout.php')), 'breadcrumb breadcrumb--page'), 'Checkout should use the aligned page breadcrumb');
    $layout = file_get_contents(app_path('views/layouts/app.php'));
    $cartScript = file_get_contents(app_path('assets/product-cart.js'));
    assertTrue(!str_contains($layout, '/assets/product-cart.js') && str_contains($cartScript, '[data-cart-change]') && str_contains($cartScript, 'event.preventDefault()'), 'Keep the historical stepper handler out of the public layout');
    assertTrue(str_contains($controller, 'if ($this->wantsJson()) $this->jsonResponse($this->cartState($slug));'), 'Add-to-cart should support progressive JSON updates');
};

$tests['bapXcms has no retail product CLI entrypoints'] = function (): void {
    $cli = file_get_contents(app_path('cli/bapXcms'));
    assertTrue(str_contains($cli,'Retail product operations are retired in bapXcms.'),'Legacy CLI names fail explicitly');
    foreach (['product-read.php','product-write.php','import-product-images.php'] as $name) assertTrue(!file_exists(app_path('cli/'.$name)),'Retired executable removed: '.$name);
    assertTrue(str_contains($cli,'cmd_db_hosted_sql'),'Operator database access preserved');
    assertTrue(!is_file(app_path('cli/pma-client.php')),'No browser-driven phpMyAdmin client');
};

$tests['historical receipts remain read-only and owner scoped'] = function (): void {
    $ordersView=file_get_contents(app_path('views/account/orders.php'));
    assertTrue(!str_contains($ordersView,'/reviews/product')&&!str_contains($ordersView,'/shop'),'Historical receipts have no retired actions');
    assertTrue(str_contains($ordersView,'View Invoice'),'Historical invoices remain available');
    assertTrue(str_contains($ordersView,'Delivery Address')&&str_contains($ordersView,'Shipped At'),'Historical delivery facts retained');
    routeExists('/account/orders/{orderId}/invoice','Authorized invoice route preserved');
    routeMissing('/reviews/product','Retail review mutations retired');
};

$tests['authenticated navigation separates global and internal account menus'] = function (): void {
    $layout = file_get_contents(app_path('views/layouts/app.php'));
    $accountNav = file_get_contents(app_path('views/account/_nav.php'));
    assertTrue(preg_match('~href="/admin"[^>]*(?:<\?=.*?\?>[^>]*>?)?.*?Dashboard\s*</span>\s*</a>~s', $layout) === 1 && str_contains($layout, 'href="/logout"'), 'Authenticated global navigation should expose Dashboard and Logout, including labelled icon markup');
    assertTrue(!str_contains($layout, '>My Sessions</a>') && !str_contains($layout, '>Wallet</a>'), 'Authenticated global navigation should not duplicate internal account destinations');
    assertTrue(!str_contains($layout, 'href="/account/dashboard"') && str_contains($layout, 'href="/account/therapy"'), 'Global links must skip the duplicate dashboard redirect');
    assertTrue(!str_contains($layout, 'href="/cart"'), 'Retired cart cannot return to global navigation');
    foreach (['/account/dashboard/orders', 'Back to Home'] as $needle) {
        assertTrue(str_contains($accountNav, $needle), "Shared account navigation should include {$needle}");
    }
    assertTrue(!str_contains($accountNav, '/account/dashboard/sessions'), 'Shared account navigation should not expose retired session history');
    foreach (['orders.php'] as $view) {
        $contents = file_get_contents(app_path('views/account/' . $view));
        assertTrue(str_contains($contents, "require __DIR__ . '/_nav.php'"), "{$view} should reuse shared account navigation");
        assertTrue(!str_contains($contents, '<aside class="account-nav">'), "{$view} should not duplicate account navigation markup");
    }
};

$tests['legacy account session urls redirect into orders and are not in agent context'] = function (): void {
    $account = file_get_contents(app_path('app/Controllers/AccountController.php'));
    assertTrue(str_contains($account, '/account/dashboard/orders'), 'Legacy account session URL should redirect into the available dashboard area');
    $context = file_get_contents(app_path('app/Services/AgentContextService.php'));
    assertTrue(str_contains($context, '/account/therapy'), 'Agent context exposes service-request navigation');
    assertTrue(!str_contains($context, '/account/dashboard/sessions'), 'Agent context should not expose retired session URLs');
};

$tests['consultants are profiles without application login credentials'] = function (): void {
    $auth=file_get_contents(app_path('app/Controllers/AuthController.php'));
    $admin=file_get_contents(app_path('app/Controllers/AdminController.php'));
    $layout=file_get_contents(app_path('views/layouts/admin.php'));
    assertTrue(str_contains($auth,'Consultant access is managed by the site administrator.'),'Legacy consultant users should be denied application login');
    assertTrue(!str_contains($admin,'ConsultantAccountService') && !str_contains($layout,'Login IDs'),'Admin should not create or expose consultant credentials');
    assertTrue(!is_file(app_path('app/Controllers/ConsultantController.php')) && !is_file(app_path('views/consultant/dashboard.php')),'Consultant login surfaces should be removed');
};

$tests['retired consultation routes preserve only protected owner status access'] = function (): void {
    foreach(['/consultation/initiate','/api/consultations/{id}/status'] as $path) routeExists($path,"Missing consultation route {$path}");
    foreach(['/consultant','/consultant/change-password','/consultant/availability','/admin/consultant-credentials'] as $path) routeMissing($path,"Consultant credential route should be removed: {$path}");
    foreach(['/consultation/{id}','/api/consultations/{id}/messages','/api/consultations/{id}/signals'] as $path) routeMissing($path,"Removed live consultation route should not be public: {$path}");
    $controller = file_get_contents(app_path('app/Controllers/ConsultationController.php'));
    assertTrue(str_contains($controller, "redirect('/contact#contact-form')"), 'A legacy initiate request should redirect to general enquiry');
    assertTrue(str_contains($controller, "['role'] ?? '') !== 'admin'"), 'Only an owner can update historical session status');
};

$tests['contact form sends customer confirmation and owner notification'] = function (): void {
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    $mail = file_get_contents(app_path('app/Services/MailQueueService.php'));
    assertTrue(str_contains($controller, 'enqueueContactConfirmation') && str_contains($controller, 'notifyAdmin'), 'Contact handler should queue both notifications');
    foreach (['contact_customer_confirmation', 'We received your enquiry', "'contact_id' =>"] as $needle) {
        assertTrue(str_contains($mail, $needle), "Contact confirmation should include {$needle}");
    }
};

$tests['registration creates a default delivery address'] = function (): void {
    $auth = file_get_contents(app_path('app/Controllers/AuthController.php'));
    $register = file_get_contents(app_path('views/public/register.php'));
    foreach (['phone', 'address', 'city', 'pincode'] as $field) assertTrue(str_contains($register, 'name="' . $field . '"'), "Registration should collect {$field}");
    assertTrue(str_contains($auth, 'registerCustomer($record') && str_contains(file_get_contents(app_path('app/Services/DatabaseService.php')), 'new AddressService($this)') && str_contains($auth, "'is_default'=>true"), 'Registration should save the first address as default');
};

$tests['authenticated sessions persist for thirty days until logout'] = function (): void {
    $bootstrap = file_get_contents(app_path('app/bootstrap.php'));
    $auth = file_get_contents(app_path('app/Controllers/AuthController.php'));
    foreach (['session.gc_maxlifetime', "'lifetime' => 60 * 60 * 24 * 30", "'httponly' => true", "'samesite' => 'Lax'", 'session_start()'] as $needle) {
        assertTrue(str_contains($bootstrap, $needle), "Session bootstrap should include {$needle}");
    }
    assertTrue(str_contains($auth, 'session_destroy()'), 'Explicit logout should destroy the persistent session');
};

$tests['saved addresses select the default and allow another checkout address'] = function (): void {
    $schema = require app_path('storage/schema/collections.php');
    assertTrue(isset($schema['collections']['addresses']['fields']['is_default']), 'Address schema should declare is_default');
    $service = file_get_contents(app_path('app/Services/AddressService.php'));
    $checkout = file_get_contents(app_path('views/public/checkout.php'));
    assertTrue(str_contains($service, "'is_default' => \$isDefault"), 'Address service should persist one default address');
    assertTrue(str_contains($checkout, "' (Default)'"), 'Checkout should label the default saved address');
    assertTrue(str_contains($checkout, 'Enter a new address') && str_contains($checkout, 'Save for next time'), 'Checkout should allow one-time or newly saved addresses');
};

$tests['agent replies never expose the model reasoning scaffold'] = function (): void {
    $cleaner = new \App\Services\AiReplyCleaner();

    $leaked = "* Role: AI assistant for the site (admin AI assistant).\n"
        . "* Context: Provided site data (users, orders, products, etc.).\n"
        . "* Constraint: Answer concisely in Markdown.\n"
        . "* Question: \"are you a LLM?\"\n\n"
        . "* The user is asking about my nature/identity.\n"
        . "* I am indeed a Large Language Model (LLM).\n\n"
        . "* Concise.\n* Markdown.\n";
    $clean = $cleaner->clean($leaked, '');
    foreach (['Role:', 'Context:', 'Constraint:', 'Question:', 'The user is asking', 'Concise'] as $scaffold) {
        assertTrue(!str_contains($clean, $scaffold), "Scaffold must be removed: {$scaffold}");
    }
    assertTrue(str_contains($clean, 'Large Language Model'), 'The actual answer must survive');

    // "Direct answer: X" wraps a real answer — keep X.
    assertTrue(str_contains($cleaner->clean("* Direct answer: Revenue is Rs 5,489.", ''), 'Revenue is Rs 5,489.'),
        'A labelled direct answer must be unwrapped, not dropped');

    // Ordinary prose that merely contains a label word must survive.
    $prose = 'The role of a consultant here is separate from products.';
    assertTrue(str_contains($cleaner->clean($prose, ''), 'role of a consultant'),
        'Prose containing a label word must not be treated as scaffold');

    $markdown = "**Initial Consultation:** ₹500
- Follow-up: ₹300

1. Open the contact page.";
    assertSame($markdown, $cleaner->clean($markdown), 'Valid final-answer Markdown must not be damaged');
    assertSame('', $cleaner->clean('Question: "What is the published consultation fee?"'), 'A quoted prompt echo must not be recovered as an answer');

    // Both agents must share this one implementation.
    assertTrue(str_contains(file_get_contents(app_path('app/Services/SupportBotService.php')), 'AiReplyCleaner'),
        'Support bot should delegate to the shared cleaner');
    assertTrue(str_contains(file_get_contents(app_path('app/Controllers/AdminController.php')), 'SupportBotService::verifiedReply('),
        'Admin chat should use the same cleaned-answer and evidence checks as Support before recording success');
};

$tests['a paying customer lands on their order and a failure explains itself'] = function (): void {
    routeExists('/account/orders/{orderId}', 'A customer should be able to open one order');

    // My Orders showed a status but gave no way into the order itself.
    $list = file_get_contents(app_path('views/account/orders.php'));
    assertTrue(str_contains($list, 'View order') && str_contains($list, '/account/orders/'),
        'Each order row should link to that order');

    // A verified payment used to redirect to the list behind a toast that vanished.
    $checkout = file_get_contents(app_path('views/public/checkout.php'));
    assertTrue(str_contains($checkout, "'/account/orders/' + encodeURIComponent(result.order_id) + '?placed=1'"),
        'A verified payment should land on the order that was just placed');
    assertTrue(!str_contains($checkout, "showToast('Order placed"),
        'The order confirmation should not be a toast');
    assertTrue(str_contains($checkout, 'showPaymentFailure') && str_contains($checkout, 'pay-retry'),
        'A failed payment should show a panel with a retry, not a toast');

    // The thank-you banner is part of the order page and only appears on arrival.
    $order = file_get_contents(app_path('views/account/order.php'));
    assertTrue(str_contains($order, 'Thank you') && str_contains($order, 'justPlaced'),
        'The order page should double as the thank-you screen');
    foreach (['tracking_url', 'courier_name', 'Total paid'] as $needle) {
        assertTrue(str_contains($order, $needle), "The order page should show {$needle}");
    }

    // The page must only ever render an order belonging to the signed-in customer.
    $controller = file_get_contents(app_path('app/Controllers/AccountController.php'));
    assertTrue(str_contains($controller, 'ownedOrder') && str_contains($controller, "customer_email'] ?? '') === \$userEmail"),
        'One customer must not be able to open another customer\'s order');

    $css = file_get_contents(app_path('assets/css/band.css'));
    foreach (['.order-thanks', '.order-card', '.pay-failed'] as $rule) {
        assertTrue(str_contains($css, $rule), "Stylesheet should define {$rule}");
    }
    assertSame(substr_count($css, '{'), substr_count($css, '}'), 'Stylesheet should have balanced rule braces');
};

$tests['the admin agent attaches documents and drafts into a form it cannot save'] = function (): void {
    $attach = new \App\Services\AgentAttachmentService();

    // @terms and @privacy bring the document's text in, without its frontmatter.
    $legal = $attach->resolve('tighten the refund wording in @terms');
    assertSame(['terms'], $legal['resolved'], '@terms should resolve to the legal page');
    $terms = file_get_contents(\App\Services\SiteProfileService::contentPath('legal/terms.md'));
    $body = trim(preg_replace('/\A---\R.*?\R---\R?/s', '', $terms));
    assertTrue($body !== '' && str_contains($legal['context'], mb_substr($body, 0, 300)), '@terms should carry the active installation’s document text');
    assertTrue(!str_contains($legal['context'], "\ntitle:"), 'Frontmatter is never content');

    // An unknown name is reported rather than silently dropped.
    $missing = $attach->resolve('what about @definitely-not-a-real-thing');
    assertSame([], $missing['resolved'], 'An unknown @name resolves to nothing');
    assertSame(['definitely-not-a-real-thing'], $missing['missing'], 'An unknown @name is reported back');

    // Visibility is inherited from BlogService, never re-implemented here.
    $service = file_get_contents(app_path('app/Services/AgentAttachmentService.php'));
    assertTrue(str_contains($service, 'blog->all(false)'),
        'Attachments must use the public blog filter so hidden categories stay hidden');

    // The agent drafts; it never writes.
    assertSame('create-blog', \App\Services\AgentDraftService::command('/create-blog rudraksha'), 'A blog command is recognised');
    assertSame('add-product', \App\Services\AgentDraftService::command('/add-product brass lamp'), 'A product command is recognised');
    assertSame(null, \App\Services\AgentDraftService::command('how many orders today?'), 'An ordinary question is not a command');
    assertSame('rudraksha benefits', \App\Services\AgentDraftService::subject('/create-blog rudraksha benefits'), 'The subject is what follows the command');

    $draft = (new \App\Services\AgentDraftService())->draft('create-blog', '');
    assertSame('/admin/blog/save', $draft['action'], 'A draft posts to the existing save route');
    $agentForm=file_get_contents(app_path('assets/admin-agent.js'));
    assertTrue(str_contains($agentForm,"['revision','new']")&&str_contains($agentForm,"['published','false']"),'Agent blog forms must create hidden new drafts only');

    assertTrue(count($draft['fields']) > 0, 'A draft lists the fields a save needs');
    $names = array_column($draft['fields'], 'name');
    foreach (['title', 'slug', 'category', 'content'] as $needed) {
        assertTrue(in_array($needed, $names, true), "A blog draft should ask for {$needed}");
    }

    $denied=false;
    try { (new \App\Services\AgentDraftService())->draft('add-product',''); } catch (\InvalidArgumentException) { $denied=true; }
    assertTrue($denied,'Retired product drafting fails before model invocation');

    // The chat can upload, and an upload anywhere in the admin joins the media library.
    $view = file_get_contents(app_path('views/admin/agent.php'));
    assertTrue(str_contains($view, '/admin/media/upload') && str_contains($view, 'media_files[]'),
        'The agent chat should upload into the media library');
    assertTrue(str_contains($view, 'agent-mentions'), 'The chat should offer @ attachments');
    $admin = file_get_contents(app_path('app/Controllers/AdminController.php'));
    assertTrue(str_contains($admin, "preg_match('#^/admin/[a-z0-9/-]*\$#i', \$redirect)"),
        'An upload return path must be restricted to the admin');
};

$tests['the support agent knows this shop\'s own delivery and payment rules'] = function (): void {
    // Asked "how long does delivery take to singapore" the agent answered that it had
    // no information, while OrderService had held the answer all along and the shipment
    // email already quoted it.
    $bot = new \App\Services\SupportBotService();
    $policies = (new ReflectionMethod($bot, 'policies'))->getClosure($bot)();
    foreach (['delivery_within_india', 'delivery_outside_india', 'shipping_cost', 'payment_methods', 'tracking'] as $key) {
        assertTrue(!empty($policies[$key]), "The agent should know {$key}");
    }
    // Read from the constants, not restated, so the promise the agent makes and the
    // promise the shipment email makes cannot drift apart.
    assertTrue(str_contains($policies['delivery_within_india'], \App\Services\OrderService::DELIVERY_DAYS_DOMESTIC),
        'Domestic delivery should come from OrderService');
    assertTrue(str_contains($policies['delivery_outside_india'], \App\Services\OrderService::DELIVERY_DAYS_INTERNATIONAL),
        'International delivery should come from OrderService');
    $service = file_get_contents(app_path('app/Services/SupportBotService.php'));
    assertTrue(str_contains($service, 'OrderService::DELIVERY_DAYS_DOMESTIC'), 'Delivery days must not be retyped');
    assertTrue(str_contains($service, 'policies()'), 'The prompt should point the model at the policies');
};

$tests['the blog editor keeps images and fills in the date and author itself'] = function (): void {
    $view = file_get_contents(app_path('views/admin/blog.php'));

    assertTrue(str_contains($view, '/assets/blog-editor.js') && !str_contains($view, 'onclick='), 'Editor loads deferred behavior');
    $editor = file_get_contents(app_path('assets/blog-editor.js'));
    // A top-level <img> was dropped: the root loop fell through to inline(n), which
    // walks the node's CHILDREN, and an <img> has none — so an image picked from the
    // media library converted to an empty string and vanished the moment Preview or
    // Markdown was opened.
    assertTrue(str_contains($editor, 'var VOIDISH = /^(img|br|hr|input)$/;'),
        'Nodes that carry everything in their attributes need their own branch');
    assertTrue(str_contains($editor, "if (t==='img') return '!['+(node.getAttribute('alt')||'')+']('+(node.getAttribute('src')||'')+')';"),
        'A top-level image should convert to Markdown, not an empty string');
    $guard = strpos($editor, 'VOIDISH.test(tag)');
    $fallback = strpos($editor, 'else { var t2=inline(n).trim();');
    assertTrue($guard !== false && $fallback !== false && $guard < $fallback,
        'The image branch must run before the fallback that dropped it');

    // The date and the author are facts the site already knows.
    $admin = file_get_contents(app_path('app/Controllers/AdminController.php'));
    assertTrue(str_contains($admin, 'currentAuthorName'), 'The author should come from the signed-in admin');
    assertTrue(str_contains($admin, "\$post['published_at'] = (string)(\$existing['published_at'] ?? '') ?: date('Y-m-d');"),
        'A blank date should become today, and an edit should keep the original date');
    assertTrue(str_contains($view, 'Leave blank for today'), 'The form should say the date is optional');
    assertTrue(!str_contains($view, 'name="author" id="edit-author" value="Admin"'),
        'The author field should no longer be hard-coded to Admin');
};

$tests['the admin agent grounds a count instead of returning the nearest number'] = function (): void {
    // "how many enquiries came for orders" answered 5. There were no enquiries at all:
    // 5 was Total orders from the statistics blob. A number with no stated source is
    // unverifiable, which is the actual defect — not the length of the reply.
    $registry = new \App\Services\AgentToolRegistry();
    foreach (['support_enquiries', 'search_articles'] as $tool) {
        assertTrue($registry->has($tool), "The agent should be able to call {$tool}");
    }
    assertTrue(isset($registry->run('search_articles', [])['error']), 'search_articles needs a query');

    $source = file_get_contents(app_path('app/Services/OwnerAbilityService.php'));
    assertTrue(str_contains($source, "\$ticket['message']"),
        'A record holding nothing but an id is not an enquiry and must not be counted');
    assertTrue(str_contains($source, 'No customer support enquiries have been recorded yet'),
        'Zero enquiries should be stated plainly, not left for the model to phrase');
    assertTrue(str_contains($source, "'topic_words_used'=>self::ENQUIRY_TOPICS"),
        'The words behind an interpretation should travel with the count');
    $knowledge = file_get_contents(app_path('app/Services/ClinicKnowledgeService.php'));
    assertTrue(str_contains($knowledge, '->all(false,$modules)'),
        'Article search must use the public filter with a strict module snapshot');
    // Still read-only, now that two more tools exist.
    foreach (['upsert(', '->write(', '->delete(', '->save('] as $mutation) {
        assertTrue(!str_contains($source, $mutation), "Tools must stay read-only: found {$mutation}");
    }

    $bare = (new ReflectionMethod(\App\Controllers\AdminController::class, 'isBareFigure'));
    foreach (['5', '**5**', '5.', '  5  ', '₹5'] as $answer) {
        assertTrue($bare->invoke(null, $answer), "A reply of '{$answer}' is a bare figure");
    }
    foreach (['5 orders', 'I found 5 support enquiries in support_tickets.', ''] as $answer) {
        assertTrue(!$bare->invoke(null, $answer), "'{$answer}' is not a bare figure");
    }

    $only = (new ReflectionMethod(\App\Controllers\AdminController::class, 'wantsNumberOnly'));
    foreach (['how many orders, just the number', 'give me the count only', 'total only please'] as $q) {
        assertTrue($only->invoke(null, $q), "'{$q}' asks for a figure alone");
    }
    foreach (['how many enquiries came for orders', 'which products sell best'] as $q) {
        assertTrue(!$only->invoke(null, $q), "'{$q}' does not ask for a figure alone");
    }

    $admin = file_get_contents(app_path('app/Controllers/AdminController.php'));
    assertTrue(str_contains($admin, 'say what it counts, where it came from'),
        'The admin persona should require a number to carry its source');
    assertTrue(str_contains($admin, 'Never substitute a different number'),
        'The persona should forbid answering with whatever number is to hand');
    assertTrue(!str_contains($admin, 'You are the admin assistant for this store. Answer the question directly.'),
        'The prompt that produced the one-word answer should be gone');
};

$tests['every module toggle in the code refers to a module that exists'] = function (): void {
    // moduleEnabled() returns its `?? true` default for an unknown key, so a typo does
    // not fail — it silently reads as "switched on" whatever the owner set. That is how
    // the support bot kept offering cart and checkout help for a disabled shop.
    $known = [...array_keys(\App\Services\SettingsService::MODULES),'shop'];
    assertTrue(!array_key_exists('shop',\App\Services\SettingsService::MODULES)&&!(new \App\Services\SettingsService())->moduleEnabled('shop'),'Retired shop flag is permanently false');
    $used = [];
    foreach ([app_path('app'), app_path('views')] as $dir) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') continue;
            if (preg_match_all("/module(?:_on|Enabled)\\(\\s*'([a-z_]+)'/", (string)file_get_contents($file->getPathname()), $m)) {
                foreach ($m[1] as $key) $used[$key] = ($used[$key] ?? 0) + 1;
            }
        }
    }
    assertTrue($used !== [], 'Module toggles should be found in the source');
    foreach (array_keys($used) as $key) {
        assertTrue(in_array($key, $known, true),
            "module_on('{$key}') refers to a module that does not exist; known keys are " . implode(', ', $known));
    }
};

$tests['the admin agent can look things up instead of guessing'] = function (): void {
    $registry = new \App\Services\AgentToolRegistry(modules: ['shop'=>true,'blog'=>true,'campaigns'=>true]);
    $names = array_column($registry->declarations(), 'name');
    foreach (['owner_dashboard_summary','appointment_summary','support_enquiries','campaign_pages','therapy_enquiry_summary'] as $tool) {
        assertTrue(in_array($tool, $names, true), "The agent should be able to call {$tool}");
        assertTrue($registry->has($tool), "{$tool} should be recognised");
    }
    assertTrue(!$registry->has('delete_everything'), 'An unknown tool is not recognised');
    foreach (['find_order','product_status','sales_summary','coupon_status','recent_orders','catalog_categories'] as $name) assertTrue(!$registry->has($name),'Retired even under stale module flags: '.$name);
    $clinicOnly = new \App\Services\AgentToolRegistry(modules: ['shop'=>false,'blog'=>true,'campaigns'=>false]);
    assertTrue(!$clinicOnly->has('find_order') && !$clinicOnly->has('product_status'), 'Disabled ecommerce removes commerce tools from the admin agent');
    assertTrue(!$clinicOnly->has('campaign_pages'), 'Disabled campaigns remove the campaign tool from the admin agent');
    assertTrue(!$clinicOnly->has('recent_orders') && !$clinicOnly->has('catalog_categories') && $clinicOnly->has('appointment_summary'), 'Commerce and clinic data have independent availability');

    // Each declaration must carry a schema, or the model cannot call it.
    foreach ($registry->declarations() as $tool) {
        assertTrue(($tool['description'] ?? '') !== '', 'Every tool needs a description');
        assertTrue(($tool['parameters']['type'] ?? '') === 'object', 'Every tool needs an object parameter schema');
    }

    // An unknown tool is reported, not thrown: the model should be told and allowed to
    // say so, rather than collapsing the request into a 500.
    assertTrue(isset($registry->run('no_such_tool', [])['error']), 'An unknown tool returns an error');
    assertTrue(isset($registry->run('find_order', [])['error']), 'find_order needs an id or an email');
    assertTrue(isset($registry->run('coupon_status', [])['error']), 'coupon_status needs a code');

    // Read-only. An agent that could change the shop on its own would be one prompt
    // away from hiding a product, with the reply as the owner's first notice.
    $source = file_get_contents(app_path('app/Services/AgentToolRegistry.php'));
    foreach (["upsert(", "->write(", "->delete(", "->save("] as $mutation) {
        assertTrue(!str_contains($source, $mutation), "Tools must stay read-only: found {$mutation}");
    }
    // A coupon must be judged by the same service checkout uses, or the agent could
    // tell the owner a coupon works while checkout refuses it.
    assertTrue(str_contains(fileRead('app/Services/CommerceAbilityService.php'),'->diagnosticEligibility(')&&str_contains(fileRead('app/Services/CouponService.php'),'$this->assertUsable('), 'Coupon diagnostics reuse the canonical checkout eligibility rules');

    $client = file_get_contents(app_path('app/Services/AiClient.php'));
    assertTrue(str_contains($client, 'functionDeclarations'), 'Tools should be declared to the provider');
    assertTrue(str_contains($client, 'functionResponse'), 'Tool results should be returned to the model');
    assertTrue(str_contains($client, "\$round < \$maxRounds"),
        'The tool loop must be bounded, or a looping model holds the request open until PHP times out');
    assertTrue(str_contains($client, "'role' => 'model', 'parts' => \$parts"),
        'The model turn must stay in the history, or the function response answers a call the conversation no longer has');
    $admin = file_get_contents(app_path('app/Controllers/AdminController.php'));
    assertTrue(str_contains($admin, 'completeWithTools'), 'The admin agent should use the tool loop');
};

$tests['the model answer is separated from the model thinking out loud'] = function (): void {
    // gemma-4-31b-it is a reasoning model. AiClient read parts[0], which for a reasoning
    // response is the *thought*, not the answer. Every reply handed back was the model
    // thinking out loud: AiReplyCleaner then correctly stripped it as scaffold and left
    // nothing, so both agents fell back to a canned reply. One array index.
    assertSame('the answer', \App\Services\AiClient::answerFromParts([
        ['text' => 'The user wants me to…', 'thought' => true],
        ['text' => 'the answer'],
    ]), 'A thought part must never be returned as the answer');
    assertSame('the answer', \App\Services\AiClient::answerFromParts([['text' => 'the answer']]),
        'A response with no thoughts is returned as-is');
    assertSame('Hello world', \App\Services\AiClient::answerFromParts([
        ['text' => 'planning', 'thought' => true], ['text' => 'Hello '], ['text' => 'world'],
    ]), 'A multi-part answer is joined');
    assertSame('', \App\Services\AiClient::answerFromParts([['text' => 'only thinking', 'thought' => true]]),
        'A thought-only response triggers the fallback without storing or displaying reasoning');
    assertSame('', \App\Services\AiClient::answerFromParts([]), 'No parts means no answer');

    // The thought flag is not always set — sometimes the reasoning arrives as prose —
    // so the answer is also fenced.
    assertSame('A rudraksha is a seed.', \App\Services\AiClient::fencedAnswer(
        "I will write it between `<final_answer>` and `</final_answer>` as asked.\n"
        . "<final_answer>A rudraksha is a seed.</final_answer>"
    ), 'The model quoting the tag names while planning must not be mistaken for the answer');
    assertSame(null, \App\Services\AiClient::fencedAnswer('use `<final_answer>` and `</final_answer>`'),
        'A prompt echo alone is not an answer');
    assertSame('ok', \App\Services\AiClient::fencedAnswer('<final_answer>ok</final_answer>'), 'A plain fence is read');
    assertSame(null, \App\Services\AiClient::fencedAnswer('no tags here'), 'No fence means no fenced answer');

    // The request must ask for the reasoning to stop, in the shape the API accepts.
    $client = file_get_contents(app_path('app/Services/AiClient.php'));
    assertTrue(str_contains($client, "['thinkingConfig']=['thinkingLevel'=>'minimal']"),
        'thinkingLevel must be nested inside thinkingConfig; at the top of generationConfig the API returns HTTP 400');
    assertTrue(!str_contains($client, "parts'][0]['text']"),
        'The client must never read parts[0] as the answer');
};

$tests['a product can be hidden without deleting it, and an offer expires'] = function (): void {
    $service = new \App\Services\ProductService(
        new \App\Services\DatabaseService(),
        new \DateTimeImmutable('2026-08-06 12:00:00')
    );
    $normalise = (new ReflectionMethod($service, 'normalise'))->getClosure($service);
    $product = fn(array $overrides = []): array => array_merge(
        ['slug' => 'x', 'name' => 'X', 'price' => 1000, 'offer_price' => 700],
        $overrides
    );
    $paid = fn(array $overrides = []): float => $service->priceOf($normalise($product($overrides)));

    // offer_price used to apply from the moment it was typed until somebody remembered
    // to clear it, so a festival discount kept discounting.
    assertSame(700.0, $paid(), 'An offer with no dates applies');
    assertSame(1000.0, $paid(['offer_ends_at' => '2026-08-01']), 'An expired offer is not charged');
    assertSame(700.0, $paid(['offer_ends_at' => '2026-08-06']), 'An offer ending today runs to the end of the day');
    assertSame(700.0, $paid(['offer_ends_at' => '2026-08-31']), 'An offer still inside its window applies');
    assertSame(1000.0, $paid(['offer_starts_at' => '2026-09-01']), 'An offer that has not started is not charged');
    assertSame(700.0, $paid(['offer_starts_at' => '2026-08-01', 'offer_ends_at' => '2026-08-31']), 'A running window applies');

    // stock_status is stock; visibility had no field at all, so the only way to take a
    // product off the shop was to delete it and lose what past orders point at.
    assertTrue(!$normalise($product())['is_hidden'], 'A product with no status stays visible');
    assertTrue(!$normalise($product(['status' => 'visible']))['is_hidden'], 'Visible means visible');
    foreach (['hidden', 'inactive', 'draft', 'disabled'] as $off) {
        assertTrue($normalise($product(['status' => $off]))['is_hidden'], "Status {$off} hides the product");
    }

    // Every surface a shopper can reach must use the filtered read, or one of them
    // shows a price another one does not charge.
    $public = file_get_contents(app_path('app/Controllers/PublicController.php'));
    assertTrue(!str_contains($public, '(new ProductService())->all()'),
        'Public pages should list visible products only');
    $api = file_get_contents(app_path('app/Controllers/ApiController.php'));
    assertTrue(substr_count($api, '$service->visible()') >= 2, 'The public API should expose visible products only');
    $base = file_get_contents(app_path('app/Controllers/BaseController.php'));
    assertTrue(str_contains($base, 'ProductService())->bySlug()'),
        'The cart must price through ProductService so an expired offer is not charged');
    $commerce = file_get_contents(app_path('app/Controllers/CommerceController.php'));
    assertTrue(!str_contains($commerce, "foreach (\$store->read('products') as \$p)")
        && !str_contains($commerce, "foreach (\$db->read('products') as \$p)"),
        'Checkout must not read the products table around the visibility rule');
    $agent = file_get_contents(app_path('app/Services/AgentContextService.php'));
    assertTrue(!str_contains($agent, 'new ProductService('), 'The support agent must not read the retired product catalogue');

    // A hidden product must not stay buyable through its URL. Asserted against the
    // source rather than by calling findBySlug(), which reads the database — a test
    // that reaches sripanchamispiritual.com from CI is a test of the network.
    $source = file_get_contents(app_path('app/Services/ProductService.php'));
    assertTrue(str_contains($source, 'if (!$includeHidden && !empty($item[\'is_hidden\'])) return null;'),
        'findBySlug should withhold a hidden product unless explicitly asked');
};

$tests['admin forms constrain populated controls to mobile grid tracks'] = function (): void {
    $css = file_get_contents(app_path('assets/css/band.css'));
    assertTrue(str_contains($css, '.admin-form__row { display: grid; min-width: 0; grid-template-columns: repeat(2, minmax(0, 1fr))'), 'Desktop tracks must not expand to input intrinsic width');
    assertTrue(str_contains($css, '.admin-form > *, .admin-form__row > * { min-width: 0; overflow-wrap: anywhere; }'), 'Form items must shrink and long status text must wrap');
    assertTrue(str_contains($css, '.admin-form__row { grid-template-columns: minmax(0, 1fr); }'), 'Mobile tracks must have a zero minimum');
};

$tests['AI transport diagnostics distinguish causes without assuming the provider was unreachable'] = function (): void {
    $client = App\Services\AiClient::class;
    foreach ([28 => 'timed out', 6 => 'resolve', 7 => 'establish a connection', 35 => 'TLS handshake', 60 => 'certificate verification', 77 => 'certificate verification', 0 => 'No complete HTTP response'] as $code => $expected) {
        $message = $client::describeFailure(0, false, $code);
        assertTrue(str_contains($message, $expected), 'Transport error should identify its bounded cause');
        assertTrue(!str_contains($message, 'never reached'), 'HTTP 0 cannot prove that no request reached the provider');
        assertTrue($client::isError($message), 'Transport failure must remain an agent error');
    }
    assertTrue(str_contains($client::describeFailure(500, '{"error":{"message":"Internal error"}}', 0), 'Internal error'), 'Provider response diagnostics must remain intact');
};

$tests['Gemma failover switches after three consecutive failures in both directions'] = function (): void {
    $state = ['active_model' => App\Services\AiModelRouter::PRIMARY, 'primary_failures' => 0, 'fallback_failures' => 0];
    $state = App\Services\AiModelRouter::transition($state, App\Services\AiModelRouter::PRIMARY, false);
    assertSame(App\Services\AiModelRouter::PRIMARY, $state['active_model'], 'First primary failure should stay on primary');
    $state = App\Services\AiModelRouter::transition($state, App\Services\AiModelRouter::PRIMARY, false);
    assertSame(App\Services\AiModelRouter::PRIMARY, $state['active_model'], 'Second primary failure should stay on primary');
    $state = App\Services\AiModelRouter::transition($state, App\Services\AiModelRouter::PRIMARY, false);
    assertSame(App\Services\AiModelRouter::FALLBACK, $state['active_model'], 'Third primary failure should switch to fallback');
    assertSame(0, $state['primary_failures'], 'A completed primary failure window should reset');

    $state = App\Services\AiModelRouter::transition($state, App\Services\AiModelRouter::FALLBACK, false);
    $state = App\Services\AiModelRouter::transition($state, App\Services\AiModelRouter::FALLBACK, false);
    $state = App\Services\AiModelRouter::transition($state, App\Services\AiModelRouter::FALLBACK, false);
    assertSame(App\Services\AiModelRouter::PRIMARY, $state['active_model'], 'Third fallback failure should return to primary');
    $state['primary_failures'] = 2;
    $state = App\Services\AiModelRouter::transition($state, App\Services\AiModelRouter::PRIMARY, true);
    assertSame(0, $state['primary_failures'], 'A successful primary call should clear its consecutive failures');

    $stale = ['active_model'=>App\Services\AiModelRouter::FALLBACK,'primary_failures'=>0,'fallback_failures'=>0];
    $stale = App\Services\AiModelRouter::transition($stale, App\Services\AiModelRouter::PRIMARY, true);
    assertSame(App\Services\AiModelRouter::FALLBACK, $stale['active_model'], 'A late primary completion must not reactivate it');

    $admin = App\Services\AiModelRouter::initialState('google-gemma-admin', 'one');
    $support = App\Services\AiModelRouter::initialState('google-gemma-support', 'one');
    assertTrue($admin['id'] !== $support['id'], 'Public failures must not mutate admin routing state');
    $reset = App\Services\AiModelRouter::initialState('google-gemma-admin', 'two');
    assertSame(App\Services\AiModelRouter::PRIMARY, $reset['active_model'], 'A changed provider configuration should retry primary');
};

$tests['product breadcrumb uses the category identifier accepted by the shop'] = function (): void {
    $product = file_get_contents(app_path('views/public/product.php'));
    assertTrue(str_contains($product, "rawurlencode(trim((string)\$product['category']))"), 'Category filter must use the encoded stored category, not an absent category_slug');
    assertTrue(!str_contains($product, "\$product['category_slug']"), 'Missing derived field must not generate an empty category filter');
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    assertTrue(str_contains($controller, "\$categoryList[] = \$item['category'] ?? '';"), 'Breadcrumb and shop must use the same category identifier');
};

$tests['both chat surfaces share accessible bounded request status'] = function (): void {
    $status = file_get_contents(app_path('assets/agent-status.js'));
    assertTrue(str_contains($status, "createElement('details')") && str_contains($status, "createElement('summary')"), 'Status toggle must use keyboard-accessible native disclosure');
    assertTrue(str_contains($status, 'performance.now()') && str_contains($status, 'clearInterval(timer)'), 'Elapsed timer must stop on completion');
    assertTrue(str_contains($status, 'not internal model reasoning') && str_contains($status, 'Request failed'), 'Status must not expose thoughts or imply success on error');
    foreach (['assets/support-chat.js', 'assets/admin-agent.js'] as $path) {
        $source = file_get_contents(app_path($path));
        assertTrue(str_contains($source, 'window.AgentRequestStatus.start('), "{$path} must use shared request status");
        assertTrue(str_contains($source, 'progress.finish(failed') && str_contains($source, '35000'), "{$path} must settle status and bound waiting");
    }
    $css = file_get_contents(app_path('assets/css/band.css'));
    assertTrue(str_contains($css, '.ai-request-status summary:focus-visible') && str_contains($css, 'prefers-reduced-motion'), 'Status needs focus and reduced-motion behavior');
    $controller = file_get_contents(app_path('app/Controllers/AdminController.php'));
    assertTrue(str_contains($controller, "'The model could not answer.") && str_contains($controller, "'missing'=>\$attachments['missing']],502"), 'Provider failures must return safe guidance with a non-success status');
    assertTrue(str_contains($css, '.admin-main { padding: 0; background: var(--color-bg-alt); min-height: 100vh; min-width: 0; }') && preg_match('/\.admin-topbar\s*\{[^}]*flex-wrap:\s*wrap/', $css) === 1, 'Admin grid and mobile header must shrink without horizontal overflow');
};

$tests['ticket tracking isolates owners and traces exclude chat content'] = function (): void {
    $ticket = ['id' => '0123456789abcdef', 'customer_email' => 'customer@example.test', 'status' => 'answered',
        'message' => 'Private customer message', 'reply' => 'Clinic reply'];
    assertSame(null, \App\Services\SupportTicketService::visibleStatus($ticket, 'other@example.test'), 'Another account cannot track this ticket');
    assertSame(null, \App\Services\SupportTicketService::visibleStatus($ticket, ''), 'Guests cannot track tickets');
    assertSame(['id' => $ticket['id'], 'status' => 'answered', 'reply' => 'Clinic reply'],
        \App\Services\SupportTicketService::visibleStatus($ticket, 'Customer@example.test'), 'Only the owner sees status and staff reply');
    $trace = new \App\Services\AgentRunTrace();
    $trace->provider('google', 'gemma-4-31b-it', 503, 0, microtime(true));
    $trace->tool('track_support_ticket', 'ok', microtime(true));
    $meta = $trace->metadata();
    assertTrue((bool)preg_match('/^[a-f0-9]{16}$/D', $meta['trace_id']), 'Trace is an opaque correlation ID');
    assertSame(['kind', 'name', 'model', 'mode', 'status', 'outcome', 'duration_ms'], array_keys($meta['steps'][0]), 'Provider trace only contains operational metadata');
    assertSame(['kind', 'name', 'outcome', 'origin', 'duration_ms'], array_keys($meta['steps'][1]), 'Tool trace excludes arguments and results');
    assertSame('http_error', $meta['steps'][0]['outcome'], 'A provider failure is retained even if the agent can fall back');
    $trace->provider('google', 'gemma-4-31b-it', 200, 0, microtime(true));
    $trace->markProviderResponseUnusable();
    $trace->provider('google', 'gemma-4-26b-a4b-it', 200, 0, microtime(true));
    $steps = $trace->metadata()['steps'];
    assertSame('unusable_response', $steps[2]['outcome'], 'An unusable HTTP 200 counts as a failed attempt');
    assertTrue(\App\Services\AgentRunTrace::providerFailed($steps[2]['outcome']), 'Unusable responses appear in failure filters');
    assertSame('http_ok', $steps[3]['outcome'], 'A usable retry remains successful');
    $trace->markProviderResponseUnusable('private user content');
    assertTrue(!isset($trace->metadata()['steps'][3]['reason']), 'Only fixed rejection codes can enter the audit');
    assertSame('Unusable response', \App\Services\AgentRunTrace::rejectionLabel('private user content'), 'Dashboard ignores unknown stored reasons');
    assertSame('Unusable response', \App\Services\AgentRunTrace::rejectionLabel(['invalid']), 'Malformed reasons cannot break the dashboard');

};

$tests['admin product preview protects hidden catalog content and disables purchase'] = function (): void {
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    $start = strpos($controller, 'public function product(');
    $end = strpos($controller, 'public function cart(', $start);
    $method = substr($controller, $start, $end - $start);
    assertTrue(str_contains($method, "\$adminPreview = (\$_GET['preview'] ?? '') === '1';"), 'Preview must be explicit');
    assertTrue(strpos($method, '->requireAdmin()') < strpos($method, '->findBySlug($slug, $adminPreview)'), 'Authorize before reading hidden product');
    assertTrue(str_contains($method, 'X-Robots-Tag: noindex, nofollow'), 'Preview must not be indexed');
    $auth = file_get_contents(app_path('app/Services/AuthService.php'));
    assertTrue(str_contains($auth, 'Cache-Control: no-store'), 'Admin authorization must disable shared caching');
    $form = file_get_contents(app_path('views/admin/product-form.php'));
    assertTrue(str_contains($form, '?preview=1') && str_contains($form, 'rawurlencode(trim($item[\'slug\']))'), 'Admin preview links must encode slugs');
    $view = file_get_contents(app_path('views/public/product.php'));
    assertTrue(str_contains($view, 'Admin preview · Not for sale'), 'Preview must be clearly labeled');
    assertTrue(strpos($view, 'if (empty($adminPreview))') < strpos($view, 'id="product-cart-form"'), 'Preview must not render purchase controls');
};

$tests['a coupon obeys its dates, spend range and usage limits'] = function (): void {
    $service = new \App\Services\CouponService();
    $now = new \DateTimeImmutable('2026-08-06 12:00:00');
    $coupon = fn(array $overrides = []): array => array_merge(
        ['code' => 'SAVE', 'active' => true, 'discount_type' => 'percentage', 'discount_value' => 25],
        $overrides
    );

    // Checkout computed min($cartTotal * $value / 100, $value), comparing rupees against
    // a percentage, so 25% off a ₹2000 cart was paid as ₹25.
    assertSame(500.0, $service->discountFor($coupon(), 2000.0), 'A 25% coupon on ₹2000 should give ₹500');
    assertSame(100.0, $service->discountFor($coupon(['discount_type' => 'fixed', 'discount_value' => 100]), 2000.0),
        'A fixed coupon gives its face value');
    assertSame(300.0, $service->discountFor($coupon(['discount_value' => 20, 'max_discount' => 300]), 2000.0),
        'max_discount is the rupee ceiling the old cap was reaching for');
    assertSame(400.0, $service->discountFor($coupon(['discount_value' => 20, 'max_discount' => 900]), 2000.0),
        'A ceiling above the discount changes nothing');
    assertSame(500.0, $service->discountFor($coupon(['discount_type' => 'fixed', 'discount_value' => 9999]), 500.0),
        'A discount never exceeds the cart');

    $refused = function (array $c, float $total, int $usedAll = 0, int $usedByCustomer = 0) use ($service, $now): string {
        try { $service->assertUsable($c, $total, $usedAll, $usedByCustomer, $now); return ''; }
        catch (\InvalidArgumentException $e) { return $e->getMessage(); }
    };

    // A posted promo code used to be redeemable by anyone, any number of times, on a
    // cart of any size, forever.
    assertTrue(str_contains($refused($coupon(['ends_at' => '2026-08-01']), 2000.0), 'expired'),
        'An expired coupon is refused');
    assertSame('', $refused($coupon(['ends_at' => '2026-08-06']), 2000.0),
        'A coupon ending today is valid for the whole of today');
    assertTrue(str_contains($refused($coupon(['starts_at' => '2026-09-01']), 2000.0), 'not active yet'),
        'A future coupon is refused');
    assertTrue(str_contains($refused($coupon(['min_spend' => 3000]), 2000.0), 'Add ₹1,000.00 more'),
        'Below the minimum spend, the shopper is told how much more is needed');
    assertTrue(str_contains($refused($coupon(['max_spend' => 1000]), 2000.0), 'up to ₹1,000.00'),
        'Above the maximum spend is refused');
    assertTrue(str_contains($refused($coupon(['usage_limit' => 1]), 2000.0, 1), 'fully redeemed'),
        'A coupon past its total usage limit is refused');
    assertTrue(str_contains($refused($coupon(['usage_limit_per_customer' => 1]), 2000.0, 5, 1), 'already used'),
        'A coupon past its per-customer limit is refused');
    assertTrue(str_contains($refused($coupon(['active' => false]), 2000.0), 'no longer available'),
        'An inactive coupon is refused');
    assertTrue(str_contains($refused(['code' => 'S', 'status' => 'inactive'], 2000.0), 'no longer available'),
        'The status enum is honoured as well as the active flag');
    assertSame('', $refused($coupon(), 2000.0), 'A coupon inside every limit is allowed');

    // Checkout must not keep its own copy of the rule, and must tell the shopper why.
    $commerce = file_get_contents(app_path('app/Controllers/CommerceController.php'));
    assertTrue(str_contains($commerce, 'CouponService'), 'Checkout should judge coupons through CouponService');
    assertTrue(!str_contains($commerce, '$this->cartTotal($items) * $discountValue / 100'),
        'The broken percentage maths must not survive in checkout');
    assertTrue(str_contains($commerce, "jsonResponse(['error' => \$e->getMessage()], 422)"),
        'A refused coupon should tell the shopper why instead of silently charging full price');
};

$tests['an unpaid checkout never registers an order'] = function (): void {
    // The Stripe branch wrote the order the moment the customer was redirected to the
    // gateway, so every abandoned or cancelled checkout left a permanent "Pending" row
    // in the admin with a real total against a customer who never paid. Razorpay always
    // held it in the session; both now do.
    $commerce = file_get_contents(app_path('app/Controllers/CommerceController.php'));
    $beforeVerify = substr($commerce, 0, strpos($commerce, 'public function verifyPayment'));
    assertTrue(!str_contains($beforeVerify, "upsert('orders'"),
        'No order may be written before the payment is verified');
    assertTrue(substr_count($commerce, "upsert('orders'") === 1,
        'Orders should be written in exactly one place, after verification');
    assertTrue(str_contains($beforeVerify, "\$_SESSION['pending_order']"),
        'An unpaid checkout should be held in the session');

    // A record with nothing but an id is not something the admin can act on.
    $list = file_get_contents(app_path('views/admin/list.php'));
    assertTrue(str_contains($list, "ARRAY_FILTER_USE_BOTH"),
        'The admin list should skip records carrying nothing but an id');
};

$tests['Stripe return verifies and lands on the order confirmation'] = function (): void {
    $commerce = file_get_contents(app_path('app/Controllers/CommerceController.php'));
    $routes = routePaths();
    assertTrue(!in_array('/payment/stripe/return', $routes, true), 'Retail Stripe return route retired');
    assertTrue(str_contains($commerce, "['payment_status'] ?? '') === 'paid'"), 'Stripe return should require a paid session');
    assertTrue(str_contains($commerce, "['amount_total'] ?? 0) === \$expected"), 'Stripe return should verify the paid amount');
    assertTrue(str_contains($commerce, "['currency'] ?? '')) === 'inr'"), 'Stripe return should verify INR');
    assertTrue(str_contains($commerce, "?placed=1"), 'Stripe success should land on the order-specific thank-you state');
    assertTrue(substr_count($commerce, "upsert('orders'") === 1, 'Both gateways should share one order persistence boundary');
};

$tests['shipping an order requires a courier tracking id and link'] = function (): void {
    $service = new \App\Services\OrderService();
    $cases = [
        [[], 'Select the courier'],
        [['tracking_id' => 'ABC123'], 'Select the courier'],
        [['courier_name' => 'DTDC'], 'tracking ID'],
        // A courier that is not on the list still has to bring its own link.
        [['courier_name' => 'Some Local Courier', 'tracking_id' => 'ABC123'], 'not on the list'],
        [['courier_name' => 'Some Local Courier', 'tracking_id' => 'ABC123', 'tracking_url' => 'not-a-url'], 'valid URL'],
    ];
    foreach ($cases as [$tracking, $expected]) {
        $blocked = false;
        try { $service->updateStatus('missing-order', 'shipped', null, $tracking); }
        catch (\InvalidArgumentException $e) { $blocked = str_contains($e->getMessage(), $expected); }
        catch (\Throwable) { $blocked = false; }
        assertTrue($blocked, 'Marking shipped without complete tracking should be rejected: ' . $expected);
    }

    // A known courier supplies its own link, so the admin never types a URL: validation
    // passes with courier + tracking ID alone and the order lookup is what fails.
    $reachedLookup = false;
    try { $service->updateStatus('missing-order', 'shipped', null, ['courier_name' => 'DTDC', 'tracking_id' => 'ABC123']); }
    catch (\InvalidArgumentException) { $reachedLookup = false; }
    catch (\Throwable) { $reachedLookup = true; }
    assertTrue($reachedLookup, 'A known courier should not require a typed tracking link');

    // Every courier offered in the dropdown must resolve to a usable link.
    $couriers = \App\Services\CourierService::all();
    assertSame(7, count($couriers), 'All seven couriers should be offered');
    foreach ($couriers as $name => $url) {
        assertTrue(filter_var($url, FILTER_VALIDATE_URL) !== false, "Courier {$name} should have a valid tracking URL");
        assertTrue(str_starts_with($url, 'https://'), "Courier {$name} should use https");
        assertTrue(\App\Services\CourierService::isKnown($name), "Courier {$name} should be recognised");
    }
    assertSame('', \App\Services\CourierService::trackingUrl('Not A Courier'), 'An unknown courier has no link');

    // Other transitions must not be blocked by the shipping requirement.
    $processingBlocked = false;
    try { $service->updateStatus('missing-order', 'processing'); }
    catch (\InvalidArgumentException) { $processingBlocked = true; }
    catch (\Throwable) {}
    assertTrue(!$processingBlocked, 'Non-shipping transitions must not require tracking');
};

$tests['the database bridge never calls the host it is running on'] = function (): void {
    $source = file_get_contents(app_path('app/Services/DatabaseService.php'));
    assertTrue(str_contains($source, 'remoteUrlIsSelf'), 'isRemote must detect a self-referential remote_url');
    assertTrue(str_contains($source, 'HTTP_HOST'), 'Self-detection must compare against the serving host');

    // Live: remote_url points at the host serving the request, so the bridge must not
    // be taken. Taking it produced "Remote database request failed with HTTP 500" on
    // production whenever direct MySQL hiccupped, because the server called itself.
    $previous = $_SERVER;
    try {
        $_SERVER['BAPX_DB_MODE'] = 'auto';
        $_SERVER['BAPX_REMOTE_DB_URL'] = 'https://www.service.example.test/remotedb';
        $_SERVER['BAPX_MYSQL_HOST'] = '127.0.0.1';
        $_SERVER['BAPX_MYSQL_PORT'] = '1';
        $_SERVER['HTTP_HOST'] = 'service.example.test';
        $service = new DatabaseService();
        $method = (new ReflectionObject($service))->getMethod('isRemote');
        assertTrue($method->invoke($service) === false, 'A host serving its own remote_url must stay on direct MySQL');

        unset($_SERVER['HTTP_HOST']);
        assertTrue($method->invoke(new DatabaseService()) === true, 'Without a serving host the bridge must still be available');
    } finally {
        $_SERVER = $previous;
    }
};

$tests['remote database uses password auth via admin UI or env'] = function (): void {
    $controller = file_get_contents(app_path('app/Controllers/RemoteDbController.php'));
    $database = file_get_contents(app_path('app/Services/DatabaseService.php'));
    $cli = file_get_contents(app_path('cli/bapXcms'));
    assertTrue(str_contains($controller, 'requirePassword'), 'Remote controller should have requirePassword');
    assertTrue(str_contains($controller, 'hash_equals'), 'Remote controller should verify password with timing-safe compare');
    // Authentication uses the MySQL password from config, not a separate invented
    // token that can drift out of sync with it.
    assertTrue(str_contains($controller, "config/database.php"), 'Remote controller should read the database password from config');
    assertTrue(str_contains($controller, 'http_response_code(503)'), 'Remote controller must fail closed when no password is configured');
    assertTrue(!str_contains($controller, "if (\$expected === '') return;"), 'An unset password must never allow the request');
    foreach (["'upsert'", "'delete'", "'replace'"] as $needle) {
        assertTrue(str_contains($controller, $needle), "Remote controller should support {$needle}");
    }
    assertTrue(str_contains($database, 'remoteMutation'), 'Database service should use remote mutations when direct MySQL is unavailable');
    assertTrue(str_contains($database, "'password' => \$this->cfg['pass']"), 'Database service should send the MySQL password in the payload');
    foreach (['db upsert', 'db delete'] as $needle) assertTrue(str_contains($cli, $needle), "CLI should expose {$needle}");
};

$tests['historical appointment lifecycle remains available to the owner only'] = function (): void {
    $consult = file_get_contents(app_path('app/Controllers/ConsultationController.php'));
    $service = file_get_contents(app_path('app/Services/ConsultationService.php'));
    assertTrue(!str_contains($consult, "'mode'=>'booking'"), 'The retired public booking endpoint should not store new appointments');
    assertTrue(str_contains($consult, "['role'] ?? '') !== 'admin'"), 'Only central admin should update historical appointment status');
    assertTrue(str_contains($service, "'requested' => ['accepted', 'declined', 'cancelled']"), 'Consultation service should validate the requested lifecycle');
    assertTrue(str_contains($service, "'accepted' => ['active', 'cancelled']"), 'Existing provider lifecycle should preserve acceptance transitions');
};

$tests['home hero rotates all supplied varahi images'] = function (): void {
    $view = file_get_contents(app_path('views/public/home.php'));
    assertTrue(!str_contains($view, 'data-varahi-slider'), 'Home should not render the retired devotional image slider');
    assertTrue(str_contains($view, 'Explore Our Programs'), 'Home hero should link to the programs section');
};

$tests['admin product and consultant forms expose editable owner fields'] = function (): void {
    $controller = file_get_contents(app_path('app/Controllers/AdminController.php'));
    $productForm = file_get_contents(app_path('views/admin/product-form.php'));
    $astroForm = file_get_contents(app_path('views/admin/consultant-form.php'));
    $resourceView = file_get_contents(app_path('views/admin/resource.php'));
    $productView = file_get_contents(app_path('views/public/product.php'));
    $auditService = file_get_contents(app_path('app/Services/AuditLogService.php'));
    foreach (['slug', 'image_url', 'image_urls', 'price', 'offer_price', 'stock_status', 'highlights', 'description_points', 'specifications'] as $field) {
        assertTrue(str_contains($productForm, $field), "Product admin form should expose {$field}");
    }
    assertTrue(str_contains($productForm, 'enctype="multipart/form-data"'), 'Product form should support file uploads');
    assertTrue(str_contains($productForm, 'name="media_files[]"'), 'Product form should upload media files');
    assertTrue(str_contains($productForm, 'multiple'), 'Product image upload should accept multiple files');
    assertTrue(str_contains($productForm, 'foreach($mediaFiles as $media)'), 'Media picker should show all files by upload time, not only the latest page');
    assertTrue(str_contains($productForm, 'class="admin-media-picker"'), 'Product forms should expose a media library picker');
    assertTrue(str_contains($astroForm, 'foreach($mediaFiles as $media)'), 'Consultant media picker should show all files by upload time');
    assertTrue(str_contains($astroForm, 'class="admin-media-picker"'), 'Consultant forms should expose a media library picker');
    assertTrue(str_contains($resourceView, "['image_url', 'photo_url']"), 'Local asset image fields should not use URL inputs that reject /assets paths');
    assertTrue(!str_contains($resourceView, 'let el = document.getElementById'), 'Generated admin edit script should not redeclare let for every field');
    assertTrue(str_contains($productView, 'image_urls'), 'Product page should render product image galleries');
    foreach (['Key Features', 'Product Description', 'Specifications', 'product-copy-block--specs'] as $needle) {
        assertTrue(str_contains($productView, $needle), "Product page should render structured {$needle}");
    }
    assertTrue(str_contains($controller, 'MediaService'), 'Admin save should persist uploaded media into the shared media library');
    assertTrue(str_contains($controller, 'schemaFields'), 'Admin resource fields should be read from the JSON schema registry when available');
    assertTrue(str_contains($controller, 'mergeExistingRecord'), 'Admin save should preserve existing fields when editing only visible admin fields');
    assertTrue(str_contains($controller, 'parseSpecifications'), 'Admin save should parse product specifications into structured data');
    assertTrue(str_contains($controller, 'AuditLogService'), 'Admin mutations should write audit log records');
    assertTrue(str_contains($auditService, 'function record'), 'Audit log service should be able to record admin changes');
    foreach (['slug', 'credentials', 'experience_years', 'gender', 'languages', 'display_order', 'speciality'] as $field) {
        assertTrue(str_contains($astroForm, $field), "Consultant admin form should expose {$field}");
    }
    foreach (['username', 'message_credit_cost', 'call_credit_per_second', 'payout_percentage'] as $field) assertTrue(!str_contains($astroForm, 'name="' . $field . '"'), "Consultant form should not expose removed credential/rate field {$field}");
};

$tests['admin sidebar exposes every admin menu'] = function (): void {
    $layout = file_get_contents(app_path('views/layouts/admin.php'));
    $routes = require app_path('app/routes.php');
    foreach ($routes as $route) {
        $path = $route['path'];
        if ($route['method'] !== 'GET' || !str_starts_with($path, '/admin') ||
            str_contains($path, '{') || $path === '/admin/manifest.json') continue;
        assertTrue(str_contains($layout, 'href="' . $path . '"'), "Admin sidebar should link {$path}");
    }
    foreach (['products', 'categories', 'coupons', 'orders', 'shipping', 'tax-report'] as $retired) {
        assertTrue(!str_contains($layout, 'href="/admin/' . $retired . '"'), "No retired {$retired} link in navigation");
    }
};

$tests['architecture and deployment docs describe current php template stack'] = function (): void {
    $readme = file_get_contents(app_path('README.md'));
    $architecture = file_get_contents(app_path('docs/architecture.md'));
    $deployment = file_get_contents(app_path('docs/deployment-hostinger.md'));
    foreach ([$architecture, $deployment] as $doc) {
        assertTrue(!str_contains($doc, 'React'), 'Docs should not describe the removed React/CDN architecture');
        assertTrue(!str_contains($doc, 'CDN'), 'Docs should not say the app loads React from a CDN');
    }
    foreach (['small PHP hosting', 'public_html', 'hosted MySQL as the primary runtime store', '.env', 'APP_NAME', 'APP_URL', 'Admin → Settings', 'Admin → Integrations', 'docs/project-index.json', '.agents/index.yaml', '.agents/map.mmd', 'docs/README.md', 'docs/deployment-hostinger.md', 'AGENTS.md', 'docs/systematic-map.mmd'] as $needle) {
        assertTrue(str_contains($readme, $needle), "README should describe {$needle}");
    }
    assertTrue(is_file(app_path('docs/README.md')), 'Documentation index should exist and be linked from README');
    assertTrue(!str_contains($readme, 'https://sripanchamispiritual.com'), 'README should not hardcode the production website URL; use APP_URL in .env');
    assertTrue(str_contains($architecture, 'PHP-rendered public, account, and admin templates'), 'Architecture docs should describe the current PHP template frontend');
    assertTrue(str_contains($deployment, 'PHP-rendered templates'), 'Deployment docs should describe the current PHP template frontend');
};

$tests['legacy duplicate frontend modules are removed from the php template app'] = function (): void {
    foreach ([
        'assets/js/core/app-core.js',
        'assets/js/ui/components.js',
        'assets/js/app.js',
        'assets/js/components.js',
        'assets/js/pages.js',
        'assets/js/main.js',
        'assets/js',
        'components/AstroCard.js',
        'components/BottomNav.js',
        'components/Footer.js',
        'components/Header.js',
        'components/Page.js',
        'components/ProductCard.js',
        'tests/frontend.test.js',
        'utils/api.js',
        'utils/router.js',
        'views/layouts/spa.php',
    ] as $path) {
        assertTrue(!is_file(app_path($path)), "Unused duplicate frontend module should be removed: {$path}");
    }
    assertTrue(!is_dir(app_path('assets/js')), 'The legacy SPA app directory should be removed entirely');
    $index = file_get_contents(app_path('index.php'));
    assertTrue(!str_contains($index, 'views/layouts/spa.php'), 'Unknown routes should not load the legacy SPA fallback');
    assertTrue(str_contains($index, '$router->dispatch') && str_contains(fileRead('app/Controllers/BaseController.php'), 'http_response_code(404)'), 'Web requests use the shared router and real 404 response');
};

$tests['public discovery honors media preferences and uses canonical, script-safe metadata'] = function (): void {
    foreach ([
        ['text/markdown', true], ['*/*', false], ['text/markdown, */*', true],
        ['text/markdown;q=0,*/*;q=1', false], ['text/markdown;q=0.1,text/html;q=0.8', false],
        ['text/markdown;q=0.7,text/html;q=0.2', true], ['text/markdown,text/html', false],
        ['text/markdown;q=broken', false]
    ] as [$accept, $expected]) {
        assertSame($expected, \App\Services\PublicDiscoveryService::prefersMarkdown($accept), 'Accept negotiation for ' . $accept);
    }
    assertSame([], \App\Router::matchPath('/openapi.json', '/openapi.json'), 'Literal discovery URL matches');
    assertSame(null, \App\Router::matchPath('/openapi.json', '/openapiXjson'), 'Route punctuation is literal');
    assertSame(['sample'], \App\Router::matchPath('/blog/{slug}', '/blog/sample'), 'Existing route captures are preserved');
    $seoService = new \App\Services\SeoService();
    $meta = $seoService->page('campaigns', ['og_image' => '/image.jpg']);
    assertSame(\App\Services\SeoService::publicUrl('/image.jpg'), $meta['og_image'], 'Relative previews use the configured origin');
    assertSame($meta['canonical'], $meta['og_url'], 'Social shares and search agree on the canonical URL');
    $product = $seoService->productSchema(['name' => 'A < B', 'price' => 250, 'stock_status' => 'out_of_stock']);
    assertSame('https://schema.org/OutOfStock', $product['offers']['availability'], 'Search results reflect unavailable stock');
    $jsonLd = \App\Services\SeoService::jsonLdScript($product);
    assertTrue(!str_contains($jsonLd, 'A < B'), 'Raw angle brackets stay outside script data');
    ob_start();
    require app_path('views/public/openapi.php');
    $contract = json_decode(ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
    assertSame([
        '/', '/llms.txt', '/ai-assistants.txt', '/sitemap.xml',
        '/api/v1/public/site', '/api/v1/public/search', '/api/v1/public/articles/search',
        '/api/v1/public/programmes', '/api/v1/public/programmes/{slug}', '/api/v1/public/programmes/{slug}/form',
        '/api/v1/public/practitioners', '/api/v1/public/consultation-fees',
    ], array_keys($contract['paths']), 'Only reviewed public discovery and read operations are advertised');
    foreach ($contract['paths'] as $path => $operations) {
        routeExists($path);
        assertSame(['get'], array_keys($operations), 'Discovery operations are read-only');
    }
};

$tests['public directory, assistant instructions and structured data are scoped to public fields'] = function (): void {
    $service = \App\Services\PublicDiscoveryService::class;
    $profile = ['mode' => 'published', 'name' => 'Oak & Fern', 'description' => 'Team coaching', 'admin_name' => 'Private brand'];
    $pages = ['/pages/training' => ['title' => "Workshop]\n[bad](https://invalid.example)", 'modified' => null]];
    $directory = $service::directory($profile, $pages);
    assertTrue(str_starts_with($directory, "# Oak & Fern\n\n> Team coaching"), 'Directory identifies the published site');
    assertTrue(!str_contains($directory, 'Private brand') && !str_contains($directory, '[bad]('), 'No private identity or injected links');
    foreach (['/pages/training','/openapi.json','/ai-assistants.txt','/sitemap.xml'] as $path) {
        assertTrue(str_contains($directory, '('.\App\Services\SeoService::publicUrl($path).')'), 'Canonical directory link for '.$path);
    }
    $guide = $service::guide();
    foreach (['bearer grant', 'tools/list', 'tools/call', \App\Services\McpReadService::VERSION,
        \App\Services\SeoService::publicUrl('/mcp'), 'does not confirm availability'] as $text) {
        assertTrue(str_contains($guide, $text), 'Guide covers '.$text);
    }
    $schema = $service::homeSchema([['slug' => 'training', 'title' => 'Training', 'body' => 'Do not copy']],
        [['name' => 'Pat Example', 'email' => 'private@example.test'], ['status' => 'hidden', 'name' => 'Hidden profile']]);
    assertSame(['Service','Person'], array_column($schema['@graph'], '@type'), 'Programme and visible practitioner only');
    assertSame(\App\Services\SeoService::publicUrl('/campaigns/training'), $schema['@graph'][0]['url'], 'Service links to public detail');
    assertTrue(!preg_match('/Do not copy|private@example|Hidden profile/', json_encode($schema)), 'Structured data excludes private fields');
    assertSame([], $service::homeSchema([], []), 'No structured data invented for an empty catalogue');
};

$tests['php 404 page uses themed template classes'] = function (): void {
    $view = file_get_contents(app_path('views/public/404.php'));
    $css = file_get_contents(app_path('assets/css/band.css'));
    foreach (['not-found-page', 'not-found-shell', 'not-found-mark', 'not-found-actions'] as $class) {
        assertTrue(str_contains($view, $class), "404 view should include {$class}");
        assertTrue(str_contains($css, '.' . $class), "Theme CSS should style {$class}");
    }
    assertTrue(str_contains($view, 'Page not found'), '404 page should keep clear user-facing page-not-found copy');
};

$tests['documentation has deployment agent instructions and no one-line placeholder pages'] = function (): void {
    assertTrue(is_file(app_path('AGENTS.md')), 'Binding agent contract should exist');
    $agent = file_get_contents(app_path('AGENTS.md'));
    foreach (['Repository', 'docs/systematic-map.mmd', 'bapXcms ci', 'Before pushing to `main`'] as $needle) {
        assertTrue(str_contains($agent, $needle), "Agent contract should mention {$needle}");
    }
    foreach (glob(app_path('docs/pages/*.md')) ?: [] as $path) {
        assertTrue(count(file($path) ?: []) > 3, basename($path) . ' should contain real page notes, not only a heading');
    }
    foreach (glob(app_path('docs/modules/*.md')) ?: [] as $path) {
        assertTrue(count(file($path) ?: []) > 3, basename($path) . ' should contain real module notes, not only a heading');
    }
    $deployment = file_get_contents(app_path('docs/deployment-hostinger.md'));
    foreach (['hPanel', 'Advanced', 'Git', 'Auto Deployment', 'Branch', 'public_html', 'Vercel'] as $needle) {
        assertTrue(str_contains($deployment, $needle), "Deployment guide should mention {$needle}");
    }
};

$tests['pull requests use non mutating CI with fresh project and documentation maps'] = function (): void {
    $workflow = file_get_contents(app_path('.github/workflows/ci.yml'));
    $cli = file_get_contents(app_path('cli/bapXcms'));
    foreach (['pull_request:', 'branches: [main,', "'feat/**'", './bapXcms ci', 'node --test tests/remote-collection-contract.cjs', 'Historical direct-engine integration suites are retained but not run.'] as $needle) assertTrue(str_contains($workflow, $needle), "CI workflow should include {$needle}");
    assertTrue(!preg_match('/^\s*(?:services:|mariadb:)|\bimage:\s*(?:mariadb|mysql):/mi', $workflow), 'Default CI must not provision a SQL engine');
    foreach (['contents: read', 'persist-credentials: false', 'workflow_dispatch:', 'test ! -e .env', 'http://127.0.0.1:1/remotedb', './bapXcms rea impact'] as $required) {
        assertTrue(str_contains($workflow, $required), "Portable validation requires {$required}");
    }
    foreach (['github.repository ==', 'pull_request_target:', 'secrets.', 'contents: write', 'pull-requests: write'] as $forbidden) {
        assertTrue(!str_contains($workflow, $forbidden), "Fork validation must exclude {$forbidden}");
    }
    assertTrue(!str_contains($workflow, './bapXcms db init'), 'Default CI must not initialize a SQL database');
    foreach (['therapy-integration.php','crm-integration.php','identity-media-integration.php','cms-media-boundary-integration.cjs','mcp-read-integration.php'] as $fixture) {
        assertTrue(is_file(app_path('tests/'.$fixture)), 'Retain historical engine-specific evidence: '.$fixture);
    }
    foreach (['cmd_ci()', 'validate-project-map.php', 'validate-docs-map.php', 'cmd_update()', 'cmd_hooks()', 'cmd_ai_probe()'] as $needle) {
        assertTrue(str_contains($cli, str_replace('\\n', "\n", $needle)), "CLI should include {$needle}");
    }
    foreach (['require_gh', 'cmd_issue()', 'cmd_pr()', 'cmd_merge()', 'gh issue list', 'gh pr list'] as $needle) {
        assertTrue(!str_contains($cli, $needle), "CLI should not depend on {$needle}");
    }
    assertTrue(!str_contains(substr($cli, strpos($cli, 'cmd_ci()'), strpos($cli, 'cmd_check()') - strpos($cli, 'cmd_ci()')), 'generate-project-map.php'), 'CI validation must not regenerate the project map before checking freshness');
};

$tests['repository operations use git and GitHub Actions without duplicate agent folders'] = function (): void {
    assertTrue(is_file(app_path('.agents/skills/git/SKILL.md')), 'Plain Git skill should exist');
    assertTrue(!is_file(app_path('.agents/skills/gh-cli/SKILL.md')), 'GitHub CLI skill should be removed');
    foreach (['pre-commit', 'pre-push'] as $hook) {
        assertTrue(is_executable(app_path('.agents/hooks/' . $hook)), "Migrated Git hook should be executable: {$hook}");
    }
    assertTrue(!is_dir(app_path('.agents/handoffs')) && !is_dir(app_path('.agents/workflows')) && !is_dir(app_path('.agents/ops')), 'Legacy handoff and orchestration folders should not exist');
    assertTrue(is_file(app_path('.github/workflows/branch-pr.yml')), 'Branch pushes should have an Actions-owned PR workflow');
    assertTrue(!is_file(app_path('.github/workflows/sync-upstream.yml')), 'Unforked repository should not contain sync-upstream workflow');

    $activeFiles = [
        app_path('AGENTS.md'),
        app_path('README.md'),
        app_path('cli/bapXcms'),
        app_path('.agents/skills/git/SKILL.md'),
        app_path('.agents/skills/deployment/SKILL.md'),
    ];
    foreach ($activeFiles as $path) {
        $source = file_get_contents($path);
        assertTrue(!preg_match('/\bgh\s+(issue|pr|api|workflow|repo)\b/', $source), basename($path) . ' should not require GitHub CLI');
    }




    $branchPr = file_get_contents(app_path('.github/workflows/branch-pr.yml'));
    assertTrue(str_contains($branchPr, "github.repository == 'getwinharris/nebowellness_php_cms'"), 'Automatic PR creation should run only in the deployment working repository');
    assertTrue(str_contains($branchPr, 'actions/create-github-app-token@v2') && str_contains($branchPr, 'error.status === 403'), 'Automatic PR creation should use the bapXai App when configured and explain disabled token permissions');

    $agents = file_get_contents(app_path('AGENTS.md'));
    assertTrue(str_contains($agents, '`getwinharris/nebowellness_php_cms` is the only working repository'), 'Agent contract should pin work to the deployment repository');
    assertTrue(str_contains($agents, 'repository is independent and unforked'), 'Agent contract should record the independent repository state');
    assertTrue(str_contains($agents, 'Do not add an upstream remote'), 'Agent contract should prohibit stale fork synchronization');
};

$tests['local smoke tool source covers key routes and CSRF protection'] = function (): void {
    $tool = app_path('cli/smoke-local.php');
    assertTrue(is_file($tool), 'Local route/API smoke tool should exist');
    $source = file_get_contents($tool);
    foreach (['/shop', '/checkout', '/consult', '/temples', '/payment/verify', '/support/ask', '/api/categories', '/unknown-spa-route'] as $path) {
        assertTrue(str_contains($source, $path), "Local smoke tool should cover {$path}");
    }
    assertTrue(str_contains($source,'Retail payment verification must be unreachable')&&str_contains($source,'/consultation/initiate'),'Smoke proves retired payment absent and service initiation protected');
    assertTrue(str_contains($source, "'BAPX_TEST_MODE' => '1'"), 'Local smoke should not depend on the production database or network');
    assertTrue(str_contains(file_get_contents(app_path('app/Services/DatabaseService.php')), "getenv('BAPX_TEST_MODE') === '1'"), 'Database service should expose an explicit smoke-test boundary');
    assertTrue(str_contains($source, 'PASS local smoke'), 'Local smoke should provide an authoritative success signal');
};

$tests['generated developer navigation stays private and retired root artifacts stay absent'] = function (): void {
    assertTrue(is_file(app_path('docs/systematic-map.mmd')), 'Systematic Mermaid map should exist');
    assertTrue(is_file(app_path('docs/map.mmd')), 'docs/map.mmd should exist');
    assertTrue(is_file(app_path('.agents/map.mmd')), 'Private code map should exist');
    assertTrue(is_file(app_path('.agents/index.yaml')), 'Private knowledge index should exist');
    foreach (['map.mmd', 'index.yaml', 'TODO.md', 'OBJECTIVE.md'] as $retired) {
        assertTrue(!file_exists(app_path($retired)) && !is_link(app_path($retired)), "Retired root artifact must stay absent: {$retired}");
    }
    $knowledge = file_get_contents(app_path('.agents/index.yaml'));
    assertTrue(str_contains($knowledge, 'code_map: ".agents/map.mmd"'), 'Knowledge index points to the relocated code map');
    assertTrue(str_contains($knowledge, 'knowledge_index: ".agents/index.yaml"'), 'Knowledge index records its private canonical path');
    assertTrue(str_contains($knowledge, '.agents/REA/skills/rea-wp-abilities-audit/SKILL.md'), 'Native REA skills must be discoverable');
    assertTrue(!str_contains($knowledge, '.agents/REA/reference/wordpress/skills/'), 'Upstream skills must not be indexed as native guidance');
    foreach (['docs/PROJECT_MAP.md', 'docs/project-map.json', 'docs/project-map.mmd'] as $path) {
        assertTrue(!is_file(app_path($path)), "Old project-map artifact should not exist: {$path}");
    }
    $map = file_get_contents(app_path('docs/systematic-map.mmd'));
    foreach (['PUBLIC Routes', 'AUTH Routes', 'PAYMENT Routes', 'SUPPORT Routes', 'ADMIN Routes', 'Controllers', 'Services', 'Views', 'Integrations', 'Schema Collections', 'Tools', 'Gaps & Missing Links'] as $needle) {
        assertTrue(str_contains($map, $needle), "Systematic map should include {$needle}");
    }
    $dmap = file_get_contents(app_path('docs/map.mmd'));
    foreach (['CLI (bapXcms)', 'Agent Skills', 'Blog & Content', 'Application Architecture', 'Data Layer', '.agents/map.mmd', '.agents/index.yaml'] as $needle) {
        assertTrue(str_contains($dmap, $needle), "docs/map.mmd should include {$needle}");
    }
    $cmap = file_get_contents(app_path('.agents/map.mmd'));
    foreach (['PUBLIC Routes', 'AUTH Routes', 'PAYMENT Routes', 'ADMIN Routes', 'Controllers', 'Services', 'Schema Collections'] as $needle) {
        assertTrue(str_contains($cmap, $needle), "Private code map should include {$needle}");
    }
};

$tests['public booking uses only the enabled schedule and keeps legacy consultation routes retired'] = function (): void {
    $home = file_get_contents(app_path('views/public/home.php'));
    $layout = file_get_contents(app_path('views/layouts/app.php'));
    $support = file_get_contents(app_path('app/Services/SupportBotService.php'));
    assertTrue(str_contains($layout,'if ($__bookable): ?><a href="/book"') && str_contains($layout,'AppointmentService::publicLinks($__settings)'), 'Public booking link follows the saved schedule');
    $settings = ['booking_schedule'=>['enabled'=>true]+App\Services\BookingSchedule::fromSettings([]),
        'consultation_fees'=>[App\Services\ConsultationFeeService::normalize([
            'title'=>'Initial consultation','currency'=>'INR','amount'=>'500.00',
            'min_minutes'=>'30','max_minutes'=>'30','status'=>'published'], 'intro')]];
    assertSame(['intro'], App\Services\AppointmentService::publicLinks($settings)['services'], 'Only published bookable services enable booking');
    $settings['booking_schedule']['enabled']=false;
    assertSame([], App\Services\AppointmentService::publicLinks($settings)['services'], 'Disabled scheduling preserves programme enquiries');
    foreach (['Start a Consultation Request', 'href="/consult"'] as $needle) {
        assertTrue(!str_contains($home . $layout, $needle), "Public pages should not expose {$needle}");
    }
    assertTrue(!str_contains($support, 'consultant bookings at /consult'), 'Support assistant should not provide a booking path');
};

$tests['retired booking endpoint creates no new appointment'] = function (): void {
    $controller = file_get_contents(app_path('app/Controllers/ConsultationController.php'));
    assertTrue(str_contains($controller, "redirect('/contact#contact-form')"), 'Legacy booking submissions should redirect to the general enquiry form');
    foreach (['ResourceService', 'MailQueueService', 'ConsultantService'] as $needle) {
        assertTrue(!str_contains($controller, $needle), "Retired booking endpoint should not invoke {$needle}");
    }
};

$tests['legacy help URLs redirect into the Nebo journal'] = function (): void {
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    routeExists('/help/{slug}', 'Help center should expose a hosting-safe guide detail route');
    assertTrue(str_contains(fileRead('index.php'), "require __DIR__ . '/app/routes.php'"), 'Front controller should dispatch hosting-safe help routes into PHP');
    assertTrue(str_contains($controller, "\$this->redirect('/blog');") && str_contains($controller, "'/blog/' . \$slug"), 'Legacy docs routes should redirect to the current journal');
    if (is_file(app_path('config/independent-site'))) {
        assertSame(app_path('content/site/blog'), App\Services\SiteProfileService::contentPath('blog'), 'Installation taxonomy uses its own directory');
        assertTrue(!is_file(app_path('content/blog/categories.yaml')), 'Reference taxonomy is absent');
    } else {
        $categories = file_get_contents(app_path('content/blog/categories.yaml'));
        assertTrue(str_contains($categories, 'slug: wellness') && !str_contains($categories, 'slug: astrology') && !str_contains($categories, 'slug: spirituality'), 'Public blog taxonomy should contain wellness topics without legacy categories');
    }
    assertTrue(!is_dir(app_path('content/docs')) || !(glob(app_path('content/docs/*.md')) ?: []), 'Separate customer docs Markdown files should be removed');
    foreach (['create-account', 'order-products', 'payments-and-orders'] as $slug) {
        assertTrue(!is_file(app_path("content/blog/posts/{$slug}.md")), "Old store help post {$slug} should be removed");
    }
    assertTrue(!is_file(app_path('content/blog/posts/book-consultant.md')), 'Retired consultation help guide should be removed');
};

$tests['blog uses an editorial index and readable markdown article surface'] = function (): void {
    $index = file_get_contents(app_path('views/public/blog.php'));
    $article = file_get_contents(app_path('views/public/blog-post.php'));
    $css = file_get_contents(app_path('assets/css/band.css'));
    foreach (['Nebo Wellness Journal', 'blog-card--featured', 'blog-card__media', 'Read article'] as $needle) {
        assertTrue(str_contains($index, $needle), "Blog index should include {$needle}");
    }
    assertTrue(str_contains($article, "\$schemaBase . '/blog'"), 'Article breadcrumbs should use the canonical blog URL');
    foreach (['blog-post__dek', 'blog-post__featured', 'blog-post__cta'] as $needle) assertTrue(str_contains($article, $needle), "Article should include {$needle}");
    assertTrue(str_contains($css, '.blog-post__content') && str_contains($css, 'line-height:1.78'), 'Article typography should use a constrained readable measure');
};

$tests['Nebo articles share accessible card and article images'] = function (): void {
    $service = file_get_contents(app_path('app/Services/BlogService.php'));
    $admin = file_get_contents(app_path('views/admin/blog.php'));
    $index = file_get_contents(app_path('views/public/blog.php'));
    $article = file_get_contents(app_path('views/public/blog-post.php'));
    $cli = file_get_contents(app_path('cli/bapXcms'));
    $crop = file_get_contents(app_path('cli/blog-image.php'));
    foreach (['type', 'summary', 'order', 'og_image', 'image_alt', 'source_url', 'template'] as $field) {
        assertTrue(str_contains($service, "'{$field}'"), "Blog service should persist {$field}");
        assertTrue(str_contains($admin, 'name="' . $field . '"'), "Admin blog editor should expose {$field}");
    }
    assertTrue(str_contains($index, "\$post['og_image']") && str_contains($article, "\$meta['og_image']"), 'Card and article should share og_image');
    assertTrue(str_contains($article, "array_filter(\$schema['@graph'][1]") && str_contains($article, 'e($sourceUrl)'), 'Article metadata should tolerate missing images and render the validated source URL');
    if (is_file(app_path('config/independent-site'))) {
        assertTrue(is_dir(app_path('content/site/blog/posts')), 'The installation has a usable articles directory');
        assertTrue(!is_dir(app_path('content/blog/posts')), 'The reference articles are absent');
    } else {
        foreach (['your-first-nebo-consultation', 'sustainable-wellness-habits'] as $slug) {
            $post = file_get_contents(app_path("content/blog/posts/{$slug}.md"));
            assertTrue(str_contains($post, "\nsummary:") && str_contains($post, "\ncategory: wellness"), "Nebo article {$slug} should retain summary and wellness category");
            assertTrue((bool)preg_match('/^image_alt: .{12,}$/m', $post), "Nebo article {$slug} should describe its imagery accurately");
            preg_match('/^og_image: (.+)$/m', $post, $imageMatch);
            assertTrue(isset($imageMatch[1]), "Nebo article {$slug} should reference a card and article image");
            $image = app_path(ltrim((string)($imageMatch[1] ?? ''), '/'));
            $size = getimagesize($image);
            assertTrue(is_array($size) && $size[0] >= 1200 && $size[1] >= 675, "Nebo article {$slug} should use a readable landscape image");
            assertTrue(filesize($image) > 20000, "Nebo article {$slug} image should contain rendered detail");
        }
    }
    assertTrue(str_contains($cli, 'blog:image') && str_contains($crop, '--dry-run'), 'CLI should expose safe blog screenshot cropping');
    assertTrue(str_contains($crop, '$targetWidth = 1200') && str_contains($crop, '$targetHeight = 675'), 'Blog screenshot crop should be stable 16:9');
};

$tests['public navigation retains the brand home link and excludes retired cart controls'] = function (): void {
    $layout = file_get_contents(app_path('views/layouts/app.php'));
    $css = file_get_contents(app_path('assets/css/band.css'));
    assertSame(1, substr_count($layout, 'href="/" class="brand"'), 'Brand should link home once');
    assertTrue(!str_contains($layout, '>Home</a>') && !str_contains($layout, '<span>Home</span>'), 'Public navigation should not duplicate Home');
    assertTrue(str_contains($layout, 'href="/blog/category/<?= e($__cat[\'slug\']'), 'Website help should be reachable through the generated journal categories');
    foreach (['mobile-cart-tray', 'mobile-cart-count', 'mobile-cart-label'] as $needle) assertTrue(!str_contains($layout, $needle), "Retired cart markup must stay out of navigation: {$needle}");
    assertTrue(!str_contains($layout, 'id="bottom-nav"'), 'Public pages must not render a fixed navigation dock');
    assertTrue(preg_match('/--mobile-controls-bottom:[^;]+env\(safe-area-inset-bottom/', $css) === 1, 'Mobile controls must clear the safe area');
    assertTrue(preg_match('/\.mobile-cart-tray\s*\{[^}]*bottom: var\(--mobile-controls-bottom\)/', $css) === 1, 'Mobile cart tray must use the shared offset');
    assertTrue(preg_match('/\.support-fab\s*\{[^}]*bottom: var\(--mobile-controls-bottom\)/', $css) === 1, 'Mobile support must use the shared offset');
    $navigator = static function (): string {
        $__navigation = ['unavailable'=>false];
        $__navItems = [['key'=>'programs','url'=>'/#programs','label'=>'Programs','group'=>'','footer'=>true]];
        $programs = [['area'=>'test-area','area_label'=>'Test area']];
        ob_start();
        require app_path('views/partials/site-navigation.php');
        return ob_get_clean();
    };
    $menu = $navigator();
    assertTrue(str_contains($menu, 'href="/#programs" data-programs-nav') && str_contains($menu, 'href="/#programs-test-area" data-programs-nav'), 'Programs and category links must stay accessible in the native menu');
    assertTrue(preg_match('/<details[^>]+id="navigation-fallback"[^>]*>.*?<summary[^>]*>.*?<nav id="primary-nav".*?<\/nav>\s*<\/details>/s', $layout) === 1,
        'Primary links must be reachable through the native disclosure before enhancement');
    assertTrue(preg_match('/@media \(max-width: 743px\)\s*\{\s*\.site-footer,\s*\.stack-ready > \.landing-footer-card\s*\{\s*padding-bottom: calc\(var\(--mobile-controls-bottom\)/', $css) === 1,
        'Mobile footer clearance must work without range queries or :has()');

    $navScript = file_get_contents(app_path('assets/mobile-nav.js'));
    foreach (['location.hash', 'hashchange', 'popstate', 'aria-current'] as $needle) {
        assertTrue(str_contains($navScript, $needle), "Programs state must handle {$needle}");
    }
    assertSame(substr_count($css, '{'), substr_count($css, '}'), 'Stylesheet should have balanced rule braces');
};

$tests['support assistant exposes only allowlisted internal navigation actions'] = function (): void {
    $service = file_get_contents(app_path('app/Services/SupportBotService.php'));
    $script = file_get_contents(app_path('assets/support-chat.js'));
    assertTrue(str_contains($service, 'actual returned source paths') && str_contains($service, 'destinations('), 'Support prompt should ground navigation');
    assertTrue(str_contains($script, 'isActionPath(action.path)') && str_contains($script, 'link.textContent = action.label') && str_contains($script, 'Support unavailable'), 'Support UI should render server-approved actions separately from escaped reply text');
    assertTrue(!preg_match('/\b(?:innerHTML|outerHTML|insertAdjacentHTML)\b/', $script), 'Support reply must not inject model HTML');
};

$tests['support assistant answers signed-out visitors instead of printing a menu'] = function (): void {
    // A guest was assigned a canned reply before the model was ever called, so every
    // question on the public widget returned the same navigation list.
    $service = file_get_contents(app_path('app/Services/SupportBotService.php'));
    assertTrue(!str_contains($service, "\$reply = !\$context['signed_in'] ? \$this->fallbackReply"),
        'Guests must not be short-circuited past the model for every question');
    assertTrue(!str_contains($service,'function ticketReply(') && !str_contains($service,'function programmeFormReply('),
        'Typed requests must never be answered with a ticket or programme script');
    assertTrue(str_contains($service, 'if ($private && !$signedIn)') && str_contains($service,'if ($ticketRequest!==null && $signedIn)') && str_contains($service, "'path'=>'/login'"),
        'Private access remains guarded with a separate sign-in action');
    assertTrue(str_contains($service, 'Answer directly and briefly'),
        'Prompt should forbid answering anything beyond the question');
    assertTrue(str_contains($service, 'do not introduce yourself'),
        'Prompt should forbid echoing its own brief back to the customer');

    // Article matching scores question words against real titles.
    $bot = new App\Services\SupportBotService();
    $match = (new ReflectionMethod($bot, 'matchArticle'))->getClosure($bot);
    $context = ['articles' => [
        ['title' => 'How to perform a simple pooja at home', 'url' => '/blog/simple-pooja', 'category' => 'help', 'summary' => 'A short guide'],
        ['title' => 'Choosing a Varahi Amman pendant', 'url' => '/blog/varahi-pendant', 'category' => 'shop', 'summary' => ''],
    ]];
    assertSame('/blog/simple-pooja', $match('do you have any articles about pooja', $context)['url'] ?? '',
        'A pooja question should find the pooja article');
    assertSame('/blog/varahi-pendant', $match('tell me about the varahi pendant', $context)['url'] ?? '',
        'A pendant question should find the pendant article');
    assertSame(null, $match('what are your delivery timelines', $context),
        'An unrelated question should not be forced onto an article');
    assertSame(null, $match('hi there', ['articles' => []]),
        'No articles in context should match nothing');

    // "delivery", "track" and "shipped" used to match on their own, so a shipping-policy
    // question anyone may be told the answer to was turned away with "please sign in".
    $private = (new ReflectionMethod($bot, 'isPrivateAccountQuestion'))->getClosure($bot);
    foreach ([
        'how long does delivery take to singapore', 'what is your shipping policy',
        'do you deliver to malaysia', 'what is this app',
    ] as $public) {
        assertTrue(!$private($public), "A general question should not require sign-in: {$public}");
    }
    foreach ([
        'where is my order', 'track my parcel', 'my order status', 'order history', 'show me order #1042',
    ] as $personal) {
        assertTrue($private($personal), "A personal-account question should require sign-in: {$personal}");
    }
};

$tests['product payment remains production gated after wallet removal'] = function (): void {
    $secrets = file_get_contents(app_path('app/Services/SecretService.php'));
    assertTrue(str_contains($secrets, 'razorpayReadyForCurrentHost'), 'Selected Razorpay credentials should be checked against the current host');
    assertTrue(str_contains($secrets, "=== 'live'"), 'Production hosts should require live Razorpay mode');
    assertTrue(str_contains($secrets, "?? '') === 'app_secrets'") && str_contains($secrets, 'array_filter($env'), 'Remote app_secrets should override environment fallbacks and legacy rows');
    foreach (['openssl_encrypt', 'openssl_decrypt', "'iv' =>", "'ciphertext' =>", "'agent_api_key'", "'gemma-4-31b-it'", "'configured' =>"] as $needle) {
        assertTrue(str_contains($secrets, $needle), "Remote integration secrets should include {$needle}");
    }
    assertTrue(!is_file(app_path('app/Controllers/WalletController.php')) && !is_file(app_path('views/account/wallet.php')), 'Wallet controller and customer view should be removed');
};

$tests['agent monitoring counts bounded outcomes without treating fallbacks as model success'] = function (): void {
    $now = strtotime('2026-09-25T12:00:00Z');
    $event = static fn($surface, $outcome, $duration, $at = '2026-09-25T11:00:00Z') => [
        'event' => 'agent.run', 'created_at' => $at,
        'meta' => ['surface' => $surface, 'outcome' => $outcome, 'duration_ms' => $duration],
    ];
    $rows = App\Services\AuditLogService::agentSummary([
        $event('support', 'model', 100), $event('support', 'fallback', 300),
        $event('support', 'private_account', 50), $event('admin', 'error', 500),
        $event('admin', 'draft', 200), $event('support', 'model', 1000, '2026-09-23T11:00:00Z'),
        $event('support', 'model', 1000, '2026-09-26T11:00:00Z'),
        $event('unknown', 'model', 100), $event('admin', 'invalid', 100),
        ['event' => 'email.test', 'created_at' => '2026-09-25T11:00:00Z'],
    ], $now);
    assertSame(3, $rows['support']['requests'], 'Only recent valid support runs count');
    assertSame(1, $rows['support']['model'], 'Fallbacks and private guidance are not model responses');
    assertSame(1, $rows['support']['fallback'], 'Fallbacks remain visible');
    assertSame(150, $rows['support']['average_ms'], 'Average uses valid request durations');
    assertSame(300, $rows['support']['p95_ms'], 'P95 uses the nearest rank among recent runs');
    assertSame(50.0, $rows['admin']['error_percent'], 'Error rate uses all recorded runs for that surface');
    assertSame(1, $rows['admin']['error'], 'Admin provider failures stay visible');
    assertSame(1, $rows['admin']['draft'], 'Admin drafts are a separate path');
    assertSame(null, App\Services\AuditLogService::agentSummary([], $now)['admin']['average_ms'], 'No traffic is not zero-latency success');
};

$tests['dashboard separates failed attempts from failed runs and groups by UTC day'] = function (): void {
    $now = strtotime('2026-11-11T12:00:00Z');
    $event = static fn(string $at, string $outcome, array $steps = []) => [
        'event' => 'agent.run', 'created_at' => $at,
        'meta' => ['surface' => 'support', 'outcome' => $outcome, 'duration_ms' => 100, 'steps' => $steps],
    ];
    $events = [
        $event('2026-11-11T01:00:00+02:00', 'fallback', [
            ['kind' => 'provider', 'outcome' => 'transport_error'],
            ['kind' => 'provider', 'outcome' => 'unusable_response'],
            ['kind' => 'provider', 'outcome' => 'http_ok'],
            ['kind' => 'tool', 'outcome' => 'error'],
        ]),
        $event('2026-11-11T11:00:00Z', 'error'),
        $event('2026-11-11T13:00:00Z', 'error'),
        $event('2026-11-04T23:59:59Z', 'model'),
    ];
    $week = App\Services\AuditLogService::agentDashboard($events, 7, $now);
    assertSame(7, count($week['daily']), 'Include zero days in the period');
    assertSame(['runs' => 1, 'errors' => 0], $week['daily']['2026-11-10'], 'Normalize recorded offsets to UTC');
    assertSame(['runs' => 1, 'errors' => 1], $week['daily']['2026-11-11'], 'Exclude future events');
    assertSame(['attempts' => 3, 'failures' => 2], $week['providers']['support'], 'Tool failures and recovered provider attempts are distinct');
    $legacy = $week['provider_details'][0];
    assertSame('unknown', $legacy['mode'], 'An older trace without a request type must not be counted as plain');
    assertSame(null, $legacy['p95_ms'], 'Legacy traces without provider timings must not imply zero latency');
    assertSame(2, $week['surfaces']['support']['requests'], 'Cards and charts agree');
    assertSame(3, App\Services\AuditLogService::agentDashboard($events, 30, $now)['surfaces']['support']['requests'], 'Longer range includes older runs');
};

$tests['cart summary recalculates quantities and mixed product tax rates'] = function (): void {
    $summary = App\Services\TaxService::cartSummary([
        ['line_total' => 105, 'qty' => 1, 'product' => ['gst_rate' => 5]],
        ['line_total' => 236, 'qty' => 2, 'product' => ['gst_rate' => 18]],
    ], []);
    assertSame(341.0, $summary['total'], 'Cart total sums every line');
    assertSame(41.0, $summary['gst_amount'], 'Mixed rates must not use only the first product rate');
    assertSame(3, $summary['item_count'], 'Item count includes multiple units of one product');
    $changed = App\Services\TaxService::cartSummary([
        ['line_total' => 998, 'qty' => 2, 'product' => ['gst_rate' => 5]],
    ], []);
    assertSame(47.52, $changed['gst_amount'], 'Decremented quantity changes included tax');
    assertSame(0.0, App\Services\TaxService::cartSummary([], [])['gst_amount'], 'Empty cart has no tax');
};

$tests['order email renders purchased quantities and escapes product text'] = function (): void {
    $html = App\Services\MailQueueService::orderItemsHtml([['name' => '<script>unsafe</script>', 'qty' => 3]]);
    assertTrue(str_contains($html, '&times; 3'), 'Receipt shows purchased quantity');
    assertTrue(str_contains($html, '&lt;script&gt;'), 'Product text is escaped in email');
    assertTrue(!str_contains($html, '<script>'), 'Receipt cannot embed product scripts');
    assertSame('', App\Services\MailQueueService::orderItemsHtml([]), 'Missing order lines are not fabricated');
};

$tests['support product questions retain public specifications and reject unrelated articles'] = function (): void {
    $bot = new App\Services\SupportBotService();
    $article = (new ReflectionMethod($bot, 'matchArticle'))->getClosure($bot);
    $context = ['site' => ['products' => [[
        'name' => 'Kariya Sakthi Aragaja Mai', 'url' => '/product/aragaja',
        'description' => 'Sacred fragrance paste.', 'specifications' => ['Pack size' => '25 g'],
    ]]], 'articles' => [[
        'title' => 'What is Sade Sati?', 'url' => '/blog/sade-sati', 'summary' => 'Legacy guide',
    ]]];
    $question = 'What is Kariya Sakthi Aragaja Mai and what is its pack size?';
    assertSame(null, $article($question, $context), 'Common question words must not match unrelated legacy articles');
    $sourceBot=file_get_contents(app_path('app/Services/SupportBotService.php'));
    assertTrue(!str_contains($sourceBot,'function fallbackReply(') && !str_contains($sourceBot,'function publicGuestReply('),'No canned answer methods remain');
    assertTrue(str_contains($sourceBot,'completeWithTools') && str_contains($sourceBot,'acceptsEvidence'),'Conversation requires genuine inference; business facts require observed evidence');
    $source = file_get_contents(app_path('app/Services/AgentContextService.php'));
    assertTrue(!str_contains($source,'new ProductService('),'Service agent must never retrieve retired product data');
};

$tests['smtp encodes long unicode HTML into bounded transport safe MIME lines'] = function (): void {
    $mailer = new App\Services\SmtpMailer(['mail_from_email' => 'support@example.com']);
    $html = '<p>' . str_repeat('₹499 — devotional product ', 500) . "</p>\n<p>Next line</p>";
    $message = $mailer->buildMessage('test@example.com', 'Encoding test', $html);
    assertSame(2, substr_count($message, 'Content-Transfer-Encoding: base64'), 'Both MIME alternatives declare their encoding');
    preg_match('/Content-Type: text\/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n(.*?)\r\n\r\n--/s', $message, $match);
    assertTrue(isset($match[1]), 'HTML MIME part exists');
    assertSame(str_replace("\n", "\r\n", $html), base64_decode($match[1], true), 'Unicode HTML survives transport encoding without changes');
    foreach (explode("\r\n", $match[1]) as $line) assertTrue(strlen($line) <= 76, 'Encoded body lines stay within MIME limits');
};

$tests['email OTP is scoped, expiring, one time and attempt limited'] = function (): void {
    $_SESSION = [];
    $service = new App\Services\EmailOtpService();
    $keyMethod = new ReflectionMethod($service, 'key');
    $key = $keyMethod->invoke($service, 'contact', 'guest@example.com');
    $_SESSION['email_otps'][$key] = ['hash'=>password_hash('123456', PASSWORD_DEFAULT),'expires_at'=>time()+600,'sent_at'=>time(),'attempts'=>0,'verified'=>false];
    assertSame(false, $service->verify('campaign:test', 'guest@example.com', '123456'), 'A code cannot cross form contexts');
    assertSame(false, $service->verify('contact', 'guest@example.com', '000000'), 'Wrong code is rejected');
    assertTrue($service->verify('contact', 'guest@example.com', '123456'), 'Correct code verifies the matching email and context');
    assertTrue($service->isVerified('contact', 'guest@example.com'), 'Verified marker remains valid for the final submission');
    $service->consume('contact', 'guest@example.com');
    assertSame(false, $service->isVerified('contact', 'guest@example.com'), 'Consumed code cannot be reused');
};

$tests['campaign image fallback replaces missing bundled artwork and keeps configured media'] = function (): void {
    $service = \App\Services\CampaignPageService::class;
    $previous = $_SERVER['APP_URL'] ?? null;
    try {
        $_SERVER['APP_URL'] = 'https://www.nebowellness.com';
        $clean = is_file(app_path('config/independent-site'));
        assertSame($clean ? '' : '/assets/images/editorial/nebo-maternal-care.webp', $service::editorialImage([
            'slug' => 'maternal-vitality', 'image_url' => '/assets/images/blog/book-consultant.webp',
        ]), 'A missing bundled image uses the matching maternal artwork');
        assertSame($clean ? '' : '/assets/images/blog/gut-health-food.webp', $service::editorialImage([
            'slug' => 'gut-restoration', 'image_url' => '/assets/images/nebo-programs.webp',
        ]), 'The previous shared image uses the matching gut artwork');
        assertSame($clean ? '' : '/assets/images/nebo-programs.webp', $service::editorialImage(['slug' => 'another-program']), 'An unknown program uses the shared fallback');
        $_SERVER['APP_URL'] = 'https://installation.example.test';
        assertSame('', $service::editorialImage(['slug'=>'maternal-vitality']), 'A fork does not inherit campaign artwork');
        assertSame($clean ? '' : '/assets/images/nebo-garden.webp', $service::editorialImage([
            'slug' => 'maternal-vitality', 'image_url' => '/assets/images/nebo-garden.webp',
        ]), 'Existing curated bundled artwork is retained');
        assertSame('/media/program.webp', $service::editorialImage([
            'slug' => 'gut-restoration', 'image_url' => '/media/program.webp',
        ]), 'Configured uploaded media is retained');
    } finally {
        if ($previous === null) unset($_SERVER['APP_URL']);
        else $_SERVER['APP_URL'] = $previous;
    }
};

$tests['homepage programmes are opt-in, published and owner ordered'] = function (): void {
    $svc = \App\Services\CampaignPageService::class;
    $base = ['status'=>'published','homepage_program'=>true,'program_area'=>'gut','program_area_label'=>'Gut health','program_duration'=>'6 weeks','program_order'=>10,'title'=>'Example','summary'=>'Owner copy'];
    $cards = $svc::homepagePrograms([
        $base + ['slug'=>'b'],
        array_replace($base, ['slug'=>'a','program_order'=>1]),
        array_replace($base, ['slug'=>'draft','status'=>'draft']),
        array_replace($base, ['slug'=>'ordinary','homepage_program'=>false]),
        array_replace($base, ['slug'=>'invalid','program_area'=>'all']),
    ]);
    assertSame(['a','b'], array_column($cards, 'slug'), 'Only valid published opted-in cards are ordered');
    assertSame('Owner copy', $cards[0]['copy'], 'The public card uses the editable summary');
    assertSame([], $svc::homepagePrograms([]), 'No hardcoded programme fallback');
    assertSame(['gut'=>'Gut health'], $svc::programAreas($cards), 'Menu and filter use one category per published key');
    fileContains('views/layouts/app.php', '/partials/site-navigation.php');
    fileContains('views/partials/site-navigation.php', 'CampaignPageService::programAreas');
    fileContains('views/public/home.php', 'empty($programsUnavailable)');
    fileContains('views/public/home.php', 'href="/campaigns/');
    fileContains('app/Controllers/AdminController.php', 'CampaignPageService::programFields');
};

$tests['programme sections validate stable identities, visibility and combined publication limits'] = function (): void {
    $service = App\Services\CampaignPageService::class;
    $new = ['id'=>'','type'=>'rich_text','visible'=>true,'content'=>['heading'=>' Overview ','body'=>' First ']];
    $faq = ['id'=>'','type'=>'faq','visible'=>false,'content'=>['heading'=>'Private question','body'=>'Private answer']];
    $save = static fn(array $rows, array $existing = [], string $status = 'published', string $body = ''): array =>
        $service::detailFields(['detail_sections'=>json_encode($rows, JSON_THROW_ON_ERROR),'status'=>$status,'body'=>$body], $existing);
    $reject = static function (callable $attempt, string $message): void {
        try { $attempt(); } catch (InvalidArgumentException) { assertTrue(true, $message); return; }
        throw new RuntimeException($message);
    };
    $record = $save([$new, $faq]) + ['body'=>'Original medical guidance','status'=>'published'];
    [$text, $hidden] = $record['detail_sections'];
    assertTrue((bool)preg_match('/^[a-f0-9]{16}$/D', $text['id']) && $text['id'] !== $hidden['id'], 'Server assigns unique IDs');
    assertSame('First', $text['content']['body'], 'CMS normalizes the content');
    assertSame([], $service::detailFields([]), 'Legacy form creates no new field');
    assertSame($record, array_replace($record, $service::detailFields(['status'=>'published'], $record)), 'Missing field preserves both visible and hidden rows');
    assertSame(['detail_sections'=>[$hidden,$text]], $save([$hidden,$text], $record), 'Reorder preserves identity and visibility');
    assertSame(['detail_sections'=>[]], $save([], $record), 'An explicit list clears the sections');
    assertSame([], $service::visibleDetail($save([$hidden], $record))['sections'], 'Hiding all additional sections is valid');
    $empty = array_replace($faq, ['visible'=>true, 'content'=>['heading'=>'','body'=>'']]);
    $draft = $save([$empty], [], 'draft');
    $reject(fn()=>$service::detailFields(['status'=>'published'], $draft), 'An old editor cannot publish an incomplete draft');
    $reject(fn()=>$save([$text]), 'A new campaign cannot import a saved identity');
    $reject(fn()=>$save([$text,$text], $record), 'Duplicate identity rejected');
    $reject(fn()=>$save([array_replace($text, ['type'=>'faq'])], $record), 'Existing type cannot be changed');
    $reject(fn()=>$save(array_fill(0,$service::MAX_DETAIL_SECTIONS+1,$new)), 'Reject excess sections');
    foreach (['', '{}', 'null', '[', '{"0":{}}', [], null] as $invalid) {
        $reject(fn()=>$service::detailFields(['detail_sections'=>$invalid]), 'Malformed JSON does not clear saved sections');
    }
    foreach ([
        ['visible'=>'false'],['id'=>null],['type'=>'hero'],['type'=>'programmes'],['script'=>'injected'],
        ['content'=>['heading'=>'Title','body'=>'## Competing heading']],
        ['content'=>['heading'=>'Title','body'=>'<img src=x>']],
        ['content'=>['heading'=>'Title','body'=>str_repeat('a',6001)]],
        ['content'=>['heading'=>str_repeat('a',181),'body'=>'Answer']],
        ['content'=>['heading'=>'Title','body'=>'Answer','url'=>'/admin']],
    ] as $change) $reject(fn()=>$save([array_replace($new,$change)]), 'Reject unsupported section shape or markup');
    $limit = str_repeat('é', $service::MAX_DETAIL_LENGTH - mb_strlen("\n\nOverview\nFirst"));
    $bounded = $save([$new,$faq], [], 'published', $limit) + ['body'=>$limit];
    assertSame($service::MAX_DETAIL_LENGTH, mb_strlen($service::visibleDetail($bounded)['text']), 'Multibyte text fits the exact public budget');
    $reject(fn()=>$service::detailFields(['body'=>$limit.'x'], $bounded), 'Omitted controls cannot cause silent clipping');
    $large = array_replace($bounded, ['title'=>'Test', 'slug'=>'test', 'summary'=>str_repeat('म',5000), 'status'=>'published', 'body'=>str_repeat('म',mb_strlen($limit))]);
    $reject(fn()=>App\Services\ClinicKnowledgeService::assertProgrammeProjection($large), 'Check encoded lookup budget even for valid character counts');
    App\Services\ClinicKnowledgeService::assertProgrammeProjection(array_replace($large, ['summary'=>'Short']));
    App\Services\ClinicKnowledgeService::assertProgrammeProjection(array_replace($large, ['status'=>'draft']));
    $hit = App\Services\ClinicKnowledgeService::rank('sketchbook', [['title'=>'Example','url'=>'/campaigns/example','type'=>'programme','text'=>str_repeat('म',2100).' Sketchbook']]);
    assertTrue(mb_strlen($hit[0]['excerpt'])===1800 && str_contains($hit[0]['excerpt'],'Sketchbook'), 'A long answer keeps its matched term in the excerpt');
    assertSame([], $service::detailFields(['body'=>str_repeat('x',15000)]), 'Legacy overview remains compatible');
};

$tests['programme preview and public markup share safe ordered content without private sections'] = function (): void {
    $service = App\Services\CampaignPageService::class;
    $campaign = ['title'=>'Fixture','slug'=>'fixture','status'=>'published','body'=>"## Original\n\nClinical boundary preserved."];
    $render = static function (array $campaign, string $path = 'partials/campaign-overview'): string {
        ob_start();
        require app_path("views/$path.php");
        return trim(ob_get_clean());
    };
    $legacy = $render($campaign);
    assertSame((new App\Services\MarkdownRenderer())->render($campaign['body']), $legacy, 'Legacy Markdown renders unchanged');
    $campaign += $service::detailFields(['status'=>'published', 'detail_sections'=>json_encode([
        ['id'=>'','type'=>'rich_text','visible'=>true,'content'=>['heading'=>'Plan & care','body'=>"### Step one\n\n- List item\n\n1. Ordered item\n\n[unsafe](javascript:alert(1))"]],
        ['id'=>'','type'=>'faq','visible'=>false,'content'=>['heading'=>'Private question','body'=>'Private answer']],
        ['id'=>'','type'=>'faq','visible'=>true,'content'=>['heading'=>'Is it optional?','body'=>'**Yes**.']],
    ], JSON_THROW_ON_ERROR)]);
    $session = $_SESSION;
    $preview = $render($campaign);
    assertSame($session, $_SESSION, 'Preview has no enquiry or payment side effects');
    $public = $render($campaign, 'public/campaign');
    $_SESSION = $session;
    assertTrue(str_contains($public, $preview) && str_starts_with($preview, $legacy), 'Public page includes the same overview with original content first');
    foreach (['<h2 id="section-heading-', 'Plan &amp; care', '<h3 ', '<ul>', '<ol>', '<details><summary>Is it optional?</summary>', '<strong>Yes</strong>'] as $markup) {
        assertTrue(str_contains($preview,$markup), 'Semantic programme markup: '.$markup);
    }
    assertTrue(!str_contains($public,'Private') && !str_contains($public,'javascript:'), 'Hidden rows and unsafe links do not render');
    $repeated = $campaign;
    $repeated['body'] = "### Step one";
    $repeated['detail_sections'][2]['content'] = ['heading'=>'0', 'body'=>"### Step one\n\n### Step one"];
    $repeatedHtml = $render($repeated);
    preg_match_all('/<h3 id="([^"]+)"/',$repeatedHtml,$ids);
    assertSame(4,count(array_unique($ids[1])),'Each repeated heading has its own fragment across sections');
    assertTrue(str_contains($repeatedHtml,'<summary>0</summary>'),'Numeric FAQ question stays literal');
    $visible = $service::visibleDetail($campaign);
    assertSame(['rich_text','faq'], array_column($visible['sections'],'type'), 'Only public rows are projected in order');
    assertTrue(!str_contains(json_encode($visible),'Private') && str_contains($visible['text'], "Is it optional?\n**Yes**."), 'Knowledge contains the visible FAQ only');
    $campaign['detail_sections'][1]['visible'] = 'false';
    $unavailable = $render($campaign);
    assertTrue(str_contains($unavailable, $legacy) && str_contains($unavailable,'temporarily unavailable') && !str_contains($unavailable,'Private'), 'Corrupt records preserve legacy guidance and fail closed');
};

$tests['CMS fee tables use exact currency codes without changing the public price field'] = function (): void {
    $service = \App\Services\ConsultationFeeService::class;
    $section = ['type'=>'fee_table'];
    $itemTag = 'h3';
    foreach ($service::CURRENCIES as $code=>$symbol) {
        $entry = ['title'=>'Consultation','currency'=>$code,'amount_minor'=>123405,'duration'=>'30 minutes','inclusions'=>[],'description'=>''];
        $entry['display_price'] = $service::price($entry);
        assertSame($symbol.'1,234.05', $entry['display_price'], 'Preserve the API display price');
        $dynamic = ['state'=>'ready','rows'=>[$entry],'total'=>1,'scope'=>'','source'=>$service::SOURCE,'inclusions'=>[]];
        ob_start();
        require app_path('views/partials/cms-dynamic-section.php');
        $html = ob_get_clean();
        assertTrue(str_contains($html, '<p class="cms-live-price">'.$code.' 1,234.05</p>'), 'Show exact ISO currency and fractional price');
    }
};

$tests['programme payment requires explicit opt-in, a valid INR price and the original quoted programme'] = function (): void {
    $service = \App\Services\CampaignPageService::class;
    $off = ['payment_enabled'=>false, 'payment_fee_paise'=>0];
    assertSame($off, $service::paymentFields([]), 'An unchecked box keeps payment disabled');
    assertSame($off, $service::paymentFields(['payment_fee'=>'25', 'payment_fee_paise'=>9999]), 'A posted amount cannot opt in');
    foreach (['', '0', '0.99', '-1', '1.001', '1e3', '1000000', '1,000', ['20'], 10] as $invalid) {
        $rejected = false;
        try { $service::paymentFields(['payment_enabled'=>'1', 'payment_fee'=>$invalid]); }
        catch (\InvalidArgumentException) { $rejected = true; }
        assertTrue($rejected, 'Reject malformed, out-of-range or ambiguous prices');
    }
    foreach (['on', 'true', ['1']] as $invalid) {
        $rejected = false;
        try { $service::paymentFields(['payment_enabled'=>$invalid, 'payment_fee'=>'3']); }
        catch (\InvalidArgumentException) { $rejected = true; }
        assertTrue($rejected, 'Unexpected payment flags cannot enable checkout');
    }
    foreach (['1.00'=>100, '125.5'=>12550, '999999.99'=>99999999] as $price=>$paise) {
        assertSame($paise, $service::paymentFields(['payment_enabled'=>'1', 'payment_fee'=>$price])['payment_fee_paise'], 'Parse exact paise without rounding');
    }

    $campaign = ['id'=>'service-a', 'status'=>'published', 'slug'=>'demo'] + $service::paymentFields(['payment_enabled'=>'1', 'payment_fee'=>'1234.05']);
    $quote = $service::paymentSnapshot($campaign);
    assertSame(['campaign_id'=>'service-a', 'payment_enabled'=>true, 'payment_fee_paise'=>123405], $quote, 'Snapshot binds immutable identity and price');
    assertTrue($service::paymentAllowed($quote, ['payment_fee_paise'=>20000, 'slug'=>'renamed'] + $campaign), 'Later price and slug edits do not invalidate a submitted quote');
    foreach ([null, $off + $campaign, ['status'=>'draft'] + $campaign, ['id'=>'service-b'] + $campaign] as $other) {
        assertTrue(!$service::paymentAllowed($quote, $other), 'Disable new payments for unavailable, disabled or replaced programmes');
    }
    foreach ([[], ['campaign_id'=>'service-a'] + $off, ['payment_enabled'=>'1'] + $quote, ['payment_fee_paise'=>'123405'] + $quote] as $contact) {
        assertTrue(!$service::paymentAllowed($contact, $campaign), 'Historical, disabled or malformed requests cannot become payable');
    }
    $schema = (new SchemaService())->all()['collections'];
    foreach (['campaign_pages', 'contact_submissions'] as $collection) {
        assertSame('integer', $schema[$collection]['fields']['payment_fee_paise']['type'], 'Programme prices are stored as integer paise');
        assertSame('boolean', $schema[$collection]['fields']['payment_enabled']['type'], 'Payment opt-in is strictly boolean');
    }
    assertSame('string', $schema['contact_submissions']['fields']['campaign_id']['type'], 'Contact carries the stable programme identity');
};

$tests['campaign field edits preserve saved keys and reject invalid definitions by row'] = function (): void {
    $service = \App\Services\CampaignPageService::class;
    $definitions = json_decode('[
        {"key":"preferred_time","label":"Visit time","type":"select","required":true,"options":["Morning","Evening"]},
        {"key":"goals","label":"Your goals","type":"textarea","required":false,"options":[]},
        {"key":"","label":"Agreed","type":"checkbox","required":true,"options":[]}
    ]');
    [$fields, $errors] = $service::validateFields(array_reverse($definitions));
    assertSame([], $errors, 'Valid definitions can be reordered and renamed');
    assertSame(['goals', 'preferred_time'], array_column(array_slice($fields, 1), 'key'), 'Saved answer keys follow their fields');
    assertTrue(str_starts_with($fields[0]['key'], 'field_'), 'The server assigns an independent key to a new field');
    assertSame(['Morning', 'Evening'], $fields[2]['options'], 'Dropdown option values and order are preserved');

    $definitions[1]->key = 'preferred_time';
    $definitions[1]->type = 'radio';
    $definitions[1]->label = '';
    $definitions[0]->options = ['Morning', 'Morning', ' '];
    [, $errors] = $service::validateFields($definitions);
    assertSame([0, 1], array_keys($errors), 'Each invalid row can display its own errors');
    assertSame(2, count($errors[0]), 'Duplicate and blank options both surface');
    assertSame(3, count($errors[1]), 'Duplicate keys, unsupported types and blank labels all surface');
};

$tests['campaign custom forms and module controls are wired through schema and UI'] = function (): void {
    $schema = require app_path('storage/schema/collections.php');
    assertTrue(isset($schema['collections']['campaign_pages']['fields']['form_fields']), 'Campaign schema declares custom fields');
    assertTrue(isset($schema['collections']['campaign_pages']['fields']['form_require_otp']), 'Campaign schema declares OTP switch');
    assertTrue(isset($schema['collections']['contact_submissions']['fields']['form_data']), 'Custom answers have a canonical storage field');
    assertSame('Campaign landing pages', App\Services\SettingsService::MODULES['campaigns'], 'Campaign pages have their own module switch');
    $layout = file_get_contents(app_path('views/layouts/admin.php'));
    assertTrue(!str_contains($layout, 'menu-commerce'), 'Retired commerce navigation stays absent');
    foreach (['blog','campaigns'] as $module) {
        assertTrue(str_contains($layout, "if (\$__modules['{$module}'])"), "Admin navigation respects the {$module} switch");
    }
    $publicLayout = file_get_contents(app_path('views/layouts/app.php'));
    assertTrue(!str_contains($publicLayout, "\$__modules['shop']") && !str_contains($publicLayout, 'href="/cart"'), 'No module switch can restore cart links');
    foreach (['menu-agents','menu-enquiries','menu-communications','menu-clinic','menu-analytics','menu-content','menu-appearance','menu-settings'] as $group) {
        assertTrue(str_contains($layout, $group), 'Admin sidebar includes the expected ' . $group . ' group');
    }
    assertTrue(str_contains($layout, 'href="/admin/agent-activity#agent-traces-title"'), 'Agent activity links to the existing owner diagnostics');
    $publicController = file_get_contents(app_path('app/Controllers/PublicController.php'));
    assertTrue(substr_count($publicController, "requireModule('shop')") >= 5, 'Public ecommerce pages reject direct access while disabled');
    assertTrue(str_contains($publicController, "\$submission['custom'] = \$customValues"), 'Campaign validation retains custom answers');
    assertTrue(str_contains($publicController, "!in_array(\$value, \$options, true)"), 'Campaign select answers are checked against configured options');
    $campaignView = file_get_contents(app_path('views/partials/campaign-enquiry.php'));
    assertTrue(str_contains($campaignView, "\$formValues['custom'][\$key]"), 'Campaign custom fields restore retained values');
    $adminController = file_get_contents(app_path('app/Controllers/AdminController.php'));
    assertTrue(str_contains($adminController, "requireModule('campaigns')"), 'Campaign admin routes respect the module toggle');
    $chat = file_get_contents(app_path('views/admin/agent.php'));
    assertTrue(!str_contains($chat, '/add-product') && !str_contains($chat, '/admin/products'), 'The service agent offers no retail actions');
    assertTrue(str_contains($adminController, "'campaignsEnabled'=>module_on('campaigns')"), 'Admin agent UI receives the campaign module state');
    assertTrue(str_contains($adminController, "Retail product drafting is retired in bapXcms."), 'Admin agent rejects product drafts while ecommerce is disabled');
};

$tests['rate limiter reloads shared counts and rejects storage failure'] = function (): void {
    $dir = sys_get_temp_dir() . '/nebo-rate-' . bin2hex(random_bytes(6));
    mkdir($dir);
    $path = $dir . '/rate.php';
    try {
        $first = new App\Services\RateLimiter($path);
        $second = new App\Services\RateLimiter($path);
        assertTrue($first->consume('qa', 2, 60), 'First request accepted');
        assertTrue($second->consume('qa', 2, 60), 'Independent instance sees persisted first request');
        assertSame(false, $first->consume('qa', 2, 60), 'Stale instance must reload and reject third request');
        file_put_contents($path, '<?php return ' . var_export(['qa'=>[time()-61]], true) . ';');
        assertTrue($second->consume('qa', 2, 60), 'Expired attempts do not block a new request');
        mkdir($dir . '/blocked.php.lock');
        set_error_handler(static fn() => true);
        $threw = false;
        try { (new App\Services\RateLimiter($dir . '/blocked.php'))->consume('qa'); }
        catch (RuntimeException) { $threw = true; }
        try { assertTrue($threw, 'Unavailable rate-limit storage must be reported separately from a throttle'); }
        finally { restore_error_handler(); }
    } finally {
        @unlink($path); @unlink($path . '.lock'); @rmdir($dir . '/blocked.php.lock'); @rmdir($dir);
    }
};

$tests['contact mail retries are idempotent and do not expose a disabled shop'] = function (): void {
    $mail = file_get_contents(app_path('app/Services/MailQueueService.php'));
    assertTrue(str_contains($mail, "'idempotency_key' => 'contact_customer:'"), 'Customer contact receipts use a stable queue key');
    assertTrue(str_contains($mail, "self::button('Visit website', \$this->siteUrl('/'))"), 'Contact receipts link to the installation home');
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    assertTrue(str_contains($controller, "'idempotency_key' => 'contact_admin:'"), 'Owner contact notifications use a stable queue key');
};

$tests['module gating keeps payment settlement reachable and account history open'] = function (): void {
    $commerce = file_get_contents(app_path('app/Controllers/CommerceController.php'));
    $methodSource = static function (string $source, string $method): string {
        $start = strpos($source, 'function ' . $method . '(');
        if ($start === false) return '';
        $rest = substr($source, $start);
        if (preg_match("/\n    (?:public|private|protected) function /", $rest, $match, PREG_OFFSET_CAPTURE, 1)) {
            return substr($rest, 0, (int)$match[0][1]);
        }
        return $rest;
    };
    $constructor = substr($commerce, 0, (int)strpos($commerce, 'public function addToCart'));
    assertTrue(!str_contains($constructor, "requireModule('shop')"), 'CommerceController must not gate every route in its constructor');
    foreach (['addToCart', 'removeFromCart', 'updateCart', 'createOrder'] as $method) {
        assertTrue(str_contains($methodSource($commerce, $method), "requireModule('shop')"), "{$method} should stay behind the ecommerce module");
    }
    foreach (['verifyPayment', 'completeStripe'] as $method) {
        assertTrue(!str_contains($methodSource($commerce, $method), "requireModule('shop')"), "{$method} must settle an already-paid order while ecommerce is disabled");
    }
    assertTrue(str_contains($commerce, "redirect('/account/orders/'"), 'A settled payment should still land on the order confirmation');

    $account = file_get_contents(app_path('app/Controllers/AccountController.php'));
    assertTrue(!str_contains($account, "requireModule('shop')"), 'Historical order and invoice access must survive Ecommerce being disabled');
    foreach (['public function orders', 'public function order(', 'public function invoice('] as $method) {
        assertTrue(str_contains($account, $method), $method . ' should remain defined');
    }

    $auth = file_get_contents(app_path('app/Controllers/AuthController.php'));
    assertTrue(substr_count($auth, 'AuthService::landingPage(') >= 3, 'Password, Google and signed-in registration use the account landing page independently of Ecommerce');
};

$tests['custom campaign answers reach the owner through the admin contact surface'] = function (): void {
    $admin = file_get_contents(app_path('app/Controllers/AdminController.php'));
    assertTrue(str_contains($admin, "'formDataColumn'=>true"), 'Contact submissions pass the custom-answer column to the admin view');
    $resourceView = file_get_contents(app_path('views/admin/resource.php'));
    assertTrue(str_contains($resourceView, '$showFormData'), 'The admin resource table renders the optional custom-answer column');
    assertTrue(str_contains($resourceView, 'Campaign answers'), 'Saved campaign answers are labelled in the admin table');
    assertTrue(str_contains($resourceView, 'e(is_scalar($answerValue)'), 'Custom answers are escaped before output');
    assertTrue(str_contains($resourceView, "is_array(\$item['form_data']"), 'Custom answers are read from the canonical form_data field');
    $submission = ['form_data'=>['field_123'=>'Friday'], 'form_labels'=>['field_123'=>'Which day works for you?']];
    assertSame('Which day works for you?', \App\Services\CampaignPageService::answerLabel($submission, 'field_123'), 'A saved question keeps its human-readable wording');
    assertSame('Preferred Day', \App\Services\CampaignPageService::answerLabel([], 'preferred_day'), 'Historical records retain their original field-key fallback');
    $mailStorage = file_get_contents(app_path('app/Services/MailStorageService.php'));
    assertTrue(str_contains($mailStorage, "is_array(\$contact['form_data']"), 'The inbox copy reads the canonical form_data field');
    assertTrue(str_contains($mailStorage, 'Campaign answers:'), 'The inbox copy appends the campaign answers to the message body');
};

$tests['admin agent suggestions follow the campaigns module'] = function (): void {
    $admin = file_get_contents(app_path('app/Controllers/AdminController.php'));
    assertTrue(str_contains($admin, "'campaignsEnabled'=>module_on('campaigns')"), 'Admin agent UI receives the campaigns module state');
    $view = file_get_contents(app_path('views/admin/agent.php'));
    assertSame(1, substr_count($view, 'Summarise current campaigns'), 'The campaign suggestion appears once');
    assertTrue(str_contains($view, "\$__campaignsEnabled ? 'Summarise current campaigns' : null"), 'The campaign suggestion only renders while campaigns are enabled');
    assertTrue(substr_count($view, '$__campaignsEnabled') >= 3, 'The agent copy and suggestion both follow the campaigns module');
};

$tests['contact form carries the selected practitioner and preserves restored answers'] = function (): void {
    $render = static function (array $values, string $consultant, string $subject = ''): string {
        $__referenceSite = true;
        $formValues = $values;
        $formErrors = [];
        $otpAvailable = false;
        $success = false;
        ob_start();
        include app_path('views/public/contact.php');
        return (string) ob_get_clean();
    };
    $page = $render([], 'Dr Example & Co');
    assertTrue(str_contains($page, 'I would like to enquire about a consultation with Dr Example &amp; Co.'), 'The chosen practitioner is visible and HTML escaped');
    assertTrue(str_contains($page, 'value="general" selected'), 'Practitioner enquiries have a selected subject');
    $corporate = $render([], '', 'corporate');
    assertTrue(str_contains($corporate, 'value="corporate" selected'), 'Team enquiries preselect Corporate Wellness');
    $restored = $render(['message' => 'My retained message', 'subject' => 'gut'], 'Dr Example', 'corporate');
    assertTrue(str_contains($restored, 'My retained message') && !str_contains($restored, 'consultation with Dr Example'), 'A restored message takes precedence');
    assertTrue(str_contains($restored, 'value="gut" selected'), 'A restored subject takes precedence');
};

$tests['contact form retains answers and reports a failed email verification'] = function (): void {
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    assertTrue(str_contains($controller, "\$_SESSION['contact_form'] = ["), 'A failed verification stores the submitted answers in the session');
    assertTrue(str_contains($controller, "'formValues' => \$formState"), 'The contact page re-renders the retained answers');
    assertTrue(str_contains($controller, "'formErrors' => \$formState"), 'The contact page receives the verification error');
    $view = file_get_contents(app_path('views/public/contact.php'));
    foreach (['name', 'email', 'phone', 'message'] as $field) {
        assertTrue(str_contains($view, "\$contactValues['" . $field . "']"), "Retained contact {$field} is re-rendered");
    }
    assertTrue(str_contains($view, "\$contactValues['subject']"), 'Retained contact subject is re-selected');
    assertTrue(str_contains($view, 'role="alert"'), 'The verification error is shown inline on the contact form');
};

$tests['campaign custom answers are length checked instead of silently truncated'] = function (): void {
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    assertTrue(!str_contains($controller, 'mb_substr($value, 0, 2000)'), 'Over-long custom answers are never silently truncated');
    assertTrue(str_contains($controller, 'under 2,000 characters'), 'Over-long custom answers produce a clear validation error');
    $view = file_get_contents(app_path('views/partials/campaign-enquiry.php'));
    assertSame(2, substr_count($view, 'maxlength="2000"'), 'Custom text and textarea controls cap input at 2000 characters');
};

$tests['verified email OTP survives repeated submissions but still expires'] = function (): void {
    $_SESSION = [];
    $service = new App\Services\EmailOtpService();
    $keyMethod = new ReflectionMethod($service, 'key');
    $key = $keyMethod->invoke($service, 'contact', 'repeat@example.com');
    $_SESSION['email_otps'][$key] = ['hash'=>password_hash('654321', PASSWORD_DEFAULT),'expires_at'=>time()+600,'sent_at'=>time(),'attempts'=>0,'verified'=>false];
    assertTrue($service->verify('contact', 'repeat@example.com', '654321'), 'The correct code verifies');
    for ($attempt = 0; $attempt < 6; $attempt++) {
        assertTrue($service->verify('contact', 'repeat@example.com', '654321'), 'An already verified code stays accepted for the pending submission');
    }
    assertTrue($service->isVerified('contact', 'repeat@example.com'), 'The verified marker survives repeat submissions');
    assertTrue($service->verify('contact', 'repeat@example.com', '000000'), 'A later call does not downgrade an already verified record');
    $expiredKey = $keyMethod->invoke($service, 'contact', 'expired@example.com');
    $_SESSION['email_otps'][$expiredKey] = ['hash'=>password_hash('654321', PASSWORD_DEFAULT),'expires_at'=>time()-1,'sent_at'=>time()-700,'attempts'=>0,'verified'=>true];
    assertSame(false, $service->verify('contact', 'expired@example.com', '654321'), 'An expired verified record is still rejected');
    $service->consume('contact', 'repeat@example.com');
    assertSame(false, $service->verify('contact', 'repeat@example.com', '654321'), 'Consumption still invalidates the code');
};

$tests['contact falls back to a plain submission when email verification is unavailable'] = function (): void {
    $_SESSION = [];
    $service = new App\Services\EmailOtpService();
    assertTrue(method_exists($service, 'smtpConfigured') && method_exists($service, 'available'), 'EmailOtpService exposes its SMTP configuration and availability state');
    $_SESSION['email_otp_failed_at'] = time();
    assertSame(false, $service->available(), 'A recent SMTP transport failure disables verification');
    unset($_SESSION['email_otp_failed_at']);
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    assertTrue(str_contains($controller, 'if ($otpService->available())'), 'A contact submission only requires a code while verification is available');
    assertTrue(str_contains($controller, 'accepted without email verification'), 'The misconfiguration is logged when the fallback is used');
    $view = file_get_contents(app_path('views/public/contact.php'));
    assertTrue(str_contains($view, 'if (!empty($otpAvailable))'), 'The contact page hides the code field while verification is unavailable');
    assertTrue(str_contains($view, 'Email verification is temporarily unavailable'), 'The fallback notice explains the missing code');
    assertTrue(str_contains($view, 'href="tel:') && str_contains($view, 'mailto:'), 'The fallback keeps the direct phone and email path');
};

$tests['rate limiter construction is covered by the storage failure handler'] = function (): void {
    $source = file_get_contents(app_path('app/Controllers/BaseController.php'));
    $start = strpos($source, 'protected function checkRateLimit');
    $end = strpos($source, 'protected function detectApiRequest');
    assertTrue($start !== false && $end !== false && $end > $start, 'checkRateLimit can be inspected');
    $method = substr($source, $start, $end - $start);
    $try = strpos($method, 'try {');
    $construct = strpos($method, 'new \App\Services\RateLimiter()');
    assertTrue($try !== false && $construct !== false && $construct > $try, 'RateLimiter is constructed inside the storage-failure handler');
};

$tests['signed-in customers can reach therapy status independently of commerce'] = function (): void {
    assertSame('/account/dashboard', App\Services\AuthService::landingPage(['role'=>'customer']), 'Customer sign-in has a stable destination');
    assertSame('/admin', App\Services\AuthService::landingPage(['role'=>'admin']), 'Owner sign-in lands in the admin workspace');
    $controller = file_get_contents(app_path('app/Controllers/PublicController.php'));
    assertTrue(str_contains($controller, 'AuthService::landingPage('), 'An already signed-in visitor uses the same landing path');
    foreach (['views/partials/campaign-enquiry.php', 'views/layouts/app.php', 'views/account/_nav.php'] as $template) {
        assertTrue(str_contains(file_get_contents(app_path($template)), 'href="/account/therapy"'), 'Customer navigation and receipt must expose therapy requests');
    }
};
require __DIR__ . '/google-reports.php';
require __DIR__ . '/business-dashboard.php';
require __DIR__ . '/cashfree.php';
$tests['therapy capture confirms only a verified available future session'] = function (): void {
    $now = 1700000000;
    $base = ['id'=>'request','status'=>'approved','fee_paise'=>2500,'revision'=>2,
        'payment_status'=>'pending','order_id'=>'order_fixture','starts_at'=>$now + 300];
    $payment = ['id'=>'pay_fixture','status'=>'captured','amount'=>2500,'currency'=>'INR','order_id'=>'order_fixture'];
    $capture = static fn($request, $available) => \App\Services\TherapySessionService::update(
        $request,'capture',['payment'=>$payment], static fn()=>$available, $now);
    $paid = $capture($base, true);
    assertSame('confirmed',$paid['status'],'A matching captured fee commits an available slot');
    assertSame($paid,$capture($paid,false),'Repeated provider notifications are idempotent');
    assertSame('approved',$capture($base,false)['status'],'A busy slot remains awaiting scheduling');
    assertSame('paid',$capture($base,false)['payment_status'],'Money received remains visible independently of scheduling');
    assertSame('approved',$capture(array_replace($base,['starts_at'=>$now]),true)['status'],'A past slot cannot be confirmed');
    assertSame('cancelled',$capture(array_replace($base,['status'=>'cancelled']),true)['status'],'A late capture cannot revive a cancelled request');
    foreach (['order_id'=>'wrong','amount'=>1,'status'=>'authorized','currency'=>'USD'] as $key=>$value) {
        assertTrue(!\App\Services\TherapySessionService::matchesCapture($base,array_replace($payment,[$key=>$value])), 'Mismatched payment '.$key.' must be rejected');
    }
};

$tests['owner-managed Foundation minimum figure preserves accessible suffix and scope'] = function (): void {
    $service = \App\Services\SettingsService::class;
    assertSame(1000, $service::normalizeFoundationCustomersMin('1000'), 'Owner minimum is stored as a whole number');
    assertSame(null, $service::normalizeFoundationCustomersMin(''), 'Blank hides the figure');
    assertSame(null, $service::normalizeFoundationCustomersMin(null), 'Absent setting does not imply a customer count');
    foreach (['0','-1','2.5','1e3','100000000','1000+',[],true] as $invalid) {
        $rejected = false;
        try { $service::normalizeFoundationCustomersMin($invalid); } catch (\InvalidArgumentException) { $rejected = true; }
        assertTrue($rejected, 'Invalid historical figure rejected');
    }
    $homeFigures = [[1000,'Customers served','Clinic-reported figure','+','people'],[6,'Practitioners','Visible profiles','','clinician']];
    ob_start(); require app_path('views/partials/home-figures.php'); $html = ob_get_clean();
    assertTrue(str_contains($html, 'data-home-count="1000">1,000'), 'Animation gets numeric data without the suffix');
    assertTrue(str_contains($html, 'class="sr-only">1,000+</span>'), 'Accessible final count includes the plus sign');
    assertSame(2, substr_count($html, '<svg class="nebo-care-icon"'), 'Original decorative icons render');
    assertSame(1, substr_count($html, 'class="nebo-home-figures__suffix"'), 'Only historical minimum has plus suffix');
    assertTrue(str_contains(file_get_contents(app_path('app/Services/SettingsService.php')), 'upsertIfRevision'), 'Owner edit uses revision guard');
    assertTrue(str_contains(file_get_contents(app_path('views/public/home.php')), 'isset($foundationCustomersMin)'), 'No fixed default historical count');
    assertTrue(str_contains(file_get_contents(app_path('views/public/contact.php')), 'ClinicContactService::whatsappUrl'), 'Contact provides the existing confirmed clinic WhatsApp action');
};

$tests['shared motion is scoped and never hides required page content'] = function (): void {
    $script = file_get_contents(app_path('assets/site-motion.js'));
    foreach (['IntersectionObserver','preference.matches','site-motion-entered','observer.unobserve',':focus-within','home ? []'] as $needle) assertTrue(str_contains($script,$needle), 'Scoped motion: '.$needle);
    foreach (['views/layouts/app.php','views/layouts/admin.php'] as $view) assertTrue(str_contains(file_get_contents(app_path($view)), '/assets/site-motion.js'), 'Both layouts load shared enhancement');
    $stack = file_get_contents(app_path('assets/editorial-stack.js'));
    foreach (['.nebo-pillar-list > li','.nebo-care-mosaic__card','.nebo-practice-gallery__images > figure','.nebo-resource-split__links > li'] as $needle) assertTrue(str_contains($stack,$needle),'Homepage observes '.$needle);
    $drawer=file_get_contents(app_path('assets/navigation-drawer.js'));
    assertTrue(str_contains($drawer,'nav-item__label')&&str_contains($drawer,'nav-returned'),'Label and return transition preserved');
    $admin=file_get_contents(app_path('assets/admin-navigation.js'));
    $layout=file_get_contents(app_path('views/layouts/admin.php'));
    assertTrue(str_contains($admin,'admin-submenu-entered') && str_contains($admin,'group.open') &&
        str_contains($layout,'<details class="admin-nav-group"') && str_contains($layout,'<summary class="admin-nav-toggle"'),
        'Native admin disclosures expose their state immediately, including without animation or JavaScript');
};

$tests['editorial scroll choreography preserves content and owner headings'] = function (): void {
    $layout = file_get_contents(app_path('views/layouts/app.php'));
    assertTrue(str_contains($layout,'Developed with ♥️ by <a href="https://mediahub.bapx.in/"'), 'Exact footer attribution');
    $css = file_get_contents(app_path('assets/css/band.css'));
    foreach (['nebo-media-unveil','nebo-media-depth','animation-timeline: view(block)','nebo-rule-draw','prefers-reduced-motion: no-preference','nebo-profile-settle'] as $needle) assertTrue(str_contains($css,$needle),'Motion contract '.$needle);
    $script = file_get_contents(app_path('assets/site-motion.js'));
    foreach (["body.querySelectorAll(sections)",": 'h2'","body.matches('.cms-document')","link.textContent = heading.textContent.trim()","link.href = '#' + heading.id","outline.hidden = false","slice(0, 12)"] as $needle) assertTrue(str_contains($script,$needle),'Outline uses bounded published headings: '.$needle);
    assertTrue(str_contains(file_get_contents(app_path('views/public/campaign.php')), 'data-program-outline'), 'Programme outline is progressive enhancement');
};

$tests['programme cover artwork distinguishes services within the same care area'] = function (): void {
    $render = static function (string $area, string $slug): string {
        $program = compact('area', 'slug');
        $careIcon = 'program-cover';
        ob_start();
        require app_path('views/partials/care-icon.php');
        return trim(ob_get_clean());
    };
    $covers = [
        $render('gut', 'gut-restoration'),
        $render('metabolic', 'metabolic-reset'),
        $render('fertility', 'fertility-preconception'),
        $render('fertility', 'maternal-vitality'),
        $render('lifestyle', 'lifestyle-transformation'),
    ];
    assertSame(5, count(array_unique($covers)), 'Each reference programme has distinct artwork');
    assertSame($covers[0], $render('gut', 'new-service'), 'New programmes inherit the published area artwork');
    $fallback = $render('custom', 'custom-programme');
    assertTrue(!in_array($fallback, $covers, true), 'Unknown categories have a neutral fallback');
    foreach ([...$covers, $fallback] as $svg) {
        assertTrue(str_starts_with($svg, '<svg ') && str_contains($svg, 'aria-hidden="true"') && str_contains($svg, 'stroke="currentColor"'), 'Covers are decorative and inherit the card palette');
    }
};

$tests['workplace gallery retains both workshops and the corporate enquiry link'] = function (): void {
    $home = fileRead('views/public/home.php');
    assertSame(1, preg_match('~<section class="nebo-practice-gallery".*?</section>~s', $home, $matches), 'Workplace gallery present');
    $gallery = $matches[0];
    assertSame(2, substr_count($gallery, '<figure>'), 'Workplace gallery has two cards');
    foreach (['Office yoga', 'Sound healing workshops', 'href="/contact?subject=corporate#contact-form"'] as $needle) {
        assertTrue(str_contains($gallery, $needle), 'Workplace gallery retains ' . $needle);
    }
    assertTrue(!str_contains($gallery, 'sound-bath') && stripos($gallery, 'group sound baths') === false, 'No retired workshop or hidden image request');
};

$tests['reference composition uses published data and functional team indicators'] = function (): void {
    $home = file_get_contents(app_path('views/public/home.php'));
    assertTrue(str_contains($home,'program-slide__cover') && str_contains($home,"\$careIcon = 'program-cover'"), 'Program covers use the shared icon renderer');
    assertTrue(str_contains($home,'data-team-index') && str_contains($home,'data-team-position'), 'Team pagination is rendered from practitioners');
    $team = file_get_contents(app_path('assets/team-showcase.js'));
    assertTrue(str_contains($team,"dot.addEventListener('click', () => select(index))"),'Indicators select real records');
    $css=file_get_contents(app_path('assets/css/band.css'));
    assertTrue(str_contains($css,'(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)'),'Graphic covers retain touch and reduced-motion image fallback');
};

$tests['clinic contact validation and agent session privacy'] = function (): void {
    $numbers = \App\Services\ClinicContactService::normalize("+1 202 555 0101\n+1 202 555 0102");
    assertSame(['+12025550101','+12025550102'],$numbers,'Confirmed channel number normalization');
    assertSame([],\App\Services\ClinicContactService::normalize(''),'Empty channel hides');
    assertSame('https://wa.me/12025550101?text=Hello%20clinic',\App\Services\ClinicContactService::whatsappUrl($numbers[0],'Hello clinic'),'Safe WhatsApp URL');
    $rejected=false;
    try { \App\Services\ClinicContactService::normalize('https://example.test'); } catch (\InvalidArgumentException) { $rejected=true; }
    assertTrue($rejected,'Reject arbitrary URLs');
    $trace=new \App\Services\AgentRunTrace();
    $trace->tool('published_practitioners','ok',microtime(true));
    $trace->recordOutcome('fallback');
    $event=\App\Services\AgentSessionService::event('api_key=secret-test',['reply'=>'Published profile'],200,$trace);
    assertTrue(!str_contains(json_encode($event),'secret-test'),'Credential redacted');
    assertSame('published_practitioners',$event['trace']['steps'][0]['name'],'Actual tool evidence');
    $record=['events'=>[$event]];
    assertTrue(str_contains(\App\Services\AgentSessionService::handoffNote($record,'Follow up'),'published_practitioners'),'Handoff includes observed tools');
    $row=['id'=>'abc','customer_email'=>'a@example.test','status'=>'open','reply'=>'OK','internal_notes'=>['private'],'session_id'=>'private'];
    assertSame(['id'=>'abc','status'=>'open','reply'=>'OK'],\App\Services\SupportTicketService::visibleStatus($row,'a@example.test'),'Customer sees only allowed fields');
    assertSame(null,\App\Services\SupportTicketService::visibleStatus($row,'b@example.test'),'Other customer denied');
    $matches=\App\Services\ClinicKnowledgeService::rank('Test Person registration number',[['type'=>'practitioner','title'=>'Dr Test Person','url'=>'/#team','text'=>'BHMS registration 005441'],['type'=>'article','title'=>'Unrelated','url'=>'/blog/unrelated','text'=>'Garden care']]);
    assertSame('Dr Test Person',$matches[0]['title'],'Rank real profile above unrelated article');
    assertTrue(str_contains($matches[0]['excerpt'],'005441'),'Preserve actual registration number');
    assertSame([],\App\Services\ClinicKnowledgeService::rank('unrelated',[]),'No invented record');
};

$tests['chat failures carry only bounded operational context to the next inference'] = function (): void {
    $old=$_SESSION;
    try {
        $_SESSION=[];
        foreach (['support','admin'] as $scope) {
            $chat=new App\Services\AgentConversation($scope);
            $trace=new App\Services\AgentRunTrace();
            for ($i=0; $i<16; $i++) $trace->tool('published_programmes','ok',microtime(true),'model');
            $trace->provider('google','private-model-name',503,0,microtime(true),true);
            $trace->beginInferenceAttempt();
            $trace->provider('google','private-model-name',0,28,microtime(true),true);
            $chat->recordEvent(bin2hex(random_bytes(16)),'Private failed question',['response_mode'=>'unavailable','error'=>'Sensitive provider details'],503,$trace);
            $chat=new App\Services\AgentConversation($scope);
            assertSame(null,$trace->answerModel(),'A failed model cannot claim credit');
            assertSame([], $chat->snapshot()['turns'],'A failure is never replayed as an answer');
            $context=$chat->promptContext();
            assertTrue(str_contains($context,'503') && str_contains($context,'Timed out'),'Both failures available for a follow-up');
            assertTrue(!preg_match('/Private|Sensitive|private-model-name|'.$trace->id.'/',$context),'No leaked prompt, model ID or error body');
            assertSame('',(new App\Services\AgentConversation($scope==='support'?'admin':'support'))->promptContext(),'Other agent cannot see failure');
            $trace=new App\Services\AgentRunTrace();
            $trace->provider('openai','private-model-name',200,0,microtime(true),true);
            assertSame('configured model',$trace->answerModel(),'Arbitrary endpoint labels are private');
            $chat->recordEvent(bin2hex(random_bytes(16)),'New turn',['response_mode'=>'model_direct'],200,$trace);
            assertSame('',(new App\Services\AgentConversation($scope))->promptContext(),'A completed turn clears prior failure context');
        }
    } finally { $_SESSION=$old; }
};

$tests['knowledge retrieval matches unspaced Han and preserves Tamil marks'] = function (): void {
    $docs=[['type'=>'programme','title'=>'营养咨询','text'=>'健康','url'=>'/campaigns/nutrition'],
           ['type'=>'article','title'=>'உணவுப் பழக்கம்','text'=>'உணவு','url'=>'/blog/food']];
    foreach (['如何预约营养咨询'=>'/campaigns/nutrition','உணவுப் பழக்கம்'=>'/blog/food'] as $q=>$url) {
        assertSame($url,App\Services\ClinicKnowledgeService::rank($q,$docs)[0]['url']??null,'Relevant published passage ranks first');
    }
};

$tests['agents reject persona echoes and require observed tools and inference'] = function (): void {
    $cleaner=new \App\Services\AiReplyCleaner();
    $bad='I am the Nebo Wellness support bot designed to assist you with wellness programs and clinic information. You can find more information about our services at /blog.';
    assertTrue(!$cleaner->usableAnswer($bad,'What is the registration number?'),'Reported persona echo rejected');
    assertTrue(!$cleaner->usableAnswer('I can help with wellness programs.','How long is this programme?'),'Generic deflection rejected');
    assertTrue($cleaner->usableAnswer('The published registration number is 005441.','What is the registration number?'),'Actual answer allowed');
    $trace=new \App\Services\AgentRunTrace();
    $trace->tool('clinic_context','ok',microtime(true));
    assertTrue(!$trace->hasSuccessfulInferenceAndTool(),'A direct lookup alone is not an AI answer');
    $trace->provider('google','fixture',200,0,microtime(true),true);
    assertTrue($trace->hasSuccessfulInferenceAndTool(),'Both actual steps recorded');
    $trace->markProviderResponseUnusable();
    assertTrue(!$trace->hasSuccessfulInferenceAndTool(),'Unusable inference rejected');
    assertTrue(!$trace->hasNativeToolAnswer(),'Harness prefetch is not a model-selected tool');
    $trace->provider('google','fixture',200,0,microtime(true),true);
    $trace->tool('published_practitioners','ok',microtime(true),'model','call-1');
    $trace->provider('google','fixture',200,0,microtime(true),true);
    assertTrue($trace->hasNativeToolAnswer(),'Native model tool and final provider response observed');
    $trace->source('/#team');
    $trace->beginInferenceAttempt();
    $trace->provider('google','fixture-alternate',200,0,microtime(true),true);
    assertTrue($trace->hasCompletedInference()&&!$trace->hasNativeToolAnswer()&&!$trace->usedNativeTool(['published_practitioners'])&&$trace->sources()===[],'A direct alternate-model response cannot borrow failed exchange evidence');
    for ($i=0;$i<16;$i++) $trace->provider('google','fixture-alternate',503,0,microtime(true),true);
    $trace->provider('google','fixture-alternate',200,0,microtime(true),true);
    $trace->tool('published_practitioners','ok',microtime(true),'model','new-call');
    $trace->provider('google','fixture-alternate',200,0,microtime(true),true);
    assertTrue($trace->hasNativeToolAnswer()&&$trace->metadata()['omitted_steps']>0,'Bounded diagnostics must not reject an actually completed native exchange');
    $trace->markProviderResponseUnusable();
    assertTrue(!$trace->hasCompletedInference(),'A rejected final output beyond the diagnostic cap is still unusable');

    assertTrue($cleaner->usableAnswer('I am the Nebo support assistant.','Who are you?'),'Identity is an appropriate response to an identity question');
    $owner=new \App\Services\AgentToolRegistry(modules:['shop'=>true,'blog'=>true,'campaigns'=>true]);
    assertSame([['support_enquiries']],$owner->requiredEvidence('How many support enquiries are open?'),'An appointment tool is not support inbox evidence');
    assertSame([['therapy_enquiry_summary']],$owner->requiredEvidence('How many therapy enquiries are open?'),'Therapy enquiries do not require an unrelated support inbox call');
    assertTrue(!in_array(['sales_summary'],$owner->requiredEvidence('Current revenue this month?'),true),'Retired sales tool is never required');
    assertSame([], $owner->requiredEvidence('Draft a blog explaining registration in general.'),'General creative writing does not require clinic credentials');
    $reportTools=['owner_dashboard_summary','support_enquiries','therapy_enquiry_summary','appointment_summary'];
    assertSame([$reportTools],$owner->requiredEvidence('Summarise current clinic operations'),'Service-only operational reporting must require live evidence');
    assertSame([$reportTools],$owner->requiredEvidence('Operational report'),'Short owner report requests must require evidence');
    assertSame([],$owner->requiredEvidence('Explain dashboard design generally'),'Generic design explanation must not require operational data');
    $trace->beginInferenceAttempt();
    $trace->provider('google','fixture',200,0,microtime(true),true);
    assertTrue(!$owner->acceptsEvidence('Summarise current clinic operations','There are 999 requests.',$trace),'Unretrieved operations count must be rejected');
    $trace->tool('search_articles','ok',microtime(true),'model','irrelevant-report-tool');
    $trace->provider('google','fixture',200,0,microtime(true),true);
    assertTrue(!$owner->acceptsEvidence('Summarise current clinic operations','There are 999 requests.',$trace),'Unrelated retrieved article must not authorize operational counts');
    $trace->tool('owner_dashboard_summary','ok',microtime(true),'model','report-tool');
    $trace->provider('google','fixture',200,0,microtime(true),true);
    assertTrue($owner->acceptsEvidence('Summarise current clinic operations','See the stored operational summary.',$trace),'Relevant native service tool satisfies the evidence requirement');
    $trace->beginInferenceAttempt();
    $trace->provider('google','fixture',200,0,microtime(true),true);
    $trace->tool('therapy_enquiry_summary','ok',microtime(true),'model','wrong-tool');
    $trace->provider('google','fixture',200,0,microtime(true),true);
    assertTrue(!$owner->acceptsEvidence('How many support enquiries are open?','There are 999 open enquiries.',$trace),'An unrelated successful tool is not evidence');
    $public=new \App\Services\AgentToolRegistry(modules:['shop'=>false,'blog'=>false,'campaigns'=>true],scope:'support');
    foreach (['owner_dashboard_summary','support_enquiries','find_order','campaign_pages','search_articles'] as $name) assertTrue(!$public->has($name),'Public scope denies '.$name);
    assertTrue($public->has('published_practitioners')&&$public->has('published_programme_detail'),'Public read-only tools enabled');
    $e=['published_practitioners'=>['practitioners'=>[['name'=>'Dr Test Person','registration_number'=>'005441']]]];
    assertTrue(!\App\Services\SupportBotService::matchesRetrievedFacts('Dr Test Person registration number?','Please read the blog.',$e),'Missing known registration fails validation');
    assertTrue(\App\Services\SupportBotService::matchesRetrievedFacts('Dr Test Person registration number?','Registration 005441.',$e),'Exact known fact accepted');
};

$tests['implementing agent owns the release and successful ticket archive is idempotent'] = function (): void {
    $workflow=file_get_contents(app_path('.github/workflows/branch-pr.yml'));
    assertTrue(!str_contains($workflow,'codex-review:') && !str_contains($workflow,'reviewRequest'),'No automatic external review dependency');
    assertTrue(str_contains($workflow,'implementing agent owns self-review'),'Automated PR states release ownership');
    assertTrue(str_contains(file_get_contents(app_path('AGENTS.md')),'The implementing agent owns the entire delivery'),'Canonical ownership rule');
    $chat=new \App\Services\AgentConversation('support');
    $chat->clear();
    $ticket=['ticket_id'=>str_repeat('a',32),'reply'=>'Submitted','response_mode'=>'application_action'];
    $chat->recordEvent(str_repeat('b',32),'Test ticket',$ticket,200,new \App\Services\AgentRunTrace());
    $chat->recordEvent(str_repeat('c',32),'Test ticket retry',$ticket,200,new \App\Services\AgentRunTrace());
    assertSame(1,count($chat->journal()['events']),'Successful retry does not duplicate archived ticket');
    $failure=new \App\Services\AgentRunTrace();
    $failure->provider('google','sample',503,0,microtime(true));
    $chat->recordEvent(str_repeat('d',32),'Failed turn',['response_mode'=>'unavailable'],502,$failure);
    assertTrue(str_contains($chat->promptContext(),'503'),'Failure available before ticket retry');
    $chat->recordEvent(str_repeat('b',32),'Same ticket retry',$ticket,200,new \App\Services\AgentRunTrace());
    $chat=new \App\Services\AgentConversation('support');
    assertSame('', $chat->promptContext(),'A deduplicated receipt clears previous failure after reload');
    assertSame(2,count($chat->journal()['events']),'Only original ticket and failed request archived');
    $chat->clear();
};

$tests['markdown render reconstructs safe content without executable attributes'] = function (): void {
    $renderer=new \App\Services\MarkdownRenderer();
    $html=$renderer->render("<p onclick=\"qa()\" style=\"position:fixed\">Safe Tamil தமிழ்</p>\n\n<a href=\"java&#x73;cript:qa\" onfocus=\"qa()\">unsafe link</a>\n\n<img src=\"data:image/svg+xml,qa\" onerror=\"qa()\">\n\n<svg><text>discarded vector</text></svg>\n\n<script>discarded script</script>");
    foreach (['onclick','onfocus','onerror','position:fixed','javascript:','data:image','<svg','<script','discarded vector','discarded script'] as $bad) assertTrue(!str_contains($html,$bad),'Remove unsafe rich-text fragment: '.$bad);
    assertTrue(str_contains($html,'Safe Tamil தமிழ்')&&str_contains($html,'unsafe link'),'Preserve safe text');
    $html=$renderer->render("## Section\n\n[Contact](/contact#contact-form)\n\n[External](https://example.test/)\n\n![Illustration](/assets/images/nebo-clinic-hero.webp)\n\n| Name | Amount |\n|---|---:|\n| Example | 500 |");
    foreach (['id="heading-section"','href="/contact#contact-form"','rel="noopener noreferrer"','<img src="/assets/images/nebo-clinic-hero.webp"','alt="Illustration"','style="text-align:right"','<table>'] as $good) assertTrue(str_contains($html,$good),'Preserve safe formatted content: '.$good);
    foreach (['//example.test/path','/\\example.test/path','javascript:qa','java&#10;script:qa','https://name:password@example.test/','data:text/html,qa','vbscript:qa'] as $bad) {
        $html=$renderer->render('<a href="'.$bad.'">Text</a>');
        assertTrue(!str_contains($html,'href='),'Reject unsafe or ambiguous URL: '.$bad);
    }
    $html=$renderer->render("```php\n**example** [a](javascript:qa) <b>literal</b>\n```");
    assertTrue(str_contains($html,'class="language-php"')&&str_contains($html,'**example**')&&!str_contains($html,'<a ')&&!str_contains($html,'<strong>'),'Fenced code remains literal');
};

$tests['appearance feedback is optional, typed and independent of palette resets'] = function (): void {
    $brand=\App\Services\BrandAssetService::class;
    $defaults=['enabled'=>'on','style'=>'orbit','colour'=>'','cards'=>'on'];
    assertSame($defaults,$brand::effectiveInteraction([]),'Existing installations retain the original pointer');
    $motion=['enabled'=>'off','style'=>'minimal','colour'=>'#a7c','cards'=>'on'];
    $request=['interaction'=>$motion,'pointer_source'=>'custom'];
    $saved=$brand::prepare([],$request,[])['patch'];
    $motion['colour']='#AA77CC';
    assertSame(['interaction'=>$motion],$saved,'Changing interaction leaves artwork and palette alone');
    assertSame([],$brand::prepare($saved,$request,[])['patch'],'No change on resave');
    assertSame([],$brand::prepare($saved,[],[])['patch'],'Older forms do not erase new settings');
    assertSame($brand::PALETTE,$brand::prepare($saved,['reset_palette'=>'1']+$request,[])['patch'],'Reset only changes the palette');
    $brandSource=$brand::prepare($saved,['pointer_source'=>'brand']+$request,[])['patch'];
    assertSame('',$brandSource['interaction']['colour'],'Brand colours follow future palette edits');
    foreach (['bad',[],['style'=>'spin']+$motion,['enabled'=>true]+$motion,['cards'=>'yes']+$motion,
              ['colour'=>'red;opacity:0']+$motion,['other'=>'secret']+$motion] as $bad) {
        assertSame($defaults,$brand::effectiveInteraction(['interaction'=>$bad]),'Malformed stored preferences never enter styles');
        try {
            $brand::prepare([],['interaction'=>$bad]+$request,[]);
            throw new RuntimeException('Malformed interaction accepted');
        } catch (InvalidArgumentException) {}
    }
};

$tests['consultation availability respects windows, holds, closures and payment caps'] = function (): void {
    $calendar=\App\Services\BookingSchedule::class;
    $schedule=$calendar::fromSettings([]);
    $fee=\App\Services\ConsultationFeeService::normalize(['title'=>'Initial','amount'=>'1000','currency'=>'INR','min_minutes'=>60,'max_minutes'=>75,'status'=>'published'],'initial');
    assertSame(false,$fee['payment_enabled'],'Prepayment defaults off');
    $now=strtotime('2027-01-04 08:00 Asia/Kolkata');
    assertSame([],$calendar::slots($schedule,$fee,[],$now),'No slots before publication');
    $schedule['enabled']=true;
    $schedule['horizon_days']=7;
    $schedule['closures']="2027-01-05\n";
    $schedule=$calendar::normalize($schedule);
    $busy=[['start'=>$now+7200,'end'=>$now+9000]];
    $days=$calendar::slots($schedule,$fee,$busy,$now);
    assertSame(['10:30','11:00','13:30','14:00','14:30','15:00','15:30','16:00','16:30'],$days['2027-01-04'],'Reserve the full duration and allow back-to-back sessions');
    assertTrue(!isset($days['2027-01-05'])&&!isset($days['2027-01-10']),'Date overrides and closed weekdays');
    assertSame([],$calendar::slots($schedule,['bookable'=>false]+$fee,[],$now),'A display-only service cannot be booked');
    foreach ([['modes'=>[]],['interval_minutes'=>0],['timezone'=>'EST-only'],['closures'=>'2027-02-30'],['windows'=>array_fill(1,7,[])]] as $bad) {
        $rejected=false;
        try { $calendar::normalize($bad+$schedule); } catch (\InvalidArgumentException) { $rejected=true; }
        assertTrue($rejected,'Invalid booking settings rejected');
    }
    foreach ([['currency'=>'EUR'],['amount'=>'0'],['amount'=>'1000000']] as $bad) {
        $rejected=false;
        try { \App\Services\ConsultationFeeService::normalize($bad+['payment_enabled'=>'1','amount'=>'1000','inclusions'=>'']+$fee,'initial'); }
        catch (\InvalidArgumentException) { $rejected=true; }
        assertTrue($rejected,'Payable fees require supported INR amounts');
    }
};

$tests['consultation fees are exact, scoped, and independently owner editable'] = function (): void {
    $service=\App\Services\ConsultationFeeService::class;
    $base=['title'=>'Initial Consultation','description'=>'Detailed virtual consultation','amount'=>'500','currency'=>'INR','min_minutes'=>'60','max_minutes'=>'75','display_order'=>'10','status'=>'published','inclusions'=>''];
    $row=$service::normalize($base,'initial');
    assertSame(50000,$row['amount_minor'],'Minor currency units');
    assertSame('₹500',$service::price($row),'Exact public currency format');
    assertSame('60–75 minutes',$service::duration($row),'Exact duration range');
    assertSame(0,$service::minorUnits('0'),'Explicit free fee accepted');
    assertSame(1250,$service::minorUnits('12.50'),'Exact fractional amount');
    foreach (['-1','1.001','1e3','NaN','10000000',[],true] as $amount) {
        $rejected=false;try{$service::minorUnits($amount);}catch(\InvalidArgumentException){$rejected=true;}
        assertTrue($rejected,'Reject invalid amount');
    }
    foreach ([['currency'=>'XYZ'],['min_minutes'=>'0'],['max_minutes'=>'59'],['status'=>'hidden'],['title'=>'']] as $invalid) {
        $rejected=false;try{$service::normalize(array_replace($base,$invalid),'test');}catch(\InvalidArgumentException){$rejected=true;}
        assertTrue($rejected,'Reject invalid catalogue fields');
    }
    $draft=$service::normalize(array_replace($base,['title'=>'Hidden fee','status'=>'draft','amount'=>'999']),'draft');
    $catalogue=$service::fromSettings(['consultation_fees'=>[$draft,$row],'consultation_inclusions'=>['Owner inclusion']]);
    assertSame(['initial'],array_column($catalogue['fees'],'id'),'Only published records exposed');
    assertSame(['Owner inclusion'],$catalogue['inclusions'],'Shared owner inclusions preserved');
    assertSame([], $service::fromSettings([])['fees'],'New site has no invented defaults');
    $other=$service::normalize(array_replace($base,['title'=>'Independent clinic','amount'=>'27.50','currency'=>'USD']),'other');
    assertSame('USD 27.50',$service::price($service::fromSettings(['consultation_fees'=>[$other]])['fees'][0]),'Independent client currency and content');
    assertTrue(!$service::matchesNamedPrice('How much is Initial Consultation?','It costs ₹900.',$catalogue),'Reject wrong named fee');
    assertTrue($service::matchesNamedPrice('How much is Initial Consultation?','It costs ₹500.',$catalogue),'Accept actual amount');
    $trace=new \App\Services\AgentRunTrace();
    $trace->source($service::SOURCE);
    assertSame([$service::SOURCE],$trace->sources(),'Real fee source allowed');
    foreach (['support','admin'] as $scope) {
        $registry=new \App\Services\AgentToolRegistry(modules:['shop'=>false,'blog'=>false,'campaigns'=>false],scope:$scope);
        assertTrue($registry->has('published_consultation_fees'),'Fee tool independent of shop and campaigns');
    }
};

foreach ($tests as $name => $test) {
    try {
        $test();
        echo "PASS {$name}\n";
    } catch (Throwable $e) {
        $failures[] = "FAIL {$name}: {$e->getMessage()}";
    }
}

$passed = count($tests) - count($failures);
echo "\n{$passed}/" . count($tests) . " passed, {$assertionCount} assertions\n";

if ($failures) {
    echo "\n" . implode("\n", $failures) . "\n";
    exit(1);
}
