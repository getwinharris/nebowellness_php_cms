<?php
declare(strict_types=1);
namespace App\Services;

if (PHP_SAPI !== 'cli' || getenv('BAPX_TEST_MODE') !== '1') exit(2);

// Exercise the real controller, journal store and AuditLogService with an
// isolated audit sink and a deterministic filesystem failure on removal #2.
final class DatabaseService {
    public static array $events = [];
    public function upsert(string $table, array $record): array {
        if ($table !== 'audit_events') throw new \LogicException('Unexpected write.');
        self::$events[] = ['event'=>$record['event'], 'meta'=>$record['meta']];
        return $record;
    }
}

function unlink(string $path): bool {
    static $attempts = 0;
    if (dirname($path) !== getenv('BAPX_AGENT_JOURNAL_TEST_DIR')) throw new \LogicException('Wrong directory.');
    return ++$attempts !== 2 && \unlink($path);
}

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/admin/agent-sessions/purge';
$_SERVER['HTTP_HOST'] = 'journal-fixture.test';
session_save_path($argv[1]);
session_id(bin2hex(random_bytes(16)));
require dirname(__DIR__,2).'/app/bootstrap.php';
if ($argv[2] !== 'guest') $_SESSION['user'] = ['role'=>$argv[2], 'email'=>'synthetic@example.test'];
$_SESSION['csrf_token'] = 'fixture-token';
$_POST = ['_csrf'=>$argv[3], 'confirm'=>$argv[4]];
register_shutdown_function(static function(): void {
    echo json_encode(['status'=>http_response_code(), 'flash'=>$_SESSION['flash']??null, 'audit'=>DatabaseService::$events], JSON_THROW_ON_ERROR);
});
(new \App\Router(require app_path('app/routes.php')))->dispatch('POST', $_SERVER['REQUEST_URI']);
