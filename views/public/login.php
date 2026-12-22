<div class="auth-page">
    <div class="auth-visual">
        <?php require __DIR__ . '/../partials/account-landscape.php'; ?>
        <p class="auth-greeting">Welcome back</p>
        <p>Check your requests and follow up with our team.</p>
    </div>
    <div class="auth-form-container">
        <div class="auth-card">
            <h1>Sign in</h1>
            <?php if (isset($programme)): ?>
                <p>After signing in, you’ll return to <a href="<?= e($programme['url']) ?>"><?= e($programme['title']) ?></a> to complete your enquiry.</p>
            <?php else: ?>
                <p>Use your <?= e($__profile['short_name']) ?> account.</p>
            <?php endif; ?>
            <form method="post" action="/login<?= e($programme['query'] ?? '') ?>" class="auth-form">
                <?php $csrf = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(16)); ?>
                <input type="hidden" name="_csrf" value="<?= $csrf ?>">
                <div class="form-group">
                    <label for="login-identifier">Username or email</label>
                    <input type="text" id="login-identifier" name="identifier" value="<?= e($pendingGoogleEmail ?? '') ?>" required autocomplete="username" autocapitalize="none" spellcheck="false">
                </div>
                <div class="form-group auth-login-password">
                    <label for="login-password">Password</label>
                    <input type="password" id="login-password" name="password" required autocomplete="current-password">
                    <a href="/forgot-password">Forgot your password?</a>
                </div>
                <?php if (!empty($pendingGoogleEmail)): ?>
                <label class="checkbox-label"><input type="checkbox" name="link_google" value="1"> Link Google sign-in for <?= e($pendingGoogleEmail) ?></label>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary btn-block">Sign in</button>
            </form>
            <?php if (!empty($googleAuthEnabled) && empty($pendingGoogleEmail)): ?>
            <div class="auth-divider">or</div>
            <a href="/auth/google<?= e($programme['query'] ?? '') ?>" class="btn-google">
                <svg width="18" height="18" viewBox="0 0 24 24"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.1z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/><path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/></svg>
                Sign in with Google
            </a>
            <?php endif; ?>
            <div class="auth-footer">
                <span>New here?</span>
                <a href="/register<?= e($programme['query'] ?? '') ?>">Create an account</a>
            </div>
        </div>
    </div>
</div>
