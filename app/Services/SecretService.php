<?php
namespace App\Services;
final class SecretService {
    public const VERIFY_CREDENTIALS = [
        'twilio_key_sid'=>'Twilio API key SID', 'twilio_key_secret'=>'Twilio API key secret',
        'twilio_service_sid'=>'Twilio Verify service SID',
    ];
    public const FORM_CREDENTIALS = [
        ...self::VERIFY_CREDENTIALS,
        'openrouter_api_key'=>'OpenRouter API key',
        'google_client_id'=>'Google client ID', 'razorpay_test_key_id'=>'Razorpay test key ID',
        'razorpay_live_key_id'=>'Razorpay live key ID',
        'razorpay_test_key_secret'=>'Razorpay test key secret', 'razorpay_live_key_secret'=>'Razorpay live key secret',
        'therapy_webhook_test'=>'Razorpay test webhook', 'therapy_webhook_live'=>'Razorpay live webhook',
        'stripe_secret_key'=>'Stripe secret key', 'google_client_secret'=>'Google sign-in secret',
        'google_pagespeed_key'=>'Google PageSpeed API key', 'ai_api_key'=>'Agent provider key', 'turn_credential'=>'TURN credential', 'smtp_password'=>'SMTP password',
    ];

    public const CONNECTION_IDS = [
        'google_analytics_id'=>'GA4 measurement ID', 'google_reporting_property'=>'GA4 property ID',
        'google_search_property'=>'Search Console property', 'google_site_verification'=>'Site verification token',
        'google_ads_id'=>'Google Ads ID', 'meta_pixel_id'=>'Meta Pixel ID',
    ];

    /** A blank write-only field leaves its saved value in place. Only named fields may be cleared. */
    public static function integrationChanges(array $values): array {
        if (array_key_exists('ai_rotation', $values) && !in_array($values['ai_rotation'], ['off','gemma','extended'], true)) {
            throw new \InvalidArgumentException('Choose a model rotation option.');
        }
        foreach (['ai_failure_limit'=>[1,10,'Failure count'], 'ai_cooldown_seconds'=>[1,86400,'Cooldown in seconds']] as $name=>[$min,$max,$label]) {
            if (!array_key_exists($name,$values)) continue;
            $value=$values[$name];
            if (!is_string($value) || !ctype_digit($value) || (int)$value<$min || (int)$value>$max) {
                throw new \InvalidArgumentException("$label must be a whole number from $min to $max.");
            }
            $values[$name]=(string)(int)$value;
        }
        if (array_key_exists('api_endpoint', $values)) {
            $values['api_endpoint'] = self::validatedEndpoint($values['api_endpoint']);
        }
        $removals = $values['remove_credentials'] ?? [];
        if (!is_array($removals)) throw new \InvalidArgumentException('Select the saved credentials to remove.');
        foreach ($removals as $field) {
            if (!is_string($field) || !isset((self::FORM_CREDENTIALS + self::CONNECTION_IDS)[$field])) {
                throw new \InvalidArgumentException('Select a saved connection field to remove.');
            }
        }
        unset($values['remove_credentials'], $values['agent_api_key'], $values['support_bot_google_api_key'], $values['razorpay_key_secret']);
        foreach (self::FORM_CREDENTIALS + self::CONNECTION_IDS as $key=>$label) {
            if (is_string($values[$key] ?? null) && trim($values[$key]) === '') $values[$key] = '';
            if (in_array($key, $removals, true)) {
                if (($values[$key] ?? '') !== '') throw new \InvalidArgumentException("Choose either replace or remove for $label.");
                $values[$key] = '';
            } elseif (($values[$key] ?? '') === '') {
                unset($values[$key]);
                continue;
            } elseif (!is_string($values[$key])) {
                throw new \InvalidArgumentException("Enter a valid $label.");
            }
            if (isset(self::VERIFY_CREDENTIALS[$key]) && $values[$key] !== '') {
                $pattern = match ($key) {
                    'twilio_key_sid'=>'/^SK[0-9a-fA-F]{32}$/D',
                    'twilio_service_sid'=>'/^VA[0-9a-fA-F]{32}$/D',
                    default=>'/^[!-~]{16,128}$/D',
                };
                if (!preg_match($pattern,$values[$key])) throw new \InvalidArgumentException("Check the $label.");
            }
            if ($key === 'openrouter_api_key' && $values[$key] !== '' && !preg_match('/^sk-or-[a-zA-Z0-9_-]{16,240}$/D', $values[$key])) {
                throw new \InvalidArgumentException('Enter a valid OpenRouter API key.');
            }
            if ($key === 'ai_api_key') {
                $values['agent_api_key'] = '';
                $values['support_bot_google_api_key'] = '';
            }
        }
        return $values;
    }

    public function __construct(private ?DatabaseService $store = null) {}
    public function razorpayReadyForCurrentHost(array $secrets): bool {
        return !empty($secrets['razorpay_key_id']) && !empty($secrets['razorpay_key_secret']);
    }
    public function all(bool $requireStorage = false, ?string &$storageRevision = null): array {
        $env = $this->envSecrets();
        try {
            $db = $this->store ?? new DatabaseService();
            $rows = $db->read('secrets');
            $storageRevision = 'absent';
            usort($rows, fn(array $a, array $b): int => (($a['id'] ?? '') === 'app_secrets' ? 1 : 0) <=> (($b['id'] ?? '') === 'app_secrets' ? 1 : 0));
            $stored = [];
            foreach ($rows as $r) {
                if (($r['id'] ?? '') === 'app_secrets') $storageRevision = ResourceService::revision($r);
                $stored = array_merge($stored, $this->decodeRecord($r));
            }
            $envelope = $stored[CashfreeSettings::FIELD] ?? '';
            $stored = self::withoutCashfree($stored);
            try {
                $stored += CashfreeSettings::unseal($envelope);
                $stored['cashfree_revision'] = $envelope === '' ? 'new' : hash('sha256', $envelope);
            } catch (\Throwable) {
                $stored['cashfree_unavailable'] = true;
            }
            return $this->normalize(array_replace(array_filter($env, fn($value) => $value !== ''), $stored));
        } catch (\Throwable $failure) {
            if ($requireStorage) throw $failure;
            return $this->normalize(['cashfree_unavailable'=>true] + array_filter($env, fn($value) => $value !== ''));
        }
    }
    /**
     * Merges into the stored secrets rather than replacing them.
     *
     * Saving one form must preserve other credentials, including older records that
     * still use payment-key aliases. A failed read cannot become a partial overwrite.
     */
    public function save(array $values, ?string $expectedRevision = null): void {
        $this->mergeAndSave(self::withoutCashfree($values), null, $expectedRevision);
    }

    private static function withoutCashfree(array $values): array {
        return array_filter($values, static fn($key) => !str_starts_with((string)$key, 'cashfree_') && $key !== 'confirm_live', ARRAY_FILTER_USE_KEY);
    }

    public function saveCashfree(array $input): void {
        $revision = $this->mergeAndSave([], $input);
        $after = $this->all();
        if (($after['cashfree_revision'] ?? null) !== $revision) {
            throw new \RuntimeException('Payment settings readback failed.');
        }
    }

    private function mergeAndSave(array $values, ?array $payment, ?string $expectedRevision = null): ?string {
        $current = null;
        $db = $this->store ?? new DatabaseService();
        unset($values['_csrf']);
        $existing = [];
        try {
            // Same precedence as all(): app_secrets is merged last so it wins. Without
            // this ordering the stale secrets-primary row overwrote current values on
            // every save — it silently reverted a freshly saved SMTP password.
            $rows = $db->read('secrets');
            usort($rows, fn(array $a, array $b): int => (($a['id'] ?? '') === 'app_secrets' ? 1 : 0) <=> (($b['id'] ?? '') === 'app_secrets' ? 1 : 0));
            foreach ($rows as $row) {
                if (($row['id'] ?? '') === 'app_secrets') $current = $row;
                $existing = array_merge($existing, $this->decodeRecord($row));
            }
        } catch (\Throwable) {
            // A read failure must not turn into a wipe: without the current values a
            // merge is impossible, so refuse rather than overwrite with a subset.
            throw new \RuntimeException('Could not read existing settings, so nothing was saved. Try again.');
        }
        $revision = $current === null ? 'absent' : ResourceService::revision($current);
        if ($expectedRevision !== null && !hash_equals($revision, $expectedRevision)) {
            throw new \InvalidArgumentException('Integration settings changed. Reload before saving.');
        }
        if ($payment !== null) {
            $envelope = $existing[CashfreeSettings::FIELD] ?? '';
            $revision = $envelope === '' ? 'new' : hash('sha256', $envelope);
            if (($payment['cashfree_revision'] ?? null) !== $revision) {
                throw new \InvalidArgumentException('Cashfree settings changed. Reload before saving.');
            }
            $next = CashfreeSettings::changes($payment, CashfreeSettings::unseal($envelope));
            $values = [CashfreeSettings::FIELD => CashfreeSettings::seal($next)];
        }
        // Materialize an older stored key pair into its own mode before merging submitted
        // IDs or missing password fields. Derive the active aliases on reads.
        if (!empty($existing['razorpay_key_secret'])) {
            $existing = $this->normalize($existing);
            // Shadow legacy rows too: each effective secret now lives only in its mode.
            $existing['razorpay_key_id'] = '';
            $existing['razorpay_key_secret'] = '';
        }
        $merged = array_replace($existing, $values);
        $iv = random_bytes(16);
        $plain = json_encode($merged, JSON_THROW_ON_ERROR);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', $this->key(), OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) throw new \RuntimeException('Unable to encrypt integration settings.');
        $record = [
            'id' => 'app_secrets',
            'iv' => base64_encode($iv),
            'ciphertext' => base64_encode($cipher),
        ];
        try {
            $db->upsertIfRevision('secrets', $record, $current === null ? 'absent' : ResourceService::revision($current));
        } catch (\DomainException) {
            throw new \InvalidArgumentException('Integration settings changed. Reload before saving.');
        } catch (\Throwable) {
            throw new \RuntimeException('Payment settings write failed.');
        }
        return $payment === null ? null : hash('sha256', $values[CashfreeSettings::FIELD]);
    }
    public function saveSecret(string $key, string $value): void {
        $this->save([$key => $value]);
    }
    private static function validatedEndpoint(mixed $value): string {
        $url = is_string($value) ? trim($value) : null;
        if ($url === '') return '';
        $parts = $url === null ? false : parse_url($url);
        if (!$parts || empty($parts['host']) || !filter_var($url,FILTER_VALIDATE_URL)
            || array_intersect(['user','pass','query','fragment'],array_keys($parts))
            || (strtolower($parts['scheme']??'') !== 'https' && !(($parts['scheme']??'') === 'http'
                && in_array($parts['host'],['127.0.0.1','localhost','[::1]'],true)))) {
            throw new \InvalidArgumentException('Enter an HTTPS model endpoint without credentials, query parameters or fragments.');
        }
        return rtrim($url,'/');
    }

    public function getModelConfig(): array {
        $secrets = $this->all();
        $endpoint = $this->firstValue($secrets, ['api_endpoint'], ['BAPX_AI_ENDPOINT']);
        $apiKey = $this->firstValue($secrets, ['ai_api_key', 'agent_api_key', 'support_bot_google_api_key'], []);
        $model = $this->firstValue($secrets, ['agent_model', 'support_bot_model'], ['AGENT_MODEL', 'BAPX_AI_MODEL']);
        if ($model === '') $model = 'gemma-4-31b-it';
        if ($endpoint === '') {
            if (str_contains($model, 'gemini') || str_contains($model, 'gemma')) {
                $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/';
            } else {
                $endpoint = 'https://api.openai.com/v1';
            }
        }
        // https://ai.google.dev/gemini-api/docs/openai
        // https://developers.openai.com/api/reference/resources/chat/subresources/completions/methods/create
        try { $endpoint = self::validatedEndpoint($endpoint); }
        catch (\InvalidArgumentException) {
            return ['provider'=>'unavailable','model'=>$model,'endpoint'=>'','apiKey'=>'','configured'=>false];
        }
        $host = strtolower((string)parse_url($endpoint, PHP_URL_HOST));
        $path = (string)parse_url($endpoint, PHP_URL_PATH);
        $provider = 'openai';
        if (str_ends_with($path, '/chat/completions')) {
            $endpoint = substr($endpoint, 0, -strlen('/chat/completions'));
        } elseif (($host === 'generativelanguage.googleapis.com' && !str_ends_with($path, '/openai'))
            || ($host === '127.0.0.1' && in_array($path, ['/googleapis','/googleapis/models'], true))) {
            $provider = 'google';
            if (!str_ends_with($endpoint, '/models')) $endpoint .= '/models';
        } elseif ($host === 'api.anthropic.com') {
            $provider = 'anthropic';
        }
        $rotation = $secrets['ai_rotation'] ?? 'extended';
        return compact('provider', 'model', 'endpoint', 'apiKey') + [
            'configured' => $apiKey !== '',
            'rotation' => in_array($rotation,['gemma','extended'],true) ? $rotation : 'off',
            'failureLimit' => max(1,min(10,(int)($secrets['ai_failure_limit'] ?? 3))),
            'cooldown' => max(1,min(86400,(int)($secrets['ai_cooldown_seconds'] ?? 60))),
            'openRouterReady' => self::openRouterKey($secrets) !== '',
        ];
    }

    // Resolve the vault value only at runtime. Never copy it into saved settings.
    public static function openRouterKey(array $secrets): string {
        $env = trim((string)getenv('OPENROUTER_API_KEY'));
        $key = $env !== '' ? $env : trim((string)($secrets['openrouter_api_key'] ?? ''));
        return preg_match('/^[!-~]{16,256}$/D',$key) ? $key : '';
    }

    public function openRouterConfig(): array {
        return ['provider'=>'openrouter', 'model'=>AiModelRouter::OPENROUTER,
            'endpoint'=>'https://openrouter.ai/api/v1', 'apiKey'=>self::openRouterKey($this->all())];
    }
    private function decodeRecord(array $record): array {
        if (array_key_exists('iv', $record) || array_key_exists('ciphertext', $record)) {
            $iv = is_string($record['iv'] ?? null) ? base64_decode($record['iv'], true) : false;
            $cipher = is_string($record['ciphertext'] ?? null) ? base64_decode($record['ciphertext'], true) : false;
            if ($iv === false || strlen($iv) !== 16 || $cipher === false || $cipher === '' || strlen($cipher) % 16 !== 0) {
                throw new \RuntimeException('Invalid encrypted integration record.');
            }
            $plain = openssl_decrypt($cipher, 'aes-256-cbc', $this->key(), OPENSSL_RAW_DATA, $iv);
            if ($plain === false) throw new \RuntimeException('Unable to decrypt integration settings.');
            $record = json_decode($plain, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($record)) throw new \RuntimeException('Invalid integration record.');
        } else {
            unset($record['id']);
            $record = array_filter($record, fn($value) => $value !== '');
        }
        if (array_key_exists(CashfreeSettings::FIELD, $record) &&
            (!is_string($record[CashfreeSettings::FIELD]) || $record[CashfreeSettings::FIELD] === '')) {
            throw new \RuntimeException('Invalid payment settings record.');
        }
        return $record;
    }
    private function key(): string {
        $configured = trim((string)(getenv('SECRET_STORAGE_KEY') ?: ''));
        if ($configured === '') {
            $legacy = storage_path('runtime-key.php');
            if (is_file($legacy)) $configured = (string)require $legacy;
        }
        if ($configured === '') {
            // The database password is the single shared secret. There is no separate
            // remote_db_password or remote_db_token to keep in sync.
            $db = require app_path('config/database.php');
            $configured = trim((string)($db['pass'] ?? ''));
        }
        if ($configured === '') throw new \RuntimeException('Secret storage key is not configured.');
        return hash('sha256', $configured, true);
    }
    private function firstValue(array $values, array $keys, array $envKeys): string {
        foreach ($keys as $key) {
            $value = trim((string)($values[$key] ?? ''));
            if ($value !== '') return $value;
        }
        foreach ($envKeys as $key) {
            $value = trim((string)(getenv($key) ?: ''));
            if ($value !== '') return $value;
        }
        return '';
    }
    private function envSecrets(): array {
        return [
            'google_client_id' => (string)(getenv('GOOGLE_CLIENT_ID') ?: ''),
            'google_client_secret' => (string)(getenv('GOOGLE_CLIENT_SECRET') ?: ''),
            'razorpay_mode' => (string)(getenv('RAZORPAY_MODE') ?: ''),
            'razorpay_test_key_id' => (string)(getenv('RAZORPAY_TEST_KEY_ID') ?: ''),
            'razorpay_test_key_secret' => (string)(getenv('RAZORPAY_TEST_KEY_SECRET') ?: ''),
            'razorpay_live_key_id' => (string)(getenv('RAZORPAY_LIVE_KEY_ID') ?: ''),
            'razorpay_live_key_secret' => (string)(getenv('RAZORPAY_LIVE_KEY_SECRET') ?: ''),
            'razorpay_key_id' => (string)(getenv('RAZORPAY_KEY_ID') ?: ''),
            'razorpay_key_secret' => (string)(getenv('RAZORPAY_KEY_SECRET') ?: ''),
            'stripe_secret_key' => (string)(getenv('STRIPE_SECRET_KEY') ?: ''),
            'meta_pixel_id' => (string)(getenv('META_PIXEL_ID') ?: ''),
            'google_analytics_id' => (string)(getenv('GOOGLE_ANALYTICS_ID') ?: ''),
            'google_ads_id' => (string)(getenv('GOOGLE_ADS_ID') ?: ''),
            'google_site_verification' => (string)(getenv('GOOGLE_SITE_VERIFICATION') ?: ''),
            'seo_site_name' => (string)(getenv('SEO_SITE_NAME') ?: ''),
            'seo_default_og_image' => (string)(getenv('SEO_DEFAULT_OG_IMAGE') ?: ''),
            'seo_twitter_handle' => (string)(getenv('SEO_TWITTER_HANDLE') ?: ''),
            'smtp_host' => (string)(getenv('SMTP_HOST') ?: ''),
            'smtp_port' => (string)(getenv('SMTP_PORT') ?: ''),
            'smtp_encryption' => (string)(getenv('SMTP_ENCRYPTION') ?: ''),
            'smtp_username' => (string)(getenv('SMTP_USERNAME') ?: ''),
            'smtp_password' => (string)(getenv('SMTP_PASSWORD') ?: ''),
            'mail_from_email' => (string)(getenv('MAIL_FROM_EMAIL') ?: ''),
            'mail_from_name' => (string)(getenv('MAIL_FROM_NAME') ?: ''),
            'admin_notification_email' => (string)(getenv('ADMIN_NOTIFICATION_EMAIL') ?: ''),
            'ai_api_key' => (string)(getenv('AI_API_KEY') ?: getenv('AGENT_API_KEY') ?: getenv('BAPX_AI_API_KEY') ?: getenv('SUPPORT_BOT_GOOGLE_API_KEY') ?: ''),
            'agent_model' => (string)(getenv('AGENT_MODEL') ?: getenv('SUPPORT_BOT_MODEL') ?: ''),
            'api_endpoint' => (string)(getenv('BAPX_AI_ENDPOINT') ?: ''),
            'support_bot_purge_policy' => (string)(getenv('SUPPORT_BOT_PURGE_POLICY') ?: ''),
            'turn_server_url' => (string)(getenv('TURN_SERVER_URL') ?: ''),
            'turn_username' => (string)(getenv('TURN_USERNAME') ?: ''),
            'turn_credential' => (string)(getenv('TURN_CREDENTIAL') ?: ''),
        ];
    }
    private function normalize(array $values): array {
        $legacyId = trim((string)($values['razorpay_key_id'] ?? ''));
        $legacySecret = trim((string)($values['razorpay_key_secret'] ?? ''));
        $testId = trim((string)($values['razorpay_test_key_id'] ?? ''));
        $testSecret = trim((string)($values['razorpay_test_key_secret'] ?? ''));
        $liveId = trim((string)($values['razorpay_live_key_id'] ?? ''));
        $liveSecret = trim((string)($values['razorpay_live_key_secret'] ?? ''));
        $mode = strtolower(trim((string)($values['razorpay_mode'] ?? '')));
        if (!in_array($mode, ['test', 'live'], true)) {
            $mode = str_starts_with($legacyId, 'rzp_live_') || ($liveId !== '' && $testId === '') ? 'live' : 'test';
        }
        // The selected mode can change while the legacy alias still holds the previous key.
        if ($legacySecret !== '' && str_starts_with($legacyId, 'rzp_live_') && !array_key_exists('razorpay_live_key_secret', $values) && ($liveId === '' || $liveId === $legacyId)) {
            $liveId = $legacyId;
            $liveSecret = $legacySecret;
        }
        if ($legacySecret !== '' && str_starts_with($legacyId, 'rzp_test_') && !array_key_exists('razorpay_test_key_secret', $values) && ($testId === '' || $testId === $legacyId)) {
            $testId = $legacyId;
            $testSecret = $legacySecret;
        }
        $values['razorpay_mode'] = $mode;
        $values['razorpay_test_key_id'] = $testId;
        $values['razorpay_test_key_secret'] = $testSecret;
        $values['razorpay_live_key_id'] = $liveId;
        $values['razorpay_live_key_secret'] = $liveSecret;
        $activeId = $mode === 'live' ? $liveId : $testId;
        $matchesMode = str_starts_with($activeId, 'rzp_' . $mode . '_');
        $values['razorpay_key_id'] = $matchesMode ? $activeId : '';
        $values['razorpay_key_secret'] = $matchesMode ? ($mode === 'live' ? $liveSecret : $testSecret) : '';
        return $values;
    }
}
