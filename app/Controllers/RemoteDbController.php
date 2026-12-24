<?php
namespace App\Controllers;

use App\Services\DatabaseService;
use App\Services\SecretService;

final class RemoteDbController {
    private DatabaseService $store;

    public function __construct() {
        // The HTTP bridge must terminate at hosted MySQL. It must never fall back to
        // its own /remotedb URL when direct MySQL is unavailable.
        $this->store = new DatabaseService(true);
    }

    /**
     * The endpoint authenticates with the MySQL password from config, not a separate
     * invented token. Anyone entitled to query the database already holds it, and it
     * cannot drift out of sync with a second secret.
     *
     * Fails closed: an unset password rejects every request instead of allowing all of
     * them, which is how the endpoint came to accept unauthenticated queries.
     */
    private function requirePassword(array $input): void {
        $config = require app_path('config/database.php');
        $expected = trim((string)($config['pass'] ?? ''));
        if ($expected === '') {
            http_response_code(503);
            echo json_encode(['error' => 'Remote database access is not configured.']);
            exit;
        }
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        $given = $input['password'] ?? '';
        if ($given === '' && preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
            $given = trim($m[1]);
        }
        if (!hash_equals($expected, $given)) {
            http_response_code(401);
            echo json_encode(['error' => 'Unauthorized: invalid or missing database password.']);
            exit;
        }
    }

    public function __invoke() {
        $method = $_SERVER['REQUEST_METHOD'];
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $this->requirePassword($input);

        $action = strtolower(trim((string)($input['action'] ?? 'query')));

        if ($action !== 'query') {
            if ($action === 'init_schema_collections') {
                try {
                    $requested = array_values(array_unique(array_filter(array_map(
                        static fn($name): string => preg_replace('/[^a-z_]/', '', (string)$name) ?? '',
                        is_array($input['collections'] ?? null) ? $input['collections'] : []
                    ))));
                    if ($requested === [] || count($requested) > 5) throw new \InvalidArgumentException('One to five collections are required.');
                    foreach ($requested as $collection) $this->store->ensureSchemaCollection($collection);
                    http_response_code(200);
                    echo json_encode(['success' => true, 'collections' => $requested]);
                } catch (\Throwable) {
                    http_response_code(422);
                    echo json_encode(['error' => 'Schema collection migration failed.']);
                }
                return;
            }
            $this->mutate($action, $input);
            return;
        }

        $sql = trim($input['query'] ?? '');
        $params = $input['params'] ?? [];
        if ($sql === '' || !preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)/i', $sql)) {
            http_response_code(400);
            echo json_encode(['error' => 'Only read queries are allowed']);
            return;
        }

        try {
            $result = $this->store->query($sql, $params);
            http_response_code(200);
            echo json_encode(['success' => true, 'data' => $result]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Query failed']);
        }
    }

    private function mutate(string $action, array $input): void {
        $collection = preg_replace('/[^a-z_]/', '', (string)($input['collection'] ?? ''));
        if ($collection === '' || $collection!==($input['collection']??null)) {
            http_response_code(422);
            echo json_encode(['error' => 'Collection is required']);
            return;
        }
        try {
            $store = $this->store;
            // Authenticated operator diagnostic. No caller-provided URLs, key material or order IDs.
            if ($action === 'cashfree_check' && $collection === 'secrets') {
                try {
                    if (array_diff(array_keys($input), ['action','collection','password'])) {
                        throw new \InvalidArgumentException();
                    }
                    $check = (new \App\Services\CashfreeConnection($store))->check();
                    echo json_encode(['success'=>true,'check'=>$check]);
                } catch (\Throwable) {
                    http_response_code(422);
                    echo json_encode(['error'=>'Check the selected Cashfree credentials and private storage in Integrations.']);
                }
                return;
            }
            if ($action === 'booking_change' && $collection === 'appointments') {
                try {
                    $result=$store->changeBooking((string)($input['operation']??''),(array)($input['payload']??[]));
                    echo json_encode(['success'=>true]+$result);
                } catch (\DomainException | \InvalidArgumentException $error) {
                    http_response_code(409);
                    echo json_encode(['error'=>$error->getMessage()]);
                }
                return;
            }
            if ($action === 'therapy_update' && $collection === 'therapy_sessions') {
                try {
                    $record = $store->updateTherapySession((string)($input['id'] ?? ''), (string)($input['actionName'] ?? ''), (array)($input['values'] ?? []));
                    echo json_encode(['success'=>true, 'record'=>$record]);
                } catch (\DomainException $error) {
                    http_response_code(409);
                    echo json_encode(['error'=>$error->getMessage()]);
                }
                return;
            }
            if ($action === 'bind_customer_google' && $collection === 'users') {
                $store->bindCustomerGoogle($input['identity'] ?? [], (string)($input['id'] ?? ''), (string)($input['revision'] ?? ''));
                echo json_encode(['success'=>true]);
                return;
            }
            if ($action === 'register_customer' && $collection === 'users') {
                $store->registerCustomer($input['record'] ?? [], $input['address'] ?? []);
                echo json_encode(['success'=>true]);
                return;
            }
            if ($action==='cms_page_create'&&$collection==='cms_pages') {
                if (!is_string($input['slug']??null)||!is_string($input['title']??null)) throw new \InvalidArgumentException('Page slug and title required.');
                $record=$store->createCmsPage($input['slug'],$input['title']);
                echo json_encode(['success'=>true,'record'=>$record],JSON_THROW_ON_ERROR);
                return;
            }
            if ($action==='collection_status') {
                echo json_encode(['success'=>true,'present'=>$store->collectionExists($collection)],JSON_THROW_ON_ERROR);
                return;
            }
            if ($action==='cms_page_save'&&$collection==='cms_pages') {
                if (!is_string($input['slug']??null)||!is_string($input['revision']??null)||!is_string($input['page_action']??null)||
                    (isset($input['document'])&&!is_array($input['document']))) throw new \InvalidArgumentException('Invalid page edit.');
                $store->saveCmsPage($input['slug'],$input['revision'],$input['page_action'],$input['document']??null);
                echo json_encode(['success'=>true],JSON_THROW_ON_ERROR);
                return;
            }
            if ($action==='media_archive'&&$collection==='media_files') {
                if (!is_array($input['ids']??null)||!is_bool($input['archive']??null)) throw new \InvalidArgumentException('Invalid media archive.');
                echo json_encode(['success'=>true,'summary'=>$store->archiveMedia($input['ids'],$input['archive'])],JSON_THROW_ON_ERROR);
                return;
            }
            if ($action === 'upsert') {
                $record = $input['record'] ?? null;
                if (!is_array($record) || empty($record['id'])) throw new \InvalidArgumentException('Record id is required.');
                $saved = isset($input['expected_revision'])
                    ? $store->upsertIfRevision($collection, $record, (string)$input['expected_revision'])
                    : $store->upsert($collection, $record);
                http_response_code(200);
                echo json_encode(['success' => true, 'record' => $saved]);
                return;
            }
            if ($action === 'delete') {
                $id = trim((string)($input['id'] ?? ''));
                if ($id === '') throw new \InvalidArgumentException('Record id is required.');
                $store->delete($collection, $id);
                http_response_code(200);
                echo json_encode(['success' => true]);
                return;
            }
            if ($action === 'replace') {
                $records = $input['records'] ?? null;
                if (!is_array($records)) throw new \InvalidArgumentException('Records are required.');
                $store->write($collection, $records);
                http_response_code(200);
                echo json_encode(['success' => true, 'count' => count($records)]);
                return;
            }
            throw new \InvalidArgumentException('Unsupported mutation action.');
        } catch (\Throwable $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            echo json_encode(['error' => 'Remote mutation failed: ' . $e->getMessage()]);
        }
    }
}
