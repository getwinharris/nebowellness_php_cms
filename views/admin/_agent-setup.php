<?php // Owner-only templates. No posted value is ever reflected into a card. ?>
<template id="agent-setup">
    <section class="agent-setup" aria-label="Private integration setup">
        <header>
            <strong><?php $__icon('lock') ?> Secure setup</strong>
            <button type="button" data-setup-close aria-label="Close secure setup"><?php $__icon('close') ?></button>
        </header>
        <?php if (!empty($setupCards)): ?>
            <p>Keys go directly to Integrations. They stay out of chat history and AI requests.</p>
            <label>Choose an integration
                <select data-setup-select>
                    <?php foreach ($setupCards as $provider=>$card): ?>
                        <?php $missing = count(array_filter($card['fields'], static fn(array $field): bool => !$field['saved'])); ?>
                        <option value="<?= e($provider) ?>" <?= $card['available'] && $missing ? 'data-missing' : '' ?>><?= e($card['title']) ?> · <?= !$card['available'] ? 'Unavailable' : ($missing ? $missing.' missing' : 'Saved') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div data-setup-body></div>
        <?php else: ?>
            <p>Credential status is unavailable. Check the connection in <a href="/admin/integrations">Integrations</a>.</p>
        <?php endif; ?>
    </section>
</template>
<?php foreach (($setupCards ?? []) as $provider=>$card): ?>
    <?php $isCashfree = $card['section']==='cashfree'; ?>
    <template data-setup-provider="<?= e($provider) ?>">
        <p><?= e($card['help']) ?></p>
        <div class="agent-setup__links">
            <?php if ($card['url']): ?>
                <a href="<?= e($card['url']) ?>" target="_blank" rel="noopener noreferrer"><?= match ($provider) {
                    'smtp'=>'Gmail app passwords', 'turn'=>'TURN configuration', 'twilio'=>'Twilio API keys', default=>'Get credentials',
                } ?> <span class="action-arrow" aria-hidden="true"></span></a>
            <?php endif; ?>
            <?php if ($provider==='twilio'): ?><a href="https://www.twilio.com/docs/verify/api/service" target="_blank" rel="noopener noreferrer">Verify services <span class="action-arrow" aria-hidden="true"></span></a><?php endif; ?>
            <a href="/admin/integrations#<?= e($card['section']) ?>" target="_blank" rel="noopener noreferrer">Open settings <span class="action-arrow" aria-hidden="true"></span></a>
        </div>
        <?php if (!$card['available']): ?>
            <p>Setup unavailable. Check the provider and private storage in Integrations.</p>
        <?php else: ?>
            <?php if ($isCashfree && !in_array(false,array_column($card['fields'],'saved'),true)): ?>
                <?php $live = $provider === 'cashfree-live'; ?>
                <form action="/admin/integrations/save" method="post">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="cashfree_action" value="<?= $live ? 'check_live' : 'check_test' ?>">
                    <p>Check the saved pair without creating an order or charging anyone.</p>
                    <button type="submit" class="btn btn-outline">Check saved <?= $live ? 'live' : 'sandbox' ?> connection</button>
                </form>
            <?php endif; ?>
            <form action="/admin/integrations/save" method="post" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <?php if ($isCashfree): ?>
                    <input type="hidden" name="cashfree_action" value="save">
                    <input type="hidden" name="cashfree_revision" value="<?= e($card['revision']) ?>">
                    <input type="hidden" name="cashfree_mode" value="<?= e($card['mode']) ?>">
                    <input type="hidden" name="cashfree_test_origin" value="<?= e($card['origin']) ?>">
                    <p>Checkout stays in <?= $card['mode']==='live'?'live':'sandbox' ?> mode. Enter both values to replace a pair.</p>
                <?php else: ?>
                    <input type="hidden" name="setup_provider" value="<?= e($provider) ?>">
                    <input type="hidden" name="setup_revision" value="<?= e($card['revision']) ?>">
                    <p>Leave saved fields blank to keep them.</p>
                <?php endif; ?>
                <div class="agent-setup__fields">
                    <?php foreach ($card['fields'] as $name=>$field): ?>
                        <label>
                            <span><?= e($field['label']) ?>
                                <small class="<?= $field['saved'] ? 'is-saved' : '' ?>"><?= $field['saved']?'Saved':'Not configured' ?></small>
                            </span>
                            <input type="password" name="<?= e($isCashfree ? $name : 'setup_fields['.$name.']') ?>"
                                   autocomplete="new-password" spellcheck="false" autocapitalize="off"
                                   placeholder="<?= $field['saved'] ? '••••••••' : 'Not configured' ?>"
                                   <?= $isCashfree || count($card['fields'])===1 ? 'required' : '' ?>>
                        </label>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-primary">Save in Integrations</button>
            </form>
        <?php endif; ?>
    </template>
<?php endforeach; ?>
