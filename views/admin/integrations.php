<?php
if (!empty($storageUnavailable)): ?>
    <p class="admin-card" role="alert">Integration settings are unavailable. Reload before editing any credentials.</p>
<?php return; endif;
$credentialFields = \App\Services\SecretService::FORM_CREDENTIALS + \App\Services\SecretService::CONNECTION_IDS;
$configuredCredentials = array_filter($credentialFields, static fn(string $key): bool =>
    !empty($secrets[$key]) || ($key === 'ai_api_key' && (!empty($secrets['agent_api_key']) || !empty($secrets['support_bot_google_api_key']))),
    ARRAY_FILTER_USE_KEY
);
$credentialInput = require __DIR__ . '/_credential-input.php';
?>
<div class="owner-focus" data-owner-focus="Connections">
<div class="owner-focus__content">
<?php require __DIR__ . '/_cashfree.php'; ?>
<div class="admin-card" data-owner-shared>
    <form method="post" action="/admin/integrations/save" class="admin-form">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="integration_revision" value="<?= e($integrationRevision ?? '') ?>">
        <section class="connection-fields" id="model-settings" data-owner-area="AI model" tabindex="-1">
        <h2>AI model</h2>
        <?= $__feedback['model-settings'] ?? '' ?>
        <p>
            Both chats use this model. After saving, <a href="#test-ai">run a diagnostic</a>.
        </p>
        <div class="admin-form__row">
            <label>Agent Name<input name="agent_name" value="<?= e($secrets['agent_name']??'Agent') ?>" placeholder="Agent"></label>
            <label>API endpoint (base or Chat Completions URL)<input name="api_endpoint" value="<?= e($secrets['api_endpoint']??'') ?>" placeholder="https://api.openai.com/v1"></label>
            <label>API Key<?php $credentialInput('ai_api_key', isset($configuredCredentials['ai_api_key'])); ?></label>
        </div>
        <div class="admin-form__row">
            <label>Model<input name="agent_model" value="<?= e($secrets['agent_model']??$secrets['support_bot_model']??'gemma-4-31b-it') ?>" placeholder="gemma-4-31b-it"></label>
        </div>
        <input type="hidden" name="support_bot_purge_policy" value="always_purge">
        <?php
        $rotation=$secrets['ai_rotation']??'extended';
        $failureLimit=(int)($secrets['ai_failure_limit']??3);
        $vaultKey=\App\Services\SecretService::openRouterKey([])!=='';
        ?>
        <fieldset class="model-rotation">
            <legend>Model rotation</legend>
            <p>Enterprise and Support count consecutive failures separately. A successful response resets the active model’s count.</p>
            <label>Rotation for both agents
                <select name="ai_rotation">
                    <?php foreach (['off'=>'Off · Primary model only','gemma'=>'Two Google Gemma models','extended'=>'Google Gemma + OpenRouter Free'] as $value=>$label): ?>
                        <option value="<?= e($value) ?>" <?= $rotation===$value?'selected':'' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="admin-form__row">
                <label>Failures before switching
                    <input type="number" name="ai_failure_limit" min="1" max="10" required value="<?= $failureLimit ?>">
                </label>
                <label>429 cooldown (seconds)
                    <input type="number" name="ai_cooldown_seconds" min="1" max="86400" required value="<?= (int)($secrets['ai_cooldown_seconds']??60) ?>">
                </label>
            </div>
            <p>A rate limit (429) pauses that model for both chats immediately. The next available model takes over. A longer wait requested by the provider takes precedence, up to seven days. The paused model becomes eligible again automatically.</p>
            <p>Rotation starts with <strong>Gemma 4 31B</strong> on the native Google endpoint, then uses <strong>Gemma 4 26B</strong>. The third option sends requests and relevant tool results to <strong>openrouter/free</strong> when enabled and configured.</p>
            <label>OpenRouter API key<?php $credentialInput('openrouter_api_key',$vaultKey || isset($configuredCredentials['openrouter_api_key']),256); ?></label>
            <p><?php if ($vaultKey): ?>The server environment key takes priority over any saved key. <?php elseif (empty($secrets['openrouter_api_key'])): ?>OpenRouter is skipped until a key is available. <?php endif; ?><a href="https://openrouter.ai/settings/keys" target="_blank" rel="noopener noreferrer">Manage OpenRouter keys</a></p>
            <?php if (!empty($routing['agents'])): ?>
                <strong>Current routing</strong>
                <dl class="model-rotation__status">
                <?php foreach ($routing['agents'] as $name=>$route): ?>
                    <div><dt><?= e($name) ?></dt><dd><?= e($route['next']??'Cooling down') ?></dd>
                    <?php if ($route['next']): ?><dd><?= (int)$route['failures'] ?> of <?= $failureLimit ?> failures</dd><?php endif; ?></div>
                <?php endforeach; ?>
                </dl>
                <?php foreach ($routing['pauses'] as $model=>$until): ?>
                    <p><?= e($model) ?> paused until <?= e(gmdate('d M H:i:s',$until)) ?> UTC.</p>
                <?php endforeach; ?>
            <?php elseif (isset($routing)): ?>
                <p>The saved provider or primary model uses a single route.</p>
            <?php else: ?>
                <p>Current routing status unavailable.</p>
            <?php endif; ?>
        </fieldset>
        <details><summary>Endpoint examples</summary>
            <p>Google native <code>https://generativelanguage.googleapis.com/v1beta/models/</code></p>
            <p>Google compatible <code>https://generativelanguage.googleapis.com/v1beta/openai/</code></p>
            <p>OpenRouter <code>https://openrouter.ai/api/v1</code></p>
            <a href="/admin/agent-activity#agent-guide">Agent guide</a>
        </details>
        </section>
        <section class="connection-fields" id="mail-settings" data-owner-area="Outgoing email" tabindex="-1">
        <h2>Outbound Email (SMTP)</h2>
        <?= $__feedback['mail-settings'] ?? '' ?>
        <p>
            After saving, <a href="#test-email">send a test email</a>. Review failed messages in <a href="/admin/email-outbox">Email Outbox</a>.
        </p>
        <div class="admin-form__row">
            <label>SMTP Host<input name="smtp_host" value="<?= e($secrets['smtp_host']??'') ?>" placeholder="smtp.example.com"></label>
            <label>SMTP Port<input name="smtp_port" value="<?= e($secrets['smtp_port']??'') ?>" placeholder="465"></label>
        </div>
        <div class="admin-form__row">
            <label>Encryption
                <select name="smtp_encryption">
                    <option value="ssl" <?= (($secrets['smtp_encryption']??'ssl') === 'ssl') ? 'selected' : '' ?>>SSL (465)</option>
                    <option value="tls" <?= (($secrets['smtp_encryption']??'ssl') === 'tls') ? 'selected' : '' ?>>TLS / STARTTLS (587)</option>
                </select>
            </label>
            <label>SMTP Username<input name="smtp_username" value="<?= e($secrets['smtp_username']??'') ?>" placeholder="support@example.com"></label>
        </div>
        <div class="admin-form__row">
            <label>SMTP Password<?php $credentialInput('smtp_password', isset($configuredCredentials['smtp_password'])); ?></label>
            <label>From Email<input name="mail_from_email" value="<?= e($secrets['mail_from_email']??'') ?>" placeholder="support@example.com"></label>
        </div>
        <div class="admin-form__row">
            <label>From Name<input name="mail_from_name" value="<?= e($secrets['mail_from_name']??$secrets['smtp_from_name']??'') ?>" placeholder="Published site name" aria-describedby="mail-sender-help"></label>
            <label>Admin Notification Email<input name="admin_notification_email" value="<?= e($secrets['admin_notification_email']??'') ?>" placeholder="owner@example.com"></label>
        </div>
        <p class="mail-sender-help" id="mail-sender-help">
            Leave <strong>From Name</strong> blank to use the published site name.
            Set <strong>From Email</strong> to an address your mail provider allows for this mailbox.
            <strong>Admin Notification Email</strong> is where your team receives alerts.
        </p>
        <h3 id="booking-verification">Booking verification</h3>
        <p>For SMS or WhatsApp, use a Twilio Verify service with six-digit codes and the selected channel enabled. Save the credentials here, then choose the method in <a href="/admin/settings#consultation-catalogue">Consultation fees</a>. Email codes use the SMTP settings above.</p>
        <?php foreach (\App\Services\SecretService::VERIFY_CREDENTIALS as $key=>$label): ?>
            <label><?= e($label) ?><?php $credentialInput($key, isset($configuredCredentials[$key])); ?></label>
        <?php endforeach; ?>
        </section>
        <section class="connection-fields" id="google-login" data-owner-area="Google sign-in" tabindex="-1">
        <h2>Google Login</h2>
        <?= $__feedback['google-login'] ?? '' ?>
        <p>
            Customers can sign in or link a verified Google identity during registration or password confirmation. Use this exact OAuth callback URL in Google Cloud: <code><?= e($googleCallbackUri) ?></code>.
            <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">Google Credentials</a>
        </p>
        <div class="admin-form__row">
            <label>Google Client ID<?php $credentialInput('google_client_id', isset($configuredCredentials['google_client_id'])); ?></label>
            <label>Google Client Secret<?php $credentialInput('google_client_secret', isset($configuredCredentials['google_client_secret'])); ?></label>
        </div>
        <p>Customer login requests sign-in permissions only. Analytics uses a separate admin consent step. Calendar and Google Meet are not used for this platform.</p>
        </section>
        <section class="connection-fields" id="google-reporting" data-owner-area="Google reporting" tabindex="-1">
        <h2>Google reporting</h2>
        <?= $__feedback['google-reporting'] ?? '' ?>
        <p>For Analytics, save your numeric property ID and Google web client, enable the <a href="https://console.cloud.google.com/apis/library/analyticsdata.googleapis.com" rel="noreferrer">Analytics Data API</a>, then <a href="/admin#traffic">connect from the dashboard</a> with a Google account that can view this property. Only reporting access is requested.</p>
        <?php if (!empty($secrets['analytics_refresh'])): ?><p>Analytics permission · •••••••• · <?= \App\Integrations\GoogleSiteKit\GoogleSiteKitClient::linked($secrets) ? 'Saved' : 'Inactive' ?></p><?php endif; ?>
        <p>Alternatively, share the selected GA4 property with a dedicated service account as a Viewer. Add the same account as a restricted user of the Search Console property. Enable both reporting APIs in its Google Cloud project. <a href="/admin/search-performance">View reports</a></p>
        <div class="admin-form__row">
            <label>GA4 reporting property ID<input name="google_reporting_property" inputmode="numeric" pattern="[0-9]+" value="<?= e($secrets['google_reporting_property'] ?? '') ?>" placeholder="123456789"></label>
            <label>Search Console property<input name="google_search_property" value="<?= e($secrets['google_search_property'] ?? '') ?>" placeholder="sc-domain:example.com"></label>
        </div>
        <label>Service account JSON key <span><?= empty($secrets['google_reporting_key']) ? 'No key saved' : 'Key saved. Leave blank to keep it.' ?></span>
            <textarea name="google_reporting_key" rows="3" autocomplete="off" spellcheck="false" placeholder="<?= empty($secrets['google_reporting_key']) ? 'Not configured · Paste service account JSON' : '••••••••' ?>"></textarea>
        </label>
        <?php if (!empty($secrets['google_reporting_key'])): ?>
            <label><input type="checkbox" autocomplete="off" name="disconnect_google_reports" value="1"> Disconnect reports and remove the stored key</label>
        <?php endif; ?>
        <p>Use the exact property shown in Search Console. Domain properties use DNS verification. URL-prefix properties can use the HTML verification token on the homepage. Submit <a href="/sitemap.xml">the XML sitemap</a> in Search Console.</p>
        <label>HTML verification token<input name="google_site_verification" value="<?= e($secrets['google_site_verification'] ?? '') ?>" placeholder="Token from the verification meta tag"></label>
        </section>
        <section class="connection-fields" id="pagespeed-settings" data-owner-area="PageSpeed Insights" tabindex="-1">
        <h2>PageSpeed Insights</h2>
        <?= $__feedback['pagespeed-settings'] ?? '' ?>
        <p>Optional Google API key for owner-requested Lighthouse and available real-user metrics. <a href="/admin/pagespeed">Run PageSpeed report</a>. No automatic collection or analysis of private routes.</p>
        <label>PageSpeed API key<?php $credentialInput('google_pagespeed_key', isset($configuredCredentials['google_pagespeed_key'])); ?></label>
        </section>
        <section class="connection-fields" id="audience-settings" data-owner-area="Audience measurement" tabindex="-1">
        <h2>Optional audience measurement</h2>
        <?= $__feedback['audience-settings'] ?? '' ?>
        <p>Visitors can opt into measurement of signed-out homepage and About page visits in Privacy. For general campaign links, Analytics accepts a single <code>utm_source</code> of google, facebook, or instagram. Accounts, therapy details, support conversations and forms are excluded. Enable an advertising destination only after checking the clinic’s eligibility with its provider.</p>
        <div class="admin-form__row">
            <label>GA4 measurement ID<input name="google_analytics_id" value="<?= e($secrets['google_analytics_id'] ?? '') ?>" placeholder="G-XXXXXXXXXX"></label>
            <label>Google Ads ID<input name="google_ads_id" value="<?= e($secrets['google_ads_id'] ?? '') ?>" placeholder="AW-XXXXXXXXX"></label>
            <label>Meta Pixel ID<input name="meta_pixel_id" value="<?= e($secrets['meta_pixel_id'] ?? '') ?>" placeholder="1234567890"></label>
        </div>
        <label>Advertising destinations
            <select name="clinic_ads_enabled">
                <option value="0">Off</option>
                <option value="1" <?= ($secrets['clinic_ads_enabled'] ?? '') === '1' ? 'selected' : '' ?>>Available after visitor consent</option>
            </select>
        </label>
        </section>
        <section class="connection-fields" id="seo-settings" data-owner-area="Search and sharing" tabindex="-1">
        <h2>SEO Defaults</h2>
        <?= $__feedback['seo-settings'] ?? '' ?>
        <p>
            Configure default SEO metadata used across all pages. These can be overridden per page automatically by the SEO service.
        </p>
        <div class="admin-form__row">
            <label>Site Name<input name="seo_site_name" value="<?= e($secrets['seo_site_name']??'') ?>" placeholder="Your business name"></label>
            <label>Twitter Handle<input name="seo_twitter_handle" value="<?= e($secrets['seo_twitter_handle']??'') ?>" placeholder="@yourteam"></label>
        </div>
        <div class="admin-form__row">
            <label>Default OG Image URL<input name="seo_default_og_image" value="<?= e($secrets['seo_default_og_image']??'') ?>" placeholder="https://example.com/og-image.jpg"></label>
        </div>
        <p>Each public page automatically gets a unique title, description, and OG tags. Site Name is used in JSON-LD structured data and page titles.</p>
        </section>
        <section class="connection-fields" id="razorpay-settings" data-owner-area="Razorpay orders" tabindex="-1">
        <h2>Razorpay Payments</h2>
        <?= $__feedback['razorpay-settings'] ?? '' ?>
        <p>
            Add test and live keys from Razorpay Dashboard, then choose the mode for existing Razorpay session payments.
            <a href="https://razorpay.com/docs/payments/dashboard/account-settings/api-keys/" target="_blank" rel="noopener">Razorpay API key guide</a>
        </p>
        <div class="admin-form__row">
            <label>Razorpay Mode
                <select name="razorpay_mode">
                    <option value="test" <?= (($secrets['razorpay_mode']??'test') === 'test') ? 'selected' : '' ?>>Test mode</option>
                    <option value="live" <?= (($secrets['razorpay_mode']??'test') === 'live') ? 'selected' : '' ?>>Live mode</option>
                </select>
            </label>
            <label>Active Key ID
                <input type="password" readonly placeholder="<?= empty($secrets['razorpay_key_id']) ? 'Not configured' : '••••••••' ?>">
                <small><?= empty($secrets['razorpay_key_id']) ? 'Not configured' : 'Saved for the selected mode' ?></small>
            </label>
        </div>
        <div class="admin-form__row">
            <label>Test Key ID<?php $credentialInput('razorpay_test_key_id', isset($configuredCredentials['razorpay_test_key_id'])); ?></label>
            <label>Test Key Secret<?php $credentialInput('razorpay_test_key_secret', isset($configuredCredentials['razorpay_test_key_secret'])); ?></label>
        </div>
        <div class="admin-form__row">
            <label>Live Key ID<?php $credentialInput('razorpay_live_key_id', isset($configuredCredentials['razorpay_live_key_id'])); ?></label>
            <label>Live Key Secret<?php $credentialInput('razorpay_live_key_secret', isset($configuredCredentials['razorpay_live_key_secret'])); ?></label>
        </div>
        <p>Test mode uses test keys for trial payments. Switch to live mode only when production keys are saved and real customer payments are ready.</p>

        <details class="therapy-request"><summary>Therapy payment notifications</summary>
            <p>In the Razorpay Dashboard, subscribe to <code>payment.captured</code>. Use the matching endpoint and webhook signing secret for each mode. Leave the secret blank to keep the saved value.</p>
            <?php foreach (['test','live'] as $mode): ?>
                <label><?= e(ucfirst($mode)) ?> webhook · <code>/payment/therapy/webhook/<?= e($mode) ?></code>
                    <?php $credentialInput('therapy_webhook_'.$mode, isset($configuredCredentials['therapy_webhook_'.$mode])); ?>
                </label>
            <?php endforeach; ?>
        </details>
        </section>
        <section class="connection-fields" id="stripe-settings" data-owner-area="Stripe credentials" tabindex="-1">
        <h2>Stripe Payments</h2>
        <?= $__feedback['stripe-settings'] ?? '' ?>
        <p>
            Legacy integration credentials. Service checkout does not use Stripe.
            <a href="https://dashboard.stripe.com/apikeys" target="_blank" rel="noopener">Stripe Dashboard</a>
        </p>
        <div class="admin-form__row">
            <label>Stripe Secret Key<?php $credentialInput('stripe_secret_key', isset($configuredCredentials['stripe_secret_key'])); ?></label>
        </div>
        <p>The secret key is stored encrypted and never kept in <code>.env</code>.</p>
        </section>
        <section class="connection-fields" id="turn-settings" data-owner-area="WebRTC credentials" tabindex="-1">
        <h2>WebRTC TURN Server</h2>
        <?= $__feedback['turn-settings'] ?? '' ?>
        <p>
            Legacy TURN credentials. Public calling is retired.
        </p>
        <div class="admin-form__row">
            <label>TURN Server URL<input name="turn_server_url" value="<?= e($secrets['turn_server_url']??'') ?>" placeholder="turn:example.com:3478"></label>
            <label>TURN Username<input name="turn_username" value="<?= e($secrets['turn_username']??'') ?>" placeholder="turnuser"></label>
        </div>
        <div class="admin-form__row">
            <label>TURN Credential<?php $credentialInput('turn_credential', isset($configuredCredentials['turn_credential'])); ?></label>
        </div>
        </section>
        <div class="connection-save">
            <p>Save all edited connections together. Cashfree saves separately. Leave credentials and tracking or reporting IDs blank to keep their saved values.</p>
            <p data-owner-changes role="status" hidden></p>
        <?php if ($configuredCredentials): ?>
        <details class="credential-removal">
            <summary>Remove saved credentials</summary>
            <p>Clear any visible value in its section, then select the field here and confirm removal. Revoke the original keys at the provider when rotating credentials.</p>
            <?php foreach ($configuredCredentials as $field=>$label): ?>
                <label><input type="checkbox" autocomplete="off" name="remove_credentials[]" value="<?= e($field) ?>"> <?= e($label) ?></label>
            <?php endforeach; ?>
        </details>
        <?php endif; ?>
        <?php if ($configuredCredentials || !empty($secrets['google_reporting_key'])): ?>
            <label data-confirm-removal><input type="checkbox" autocomplete="off" name="confirm_removal" value="1"> I confirm the selected removals and disconnections.</label>
        <?php endif; ?>
        <button class="btn btn-primary">Save Integrations</button>
        </div>
    </form>
</div>
<section class="admin-card" id="test-email" data-owner-area="Test email" tabindex="-1">
        <h2>Send a Test Email</h2>
        <p>
            Save your SMTP settings first, then send a real message through them. The result below
            reports the transport used and the exact server error if delivery fails.
        </p>
        <?php $mailTest = $_SESSION['mail_test_result'] ?? null; unset($_SESSION['mail_test_result']); ?>
        <?php if ($mailTest): ?>
            <div class="ai-probe-result <?= !empty($mailTest['ok']) ? 'is-verified' : 'is-unverified' ?>" role="status">
                <strong><?= $mailTest['ok'] ? 'Accepted for sending' : 'Failed' ?></strong>
                <?php if (!empty($mailTest['transport'])): ?>
                    <span>via <?= e($mailTest['transport']) ?></span>
                <?php endif; ?>
                <div><?= e($mailTest['message']) ?></div>
            </div>
        <?php endif; ?>
        <form class="admin-form" method="post" action="/admin/integrations/test-email">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <div class="admin-form__row">
                <label>Send To
                    <input type="email" name="test_email" required
                           value="<?= e($secrets['admin_notification_email'] ?? $secrets['mail_from_email'] ?? '') ?>"
                           placeholder="you@your-domain.com">
                </label>
            </div>
            <button class="btn btn-secondary">Send Test Email</button>
        </form>
</section>
<?php
$aiTest = $_SESSION['ai_test_result'] ?? null;
unset($_SESSION['ai_test_result']);
?>
<section class="admin-card ai-probe-card" id="test-ai" data-owner-area="AI diagnostic" tabindex="-1">
    <h2>Verify the AI connection</h2>
    <p class="ai-probe-copy">Run an independent diagnostic on a <a href="#model-settings">saved model</a>. Text mode verifies a fresh challenge; tool mode requires a real synthetic function call and its exact returned value. Neither test reads customer records, changes routing state, nor verifies all agent workflows.</p>
    <?php if (is_array($aiTest)): ?>
        <div class="ai-probe-result <?= !empty($aiTest['ok']) ? 'is-verified' : 'is-unverified' ?>" role="status">
            <strong><?= !empty($aiTest['ok']) ? 'Diagnostic verified' : 'Diagnostic not verified' ?></strong>
            <p><?= e((string)($aiTest['message'] ?? 'No diagnostic result.')) ?></p>
            <dl class="ai-probe-meta">
                <div><dt>Model</dt><dd><?= e((string)($aiTest['model'] ?? 'Unavailable')) ?></dd></div>
                <div><dt>Mode</dt><dd><?= e((string)($aiTest['mode'] ?? 'Unknown')) ?></dd></div>
                <div><dt>Elapsed</dt><dd><?= isset($aiTest['duration_ms']) ? e((string)$aiTest['duration_ms']).' ms' : 'Unavailable' ?></dd></div>
                <div><dt>Tool calls</dt><dd><?= e((string)($aiTest['tool_calls'] ?? 0)) ?></dd></div>
            </dl>
            <?php if (!empty($aiTest['trace_id'])): ?>
                <p class="ai-probe-copy">Trace: <code><?= e((string)$aiTest['trace_id']) ?></code></p>
            <?php endif; ?>
            <?php if (!empty($aiTest['steps']) && is_array($aiTest['steps'])): ?>
                <div class="table-responsive"><table class="admin-table">
                    <thead><tr><th>Step</th><th>Outcome</th><th>HTTP</th><th>Time</th></tr></thead>
                    <tbody><?php foreach ($aiTest['steps'] as $step): ?>
                        <tr><td><?= e((string)($step['kind']??'')) ?> · <?= e((string)($step['name']??'')) ?></td>
                            <td><?= e((string)($step['outcome']??'')) ?></td><td><?= isset($step['status']) ? e((string)$step['status']) : '—' ?></td>
                            <td><?= e((string)($step['duration_ms']??0)) ?> ms</td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <form class="admin-form" method="post" action="/admin/integrations/test-ai">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="admin-form__row">
            <label>Saved model
                <select name="probe_model">
                    <?php if (empty($probeTargets)): ?><option value="">Configured model</option><?php endif; ?>
                    <?php foreach (($probeTargets??[]) as $target): ?>
                        <option value="<?= e((string)$target) ?>"><?= e((string)$target) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Diagnostic
                <select name="probe_mode"><option value="text">Text response</option><option value="tools">Native tool round trip</option></select>
            </label>
        </div>
        <button class="btn btn-secondary" type="submit">Run diagnostic</button>
    </form>
</section>
<section class="admin-card" id="database-access" data-owner-area="Database access" tabindex="-1">
    <h2>Database access</h2>
    <p>The <code>/remotedb</code> endpoint authenticates with your MySQL password from <code>.env</code>.
            Historical service records remain owner-only. No separate database token is needed.</p>
</section>
</div>
</div>
<script src="/assets/owner-focus.js?v=<?= filemtime(app_path('assets/owner-focus.js')) ?>" defer></script>
