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
        <?php if (empty($modelConfig['configured'])): ?>
            <a class="agent-current agent-notice" href="/admin/integrations#model-settings" aria-label="Set up AI in Integrations. No API key configured.">
                <span class="agent-current__context">No API key configured.</span> Set up AI
            </a>
        <?php else: ?>
            <span class="agent-current"><?php $__icon('lock') ?> <span>Private<span class="agent-current__context"> conversation</span></span></span>
        <?php endif; ?>
        <button type="button" id="agent-result-jump" aria-controls="agent-messages" hidden>Read latest reply</button>
        <button type="button" id="agent-report-open" hidden aria-haspopup="dialog" aria-controls="agent-reports"><?php $__icon('appointments') ?> Reports</button>
        <button type="button" id="agent-clear" hidden><?php $__icon('new') ?> New chat</button>
    </div>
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
                        <button type="button" id="agent-setup-open"><?php $__icon('lock') ?> Set up integrations</button>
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
    <p id="agent-privacy">Messages and tool activity are saved privately. Leave out passwords and personal details. Use + for secure setup.</p>
    <?php // Uploads here land in the media library, the same as every other admin upload. ?>
    <form id="agent-upload-form" action="/admin/media/upload" method="post" enctype="multipart/form-data" hidden>
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="context" value="<?= $__blogEnabled ? 'blog' : 'shared' ?>">
        <input type="hidden" name="redirect" value="/admin/agent">
        <input type="file" id="agent-upload-input" name="media_files[]" accept="image/*" multiple>
    </form>
</section>
<?php require __DIR__ . '/_agent-setup.php'; ?>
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
<noscript>
<nav class="agent-workflows" aria-label="Operations links">
        <h3 class="sr-only">Open a workflow</h3>
        <?php if ($__campaignsEnabled): ?><a href="/admin/campaigns">Manage programmes <span aria-hidden="true">↗</span></a><?php endif; ?>
        <a href="/admin/therapy">View therapy requests <span aria-hidden="true">↗</span></a>
        <a href="/admin/contact-submissions">Review contact enquiries <span aria-hidden="true">↗</span></a>
        <a href="/admin/support-tickets">Review support tickets <span aria-hidden="true">↗</span></a>
</nav>
</noscript>
</div>

<script id="agent-attachables" type="application/json"><?= json_encode($attachables ?? [], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?></script>


<script src="/assets/agent-conversation.js?v=<?= filemtime(__DIR__ . '/../../assets/agent-conversation.js') ?>" defer></script>
<script src="/assets/a2ui-readonly.js?v=<?= filemtime(app_path('assets/a2ui-readonly.js')) ?>" defer></script>
<script src="/assets/chat-directory.js?v=<?= filemtime(app_path('assets/chat-directory.js')) ?>" defer></script>
<script src="/assets/admin-agent.js?v=<?= filemtime(__DIR__ . '/../../assets/admin-agent.js') ?>" defer></script>
