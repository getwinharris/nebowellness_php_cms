<?php
namespace App\Services;

/**
 * What the admin agent is allowed to look up, and how.
 *
 * Until now the agent was handed one pre-computed statistics blob and nothing else. It
 * could answer "how many orders" because that number happened to be in the blob, and
 * could not answer "where is order 9426" at all — the data existed, but there was no
 * way for the model to ask for it. Making the blob bigger does not fix that: it costs
 * tokens on every message, goes stale the moment it is built, and still only answers
 * the questions somebody thought of in advance.
 *
 * Tools invert it. The model is told what it may ask for, and asks when it needs to.
 *
 * Every tool here is read-only. An agent that can change the shop on its own would be
 * one prompt away from hiding a product or cancelling an order, and the reply that
 * follows would be the owner's first notice. Writes stay with AgentDraftService, which
 * fills in a form the owner reads and saves.
 *
 * Customer email addresses may be supplied as a search filter, but are not included
 * in tool results returned to the model.
 */
final class AgentToolRegistry implements ModelToolSet
{
    public const THERAPY_SUMMARY_PROMPT = 'Summarise therapy session requests in the last 30 days';
    public const APPOINTMENTS_PROMPT = 'Summarise historical appointments';
    public const SUPPORT_INBOX_PROMPT = 'How many support enquiries are open?';

    private array $modules;
    private NativeAbilityRegistry $nativeAbilities;
    private array $modelResults = [];

    public function beginInferenceAttempt(): void { $this->modelResults=[]; }
    /** Request-local, bounded actual tool results; never persisted in trace metadata. */
    public function modelResults(): array { return $this->modelResults; }
    /** Project fresh observed evidence only; no raw result or generated HTML is exposed. */
    public function observedUi(string $traceId): ?array {
        return (new A2uiCatalogService($this->nativeAbilities))->observedSurface($this->modelResults,$traceId);
    }


    /**
     * Known live-fact questions need the appropriate observed evidence, not a dummy
     * tool. This is an acceptance guard only: the model still chooses its functions
     * and writes the reply. It is not a deterministic question/answer router.
     */
    public function requiredEvidence(string $question): array {
        $groups=[];
        // A general writing request is not a clinic lookup. Explicit current
        // records in that request still require the corresponding evidence.
        $generalWriting=preg_match('/^\s*(?:please\s+)?(?:draft|write|rewrite|edit|translate|brainstorm|explain)\b/i',$question)
            && !preg_match('/\b(?:published|our|nebo|this clinic|current clinic|actual|today|this (?:week|month))\b/i',$question);
        if ($generalWriting) return [];
        if (self::identityQuestion($question)) $groups[]=['published_site_identity'];
        $programmeForm=preg_match('/\b(?:program(?:me)?s?|campaigns?|services?)\b/i',$question)
            && preg_match('/\b(?:forms?|required fields?|enquiry link|inquiry link)\b/i',$question);
        if ($programmeForm) $groups[]=['published_programme_form'];
        if (ConsultationFeeService::isFeeQuestion($question)) $groups[]=['published_consultation_fees'];
        if (preg_match('/\b(qualifications?|credentials?|specialit\w*)\b/i',$question) || (!$programmeForm && preg_match('/\bregistration\b/i',$question))) $groups[]=['published_practitioners','search_clinic_knowledge'];
        $programmeList = preg_match('/\bprogram(?:me)?s?\b/i',$question)
            && preg_match('/\b(?:list|titles?|names?|explore|do you offer|can i join|show me)\b/i',$question);
        if ((!$programmeForm && $programmeList) || (preg_match('/\b(programmes?|programs?|fertility|gut|metabolic|maternal|lifestyle)\b/i',$question)
            && preg_match($programmeForm ? '/\b(duration|how long)\b/i' : '/\b(available|published|which|duration|how long|current|offered)\b/i',$question))) {
            $groups[]=['published_programmes','published_programme_detail','search_clinic_knowledge','clinic_context'];
        }
        if ($this->scope==='admin') {
            $metric=preg_match('/\b(how many|count|open|status|summary|summari[sz]e|total|current|recent|best|sold|last|this week|this month)\b/i',$question);
            $therapy=preg_match('/\b(therapy|sessions?)\b/i',$question);
            if ($metric && (preg_match('/\b(support|tickets?)\b/i',$question) || (!$therapy && preg_match('/\benquir(?:y|ies)\b/i',$question)))) $groups[]=['support_enquiries'];
            if (preg_match('/\b(historical appointments?)\b/i',$question)) $groups[]=['appointment_summary'];
            if ($therapy && ($metric || preg_match('/\brequests?\b/i',$question))) $groups[]=['therapy_enquiry_summary'];
            if ($metric && preg_match('/\bcustomers?\b/i',$question)) $groups[]=['owner_dashboard_summary'];
            // Retail retirement must not remove the general owner reporting gate.
            if (preg_match('/\b(operations|operational|dashboard|reports?|analytics)\b/i',$question)
                && ($metric || preg_match('/\b(reports?|analytics)\b/i',$question))) {
                $groups[]=['owner_dashboard_summary','support_enquiries','therapy_enquiry_summary','appointment_summary'];
            }
        }
        if (preg_match('/\b(articles?|blogs?|posts?)\b/i',$question) && preg_match('/\b(published|current|available|find|search|list|read|latest)\b/i',$question)) $groups[]=['search_articles','search_clinic_knowledge','clinic_context'];
        return $groups;
    }

    /** Public-fact acceptance categories, not a deterministic tool router. */
    public static function identityIntents(string $question): array {
        $business='(?:public|clinic|business|site|website|office|company|organization|organisation)(?:[’\x27]s)?';
        $field='(?:contact|identity|location|address|name|e-?mail|telephone|phone|whatsapp|hours|opening)';
        $explicit=preg_match('/\b'.$business.'\s+'.$field.'\b/i',$question)===1;
        // Never reinterpret a private actor's personal contact as the public site.
        if (preg_match('/\b(?:my|customer(?:s|[’\x27]s)?|patient(?:s|[’\x27]s)?|staff|employee|admin|owner|login|password|credential|smtp|account)\b/i',$question)&&!$explicit) return [];
        $owner='(?:'.$business.'|your|our)';
        $intents=[];
        if (preg_match('/\b(?:'.$owner.'\s+e-?mail(?: address)?|e-?mail address|contact e-?mail|how (?:can|do|should) (?:i|we) e-?mail (?:you|the clinic|your clinic|our clinic))\b/i',$question)) $intents[]='email';
        if (preg_match('/\b(?:'.$owner.'\s+(?:phone|telephone)(?: number)?|phone number|telephone number|contact phone|contact number|how (?:can|do|should) (?:i|we) call (?:you|the clinic|your clinic|our clinic))\b/i',$question)) $intents[]='phone';
        if (preg_match('/\b(?:'.$owner.'\s+whatsapp(?: number)?|whatsapp number|how (?:can|do|should) (?:i|we) (?:contact|reach|message) (?:you|the clinic) (?:on|via) whatsapp)\b/i',$question)) $intents[]='whatsapp';
        if (preg_match('/\b(?:'.$owner.'\s+(?:contact(?: details| information)?|identity|location|address|hours)|'.$business.'\s+name|our name|opening hours|business hours|working hours|opening times?|contact details|contact information|where (?:are you|is (?:the|your|our) (?:clinic|business|office)) located|where (?:is|are) (?:the|your|our) (?:clinic|business|office)|how (?:can|do|should) (?:i|we) (?:contact|reach) (?:you|the clinic|your clinic|our clinic)|when (?:are you|is the clinic) open|when do you (?:open|close))\b/i',$question)) $intents[]='identity';
        return $intents;
    }

    public static function identityQuestion(string $question): bool {
        return self::identityIntents($question)!==[];
    }

    /** Verify concrete contact claims from the observed current identity. */
    public static function matchesIdentityFacts(string $question,string $answer,array $identity): bool {
        $intents=self::identityIntents($question);
        if ($intents===[]) return true;
        if ($identity===[]) return false;
        $email=$identity['public_email']??'';
        preg_match_all('/[A-Z0-9.!#$%&\x27*+\/=?^_\x60{|}~-]+@[A-Z0-9.-]+\.[A-Z]{2,63}/i',$answer,$emails);
        foreach ($emails[0] as $mentioned) if ($email===''||strcasecmp($mentioned,$email)!==0) return false;
        if ($email!==''&&in_array('email',$intents,true)&&$emails[0]===[]) return false;
        $phones=$identity['phones']??[];$whatsapp=$identity['whatsapp']??[];
        $numberQuestion=in_array('phone',$intents,true)||in_array('whatsapp',$intents,true);
        // For explicit number requests, detect full-length digits even without a
        // plus sign. Require the actual international value, not a guessed local
        // number. Other identity answers only check explicit international claims.
        $pattern=$numberQuestion?'/(?<![0-9])[0-9](?:[ ()-]*[0-9]){7,14}(?![0-9])/':'/(?<![0-9])\+[1-9](?:[ ()-]*[0-9]){7,14}(?![0-9])/';
        preg_match_all($pattern,$answer,$numbers);
        $actual=array_map(static fn(string $value):string=>'+'.preg_replace('/[^0-9]/','',$value),$numbers[0]);
        foreach ($actual as $number) if (!in_array($number,array_merge($phones,$whatsapp),true)) return false;
        if ($whatsapp!==[]&&in_array('whatsapp',$intents,true)&&!array_intersect($whatsapp,$actual)) return false;
        if ($phones!==[]&&in_array('phone',$intents,true)&&!array_intersect($phones,$actual)) return false;
        return true;
    }

    public function acceptsEvidence(string $question,string $answer,AgentRunTrace $trace): bool {
        if (!$trace->hasCompletedInference()) return false;
        $required=$this->requiredEvidence($question);
        foreach ($required as $group) {
            // An empty search cannot substantiate a claim about a published record.
            if (empty($this->modelResults['search_clinic_knowledge']['matches'])) {
                $group = array_diff($group, ['search_clinic_knowledge']);
            }
            if (!$trace->usedNativeTool($group)) return false;
        }
        if ($trace->usedNativeTool(['published_programme_form'])) {
            // The invitation must point to the one observed destination. A
            // correct URL does not authorize any other claim or transaction.
            foreach ($required as $group) if ($group!==['published_programme_form']) return false;
            $url=$this->modelResults['published_programme_form']['url']??'';
            if (!in_array($url,$trace->sources(),true)) return false;
            if (preg_match_all('~[^\s(\[<>]*/[^\s)\]<>]*~u',$answer,$links)!==1
                || rtrim(ltrim($links[0][0],'*`'),'.,!?*`')!==$url) return false;
            if ($url==='/book') {
                // Only a navigation invitation, never a confirmation, price or request for data.
                if (trim($answer) === $url) return true;
                return (bool)preg_match('~^(?:please )?(?:(?:open|visit|go to|use)(?: (?:the |our )?(?:booking page|consultation calendar))?|book a consultation)(?: at| here)?[.:]? /book[.!]?$~iD',trim($answer));
            }
            $intro=str_replace($url,'',$answer);
            // Only display a short, read-only invitation. Reject rather than
            // rewrite claims, private data requests and transaction instructions.
            if (mb_strlen($intro)>240 || preg_match('~[\p{N}\p{Sc}@<>]|\b(?:book\w*|reserv\w*|appoint\w*|schedul\w*|confirm\w*|approv\w*|paid|pay\w*|charg\w*|pric\w*|cost\w*|free|fees?|INR|USD|receiv\w*|submitted|sent|complet(?:ed|ion)|success\w*|register\w*|requir\w*|fields?|names?|phone|address|email|personal|details?|passwords?|OTP|codes?|verif\w*|pin|chat|here in|message me|share|upload)\b~iu',$intro)) return false;
        } elseif (str_contains($answer,'#campaign-enquiry')) return false;
        if ($trace->hasNativeToolAnswer()) return self::matchesIdentityFacts($question,$answer,$this->modelResults['published_site_identity']??[]);
        // A direct answer is not evidence of current records. In addition to the
        // known requests above, reject concrete clinic claims or dynamic record links
        // that the model attempts to invent without any lookup.
        if (preg_match('~(?:₹|\b(?:INR|USD|EUR|GBP)\s*\d|/(?:campaigns|product|blog)/[a-z0-9-]+|\b(?:registration number|registered under|we (?:offer|charge|have)|Nebo (?:offers|charges|has)|the clinic (?:offers|charges|has))\b)~iu',$answer)) return false;
        return true;
    }


    /** Only called after the final provider reply passed verification. */
    public function replyMetadata(AgentRunTrace $trace): array {
        if (!$trace->hasNativeToolAnswer()) return ['response_mode'=>'model_direct','sources'=>[]];
        if ($trace->usedNativeTool(['published_programme_form'])) {
            return ['response_mode'=>'model_with_retrieval','sources'=>[$this->modelResults['published_programme_form']['url']]];
        }
        return ['response_mode'=>'model_with_retrieval','sources'=>$trace->sources()];
    }

    public function __construct(
        private DatabaseService $store = new DatabaseService(),
        ?array $modules = null,
        private string $scope = 'admin',
        private ?\Closure $contextLoader = null,
        private string $question = ''
    ) {
        if (!in_array($scope,['support','admin'],true)) throw new \InvalidArgumentException('Invalid agent scope.');
        $this->modules = $modules ?? (new SettingsService($this->store))->strictModules();
        $this->nativeAbilities=new NativeAbilityRegistry($this->store,$this->scope,$this->modules,$this->contextLoader);
    }

    /**
     * Tool declarations in the JSON Schema shape the provider expects.
     *
     * @return array<int,array<string,mixed>>
     */
    public function declarations(): array
    {
        $tools=$this->nativeAbilities->declarations();
        // A bounded role/module catalogue is small enough to expose eagerly; rank
        // relevant schemas first without making a keyword a permission decision.
        if ($this->question!=='') {
            $query=mb_strtolower($this->question);
            $words=array_filter(preg_split('/[^\p{L}\p{M}\p{N}]+/u',$query)?:[],static fn(string $w):bool=>mb_strlen($w)>=4 && !in_array($w,['what','which','about','please','could','would','have','your','with'],true));
            $score=static function(array $tool)use($words):int {
                $name=str_replace('_',' ',mb_strtolower($tool['name'])); $description=mb_strtolower($tool['description']); $score=0;
                foreach (array_unique($words) as $word) $score+=(str_contains($name,$word)?4:0)+(str_contains($description,$word)?1:0);
                return $score;
            };
            usort($tools,static fn(array $a,array $b):int=>($score($b)<=>$score($a))?:strcmp($a['name'],$b['name']));
        }
        return $tools;
    }

    public function instructions(string $question): string {
        $policy=require app_path('config/agent-instructions.php');
        $lines=array_merge($policy['shared'],$policy[$this->scope]);
        foreach ($policy['topics'] as $topic) if ((!isset($topic['scope'])||$topic['scope']===$this->scope)&&preg_match($topic['pattern'],$question)) $lines[]=$topic['instruction'];
        return implode("\n",$lines);
    }

    /** Gemini generateContent REST schema, not OpenAI's strict JSON schema. */
    public function googleDeclarations(): array {
        return array_map(static function(array $tool): array {
            $params=$tool['parameters']??[];
            $properties=$params['properties']??[];
            if (!$properties) {
                // A parameterless function does not need an empty object schema.
                unset($tool['parameters']);
                return $tool;
            }
            foreach ($properties as &$property) $property['type']=strtoupper($property['type']);
            unset($property);
            $tool['parameters']=['type'=>'OBJECT','properties'=>(object)$properties];
            if (!empty($params['required'])) $tool['parameters']['required']=array_values($params['required']);
            return $tool;
        },$this->declarations());
    }

    public function completionDeclarations(): array {
        return array_map(static function(array $tool): array {
            $params=$tool['parameters'];
            $props=$params['properties']??[];
            $required=$params['required']??[];
            foreach ($props as $key=>&$property) {
                if (!in_array($key,$required,true)) $property['type']=[$property['type'],'null'];
            }
            unset($property);
            $params['properties']=(object)$props;
            $params['required']=array_keys($props);
            $params['additionalProperties']=false;
            $tool['parameters']=$params;
            return ['type'=>'function','function'=>$tool+['strict'=>true]];
        },$this->declarations());
    }

    /** Match the server allowlist and validate values before dispatching any call. */
    public function validateArguments(string $name,array $args): ?array {
        return $this->nativeAbilities->validateArguments($name,$args);
    }

    /** Bound tool output without converting truncation into a false empty result. */
    public function executeModelCall(string $name,array $args,?AgentRunTrace $trace,string $callId=''): array {
        $started=microtime(true);
        $result=$this->run($name,$args);
        $encoded=json_encode($result,JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded)||strlen($encoded)>48000) $result=['error'=>'Result exceeds the tool budget. Narrow the lookup.'];
        $trace?->tool($this->has($name)?$name:'rejected',isset($result['error'])?'error':'ok',$started,'model',$callId);
        // Keep the last matching passage for this attempt. The model still
        // receives the actual (possibly empty) result for every search.
        $emptyFollowUp = $name === 'search_clinic_knowledge' && empty($result['matches'])
            && !empty($this->modelResults[$name]['matches']);
        if (!isset($result['error']) && !$emptyFollowUp) $this->modelResults[$name]=$result;
        if (!isset($result['error']) && $trace!==null) {
            if ($name==='published_site_identity') $trace->source(SiteProfileService::IDENTITY_SOURCE);
            if ($name==='published_consultation_fees' && !empty($result['fees'])) $trace->source(ConsultationFeeService::SOURCE);
            if ($name==='published_practitioners' && !empty($result['practitioners'])) $trace->source('/#team');
            if (in_array($name,['published_programme_detail','published_programme_form'],true)) $trace->source((string)($result['url']??''));
            if ($name==='published_programmes') foreach ($result['programmes']??[] as $item) $trace->source((string)($item['url']??''));
            if ($name==='search_clinic_knowledge') foreach ($result['matches']??[] as $item) $trace->source((string)($item['url']??''));
            if ($name==='search_articles') foreach ($result['articles']??[] as $item) $trace->source((string)($item['path']??''));
            if ($this->scope==='admin') {
                $path=match($name) {
                    'support_enquiries'=>'/admin/support-tickets',
                    'therapy_enquiry_summary'=>'/admin/contact-submissions',
                    'owner_dashboard_summary'=>'/admin',
                    'campaign_pages'=>'/admin/campaigns',
                    default=>'',
                };
                if ($path!=='') $trace->source($path);
            }
        }
        return $result;
    }

    public function has(string $name): bool
    {
        foreach ($this->declarations() as $tool) {
            if ($tool['name'] === $name) return true;
        }
        return false;
    }

    /**
     * Runs a tool and returns a plain array for the model.
     *
     * A failure comes back as an `error` key rather than an exception: the model should
     * be told "no such order" and given the chance to say so, not have the whole
     * conversation collapse into a 500.
     */
    public function run(string $name, array $args): array
    {
        return $this->nativeAbilities->invoke($name,$args);
    }

    public function retrieve(string $name, array $args, AgentRunTrace $trace): array {
        $started=microtime(true);
        $result=$this->run($name,$args);
        $trace->tool($name,isset($result['error'])?'error':'ok',$started);
        return $result;
    }

}
