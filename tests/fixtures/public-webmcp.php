<?php
declare(strict_types=1);

namespace App\Services {
    // In-memory reads only. Do not use customer data, a SQL server, a real grant or a model.
    final class DatabaseService {
        public array $grant = [];
        public bool $campaigns = true;
        public static bool $browser = false;

        public function read(string $name): array {
            return match ($name) {
                'settings' => [['id'=>SettingsService::SETTINGS_ID, 'module_blog'=>(int)self::$browser,
                    'site_profile'=>['version'=>1,'published'=>array_replace(array_fill_keys(array_keys(\App\Services\SiteProfileService::FIELDS),''),['name'=>'Practice','short_name'=>'Site','admin_name'=>'Private brand','organization_type'=>'Organization'])], 'module_campaigns'=>(int)$this->campaigns,
                    'consultation_fees'=>[ConsultationFeeService::normalize(['title'=>'Initial consultation','currency'=>'INR',
                        'amount'=>'500.00','min_minutes'=>'30','max_minutes'=>'30','status'=>'published'], 'intro')]]],
                'users' => [['email'=>'customer@example.test']],
                'support_tickets' => [['id'=>'f00d0000f00d0000','message'=>'Private question','customer_email'=>'customer@example.test']],
                'contact_submissions' => [],
                'appointments' => [['status'=>'completed','email'=>'customer@example.test','notes'=>'Private appointment']],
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
    // The browser fixture supplies the authenticated actor independently of POST data.
    if (($argv[1]??'')==='session') {
        [$path,$role,$post]=array_slice($argv,2);
        if (!in_array($path,['/support/ask','/admin/agent/ask'],true) ||
            !in_array($role,['guest','customer','admin'],true)) exit(3);
        $_SERVER['REQUEST_URI']=$path;
        $_SERVER['REQUEST_METHOD']='POST';
        require dirname(__DIR__,2).'/app/bootstrap.php';
        DatabaseService::$browser=true;
        $_SESSION=['csrf_token'=>'fixture-token'];
        if ($role!=='guest') $_SESSION['user']=['role'=>$role,'email'=>$role.'@example.test'];
        parse_str($post,$_POST);
        if (($_POST['intent']??null)!=='webmcp') exit(4);
        http_response_code(200);
        ob_start(static fn(string $body):string=>json_encode(['status'=>http_response_code(),'body'=>$body],JSON_THROW_ON_ERROR));
        (new App\Router(require app_path('app/routes.php')))->dispatch('POST',$path);
        exit;
    }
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
    $check($call('server/discover')[1]['result']['supportedVersions'] === [McpReadService::VERSION,McpReadService::LEGACY_VERSION], 'Discovery version');
    $check($call('tools/list', [], ['authorization'=>''])[0] === 401, 'No bearer grant');
    $check($call('tools/list', [], ['origin'=>'https://other.test'])[0] === 403, 'Origin mismatch');
    $check($call('tools/call',['name'=>'clinic_context'])[0] === 400, 'Private context');
    $check($call('tools/call',['name'=>'owner_dashboard_summary'])[0] === 400, 'Owner scope');
    $check($call('tools/call',['name'=>'submit_booking'])[0] === 400, 'No write scope');
    $list = array_column($call('tools/list')[1]['result']['tools'],null,'name');
    $modules = (new SettingsService($db))->strictModules();
    $context = new App\Services\AgentContextService($db);
    $guest = new AgentToolRegistry($db,$modules,'support',fn()=>$context->supportContext(null,true,[]));
    $support = new AgentToolRegistry($db,$modules,'support',fn()=>$context->supportContext(
        ['role'=>'customer','email'=>'customer@example.test','sub'=>'example'],true,[]));
    $admin = new AgentToolRegistry($db,$modules,'admin');
    $guestInfo=$guest->executeModelCall('clinic_context',[],null);
    $signedInfo=$support->executeModelCall('clinic_context',[],null);
    $check($guestInfo['signed_in']===false && !isset($guestInfo['site']['pages']['therapy requests']), 'Guest navigation');
    $check($signedInfo['signed_in']===true && !$signedInfo['account_access'] && $signedInfo['orders']===[] &&
        $signedInfo['site']['pages']['therapy requests']==='/account/therapy' &&
        !str_contains(json_encode($signedInfo),'customer@example.test'), 'Trusted customer navigation only');
    $check(isset($support->executeModelCall('clinic_context',['user_id'=>'other'],null)['error']), 'No account override');
    $check(isset($admin->executeModelCall('clinic_context',[],null)['error']), 'No customer context on owner surface');
    $summary=$admin->executeModelCall('appointment_summary',[],null);
    $check($summary['total']===1 && !str_contains(json_encode($summary),'customer@example.test'), 'Owner aggregate only');
    $check(isset($support->executeModelCall('appointment_summary',[],null)['error']), 'Customer cannot retrieve owner counts');
    $check(!isset($list['appointment_summary']) && !isset($list['clinic_context']), 'External MCP does not list internal tools');
    $db->grant['scope']=McpGrantService::OWNER_SCOPE;
    $reports=array_column($call('tools/list')[1]['result']['tools'],null,'name');
    $check(isset($reports['appointment_summary'],$reports['campaign_pages'],$reports['support_enquiries'],
        $reports['therapy_enquiry_summary'],$reports['owner_dashboard_summary']) && !isset($reports['clinic_context']), 'Separate owner report grant');
    $check((array)$call('tools/call',['name'=>'appointment_summary'])[1]['result']['structuredContent']===$summary, 'Authorized report');
    $check($call('tools/call',['name'=>'clinic_context'])[0]===400,'Session data not delegated');
    $db->grant['status']='revoked';
    $check($call('tools/call',['name'=>'appointment_summary'])[0]===401,'Stale grant rejected');
    $db->grant['status']='active';
    $db->grant['scope']=McpGrantService::SCOPE;
    $check($call('tools/call',['name'=>'appointment_summary'])[0]===400,'Published grant cannot use prior access');
    $native = new NativeAbilityRegistry($db,'support',$modules);
    $paths = PublicDiscoveryService::readOperations();
    $public = PublicDiscoveryService::readRegistry();
    $results = [];
    $form = 'published_programme_form';
    foreach (['published_programmes','published_programme_detail',$form,'published_practitioners','published_consultation_fees','published_site_identity','search_clinic_knowledge'] as $name) {
        $args = in_array($name,['published_programme_detail',$form],true) ? ['slug'=>'coaching'] : [];
        if ($name==='search_clinic_knowledge') $args=['query'=>'coaching'];
        $result = $native->invoke($name,$args);
        $check(!isset($result['error']) && isset($list[$name]), 'Missing native or MCP read '.$name);
        foreach ([$guest,$support,$admin] as $chat) {
            $trace=new App\Services\AgentRunTrace();
            $check($result === $chat->executeModelCall($name,$args,$trace), 'Chat output '.$name);
            $check($trace->usedNativeTool([$name]) && $trace->sources()!==[], 'Chat evidence '.$name);
            if ($name===$form) $check($trace->sources()===[$result['url']], 'Exact form handoff');
        }
        [$status,$body] = $call('tools/call', ['name'=>$name,'arguments'=>(object)$args]);
        $check($status === 200 && $body['id'] === 'sample' && $body['result']['isError'] === false &&
            (array)$body['result']['structuredContent'] === $result, 'MCP output '.$name);
        $check($public->invoke($name,$args) === $result, 'HTTP output '.$name);
        $results[$name] = $result;
    }
    foreach ([['slug'=>'coaching','role'=>'admin'],['slug'=>'coaching','user_id'=>'other'],['slug'=>'draft'],['slug'=>'../private']] as $args) {
        foreach ([$guest,$support,$admin] as $chat) $check(isset($chat->executeModelCall($form,$args,null)['error']), 'Reject invalid form arguments');
        [$http,$res]=$call('tools/call',['name'=>$form,'arguments'=>(object)$args]);
        $check($http===200 && $res['result']['isError'] && !isset($res['result']['structuredContent']), 'External form denial');
    }
    $trace=new App\Services\AgentRunTrace();
    for ($i=0;$i<14;$i++) $trace->source('/campaigns/example-'.$i);
    $support->executeModelCall($form,['slug'=>'coaching'],$trace);
    $check(count($trace->sources())===12 && $trace->sources()[0]===$results[$form]['url'],'Form survives a full citation list');
    $trace->provider('google','fixture',200,0,microtime(true),true);
    $check(!$support->acceptsEvidence('Show me the coaching programme form and doctor qualifications.','Use the form.',$trace),'Credential evidence still required');
    $check(!$support->acceptsEvidence('Show the coaching programme form and duration.','Use the form.',$trace),'Duration evidence still required');
    $check(!$support->acceptsEvidence('Where is the programme form?','Open https://outside.invalid/campaigns/coaching#campaign-enquiry',$trace),'Foreign handoff rejected');
    $settings = $db->read('settings')[0];
    $settings['booking_schedule'] = ['enabled'=>true]+App\Services\BookingSchedule::fromSettings([]);
    $cache = new ReflectionProperty(SettingsService::class, 'cache');
    $cache->setValue(null,$settings);
    $handoff = $native->invoke($form,['slug'=>'coaching']);
    $check($handoff===['url'=>'/book','fields'=>[],'email_verification_required'=>false,
        'programme_fee_paise'=>null,'next_step'=>App\Services\CampaignPageService::BOOKING_HANDOFF], 'Only the booking handoff is published');
    $check($public->invoke($form,['slug'=>'coaching'])===$handoff, 'Public booking handoff');
    $check(isset($native->invoke($form,['slug'=>'draft'])['error']), 'Booking does not expose drafts');
    foreach ([$guest,$support,$admin] as $chat) {
        $trace=new App\Services\AgentRunTrace();
        for ($i=0;$i<12;$i++) $trace->source('/campaigns/example-'.$i);
        $check($chat->executeModelCall($form,['slug'=>'coaching'],$trace)===$handoff && $trace->sources()[0]==='/book', 'Booking evidence');
        $trace->provider('google','fixture',200,0,microtime(true),true);
        $question='Where is the programme form?';
        $check($chat->acceptsEvidence($question,'Open the booking page at /book.',$trace),'Verified invitation');
        foreach (['Booking confirmed at /book','Send your phone to /book','Open the booking page at /book?x=1',
                  'Open the booking page at https://outside.invalid/book','Open /campaigns/coaching#campaign-enquiry'] as $unsafe) {
            $check(!$chat->acceptsEvidence($question,$unsafe,$trace),'Reject unverified booking claims and links');
        }
    }
    foreach ([$guest,$support,$admin] as $chat) {
        $trace = new App\Services\AgentRunTrace();
        $chat->beginInferenceAttempt();
        $search = 'search_clinic_knowledge';
        $found = $chat->executeModelCall($search,['query'=>'coaching'],$trace);
        $check(!empty($found['matches']), 'First search matches');
        $miss = $chat->executeModelCall($search,['query'=>'zznonexistentzz'],$trace);
        $check(($miss['matches']??null)===[], 'Follow-up returns its own empty result');
        $trace->provider('google','fixture',200,0,microtime(true),true);
        $check($chat->acceptsEvidence('Which programmes are available?', 'Coaching', $trace), 'Earlier match survives supplemental search');
        $chat->beginInferenceAttempt();
        $trace->beginInferenceAttempt();
        $chat->executeModelCall($search,['query'=>'zznonexistentzz'],$trace);
        $trace->provider('google','fixture',200,0,microtime(true),true);
        $check(!$chat->acceptsEvidence('Which programmes are available?', 'Coaching', $trace), 'An alternate cannot inherit another attempt’s search');
    }
    $settings['consultation_fees'][0]['bookable'] = false;
    $cache->setValue(null,$settings);
    $check($native->invoke($form,['slug'=>'coaching'])===$results[$form], 'No bookable service preserves enquiries');
    SettingsService::flushCache();
    $db->campaigns = false;
    foreach ([$guest,$support,$admin] as $chat) $check(isset($chat->executeModelCall($form,['slug'=>'coaching'],null)['error']), 'Stale module denied');
    $check($call('tools/call',['name'=>$form,'arguments'=>(object)['slug'=>'coaching']])[0]===400, 'External module denied');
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
