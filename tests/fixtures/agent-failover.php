<?php
declare(strict_types=1);
require __DIR__.'/agent-routing-store.php';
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
$peerId='google-gemma-'.($scope==='admin'?'support':'admin');
$peer=AiModelRouter::initialState($peerId,$fingerprint);
foreach (array_filter(explode(',',getenv('FIXTURE_PAUSED')?:'')) as $field) {
    $peer[ltrim($field,'-').'_cooldown_until']=time()+(str_starts_with($field,'-')?-2:90);
}
DatabaseService::$states[$peerId]=$peer;
$_SESSION['csrf_token'] = 'fixture-token';
if ($scope === 'admin') $_SESSION['user'] = ['role'=>'admin','email'=>'fixture@example.test'];
$role=getenv('BAPX_FIXTURE_CUSTOMER');
if ($scope === 'support' && in_array($role,['customer','consultant','admin'],true)) {
    $_SESSION['user']=['role'=>$role,'email'=>'customer@example.test'];
}
$_POST = ['_csrf'=>'fixture-token', 'message'=>$question];
$history = getenv('BAPX_AGENT_JOURNAL_TEST_DIR') ? new App\Services\AgentConversation($scope) : null;
if ($history) $_POST += ['conversation'=>$history->id(), 'turn_id'=>bin2hex(random_bytes(16)), 'archive_session'=>'1'];
ob_start(static function(string $body) use ($id,$scope,$history,$peerId,$peer): string {
    $states = DatabaseService::$states;
    if (array_keys($states) !== [$id,$peerId] || $states[$peerId]!==$peer || count(DatabaseService::$events) !== 1) throw new \LogicException('Unexpected scope or run count');
    $state = $states[$id];
    $report = AuditLogService::agentDashboard(DatabaseService::$events, 7);
    $saved = [];
    if ($history) {
        $saved['restored'] = (new App\Services\AgentConversation($scope))->snapshot()['turns'][0]['response'] ?? null;
        $saved['archived'] = (new App\Services\PrivateAgentJournalStore())->readRecord($history->id())['events'][0] ?? null;
    }
    return json_encode($saved + ['status'=>http_response_code(), 'body'=>json_decode($body,true,flags:JSON_THROW_ON_ERROR),
        'timeouts'=>DatabaseService::$timeouts,
        'pauses'=>array_map(fn($f)=>max(0,($state[$f.'_cooldown_until']??0)-time()),['primary','fallback','openrouter']),
        'active'=>$state['active_model'], 'failures'=>[$state['primary_failures'],$state['fallback_failures']],
        'audit'=>DatabaseService::$events[0]['meta'], 'providers'=>$report['provider_details']], JSON_THROW_ON_ERROR);
});
(new App\Router(require app_path('app/routes.php')))->dispatch('POST', $_SERVER['REQUEST_URI']);
