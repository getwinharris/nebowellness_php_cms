<?php
declare(strict_types=1);
namespace App\Services;

/** Additional protection for payment credentials inside the existing encrypted secrets record.
 * The server key is independent of the database and never sent to remoteDB.
 */
final class CashfreeSettings {
    public const FIELD = 'cashfree_protected_v1';

    public static function changes(array $input, array $previous): array {
        $mode = $input['cashfree_mode'] ?? null;
        if (!in_array($mode, ['test','live'], true)) throw new \InvalidArgumentException('Select a payment environment.');
        $values = ['cashfree_mode'=>$mode];
        $origin = $input['cashfree_test_origin'] ?? '';
        if (!is_string($origin)) throw new \InvalidArgumentException('Invalid sandbox origin.');
        $origin = rtrim(trim($origin), '/');
        if ($origin !== '' && (!filter_var($origin, FILTER_VALIDATE_URL) ||
            !preg_match('~^https://[a-z0-9.-]+(?::[0-9]{1,5})?$~iD', $origin) ||
            in_array(strtolower((string)parse_url($origin, PHP_URL_HOST)), ['nebowellness.com','www.nebowellness.com'], true))) {
            throw new \InvalidArgumentException('Use the HTTPS origin of a separate sandbox site, without a path.');
        }
        $values['cashfree_test_origin'] = $origin;
        foreach (['test','live'] as $env) {
            $prefix = 'cashfree_'.$env.'_';
            $id = $input[$prefix.'app_id'] ?? '';
            $secret = $input[$prefix.'secret_key'] ?? '';
            if (!is_string($id) || !is_string($secret)) throw new \InvalidArgumentException('Enter a credential pair.');
            $id = trim($id);
            $secret = trim($secret);
            if ($id === '' && $secret === '') {
                $id = $previous[$prefix.'app_id'] ?? '';
                $secret = $previous[$prefix.'secret_key'] ?? '';
            } elseif (!preg_match('/^[a-zA-Z0-9_-]{8,160}$/D', $id) || !preg_match('/^[a-zA-Z0-9_-]{16,256}$/D', $secret)) {
                throw new \InvalidArgumentException('Enter both the Cashfree App ID and secret for the same environment.');
            }
            if (($env==='test' && str_contains($secret, '_prod_')) || ($env==='live' && str_contains($secret, '_test_'))) {
                throw new \InvalidArgumentException('The credential does not match the selected Cashfree environment.');
            }
            $values[$prefix.'app_id'] = $id;
            $values[$prefix.'secret_key'] = $secret;
        }
        if ($mode === 'live' && $values['cashfree_live_secret_key'] === '') {
            throw new \InvalidArgumentException('Save live credentials before choosing live checkout.');
        }
        if ($mode==='live' && ($previous['cashfree_mode']??'test')!=='live' && ($input['confirm_live']??'')!=='1') {
            throw new \InvalidArgumentException('Confirm switching to live checkout.');
        }
        return $values;
    }

    // Version the envelope independently of the surrounding legacy integration record.
    private const GCM = 'gcm1.';
    private const AAD = 'bapxcms:cashfree:settings:v1';
    private const KEY_SIZE = 32;

    public static function unseal(string $encoded): array {
        if ($encoded === '') return [];
        $gcm = str_starts_with($encoded, self::GCM);
        $bytes = base64_decode($gcm ? substr($encoded, strlen(self::GCM)) : $encoded, true);
        if (!is_string($bytes) || strlen($bytes) <= ($gcm ? 28 : 40)) {
            throw new \RuntimeException('Payment settings unavailable.');
        }
        $key = self::serverKey(false);
        if ($gcm) {
            $plain = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
                substr($bytes, 0, 12), substr($bytes, 12, 16), self::AAD);
        } else {
            // Never replace a saved Sodium pair when its extension is unavailable.
            if (!function_exists('sodium_crypto_secretbox_open')) throw new \RuntimeException('Legacy payment encryption unavailable.');
            $plain = sodium_crypto_secretbox_open(substr($bytes, 24), substr($bytes, 0, 24), $key);
        }
        if ($plain === false) throw new \RuntimeException('Payment settings unavailable.');
        return json_decode($plain, true, 8, JSON_THROW_ON_ERROR);
    }

    public static function seal(array $values): string {
        if (!function_exists('openssl_get_cipher_methods') || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
            throw new \RuntimeException('Payment encryption unavailable.');
        }
        $iv = random_bytes(12);
        $cipher = openssl_encrypt(json_encode($values, JSON_THROW_ON_ERROR), 'aes-256-gcm', self::serverKey(true),
            OPENSSL_RAW_DATA, $iv, $tag, self::AAD, 16);
        if ($cipher === false || strlen($tag) !== 16) throw new \RuntimeException('Payment encryption unavailable.');
        $encoded = self::GCM.base64_encode($iv.$tag.$cipher);
        if (self::unseal($encoded) !== $values) throw new \RuntimeException('Payment settings unavailable.');
        return $encoded;
    }

    private static function serverKey(bool $create): string {
        $root = @realpath(app_path());
        if (!$root) throw new \RuntimeException('Invalid application root.');
        $dir = dirname($root).'/.bapxcms-payments-'.substr(hash('sha256',$root),0,24);
        if (PHP_SAPI==='cli' && getenv('BAPX_CASHFREE_FIXTURE_DIR')) {
            $dir = (string)getenv('BAPX_CASHFREE_FIXTURE_DIR');
        } elseif (getenv('BAPX_TEST_MODE')==='1') {
            throw new \RuntimeException('An isolated payment fixture directory is required.');
        }
        $doc = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
        $web = $doc === '' ? $root : @realpath($doc);
        if (!$web || !str_starts_with($dir,'/') || @is_link($dir) ||
            str_starts_with($dir.'/',rtrim($web,'/').'/') || str_starts_with($dir.'/', $root.'/')) {
            throw new \RuntimeException('Payment keys require private storage.');
        }
        if ($create && !@file_exists($dir)) @mkdir($dir,0700);
        clearstatcache(true, $dir);
        if (@realpath($dir)!==$dir || !@is_dir($dir) || ($mode = @fileperms($dir)) === false || ($mode&0077)!==0) {
            throw new \RuntimeException('Private payment key directory unavailable.');
        }
        $path = $dir.'/settings.key';
        if ($create && !@file_exists($path)) {
            // The parent is already private. Restrict the empty file before writing any bytes.
            if (!function_exists('chmod')) throw new \RuntimeException('Private key write failed.');
            $material = random_bytes(self::KEY_SIZE);
            $handle = @fopen($path, 'xb');
            if ($handle) {
                $complete = false;
                try {
                    if (!@chmod($path, 0600) || @fwrite($handle,$material)!==self::KEY_SIZE || !@fflush($handle)) {
                        throw new \RuntimeException('Private key write failed.');
                    }
                    $complete = true;
                } finally {
                    fclose($handle);
                    if (!$complete) @unlink($path);
                }
            }
        }
        clearstatcache(true,$path);
        if (!@is_file($path) || @is_link($path) || ($mode = @fileperms($path)) === false || ($mode&0077)!==0 ||
            @filesize($path)!==self::KEY_SIZE) throw new \RuntimeException('Private payment key unavailable.');
        $key = @file_get_contents($path);
        if (!is_string($key) || strlen($key)!==self::KEY_SIZE) throw new \RuntimeException('Private payment key unavailable.');
        return $key;
    }
}
