<?php
namespace App\Controllers;
use App\Integrations\Cashfree\CashfreeClient;
use App\Services\{AppointmentService,BookingSchedule,BookingVerificationService,ConsultationFeeService,DatabaseService,AuthService,BlogService,CampaignPageService,ConsultantService,ProductService,CategoryService,SecretService,SeoService,ContactService,ReviewService,MarkdownRenderer,PublicDiscoveryService,SettingsService,SiteProfileService};
final class PublicController extends BaseController {
    
    public function home(): void {
        $this->detectApiRequest();
        header('Vary: Accept', false);
        header('Link: </openapi.json>; rel="service-desc"; type="application/json"', false);
        header('Link: </ai-assistants>; rel="help"; type="text/html"', false);
        header('Link: </llms.txt>; rel="describedby"; type="text/plain"', false);
        if (PublicDiscoveryService::prefersMarkdown($_SERVER['HTTP_ACCEPT'] ?? '')) {
            PublicDiscoveryService::sendHome((new SettingsService())->modules());
            return;
        }
        $this->seoKey = 'home';
        $consultants = [];
        $teamUnavailable = false;
        try { $consultants = (new ConsultantService())->all(); }
        catch (\Throwable $error) {
            $teamUnavailable = true;
            error_log('Home consultant profiles unavailable: ' . $error->getMessage());
        }
        $therapyProducts = [];
        $programs = [];
        $programsUnavailable = false;
        $programsEnabled = module_on('campaigns');
        if ($programsEnabled) {
            try {
                $pages = (new CampaignPageService())->newestPublished();
                $programs = CampaignPageService::homepagePrograms($pages);
                $therapyProducts = array_slice($pages, 0, 3);
            } catch (\Throwable $error) {
                $programsUnavailable = true;
                error_log('Home programmes unavailable: ' . $error->getMessage());
            }
        }
        $this->seoOverrides['json_ld'] = SeoService::jsonLdScript(PublicDiscoveryService::homeSchema($programs, $consultants));
        $this->render('public/home', ['consultants' => $consultants, 'teamUnavailable' => $teamUnavailable, 'therapyProducts' => $therapyProducts, 'programs' => $programs, 'programsUnavailable' => $programsUnavailable, 'programsEnabled' => $programsEnabled, 'foundationCustomersMin' => (new SettingsService())->foundationCustomersMin()]);
    }

    public function about(): void { 
        $this->detectApiRequest();
        $this->seoKey = 'about';
        $this->render('public/about'); 
    }

    public function spiritual(): void {
        $this->redirect('/about', 301);
    }
    
    public function terms(): void { 
        $this->detectApiRequest();
        $this->seoKey = 'terms';
        $this->render('public/terms', ['document' => $this->markdownDocument(SiteProfileService::contentPath('legal/terms.md'))]);
    }
    
    public function countPage(): void {
        $this->isApiRequest = true;
        header('Cache-Control: no-store');
        $this->validateCsrf();
        if (($_SERVER['HTTP_SEC_GPC'] ?? '') === '1' || ($_SERVER['HTTP_DNT'] ?? '') === '1') {
            $this->jsonResponse(['counted'=>false]);
        }
        $event = \App\Services\PageMetricsService::consume($_SESSION,$_POST,time());
        if (!$event) $this->jsonResponse(['counted'=>false]);
        $this->checkRateLimit('audience-count', 90, 60);
        session_write_close();
        try {
            \App\Services\PageMetricsService::increment(new DatabaseService(), ...$event);
        } catch (\Throwable) {
            $this->jsonResponse(['counted'=>false],503);
        }
        $this->jsonResponse(['counted'=>true]);
    }

    public function privacy(): void { 
        $this->detectApiRequest();
        $this->seoKey = 'privacy';
        $this->render('public/privacy', ['document' => $this->markdownDocument(SiteProfileService::contentPath('legal/privacy.md'))]);
    }
    
    private function bookingOwner(): string {
        return $_SESSION['booking_owner'] ??= bin2hex(random_bytes(24));
    }

    private function currentBooking(bool $includeExpiredPayment = false): ?array {
        if (empty($_SESSION['booking_id'])) return null;
        $row = (new DatabaseService())->find('appointments', $_SESSION['booking_id']);
        if (!$row || !hash_equals((string)($row['booking_owner'] ?? ''), $this->bookingOwner())) return null;
        if (($row['status'] === 'held' || (!$includeExpiredPayment && $row['status'] === 'payment_pending')) && $row['expires'] <= time()) return null;
        return $row['status'] === 'cancelled' ? null : $row;
    }

    private function publicBooking(array $row): array {
        if ($row['status']==='confirmed') {
            try {
                $key=\App\Services\MailQueueService::messageId('appointment_confirmed',$row['id']);
                $row['email_status']=(new DatabaseService())->find('mail_queue',$key)['status']??'unknown';
            } catch (\Throwable) { $row['email_status']='unknown'; }
        }
        return array_intersect_key($row, array_flip(['email_status','id','status','expires','preferred_date','preferred_time','service_id',
            'service_title','timezone','visit_mode','fee_minor','currency','start','end','payment_enabled']));
    }

    public function book(): void {
        header('Cache-Control: private, no-store');
        $this->seoOverrides = ['title'=>'Book a consultation', 'description'=>'Choose your consultation and an available appointment time.'];
        $booking = ['fees'=>[], 'current'=>null, 'error'=>'', 'verification'=>'none'];
        try {
            $settings = (new ConsultationFeeService())->settings();
            $schedule = BookingSchedule::fromSettings($settings);
            $catalogue = AppointmentService::catalogue($settings);
            $current = $this->currentBooking(true);
            $booking['notice'] = $_SESSION['booking_notice'] ?? '';
            $booking['verify'] = $current && ($_SESSION['booking_verify'] ?? '') === $current['id'];
            unset($_SESSION['booking_notice'], $_SESSION['booking_verify']);
            $booking['current'] = $current ? $this->publicBooking($current) : null;
            $booking['address'] = (new SiteProfileService())->published()['address'] ?? '';
            $booking['timezone'] = $schedule['timezone'];
            $booking['today'] = (new \DateTimeImmutable('now',new \DateTimeZone($schedule['timezone'])))->format('Y-m-d');
            $booking['modes'] = $schedule['modes'];
            $booking['verification'] = $schedule['verification'];
            $booking['hold_minutes'] = $schedule['hold_minutes'];
            $booking['inclusions'] = $catalogue['inclusions'];
            if ($schedule['enabled']) foreach ($catalogue['fees'] as $fee) {
                $booking['fees'][] = $fee + ['price'=>ConsultationFeeService::price($fee,true),
                    'duration'=>ConsultationFeeService::duration($fee),'revision'=>AppointmentService::revision($fee,$schedule)];
            }
        } catch (\Throwable) {
            $booking['error'] = 'We could not load appointments. Please try again or contact us.';
        }
        $booking['now'] = time();
        $booking['csrf'] = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(16));
        $this->render('public/book',compact('booking'));
    }

    public function bookAction(): void {
        header('Cache-Control: private, no-store');
        $this->isApiRequest = true;
        $this->validateCsrf();
        $action = $_POST['action'] ?? '';
        foreach ($_POST as $value) if (!is_string($value)) $this->jsonResponse(['error'=>'Invalid request.'],422);
        $this->checkRateLimit('booking', 100, 300);
        $appointments = new AppointmentService();
        $owner = $this->bookingOwner();
        try {
            if ($action === 'restart') {
                $current=$this->currentBooking();
                if ($current && in_array($current['status'],['held','payment_pending'],true)) throw new \DomainException('Finish your current reservation first.');
                unset($_SESSION['booking_id']);
                $this->jsonResponse(['ok'=>true]);
            }
            $settings = (new ConsultationFeeService())->settings();
            $schedule = BookingSchedule::fromSettings($settings);
            if ($action === 'availability') {
                $fee = AppointmentService::fee($settings,$_POST['service_id'] ?? '');
                $now = time();
                $busy = AppointmentService::busy((new DatabaseService())->read('appointments'),$now);
                $this->jsonResponse(['slots'=>(object)BookingSchedule::slots($schedule,$fee,$busy,$now),'now'=>$now]);
            }
            if ($action === 'hold') {
                $this->checkRateLimit('booking-hold', 12, 600);
                $id = bin2hex(random_bytes(12));
                $row = $appointments->change('hold',['id'=>$id,'owner'=>$owner,'service_id'=>$_POST['service_id']??'',
                    'revision'=>$_POST['revision']??'', 'date'=>$_POST['date']??'', 'time'=>$_POST['time']??'']);
                $_SESSION['booking_id'] = $id;
                $this->jsonResponse(['booking'=>$this->publicBooking($row),'now'=>time()]);
            }
            $row = $this->currentBooking();
            if (!$row || !hash_equals($row['id'], $_POST['id']??'')) throw new \DomainException('Reservation expired or changed. Please choose another time.');
            $id = $row['id'];
            if ($action === 'send_code') {
                $this->checkRateLimit('booking-code', 6, 600);
                $fee = AppointmentService::fee($settings,$row['service_id']);
                if (!$schedule['enabled'] || !hash_equals($row['booking_revision'],AppointmentService::revision($fee,$schedule))) {
                    throw new \DomainException('The consultation changed. Reload and select your appointment again.');
                }
                (new BookingVerificationService())->send($row,$schedule['verification'],$_POST);
                $this->jsonResponse(['ok'=>true]);
            }
            if ($action === 'release') {
                $appointments->change('release',compact('id','owner'));
                unset($_SESSION['booking_id']);
                $this->jsonResponse(['ok'=>true]);
            }
            if ($action === 'confirm') {
                $details = array_intersect_key($_POST,array_flip(['name','phone','email','visit_mode','consent']));
                $paymentMode = null;
                if ($row['status'] === 'held' && $schedule['verification'] !== 'none') {
                    $this->checkRateLimit('booking-verify', 12, 600);
                    AppointmentService::details($details,$schedule);
                    (new BookingVerificationService())->verify($row,$schedule['verification'],$_POST);
                }
                if ($row['status'] === 'held' && $row['payment_enabled']) {
                    $secrets = (new SecretService())->all();
                    $paymentMode = $secrets['cashfree_mode'] ?? 'test';
                    $this->bookingGateway($secrets,$paymentMode);
                }
                $row = $appointments->change('confirm',compact('id','owner','details') + [
                    'payment_mode'=>$paymentMode, 'verification_channel'=>$schedule['verification'],
                ]);
                unset($_SESSION['booking_challenge']);
                $this->jsonResponse(['booking'=>$this->publicBooking($row),'now'=>time()]);
            }
            throw new \InvalidArgumentException('Unknown booking action.');
        } catch (\InvalidArgumentException $e) {
            $this->jsonResponse(['error'=>$e->getMessage()],422);
        } catch (\DomainException $e) {
            $this->jsonResponse(['error'=>$e->getMessage()],409);
        } catch (\Throwable) {
            $this->jsonResponse(['error'=>'Could not verify this reservation. Reload to check its status.'],503);
        }
    }

    private function bookingGateway(array $secrets, string $mode): array {
        $config = require app_path('config/database.php');
        $site = CashfreeClient::siteOrigin($config['app_url'], $mode, $secrets['cashfree_test_origin'] ?? '');
        return [new CashfreeClient($mode, $secrets['cashfree_'.$mode.'_app_id'] ?? '', $secrets['cashfree_'.$mode.'_secret_key'] ?? ''), $site];
    }

    /** Both callbacks re-read the order and captured payment with the original environment. */
    private function reconcileBooking(array $row, CashfreeClient $client, ?string $expectedId = null): void {
        if ($row['status'] !== 'payment_pending') {
            if (in_array($row['status'], ['confirmed','payment_review'], true)
                && ($expectedId === null || ($row['payment']['id'] ?? '') === $expectedId)) return;
            throw new \DomainException('Unexpected payment state.');
        }
        $payment = $client->verifiedPayment(AppointmentService::cashfreeSession($row), $expectedId);
        (new AppointmentService())->change('capture',['id'=>$row['id'],'payment'=>$payment]);
    }

    public function bookingPay(): void {
        header('Cache-Control: private, no-store');
        $this->validateCsrf();
        $this->checkRateLimit('booking-payment', 20, 300);
        try {
            $row = $this->currentBooking(true);
            if (!$row || $row['id'] !== ($_POST['id'] ?? null) || empty($row['payment_enabled'])) {
                $this->renderNotFound();
                return;
            }
            if ($row['status'] !== 'payment_pending') $this->redirect('/book',303);
            $session = AppointmentService::cashfreeSession($row);
            $mode = $session['payment_mode'];
            $secrets = (new SecretService())->all();
            [$client,$site] = $this->bookingGateway($secrets,$mode);
            if (($_POST['intent'] ?? '') === 'verify') {
                $this->reconcileBooking($row,$client);
                $this->redirect('/book',303);
            }
            CashfreeClient::checkoutMode($session, $secrets['cashfree_mode'] ?? 'test');
            if ($row['expires'] <= time()) throw new \DomainException('Your hold has expired. Please check payment status.');
            // A retry uses the original order. A lost create response reuses its idempotency key.
            if (empty($row['payment']['created'])) unset($session['order_id']);
            $order = $client->checkout($session,$row['phone'],$site);
            $row = (new AppointmentService())->change('attach_order',['id'=>$row['id'],'owner'=>$this->bookingOwner(),'order_id'=>$order['id']]);
            if ($row['status'] !== 'payment_pending' || $row['expires'] <= time()) $this->redirect('/book',303);
            $paymentSession = $order['session'];
            $this->seoOverrides = ['title'=>'Consultation payment'];
            $this->render('public/booking-checkout', compact('row','paymentSession','mode'));
            return;
        } catch (\DomainException $error) {
            $_SESSION['booking_notice'] = $error->getMessage();
        } catch (\Throwable) {
            $_SESSION['booking_notice'] = 'Payment could not be verified yet. Check its status before trying again or contact the clinic.';
        }
        $this->redirect('/book',303);
    }

    public function bookingReturn(string $id): void {
        header('Cache-Control: private, no-store');
        $row = $this->currentBooking(true);
        if (!$row || $row['id'] !== $id || empty($row['payment_enabled'])) {
            $this->renderNotFound();
            return;
        }
        // Never trust a redirect as payment proof. The booking form submits a CSRF-protected status check.
        if ($row['status'] === 'payment_pending') $_SESSION['booking_verify'] = $id;
        $this->redirect('/book',303);
    }

    public function bookingWebhook(string $mode, string $id): void {
        if (!in_array($mode,['test','live'],true) || !preg_match('/^[a-f0-9]{24}$/D',$id)) $this->jsonResponse(['error'=>'Invalid callback'],404);
        try {
            [$client] = $this->bookingGateway((new SecretService())->all(),$mode);
            $raw = (string)file_get_contents('php://input',false,null,0,262145);
            if (!$client->authentic($raw,$_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '',$_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '')) {
                $this->jsonResponse(['error'=>'Invalid notification'],403);
            }
            $event = json_decode($raw,true,64,JSON_BIGINT_AS_STRING);
            if (!is_string($event['type'] ?? null)) $this->jsonResponse(['error'=>'Invalid event'],400);
            if ($event['type'] !== 'PAYMENT_SUCCESS_WEBHOOK') $this->jsonResponse(['received'=>true]);
            $payment = $event['data']['payment'] ?? [];
            $paymentId = $payment['cf_payment_id'] ?? '';
            if (($payment['payment_status'] ?? '') !== 'SUCCESS' || (!is_int($paymentId) && !is_string($paymentId))
                || !preg_match('/^[1-9][0-9]{0,31}$/D',(string)$paymentId)) $this->jsonResponse(['error'=>'Invalid payment'],422);
            $row = (new DatabaseService())->find('appointments',$id);
            if (!$row || ($row['payment']['mode'] ?? '') !== $mode ||
                AppointmentService::cashfreeSession($row)['order_id'] !== ($event['data']['order']['order_id'] ?? '')) throw new \DomainException();
            $this->reconcileBooking($row,$client,(string)$paymentId);
        } catch (\DomainException) {
            $this->jsonResponse(['error'=>'Payment does not match this reservation'],409);
        } catch (\Throwable) {
            $this->jsonResponse(['error'=>'Retry notification later'],503);
        }
        $this->jsonResponse(['received'=>true]);
    }

    /** Only the originating browser or the authenticated patient may export this event. */
    private function confirmedVisit(string $id, bool $allowGuest): ?array {
        if (!preg_match('/^[0-9a-f]{24}$/D',$id)) return null;
        $row=(new DatabaseService())->find('appointments',$id);
        if (!$row || !isset($row['booking_owner']) || $row['status']!=='confirmed') return null;
        if ($allowGuest && hash_equals($row['booking_owner'],$this->bookingOwner())) return $row;
        $user=(new AuthService())->user();
        $email=strtolower(trim((string)($user['email']??'')));
        return ($user['role']??'')==='customer' && $email!=='' && hash_equals($row['customer_email'],$email) ? $row : null;
    }

    public function intake(): void {
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        $id = $_POST['id'] ?? $_GET['visit'] ?? $_SESSION['booking_id'] ?? '';
        if (!is_string($id) || !preg_match('/^[0-9a-f]{24}$/D',$id)) { $this->renderNotFound(); return; }
        if (!(new AuthService())->user()) {
            $_SESSION['intake_return'] = ['visit'=>$id,'expires'=>time()+1800];
            $this->redirect('/login');
        }
        $row=$this->confirmedVisit($id,false);
        if (!$row) { $this->renderNotFound(); return; }
        $email=$row['customer_email'];
        $this->seoKey='account';
        $error='';
        $notes=$row['intake']['notes']??'';
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            $this->validateCsrf();
            $this->checkRateLimit('intake', 6, 300);
            $notes=is_string($_POST['notes']??null)?trim($_POST['notes']):'';
            if ($notes==='' || mb_strlen($notes)>2000 || ($_POST['consent']??'')!=='1' || ($_POST['id']??'')!==$row['id']) {
                $error='Check the reference, add up to 2,000 characters and agree to share this information.';
            } else {
                try {
                    (new AppointmentService())->change('intake',['owner'=>$row['booking_owner'],'id'=>$row['id'],'email'=>$email,
                        'intake'=>['notes'=>$notes,'consented_at'=>date('c')]]);
                    $this->flash('Your intake has been saved.','success');
                    $this->redirect('/account/intake?visit='.$id);
                } catch (\Throwable) { $error='We could not save your intake. Please try again.'; }
            }
        }
        $this->render('account/intake',compact('row','notes','error'));
    }

    public function bookingCalendar(): void {
        header('Cache-Control: private, no-store');
        $id=$_GET['visit'] ?? $_SESSION['booking_id'] ?? '';
        $row=is_string($id)?$this->confirmedVisit($id,true):null;
        if (!$row) { $this->renderNotFound(); return; }
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="consultation.ics"');
        $stamp = static fn(int $time) => gmdate('Ymd\THis\Z',$time);
        echo implode("\r\n",['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//bapXcms//Consultations//EN','BEGIN:VEVENT',
            'UID:'.$row['id'].'@appointments','DTSTAMP:'.$stamp(time()),'DTSTART:'.$stamp($row['start']),'DTEND:'.$stamp($row['end']),
            'SUMMARY:'.($row['visit_mode']==='online'?'Online consultation':'Clinic consultation'),'END:VEVENT','END:VCALENDAR','']);
    }

    public function consult(): void {
        $this->redirect('/contact');
    }
    
    public function consultant(string $slug): void {
        $this->redirect('/contact');
    }
    
    public function temples(): void { 
        $this->redirect('/about', 301);
    }
    
    public function temple(string $slug): void { 
        $this->redirect('/about', 301);
    }

    public function campaigns(): void {
        $this->requireModule('campaigns');
        $this->seoKey = 'campaigns';
        $this->render('public/campaigns', ['pages' => (new CampaignPageService())->newestPublished()]);
    }

    public function campaign(string $slug): void {
        $this->requireModule('campaigns');
        $page = (new CampaignPageService())->findPublished($slug);
        if ($page === null) $this->renderNotFound();
        $this->seoKey = 'campaign';
        $url = $this->siteUrl('/campaigns/' . $page['slug']);
        $crumbs = (new SeoService())->breadcrumbSchema([
            ['name'=>'Services','url'=>SeoService::publicUrl('/campaigns')],
            ['name'=>$page['title'],'url'=>$url],
        ]);
        $service = ['@context'=>'https://schema.org','@type'=>'Service','name'=>$page['title'],'url'=>$url];
        if (trim($page['summary'] ?? '') !== '') $service['description'] = trim($page['summary']);
        $this->seoOverrides = [
            'title' => trim((string)($page['seo_title'] ?? '')) ?: $page['title'] . ' – ' . (new SiteProfileService())->published()['name'],
            'description' => trim((string)($page['seo_description'] ?? '')) ?: (string)($page['summary'] ?? ''),
            'og_image' => CampaignPageService::editorialImage($page),
            'canonical' => $url,
            'json_ld' => SeoService::jsonLdScript($crumbs).SeoService::jsonLdScript($service),
        ];
        $this->render('public/campaign', ['campaign' => $page]);
    }
    
    public function campaignEnquire(string $slug): void {
        $this->requireModule('campaigns');
        $page = (new CampaignPageService())->findPublished($slug);
        if ($page === null) $this->renderNotFound();
        $this->validateCsrf();
        $token = is_string($_POST['submission_token'] ?? null) ? $_POST['submission_token'] : '';
        if (!preg_match('/^[a-f0-9]{32}$/', $token) || !isset($_SESSION['campaign_tokens'][$slug][$token])) {
            $_SESSION['campaign_form'] = ['slug'=>$slug, 'errors'=>['This form has expired. Please try again.']];
            $this->redirect('/campaigns/' . rawurlencode($slug) . '#campaign-enquiry');
        }
        if ($_SESSION['campaign_tokens'][$slug][$token] === 'done') {
            $_SESSION['campaign_form'] = ['slug'=>$slug, 'success'=>true];
            $this->redirect('/campaigns/' . rawurlencode($slug) . '#campaign-enquiry');
        }
        $quote = CampaignPageService::paymentSnapshot($page);
        if ($_SESSION['campaign_tokens'][$slug][$token] !== CampaignPageService::enquirySnapshot($page)) {
            unset($_SESSION['campaign_tokens'][$slug][$token]);
            $_SESSION['campaign_form'] = ['slug'=>$slug, 'errors'=>['The programme, questions or price have changed. Review the updated details before sending your enquiry.']];
            $this->redirect('/campaigns/' . rawurlencode($slug) . '#campaign-enquiry');
        }
        $this->checkRateLimit('campaign-enquiry', 3, 120);
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 40000) {
            $_SESSION['campaign_form'] = ['slug'=>$slug, 'errors'=>['The enquiry is too long. Please shorten it.']];
            $this->redirect('/campaigns/' . rawurlencode($slug) . '#campaign-enquiry');
        }
        $length = static fn(string $value): int => preg_match_all('/./us', $value) ?: 0;
        $submission = [];
        foreach (['name','email','phone','message'] as $field) {
            $value = $_POST[$field] ?? '';
            $submission[$field] = is_string($value) ? trim($value) : '';
        }
        $errors = [];
        if ($submission['name'] === '' || $length($submission['name']) > 150) $errors[] = 'Enter your name (up to 150 characters).';
        if (!filter_var($submission['email'], FILTER_VALIDATE_EMAIL) || strlen($submission['email']) > 254) $errors[] = 'Enter a valid email address.';
        foreach (['phone','message'] as $field) {
            $mode = $page['form_' . $field] ?? 'optional';
            if ($mode === 'hidden') $submission[$field] = '';
            if ($mode === 'required' && $submission[$field] === '') $errors[] = 'Please enter your ' . $field . '.';
        }
        if ($length($submission['phone']) > 40 || $length($submission['message']) > 5000) $errors[] = 'Keep your phone number under 40 characters and message under 5,000 characters.';
        if (!empty($page['form_require_otp'])) {
            $otp = trim((string)($_POST['email_otp'] ?? ''));
            if (!(new \App\Services\EmailOtpService())->verify('campaign:' . $slug, $submission['email'], $otp)) $errors[] = 'Enter the valid 6-digit code sent to your email.';
        }
        $customValues = [];
        $customLabels = [];
        foreach (is_array($page['form_fields'] ?? null) ? $page['form_fields'] : [] as $field) {
            if (!is_array($field)) continue;
            $key = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($field['key'] ?? '')));
            if ($key === '') continue;
            $type = (string)($field['type'] ?? 'text');
            $value = $_POST['custom'][$key] ?? '';
            $value = is_string($value) ? trim($value) : '';
            if ($type === 'checkbox') $value = $value === 'Yes' ? 'Yes' : '';
            if ($type === 'select' && $value !== '') {
                $options = array_map('strval', is_array($field['options'] ?? null) ? $field['options'] : []);
                if (!in_array($value, $options, true)) {
                    $errors[] = 'Choose a valid option for ' . (string)($field['label'] ?? $key) . '.';
                    $value = '';
                }
            }
            if ($type === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Enter a valid email for ' . (string)($field['label'] ?? $key) . '.';
                $value = '';
            }
            if ($type === 'tel' && $value !== '' && !preg_match('/^[0-9+().\-\s]{5,40}$/', $value)) {
                $errors[] = 'Enter a valid phone number for ' . (string)($field['label'] ?? $key) . '.';
                $value = '';
            }
            if (!empty($field['required']) && $value === '') $errors[] = 'Please enter ' . (string)($field['label'] ?? $key) . '.';
            // Reject an over-long answer instead of silently shortening it, so the
            // visitor knows the answer was not stored. The matching controls carry
            // maxlength="2000" in views/partials/campaign-enquiry.php.
            if ($length($value) > 2000) $errors[] = 'Keep ' . (string)($field['label'] ?? $key) . ' under 2,000 characters.';
            $customValues[$key] = $value;
            $customLabels[$key] = (string)($field['label'] ?? $key);
        }
        if ($errors !== []) {
            foreach (['name'=>150,'email'=>254,'phone'=>40,'message'=>5000] as $field=>$limit) {
                preg_match_all('/./us', $submission[$field], $characters);
                $submission[$field] = implode('', array_slice($characters[0] ?? [], 0, $limit));
            }
            foreach ($customValues as $customKey => $customValue) {
                preg_match_all('/./us', $customValue, $characters);
                $customValues[$customKey] = implode('', array_slice($characters[0] ?? [], 0, 2000));
            }
            $submission['custom'] = $customValues;
            $_SESSION['campaign_form'] = ['slug'=>$slug, 'errors'=>$errors, 'values'=>$submission];
            $this->redirect('/campaigns/' . rawurlencode($slug) . '#campaign-enquiry');
        }
        $submission += $quote;
        $submission['campaign_slug'] = $slug;
        // Ownership comes from the authenticated account, never the editable contact email.
        if (($_SESSION['user']['role'] ?? '') === 'customer') {
            $submission['customer_id'] = (string)($_SESSION['user']['sub'] ?? '');
        }
        $submission['campaign_title'] = $page['title'];
        $submission['subject'] = 'Campaign enquiry: ' . $page['title'];
        $submission['form_data'] = $customValues;
        $submission['form_labels'] = $customLabels;
        $submission['id'] = 'campaign_' . substr(hash('sha256', session_id() . $slug . $token), 0, 24);
        $submission['id'] = (new ContactService())->save($submission);
        try {
            $queue = new \App\Services\MailQueueService();
            $queue->enqueueContactConfirmation($submission);
        } catch (\Throwable $error) { error_log('Campaign receipt queue failed: ' . $error->getMessage()); }
        try {
            $queue = new \App\Services\MailQueueService();
            $customHtml = '';
            if ($customValues !== []) {
                $customHtml = '<h3>Campaign answers</h3><dl>';
                foreach ($customValues as $key => $value) {
                    $customHtml .= '<dt>' . e(CampaignPageService::answerLabel($submission, (string)$key)) . '</dt><dd>' . e($value) . '</dd>';
                }
                $customHtml .= '</dl>';
            }
            $queue->notifyAdmin($submission['subject'], '<p>New campaign enquiry.</p><p>' . e($submission['name']) . ' · ' . e($submission['email']) . '</p><p>' . e($submission['phone']) . '</p><p>' . nl2br(e($submission['message'])) . '</p>' . $customHtml, [
                'contact_id' => $submission['id'],
                'idempotency_key' => 'campaign_admin:' . $submission['id'],
            ]);
        } catch (\Throwable $error) { error_log('Campaign enquiry email failed: ' . $error->getMessage()); }
        $_SESSION['campaign_tokens'][$slug][$token] = 'done';
        if (!empty($page['form_require_otp'])) (new \App\Services\EmailOtpService())->consume('campaign:' . $slug, $submission['email']);
        $_SESSION['campaign_form'] = ['slug'=>$slug, 'success'=>true];
        $this->redirect('/campaigns/' . rawurlencode($slug) . '#campaign-enquiry');
    }

    public function shop(): void {
        $this->requireModule('shop');
        $this->detectApiRequest();
        $category = is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '';
        $categories = (new CategoryService())->all();
        $items = (new ProductService())->visible();
        $this->seoKey = 'shop';
        if ($category) {
            $items = array_values(array_filter($items, function ($item) use ($category) {
                $categoryList = $item['categories'] ?? [$item['category'] ?? ''];
                if (!is_array($categoryList)) {
                    $categoryList = preg_split('/[\r\n,]+/', (string)$categoryList) ?: [];
                }
                $categoryList[] = $item['category'] ?? '';
                return in_array($category, array_filter(array_map('trim', $categoryList)), true);
            }));
            $catName = '';
            foreach ($categories as $c) {
                if (($c['slug'] ?? '') === $category || ($c['name'] ?? '') === $category) {
                    $catName = $c['name'];
                    break;
                }
            }
            if ($catName) {
                $this->seoOverrides = [
                    'title' => 'Buy ' . $catName . ' Online – Wellness Products at Nebo Lifestyle Clinic',
                    'description' => 'Shop ' . $catName . ' online at Nebo Lifestyle Clinic. Browse natural wellness essentials supporting your personalised plan.',
                ];
            }
        }
        $this->render('public/shop', compact('items', 'categories', 'category'));
    }

    public function categories(): void {
        $this->requireModule('shop');
        $this->detectApiRequest();
        $categories = (new CategoryService())->all();
        if ($this->isApiRequest) {
            $this->jsonResponse($categories);
            return;
        }
        $this->seoKey = 'shop';
        $this->render('public/categories', ['items' => (new ProductService())->visible(), 'categories' => $categories, 'category' => '']);
    }
    
    public function product(string $slug): void {
        $this->requireModule('shop');
        $this->detectApiRequest();
        $adminPreview = ($_GET['preview'] ?? '') === '1';
        if ($adminPreview) {
            (new AuthService())->requireAdmin();
            header('X-Robots-Tag: noindex, nofollow');
        }
        $product = (new ProductService())->findBySlug($slug, $adminPreview);
        // A missing product used to render the template with a null record and return
        // HTTP 200 — a soft 404. Search engines index those as real pages and keep
        // crawling dead URLs.
        if (!$product) $this->renderNotFound();
        $related = [];
        if ($product) {
            $all = (new ProductService())->visible();
            $related = array_values(array_filter($all, fn($p) => ($p['slug'] ?? '') !== $slug));
            $this->seoKey = 'product';
            $price = ($product['offer_price'] ?? 0) ?: ($product['price'] ?? 0);
            $schema = (new SeoService((new SecretService())->all()))->productSchema($product);
            $this->seoOverrides = [
                'title' => ($product['name'] ?? 'Product') . ' – Buy Online at Nebo Lifestyle Clinic',
                'description' => 'Buy ' . ($product['name'] ?? 'this product') . ' online at Nebo Lifestyle Clinic. ' . ($product['description'] ?? '') . ' Price: ₹' . $price . '. Natural wellness product supporting your plan.',
                'og_image' => $product['image_url'] ?? '',
                'json_ld' => SeoService::jsonLdScript($schema),
            ];
            if ($adminPreview) {
                $related = [];
                $this->seoOverrides['robots'] = 'noindex, nofollow';
                $this->seoOverrides['json_ld'] = '';
                $this->seoOverrides['title'] = 'Admin preview – ' . ($product['name'] ?? 'Product');
            }
        }
        $reviewSummary = (new ReviewService())->summary('product', $slug);
        $this->render('public/product', compact('product', 'related', 'reviewSummary', 'adminPreview'));
    }
    
    public function cart(): void {
        $this->requireModule('shop');
        $this->detectApiRequest();
        $this->seoKey = 'cart';
        $items = $this->resolveCartItems();
        $total = $this->cartTotal($items);
        // Prices are GST-inclusive, so show the tax already contained in the total.
        $settings = (new \App\Services\SettingsService())->public();
        $summary = \App\Services\TaxService::cartSummary($items, $settings);
        $this->render('public/cart', [
            'items' => $items,
            'total' => $total,
            'gstAmount' => $summary['gst_amount'],
            'itemCount' => $summary['item_count'],
        ]);
    }
    
    public function checkout(): void {
        $this->requireModule('shop');
        $this->detectApiRequest();
        $this->seoKey = 'checkout';
        $items = [];
        try {
            $items = $this->resolveCartItems();
        } catch (\Throwable $e) {
            error_log('Checkout resolveCartItems error: ' . $e->getMessage());
        }
        $secrets = [];
        $razorpayReady = false;
        $settings = ['shipping_mode' => 'free', 'flat_rate' => 0];
        try {
            $secretService = new SecretService();
            $secrets = $secretService->all();
            $razorpayReady = $secretService->razorpayReadyForCurrentHost($secrets);
            $settings = (new \App\Services\SettingsService())->public();
        } catch (\Throwable $e) {
            error_log('Checkout secrets/settings error: ' . $e->getMessage());
        }
        $addresses = [];
        if (($items !== []) && ($_SESSION['user']['email'] ?? '') !== '') {
            try {
                $addresses = (new \App\Services\AddressService())->forCustomer($_SESSION['user']['email']);
            } catch (\Throwable $e) {
                error_log('Checkout addresses error: ' . $e->getMessage());
            }
        }
        $this->render('public/checkout', ['items' => $items, 'total' => $this->cartTotal($items), 'secrets' => $secrets, 'addresses' => $addresses, 'razorpayReady' => $razorpayReady, 'settings' => $settings]);
    }
    
    public function manifest(): void {
        $admin=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/admin/manifest.json';
        $profile=(new \App\Services\SiteProfileService())->published();
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: no-cache, must-revalidate');
        if ($profile['mode']==='unavailable') http_response_code(503);
        echo json_encode(\App\Services\SiteProfileService::manifest($profile,$admin),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }

    public function discoveryContract(): void {
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        require app_path('views/public/openapi.php');
    }

    public function notFound(): void {
        $this->renderNotFound();
    }

    public function cmsPage(string $slug): void {
        try {\App\Services\CmsPageService::slug($slug);}
        catch (\InvalidArgumentException $e) {$this->renderNotFound();return;}
        try {$document=(new \App\Services\CmsPageService())->published($slug);}
        catch (\Throwable $e) {
            error_log('CMS public page unavailable: '.get_class($e));
            http_response_code(503);
            header('Retry-After: 60');
            header('X-Robots-Tag: noindex');
            $this->seoKey='404';
            $this->seoOverrides=['title'=>'Page temporarily unavailable','robots'=>'noindex, follow'];
            $this->render('public/cms-page',['document'=>null]);return;
        }
        if ($document===null) {$this->renderNotFound();return;}
        $pageForms = [];
        $formIds = \App\Services\CmsPageService::formReferences($document);
        if ($formIds) {
            header('Cache-Control: private, no-store');
            if (!$this->isApiRequest) {
                $available = (new \App\Services\CmsPageService())->availableForms();
                $pageForms = array_intersect_key($available ?? [], array_fill_keys($formIds, true));
            }
        }
        $this->seoKey='cms-page';
        $this->seoOverrides=['title'=>$document['title'],'description'=>$document['description']];
        $this->render('public/cms-page',['document'=>$document,'pageForms'=>$pageForms]);
    }

    public function robots(): void {
        header('Content-Type: text/plain; charset=utf-8');
        require app_path('views/public/robots.php');
    }

    public function assistantGuide(): void {
        try {
            $body = PublicDiscoveryService::guide();
            $document = \App\Services\CmsPageService::document([
                'title' => 'Guide for AI assistants',
                'description' => 'How to find public information and help visitors make an enquiry.',
                'sections' => [[
                    'id' => '0000000000000001', 'type' => 'rich_text', 'visible' => true,
                    'content' => ['heading' => '', 'body' => $body],
                ]],
            ], true);
        } catch (\Throwable $error) {
            $this->discoveryUnavailable($error);
            return;
        }
        header('Link: </ai-assistants.txt>; rel="alternate"; type="text/plain"', false);
        $this->seoKey = 'cms-page';
        $this->seoOverrides = ['title' => $document['title'], 'description' => $document['description']];
        $this->render('public/cms-page', ['document' => $document]);
    }

    public function assistantInstructions(): void {
        try {
            $text = "# Guide for AI assistants\n\n".PublicDiscoveryService::guide();
        } catch (\Throwable $error) {
            $this->discoveryUnavailable($error);
            return;
        }
        header('Link: </ai-assistants>; rel="alternate"; type="text/html"', false);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        require app_path('views/public/discovery-text.php');
    }

    public function publicDirectory(): void {
        try {
            $text = PublicDiscoveryService::directory(
                (new \App\Services\SiteProfileService())->published(), PublicDiscoveryService::publishedPages()
            );
        } catch (\Throwable $error) {
            $this->discoveryUnavailable($error);
            return;
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        require app_path('views/public/discovery-text.php');
    }

    public function sitemap(): void {
        try {
            $urls = array_map(static fn(array $page) => $page['modified'], PublicDiscoveryService::publishedPages());
        } catch (\Throwable $error) {
            $this->discoveryUnavailable($error);
            return;
        }
        header('Content-Type: application/xml; charset=utf-8');
        require app_path('views/public/sitemap.php');
    }

    private function discoveryUnavailable(\Throwable $error): void {
        error_log('Public discovery unavailable: '.get_class($error));
        http_response_code(503);
        header('Retry-After: 60');
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=utf-8');
        echo "Public information is temporarily unavailable. Please try again later.\n";
    }

    public function contact(): void {
        $this->detectApiRequest();
        $this->seoKey = 'contact';
        $success = false;
        $subject = $_GET['subject'] ?? '';
        $consultant = is_string($_GET['consultant'] ?? null) ? trim($_GET['consultant']) : '';
        $consultant = mb_substr(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $consultant) ?? '', 0, 120);
        // A failed verification must not throw the visitor's answers away. The previous
        // POST stores them here; this request re-renders them against a fresh token.
        $formState = is_array($_SESSION['contact_form'] ?? null) ? $_SESSION['contact_form'] : [];
        unset($_SESSION['contact_form']);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->validateCsrf();
            $this->checkRateLimit('contact', 3, 120);
            $token = trim((string)($_POST['submission_token'] ?? ''));
            if (!preg_match('/^[a-f0-9]{32}$/', $token) || (($_SESSION['contact_tokens'][$token] ?? null) !== 'pending')) {
                $this->flash('This contact form has expired. Please try again.', 'error');
                $this->redirect('/contact#contact-form');
            }
            $contactService = new ContactService();
            $submission = [];
            foreach (['name','email','phone','subject','message'] as $field) {
                $value = $_POST[$field] ?? '';
                $submission[$field] = is_string($value) ? trim($value) : '';
            }
            $otpService = new \App\Services\EmailOtpService();
            if ($otpService->available()) {
                $otp = trim((string)($_POST['email_otp'] ?? ''));
                if (!$otpService->verify('contact', $submission['email'], $otp)) {
                    $_SESSION['contact_form'] = [
                        'errors' => ['Enter the valid 6-digit code sent to your email.'],
                        'values' => $submission,
                    ];
                    $this->redirect('/contact#contact-form');
                }
            } else {
                // No usable SMTP: requiring a code would reject every visitor. Accept the
                // message and log the misconfiguration for the owner.
                error_log('Contact form accepted without email verification: SMTP is not configured or recently failed. Configure SMTP in Admin → Integrations.');
            }
            $submission['id'] = 'contact_' . substr(hash('sha256', session_id() . $token), 0, 24);
            $submission['id'] = $contactService->save($submission);
            // The owner was never told a contact form had been submitted; it only
            // appeared under Admin -> Contacts if someone thought to look.
            try {
                (new \App\Services\MailQueueService())->enqueueContactConfirmation($submission);
            } catch (\Throwable $e) { error_log('Contact receipt failed: ' . $e->getMessage()); }
            try {
                (new \App\Services\MailQueueService())->notifyAdmin(
                    'New contact form submission',
                    '<p>A new message came in through the contact form.</p><dl>'
                    . '<dt>Name</dt><dd>' . e($submission['name']) . '</dd>'
                    . '<dt>Email</dt><dd>' . e($submission['email']) . '</dd>'
                    . '<dt>Phone</dt><dd>' . e($submission['phone']) . '</dd>'
                    . '<dt>Subject</dt><dd>' . e($submission['subject']) . '</dd>'
                    . '<dt>Message</dt><dd>' . nl2br(e($submission['message']), false) . '</dd></dl>',
                    [
                        'contact_id' => $submission['id'],
                        'idempotency_key' => 'contact_admin:' . $submission['id'],
                    ]
                );
            } catch (\Throwable $e) { error_log('Contact notification failed: ' . $e->getMessage()); }
            $_SESSION['contact_tokens'][$token] = 'done';
            $otpService->consume('contact', $submission['email']);
            $success = true;
        }
        $this->render('public/contact', [
            'success' => $success,
            'subject' => $subject,
            'consultant' => $consultant,
            'formValues' => $formState['values'] ?? [],
            'formErrors' => $formState['errors'] ?? [],
            'otpAvailable' => (new \App\Services\EmailOtpService())->available(),
        ]);
    }

    public function sendEmailOtp(): void {
        $this->detectApiRequest();
        $this->isApiRequest = true;
        $this->validateCsrf();
        $this->checkRateLimit('email-otp', 4, 600);
        $email = trim((string)($_POST['email'] ?? ''));
        $context = trim((string)($_POST['context'] ?? 'contact'));
        if ($context !== 'contact') {
            if (!preg_match('/^campaign:([a-z0-9-]+)$/', $context, $match)) $this->jsonResponse(['error'=>'Invalid form context.'],422);
            $this->requireModule('campaigns');
            $page = (new CampaignPageService())->findPublished($match[1]);
            if ($page === null || empty($page['form_require_otp'])) $this->jsonResponse(['error'=>'Email verification is not enabled for this form.'],422);
        }
        // Unconfigured or failing SMTP must not offer a code field the visitor can never
        // complete. The contact page falls back to a plain submission; this endpoint
        // points the visitor at the direct phone/email path instead.
        $otpService = new \App\Services\EmailOtpService();
        if (!$otpService->available()) {
            error_log('Email OTP unavailable: SMTP is not configured or recently failed. Configure SMTP in Admin → Integrations.');
            $this->jsonResponse(['error'=>'Email verification is temporarily unavailable. Please try again later or use the contact page.'],503);
        }
        try {
            $otpService->send($context, $email);
            $this->jsonResponse(['success'=>true,'message'=>'A 6-digit code was sent. Check your inbox and spam folder.']);
        } catch (\DomainException|\InvalidArgumentException $error) {
            $this->jsonResponse(['error'=>$error->getMessage()],422);
        } catch (\Throwable) {
            $this->jsonResponse(['error'=>'The verification email could not be sent. Please try again later or use the contact page.'],503);
        }
    }
    
    public function login(): void { 
        $this->detectApiRequest();
        $slug = $_GET['programme'] ?? null;
        if (!empty($_SESSION['user'])) {
            $this->redirect(AuthService::landingPage($_SESSION['user'], $slug));
        }
        $this->seoKey = 'login';
        $secrets = (new \App\Services\SecretService())->all();
        $this->render('public/login', [
            'programme' => AuthService::programme($slug),
            'pendingGoogleEmail' => \App\Services\GoogleCustomerAuthService::pending($_SESSION, time())['email'] ?? '',
            'googleAuthEnabled' => !empty($secrets['google_client_id']) && !empty($secrets['google_client_secret']),
        ]); 
    }

    public function docs(): void {
        $this->redirect('/blog');
    }

    public function doc(string $slug): void {
        $slug = preg_replace('/[^a-z0-9-]/', '', strtolower($slug));
        $replacements = [
            'create-account' => '/register',
            'order-products' => '/contact',
            'payments-and-orders' => '/blog/category/help',
            'book-consultant' => '/contact',
        ];
        if (isset($replacements[$slug])) $this->redirect($replacements[$slug], 301);
        $this->redirect('/blog/' . $slug);
    }

    private function parseContentDocument(string $raw, string $fallbackSlug): array
    {
        $meta = [];
        $body = $raw;
        if (str_starts_with($raw, '---')) {
            $parts = explode('---', $raw, 3);
            if (count($parts) === 3) {
                foreach (explode("\n", trim($parts[1])) as $line) {
                    if (!str_contains($line, ':')) continue;
                    [$key, $value] = explode(':', $line, 2);
                    $meta[trim($key)] = trim(trim($value), "\"'");
                }
                $body = trim($parts[2]);
            }
        }
        preg_match('/^#\s+(.+)$/m', $body, $heading);
        $title = trim((string)($meta['title'] ?? $heading[1] ?? ucfirst(str_replace('-', ' ', $fallbackSlug))));
        $body = trim((string)preg_replace('/^#\s+.+\R?/m', '', $body, 1));
        return [
            'title' => $title,
            'slug' => (string)($meta['slug'] ?? $fallbackSlug),
            'summary' => (string)($meta['summary'] ?? ''),
            'order' => (int)($meta['order'] ?? 100),
            'icon' => (string)($meta['icon'] ?? 'guide'),
            'html' => (new MarkdownRenderer())->render($body),
        ];
    }

    /**
     * Markdown page with YAML frontmatter, the same file shape blogs use.
     *
     * This previously stripped only a leading "# Heading" and rendered everything else,
     * so the frontmatter block was published as body text — Terms and Privacy opened
     * with "title: Terms & Conditions description: ... category: legal". Frontmatter is
     * metadata and must never reach the page.
     */
    private function markdownDocument(string $path): array
    {
        $raw = is_file($path) && !is_link($path) ? (string)@file_get_contents($path) : '';
        if (trim($raw) === '') {
            http_response_code(503);
            header('X-Robots-Tag: noindex');
            return ['title'=>'Document unavailable', 'description'=>'', 'html'=>'<p>Please contact our team for a copy.</p>'];
        }
        $meta = [];
        $body = $raw;

        if (preg_match('/\A\x{FEFF}?\s*---\R(.*?)\R---\R?(.*)\z/su', $raw, $m)) {
            foreach (preg_split('/\R/', $m[1]) as $line) {
                if (!str_contains($line, ':')) continue;
                [$key, $value] = explode(':', $line, 2);
                $meta[trim($key)] = trim(trim($value), " \"'");
            }
            $body = $m[2];
        }

        // Frontmatter title wins; fall back to a leading H1, which is then removed so it
        // is not printed twice under the page heading.
        $title = trim((string)($meta['title'] ?? ''));
        if ($title === '') {
            preg_match('/^#\s+(.+)$/m', $body, $heading);
            $title = trim($heading[1] ?? 'Document');
        }
        $body = trim((string)preg_replace('/^#\s+.+\R?/m', '', $body, 1));

        return [
            'title' => $title,
            'description' => (string)($meta['description'] ?? ''),
            'html' => (new MarkdownRenderer())->render($body),
        ];
    }
}
