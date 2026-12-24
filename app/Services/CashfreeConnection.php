<?php
declare(strict_types=1);

namespace App\Services;

use App\Integrations\Cashfree\CashfreeClient;

/** The same non-order check for the owner UI and the authenticated database operator. */
final class CashfreeConnection {
    public const LABELS = [
        'reachable'=>'Cashfree reachable',
        'unauthorized'=>'Credentials rejected',
        'inconclusive'=>'Connection not confirmed',
    ];

    public function __construct(private DatabaseService $store = new DatabaseService()) {}

    public function check(?string $mode = null): array {
        $settings = (new SecretService($this->store))->all(true);
        if (!empty($settings['cashfree_unavailable'])) throw new \RuntimeException('Payment settings unavailable.');
        $operator = $mode === null;
        $mode ??= $settings['cashfree_mode'] ?? 'test';
        if (!in_array($mode,['live','test'],true)) throw new \InvalidArgumentException('Select a payment environment.');
        $prefix = 'cashfree_'.$mode.'_';
        $client = new CashfreeClient($mode, $settings[$prefix.'app_id'] ?? '', $settings[$prefix.'secret_key'] ?? '');
        $result = $client->probe();
        $check = ['mode'=>$mode, 'result'=>$result, 'checked_at'=>date('c')];
        // The opaque revision belongs to the encrypted settings envelope and changes on replacement.
        (new AuditLogService($this->store))->record('test','integrations','cashfree',
            $check + ['revision'=>$settings['cashfree_revision']],
            $operator ? ['email'=>'system','name'=>'Database operator'] : null);
        return $check;
    }

    public function latest(string $revision, string $mode): ?array {
        if ($revision === 'new') return null;
        $rows = $this->store->query(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(_data,'$.meta.result')) AS result,
                    JSON_UNQUOTE(JSON_EXTRACT(_data,'$.meta.checked_at')) AS checked_at
             FROM audit_events WHERE JSON_UNQUOTE(JSON_EXTRACT(_data,'$.event')) = 'integrations.test'
             AND JSON_UNQUOTE(JSON_EXTRACT(_data,'$.resource_id')) = 'cashfree'
             AND JSON_UNQUOTE(JSON_EXTRACT(_data,'$.meta.revision')) = ?
             AND JSON_UNQUOTE(JSON_EXTRACT(_data,'$.meta.mode')) = ?
             ORDER BY _created_at DESC, id DESC LIMIT 1", [$revision,$mode]
        );
        $check = $rows[0] ?? [];
        return isset(self::LABELS[$check['result'] ?? '']) && strtotime($check['checked_at'] ?? '') !== false ? $check : null;
    }
}
