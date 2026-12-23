<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('BAPX_TEST_MODE') !== '1') exit(2);
$uri = $argv[1] ?? '';
$path = parse_url($uri, PHP_URL_PATH);
parse_str(parse_url($uri, PHP_URL_QUERY) ?? '', $_GET);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = $uri;
$_SERVER['HTTP_HOST'] = 'reading.test';
require __DIR__.'/../../app/bootstrap.php';
$_SESSION['csrf_token'] = 'fixture-token';
if ($path === '/contact') {
    // Only the consultation catalogue needs stored data in this synthetic contact view.
    final class ReadingFeeStore {
        public function read(string $collection): array { return []; }
        public function find(string $collection, string $id): ?array {
            if ($collection !== 'settings' || $id !== 'app_settings') return null;
            $fee = App\Services\ConsultationFeeService::normalize([
                'title'=>'First consultation', 'currency'=>'USD', 'amount'=>'125',
                'min_minutes'=>'30', 'max_minutes'=>'30', 'status'=>'published',
            ], 'intro');
            return ['id'=>$id, 'consultation_fees'=>[$fee]];
        }
    }
    class_alias(ReadingFeeStore::class, App\Services\DatabaseService::class);
}
$settings = [
    'module_blog'=>$path === '/blog/disabled' ? '0' : '1',
    'id'=>'app_settings', 'clinic_phones'=>['+12025550123'], 'clinic_whatsapp'=>[],
];
if (in_array($path, ['/support', '/blog/missing'], true)) {
    // Exercise published channels even when the source export has no reference identity.
    $profile = [
        'name'=>'Fixture Studio', 'short_name'=>'Studio', 'admin_name'=>'Studio staff',
        'organization_type'=>'Organization', 'youtube_url'=>'https://www.youtube.com/@fixture-studio',
    ];
    if ($path === '/support') {
        $profile['instagram_url'] = 'https://www.instagram.com/fixture_studio/';
        $profile['facebook_url'] = 'https://www.facebook.com/fixture.studio';
    }
    $profile += array_fill_keys(array_keys(App\Services\SiteProfileService::FIELDS), '');
    $settings['site_profile'] = App\Services\SiteProfileService::transition($settings, 'save_draft', $profile);
    $settings['site_profile'] = App\Services\SiteProfileService::transition($settings, 'publish');
}
(new ReflectionProperty(App\Services\SettingsService::class, 'cache'))->setValue(null, $settings);
if (in_array($path, ['/privacy', '/terms', '/ai-assistants', '/about'], true)) {
    (new App\Router(require app_path('app/routes.php')))->dispatch('GET', $path);
    exit;
}
$view = match ($path) {
    '/' => 'home', '/contact' => 'contact', '/support' => 'support', '/missing', '/blog/missing', '/blog/disabled' => '404',
    '/pages/unavailable' => 'cms-page',
    '/campaigns' => 'campaigns', '/blog', '/blog/category/wellness' => 'blog',
    '/blog/example' => 'blog-post', default => exit(2),
};
$document = null;
$subject = ''; $success = false; $otpAvailable = true; $consultant = '';
$consultants = [['name'=>'Test Practitioner', 'speciality'=>'General practice']];
$teamUnavailable = $programsUnavailable = false;
$foundationCustomersMin = 0;
$pages = $therapyProducts = [
    ['id'=>'service','slug'=>'first-coaching','title'=>'Coaching','summary'=>'Individual support','homepage_program'=>true,'program_duration'=>'6 weeks',
        'payment_enabled'=>true,'payment_fee_paise'=>123405,'image_url'=>'/assets/images/nebo-garden.webp'],
    ['id'=>'other','slug'=>'mentoring','title'=>'Mentoring','summary'=>'Group support','image_url'=>'/assets/images/nebo-garden.webp'],
];
$programs = App\Services\CampaignPageService::homepagePrograms([
    ['status'=>'published','program_area'=>'fertility','program_area_label'=>'Fertility','program_order'=>1,
        'title'=>'Fertility & Preconception Wellness','program_duration'=>'Personalised duration',
        'summary'=>'Support your reproductive health through personalised nutrition and lifestyle management.'] + $pages[0],
    ['status'=>'published','program_area'=>'lifestyle','program_area_label'=>'Lifestyle','program_order'=>2,
        'homepage_program'=>true,'program_duration'=>''] + $pages[1],
]);
$slug = 'example';
$meta = ['slug'=>$slug, 'title'=>'Example article', 'category'=>'wellness', 'excerpt'=>'A published guide.'];
$posts = [$meta];
$categories = [['name'=>'Wellness Insights','slug'=>'wellness']];
$activeCategory = $path === '/blog/category/wellness' ? 'wellness' : null;
$categoryName = $activeCategory ? 'Wellness Insights' : null;
$content = (new App\Services\MarkdownRenderer())->render("## Start\n\nText\n\n## More information\n\nText\n\n## Finish\n\nEnd");
$pageTitle = 'Guest fixture'; $metaDescription = ''; $metaRobots = 'noindex'; $seo = [];
$viewFile = app_path('views/public/'.$view.'.php');
require app_path('views/layouts/app.php');
