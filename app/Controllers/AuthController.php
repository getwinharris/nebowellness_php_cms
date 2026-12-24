<?php
namespace App\Controllers;
use App\Services\{AuthService,EnvService,SecretService,DatabaseService,GoogleCustomerAuthService,PasswordResetService,MailQueueService};
use App\Integrations\GoogleOAuth\GoogleOAuthClient;
final class AuthController extends BaseController {
  public function googleRedirect(): void {
    $slug = $_GET['programme'] ?? null;
    if (!empty($_SESSION['user'])) $this->redirect(AuthService::landingPage($_SESSION['user'], $slug));
    $programme = AuthService::programme($slug);
    $s = (new SecretService())->all();
    if (empty($s['google_client_id']) || empty($s['google_client_secret'])) {
      $this->flash('Google login is not configured yet.', 'warning');
      $this->redirect('/login' . ($programme['query'] ?? ''));
    }
    $transaction = [
      'state'=>bin2hex(random_bytes(32)), 'nonce'=>bin2hex(random_bytes(32)),
      'redirect_uri'=>GoogleCustomerAuthService::callbackUri(), 'issued_at'=>time(),
    ];
    unset($_SESSION['google_link']);
    // Keep this internal choice with the one-time attempt, never in the provider URL.
    if ($programme !== null) $transaction['programme'] = $programme['slug'];
    $_SESSION['google_oauth'] = $transaction;
    $client = new GoogleOAuthClient($s['google_client_id'], $s['google_client_secret']);
    $this->redirect($client->authorizationUrl($transaction['redirect_uri'], $transaction['state'], $transaction['nonce']));
  }

  public function callback(): void {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    if (is_string($_GET['state'] ?? null) && str_starts_with($_GET['state'],'ga-')) {
      (new AuthService())->requireAdmin();
      try {
        $store = new SecretService();
        $settings = $store->all(true,$revision);
        $client = new \App\Integrations\GoogleSiteKit\GoogleSiteKitClient();
        $changes = $client->complete($settings,$revision,$_SESSION,$_GET,time());
        $store->save($changes,$revision);
        unset($_SESSION['google_report_cache']);
        (new \App\Services\AuditLogService())->record('connect','integrations','analytics');
        $this->flash('Google Analytics access verified.','success');
      } catch (\Throwable) {
        $this->flash('Analytics was not connected. Check Viewer access, the property ID and the Analytics Data API, then try again.','error');
      }
      $this->redirect('/admin#traffic');
    }
    $transaction = GoogleCustomerAuthService::consumeState($_SESSION, $_GET['state'] ?? null, time());
    if (!empty($_SESSION['user'])) $this->redirect('/login');
    if ($transaction === null) {
      $this->flash('Google sign-in expired or was invalid. Please try again.', 'error');
      $this->redirect('/login');
    }
    $slug = $transaction['programme'] ?? null;
    $query = AuthService::programme($slug)['query'] ?? '';
    $code = $_GET['code'] ?? null;
    if (isset($_GET['error']) || !is_string($code) || $code === '') {
      $this->flash('Google sign-in was not completed. You can sign in with your password.', 'info');
      $this->redirect('/login' . $query);
    }
    try {
      $s = (new SecretService())->all();
      if (empty($s['google_client_id']) || empty($s['google_client_secret'])) {
        throw new \RuntimeException('Google sign-in is not configured.');
      }
      $client = new GoogleOAuthClient($s['google_client_id'], $s['google_client_secret']);
      $identity = $client->exchange($code, $transaction['redirect_uri'], $transaction['nonce']);
      $store = new DatabaseService();
      // SettingsService falls back on read failure. A failed owner lookup must instead stop OAuth.
      $ownerEmails = $this->ownerEmails($store);
      $users = $store->read('users');
      $user = GoogleCustomerAuthService::linkedSession($identity, $users, $ownerEmails);
    } catch (\Throwable) {
      $this->flash('Google sign-in is temporarily unavailable. Please try again or use your password.', 'error');
      $this->redirect('/login' . $query);
    }
    if ($user === null) {
      $_SESSION['google_link'] = ['identity'=>$identity, 'expires_at'=>time() + 600];
      if (GoogleCustomerAuthService::canBind($identity, $users, $ownerEmails, null)) {
          $this->flash('Complete registration to use Google with your customer account.', 'info');
          $this->redirect('/register' . $query);
      }
      $this->flash('Sign in with your password to link an eligible customer account.', 'info');
      $this->redirect('/login' . $query);
    }

    // A session is issued only after finding a durable, eligible Google binding.
    $this->startSession($user);
    $this->flash('Signed in.', 'success');
    $this->redirect(AuthService::landingPage($user, $slug));
  }

 public function logout(): void {
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
   $params = session_get_cookie_params();
   setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
  }
  session_destroy();
  session_start();
  $this->flash('You are signed out.','info');
  $this->redirect('/login');
 }
  public function register(): void {
     $slug = $_GET['programme'] ?? null;
     if (!empty($_SESSION['user'])) $this->redirect(AuthService::landingPage($_SESSION['user'], $slug));
     $this->seoKey = 'register';
     $secrets = (new SecretService())->all();
     $this->render('public/register', [
         'programme'=>AuthService::programme($slug),
         'googleAuthEnabled'=>!empty($secrets['google_client_id']) && !empty($secrets['google_client_secret']),
         'pendingGoogleEmail'=>GoogleCustomerAuthService::pending($_SESSION, time())['email'] ?? '',
     ]);
  }
  private function retryAuth(string $path): never {
    $programme = AuthService::programme($_GET['programme'] ?? null);
    $this->redirect($path . ($programme['query'] ?? ''));
  }

  // Apply the same minimum when registering or resetting. Existing sign-ins are unaffected.
  private static function validNewPassword(mixed $password): bool {
    return is_string($password) && !str_contains($password, "\0") && preg_match('/\A.{6}/us', $password) === 1;
  }

  public function registerPost(): void {
    $this->validateCsrf();
    $this->checkRateLimit('register', 3, 300);
    $email = trim($_POST['email'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $pincode = trim($_POST['pincode'] ?? '');
    if ($password === '' || $email === '' || $name === '' || $phone === '' || $address === '' || $city === '' || $pincode === '') { $this->flash('Account and address fields are required.','error'); $this->retryAuth('/register'); }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $this->flash('Invalid email address.','error'); $this->retryAuth('/register'); }
    if ($password !== $confirm) { $this->flash('Passwords do not match.','error'); $this->retryAuth('/register'); }
    if (!self::validNewPassword($password)) {
        $this->flash('Use a password with at least 6 characters.', 'error');
        $this->retryAuth('/register');
    }
    if (empty($_POST['accept_terms'])) { $this->flash('You must accept the Terms of Service and Privacy Policy to register.','error'); $this->retryAuth('/register'); }
    $store = new DatabaseService();
    $users = $store->read('users');
    foreach ($users as $u) { if (strcasecmp((string)($u['email'] ?? ''), $email) === 0) { $this->flash('Email already registered.','error'); $this->retryAuth('/login'); } }
    $linkGoogle = !empty($_POST['link_google']);
    if ($linkGoogle) {
        $identity = GoogleCustomerAuthService::pending($_SESSION, time());
        if (!$identity || strcasecmp($identity['email'], $email) !== 0
            || !GoogleCustomerAuthService::canBind($identity, $users, $this->ownerEmails($store), null)) {
            $this->flash('Google could not be linked. Restart Google sign-in or register with your password.', 'error');
            $this->retryAuth('/register');
        }
    }
    $id = bin2hex(random_bytes(8));
    $role = 'customer';
    $record = ['id'=>$id,'email'=>$email,'name'=>$name,'role'=>$role,'password_hash'=>password_hash($password,PASSWORD_DEFAULT),'accepted_terms_at'=>date('c')];
    if ($linkGoogle) $record['google_subject'] = $identity['sub'];
    try {
        $store->registerCustomer($record, ['address_name'=>'Home','name'=>$name,'phone'=>$phone,'address'=>$address,'city'=>$city,'pincode'=>$pincode,'is_default'=>true]);
    } catch (\DomainException) {
        $this->flash('Email already registered. Sign in with your password.', 'info');
        $this->retryAuth('/login');
    } catch (\Throwable) {
        $this->flash('Registration could not be confirmed. Please try signing in or retry registration.', 'error');
        $this->retryAuth('/register');
    }
    $this->startSession(['sub'=>$id,'email'=>$email,'name'=>$name,'role'=>$role]);
    try {
        (new MailQueueService())->enqueue('welcome', $email, 'Welcome to ' . (new \App\Services\SiteProfileService())->published()['name'],
            '<p>Hello ' . e($name) . ',</p><p>Your account is ready. You can manage your details and review service requests in your dashboard.</p>'
            . \App\Services\MailQueueService::button('Open your dashboard', $this->siteUrl('/account/dashboard')));
    } catch (\Throwable) {}
    $this->flash('Registered and signed in.','success');
    $this->redirect(AuthService::landingPage($_SESSION['user'], $_GET['programme'] ?? null, registered: true));
 }
  private function startSession(array $user): void {
    if (!session_regenerate_id(true)) {
        $this->flash('Could not start a sign-in session. Please try again.', 'error');
        $this->retryAuth('/login');
    }
    unset($_SESSION['google_link'], $_SESSION['google_oauth'], $_SESSION['agent_conversations']);
    $_SESSION['user'] = $user;
  }

  private function ownerEmails(DatabaseService $store): array {
    return [...array_column($store->read('settings'), 'admin_email'), getenv('ADMIN_EMAIL') ?: ''];
  }

  private function bindGoogle(DatabaseService $store, array $user, ?array $identity): void {
    try {
        if (!$identity) {
            throw new \DomainException();
        }
        $store->bindCustomerGoogle($identity, $user['id'], \App\Services\ResourceService::revision($user));
    } catch (\Throwable) {
        $this->flash('Google was not linked. You can use your password or restart Google sign-in.', 'error');
        $this->retryAuth('/login');
    }
  }
  public function loginPost(): void {
    $this->validateCsrf();
    $this->checkRateLimit('login', 5, 60);
    $email = trim($_POST['identifier'] ?? $_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($email === '' || $password === '') { $this->flash('Username or email and password required.','error'); $this->retryAuth('/login'); }
    $admin = (new EnvService())->adminCredentials();
    if ($admin['email'] !== '' && $admin['password'] !== '' && $email === $admin['email']) {
        if (EnvService::matchesAdminPassword($password, $admin['password'])) {
            if (!str_starts_with($admin['password'], '$') && ($admin['source'] ?? '') === 'settings') {
                (new EnvService())->saveAdminCredentials(['admin_password' => $password]);
            }
            $this->startSession(['sub'=>'env-admin','email'=>$admin['email'],'name'=>$admin['username'] ?: 'Admin','role'=>'admin']);
            try { (new MailQueueService())->enqueueLoginNotification($admin['email'], $admin['username'] ?: 'Admin', 'admin'); }
            catch (\Throwable $e) { error_log('Login notification failed: ' . $e->getMessage()); }
            $this->flash('Signed in.','success');
            $this->redirect('/admin');
        }
    }
    $store = new DatabaseService();
    $users = $store->read('users');
    foreach ($users as $u) {
        $matches = strcasecmp((string)($u['email'] ?? ''), $email) === 0 || strcasecmp((string)($u['username'] ?? ''), $email) === 0;
        if ($matches && !empty($u['password_hash']) && password_verify($password,$u['password_hash'])) {
            if (($u['role'] ?? '') === 'consultant') { $this->flash('Consultant access is managed by the site administrator.','info'); $this->retryAuth('/login'); }
            if (!empty($_POST['link_google'])) {
                $this->bindGoogle($store, $u, GoogleCustomerAuthService::pending($_SESSION, time()));
            }
            $this->startSession(['sub'=>$u['id'],'email'=>$u['email'] ?? '','username'=>$u['username'] ?? '','name'=>$u['name'] ?? '','role'=>$u['role'] ?? (!empty($u['is_admin']) ? 'admin' : 'customer'),'consultant_slug'=>$u['consultant_slug'] ?? '','must_change_password'=>(bool)($u['must_change_password'] ?? false)]);
            $this->flash('Signed in.','success');
            session_write_close();
            $this->redirect(AuthService::landingPage($_SESSION['user'], $_GET['programme'] ?? null));
        }
    }
    $this->flash('Invalid credentials.','error');
    error_log(sprintf('Failed login attempt for %s from %s', $email, $_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    $this->retryAuth('/login');
  }
  public function forgotPassword(): void {
     $this->seoKey = 'forgot-password';
     $this->render('public/forgot-password');
  }
  public function forgotPasswordPost(): void {
    $this->validateCsrf();
    $this->checkRateLimit('forgot-password', 3, 120);
    $email = trim($_POST['email'] ?? '');
    if ($email !== '') {
        $token = (new PasswordResetService())->createToken($email);
        if ($token) {
            // The link is emailed, never rendered. Showing it would hand any visitor a
            // working reset for an address they do not control.
            $link = $this->siteUrl('/reset-password?token=' . urlencode($token));
            try {
                (new MailQueueService())->enqueue('password_reset', $email, 'Reset your account password',
                    '<p>We received a request to reset your password.</p>'
                    . \App\Services\MailQueueService::button('Reset your password', $link)
                    . '<p>If you did not request this, you can ignore this email.</p>');
            } catch (\Throwable) {}
        }
    }
    // Identical response either way, so the form cannot be used to discover which
    // addresses are registered.
    $this->flash('If this email is registered, a reset link has been sent.','info');
    $this->redirect('/forgot-password');
  }
  public function resetPassword(): void {
     // The link may contain a single-use reset token, even on the retry path.
     header('Cache-Control: private, no-store');
     header('Referrer-Policy: no-referrer');
     $this->seoKey = 'reset-password';
     $this->render('public/reset-password', ['token' => $_GET['token'] ?? '']);
 }
  public function resetPasswordPost(): void {
    $this->validateCsrf();
    $this->checkRateLimit('reset-password', 3, 120);
    $token = trim($_POST['token'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';
    if ($password === '' || $password !== $confirm) {
        $this->flash('Passwords do not match.','error');
        $this->redirect('/reset-password?token=' . urlencode($token));
    }
    if (!self::validNewPassword($password)) {
        $this->flash('Use a password with at least 6 characters.', 'error');
        $this->redirect('/reset-password?token=' . urlencode($token));
    }
    $resetEmail = (new PasswordResetService())->emailForToken($token);
    if ((new PasswordResetService())->resetPassword($token, $password)) {
        // Confirm the change to the account holder. If the reset was not theirs, this
        // is the only signal they get that someone else changed their password.
        if ($resetEmail !== '' && filter_var($resetEmail, FILTER_VALIDATE_EMAIL)) {
            try {
                (new MailQueueService())->enqueue('password_changed', $resetEmail,
                    'Your account password was changed',
                    '<p>Your account password was just changed.</p>'
                    . '<p>If this was not you, '
                    . '<a href="' . e($this->siteUrl('/contact')) . '">contact us immediately</a>.</p>');
            } catch (\Throwable $e) { error_log('Password change mail failed: ' . $e->getMessage()); }
        }
        $this->flash('Password updated. Please sign in.','success');
        $this->redirect('/login');
    }
    $this->flash('Reset link is invalid or expired.','error');
    $this->redirect('/forgot-password');
 }
}
