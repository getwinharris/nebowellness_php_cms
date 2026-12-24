<?php
namespace App\Services;

/** Per-chat failure streaks, with a shared pause for each rate-limited model. */
final class AiModelRouter
{
    public const PRIMARY = 'gemma-4-31b-it';
    public const FALLBACK = 'gemma-4-26b-a4b-it';
    public const OPENROUTER = 'openrouter/free';
    private const FIELDS = [self::PRIMARY=>'primary', self::FALLBACK=>'fallback', self::OPENROUTER=>'openrouter'];
    private array $models = [self::PRIMARY,self::FALLBACK];
    private int $limit = 3;
    private string $fingerprint = '';

    public function __construct(
        private DatabaseService $store = new DatabaseService(),
        private string $scope = 'admin'
    ) {}

    public static function models(array $config): array
    {
        $models=[self::PRIMARY];
        if (($config['rotation'] ?? 'gemma') !== 'off') $models[]=self::FALLBACK;
        if (($config['rotation'] ?? '') === 'extended' && !empty($config['openRouterReady'])) $models[]=self::OPENROUTER;
        return $models;
    }

    /** Initialize old installations lazily. Changing the policy never erases an active cooldown. */
    public function prepare(array $config, string $fingerprint): void
    {
        $this->models=self::models($config);
        $this->limit=$config['failureLimit'] ?? 3;
        $this->fingerprint=$fingerprint;
        $state=$this->state();
        if (hash_equals((string)($state['config_fingerprint'] ?? ''),$fingerprint)) return;
        try {
            $this->store->upsertIfRevision('ai_model_state',self::initialState($this->stateId(),$fingerprint),
                $state ? ResourceService::revision($state) : 'absent');
        } catch (\DomainException $e) {
            if (($this->state()['config_fingerprint']??'')!==$fingerprint) throw $e;
        }
    }

    /** Prefer the active model, then the other Google route, then the optional third provider. */
    public function available(array $attempted=[]): array
    {
        $state=$this->state();
        $peer=$this->store->find('ai_model_state', 'google-gemma-'.($this->scope==='admin'?'support':'admin')) ?? [];
        return self::eligible($this->models,$state,$peer,$attempted,time());
    }

    private static function eligible(array $models,array $state,array $peer,array $attempted,int $now): array
    {
        $active=$state['active_model'] ?? self::PRIMARY;
        $order=$models;
        if (in_array($active,$order,true)) array_unshift($order,$active);
        $eligible=[];
        foreach (array_unique($order) as $model) {
            $until=self::FIELDS[$model].'_cooldown_until';
            if (!in_array($model,$attempted,true) && max((int)($state[$until]??0),(int)($peer[$until]??0)) <= $now) {
                $eligible[]=$model;
            }
        }
        return $eligible;
    }

    /** Purely observational. Loading Integrations never resets either agent's state. */
    public static function overview(array $config): array
    {
        if (($config['provider']??'')!=='google' || ($config['model']??'')!==self::PRIMARY) return [];
        $models=self::models($config);
        $now=time();
        $result=['agents'=>[], 'pauses'=>[]];
        $db=new DatabaseService();
        $admin=$db->find('ai_model_state','google-gemma-admin') ?? [];
        $support=$db->find('ai_model_state','google-gemma-support') ?? [];
        foreach (['Enterprise'=>[$admin,$support], 'Support'=>[$support,$admin]] as $name=>[$state,$peer]) {
            $next=self::eligible($models,$state,$peer,[],$now)[0] ?? null;
            $count=$next===null ? 0 : (int)($state[self::FIELDS[$next].'_failures']??0);
            $result['agents'][$name]=['next'=>$next,'failures'=>$count];
        }
        foreach ($models as $model) {
            $key=self::FIELDS[$model].'_cooldown_until';
            $until=max((int)($admin[$key]??0),(int)($support[$key]??0));
            if ($until>$now) $result['pauses'][$model]=$until;
        }
        return $result;
    }

    /** One event per completed model exchange, independent of tool and HTTP round count. */
    public function record(string $model, bool $success, int $pauseUntil=0): string
    {
        for ($attempt=0; $attempt<3; $attempt++) {
            $current=$this->state();
            if (($current['config_fingerprint']??'') !== $this->fingerprint) return $model;
            $effective=$this->available()[0]??null;
            $next=self::transition($current,$model,$success,$this->limit,$this->models,$pauseUntil,$effective);
            if ($next===$current) return $effective??$model;
            $next['updated_at']=date('c');
            try {
                $this->store->upsertIfRevision('ai_model_state',$next,ResourceService::revision($current));
                return $next['active_model']===($current['active_model']??null)
                    ? ($effective??$model) : (string)$next['active_model'];
            } catch (\DomainException) {
                // Re-read on a concurrent completion and preserve the longer pause.
            }
        }
        throw new \RuntimeException('Concurrent routing updates did not settle.');
    }

    private function state(): array
    {
        return $this->store->find('ai_model_state',$this->stateId()) ?? [];
    }

    private function stateId(): string
    {
        return 'google-gemma-' . (preg_replace('/[^a-z0-9_-]+/i', '-', $this->scope) ?: 'admin');
    }

    public static function initialState(string $id, string $fingerprint): array
    {
        return ['id'=>$id, 'active_model'=>self::PRIMARY, 'primary_failures'=>0, 'fallback_failures'=>0,
            'openrouter_failures'=>0, 'primary_cooldown_until'=>0, 'fallback_cooldown_until'=>0,
            'openrouter_cooldown_until'=>0, 'config_fingerprint'=>$fingerprint, 'updated_at'=>date('c')];
    }

    public static function transition(array $state, string $model, bool $success, int $limit=3,
        array $models=[self::PRIMARY,self::FALLBACK], int $pauseUntil=0, ?string $effective=null): array
    {
        if (!in_array($model,$models,true)) return $state;
        $active=$state['active_model']??self::PRIMARY;
        if (!in_array($active,$models,true)) $active=self::PRIMARY;
        $state['active_model']=$active;
        $field=self::FIELDS[$model];
        if ($pauseUntil>0) {
            $until=$field.'_cooldown_until';
            $state[$until]=max($pauseUntil,(int)($state[$until]??0));
            $state[$field.'_failures']=0;
            // A quota pause is temporary. Eligibility skips this model for both chats
            // until expiry, then restores the preference without another failure.
            return $state;
        }
        // A late result or a one-off rescue must not undo another request's switch.
        if (($effective??$active)!==$model) return $state;
        $counter=$field.'_failures';
        if ($success) {
            $state[$counter]=0;
        } elseif ((int)($state[$counter]??0)+1 >= $limit) {
            $state[$counter]=0;
            $state['active_model']=$models[(array_search($model,$models,true)+1)%count($models)];
        } else {
            $state[$counter]=(int)($state[$counter]??0)+1;
        }
        return $state;
    }
}
