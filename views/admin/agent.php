<?php
$__campaignsEnabled = !empty($campaignsEnabled);
$__blogEnabled = module_on('blog');
$ownerChat = new \App\Services\AgentConversation('admin');
$__icon = static function (string $name): void {
    $paths = [
        'close'=>'M6 6l12 12M6 18 18 6',
        'refresh'=>'M20 10a8 8 0 1 0-1 6M20 4v6h-6',
        'new'=>'M12 5v14M5 12h14',
        'records'=>'M3 6c0-5 18-5 18 0S3 11 3 6Zm0 0v12c0 5 18 5 18 0V6m-18 6c0 5 18 5 18 0',
        'attach'=>'M20 11 11 20a6 6 0 0 1-8.5-8.5L12 2a4 4 0 0 1 5.7 5.7l-9.5 9.5a2 2 0 0 1-2.8-2.8L14 6',
        'upload'=>'M12 16V3m-5 5 5-5 5 5M4 14v6h16v-6',
        'send'=>'M12 20V4m-7 7 7-7 7 7',
        'therapy'=>'M5 4h14a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM8 2v4m8-4v4M3 9h18M8 15h2l2-3 2 6 1.5-3H17',
        'support'=>'M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H10l-6 4v-4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM7 9h10M7 13h6',
        'appointments'=>'M4 20h16M6 16v-5m6 5V4m6 12V8',
        'campaigns'=>'m12 3 10 5-10 5L2 8l10-5ZM2 12l10 5 10-5M2 16l10 5 10-5',
        'article'=>'m14 6 4 4M5 15 17 3a2.8 2.8 0 0 1 4 4L9 19l-5 1 1-5ZM14 20h7',
        'runs'=>'M2 12h5l3-9 4 18 3-9h5',
        'chevron'=>'m6 9 6 6 6-6',
        'lock'=>'M5 10h14v11H5zM8 10V7a4 4 0 1 1 8 0v3m-4 4v3',
    ];
    ?>
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?= e($paths[$name]) ?>"/></svg>
    <?php
};
$__suggestions = [
    ['therapy', 'Therapy requests', 'Last 30 days', $__campaignsEnabled ? \App\Services\AgentToolRegistry::THERAPY_SUMMARY_PROMPT : null],
    ['support', 'Support inbox', 'Open enquiries', \App\Services\AgentToolRegistry::SUPPORT_INBOX_PROMPT],
    ['appointments', 'Appointments', 'Past appointments', \App\Services\AgentToolRegistry::APPOINTMENTS_PROMPT],
    ['campaigns', 'Programmes', 'Current campaigns', $__campaignsEnabled ? 'Summarise current campaigns' : null],
    ['article', 'Draft an article', 'Review before saving', $__blogEnabled ? '/create-blog' : null],
];
?>
<script src="/assets/session-webmcp.js?v=<?= filemtime(app_path('assets/session-webmcp.js')) ?>" defer></script>
<div class="agent-workspace">
<section class="agent-shell" aria-label="Agent workspace">
    <div class="agent-conversation-tools">
        <span class="agent-current"><?php $__icon('lock') ?> <span>Private<span class="agent-current__context"> conversation</span></span></span>
        <button type="button" id="agent-result-jump" aria-controls="agent-messages" hidden>Read latest reply</button>
        <button type="button" id="agent-report-open" hidden aria-haspopup="dialog" aria-controls="agent-reports"><?php $__icon('appointments') ?> Reports</button>
        <button type="button" id="agent-clear" hidden><?php $__icon('new') ?> New chat</button>
    </div>
    <?php if (empty($modelConfig['configured'])): ?>
        <div class="agent-notice">
            <strong>No API key configured.</strong>
            Set up the agent in <a href="/admin/integrations#model-settings">Integrations</a>.
        </div>
    <?php endif; ?>
    <div class="agent-welcome" id="agent-welcome">
        <div class="agent-welcome__center">
            <svg class="agent-orbit" viewBox="0 0 130 76" fill="none" aria-hidden="true">
                <?php for ($angle = -48; $angle <= 48; $angle += 8): ?>
                    <ellipse cx="65" cy="38" rx="40" ry="15" stroke="<?= $angle < 0 ? '#205da5' : '#008980' ?>" stroke-width="1.4" transform="rotate(<?= $angle ?> 65 38)"/>
                <?php endfor; ?>
            </svg>
            <h2>What would you like to <span>explore?</span></h2>
            <p>Ask about your site records<?= $__blogEnabled ? ' or prepare an article draft for review' : '' ?>.</p>
            <div class="agent-suggestion-group" id="agent-suggestion-group" hidden>
                <h3 class="sr-only">Start with a task</h3>
                <div class="agent-suggestions" id="agent-suggestions">
                    <?php foreach ($__suggestions as [$key, $title, $description, $prompt]): if ($prompt === null) continue; ?>
                        <button type="button" class="agent-suggestion" data-task="<?= e($key) ?>" data-q="<?= e($prompt) ?>">
                            <?php $__icon($key) ?>
                            <span><strong><?= e($title) ?></strong><span><?= e($description) ?></span></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php $directoryOwner=true; $directoryProgrammes=$__campaignsEnabled; require app_path('views/partials/chat-directory.php'); ?>
    <div id="agent-messages" class="agent-messages" role="log" tabindex="0" aria-live="polite" aria-label="Conversation" hidden></div>
    <noscript><p>Enable JavaScript to chat, or use the workflow links below.</p></noscript>
    <div class="agent-composer-wrap" id="agent-composer-wrap" hidden>
        <form data-blog="<?= (int)$__blogEnabled ?>" data-programmes="<?= (int)$__campaignsEnabled ?>"
              data-conversation="<?= e($ownerChat->id()) ?>" data-has-turns="<?= $ownerChat->hasTurns() ? '1' : '0' ?>" id="agent-form" class="agent-composer" action="/admin/agent/ask" method="post">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <label class="sr-only" for="agent-input">Message</label>
            <textarea id="agent-input" name="message" rows="1" maxlength="8000" required
                      placeholder="Ask about your records…"
                      aria-describedby="agent-hint agent-privacy" aria-controls="agent-mentions"></textarea>
            <div id="agent-mentions" class="agent-mentions" role="group" aria-label="Available attachments" hidden></div>
            <div class="agent-composer__actions">
                <details class="agent-palette" id="agent-palette">
                    <summary aria-label="Attachments and tools" title="Attachments and tools"><?php $__icon('new') ?></summary>
                    <div class="agent-palette__panel">
                        <?php if (!empty($attachables)): ?>
                            <button type="button" id="agent-attach-btn" aria-controls="agent-mentions" aria-expanded="false"><?php $__icon('attach') ?> Attach from site</button>
                        <?php endif; ?>
                        <button type="button" id="agent-upload-btn"><?php $__icon('upload') ?> Upload image to library</button>
                        <div class="agent-palette__tasks" role="group" aria-label="Suggested tasks">
                            <?php foreach ($__suggestions as [$key, $title, $description, $prompt]): if ($prompt === null) continue; ?>
                                <button type="button" data-shortcut="<?= e($key) ?>"><?php $__icon($key) ?> <?= e($title) ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </details>
                <button type="button" id="agent-directory-toggle" hidden aria-expanded="false" aria-controls="agent-directory"><?php $__icon('records') ?> Public directory</button>
                <button type="submit" class="agent-send" id="agent-submit" aria-label="Send message" title="Send message"><?php $__icon('send') ?></button>
            </div>
        </form>
        <p class="agent-composer__status" id="agent-composer-status" role="status"></p>
        <p class="sr-only" id="agent-hint">Browse published information without AI in Public directory. Use + for tools or type @ to attach a page or image. Shift+Enter starts a new line.<?= $__blogEnabled ? ' Save drafts before leaving.' : '' ?></p>
    </div>
    <p id="agent-privacy">Messages and tool activity are saved privately. Leave out passwords and personal details.</p>
    <?php // Uploads here land in the media library, the same as every other admin upload. ?>
    <form id="agent-upload-form" action="/admin/media/upload" method="post" enctype="multipart/form-data" hidden>
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="context" value="<?= $__blogEnabled ? 'blog' : 'shared' ?>">
        <input type="hidden" name="redirect" value="/admin/agent">
        <input type="file" id="agent-upload-input" name="media_files[]" accept="image/*" multiple>
    </form>
</section>
<dialog class="agent-reports" id="agent-reports" aria-labelledby="agent-reports-heading" aria-describedby="agent-reports-note">
    <div class="agent-reports__header">
        <h2 id="agent-reports-heading">Private reports</h2>
        <button type="button" data-report-close aria-label="Close reports"><?php $__icon('close') ?></button>
    </div>
    <p id="agent-reports-note">Read counts directly from your records, even when AI is unavailable.</p>
    <div class="agent-reports__choices" role="group" aria-label="Choose a report">
        <button type="button" data-report="overview" aria-pressed="true" autofocus>Overview</button>
        <button type="button" data-report="support" aria-pressed="false">Support</button>
        <?php if ($__campaignsEnabled): ?>
        <button type="button" data-report="therapy" aria-pressed="false">Therapy</button>
        <?php endif; ?>
        <button type="button" data-report="appointments" aria-pressed="false">Appointments</button>
    </div>
    <p id="agent-report-status" role="status" aria-atomic="true"></p>
    <dl class="agent-reports__metrics" hidden></dl>
    <div class="agent-reports__actions">
        <button type="button" data-report-refresh><?php $__icon('refresh') ?> Refresh</button>
        <a target="_blank" rel="noopener noreferrer" hidden><span></span><span class="action-arrow" aria-hidden="true"></span><span class="sr-only"> (opens in a new tab)</span></a>
    </div>
</dialog>
<details class="agent-diagnostics">
    <summary>
        <?php $__icon('runs') ?> Agent activity and recent runs
        <?php $__icon('chevron') ?>
    </summary>
    <div class="agent-workspace__rail">
    <section class="admin-card agent-workspace__panel" aria-labelledby="agent-health-title">
        <h3 id="agent-health-title" tabindex="-1">Agent activity</h3>
        <p><?= !empty($modelConfig['configured']) ? 'Model configured' : 'No API key' ?> · <?= e($modelConfig['model'] ?? 'gemma-4-31b-it') ?></p>
        <p>Last 24 hours. P95 is the time within which 95% of recorded runs finished.</p>
        <?php if (!is_array($agentMonitoring ?? null)): ?>
            <p role="status">Activity is temporarily unavailable.</p>
        <?php else: ?>
            <?php foreach (['support' => 'Customer support', 'admin' => 'Owner agent'] as $surface => $label): $row = $agentMonitoring[$surface]; ?>
                <div class="agent-workspace__metric">
                    <h4><?= e($label) ?></h4>
                    <dl>
                        <div><dt>Runs</dt><dd><?= (int)$row['requests'] ?></dd></div>
                        <div><dt>Error rate</dt><dd><?= $row['error_percent'] === null ? '—' : e(number_format($row['error_percent'], 1) . '%') ?></dd></div>
                        <div><dt>P95 time</dt><dd><?= $row['p95_ms'] === null ? '—' : e(number_format($row['p95_ms'] / 1000, 2) . ' s') ?></dd></div>
                    </dl>
                </div>
            <?php endforeach; ?>
            <p>Owner drafts: <?= (int)$agentMonitoring['admin']['draft'] ?> generated · <?= (int)$agentMonitoring['admin']['manual'] ?> manual · <?= (int)$agentMonitoring['admin']['draft_unavailable'] ?> unavailable</p>
        <?php endif; ?>
    </section>
    <section class="admin-card agent-workspace__panel" aria-labelledby="agent-traces-title" data-agent-traces>
        <h3 id="agent-traces-title" tabindex="-1">Recent agent runs</h3>
        <p>Inspect the latest 12 traced runs. A failed provider attempt can still produce a response through retry or fallback.</p>
        <?php if (!is_array($agentMonitoring ?? null)): ?>
            <p role="status">Recent traces are temporarily unavailable.</p>
        <?php elseif (empty($agentTraces)): ?>
            <p>No traced runs yet.</p>
        <?php else: ?>
            <div class="agent-trace-filters" data-trace-filters hidden>
                <label>Agent
                    <select data-trace-surface>
                        <option value="">Both agents</option>
                        <option value="support">Customer support</option>
                        <option value="admin">Enterprise Agent</option>
                    </select>
                </label>
                <label>Show
                    <select data-trace-result>
                        <option value="">All recent runs</option>
                        <option value="provider">Runs with a failed provider attempt</option>
                        <option value="error">Failed runs</option>
                    </select>
                </label>
                <p role="status" data-trace-count></p>
            </div>
        <?php endif; ?>
        <?php foreach ($agentTraces ?? [] as $run):
            $meta = $run['meta'];
            $providerFailed = false;
            foreach ($meta['steps'] ?? [] as $step) {
                if (($step['kind'] ?? '') === 'provider' && \App\Services\AgentRunTrace::providerFailed((string)($step['outcome'] ?? ''))) {
                    $providerFailed = true;
                    break;
                }
            }
            $recordedAt = strtotime((string)($run['created_at'] ?? ''));
            ?>
            <details class="agent-trace" data-surface="<?= e($meta['surface'] ?? '') ?>" data-outcome="<?= e($meta['outcome'] ?? '') ?>" data-provider-failed="<?= $providerFailed ? 'yes' : 'no' ?>">
                <summary>
                    <?= ($meta['surface'] ?? '') === 'support' ? 'Support' : 'Enterprise' ?> · <?= e(str_replace('_', ' ', $meta['outcome'] ?? '')) ?> · <?= (int)($meta['duration_ms'] ?? 0) ?> ms
                    <?php if ($recordedAt !== false || $providerFailed): ?>
                        <span class="agent-trace-summary">
                            <?php if ($recordedAt !== false): ?><time datetime="<?= e(gmdate('c', $recordedAt)) ?>"><?= e(gmdate('M j, H:i', $recordedAt)) ?> UTC</time><?php endif; ?>
                            <?php if ($providerFailed): ?><?= $recordedAt !== false ? ' · ' : '' ?>Provider attempt failed<?php endif; ?>
                        </span>
                    <?php endif; ?>
                </summary>
                <p>Trace <code><?= e($meta['trace_id']) ?></code></p>
                <?php if (empty($meta['steps'])): ?><p>No provider or tool call.</p><?php endif; ?>
                <?php foreach ($meta['steps'] ?? [] as $step): ?>
                    <p><?= e($step['kind']) ?>: <?= e($step['name']) ?>
                        <?= isset($step['model']) ? e($step['model']) : '' ?>
                        <?= ($step['mode'] ?? '') === 'tools' ? '· With tools' : (($step['mode'] ?? '') === 'plain' ? '· Plain request' : '') ?>
                        <?= !empty($step['status']) ? 'HTTP ' . (int)$step['status'] : '' ?>
                        · <?= e(str_replace('_', ' ', $step['outcome'])) ?> · <?= (int)$step['duration_ms'] ?> ms
                    </p>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
    </section>
    </div>
</details>
<details class="agent-diagnostics agent-guide">
    <summary id="agent-guide"><?php $__icon('lock') ?> Agent guide <?php $__icon('chevron') ?></summary>
    <div class="agent-guide__content">
        <div>
            <h3>Connect the model</h3>
            <p>Both chats use <a href="/admin/integrations#model-settings">Model settings</a>. Enter the model ID, its matching key and an OpenAI-compatible base such as <code>https://api.openai.com/v1</code>. A full Chat Completions URL also works. For Google, choose the native models URL or its <code>/v1beta/openai</code> base.</p>
            <p>Save, then <a href="/admin/integrations#test-ai">verify text and tools</a>. Try a greeting and ask for current consultation fees. Open <a href="#agent-traces-title">Recent runs</a> to check the provider result and tool call. HTTP 503 means the provider was unavailable. Retry later. Reports remain available independently.</p>
        </div>
        <div>
            <h3>Check who can read what</h3>
            <p>On Support, visitors can search public pages and signed-in customers can find their own service links. Here you can also read report totals and programme drafts. Supported browsers discover these WebMCP tools automatically. Access is checked again on every call.</p>
            <h3>Connect a trusted MCP client</h3>
            <p>Use Streamable HTTP at <code><?= e(\App\Services\SeoService::publicUrl('/mcp')) ?></code>. In a private server terminal, issue a seven-day public read grant with <code>./bapXcms mcp:grants issue Client 7</code>. Use <code>issue-owner-reports</code> instead only for a client approved to see private reports and draft summaries.</p>
            <p>Store the one-time bearer token in the client’s secret manager. Check <code>tools/list</code> and test <code>published_practitioners</code> with <code>{}</code>. Find the grant ID with <code>./bapXcms mcp:grants list</code>. Remove access using <code>./bapXcms mcp:grants revoke ID</code>. Never paste tokens into chat.</p>
        </div>
    </div>
</details>
<nav class="agent-workflows" aria-label="Operations links">
        <h3 class="sr-only">Open a workflow</h3>
        <?php if ($__campaignsEnabled): ?><a href="/admin/campaigns">Manage programmes <span aria-hidden="true">↗</span></a><?php endif; ?>
        <a href="/admin/therapy">View therapy requests <span aria-hidden="true">↗</span></a>
        <a href="/admin/contact-submissions">Review contact enquiries <span aria-hidden="true">↗</span></a>
        <a href="/admin/support-tickets">Review support tickets <span aria-hidden="true">↗</span></a>
</nav>
</div>

<script src="/assets/agent-traces.js?v=<?= filemtime(__DIR__ . '/../../assets/agent-traces.js') ?>" defer></script>
<script id="agent-attachables" type="application/json"><?= json_encode($attachables ?? [], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?></script>


<script src="/assets/agent-conversation.js?v=<?= filemtime(__DIR__ . '/../../assets/agent-conversation.js') ?>" defer></script>
<script src="/assets/a2ui-readonly.js?v=<?= filemtime(app_path('assets/a2ui-readonly.js')) ?>" defer></script>
<script src="/assets/chat-directory.js?v=<?= filemtime(app_path('assets/chat-directory.js')) ?>" defer></script>
<script src="/assets/admin-agent.js?v=<?= filemtime(__DIR__ . '/../../assets/admin-agent.js') ?>" defer></script>
