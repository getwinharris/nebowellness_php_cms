<?php
namespace App\Services;

final class SupportBotService {
    public const PROGRAMS_PROMPT = 'What services and programs are available?';
    public const CONSULTATION_PROMPT = 'How do I request a consultation?';

    public function __construct(
        private SecretService $secrets = new SecretService(),
        private DatabaseService $store = new DatabaseService(),
        private AgentContextService $agentContext = new AgentContextService(),
        private ?AgentRunTrace $trace = null
    ) {}

    public function answer(string $message, ?array $user, string $previous = ''): array {
        $startedAt = microtime(true);
        $this->trace ??= new AgentRunTrace();
        $message = trim($message);
        if ($message === '') throw new \InvalidArgumentException('Message is required.');

        // The same signed-in email may send and track a ticket in any role.
        // Only AgentContextService grants customer-specific service navigation.
        $signedIn=filter_var($user['email']??'',FILTER_VALIDATE_EMAIL)!==false;
        $ticketRequest=$this->ticketRequest($message);
        $private=$ticketRequest!==null || $this->isPrivateAccountQuestion($message);
        $context=['signed_in'=>$signedIn, 'ticket_panel'=>$ticketRequest!==null && $signedIn];
        // References and private support records never go to the provider. Do not
        // replay previous turns into account lookups or remember their panels.
        $question=preg_replace('/\b[a-f0-9]{16,32}\b/i','[private reference]',\App\Services\AgentSessionService::redact($message))??'';
        $tools=new AgentToolRegistry($this->store,scope:'support',contextLoader:fn()=> $this->toolContext($user,$message),question:$question);
        $candidate=$this->modelReply($question,$context,$private?'':$previous,$tools);
        if ($candidate===null || $candidate==='' || !$this->trace->hasCompletedInference()) {
            return $this->unavailable($message,$startedAt,($this->trace->failureSummary() ?: 'No verified response').'. Retry or contact the team.');
        }

        // Only the original explicit command can authorize a local action.
        // Neither generated text nor a tool argument chooses an account or opens a URL.
        $observed=$tools->modelResults()['clinic_context']??[];
        $destination=$this->destination($message,$observed);
        if ($destination===null && preg_match('/^(?:please )?(?:open|go to|take me to|navigate to)\s+/i',$message)) {
            $pages=$tools->retrieve('clinic_context',[],$this->trace);
            if (!isset($pages['error'])) $destination=$this->destination($message,$pages);
        }
        $extra=[];
        if ($ticketRequest!==null && $signedIn) {
            $extra['tickets']=$this->ticketPanel($ticketRequest,$user['email']);
            $this->trace->tool('track_support_ticket','ok',$startedAt);
        }
        $result=$this->finishReply($candidate,'model',$startedAt,$observed)+$extra;
        $result=array_replace($result,$tools->replyMetadata($this->trace));
        $result['answer_model']=$this->trace->answerModel();
        if ($result['response_mode']==='model_with_retrieval' && ($ui=$tools->observedUi($this->trace->id))!==null) $result['a2ui']=$ui;
        if ($private && !$signedIn) {
            $result['actions']=[['type'=>'navigate','label'=>'Sign in','path'=>'/login']];
        } elseif ($destination!==null) {
            $result['open']=$destination['path'];
            $result['actions']=[['type'=>'navigate','label'=>$destination['label'],'path'=>$destination['path']]];
        } elseif (self::requestsHandoff($message)) {
            $result['actions']=[['type'=>'navigate','label'=>'Contact our team','path'=>'/contact']];
            $handoff=(new ClinicContactService())->handoff($message);
            if ($handoff) $result['actions'][]=$handoff;
        }
        if ($private || self::requestsHandoff($message) || preg_match('/\b(?:cart|checkout)\b/i',$message)) $result['memory']='none';
        return $result;
    }

    /** Shared by both chat surfaces. Never publish or count a rejected model answer. */
    public static function verifiedReply(string $question, string $answer, AgentToolRegistry $tools, AgentRunTrace $trace): ?string {
        $cleaner = new AiReplyCleaner();
        $candidate = $cleaner->clean($answer, '');
        $reason = match (true) {
            AiClient::isError($candidate) || !$cleaner->usableAnswer($candidate, $question) => 'unusable_answer',
            !$tools->acceptsEvidence($question, $candidate, $trace) => 'evidence_rejected',
            !self::matchesRetrievedFacts($question, $candidate, $tools->modelResults()) => 'fact_mismatch',
            default => null,
        };
        if ($reason === null) return $candidate;
        $trace->markProviderResponseUnusable($reason);
        return null;
    }

    public static function matchesRetrievedFacts(string $question,string $answer,array $evidence): bool {
        $lower=mb_strtolower($question);
        foreach ($evidence['published_practitioners']['practitioners']??[] as $row) {
            $name=trim((string)preg_replace('/^dr\.?\s+/i','',(string)($row['name']??'')));
            if ($name==='' || !str_contains($lower,mb_strtolower($name))) continue;
            if (preg_match('/\b(registration|reg\s*(?:no|number))\b/i',$question) && !empty($row['registration_number'])
                && !preg_match('/(?<![a-z0-9])'.preg_quote((string)$row['registration_number'],'/').'(?![a-z0-9])/i',$answer)) return false;
            if (preg_match('/\b(qualification|qualifications|credentials?)\b/i',$question) && !empty($row['credentials'])
                && !str_contains(mb_strtolower($answer),mb_strtolower((string)$row['credentials']))) return false;
        }
        $detail=$evidence['published_programme_detail']??[];
        if (preg_match('/\b(duration|how long)\b/i',$question) && !empty($detail['duration']) && !str_contains(mb_strtolower($answer),mb_strtolower((string)$detail['duration']))) return false;
        return ConsultationFeeService::matchesNamedPrice($question,$answer,$evidence['published_consultation_fees']??[],$detail);
    }

    private function unavailable(string $message,float $startedAt,string $error): array {
        (new AuditLogService($this->store))->agentRun('support','error',$startedAt,$this->trace);
        $actions=[['type'=>'navigate','label'=>'Contact our team','path'=>'/contact']];
        $handoff=(new ClinicContactService())->handoff($message);
        if ($handoff) $actions[]=$handoff;
        return ['error'=>$error,'memory'=>'none','response_mode'=>'unavailable','actions'=>$actions];
    }

    private function finishReply(string $reply, string $outcome, float $started, array $context = []): array {
        (new AuditLogService($this->store))->agentRun('support', $outcome, $started, $this->trace);
        $allowed = array_column($this->destinations($context), 'path');
        $actions = array_values(array_filter($this->extractActions($reply), static fn(array $action): bool => in_array($action['path'], $allowed, true)));
        return ['reply' => $reply, 'ticket_id' => null, 'memory' => 'session', 'actions' => $actions, 'response_mode'=>$outcome];
    }

    private static function requestsHandoff(string $message): bool {
        return (bool)preg_match('/^(?:human|whatsapp(?: support)?|contact support|(?:talk|speak) to (?:a (?:person|human)|the (?:clinic|team)|support))(?: (?:about|for) (?:fees?|payments?|a consultation|an appointment|programmes?|programs?|services?))?[?.!]*$/iD', $message);
    }

    /** Empty string selects the list. A reference selects one record. */
    private function ticketRequest(string $message): ?string {
        if (preg_match('/^(?:show |list )?(?:my )?(?:support )?tickets[?.!]*$/iD',$message)) return '';
        return preg_match('/^(?:track|check|status of) (?:support )?ticket\s+([a-f0-9]{16}(?:[a-f0-9]{16})?)[?.!]*$/iD',$message,$match)
            ? strtolower($match[1]) : null;
    }

    /** Private UI data only. No customer message, contact details or staff notes. */
    private function ticketPanel(string $reference,string $email): array {
        $tickets=new SupportTicketService($this->store);
        if ($reference!=='') {
            $row=$tickets->track($email,$reference);
            return $row===null ? [] : [$row];
        }
        $rows=$tickets->forUser($email);
        usort($rows,static fn(array $a,array $b):int=>strcmp((string)($b['created_at']??''),(string)($a['created_at']??'')));
        return array_map(static fn(array $row):array=>['id'=>$row['id'],'status'=>$row['status']??'open'],array_slice($rows,0,5));
    }

    private function destination(string $message, array $context): ?array {
        if (!preg_match('/^(?:please )?(?:open|go to|take me to|navigate to)\s+(?:the\s+)?(.+?)\s*[?.!]*$/i', $message, $match)) return null;
        $target = mb_strtolower(trim($match[1]));
        return $this->destinations($context)[$target] ?? null;
    }

    private function destinations(array $context): array {
        $pages = [
            'home' => ['path' => '/', 'label' => 'Home'],
            'team' => ['path' => '/#team', 'label' => 'Meet the team'],
            'about' => ['path' => '/about', 'label' => 'About us'],
            'sign in' => ['path' => '/login', 'label' => 'Sign in'],
            'contact' => ['path' => '/contact', 'label' => 'Contact our team'],
            'support' => ['path' => '/support', 'label' => 'Support'],
        ];
        if (SiteProfileService::referenceEnabled()) $pages['about nebo'] = $pages['about'];
        if (isset($context['site']['pages']['campaigns'])) $pages['programs'] = ['path'=>'/#programs','label'=>'Programs'];
        foreach ($context['site']['pages'] ?? [] as $name => $path) {
            $pages[$name] ??= ['path' => $path, 'label' => ucfirst($name)];
        }
        $aliases = ['campaigns' => ['therapy products', 'campaign pages'], 'blog' => ['journal'], 'orders' => ['my orders'], 'therapy requests' => ['my therapy requests', 'therapy status']];
        foreach ($aliases as $key => $names) {
            if (isset($pages[$key])) foreach ($names as $name) $pages[$name] = $pages[$key];
        }
        $items = array_merge($context['articles'] ?? [], $context['site']['campaigns'] ?? [], $context['site']['products'] ?? []);
        foreach ($items as $item) {
            $title = trim((string)($item['title'] ?? $item['name'] ?? ''));
            $path = (string)($item['url'] ?? '');
            if ($title !== '' && preg_match('#^/(?:blog|campaigns|product)/[a-z0-9-]+$#D', $path)) {
                $pages[mb_strtolower($title)] ??= [
                    'path' => $path, 'label' => $title,
                    'summary' => mb_substr(trim(strip_tags((string)($item['summary'] ?? $item['description'] ?? ''))), 0, 400),
                ];
            }
        }
        return $pages;
    }

    private function toolContext(?array $user,string $message): array {
        $cart=preg_match('/\b(?:cart|checkout)\b/i',$message)?($_SESSION['cart']??[]):[];
        $context=$this->agentContext->supportContext($user,$this->isPrivateAccountQuestion($message),$cart);
        if ($context['shop_enabled']) $context['policies']=$this->policies();
        return $context;
    }

    /**
     * The provider call goes through AiClient, which resolves the endpoint and model
     * from Admin → Integrations. This method used to build its own provider URL with a
     * hardcoded host and model default, so changing the model in the admin fixed the
     * admin agent and left this one calling a model that answered 404 — every customer
     * reply silently fell back to a canned menu.
     */
    private function modelReply(string $message, array $context, string $previous, AgentToolRegistry $tools): ?string {
        $prompt=$tools->instructions($message)."\nAnswer directly and briefly in the customer's language. Use tools for clinic-specific facts; for a greeting or general explanation, answer naturally without a lookup. "
            ."Use the returned tool evidence, do not introduce yourself or cite an unrelated article. "
            ."No diagnoses, promised results, or invented prices. If the requested data is missing, say so. "
            ."Private account records are not visible to you. Never invent a ticket status or claim you contacted staff. "
            .($context['ticket_panel'] ? "A separate private panel displays this customer's ticket lookup. Refer to that panel without predicting its contents. " : '')
            .(!$context['signed_in'] ? "For private records, invite the customer to sign in at /login. " : '')
            ."Use actual returned source paths.\n"
            .'Retail commerce is retired. Help with service requests, published information and contact support.'
            ."\nCustomer context JSON: ".json_encode(['signed_in'=>$context['signed_in']??false,'campaigns'=>module_on('campaigns'),'blog'=>module_on('blog')],JSON_THROW_ON_ERROR)
            .$previous."\nCustomer question: ".AgentSessionService::redact($message);
        $reply=(new AiClient($this->secrets, routingScope: 'support', trace: $this->trace))->completeWithTools(
            $prompt, $tools, 700, 0.2, 4, requireTool:false,
            verifyAnswer:fn(string $answer): ?string => self::verifiedReply($message, $answer, $tools, $this->trace)
        );
        return AiClient::isError($reply)?null:$reply;
    }

    /** Capabilities the agent may offer, derived from the active public modules. */
    private function allowedHelp(): string {
        $help = ['wellness programs', 'consultation enquiries', 'navigation details from the JSON'];
        if (module_on('campaigns')) $help[] = 'published clinic campaigns';
        // 'shop' is the key in SettingsService::MODULES. 'ecommerce' is not, and
        // moduleEnabled() returns its `?? true` default for an unknown key — so this
        // read as "on" whatever the owner had set, and the bot kept offering cart and
        // checkout help for a shop that was switched off.
        if (module_on('shop')) array_unshift($help, 'product', 'cart', 'checkout', 'delivery address', 'order');
        if (module_on('blog')) $help[] = 'articles and help guides';
        return implode(', ', $help);
    }

    /**
     * The shop's own rules, so the agent can answer them instead of deflecting.
     *
     * Asked "how long does delivery take to Singapore" the agent replied that it had no
     * information — while OrderService has held the answer all along and the shipment
     * email already quotes it. The constants are read rather than restated, so the
     * promise the agent makes and the promise the email makes cannot drift apart.
     */
    private function policies(): array
    {
        return [
            'delivery_within_india' => OrderService::DELIVERY_DAYS_DOMESTIC . ' after dispatch',
            'delivery_outside_india' => OrderService::DELIVERY_DAYS_INTERNATIONAL . ' after dispatch',
            'shipping_cost' => 'Calculated at checkout once the delivery address is entered, and shown before payment.',
            'payment_methods' => 'Card and UPI, taken securely at checkout.',
            'tracking' => 'A courier name, tracking ID and tracking link are emailed when an order ships, and shown at /account/dashboard/orders.',
            'returns_or_problems' => 'Ask the customer to use the /contact form.',
        ];
    }

    /**
     * The published article that best answers the question, or null.
     *
     * Scored on how many of the question's own words appear in the title, so a stray
     * word like "the" cannot pull up an unrelated post. Only titles are matched:
     * summaries are broad enough that almost anything would score.
     */
    private function matchArticle(string $message, array $context): ?array {
        $articles = $context['articles'] ?? [];
        if ($articles === []) return null;
        $words = array_filter(
            preg_split('/[^a-z0-9]+/i', strtolower($message)) ?: [],
            fn(string $w): bool => mb_strlen($w) >= 4 && !in_array($w, [
                'what', 'when', 'where', 'which', 'does', 'have', 'your', 'this',
                'that', 'with', 'about', 'there', 'their', 'please', 'tell',
                'could', 'would', 'should', 'some', 'more', 'also', 'size',
            ], true)
        );
        if ($words === []) return null;
        $best = null;
        $bestScore = 0;
        foreach ($articles as $article) {
            $title = strtolower((string)($article['title'] ?? ''));
            if ($title === '') continue;
            $score = 0;
            foreach ($words as $word) {
                if (preg_match('/\b' . preg_quote($word, '/') . '\b/i', $title)) $score++;
            }
            if ($score > $bestScore) { $bestScore = $score; $best = $article; }
        }
        return $bestScore > 0 ? $best : null;
    }

    /**
     * True only when the question is about this customer's own records.
     *
     * "delivery", "track" and "shipped" used to match on their own, so "how long does
     * delivery take to Singapore" — a question anyone can be told the answer to — was
     * turned away with "please sign in to ask about your personal orders". A possessive
     * word is now required, and the shipping policy is answered for everyone.
     */
    private function isPrivateAccountQuestion(string $message): bool {
        return (bool)preg_match(
            '/\b(?:my|our|this)\s+(?:orders?|delivery|shipment|package|parcel|payments?|refunds?|appointments?|bookings?|receipts?|tickets?|support tickets?|account|therapy requests?)\b/i',
            $message
        ) || (bool)preg_match(
            '/\border\s+(?:history|status|number|id)\b|\btrack\s+(?:my|the|this)\b|\border\s+#?\d+/i',
            $message
        );
    }

    private function extractActions(string $reply): array {
        preg_match_all('/\/(?:#programs|#team|shop|cart|checkout|contact|login|about|support|campaigns(?:\/[a-z0-9-]+)?|blog(?:\/category\/[a-z0-9-]+|\/[a-z0-9-]+)?|product\/[a-z0-9-]+|account\/therapy|account\/dashboard(?:\/orders|\/install)?)(?=[\s.,)\/  ]|$)/i', $reply, $matches);
        $seen = [];
        $actions = [];
        foreach ($matches[0] as $path) {
            $path = strtolower($path);
            if (str_starts_with($path, '/campaigns') && !module_on('campaigns')) continue;
            if (preg_match('#^/(shop|cart|checkout|product/|account/dashboard)#', $path) && !module_on('shop')) continue;
            if (str_starts_with($path, '/blog') && !module_on('blog')) continue;
            if (in_array($path, $seen, true)) continue;
            $seen[] = $path;
            $label = match (true) {
                $path === '/account/therapy' => 'My therapy requests',
                $path === '/shop' => 'View Shop',
                $path === '/cart' => 'View Cart',
                $path === '/checkout' => 'Go to Checkout',
                $path === '/contact' => 'Contact Us',
                $path === '/#programs' => 'Explore Programs',
                $path === '/blog' => 'Read Blog',
                default => 'Open ' . trim(preg_replace('/^\/+/', '', str_replace(['-', '/'], ' ', $path)))
            };
            $actions[] = ['type' => 'navigate', 'label' => $label, 'path' => $path];
        }
        return $actions;
    }
}
