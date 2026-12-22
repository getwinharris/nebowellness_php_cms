<?php
declare(strict_types=1);

namespace App\Services {
    // In-memory reads only. Do not use customer data, a SQL server, a real grant or a model.
    final class DatabaseService {
        public array $grant = [];
        public bool $campaigns = true;

        public function read(string $name): array {
            return match ($name) {
                'settings' => [['id'=>SettingsService::SETTINGS_ID, 'module_blog'=>'0', 'module_campaigns'=>(int)$this->campaigns,
                    'consultation_fees'=>[ConsultationFeeService::normalize(['title'=>'Initial consultation','currency'=>'INR',
                        'amount'=>'500.00','min_minutes'=>'30','max_minutes'=>'30','status'=>'published'], 'intro')]]],
                'consultants' => [['name'=>'Alex Example','status'=>'visible','email'=>'private@example.test'],
                    ['name'=>'Private profile','status'=>'hidden']],
                'campaign_pages' => [['id'=>'example','slug'=>'coaching','title'=>'Team coaching','status'=>'published',
                    'homepage_program'=>true,'program_area'=>'consultations','program_area_label'=>'Consultations',
                    'summary'=>'A published programme','body'=>'Visible details','payment_enabled'=>true,'payment_fee_paise'=>2150],
                    ['id'=>'draft','slug'=>'draft','title'=>'Private programme','status'=>'draft']],
                default => throw new \LogicException('Unexpected collection read.'),
            };
        }

        public function find(string $name, string $id): ?array {
            if ($name === 'mcp_grants') return $this->grant['id'] === $id ? $this->grant : null;
            foreach ($this->read($name) as $row) if (($row['id'] ?? '') === $id) return $row;
            return null;
        }
    }

    final class RateLimiter {
        public bool $allow = true;
        public function consume(string $key, int $limit, int $window): bool { return $this->allow; }
    }
}

namespace {
    use App\Services\{AgentToolRegistry, DatabaseService, McpGrantService, McpReadService, NativeAbilityRegistry, PublicDiscoveryService, RateLimiter, SettingsService};

    if (PHP_SAPI !== 'cli' || getenv('BAPX_TEST_MODE') !== '1') exit(2);
    $_SERVER['REQUEST_URI'] = '/mcp';
    require dirname(__DIR__, 2).'/app/bootstrap.php';
    $db = new DatabaseService();
    $grantId = bin2hex(random_bytes(16));
    $token = 'nebo_mcp_'.$grantId.'.'.bin2hex(random_bytes(32));
    $db->grant = ['id'=>$grantId, 'scope'=>McpGrantService::SCOPE, 'status'=>'active',
        'expires_at'=>gmdate('c',time()+600), 'token_digest'=>hash('sha256',$token)];
    $limiter = new RateLimiter();
    $mcp = new McpReadService($db,$limiter);
    $call = static function(string $method, array $params=[], array $headers=[]) use ($mcp,$token): array {
        $meta = ['io.modelcontextprotocol/protocolVersion'=>McpReadService::VERSION,
            'io.modelcontextprotocol/clientInfo'=>['name'=>'Synthetic test','version'=>'1'],
            'io.modelcontextprotocol/clientCapabilities'=>(object)[]];
        $body = json_encode(['jsonrpc'=>'2.0','method'=>$method,'id'=>'sample','params'=>['_meta'=>$meta]+$params],JSON_THROW_ON_ERROR);
        return $mcp->handle('POST',$headers+['content-type'=>'application/json','authorization'=>'Bearer '.$token,
            'mcp-protocol-version'=>McpReadService::VERSION, 'mcp-method'=>$method, 'mcp-name'=>$params['name'] ?? '',
            'accept'=>'application/json, text/event-stream'], $body, 'https://practice.test', true, '127.0.0.1');
    };
    $check = static function(bool $condition, string $label): void { if (!$condition) throw new RuntimeException($label); };
    $check($call('server/discover')[1]['result']['supportedVersions'] === [McpReadService::VERSION], 'Discovery version');
    $check($call('tools/list', [], ['authorization'=>''])[0] === 401, 'No bearer grant');
    $check($call('tools/list', [], ['origin'=>'https://other.test'])[0] === 403, 'Origin mismatch');
    $check($call('tools/call',['name'=>'clinic_context'])[0] === 400, 'Private context');
    $check($call('tools/call',['name'=>'owner_dashboard_summary'])[0] === 400, 'Owner scope');
    $check($call('tools/call',['name'=>'submit_booking'])[0] === 400, 'No write scope');
    $list = array_column($call('tools/list')[1]['result']['tools'],null,'name');
    $modules = (new SettingsService($db))->strictModules();
    $support = new AgentToolRegistry($db,$modules,'support');
    $native = new NativeAbilityRegistry($db,'support',$modules);
    $paths = PublicDiscoveryService::readOperations();
    $public = PublicDiscoveryService::readRegistry();
    $results = [];
    foreach (['published_programmes','published_programme_detail','published_practitioners','published_consultation_fees'] as $name) {
        $args = $name === 'published_programme_detail' ? ['slug'=>'coaching'] : [];
        $result = $native->invoke($name,$args);
        $check(!isset($result['error']) && isset($list[$name]), 'Missing native or MCP read '.$name);
        $check($result === $support->executeModelCall($name,$args,null), 'Support output '.$name);
        [$status,$body] = $call('tools/call', ['name'=>$name,'arguments'=>(object)$args]);
        $check($status === 200 && $body['id'] === 'sample' && $body['result']['isError'] === false &&
            (array)$body['result']['structuredContent'] === $result, 'MCP output '.$name);
        $check($public->invoke($name,$args) === $result, 'HTTP output '.$name);
        $results[$name] = $result;
    }
    $form = 'published_programme_form';
    $results[$form] = $public->invoke($form,['slug'=>'coaching']);
    $check(!isset($results[$form]['error']) && !isset($list[$form]) && !$support->has($form), 'Form remains public HTTP only');
    $db->campaigns = false;
    $check(isset($native->invoke('published_programmes',[])['error']), 'Invocation rechecks module');
    $check(!in_array('published_programmes',array_column($call('tools/list')[1]['result']['tools'],'name'),true), 'Hidden module');
    $limiter->allow = false;
    $check($call('tools/list')[0] === 429, 'Rate limit');
    $limiter->allow = true;
    foreach (['scope'=>'other','status'=>'revoked','expires_at'=>gmdate('c',time()-120)] as $key=>$bad) {
        $old = $db->grant[$key];
        $db->grant[$key] = $bad;
        $check($call('tools/list')[0] === 401, 'Grant '.$key);
        $db->grant[$key] = $old;
    }
    echo json_encode(compact('paths','results'),JSON_THROW_ON_ERROR);
}
