<div class="auth-page">
    <div class="auth-visual">
        <?php require __DIR__ . '/../partials/account-landscape.php'; ?>
        <p class="auth-greeting">Secure your account</p>
        <p>Choose a password you do not use on other sites.</p>
    </div>
    <div class="auth-form-container">
        <div class="auth-card">
            <h1>Reset password</h1>
            <p>Use at least 6 characters and enter the same password in both fields.</p>
            <form method="post" action="/reset-password" class="auth-form">
                <?php $csrf = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(16)); ?>
                <input type="hidden" name="_csrf" value="<?= $csrf ?>">
                <input type="hidden" name="token" value="<?= e($token ?? '') ?>">
                <div class="form-group">
                    <label for="new-password">New password</label>
                    <input id="new-password" autocomplete="new-password" type="password" name="password" required minlength="6">
                </div>
                <div class="form-group">
                    <label for="confirm-password">Confirm password</label>
                    <input id="confirm-password" autocomplete="new-password" type="password" name="password_confirm" required minlength="6">
                </div>
                <button type="submit" class="btn btn-primary btn-block">Update password</button>
            </form>
            <div class="auth-footer">
                <a href="/forgot-password">Request a new reset link</a>
                <a href="/contact">Contact support</a>
            </div>
        </div>
    </div>
</div>
