<div class="auth-page auth-register">
    <div class="auth-visual">
        <?php require __DIR__ . '/../partials/account-landscape.php'; ?>
        <p class="auth-greeting">Stay connected</p>
        <p>Review your requests and check for updates in one place.</p>
    </div>
    <div class="auth-form-container">
        <div class="auth-card">
            <h1>Create an account</h1>
            <?php if (isset($programme)): ?>
                <p>After signing in, you’ll return to <a href="<?= e($programme['url']) ?>"><?= e($programme['title']) ?></a> to complete your enquiry.</p>
            <?php else: ?>
                <p>Manage your requests with <?= e($__profile['short_name']) ?>.</p>
            <?php endif; ?>
            <form method="post" action="/register<?= e($programme['query'] ?? '') ?>" class="auth-form">
                <?php $csrf = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(16)); ?>
                <input type="hidden" name="_csrf" value="<?= $csrf ?>">
                <div class="form-group">
                    <label for="register-name">Full name</label>
                    <input type="text" id="register-name" name="name" autocomplete="name" required placeholder="Your full name">
                </div>
                <div class="form-group">
                    <label for="register-email">Email address</label>
                    <input type="email" id="register-email" name="email" autocomplete="email" value="<?= e($pendingGoogleEmail ?? '') ?>" required placeholder="name@example.com">
                </div>
                <div class="form-group">
                    <label for="register-phone">Phone</label>
                    <input type="tel" id="register-phone" name="phone" autocomplete="tel" required placeholder="Phone number">
                </div>
                <div class="form-group auth-address">
                    <label for="register-address">Street address</label>
                    <textarea id="register-address" name="address" autocomplete="street-address" required rows="2" placeholder="Door no, street, area"></textarea>
                </div>
                <div class="auth-form__row">
                    <div class="form-group"><label for="register-city">City</label><input type="text" id="register-city" name="city" autocomplete="address-level2" required placeholder="City"></div>
                    <div class="form-group"><label for="register-pincode">Postal code</label><input type="text" id="register-pincode" name="pincode" autocomplete="postal-code" required placeholder="Postal code"></div>
                </div>
                <div class="form-group">
                    <label for="register-password">Password <span class="auth-hint">(6+ characters)</span></label>
                    <input type="password" id="register-password" name="password" autocomplete="new-password" required minlength="6">
                </div>
                <div class="form-group">
                    <label for="register-password_confirm">Confirm password</label>
                    <input type="password" id="register-password_confirm" name="password_confirm" autocomplete="new-password" required minlength="6">
                </div>
                <div class="form-group form-check">
                    <label class="checkbox-label">
                        <input type="checkbox" name="accept_terms" required>
                        <span>I accept the <a href="/terms" target="_blank" rel="noopener">Terms of Service</a> and <a href="/privacy" target="_blank" rel="noopener">Privacy Policy</a></span>
                    </label>
                </div>
                <?php if (!empty($pendingGoogleEmail)): ?>
                <label class="checkbox-label"><input type="checkbox" name="link_google" value="1"> Enable Google sign-in for <?= e($pendingGoogleEmail) ?></label>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary btn-block">Create account</button>
            </form>
            <?php if (!empty($googleAuthEnabled) && empty($pendingGoogleEmail)): ?>
            <a href="/auth/google<?= e($programme['query'] ?? '') ?>" class="btn-google">Continue with Google</a>
            <?php endif; ?>
            <div class="auth-footer">
                <a href="/login<?= e($programme['query'] ?? '') ?>">Sign in to an existing account</a>
            </div>
        </div>
    </div>
</div>
