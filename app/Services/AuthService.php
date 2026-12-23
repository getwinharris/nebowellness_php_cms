<?php
namespace App\Services;

final class AuthService {
    public function user(): ?array {
        return $_SESSION['user'] ?? null;
    }

    /** Resolve only a public programme. An unavailable catalogue must never break sign-in. */
    public static function programme(mixed $slug): ?array {
        if (!is_string($slug) || strlen($slug) > 200 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            return null;
        }
        try {
            if (empty((new SettingsService())->strictModules()['campaigns'])) return null;
            $page = (new CampaignPageService())->findPublished($slug);
            if ($page === null || !is_string($page['title'] ?? null)) return null;
            return [
                'slug' => $slug,
                'title' => $page['title'],
                'query' => '?programme=' . rawurlencode($slug),
                'url' => '/campaigns/' . rawurlencode($slug) . '#campaign-enquiry',
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    public static function landingPage(array $user, mixed $slug = null, bool $registered = false): string {
        $return=$_SESSION['intake_return']??[];
        if (($user['role']??'')==='customer' && ($return['expires']??0)>time() && !$slug && preg_match('/^[a-f0-9]{24}$/D',$return['visit']??'')) {
            unset($_SESSION['intake_return']);
            return '/account/intake?visit='.$return['visit'];
        }
        return match ($user['role'] ?? '') {
            'admin' => '/admin',
            'customer' => self::programme($slug)['url'] ?? ($registered ? '/' : '/account/dashboard'),
            default => '/',
        };
    }

    public function requireUser(): void {
        if (!$this->user()) {
            header('Location: /login');
            exit;
        }
    }

    public function requireAdmin(): void {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        $user = $this->user();
        if (!$user) {
            header('Location: /login');
            exit;
        }
        if (($user['role'] ?? '') !== 'admin' && empty($user['is_admin'])) {
            $_SESSION['flash'] = ['message' => 'Admin access required.', 'type' => 'warning'];
            header('Location: /');
            exit;
        }
    }

    public function requireConsultant(): void {
        $user = $this->user();
        if (!$user) { header('Location: /login'); exit; }
        if (($user['role'] ?? '') !== 'consultant') { $_SESSION['flash']=['message'=>'Consultant access required.','type'=>'warning']; header('Location: /'); exit; }
    }
}
