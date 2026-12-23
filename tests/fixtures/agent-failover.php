<?php
declare(strict_types=1);

namespace App\Services {
    /** A request-local collection fixture for the real router, controllers and provider transport. */
    final class DatabaseService {
        public static array $states = [];
        public static array $events = [];

        public function read(string $table): array {
            return match ($table) {
                'settings' => [['id'=>'app_settings','module_blog'=>'0','module_campaigns'=>'1']],
                'campaign_pages' => [['id'=>'example','slug'=>'coaching','title'=>'Team coaching',
                    'status'=>'published','homepage_program'=>true,'program_area'=>'consultations',
                    'form_require_otp'=>true,'payment_enabled'=>true,'payment_fee_paise'=>2150,
                    'form_fields'=>[['key'=>'goal','type'=>'text','label'=>'Go to /campaigns/unpublished','required'=>true,'options'=>[]]],
                    'program_area_label'=>'Consultations','program_duration'=>'8 weeks','summary'=>'Group sessions']],
                'support_tickets'=>[
                    ['id'=>'feedface12345678','customer_email'=>'customer@example.test','status'=>'answered','reply'=>'private response','message'=>'private customer','internal_notes'=>['internal note']],
                    ['id'=>'aabbccddeeff0011','customer_email'=>'other@example.test','status'=>'open','message'=>'foreign customer'],
                ],
                'secrets' => [],
                default => throw new \LogicException('Unexpected read'),
            };
        }

        public function find(string $table, string $id): ?array {
            if ($table==='settings') return $this->read('settings')[0];
            if ($table==='support_tickets') return array_column($this->read('support_tickets'),null,'id')[$id]??null;
            if ($table !== 'ai_model_state') throw new \LogicException('Unexpected lookup');
            return self::$states[$id] ?? null;
        }

        public function upsert(string $table, array $row, string $key = 'id'): array {
            if ($table === 'audit_events') self::$events[] = $row;
            elseif ($table === 'ai_model_state') self::$states[$row['id']] = $row;
            else throw new \LogicException('Unexpected mutation');
            return $row;
        }

        public function upsertIfRevision(string $table, array $row, string $revision): array {
            if ($table !== 'ai_model_state' || ResourceService::revision(self::$states[$row['id']]) !== $revision) {
                throw new \LogicException('Unexpected routing revision');
            }
            return $this->upsert($table, $row);
        }
    }
}

namespace {
    use App\Services\{AiModelRouter, AuditLogService, DatabaseService, SecretService};
    if (PHP_SAPI !== 'cli' || getenv('BAPX_TEST_MODE') !== '1') exit(2);
    [$script, $scope, $question, $active, $failures] = $argv;
    if (!in_array($scope, ['admin','support'], true) || !in_array($active, ['primary','fallback'], true)) exit(2);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = $scope === 'admin' ? '/admin/agent/ask' : '/support/ask';
    $_SERVER['REMOTE_ADDR'] = 'fixture-'.bin2hex(random_bytes(12));
    require __DIR__.'/../../app/bootstrap.php';
    $config = (new SecretService())->getModelConfig();
    if (!preg_match('~^http://127\.0\.0\.1:[0-9]+/(googleapis/models|compatible)$~D', $config['endpoint'])
        || $config['apiKey'] !== 'synthetic-only' || $config['model'] !== AiModelRouter::PRIMARY) exit(3);
    $fingerprint = hash('sha256', $config['endpoint']."\0".$config['apiKey']);
    $id = 'google-gemma-'.$scope;
    $state = AiModelRouter::initialState($id, $fingerprint);
    $state['active_model'] = $active === 'primary' ? AiModelRouter::PRIMARY : AiModelRouter::FALLBACK;
    $state[$active.'_failures'] = (int)$failures;
    DatabaseService::$states[$id] = $state;
    $_SESSION['csrf_token'] = 'fixture-token';
    if ($scope === 'admin') $_SESSION['user'] = ['role'=>'admin','email'=>'fixture@example.test'];
    $role=getenv('BAPX_FIXTURE_CUSTOMER');
    if ($scope === 'support' && in_array($role,['customer','consultant','admin'],true)) {
        $_SESSION['user']=['role'=>$role,'email'=>'customer@example.test'];
    }
    $_POST = ['_csrf'=>'fixture-token', 'message'=>$question];
    $history = getenv('BAPX_AGENT_JOURNAL_TEST_DIR') ? new App\Services\AgentConversation($scope) : null;
    if ($history) $_POST += ['conversation'=>$history->id(), 'turn_id'=>bin2hex(random_bytes(16)), 'archive_session'=>'1'];
    ob_start(static function(string $body) use ($id,$scope,$history): string {
        $states = DatabaseService::$states;
        if (array_keys($states) !== [$id] || count(DatabaseService::$events) !== 1) throw new \LogicException('Unexpected scope or run count');
        $state = $states[$id];
        $report = AuditLogService::agentDashboard(DatabaseService::$events, 7);
        $saved = [];
        if ($history) {
            $saved['restored'] = (new App\Services\AgentConversation($scope))->snapshot()['turns'][0]['response'] ?? null;
            $saved['archived'] = (new App\Services\PrivateAgentJournalStore())->readRecord($history->id())['events'][0] ?? null;
        }
        return json_encode($saved + ['status'=>http_response_code(), 'body'=>json_decode($body,true,flags:JSON_THROW_ON_ERROR),
            'active'=>$state['active_model'], 'failures'=>[$state['primary_failures'],$state['fallback_failures']],
            'audit'=>DatabaseService::$events[0]['meta'], 'providers'=>$report['provider_details']], JSON_THROW_ON_ERROR);
    });
    (new App\Router(require app_path('app/routes.php')))->dispatch('POST', $_SERVER['REQUEST_URI']);
}
