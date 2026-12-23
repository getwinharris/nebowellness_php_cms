<?php
namespace App\Services;

final class SettingsService {
    public const SETTINGS_ID = 'app_settings';

    /** Modules that can be switched off from Admin → Site Settings. */
    public const MODULES = [
        'blog'    => 'Blog',
        'campaigns' => 'Campaign landing pages',
    ];

    /** Request-level memo. DatabaseService has no caching and every read is a full table scan. */
    private static ?array $cache = null;
    private static bool $cacheFailed=false;

    public function __construct(private DatabaseService $store = new DatabaseService()) {}

    private function load(): array {
        if (self::$cache !== null) return self::$cache;
        try {
            $rows = $this->store->read('settings');
        } catch (\Throwable) {
            self::$cacheFailed=true;
            return self::$cache = [];
        }
        // Always prefer the canonical record. `read()` returns an unordered SELECT *,
        // so `[0]` can be a stale duplicate row with different (or plaintext) values.
        foreach ($rows as $row) {
            if ((string)($row['id'] ?? '') === self::SETTINGS_ID) return self::$cache = $row;
        }
        return self::$cache = ($rows[0] ?? []);
    }

    public static function flushCache(): void { self::$cache = null; self::$cacheFailed=false; }

    public function public(): array {
        $settings = $this->load();
        unset($settings['site_navigation']);
        return $settings ?: ['shipping_mode' => 'free', 'flat_rate' => 0];
    }

    public function admin(): array { return $this->load(); }

    /** The public profile must distinguish missing content from storage failure. */
    public function strictPublic(): array {
        $record=$this->load();
        if (self::$cacheFailed) throw new \RuntimeException('Site settings unavailable.');
        return $record;
    }

    public function saveNavigationState(array $state,string $revision): void {
        $this->appearanceForRevision($revision);
        $validated=SiteNavigationService::state(['site_navigation'=>$state]);
        $this->store->upsertIfRevision('settings',['id'=>self::SETTINGS_ID,'site_navigation'=>$validated],$revision);
        self::flushCache();
    }

    public function saveSiteProfileState(array $state,string $revision): void {
        $this->appearanceForRevision($revision);
        $validated=SiteProfileService::state(['site_profile'=>$state]);
        $this->store->upsertIfRevision('settings',['id'=>self::SETTINGS_ID,'site_profile'=>$validated],$revision);
        self::flushCache();
    }


    /**
     * Module on/off flags. Absent means enabled, so existing installs are unaffected.
     * @return array<string,bool>
     */
    public function modules(): array {
        $settings = $this->load();
        $modules = ['shop'=>false]; // Retired compatibility flag; never owner-enableable.
        foreach (array_keys(self::MODULES) as $key) {
            $modules[$key] = (string)($settings['module_' . $key] ?? '1') !== '0';
        }
        return $modules;
    }

    /** Runtime retrieval must not mistake a failed settings read for enabled modules. */
    public function strictModules(): array {
        $rows=$this->store->read('settings');
        $settings=$rows[0]??[];
        foreach ($rows as $row) if (($row['id']??'')===self::SETTINGS_ID) { $settings=$row; break; }
        $modules=['shop'=>false];
        foreach (array_keys(self::MODULES) as $key) $modules[$key]=(string)($settings['module_'.$key]??'1')!=='0';
        return $modules;
    }

    public function moduleEnabled(string $key): bool {
        return $this->modules()[$key] ?? false;
    }

    /** Owner-supplied minimum customer figure. Empty means do not publish it. */
    public static function normalizeFoundationCustomersMin(mixed $value): ?int {
        if ($value === null || $value === '') return null;
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{0,7}$/D', (string)$value)) {
            throw new \InvalidArgumentException('Enter a positive whole number up to 99,999,999, or leave blank to hide.');
        }
        return (int)$value;
    }

    public function foundationCustomersMin(): ?int {
        try { return self::normalizeFoundationCustomersMin($this->load()['foundation_customers_min'] ?? null); }
        catch (\InvalidArgumentException) { return null; }
    }

    public function saveFoundationCustomersMin(mixed $value, string $revision): void {
        $count = self::normalizeFoundationCustomersMin($value);
        // No read-outage defaults or full-record overwrite on this narrow settings form.
        $current = $this->store->find('settings', self::SETTINGS_ID);
        if ($current === null) throw new \DomainException('Save the site settings before publishing a customer figure.');
        $this->store->upsertIfRevision('settings', ['id'=>self::SETTINGS_ID, 'foundation_customers_min'=>$count], $revision);
        self::flushCache();
    }

    public function saveClinicChannels(mixed $phones, mixed $whatsapp, string $revision, mixed $support=null): void {
        $numbers=ClinicContactService::normalize($phones);
        $messages=ClinicContactService::normalize($whatsapp);
        $record=$this->appearanceForRevision($revision);
        if ($support===null) {
            // An older form cannot re-enable a disabled handoff or silently move it to a new number.
            $selected=ClinicContactService::supportNumber($record);
            $support=in_array($selected,$messages,true) ? $selected : '';
        }
        if (!is_string($support) || ($support!=='' && !in_array($support,$messages,true))) {
            throw new \InvalidArgumentException('Choose one of the listed WhatsApp numbers for Support or turn the handoff off.');
        }
        $this->store->upsertIfRevision('settings',['id'=>self::SETTINGS_ID,'clinic_phones'=>$numbers,
            'clinic_whatsapp'=>$messages,'support_whatsapp'=>$support],$revision);
        self::flushCache();
    }
    /** Strict edit snapshot. Never create a new partial canonical row from legacy fallback data. */
    public function appearanceRecord(): array {
        $row=$this->store->find('settings',self::SETTINGS_ID);
        if ($row===null) throw new \DomainException('Canonical site settings are not initialized. Contact the site administrator before editing appearance.');
        return $row;
    }

    public function appearanceForRevision(string $revision): array {
        $row=$this->appearanceRecord();
        if (!preg_match('/^[a-f0-9]{64}$/D',$revision)||!hash_equals(ResourceService::revision($row),$revision)) {
            throw new \DomainException('Appearance changed. Reload the latest settings before saving.');
        }
        return $row;
    }

    /** Revalidate against the same snapshot protected by the database row lock. */
    public function saveAppearancePatch(array $patch,string $revision): void {
        $current=$this->appearanceForRevision($revision);
        $keys=array_merge(array_keys(BrandAssetService::PALETTE),['logo_url','favicon_url','interaction']);
        if (array_diff(array_keys($patch),$keys)) throw new \InvalidArgumentException('Unknown appearance field.');
        if (array_key_exists('interaction',$patch)) $patch['interaction']=BrandAssetService::interaction($patch['interaction']);
        $palette=array_intersect_key($patch,BrandAssetService::PALETTE);
        BrandAssetService::palettePatch($current,$palette);
        foreach (['logo','favicon'] as $kind) {
            $key=$kind.'_url';
            if (!array_key_exists($key,$patch)) continue;
            if ($patch[$key]!==''&&(!is_string($patch[$key])||!BrandAssetService::isManagedUrl($patch[$key],$kind))) {
                throw new \InvalidArgumentException('Invalid managed brand asset.');
            }
        }
        if ($patch!==[]) {
            $this->store->upsertIfRevision('settings',['id'=>self::SETTINGS_ID]+$patch,$revision);
            self::flushCache();
        }
    }

    public function savePublic(array $settings): void {
        unset($settings['site_navigation'], $settings['support_whatsapp'], $settings['module_shop'], $settings['shipping_mode'], $settings['flat_rate']);
        unset($settings['id'], $settings['interaction']);
        if ($settings===[]) return;
        // An existing legacy row must be migrated explicitly, not shadowed by
        // a new partial canonical record.
        if ($this->store->find('settings',self::SETTINGS_ID)===null && $this->store->read('settings')!==[]) {
            throw new \DomainException('Legacy site settings require migration before saving.');
        }
        $settings['id'] = self::SETTINGS_ID;
        $this->store->upsert('settings', $settings, 'id');
        self::flushCache();
    }
}
