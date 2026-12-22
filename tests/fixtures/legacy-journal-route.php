<?php
declare(strict_types=1);
namespace App\Services;

if(PHP_SAPI!=='cli'||getenv('BAPX_TEST_MODE')!=='1')exit(2);

// Only the historical read is synthetic. Exercise the real owner route and JSON encoder.
final class DatabaseService {
    public function find(string $table,string $id): ?array {
        if($table!=='agent_sessions')throw new \LogicException('Unexpected read.');
        return json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
    }
    public function upsert(string $table,array $row): array {
        if($table!=='audit_events')throw new \LogicException('Archive reads must never write back.');
        return $row;
    }
}

require __DIR__.'/private-journal-route.php';
