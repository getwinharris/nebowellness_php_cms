<?php
declare(strict_types=1);
namespace App\Services;

/** Store destination keys, never owner-supplied URLs, HTML, CSS or scripts. */
final class SiteNavigationService {
    public const VERSION = 1;
    public const LIMIT = 24;
    private const ROUTES = [
        'programs'=>['Programs','/#programs'], 'focus'=>['Our Focus Areas','/#focus-areas'],
        'services'=>['Services','/campaigns'], 'workplace'=>['Workplace wellness','/#movement-and-sound'],
        'about'=>['About','/about'], 'blog'=>['Blog','/blog'], 'home'=>['Home','/'],
        'team'=>['Team','/#team'], 'support'=>['Support','/support'],
    ];

    public function __construct(
        private SettingsService $settings = new SettingsService(),
        private CmsPageService $pages = new CmsPageService(),
        private ConsultantService $team = new ConsultantService()
    ) {}

    /** Map the destination catalogue without requiring an installation or published customer data. */
    public static function destinationPaths(): array {
        $paths = array_map(static fn($row) => parse_url($row[1], PHP_URL_PATH), self::ROUTES);
        return array_merge(array_values($paths), ['/pages/{slug}', '/blog/category/{slug}']);
    }

    /** Resolve only published resources. Missing modules and pages are never authored links. */
    public static function catalogue(array $profile, array $modules, bool $reference, array $pages, bool $hasTeam): array {
        $links = [];
        foreach (self::ROUTES as $key=>[$label,$url]) {
            if (in_array($key, ['programs','services'], true) && empty($modules['campaigns'])) continue;
            if (in_array($key, ['focus','workplace'], true) && !$reference) continue;
            if ($key === 'team' && !$hasTeam) continue;
            if ($key === 'blog' && empty($modules['blog'])) continue;
            if ($key === 'about') $label = trim($label . ' ' . $profile['short_name']);
            $links[$key] = compact('label','url');
        }
        foreach ($pages as $page) {
            $slug = CmsPageService::slug($page['slug']);
            $links['page:'.$slug] = ['label'=>CmsSectionRegistry::text($page['title'],120),'url'=>'/pages/'.$slug];
        }
        return $links;
    }

    public static function defaults(array $catalogue): array {
        $rows = [];
        foreach (['programs','focus','services','workplace','about','blog'] as $key) {
            if (isset($catalogue[$key])) {
                $rows[] = ['key'=>$key,'label'=>'','group'=>'','visible'=>true,'footer'=>!in_array($key,['focus','workplace'],true)];
            }
        }
        return $rows;
    }

    public static function rows(mixed $rows): array {
        if (!is_array($rows) || !array_is_list($rows) || !$rows || count($rows)>self::LIMIT) {
            throw new \InvalidArgumentException('Use 1 to 24 menu links.');
        }
        $seen = $groups = [];
        $previous = '';
        foreach ($rows as $i=>$row) {
            if (!is_array($row) || !CmsSectionRegistry::exact($row,['key','label','group','visible','footer']) ||
                !is_string($row['key']) || !is_bool($row['visible']) || !is_bool($row['footer'])) {
                throw new \InvalidArgumentException('Invalid menu item.');
            }
            $key = $row['key'];
            if (str_starts_with($key,'page:')) CmsPageService::slug(substr($key,5));
            elseif (!isset(self::ROUTES[$key])) throw new \InvalidArgumentException('Choose a listed menu destination.');
            if (isset($seen[$key])) throw new \InvalidArgumentException('Use each menu destination only once.');
            $seen[$key] = true;
            $rows[$i]['label'] = CmsSectionRegistry::text($row['label'],60);
            $group = $rows[$i]['group'] = CmsSectionRegistry::text($row['group'],40);
            if ($group !== '' && in_array($key,['programs','blog'],true)) {
                throw new \InvalidArgumentException('Programs and Blog already have their own submenus.');
            }
            if (!$row['visible']) continue;
            if ($group !== '' && $group !== $previous) {
                if (isset($groups[$group])) throw new \InvalidArgumentException('Keep links in the same menu group together.');
                $groups[$group] = true;
            }
            $previous = $group;
        }
        return $rows;
    }

    public static function state(array $record): array {
        $empty = ['version'=>self::VERSION,'draft'=>null,'published'=>null,'previous'=>null,'can_restore'=>false];
        if (!array_key_exists('site_navigation',$record)) return $empty;
        $state = $record['site_navigation'];
        if (!is_array($state) || !CmsSectionRegistry::exact($state,array_keys($empty)) ||
            $state['version']!==self::VERSION || !is_bool($state['can_restore']) ||
            (!$state['can_restore'] && $state['previous']!==null)) {
            throw new \DomainException('Stored menu settings are invalid.');
        }
        foreach (['draft','published','previous'] as $slot) {
            if ($state[$slot]!==null) $state[$slot] = self::rows($state[$slot]);
        }
        return $state;
    }

    public static function visible(array $rows,array $catalogue): array {
        $items = [];
        foreach ($rows as $row) {
            $target = $catalogue[$row['key']] ?? null;
            if (!$row['visible'] || $target===null) continue;
            if ($row['label']==='') $row['label']=$target['label'];
            $items[] = $row + ['url'=>$target['url']];
        }
        return $items;
    }

    public static function transition(array $record,string $action,?array $input,array $catalogue): array {
        $state = self::state($record);
        switch ($action) {
            case 'save_draft':
                $rows = self::rows($input);
                $existing = array_column($state['draft'] ?? $state['published'] ?? [],'key');
                foreach ($rows as $row) {
                    if (!isset($catalogue[$row['key']]) && !in_array($row['key'],$existing,true)) {
                        throw new \DomainException('Choose a currently available destination.');
                    }
                }
                $state['draft']=$rows;
                break;
            case 'publish':
                if ($state['draft']===null) throw new \DomainException('Save a menu draft first.');
                $visible = array_filter($state['draft'],static fn($item)=>$item['visible']);
                if (!$visible) throw new \DomainException('Show at least one menu link.');
                if (count(self::visible($state['draft'],$catalogue))!==count($visible)) {
                    throw new \DomainException('Hide or remove unavailable links before publishing.');
                }
                $state['previous']=$state['published'];
                $state['published']=$state['draft'];
                $state['draft']=null;
                $state['can_restore']=true;
                break;
            case 'restore':
                if (!$state['can_restore']) throw new \DomainException('No previous menu to restore.');
                [$state['published'],$state['previous']]=[$state['previous'],$state['published']];
                $state['draft']=null;
                break;
            case 'discard':
                if ($state['draft']===null) throw new \DomainException('There is no menu draft to discard.');
                $state['draft']=null;
                break;
            default: throw new \InvalidArgumentException('Invalid menu action.');
        }
        return $state;
    }

    private function ownerCatalogue(array $record): array {
        return self::catalogue(SiteProfileService::resolve($record),$this->settings->strictModules(),
            SiteProfileService::referenceEnabled(),$this->pages->listing(true),$this->team->all()!==[]);
    }

    public function editor(): array {
        $record = $this->settings->appearanceRecord();
        $state = self::state($record);
        $catalogue = $this->ownerCatalogue($record);
        $current = $state['published'] ?? self::defaults($catalogue);
        return ['revision'=>ResourceService::revision($record),'state'=>$state,'catalogue'=>$catalogue,
            'items'=>$state['draft'] ?? $current,'live'=>self::visible($current,$catalogue),
            'preview'=>$state['draft']===null ? null : self::visible($state['draft'],$catalogue)];
    }

    public function save(string $action,string $revision,?array $input): void {
        $record = $this->settings->appearanceForRevision($revision);
        $catalogue = in_array($action,['publish','save_draft'],true) ? $this->ownerCatalogue($record) : [];
        $this->settings->saveNavigationState(self::transition($record,$action,$input,$catalogue),$revision);
    }

    /** The public projection ignores draft and history, including broken private snapshots. */
    public function published(array $profile,array $modules): array {
        try {
            $record=$this->settings->strictPublic();
            $rows=null;
            if (array_key_exists('site_navigation',$record)) {
                $state=$record['site_navigation'];
                if (($record['id']??'')!==SettingsService::SETTINGS_ID || !is_array($state) ||
                    ($state['version']??null)!==self::VERSION || !array_key_exists('published',$state)) {
                    throw new \DomainException('Invalid menu publication.');
                }
                if ($state['published']!==null) $rows=self::rows($state['published']);
            }
            $pages=[]; $team=false; $unavailable=false;
            $keys=array_column(array_filter($rows??[],static fn($row)=>$row['visible']),'key');
            // A stock menu requires no additional remote reads.
            if (array_filter($keys,static fn($key)=>str_starts_with($key,'page:'))) {
                try { $pages=$this->pages->listing(true); } catch (\Throwable) { $unavailable=true; }
            }
            if (in_array('team',$keys,true)) {
                try { $team=$this->team->all()!==[]; } catch (\Throwable) { $unavailable=true; }
            }
            $catalogue=self::catalogue($profile,$modules,SiteProfileService::referenceEnabled(),$pages,$team);
            return ['items'=>self::visible($rows ?? self::defaults($catalogue),$catalogue),'unavailable'=>$unavailable];
        } catch (\Throwable $error) {
            error_log('Public menu unavailable: '.get_class($error));
            return ['items'=>[],'unavailable'=>true];
        }
    }
}
