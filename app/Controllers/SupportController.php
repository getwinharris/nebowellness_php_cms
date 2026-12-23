<?php
namespace App\Controllers;
use App\Services\{AgentConversation,AgentRunTrace,AuditLogService,AuthService,SiteProfileService,SupportBotService,SupportTicketService};

final class SupportController extends BaseController {
    public function page(): void {
        $this->seoKey = 'support';
        $supportNav = $this->loadSupportNavigation();
        $this->render('public/support', ['supportNav' => $supportNav]);
    }

    public function ask(): void {
        if (($_POST['intent']??null)==='webmcp') { $this->browserTools('support'); return; }
        $this->isApiRequest = true;
        header('Cache-Control: private, no-store');
        if (($_POST['intent']??null)==='handoff') {
            // Resolve again on the explicit click. No model, conversation, archive or ticket operation.
            $this->validateCsrf();
            $this->checkRateLimit('support-handoff', 20, 60);
            if (!is_string($_POST['topic']??null) || array_diff(array_keys($_POST),['intent','topic','_csrf']) || $_FILES) {
                $this->jsonResponse(['error'=>'Choose a Support topic.'],422);
            }
            $url=(new \App\Services\ClinicContactService())->handoffUrl($_POST['topic']);
            if ($url===null) $this->jsonResponse(['error'=>'WhatsApp is unavailable. Contact our team instead.'],409);
            $this->jsonResponse(['url'=>$url]);
        }
        $message = is_string($_POST['message'] ?? null) ? trim($_POST['message']) : '';
        $message = \App\Services\AgentSessionService::redact($message);
        $chat = new AgentConversation('support');
        $isTicket = ($_POST['intent'] ?? '') === 'ticket';
        if (isset($_POST['conversation']) || isset($_POST['conversation_action']) || isset($_POST['turn_id']) || $isTicket) {
            $expected = $_SESSION['csrf_token'] ?? '';
            $submitted = $_POST['_csrf'] ?? null;
            if (!is_string($submitted) || $expected === '' || !hash_equals($expected, $submitted)) {
                $this->jsonResponse(['error' => 'Refresh this page before continuing your chat.'], 419);
            }
        }
        $turnId = $this->handleConversation($chat, $message, allowReplay: !$isTicket);
        $this->checkRateLimit('support', 10, 60);
        $startedAt = microtime(true);
        $trace = new AgentRunTrace();
        header('X-Agent-Trace: ' . $trace->id);
        try {
            $user = (new AuthService())->user();
            if ($message === '' || mb_strlen($message) > 2000) {
                $this->jsonResponse(['error' => 'Enter a message of 1 to 2,000 characters.'], 422);
                return;
            }
            $journalMessage=preg_replace('/\b[a-f0-9]{16,32}\b/i','[private reference]',\App\Services\AgentSessionService::redact($message))??'';
            $this->journalResponse($chat, $turnId, $journalMessage, $trace, !$isTicket && ($_POST['archive_session'] ?? '') === '1');
            if ($isTicket) {
                $requestId = $_POST['request_id'] ?? null;
                if (empty($user['email'])) {
                    $this->jsonResponse(['error' => 'Sign in before sending a support ticket.'], 401);
                    return;
                }
                if (!is_string($requestId) || !preg_match('/^[a-f0-9]{32}$/D', $requestId)) {
                    $this->jsonResponse(['error' => 'Refresh the page and try again.'], 422);
                    return;
                }
                $this->journalResponse($chat, $turnId, $message, $trace, true);
                $record = $chat->journal();
                $ticket = (new SupportTicketService())->create((string)$user['email'], $message, 'support chat', $requestId, $turnId === null ? '' : $chat->id(), \App\Services\AgentSessionService::handoffNote($record,$message));
                $trace->tool('create_support_ticket', 'ok', $startedAt);
                (new AuditLogService())->agentRun('support', 'fallback', $startedAt, $trace);
                $this->jsonResponse(['reply' => 'Sent to the support team. Track ticket ' . $ticket['id'] . ' in this chat.', 'ticket_id' => $ticket['id'], 'response_mode'=>'application_action']);
                return;
            }
            $answer = (new SupportBotService(trace: $trace))->answer($message, $user, $turnId === null ? '' : $chat->promptContext());
            if ($turnId === null) $answer['memory'] = 'none';
            if ($turnId !== null && ($answer['memory'] ?? '') === 'session') $chat->remember($turnId, $message, $answer, $trace->id);
            $this->jsonResponse($answer,isset($answer['error'])?503:200);
        } catch (\Throwable $e) {
            (new AuditLogService())->agentRun('support', 'error', $startedAt, $trace);
            $this->jsonResponse(['error' => 'Support is temporarily unavailable. Please try again or contact our team.', 'response_mode'=>'unavailable','actions'=>[['type'=>'navigate','label'=>'Contact our team','path'=>'/contact']]], 503);
        }
    }

    private function loadSupportNavigation(): array {
        $file = SiteProfileService::contentPath('support-navigation.yaml');
        if (!is_file($file) || is_link($file)) return [];
        $yaml = @file_get_contents($file);
        if ($yaml === false || $yaml === '') return [];
        $sections = [];
        $current = null;
        foreach (explode("\n", $yaml) as $line) {
            if (preg_match('/^\s*-\s*section:\s*(.+)$/', $line, $m)) {
                if ($current) $sections[] = $current;
                $current = ['section' => trim($m[1]), 'links' => []];
            } elseif ($current && preg_match('/^\s+-\s+(\S+):\s*(.+)$/', $line, $m)) {
                $path = trim($m[1]);
                // Only same-site destinations. Gate the route independently of any query or fragment.
                if (!preg_match('~^/(?!/)[a-zA-Z0-9/_-]*(?:[?#][^\\\\]*)?$~D', $path)) continue;
                $route = parse_url($path, PHP_URL_PATH);
                if (preg_match('#^/(shop|cart|checkout|admin|logout)(/|$)#', $route)) continue;
                if (preg_match('#^/account(/|$)#', $route) && ($_SESSION['user']['role'] ?? '') !== 'customer') continue;
                if (in_array($route, ['/login','/register'], true) && !empty($_SESSION['user'])) continue;
                if ((($route === '/' && str_starts_with((string)parse_url($path, PHP_URL_FRAGMENT), 'programs')) || preg_match('#^/campaigns(/|$)#', $route)) && !module_on('campaigns')) continue;
                if (preg_match('#^/blog(/|$)#', $route) && !module_on('blog')) continue;
                $current['links'][] = ['path' => $path, 'label' => trim($m[2])];
            }
        }
        if ($current) $sections[] = $current;
        return array_values(array_filter($sections, static fn(array $section): bool => $section['links'] !== []));
    }
}
