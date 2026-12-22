<div class="auth-page">
    <div class="auth-visual">
        <?php require __DIR__ . '/../partials/account-landscape.php'; ?>
        <p class="auth-greeting">Recover access</p>
        <p>Use the link in your email to choose a new password.</p>
    </div>
    <div class="auth-form-container">
        <div class="auth-card">
            <h1>Forgot your password?</h1>
            <p>Enter your account email to request a reset link.</p>
            <form method="post" action="/forgot-password" class="auth-form">
                <?php $csrf = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(16)); ?>
                <input type="hidden" name="_csrf" value="<?= $csrf ?>">
                <div class="form-group">
                    <label for="recovery-email">Email address</label>
                    <input id="recovery-email" autocomplete="email" type="email" name="email" required placeholder="name@example.com">
                </div>
                <button type="submit" class="btn btn-primary btn-block">Send reset link</button>
            </form>
            <div class="auth-footer">
                <a href="/login">Back to sign in</a>
            </div>
        </div>
    </div>
</div>
