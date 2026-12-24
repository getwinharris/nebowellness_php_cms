<?php
namespace App\Services;
final class DatabaseService {
    private static array $remoteQueryCache = [];
    /**
     * One connection per request, shared by every instance. There are 27 places that
     * construct a DatabaseService, and each used to open its own MySQL connection, so a
     * single page render could open a dozen. On shared hosting that exhausts the
     * per-user connection limit and PDO fails with
     * SQLSTATE[HY000] [2002] Operation not permitted — the real cause of the
     * intermittent 503s. PHP tears the connection down at the end of the request.
     */
    private static ?\PDO $sharedPdo = null;
    private ?\PDO $pdo = null;
    private ?bool $remoteOnly = null;
    private array $cfg = [];
    public function __construct(private bool $forceDirect = false) {
        $this->cfg = require app_path('config/database.php');
    }

    private function isTestMode(): bool {
        return getenv('BAPX_TEST_MODE') === '1';
    }

    private function remoteCall(string $sql, array $params = []): array {
        $cacheKey = hash('sha256', (string)$this->cfg['remote_url'] . "\0" . $sql . "\0" . serialize($params));
        if (array_key_exists($cacheKey, self::$remoteQueryCache)) return self::$remoteQueryCache[$cacheKey];

        $payload = json_encode(array_filter(['query' => $sql, 'params' => $params, 'password' => $this->cfg['pass'] ?? '']), JSON_THROW_ON_ERROR);
        $ch = curl_init($this->cfg['remote_url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12,
        ]);
        $body = @curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $transportError = $body === false ? curl_error($ch) : '';
        if ($body === false) throw new \RuntimeException('Remote database transport failed: ' . ($transportError ?: 'unknown cURL error'));
        $result = json_decode((string)$body, true);
        if ($code !== 200) {
            $message = is_array($result) ? trim((string)($result['error'] ?? '')) : '';
            throw new \RuntimeException('Remote database request failed with HTTP ' . $code . ($message !== '' ? ': ' . $message : '.'));
        }
        if (!is_array($result) || empty($result['success']) || !isset($result['data']) || !is_array($result['data'])) {
            throw new \RuntimeException('Remote database returned an invalid response.');
        }
        return self::$remoteQueryCache[$cacheKey] = $result['data'];
    }

    private function remoteMutation(string $action, string $table, array $payload): array {
        $payload['password'] = $this->cfg['pass'] ?? '';
        $body = json_encode(['action' => $action, 'collection' => preg_replace('/[^a-z_]/', '', $table)] + $payload);
        $ch = curl_init($this->cfg['remote_url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12,
        ]);
        $body = @curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $result = json_decode((string)$body, true) ?: [];
        // A conditional write lost a race. Its cached read is now stale, including on a retry.
        if ($code === 409) {
            self::$remoteQueryCache = [];
            throw new \DomainException(in_array($action,['therapy_update','booking_change'],true) ? (string)($result['error'] ?? 'The request changed.') : 'This record changed. Reload the latest version.');
        }
        if ($body === false || $code < 200 || $code >= 300 || empty($result['success'])) {
            throw new \RuntimeException((string)($result['error'] ?? 'Remote mutation failed.'));
        }
        self::$remoteQueryCache = [];
        return $result;
    }

    /** Run on the installation that owns the protected pair. Return only validated status. */
    public function checkHostedCashfree(): array {
        $check = $this->remoteMutation('cashfree_check','secrets',[])['check'] ?? [];
        if (!in_array($check['mode'] ?? null, ['test','live'], true)
            || !isset(CashfreeConnection::LABELS[$check['result'] ?? ''])
            || !is_string($check['checked_at'] ?? null) || strtotime($check['checked_at']) === false) {
            throw new \RuntimeException('Invalid connection check result.');
        }
        return ['mode'=>$check['mode'],'result'=>$check['result'],'checked_at'=>date('c',strtotime($check['checked_at']))];
    }

    /** Distinguish a not-yet-installed canonical collection from a failed database read. */
    public function collectionExists(string $name): bool {
        $schema=require app_path('storage/schema/collections.php');
        if (!isset($schema['collections'][$name]) || !preg_match('/^[a-z_]+$/D',$name)) throw new \InvalidArgumentException('Unknown schema collection.');
        if ($this->isTestMode()) return true;
        if ($this->isRemote()) {
            $result=$this->remoteMutation('collection_status',$name,[]);
            if (!is_bool($result['present']??null)) throw new \RuntimeException('Collection readiness could not be determined.');
            return $result['present'];
        }
        // An invisible table in information_schema is not proof of absence.
        // Require a real read, and recognize only MySQL's exact missing-table error.
        try {$this->db()->query("SELECT id, _data FROM ".$name." LIMIT 0");}
        catch (\PDOException $error) {
            if (($error->errorInfo[0]??null)==='42S02'&&(int)($error->errorInfo[1]??0)===1146) return false;
            throw $error;
        }
        return true;
    }

    /** Explicit deployment migration for a collection already declared in the canonical schema. */
    public function ensureSchemaCollection(string $name): void {
        $schema = require app_path('storage/schema/collections.php');
        if (!isset($schema['collections'][$name]) || !preg_match('/^[a-z_]+$/', $name)) {
            throw new \InvalidArgumentException('Unknown schema collection.');
        }
        if ($this->isTestMode()) throw new \DomainException('Schema initialization requires a real database.');
        if ($this->isRemote()) {
            $result=$this->remoteMutation('init_schema_collections',$name,['collections'=>[$name]]);
            if (($result['collections']??null)!==[$name]) throw new \RuntimeException('Schema initialization could not be confirmed.');
            return;
        }
        $this->db()->exec("CREATE TABLE IF NOT EXISTS `{$name}` (
            id VARCHAR(36) PRIMARY KEY,
            _data JSON NOT NULL,
            _owner VARCHAR(255) DEFAULT NULL,
            _status VARCHAR(50) DEFAULT NULL,
            _created_at DATETIME DEFAULT NULL,
            _updated_at DATETIME DEFAULT NULL,
            INDEX idx_owner (_owner),
            INDEX idx_status (_status),
            INDEX idx_created (_created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function db(): \PDO {
        if ($this->pdo === null) {
            if (self::$sharedPdo !== null) return $this->pdo = self::$sharedPdo;
            $this->cfg = require app_path('config/database.php');
            foreach (['host', 'dbname', 'user', 'pass'] as $required) {
                if (trim((string)($this->cfg[$required] ?? '')) === '') {
                    throw new \RuntimeException('Direct MySQL is not configured; missing ' . $required . '.');
                }
            }
            // No fsockopen probe. It opened a second socket purely to test reachability,
            // doubling connection pressure under exactly the conditions where the limit
            // is already being hit. PDO's own timeout reports an unreachable server.
            $dsn = 'mysql:host=' . $this->cfg['host'] . ';port=' . $this->cfg['port'] . ';dbname=' . $this->cfg['dbname'] . ';charset=utf8mb4';
            $this->pdo = self::$sharedPdo = new \PDO($dsn, $this->cfg['user'], $this->cfg['pass'], [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 5,
                \PDO::ATTR_PERSISTENT => false,
            ]);
        }
        return $this->pdo;
    }

    private function isRemote(): bool {
        if ($this->remoteOnly !== null) return $this->remoteOnly;
        if ($this->forceDirect) return $this->remoteOnly = false;
        // Explicit development mode uses the existing API without even probing
        // a local SQL server. The serving /remotedb controller stays direct.
        if (($this->cfg['mode']??'auto')==='remote') {
            if (empty($this->cfg['remote_url'])||$this->remoteUrlIsSelf()) throw new \RuntimeException('Remote database mode requires a separate configured endpoint.');
            return $this->remoteOnly=true;
        }
        if (($this->cfg['mode']??'auto')!=='auto') throw new \InvalidArgumentException('Unknown database connection mode.');
        if (empty($this->cfg['remote_url'])) { $this->remoteOnly = false; return false; }
        // The bridge is for instances that have no database of their own. When
        // remote_url points back at the host serving this request, taking it would mean
        // HTTP-requesting ourselves: the inner request hits the same unavailable MySQL,
        // returns 500, and the outer one reports a confusing nested failure — while
        // doubling the connection pressure that caused the problem. Stay direct and let
        // a real MySQL error surface.
        if ($this->remoteUrlIsSelf()) { $this->remoteOnly = false; return false; }
        try { $this->db(); $this->remoteOnly = false; return false; }
        catch (\Throwable) { $this->remoteOnly = true; return true; }
    }

    /** True when remote_url resolves to the host currently serving this request. */
    private function remoteUrlIsSelf(): bool {
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') return false;                       // CLI: no self to compare against
        $remoteHost = strtolower((string)(parse_url((string)$this->cfg['remote_url'], PHP_URL_HOST) ?: ''));
        if ($remoteHost === '') return false;
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;
        return $remoteHost === $host || $remoteHost === 'www.' . $host || 'www.' . $remoteHost === $host;
    }

    /** remoteDB row envelopes must contain an actual JSON object, not a silent empty record. */
    private static function remoteRecord(mixed $row): array {
        if (!is_array($row)||!is_string($row['id']??null)||$row['id']===''||!is_string($row['_data']??null)) {
            throw new \RuntimeException('Remote database returned an invalid collection record.');
        }
        $decoded=json_decode($row['_data'],true,flags:JSON_THROW_ON_ERROR);
        if (!is_array($decoded)||!str_starts_with(ltrim($row['_data']),'{')) {
            throw new \RuntimeException('Remote database returned an invalid JSON collection record.');
        }
        return array_replace($decoded,['id'=>$row['id']]);
    }

    public function read(string $table): array {
        if ($this->isTestMode()) return [];
        if ($this->isRemote()) {
            $rows = $this->remoteCall('SELECT * FROM ' . preg_replace('/[^a-z_]/', '', $table));
            return array_map(self::remoteRecord(...),$rows);
        }
        $stmt = $this->db()->query('SELECT * FROM ' . preg_replace('/[^a-z_]/', '', $table));
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        return array_map(fn($r) => array_merge(json_decode($r['_data'] ?? '{}', true) ?: [], ['id' => $r['id']]), $rows);
    }
    /** MySQL indexes use clinic-local DATETIME; the JSON retains the original timestamp and offset. */
    private function sqlTimestamp(mixed $value): string {
        if ($value === null || $value === '') return date('Y-m-d H:i:s');
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return date('Y-m-d H:i:s', (int)$value);
        }
        $date = new \DateTimeImmutable((string)$value);
        return $date->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    public function write(string $table, array $records): void {
        if ($this->isTestMode()) return;
        if ($this->isRemote()) { $this->remoteMutation('replace', $table, ['records' => $records]); return; }
        $this->db()->beginTransaction();
        try {
            $clean = preg_replace('/[^a-z_]/', '', $table);
            // DELETE, not TRUNCATE. TRUNCATE is DDL and triggers an implicit COMMIT in
            // MySQL, which ends the transaction opened above — the later commit()/rollBack()
            // then fails with "There is no active transaction" and the whole write is lost.
            $this->db()->exec("DELETE FROM {$clean}");
            $stmt = $this->db()->prepare("INSERT INTO {$clean} (id, _data, _owner, _status, _created_at, _updated_at) VALUES (?, ?, ?, ?, ?, ?)");
            foreach ($records as $rec) {
                $id = $rec['id'] ?? bin2hex(random_bytes(8));
                $owner = $rec['customer_email'] ?? $rec['email'] ?? $rec['user_id'] ?? null;
                $status = $rec['status'] ?? null;
                $created = $this->sqlTimestamp($rec['created_at'] ?? null);
                $updated = $this->sqlTimestamp($rec['updated_at'] ?? $created);
                $stmt->execute([$id, json_encode($rec), $owner, $status, $created, $updated]);
            }
            $this->db()->commit();
            self::$remoteQueryCache = [];
        } catch (\Throwable $e) {
            $this->db()->rollBack();
            throw $e;
        }
    }
    public function upsert(string $table, array $record, string $key = 'id'): array {
        if ($this->isTestMode()) {
            $record['id'] ??= bin2hex(random_bytes(8));
            return $record;
        }
        if ($this->isRemote()) {
            if ($key !== 'id') {
                $existing = $this->find($table, (string)($record[$key] ?? ''), $key);
                if ($existing) $record['id'] = $existing['id'];
            }
            $record['id'] ??= bin2hex(random_bytes(8));
            return $this->remoteMutation('upsert', $table, ['record' => $record])['record'] ?? $record;
        }
        $clean = preg_replace('/[^a-z_]/', '', $table);
        $id = $record[$key] ?? bin2hex(random_bytes(8));
        // All settings patches, including bridge requests and unversioned
        // legacy forms, must merge with the current locked row.
        if ($table==='settings' && $key==='id') {
            $pdo=$this->db();
            if (!$pdo->inTransaction()) {
                $pdo->beginTransaction();
                try {
                    $saved=$this->upsert($table,$record+['id'=>$id],$key);
                    $pdo->commit();
                    return $saved;
                } catch (\Throwable $error) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $error;
                }
            }
            $locked=$pdo->prepare('SELECT id, _data FROM settings WHERE id = ? FOR UPDATE');
            $locked->execute([$id]);
            $row=$locked->fetch(\PDO::FETCH_ASSOC);
            $existing=$row?array_merge(json_decode($row['_data'],true,flags:JSON_THROW_ON_ERROR),['id'=>$row['id']]):null;
        } else {
            $existing = $this->find($table, $id, $key);
        }
        if ($existing) {
            $merged = array_merge($existing, $record);
            $owner = $merged['customer_email'] ?? $merged['email'] ?? $merged['user_id'] ?? null;
            $status = $merged['status'] ?? null;
            $updated = $this->sqlTimestamp($merged['updated_at'] ?? null);
            $stmt = $this->db()->prepare("UPDATE {$clean} SET _data = ?, _owner = ?, _status = ?, _updated_at = ? WHERE id = ?");
            $stmt->execute([json_encode($merged), $owner, $status, $updated, $id]);
        } else {
            $owner = $record['customer_email'] ?? $record['email'] ?? $record['user_id'] ?? null;
            $status = $record['status'] ?? null;
            $created = $this->sqlTimestamp($record['created_at'] ?? null);
            $updated = $this->sqlTimestamp($record['updated_at'] ?? $created);
            $stmt = $this->db()->prepare("INSERT INTO {$clean} (id, _data, _owner, _status, _created_at, _updated_at) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$id, json_encode($record), $owner, $status, $created, $updated]);
        }
        return $record;
    }
    /** Create-only immutable CMS route identity. Never replace an existing page. */
    public function createCmsPage(string $slug,string $title): array {
        $row=CmsPageService::newRecord($slug,$title);
        if ($this->isTestMode()) throw new \DomainException('CMS page persistence requires a database.');
        if ($this->isRemote()) {
            $result=$this->remoteMutation('cms_page_create','cms_pages',['slug'=>$slug,'title'=>$row['draft']['title']]);
            if (($result['record']['id']??null)!==$slug) throw new \RuntimeException('Page creation could not be confirmed.');
            return CmsPageService::state($result['record']);
        }
        try {
            $stmt=$this->db()->prepare('INSERT INTO cms_pages (id,_data,_created_at,_updated_at) VALUES (?,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
            $stmt->execute([$slug,json_encode($row,JSON_THROW_ON_ERROR)]);
        } catch (\PDOException $error) {
            if ((string)$error->getCode()==='23000') throw new \DomainException('That page path already exists.');
            throw $error;
        }
        return $row;
    }

    /** Create the account and first delivery address together, including through the remote bridge. */
    public function registerCustomer(array $user, array $address): void {
        $email = trim((string)($user['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || ($user['role'] ?? '') !== 'customer'
            || empty($user['id']) || empty($user['password_hash']) || empty($user['accepted_terms_at'])) {
            throw new \InvalidArgumentException('Incomplete customer registration.');
        }
        if ($this->isTestMode()) return;
        if ($this->isRemote()) {
            $this->remoteMutation('register_customer', 'users', ['record'=>$user, 'address'=>$address]);
            return;
        }
        $this->withCustomerIdentityLock(function () use ($user, $address, $email): void {
            $pdo = $this->db();
            $pdo->beginTransaction();
            try {
                foreach ($this->read('users') as $existing) {
                    if ($existing['id'] === $user['id'] || strcasecmp((string)($existing['email'] ?? ''), $email) === 0
                        || (!empty($user['google_subject']) && $user['google_subject'] === ($existing['google_subject'] ?? null))) {
                        throw new \DomainException('Customer identity already registered.');
                    }
                }
                $this->upsert('users', $user);
                (new AddressService($this))->save($email, $address);
                $pdo->commit();
                self::$remoteQueryCache = [];
            } catch (\Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $error;
            }
        });
    }

    /** Require the exact customer revision whose password was checked, and a still-available identity. */
    public function bindCustomerGoogle(array $identity, string $id, string $revision): void {
        if ($this->isRemote()) {
            $this->remoteMutation('bind_customer_google', 'users', ['identity'=>$identity, 'id'=>$id, 'revision'=>$revision]);
            return;
        }
        $this->withCustomerIdentityLock(function () use ($identity, $id, $revision): void {
            $ownerEmails = [...array_column($this->read('settings'), 'admin_email'), getenv('ADMIN_EMAIL') ?: ''];
            if (!GoogleCustomerAuthService::canBind($identity, $this->read('users'), $ownerEmails, $id)) {
                throw new \DomainException('Google identity cannot be linked to this customer.');
            }
            $this->upsertIfRevision('users', ['id'=>$id, 'google_subject'=>$identity['sub']], $revision);
        });
    }

    /** Serialize alias creation across registration and linking regardless of MySQL isolation level. */
    private function withCustomerIdentityLock(callable $write): void {
        $pdo = $this->db();
        $lock = hash('sha256', $this->cfg['dbname'] . ':customer-identity');
        $acquire = $pdo->prepare('SELECT GET_LOCK(?, 5)');
        $acquire->execute([$lock]);
        if ((int)$acquire->fetchColumn() !== 1) throw new \RuntimeException('Customer registration is busy.');
        try {
            $write();
        } finally {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lock]);
        }
    }

    /** One DB-side serialization boundary for native CMS authoring and recoverable media archive. */
    private function withCmsMediaLock(\Closure $operation): mixed {
        if ($this->isRemote()||$this->isTestMode()) throw new \LogicException('CMS/media operation requires the serving database.');
        $pdo=$this->db();
        $key=$pdo->query("SELECT SHA2(CONCAT(DATABASE(), ':cms-media'),256)")->fetchColumn();
        $lock=$pdo->prepare('SELECT GET_LOCK(?,5)');
        $lock->execute([$key]);
        if ((int)$lock->fetchColumn()!==1) throw new \DomainException('Page or media editing is busy. Try again.');
        try {return $operation();}
        finally {
            $release=$pdo->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$key]);
        }
    }

    public function saveCmsPage(string $slug,string $revision,string $action,?array $input): void {
        CmsPageService::slug($slug);
        if ($this->isRemote()) {
            $this->remoteMutation('cms_page_save','cms_pages',['slug'=>$slug,'revision'=>$revision,'page_action'=>$action,'document'=>$input]);
            return;
        }
        $this->withCmsMediaLock(function()use($slug,$revision,$action,$input):void {
            $row=$this->find('cms_pages',$slug);
            if ($row===null||!preg_match('/^[a-f0-9]{64}$/D',$revision)||!hash_equals(ResourceService::revision($row),$revision)) {
                throw new \DomainException('Page changed. Reload before saving.');
            }
            $next=CmsPageService::transition($row,$action,$input);
            if (in_array($action, ['publish','restore'], true)) {
                (new CmsPageService($this))->checkPublishedForms($next['published']);
            }
            (new MediaService(store:$this))->assertCmsReferences($row,$next);
            $this->upsertIfRevision('cms_pages',$next,$revision);
        });
    }

    public function archiveMedia(array $ids,bool $archive): array {
        $ids=MediaService::archiveIds($ids);
        if ($this->isRemote()) {
            $result=$this->remoteMutation('media_archive','media_files',['ids'=>$ids,'archive'=>$archive]);
            $summary=$result['summary']??null;
            if (!is_array($summary)||!is_array($summary['changed']??null)||!is_int($summary['blocked']??null)||!is_int($summary['failed']??null)) throw new \RuntimeException('Media archive result could not be confirmed.');
            return $summary;
        }
        return $this->withCmsMediaLock(fn()=> (new MediaService(store:$this))->archiveWhileLocked($ids,$archive));
    }

    /** Lock the row and compare the same revision shown by the editor before saving. */
    public function upsertIfRevision(string $table, array $record, string $expectedRevision): array {
        if ($this->isTestMode()) throw new \RuntimeException("Revision writes require an isolated database.");
        if (!preg_match('/^[a-z_]+$/', $table) || empty($record['id'])) throw new \InvalidArgumentException('Record id is required.');
        if ($this->isRemote()) return $this->remoteMutation('upsert', $table, ['record'=>$record, 'expected_revision'=>$expectedRevision])['record'];
        if ($expectedRevision === 'absent' && (($table === 'secrets' && $record['id'] === 'app_secrets')
            || ($table === 'page_metrics' && preg_match('/^[0-9]{8}-[a-f0-9]{24}$/D', $record['id']))
            || ($table === 'ai_model_state' && in_array($record['id'], ['google-gemma-admin','google-gemma-support'], true)))) {
            // Insert only. A concurrent first save must never become an update.
            $now = $this->sqlTimestamp(null);
            $insert = $this->db()->prepare("INSERT INTO `{$table}` (id, _data, _created_at, _updated_at) VALUES (?, ?, ?, ?)");
            try {
                $insert->execute([$record['id'], json_encode($record, JSON_THROW_ON_ERROR), $now, $now]);
            } catch (\PDOException $error) {
                if (($error->errorInfo[1] ?? 0) === 1062) throw new \DomainException('Settings changed. Reload before saving.');
                throw $error;
            }
            self::$remoteQueryCache = [];
            return $record;
        }
        $pdo = $this->db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT id, _data FROM `{$table}` WHERE id = ? FOR UPDATE");
            $stmt->execute([$record['id']]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            $current = $row ? array_merge(json_decode($row['_data'], true) ?: [], ['id'=>$row['id']]) : null;
            if ($current === null || !hash_equals(ResourceService::revision($current), $expectedRevision)) throw new \DomainException('This record changed. Reload the latest version.');
            $saved = $this->upsert($table, $record);
            $pdo->commit();
            self::$remoteQueryCache = [];
            return $saved;
        } catch (\Throwable $error) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $error; }
    }
    public function delete(string $table, string $value, string $key = 'id'): void {
        if ($this->isTestMode()) return;
        if ($this->isRemote()) {
            $record = $key === 'id' ? ['id' => $value] : $this->find($table, $value, $key);
            if ($record) $this->remoteMutation('delete', $table, ['id' => $record['id']]);
            return;
        }
        $clean = preg_replace('/[^a-z_]/', '', $table);
        if ($key === 'id') {
            $stmt = $this->db()->prepare("DELETE FROM {$clean} WHERE id = ?");
            $stmt->execute([$value]);
        } else {
            $rows = $this->read($table);
            $ids = array_map(fn($r) => $r['id'] ?? null, array_filter($rows, fn($r) => (string)($r[$key] ?? '') === $value));
            if (!empty($ids)) {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $this->db()->prepare("DELETE FROM {$clean} WHERE id IN ({$placeholders})");
                $stmt->execute($ids);
            }
        }
    }
    public function find(string $table, string $value, string $key = 'id'): ?array {
        if ($this->isTestMode()) return null;
        if ($this->isRemote()) {
            if ($key === 'id') {
                $clean = preg_replace('/[^a-z_]/', '', $table);
                $rows = $this->remoteCall("SELECT * FROM {$clean} WHERE id = ?", [$value]);
                if (!empty($rows)) {
                    if (count($rows)!==1) throw new \RuntimeException('Remote database returned an ambiguous record.');
                    $record=self::remoteRecord($rows[0]);
                    if ($record['id']!==$value) throw new \RuntimeException('Remote database returned a different record.');
                    return $record;
                }
                return null;
            }
            foreach ($this->read($table) as $r) {
                if ((string)($r[$key] ?? '') === $value) return $r;
            }
            return null;
        }
        $clean = preg_replace('/[^a-z_]/', '', $table);
        if ($key === 'id') {
            $stmt = $this->db()->prepare("SELECT * FROM {$clean} WHERE id = ?");
            $stmt->execute([$value]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        } else {
            foreach ($this->read($table) as $r) {
                if ((string)($r[$key] ?? '') === $value) return $r;
            }
            return null;
        }
        return $row ? array_merge(json_decode($row['_data'] ?? '{}', true) ?: [], ['id' => $row['id']]) : null;
    }
    public function query(string $sql, array $params = []): array {
        if ($this->isTestMode()) return [];
        if ($this->isRemote()) return $this->remoteCall($sql, $params);
        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    /** Lock the canonical settings row before reading availability. All schedulers
     * take this lock first, including the authenticated remoteDB bridge. */
    public function changeBooking(string $action, array $data): array {
        if ($this->isTestMode()) throw new \RuntimeException('Booking requires persistent storage.');
        if ($this->isRemote()) return $this->remoteMutation('booking_change','appointments',['operation'=>$action,'payload'=>$data]);
        $pdo=$this->db();
        $pdo->beginTransaction();
        try {
            $query=$pdo->prepare('SELECT _data FROM settings WHERE id = ? FOR UPDATE');
            $query->execute([SettingsService::SETTINGS_ID]);
            $settings=json_decode((string)$query->fetchColumn(),true,flags:JSON_THROW_ON_ERROR);
            if (!is_array($settings)) throw new \RuntimeException('Scheduling settings are unavailable.');
            $rows=$this->read('appointments');
            $row=AppointmentService::transition($settings,$rows,$action,$data,time());
            $previous=array_column($rows,null,'id')[$row['id']] ?? null;
            if ($previous !== $row) $this->upsert('appointments',$row);
            $pdo->commit();
            self::$remoteQueryCache=[];
            return ['record'=>$row,'new_confirmation'=>$row['status']==='confirmed' && ($previous['status']??'')!=='confirmed'];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Serialize clinic scheduling decisions. Only this short database transaction holds the lock. */
    public function updateTherapySession(string $id, string $action, array $values): array {
        if ($this->isTestMode()) throw new \RuntimeException('Scheduling writes require an isolated database.');
        if ($this->isRemote()) {
            return $this->remoteMutation('therapy_update', 'therapy_sessions', ['id'=>$id, 'actionName'=>$action, 'values'=>$values])['record'];
        }
        $pdo = $this->db();
        $lock = $pdo->query("SELECT SHA2(CONCAT(DATABASE(), ':therapy-schedule'), 256)")->fetchColumn();
        $acquire = $pdo->prepare('SELECT GET_LOCK(?, 5)');
        $acquire->execute([$lock]);
        if ((int)$acquire->fetchColumn() !== 1) throw new \RuntimeException('The scheduling calendar is busy.');
        try {
            $pdo->beginTransaction();
            $current = $this->find('therapy_sessions', $id);
            if ($current === null) {
                if ($action !== 'triage') throw new \DomainException('Therapy request not found.');
                $current = TherapySessionService::fromIntake($this->find('contact_submissions', $id) ?? []);
            }
            $available = static function(array $session) use ($pdo): bool {
                $check = $pdo->prepare("SELECT id FROM therapy_sessions WHERE _status = 'confirmed' AND id <> ?
                    AND (COALESCE(JSON_UNQUOTE(JSON_EXTRACT(_data,'$.assignee_id')), 'clinic') = ? OR _owner = NULLIF(?, ''))
                    AND CAST(JSON_UNQUOTE(JSON_EXTRACT(_data,'$.starts_at')) AS UNSIGNED) < ?
                    AND CAST(JSON_UNQUOTE(JSON_EXTRACT(_data,'$.ends_at')) AS UNSIGNED) > ? LIMIT 1");
                $check->execute([$session['id'], $session['assignee_id'] ?? 'clinic', $session['user_id'], $session['ends_at'], $session['starts_at']]);
                return !$check->fetchColumn();
            };
            // A staging client must never settle a sandbox order against a production remoteDB.
            $newOrder = $action === 'start_order' && $current['payment_status'] === 'offered';
            if ($newOrder || (($current['payment_provider'] ?? '') === 'cashfree' && in_array($action, ['start_order','attach_order','capture'], true))) {
                $mode = $newOrder ? ($values['mode'] ?? '') : ($current['payment_mode'] ?? '');
                $secrets = (new SecretService($this))->all();
                \App\Integrations\Cashfree\CashfreeClient::siteOrigin($this->cfg['app_url'], $mode, $secrets['cashfree_test_origin'] ?? '');
            }
            // The serving database owns price authority. Never trust values supplied by a remote caller.
            $eligibleFee = 0;
            if (($action === 'triage' || $action === 'start_order') && !in_array($current['payment_status'], ['ordering','pending','paid'], true)) {
                $lookup = $pdo->prepare('SELECT id, _data FROM contact_submissions WHERE id = ? FOR UPDATE');
                $lookup->execute([$id]);
                $row = $lookup->fetch(\PDO::FETCH_ASSOC);
                $contact = $row ? self::remoteRecord($row) : [];
                if (CampaignPageService::paymentFee($contact) > 0 && is_string($contact['campaign_id'] ?? null)) {
                    $lookup = $pdo->prepare('SELECT id, _data FROM campaign_pages WHERE id = ? FOR UPDATE');
                    $lookup->execute([$contact['campaign_id']]);
                    $row = $lookup->fetch(\PDO::FETCH_ASSOC);
                    $campaign = $row ? self::remoteRecord($row) : null;
                    if (CampaignPageService::paymentAllowed($contact, $campaign)) {
                        if (($contact['customer_id'] ?? '') !== $current['user_id']) throw new \DomainException('Customer identity has changed.');
                        $eligibleFee = CampaignPageService::paymentFee($contact);
                    }
                }
            }
            $result = TherapySessionService::update($current, $action, $values, $available, time(), $eligibleFee);
            if ($result !== $current) $this->upsert('therapy_sessions', $result);
            $pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        } finally {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lock]);
        }
    }

    public function connection(): \PDO {
        if ($this->isTestMode()) throw new \RuntimeException('Database connection is disabled in test mode.');
        return $this->db();
    }
}
