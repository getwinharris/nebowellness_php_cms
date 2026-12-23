<?php
namespace App\Controllers;
use App\Services\{AgentConversation,SeoService,SecretService};
abstract class BaseController {
    protected string $layout = 'app';
    protected bool $isApiRequest = false;
    protected string $seoKey = 'home';
    protected array $seoOverrides = [];
    private ?\Closure $agentJournal = null;

    /** Session-only browser reads. Only the authenticated admin controller can choose admin. */
    protected function browserTools(string $surface): void {
        $this->isApiRequest = true;
        header('Cache-Control: private, no-store');
        $this->validateCsrf();
        $this->checkRateLimit('agent-tools-'.$surface, 60, 60);
        $user = (new \App\Services\AuthService())->user();
        if ($surface === 'admin' && ($user['role']??null)!=='admin' && empty($user['is_admin'])) {
            $this->jsonResponse(['error'=>'Admin access required.'],403);
        }
        $list = ($_POST['method']??null)==='tools/list';
        $fields = $list ? ['intent','method','_csrf'] : ['intent','method','_csrf','name','arguments'];
        if ($_FILES || array_diff(array_keys($_POST),$fields) || (!$list && (
            ($_POST['method']??null)!=='tools/call' || !is_string($_POST['name']??null) ||
            !is_string($_POST['arguments']??null) || strlen($_POST['arguments'])>8192 ||
            !(($args=json_decode($_POST['arguments'],false,8)) instanceof \stdClass)
        ))) $this->jsonResponse(['error'=>'Invalid tool request.'],400);
        try {
            $db = new \App\Services\DatabaseService();
            $modules = (new \App\Services\SettingsService($db))->strictModules();
            $registry = new \App\Services\NativeAbilityRegistry($db,$surface,$modules,
                $surface==='support' ? fn()=>(new \App\Services\AgentContextService($db))->supportContext($user,false,[]) : null);
            $allowed = [];
            foreach ($registry->discover() as $tool) {
                if (($tool['annotations']['readonly']??false)!==true) continue;
                $allowed[$tool['name']] = ['name'=>$tool['name'],'description'=>$tool['description'],
                    'inputSchema'=>$tool['input_schema'],'outputSchema'=>$tool['output_schema']];
            }
            if ($list) $this->jsonResponse(['tools'=>array_values($allowed)]);
            if (!isset($allowed[$_POST['name']])) $this->jsonResponse(['error'=>'Tool unavailable.'],403);
            $result = $registry->invoke($_POST['name'],(array)$args);
            if (isset($result['error'])) $this->jsonResponse(['error'=>'The requested information is unavailable.'],422);
            $this->jsonResponse(['result'=>$result]);
        } catch (\Throwable) {
            $this->jsonResponse(['error'=>'Tools temporarily unavailable.'],503);
        }
    }

    protected function journalResponse(AgentConversation $chat, ?string $turnId, string $message, \App\Services\AgentRunTrace $trace, bool $archive): void {
        if ($turnId === null) return;
        $this->agentJournal = static function(array $data, int $status) use ($chat,$turnId,$message,$trace,$archive): array {
            $snapshot=null;
            try {
                $chat->recordEvent($turnId,$message,$data,$status,$trace);
                if ($archive) {
                    $snapshot=$chat->journal();
                    (new \App\Services\AgentSessionService())->persist($snapshot);
                    $data['archive_status'] = 'saved';
                }
            } catch (\Throwable) {
                if ($archive) $data['archive_status'] = 'unavailable';
                error_log('Private agent session journal unavailable');
            }
            // The accepted answer was cached before archival. Preserve the
            // real outcome even when no subsequent model turn occurs.
            if ($archive) $chat->rememberArchiveStatus($turnId,$data['archive_status'],$snapshot);
            return $data;
        };
    }
    
    protected function redirect(string $path, int $status = 302): never { session_write_close(); header('Location: ' . $path, true, $status); exit; }
    protected function flash(string $message, string $type = 'info'): void { $_SESSION['flash'] = ['message' => $message, 'type' => $type]; }

    /**
     * Absolute site URL for a path. `.env` is read with parse_ini_file() and never
     * exported to the process environment, so getenv('APP_URL') is empty — links built
     * from it came out with no origin, which broke them in email.
     */
    protected function siteUrl(string $path = '/'): string {
        return SeoService::publicUrl($path);
    }

    protected function validateCsrf(): void {
        $token = $_POST['_csrf'] ?? '';
        $expected = $_SESSION['csrf_token'] ?? '';
        if (!is_string($token) || $token === '' || !hash_equals($expected, $token)) {
            if ($this->isApiRequest || strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') === 0 || ($_SERVER['CONTENT_TYPE'] ?? '') === 'application/json') {
                $this->jsonResponse(['error' => 'Security token invalid.'], 419);
            }
            $this->flash('Security token invalid. Please try again.', 'error');
            $this->redirect($_SERVER['HTTP_REFERER'] ?? '/');
        }
    }

    protected function checkRateLimit(string $action, int $maxAttempts = 5, int $windowSeconds = 60): bool {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $key = $action . ':' . $ip;
        $allowed = false;
        // Construct inside the handler: an unreadable rate_limit.php throws from the
        // constructor, and that must become the same storage-failure response instead
        // of escaping as an uncaught error.
        try {
            $limiter = new \App\Services\RateLimiter();
            $allowed = $limiter->consume($key, $maxAttempts, $windowSeconds);
        } catch (\Throwable $error) {
            error_log('Rate limiter storage failure: ' . $error->getMessage());
            if ($this->isApiRequest) $this->jsonResponse(['error' => 'Request protection is temporarily unavailable. Please try again.'], 503);
            $this->flash('Request protection is temporarily unavailable. Please try again.', 'error');
            $this->redirect($_SERVER['HTTP_REFERER'] ?? '/');
        }
        if (!$allowed) {
            if ($this->isApiRequest) {
                $this->jsonResponse(['error' => 'Too many attempts. Please try again later.'], 429);
            }
            $this->flash('Too many attempts. Please try again later.', 'error');
            $this->redirect($_SERVER['HTTP_REFERER'] ?? '/');
            return false;
        }
        return true;
    }

    protected function handleConversation(AgentConversation $chat, string $message, bool $allowReplay = true): ?string
    {
        header('Cache-Control: private, no-store');
        // Older clients can still ask a single question without opting into session memory.
        if (!isset($_POST['conversation']) && !isset($_POST['conversation_action']) && !isset($_POST['turn_id'])) return null;

        if (($_POST['conversation'] ?? null) !== $chat->id()) {
            $this->jsonResponse(['error' => 'This conversation changed or expired. Reload the page to continue.'], 409);
        }
        $action = $_POST['conversation_action'] ?? 'ask';
        if ($action === 'clear') $chat->clear();
        if ($action === 'history' || $action === 'clear') $this->jsonResponse($chat->snapshot());
        $turnId = $_POST['turn_id'] ?? null;
        if ($action !== 'ask' || !is_string($turnId) || !preg_match('/^[a-f0-9]{32}$/D', $turnId)) {
            $this->jsonResponse(['error' => 'Invalid chat request. Refresh the page and try again.'], 422);
        }
        // Ticket submissions use the ticket service’s durable request identifier.
        if (!$allowReplay) return $turnId;
        try {
            $turn = $chat->replay($turnId, $message);
        } catch (\DomainException $error) {
            $this->jsonResponse(['error' => $error->getMessage()], 409);
        }
        if ($turn !== null) {
            if (isset($turn['trace_id'])) header('X-Agent-Trace: ' . $turn['trace_id']);
            $response=$turn['response'];
            // Retry only a server-recorded failed, authorized archive. Do not
            // turn a previously unshared Support message into a shared one
            // merely because a replay supplies a different archive flag.
            if (($response['archive_status']??null)==='unavailable'&&($snapshot=$chat->archiveRetrySnapshot($turnId))!==null) {
                try {
                    (new \App\Services\AgentSessionService())->persist($snapshot);
                    $response['archive_status']='saved';
                    $chat->rememberArchiveStatus($turnId,'saved');
                } catch (\Throwable) {
                    error_log('Private agent session archive retry unavailable');
                }
            }
            $this->jsonResponse($response);
        }
        return $turnId;
    }

    protected function detectApiRequest(): void {
        $this->isApiRequest = strpos($_SERVER['REQUEST_URI'], '/api/') === 0;
    }
    
    protected function jsonResponse(array $data, int $status = 200): void {
        if ($this->agentJournal !== null) $data = ($this->agentJournal)($data, $status);
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
    
    protected function render(string $view, array $data = []): void {
        if ($this->isApiRequest || strpos($_SERVER['REQUEST_URI'], '/api/') === 0) {
            $this->jsonResponse($data);
            return;
        }
        $secrets = (new SecretService())->all();
        $seo = (new SeoService($secrets))->page($this->seoKey, $this->seoOverrides);
        $data['seo'] = $seo;
        $data['pageTitle'] = $this->layout === 'admin' ? ($data['pageTitle'] ?? $seo['title']) : $seo['title'];
        $data['metaDescription'] = $seo['description'];
        $data['metaRobots'] = $seo['robots'];
        extract($data);
        $viewFile = app_path('views/' . $view . '.php');
        require app_path('views/layouts/' . $this->layout . '.php');
    }
    
    /**
     * Render 404 and stop when a site module is switched off in Admin → Site Settings.
     * Hiding the navigation link is not enough — the route stays directly reachable.
     */
    protected function requireModule(string $key): void {
        if ((new \App\Services\SettingsService())->moduleEnabled($key)) return;
        $this->renderNotFound();
        exit;
    }

    protected function renderNotFound(): void {
        http_response_code(404);
        // An API caller must get JSON. Returning the HTML 404 page to /api/ broke
        // clients that parse the response.
        if ($this->isApiRequest || str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Not found']);
            exit;
        }
        header('Vary: Accept', false);
        if (\App\Services\PublicDiscoveryService::prefersMarkdown($_SERVER['HTTP_ACCEPT'] ?? '')) {
            header('Content-Type: text/markdown; charset=utf-8');
            header('X-Robots-Tag: noindex, follow');
            echo "# Page not found\n\n[Return home](" . SeoService::publicUrl('/') . ")\n";
            exit;
        }
        $secrets = (new \App\Services\SecretService())->all();
        $seo = (new \App\Services\SeoService($secrets))->page('404', [
            'title' => 'Page not found',
            'description' => 'The page you requested could not be found.',
            'robots' => 'noindex, follow',
        ]);
        $pageTitle = $seo['title'];
        $metaDescription = $seo['description'];
        $metaRobots = $seo['robots'];
        $viewFile = app_path('views/public/404.php');
        require app_path('views/layouts/app.php');
        exit;
    }

    protected function resolveCartItems(): array {
        if (empty($_SESSION['cart'])) return [];
        // Through ProductService, so a hidden product and an expired offer price are
        // already applied. Reading the table directly meant the cart could still price
        // an offer that had ended, charging a figure the product page no longer showed.
        $products = (new \App\Services\ProductService())->bySlug();
        $items = [];
        foreach ($_SESSION['cart'] as $line) {
            $slug = $line['slug'] ?? '';
            if (isset($products[$slug])) {
                $p = $products[$slug];
                $price = (int)(($p['offer_price'] ?? 0) ?: ($p['price'] ?? 0));
                $qty = (int)($line['qty'] ?? 1);
                $items[] = ['product' => $p, 'slug' => $slug, 'name' => $p['name'], 'image_url' => $p['image_url'] ?? '', 'category' => $p['category'] ?? '', 'price' => $p['price'], 'offer_price' => $p['offer_price'] ?? null, 'qty' => $qty, 'line_total' => $price * $qty];
            }
        }
        return $items;
    }
    protected function cartTotal(array $items): int {
        return array_sum(array_column($items, 'line_total'));
    }
    protected function cartCount(): int {
        if (empty($_SESSION['cart'])) return 0;
        return array_sum(array_column($_SESSION['cart'], 'qty'));
    }
}
