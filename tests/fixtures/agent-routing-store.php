<?php
declare(strict_types=1);

namespace App\Services {
    if (PHP_SAPI !== 'cli' || getenv('BAPX_TEST_MODE') !== '1') exit(2);
    // The production route is pinned. Every network call here must stay on loopback.
    function curl_init(string $url) {
        if ($url==='https://openrouter.ai/api/v1/chat/completions' && getenv('OPENROUTER_API_KEY')==='synthetic-openrouter-only') {
            $url=preg_replace('~/googleapis$~','/third/chat/completions',getenv('BAPX_AI_ENDPOINT'));
        }
        if (parse_url($url,PHP_URL_HOST)!=='127.0.0.1') throw new \LogicException('External request in fixture');
        return \curl_init($url);
    }

    function curl_setopt_array($handle,array $options): bool {
        DatabaseService::$timeouts[]=$options[CURLOPT_TIMEOUT_MS];
        return \curl_setopt_array($handle,$options);
    }

    /** A request-local collection fixture for the real router, controllers and provider transport. */
    final class DatabaseService {
        public static array $states = [];
        public static array $events = [];
        public static array $timeouts = [];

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
                'secrets' => [['id'=>'app_secrets','ai_rotation'=>getenv('FIXTURE_ROTATION')?:'extended',
                    'ai_failure_limit'=>getenv('FIXTURE_LIMIT')?:'3','ai_cooldown_seconds'=>'90']],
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
            if ($table !== 'ai_model_state' || (isset(self::$states[$row['id']]) ? ResourceService::revision(self::$states[$row['id']]) : 'absent') !== $revision) {
                throw new \LogicException('Unexpected routing revision');
            }
            return $this->upsert($table, $row);
        }
    }
}
