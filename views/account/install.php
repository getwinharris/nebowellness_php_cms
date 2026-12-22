<div class="account-layout">
        <?php require __DIR__ . '/_nav.php'; ?>
        <div class="account-content account-install">
            <header class="account-install__header">
                <span class="eyebrow">Your account</span>
                <h1>Install <?= e($__profile['name']) ?></h1>
                <p>Open your account directly from your home screen or desktop.</p>
            </header>

            <section class="account-install__status" aria-live="polite" data-pwa-state="checking" data-app-name="<?= e($__profile['name']) ?>">
                <span class="account-install__status-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
                </span>
                <div>
                    <strong id="pwa-status-title" tabindex="-1">Install from your browser</strong>
                    <p id="pwa-status-copy">Use the instructions below for your device.</p>
                </div>
                <div class="account-install__actions">
                    <button class="btn btn-primary" id="pwa-install-action" type="button" hidden>Install App</button>
                    <span class="account-install__fallback-note" id="pwa-fallback-note" hidden>Choose Install app in the browser menu</span>
                </div>
            </section>

            <div class="account-install__instructions">
                <section>
                    <h2>Android, Chrome, or Edge</h2>
                    <ol>
                        <li>Open the browser menu or select the install icon in the address bar.</li>
                        <li>Choose <strong>Install app</strong> or <strong>Add to Home screen</strong>.</li>
                        <li>Confirm the installation.</li>
                    </ol>
                </section>
                <section>
                    <h2>iPhone or iPad</h2>
                    <ol>
                        <li>Open this page in Safari.</li>
                        <li>Select <strong>Share</strong>, then <strong>Add to Home Screen</strong>.</li>
                        <li>Select <strong>Add</strong>.</li>
                    </ol>
                </section>
            </div>

            <p class="account-install__note">Installation does not create another account. Sign in with the same details, and use Logout when you finish on a shared device.</p>
        </div>
</div>

<script src="/assets/account-install.js?v=<?= filemtime(app_path('assets/account-install.js')) ?>" defer></script>
