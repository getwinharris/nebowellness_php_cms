<?php
namespace App\Controllers;
use App\Integrations\GoogleSiteKit\GoogleSiteKitClient;
use App\Services\{AgentConversation,AuditLogService,MailQueueService,AuthService,BlogDraftService,CampaignPageService,ClinicKnowledgeService,ConsultationService,EnvService,MailStorageService,MarkdownRenderer,MediaService,OrderService,ResourceService,SchemaService,SecretService,SettingsService};
final class AdminController extends BaseController {
    public const INTEGRATION_SECTIONS = [
        'model-settings','mail-settings','google-login','google-reporting','pagespeed-settings',
        'audience-settings','seo-settings','razorpay-settings','stripe-settings','turn-settings',
    ];

    protected string $layout = 'admin';
    public function __construct(private ?\App\Services\BlogService $blogFixture=null) {
        (new AuthService())->requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->isApiRequest = in_array(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), ['/admin/agent/ask','/admin/blog/ai-draft','/admin/blog/enhance-title','/admin/blog/enhance-content'], true);
            if (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) === '/admin/campaign_pages/save' && $this->wantsCampaignJson()) {
                $this->isApiRequest = true;
            }
            $this->validateCsrf();
        }
        $this->seoKey = 'admin';
    }

    public function dashboard(): void {
        header('Cache-Control: private, no-store');
        $days = ($_GET['days'] ?? '') === '30' ? 30 : 7;
        $now = time();
        $load = ($_GET['views'] ?? '') === '1';
        $views = $this->dashboardViews($days, $now, $load);
        if ($load && ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json') {
            $display = array_intersect_key($views,array_flip(['value','note','state']));
            if ($views['totals']) $display['totals'] = $views['totals'];
            $this->jsonResponse($display);
            return;
        }
        $this->render('admin/dashboard', [
            'pageTitle'=>'Dashboard',
            'business'=>(new \App\Services\BusinessDashboardService())->overview($days, $now),
            'views'=>$views,
        ]);
    }

    private function dashboardViews(int $days, int $now, bool $load): array {
        try {
            $_SESSION['google_report_cache'] ??= [];
            $settings = (new SecretService())->all(true,$revision);
            $reports = (new GoogleSiteKitClient())->reports(
                $settings, $days, $_SESSION['google_report_cache'],
                now: $now, viewsOnly: true, cacheOnly: !$load
            );
            $report = $reports['views'];
        } catch (\Throwable) {
            $report = ['state'=>'unavailable'];
        }
        $state = $report['state'];
        $count = $report['data']['totals']['Views'] ?? null;
        $note = match ($state) {
            'connected' => 'GA4 · '.gmdate('M j, H:i', $report['fetched']).' UTC',
            'stale' => 'Cached · '.gmdate('M j, H:i', $report['fetched']).' UTC',
            'empty' => 'GA4 returned no data',
            'setup' => 'Set up GA4 reporting',
            'access' => 'Check GA4 access',
            'deferred' => 'Load GA4 views',
            default => 'GA4 unavailable',
        };
        return ['value'=>$count === null ? '—' : number_format($count), 'note'=>$note, 'state'=>$state,
            'totals'=>$report['data']['totals'] ?? [],
            'connect'=>GoogleSiteKitClient::canConnect($settings ?? []),
            'saved'=>!empty($settings['analytics_refresh']),
            'linked'=>GoogleSiteKitClient::linked($settings ?? []),
            'property'=>!empty($settings['google_reporting_property']),
            'revision'=>$revision ?? ''];
    }
    public function products(): void{
        $this->requireModule('shop');
        $this->render('admin/product-form',['pageTitle'=>'Products','title'=>'Products','collection'=>'products','items'=>(new ResourceService('products'))->all(),'categories'=>(new ResourceService('categories'))->all(),'mediaFiles'=>$this->mediaFor('products')]);
    }
    public function saveProduct(): void{$this->requireModule('shop');$this->saveProductRecord();}
    public function deleteProduct(): void{$this->requireModule('shop');$this->delete('products');}
    public function categories(): void{$this->requireModule('shop');$this->resource('Categories','categories',['name','description']);}
    public function saveCategory(): void{$this->requireModule('shop');$this->save('categories');}
    public function deleteCategory(): void{$this->requireModule('shop');$this->delete('categories');}
    public function coupons(): void{$this->requireModule('shop');$this->resource('Coupons','coupons',[
        'code','discount_type','discount_value','max_discount',
        'starts_at','ends_at','min_spend','max_spend',
        'usage_limit','usage_limit_per_customer','free_shipping','active',
    ]);}
    public function saveCoupon(): void{$this->requireModule('shop');$this->save('coupons');}
    public function deleteCoupon(): void{$this->requireModule('shop');$this->delete('coupons');}
    public function orders(): void{$this->requireModule('shop');$this->list('Orders','orders');}
    public function order(string $id): void{
        $this->requireModule('shop');
        $orders = (new ResourceService('orders'))->all();
        $order = null;
        foreach ($orders as $item) {
            if (($item['id'] ?? '') === $id) { $order = $item; break; }
        }
        $this->render('admin/detail',['pageTitle' => 'Order '.$id, 'title' => 'Order '.$id, 'order' => $order]);
    }
    public function saveOrderStatus(string $id): void{
        $this->requireModule('shop');
        $status = (string)($_POST['status'] ?? 'confirmed');
        $tracking = [
            'tracking_id'  => (string)($_POST['tracking_id'] ?? ''),
            'tracking_url' => (string)($_POST['tracking_url'] ?? ''),
            'courier_name' => (string)($_POST['courier_name'] ?? ''),
        ];
        try {
            (new OrderService())->updateStatus($id, $status, null, $tracking);
            (new AuditLogService())->record('save','order.status',$id,['status'=>$status,'tracking_id'=>$tracking['tracking_id']]);
            $this->flash('Order status updated.','success');
        } catch (\InvalidArgumentException $e) {
            // Surface the real reason — a missing tracking ID used to read as a generic
            // "unable to update", leaving the owner guessing.
            $this->flash($e->getMessage(),'error');
        } catch (\Throwable) {
            $this->flash('Unable to update order status.','error');
        }
        $this->redirect('/admin/orders/'.$id);
    }
    public function shipping(): void{$this->requireModule('shop');$this->render('admin/settings',['pageTitle' => 'Shipping', 'title' => 'Shipping']);}
    public function consultants(): void{
        $this->render('admin/consultant-form',['pageTitle'=>'Consultants','title'=>'Consultants','collection'=>'consultants','items'=>(new ResourceService('consultants'))->all(),'mediaFiles'=>$this->mediaFor('consultants')]);
    }
    public function saveConsultant(): void {
        $resource = new ResourceService('consultants');
        $id = is_string($_POST['id'] ?? null) ? trim($_POST['id']) : '';
        $revision = is_string($_POST['revision'] ?? null) ? $_POST['revision'] : '';
        $current = null;
        foreach ($resource->all() as $row) {
            if ($id !== '' && ($row['id'] ?? '') === $id) $current = $row;
        }
        if ($id !== '' && ($current === null || !hash_equals(ResourceService::revision($current), $revision))) {
            $this->flash('This profile changed. Reload the latest version.', 'error');
            $this->redirect('/admin/consultants');
        }
        $data = $current ?? [];
        try {
            foreach (['name','slug','credentials','speciality','description','gender','status','experience_years','display_order','registration_number','languages','photo_url','photo_urls'] as $field) {
                if (!array_key_exists($field, $_POST)) continue;
                if (!is_string($_POST[$field])) throw new \InvalidArgumentException('Invalid profile field.');
                $data[$field] = trim($_POST[$field]);
            }
            if (array_key_exists('registration_number', $_POST)) $data['registration_number'] = \App\Services\ConsultantService::registrationNumber($_POST['registration_number']);
            if (empty($data['name'])) throw new \InvalidArgumentException('Enter a name before saving.');
            $slug = trim((string)($data['slug'] ?? ''));
            if ($slug === '') $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $data['name']) ?? '', '-'));
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) throw new \InvalidArgumentException('Enter a valid profile URL slug.');
            foreach ($resource->all() as $row) {
                if (($row['slug'] ?? '') === $slug && ($row['id'] ?? '') !== $id) throw new \InvalidArgumentException('That profile slug already exists.');
            }
            $data['slug'] = $slug;
            if (!in_array($data['status'] ?? 'visible', ['visible','hidden'], true)) throw new \InvalidArgumentException('Choose a valid visibility.');
            if (isset($data['languages']) && is_string($data['languages'])) $data['languages'] = $this->splitList($data['languages']);
            $gallery = $data['photo_urls'] ?? [];
            $photos = is_array($gallery) ? $gallery : $this->splitList($gallery);
            if (!empty($data['photo_url'])) array_unshift($photos, (string)$data['photo_url']);
            $uploaded = $this->uploadedMedia('consultants');
            $photos = array_values(array_unique(array_filter(array_merge($photos, array_column($uploaded, 'url')))));
            $data['photo_urls'] = $photos;
            $data['photo_url'] = $photos[0] ?? '';
            if ($id !== '') $data['id'] = $id;
            $record = $resource->save($data, $id !== '' ? $revision : null);
        } catch (\InvalidArgumentException | \DomainException $error) {
            $this->flash($error->getMessage(), 'error');
            $this->redirect('/admin/consultants');
        }
        if ($uploaded) (new MediaService())->recordUsage($uploaded, 'consultants', (string)$record['id'], (string)$record['name']);
        (new AuditLogService())->record('save','consultants',(string)$record['id'],['fields'=>array_keys($data),'uploaded_media'=>count($uploaded)]);
        $this->flash('Consultant profile saved.', 'success');
        $this->redirect('/admin/consultants');
    }
    public function deleteConsultant(): void{
        $id=(string)($_POST['id']??'');
        (new ResourceService('consultants'))->delete($id); (new AuditLogService())->record('delete','consultants',$id); $this->flash('Deleted.','info'); $this->redirect('/admin/consultants');
    }
    public function appointments(): void {
        $items=(new \App\Services\AppointmentService())->all();
        usort($items,static fn($a,$b)=>strcmp($b['created_at']??'', $a['created_at']??''));
        $this->render('admin/list',['pageTitle'=>'Sessions','title'=>'Sessions','collection'=>'appointments','items'=>$items]);
    }
    public function consultationAnalytics(): void{$this->render('admin/consultation-analytics',['pageTitle'=>'Consultation Analytics','metrics'=>(new ConsultationService())->analytics()]);}
    public function campaigns(): void{$this->requireModule('campaigns');$this->resource('Campaign Pages','campaign_pages',$this->schemaFields('campaign_pages',['title','slug','summary','body','payment_enabled','payment_fee_paise','image_url','cta_label','cta_url','form_title','form_intro','form_button','form_success','form_phone','form_message','form_fields','form_require_otp','seo_title','seo_description','status']));}
    public function saveCampaign(): void{
        $this->requireModule('campaigns');
        $preview = array_key_exists('_preview_details', $_POST);
        if ($preview && (($_POST['_preview_details'] ?? null) !== '1' || !$this->wantsCampaignJson())) {
            $this->campaignSaveError('Reload the editor before previewing.');
        }
        foreach (['id','revision','body','summary','title','slug','status'] as $field) {
            if (isset($_POST[$field]) && !is_string($_POST[$field])) $this->campaignSaveError('Invalid campaign field.');
        }
        $id = trim($_POST['id'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        if ($slug === '') $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title) ?? '', '-'));
        if (!$preview && ($title === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug))) {
            $this->campaignSaveError('Enter a title and a URL slug using lowercase letters, numbers, and hyphens.');
        }
        $data = ['slug' => $slug, 'title' => $title];
        if ($id !== '') $data['id'] = $id;
        $current = null;
        foreach ((new ResourceService('campaign_pages'))->all() as $existing) {
            if ($id !== '' && (string)($existing['id'] ?? '') === $id) $current = $existing;
            if (!$preview && ($existing['slug'] ?? '') === $slug && (string)($existing['id'] ?? '') !== $id) {
                $this->campaignSaveError('That URL slug belongs to another campaign. Choose a unique slug.');
            }
        }
        if ($id !== '' && ($current === null || !hash_equals(ResourceService::revision($current), $_POST['revision'] ?? ''))) {
            $this->campaignSaveError('This campaign changed since you opened it. Reload and edit the latest version.', status: 409);
        }
        try {
            $data += CampaignPageService::detailFields($_POST, $current ?? []);
            if (isset($data['detail_sections']) || isset($current['detail_sections'])) {
                $before = $current['detail_sections'] ?? [];
                $after = $data['detail_sections'] ?? $before;
                $published = static fn(array $rows, string $status): array => $status === 'published'
                    ? array_values(array_filter($rows, static fn($row) => is_array($row) && ($row['visible'] ?? false) === true)) : [];
                (new MediaService())->assertCmsReferences(
                    ['draft'=>$before, 'published'=>$published(is_array($before) ? $before : [], (string)($current['status'] ?? 'draft'))],
                    ['draft'=>$after, 'published'=>$published($after, $_POST['status'] ?? 'draft')]
                );
            }
        } catch (\DomainException|\InvalidArgumentException $error) {
            $this->campaignSaveError($error->getMessage());
        }
        if ($preview) {
            // Render only the validated overview. No media, payment or enquiry processing.
            $campaign = array_replace($current ?? [], $data, [
                'body' => trim($_POST['body'] ?? ''),
                'status' => ($_POST['status'] ?? '') === 'published' ? 'published' : 'draft',
            ]);
            ob_start();
            try {
                require app_path('views/partials/campaign-overview.php');
                $html = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $this->jsonResponse(['html' => $html]);
            return;
        }
        foreach (['summary','body','image_url','cta_label','cta_url','form_title','form_intro','form_button','form_success','seo_title','seo_description'] as $field) {
            $data[$field] = trim((string)($_POST[$field] ?? ''));
        }
        foreach (['form_phone', 'form_message'] as $field) {
            $data[$field] = in_array($_POST[$field] ?? '', ['optional','required','hidden'], true) ? $_POST[$field] : 'optional';
        }
        try {
            $data += CampaignPageService::programFields($_POST);
            $data += CampaignPageService::paymentFields($_POST);
        } catch (\InvalidArgumentException $error) {
            $this->campaignSaveError($error->getMessage());
        }
        $data['form_require_otp'] = !empty($_POST['form_require_otp']);
        $fieldsJson = $_POST['form_fields'] ?? '';
        $decodedFields = is_string($fieldsJson) ? (trim($fieldsJson) === '' ? [] : json_decode($fieldsJson)) : null;
        if (!is_array($decodedFields)) $this->campaignSaveError('Send the custom fields as a list.');
        if (count($decodedFields) > CampaignPageService::MAX_FIELDS) {
            $this->campaignSaveError('Add at most ' . CampaignPageService::MAX_FIELDS . ' custom fields.');
        }
        [$data['form_fields'], $fieldErrors] = CampaignPageService::validateFields($decodedFields);
        if ($fieldErrors !== []) $this->campaignSaveError('Correct the highlighted custom fields and save again.', $fieldErrors);
        $data['status'] = ($_POST['status'] ?? '') === 'published' ? 'published' : 'draft';
        try { ClinicKnowledgeService::assertProgrammeProjection(array_replace($current ?? [], $data)); }
        catch (\InvalidArgumentException $error) { $this->campaignSaveError($error->getMessage()); }
        try { $uploaded = $this->uploadedMedia('campaign_pages'); }
        catch (\InvalidArgumentException $error) { $this->campaignSaveError($error->getMessage()); }
        if ($uploaded && $data['image_url'] === '') $data['image_url'] = (string)$uploaded[0]['url'];
        try { $record = (new ResourceService('campaign_pages'))->save($data, $id !== '' ? (string)($_POST['revision'] ?? '') : null); }
        catch (\DomainException $error) { $this->campaignSaveError($error->getMessage(), status: 409); }
        if ($uploaded) (new MediaService())->recordUsage($uploaded, 'campaign_pages', (string)$record['id'], $title);
        (new AuditLogService())->record('save','campaign_pages',(string)$record['id'],['fields'=>array_keys($data),'uploaded_media'=>count($uploaded)]);
        $this->flash('Campaign page saved.', 'success');
        if ($this->wantsCampaignJson()) $this->jsonResponse(['redirect' => '/admin/campaigns']);
        $this->redirect('/admin/campaigns');
    }
    private function wantsCampaignJson(): bool {
        return ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';
    }
    private function campaignSaveError(string $message, array $fieldErrors = [], int $status = 422): never {
        if ($this->wantsCampaignJson()) {
            $this->jsonResponse(['error' => $message, 'fieldErrors' => (object)$fieldErrors], $status);
        }
        $this->flash($message, 'error');
        $this->redirect('/admin/campaigns');
    }
    public function deleteCampaign(): void{
        $this->requireModule('campaigns');
        $id = trim((string)($_POST['id'] ?? ''));
        if ($id !== '') {
            (new ResourceService('campaign_pages'))->delete($id);
            (new AuditLogService())->record('delete','campaign_pages',$id);
        }
        $this->flash('Campaign page deleted.', 'info');
        $this->redirect('/admin/campaigns');
    }
    public function settings(): void {
        // All three guarded forms must hash the same full row as the write path.
        // The public projection deliberately omits private menu drafts.
        $this->render('admin/settings', [
            'pageTitle'=>'Settings', 'title'=>'Site Settings',
            'settings'=>(new SettingsService())->admin(),
            'adminCredentials'=>(new EnvService())->adminCredentials(),
        ]);
    }

    private function redirectToSection(string $path, string $section): never {
        // Fragments are not sent back to PHP. Keep the message beside the form
        // after the redirect, including when browser scripts are unavailable.
        if (is_array($_SESSION['flash'] ?? null)) $_SESSION['flash']['section'] = $section;
        $this->redirect($path . '#' . $section);
    }

    public function saveSettings(): void{
        // The settings page posts several independent forms to this one action, so only
        // apply the fields actually submitted. Defaulting absent keys would blank out
        // every field belonging to the other forms (notably the GST configuration).
        $service = new SettingsService();
        if (array_key_exists('fee_action',$_POST)) {
            try {
                (new \App\Services\ConsultationFeeService())->save($_POST,is_string($_POST['fee_revision']??null)?$_POST['fee_revision']:'');
                (new AuditLogService())->record('save','settings','public',['fields'=>['consultation_catalogue']]);
                $this->flash('Consultation catalogue saved.','success');
            } catch (\InvalidArgumentException | \DomainException $error) { $this->flash($error->getMessage(),'error'); }
            catch (\Throwable) { $this->flash('Could not save the consultation catalogue.','error'); }
            $this->redirectToSection('/admin/settings', 'consultation-catalogue');
        }
        if (array_key_exists('clinic_phones', $_POST) || array_key_exists('clinic_whatsapp', $_POST) || array_key_exists('support_whatsapp', $_POST)) {
            try {
                $service->saveClinicChannels($_POST['clinic_phones']??null,$_POST['clinic_whatsapp']??null,is_string($_POST['contact_revision']??null)?$_POST['contact_revision']:'',$_POST['support_whatsapp']??null);
                (new AuditLogService())->record('save','settings','public',['fields'=>['clinic_phones','clinic_whatsapp','support_whatsapp']]);
                $this->flash('Contact channels saved.','success');
            } catch (\InvalidArgumentException | \DomainException $error) { $this->flash($error->getMessage(),'error'); }
            catch (\Throwable) { $this->flash('Could not save contact channels.','error'); }
            $this->redirectToSection('/admin/settings', 'contact-channels');
        }
        if (array_key_exists('foundation_customers_min', $_POST)) {
            try {
                $revision = is_string($_POST['foundation_revision'] ?? null) ? $_POST['foundation_revision'] : '';
                $service->saveFoundationCustomersMin($_POST['foundation_customers_min'], $revision);
                (new AuditLogService())->record('save','settings','public',['fields'=>['foundation_customers_min']]);
                $this->flash('Foundation figure saved.','success');
            } catch (\InvalidArgumentException | \DomainException $error) {
                $this->flash($error->getMessage(),'error');
            } catch (\Throwable) {
                $this->flash('The figure could not be saved. Please reload and try again.','error');
            }
            $this->redirectToSection('/admin/settings', 'foundation-settings');
        }
        // Only patch the submitted fields, so an unrelated settings save cannot overwrite the figure.
        $settings = [];
        foreach (['shipping_mode','currency','timezone','gstin','gst_legal_name','gst_trade_name','gst_address','gst_state','gst_state_code','default_hsn_code'] as $key) {
            if (array_key_exists($key, $_POST)) $settings[$key] = trim((string)$_POST[$key]);
        }
        if (array_key_exists('flat_rate', $_POST)) $settings['flat_rate'] = max(0, (float)$_POST['flat_rate']);
        if (array_key_exists('default_gst_rate', $_POST)) $settings['default_gst_rate'] = max(0, min(100, (float)$_POST['default_gst_rate']));
        $changedModules = [];
        foreach (array_keys(SettingsService::MODULES) as $key) {
            $field = 'module_' . $key;
            if (!array_key_exists($field, $_POST)) continue;
            $settings[$field] = ((string)$_POST[$field] === '1') ? '1' : '0';
            $changedModules[] = $field;
        }
        try {
            $service->savePublic($settings);
            try { (new AuditLogService())->record('save','settings','public',['fields'=>array_merge(array_values(array_intersect(['shipping_mode','flat_rate','currency','timezone','gstin'], array_keys($_POST))), $changedModules)]); }
            catch (\Throwable) { error_log('Settings audit unavailable after confirmed save'); }
            $this->flash($changedModules ? 'Site modules saved.' : 'Settings saved.','success');
        } catch (\DomainException $error) {$this->flash($error->getMessage(),'error');}
        catch (\Throwable) {$this->flash('Could not save site settings.','error');}
        if ($changedModules) $this->redirectToSection('/admin/settings','site-modules');
        $this->redirect('/admin/settings');
    }
    public function saveAdminCredentials(): void{
        try {(new EnvService())->saveAdminCredentials($_POST);}
        catch (\DomainException $error) {$this->flash($error->getMessage(),'error');$this->redirectToSection('/admin/settings', 'admin-login');}
        catch (\Throwable) {$this->flash('Could not save administrator settings.','error');$this->redirectToSection('/admin/settings', 'admin-login');}
        (new AuditLogService())->record('save','admin-credentials','env');
        $this->flash('Admin credentials saved.','success');
        $this->redirectToSection('/admin/settings', 'admin-login');
    }
    public function integrations(): void {
        $secrets=new SecretService();
        $config=$secrets->getModelConfig();
        header('Cache-Control: private, no-store');
        try {
            $values = $secrets->all(true, $storageRevision);
        } catch (\Throwable) {
            $this->render('admin/integrations',['pageTitle'=>'Integrations','storageUnavailable'=>true]);
            return;
        }
        $checks = [];
        foreach (['live','test'] as $mode) {
            if (empty($values['cashfree_'.$mode.'_secret_key'])) continue;
            try {
                $checks[$mode] = (new \App\Services\CashfreeConnection())->latest($values['cashfree_revision'], $mode);
            } catch (\Throwable) {
                $checks[$mode] = false;
            }
        }
        try { $routing=\App\Services\AiModelRouter::overview($config); }
        catch (\Throwable) { $routing=null; }
        $this->render('admin/integrations',['pageTitle'=>'Integrations','secrets'=>$values,'routing'=>$routing,'cashfreeChecks'=>$checks,'integrationRevision'=>$storageRevision,
            'probeTargets'=>\App\Services\AiClient::probeTargets($config),
            'googleCallbackUri'=>\App\Services\GoogleCustomerAuthService::callbackUri()]);
    }
    private function cashfreeSettings(string $action): void {
        $service = new SecretService();
        $outcome = 'unavailable';
        try {
            if ($action === 'storage') {
                $settings = $service->all();
                if (!empty($settings['cashfree_unavailable'])) throw new \RuntimeException('Payment settings unavailable.');
                \App\Services\CashfreeSettings::seal(['test'=>'storage']);
                $outcome = 'storage_ready';
                $this->flash('Cashfree private storage passed the encryption and read-back check. No credentials or payment settings were changed.', 'success');
            } elseif ($action === 'save') {
                $service->saveCashfree($_POST);
                $outcome = 'saved';
                $this->flash('Cashfree settings saved. Check the saved connection before enabling payments.', 'success');
            } elseif (in_array($action, ['check_test','check_live'], true)) {
                $mode = substr($action, 6);
                $outcome = (new \App\Services\CashfreeConnection())->check($mode)['result'];
                $message = match ($outcome) {
                    'reachable' => 'Cashfree is reachable. This check does not verify settlement. No order was created or payment taken.',
                    'unauthorized' => 'Cashfree rejected the saved credentials. Check the environment and key pair.',
                    default => 'Cashfree could not confirm the connection. Check network access and the merchant dashboard.',
                };
                $this->flash($message, $outcome === 'reachable' ? 'success' : 'error');
            } else {
                throw new \InvalidArgumentException('Choose a Cashfree settings action.');
            }
        } catch (\InvalidArgumentException $error) {
            $this->flash($error->getMessage(), 'error');
        } catch (\Throwable $error) {
            // Never render an exception, filesystem path, database detail or gateway response.
            $reason = match ($error->getMessage()) {
                'Private payment key directory unavailable.', 'Payment keys require private storage.' => 'The host needs a private, writable payment directory outside the website.',
                'Private payment key unavailable.', 'Private key write failed.' => 'Check the private payment key and its file permissions. Do not replace an existing key.',
                'Payment encryption unavailable.' => 'Enable PHP OpenSSL with AES-256-GCM on the host.',
                'Legacy payment encryption unavailable.' => 'Enable PHP Sodium to read the saved pair.',
                'Payment settings write failed.' => 'The database could not save the settings. Check database access and retry.',
                'Payment settings readback failed.' => 'The database save could not be confirmed. Reload to check its status before retrying.',
                'Payment settings unavailable.' => 'The existing settings could not be opened. Check the database and private key backup.',
                default => 'Run the private storage check and confirm access to the integrations database.',
            };
            $this->flash('Cashfree settings unavailable. '.$reason, 'error');
        }
        if (!isset(\App\Services\CashfreeConnection::LABELS[$outcome])) {
            (new AuditLogService())->record($action==='save'?'save':'test','integrations','cashfree',['result'=>$outcome]);
        }
        $this->redirectToSection('/admin/integrations', 'cashfree');
    }

    public function saveIntegrations(): void {
        if (isset($_POST['analytics_action'])) {
            try {
                $store = new SecretService();
                $settings = $store->all(true,$revision);
                if ($revision !== ($_POST['integration_revision'] ?? null)) throw new \LogicException();
                if ($_POST['analytics_action'] === 'connect') {
                    $this->redirect(GoogleSiteKitClient::authorize($settings,$revision,$_SESSION,time()));
                }
                if ($_POST['analytics_action'] !== 'disconnect' || empty($settings['analytics_refresh'])) throw new \LogicException();
                $store->save(['analytics_refresh'=>'','analytics_binding'=>''],$revision);
                unset($_SESSION['ga_consent'],$_SESSION['google_report_cache']);
                (new AuditLogService())->record('disconnect','integrations','analytics');
                $this->flash('Removed the Analytics connection from this site.','success');
            } catch (\Throwable) {
                $this->flash('Could not change Analytics access. Reload and check the Google settings.','error');
            }
            $this->redirect('/admin#traffic');
        }
        if (isset($_POST['setup_provider'])) {
            $provider = is_string($_POST['setup_provider']) ? $_POST['setup_provider'] : '';
            try {
                $section = \App\Services\OwnerIntegrationSetup::save($provider, $_POST, new SecretService());
                (new AuditLogService())->record('save','integrations',$provider,['source'=>'owner_setup']);
                $this->flash('Credentials saved. Check the remaining settings and test the connection.', 'success');
                $this->redirectToSection('/admin/integrations', $section);
            } catch (\InvalidArgumentException $error) {
                $this->flash($error->getMessage(), 'error');
            } catch (\Throwable) {
                $this->flash('Could not save the credentials. Reload Integrations and try again.', 'error');
            }
            $this->redirect('/admin/agent');
            return;
        }
        if (isset($_POST['cashfree_revision']) || isset($_POST['cashfree_action'])) {
            $this->cashfreeSettings(is_string($_POST['cashfree_action'] ?? null) ? $_POST['cashfree_action'] : '');
            return;
        }
        try {
            $input = $_POST;
            $revision = $input['integration_revision'] ?? null;
            if (!is_string($revision) || $revision === '') {
                throw new \InvalidArgumentException('Reload Integrations before saving.');
            }
            if ((!empty($input['remove_credentials']) || !empty($input['disconnect_google_reports']))
                && ($input['confirm_removal'] ?? '') !== '1') {
                throw new \InvalidArgumentException('Confirm removal of the selected connection fields before saving.');
            }
            unset($input['integration_revision'], $input['confirm_removal'], $input['_csrf']);
            $values = \App\Integrations\GoogleSiteKit\GoogleSiteKitClient::settings($input);
            $changes = SecretService::integrationChanges($values);
            (new SecretService())->save($changes, $revision);
            $tracked = SecretService::FORM_CREDENTIALS + SecretService::CONNECTION_IDS + ['google_reporting_key'=>'Reporting'];
            $submitted = array_intersect_key($changes, $tracked);
            (new AuditLogService())->record('save','integrations','secrets',[
                'source'=>'integrations',
                'routing'=>array_intersect_key($changes,array_flip(['ai_rotation','ai_failure_limit','ai_cooldown_seconds'])),
                'supplied'=>array_keys(array_filter($submitted, static fn($value)=>$value!=='')),
                'removed'=>array_keys(array_filter($submitted, static fn($value)=>$value==='')),
            ]);
            $this->flash('Integration settings saved.', 'success');
        } catch (\InvalidArgumentException $error) {
            $this->flash($error->getMessage(), 'error');
        } catch (\Throwable) {
            $this->flash('Integration settings could not be saved. Try again.', 'error');
        }
        // A section is navigation state only. Never submit it to credential storage.
        $section = $_GET['section'] ?? '';
        if (!is_string($section) || !in_array($section, self::INTEGRATION_SECTIONS, true)) $section = 'model-settings';
        $this->redirectToSection('/admin/integrations', $section);
    }

    public function pageSpeed(): void {
        $client=new \App\Integrations\GoogleSiteKit\PageSpeedClient();
        $config=require app_path('config/database.php');
        $origin=(string)($config['app_url']??'');
        $key=(string)((new SecretService())->all()['google_pagespeed_key']??'');
        $_SESSION['pagespeed_reports']??=[];
        $reports=$client->results($origin,$key,$_SESSION['pagespeed_reports'],time());
        $this->render('admin/pagespeed',['pageTitle'=>'PageSpeed Insights','reports'=>$reports,'origin'=>$origin,'keyConfigured'=>$key!=='']);
    }
    public function runPageSpeed(): void {
        try {
            $path=$_POST['path']??null;$strategy=$_POST['strategy']??null;
            if (!is_string($path)||!is_string($strategy)) throw new \InvalidArgumentException('Select a public page and strategy.');
            $config=require app_path('config/database.php');
            $key=(string)((new SecretService())->all()['google_pagespeed_key']??'');
            $_SESSION['pagespeed_reports']??=[];
            $report=(new \App\Integrations\GoogleSiteKit\PageSpeedClient())->run((string)($config['app_url']??''),$path,$strategy,$key,$_SESSION['pagespeed_reports']);
            $this->flash($report['state']==='ready'?'PageSpeed report available.':'Check the report status below.',$report['state']==='ready'?'success':'warning');
            try {(new AuditLogService())->record('run','pagespeed',$strategy,['path'=>$path,'state'=>$report['state']]);}
            catch (\Throwable) {error_log('PageSpeed audit unavailable');}
        } catch (\InvalidArgumentException $error) {$this->flash($error->getMessage(),'error');}
        catch (\Throwable) {$this->flash('PageSpeed could not complete.','error');}
        $this->redirect('/admin/pagespeed');
    }

    public function searchPerformance(): void {
        $this->seoOverrides['title'] = 'Search performance';
        $days = (int)($_GET['days'] ?? 28);
        if (!in_array($days, [7, 28, 90], true)) $days = 28;
        $_SESSION['google_report_cache'] ??= [];
        $reports = (new \App\Integrations\GoogleSiteKit\GoogleSiteKitClient())->reports((new SecretService())->all(), $days, $_SESSION['google_report_cache']);
        $this->render('admin/search-performance', ['pageTitle'=>'Search performance', 'reports'=>$reports, 'days'=>$days]);
    }
    public function agent(): void{
        header('Cache-Control: private, no-store');
        $secrets = new SecretService();
        $modelConfig = $secrets->getModelConfig();
        $setupCards = \App\Services\OwnerIntegrationSetup::cards($secrets, $modelConfig);
        // Everything the owner may write @ against, so the chat can autocomplete rather
        // than making them remember slugs and filenames.
        $attachables = (new \App\Services\AgentAttachmentService())->catalogue();
        $this->render('admin/agent',['pageTitle'=>'Enterprise Agent','modelConfig'=>$modelConfig,'setupCards'=>$setupCards,'attachables'=>$attachables,'campaignsEnabled'=>module_on('campaigns')]);
    }
    public function agentActivity(): void {
        $dashboardDays = ($_GET['days'] ?? null) === '30' ? 30 : 7;
        $agentMonitoring = $agentTraces = $health = null;
        $audit = new AuditLogService();
        $now = time();
        try { $health = $audit->dashboardForPeriod($dashboardDays, $now); }
        catch (\Throwable) { error_log('Agent health report unavailable'); }
        try {
            $agentMonitoring = AuditLogService::agentSummary($audit->agentRunsBetween($now - 86400, $now), $now);
            $agentTraces = $audit->latestAgentTraces($now);
        } catch (\Throwable) { error_log('Recent agent activity unavailable'); }
        $modelConfig = (new SecretService())->getModelConfig();
        $this->render('admin/agent-activity', ['pageTitle'=>'Agent activity'] +
            compact('modelConfig','dashboardDays','agentMonitoring','agentTraces','health'));
    }
    /** Explicit owner reads use the same checked records as the model and never enter the conversation. */
    private function quickReport(): void {
        header('Cache-Control: private, no-store');
        $report = $_POST['quick_report'];
        if (!is_string($report) || array_diff(array_keys($_POST), ['_csrf','quick_report']) || $_FILES) {
            $this->jsonResponse(['error'=>'Choose one report.'], 422);
        }
        $ability = match ($report) {
            'overview' => 'owner_dashboard_summary',
            'support' => 'support_enquiries',
            'appointments' => 'appointment_summary',
            'therapy' => 'therapy_enquiry_summary',
            default => null,
        };
        if ($ability === null) $this->jsonResponse(['error'=>'Unknown report.'], 422);
        try {
            $db = new \App\Services\DatabaseService();
            $registry = new \App\Services\NativeAbilityRegistry($db, 'admin', (new SettingsService($db))->strictModules());
            if (!$registry->inspect($ability)) $this->jsonResponse(['error'=>'This report is unavailable.'], 404);
            $data = $registry->invoke($ability, []);
            if (isset($data['error'])) $this->jsonResponse(['error'=>'Could not load the report. Try again.'], 503);
            // Expose only the numeric projection. The provider and the client cannot choose fields or source links.
            [$scope, $source, $counts] = match ($report) {
                'overview' => ['Current totals across the site.', '/admin', [
                    'Registered users'=>$data['registered_users'], 'Practitioners'=>$data['consultants'],
                    'Support enquiries'=>$data['support_tickets'], 'Historical appointments'=>$data['historical_appointments'],
                ]],
                'support' => ['All inbox enquiries. Awaiting reply includes closed enquiries without a reply.', '/admin/support-tickets', [
                    'Total'=>$data['total'], 'Open'=>$data['by_status']['open'],
                    'Awaiting reply'=>$data['awaiting_reply'], 'Closed'=>$data['by_status']['closed'],
                ]],
                'appointments' => ['Historical appointments only. Current therapy requests are separate.', '/admin/appointments', [
                    'Total'=>$data['total'], 'Completed'=>$data['by_status']['completed'],
                    'Cancelled'=>$data['by_status']['cancelled'], 'Declined'=>$data['by_status']['declined'],
                ]],
                'therapy' => ['Programme enquiries received in the last 30 days. These counts do not confirm any appointments.', '/admin/contact-submissions', [
                    'Requests'=>$data['request_count'], 'New'=>$data['inbox_status']['new'],
                    'Read'=>$data['inbox_status']['read'], 'Closed'=>$data['inbox_status']['closed'],
                ]],
            };
            $metrics = [];
            foreach ($counts as $label=>$value) {
                if (!is_int($value) || $value < 0) throw new \UnexpectedValueException();
                $metrics[] = ['label'=>$label, 'value'=>$value];
            }
            $this->jsonResponse(compact('report','metrics','scope','source'));
        } catch (\Throwable) {
            $this->jsonResponse(['error'=>'Could not load the report. Try again.'], 503);
        }
    }

    public function agentAsk(): void{
        if (($_POST['intent']??null)==='webmcp') { $this->browserTools('admin'); return; }
        if (array_key_exists('quick_report', $_POST)) { $this->quickReport(); return; }
        $message = is_string($_POST['message'] ?? null) ? trim($_POST['message']) : '';
        $message = \App\Services\AgentSessionService::redact($message);
        $chat = new AgentConversation('admin');
        $turnId = $this->handleConversation($chat, $message);
        if ($message === '' || mb_strlen($message) > 8000) {
            $this->jsonResponse(['error'=>'Enter a message of 1 to 8,000 characters.'], 422);
            return;
        }
        $startedAt = microtime(true);
        $trace = new \App\Services\AgentRunTrace();
        header('X-Agent-Trace: ' . $trace->id);
        $this->journalResponse($chat, $turnId, $message, $trace, true);
        try {
            // @terms, @privacy, @some-article and @filename.jpg pull that document into
            // the prompt. Resolved here so both a draft command and an ordinary question
            // can refer to one.
            $attachments = (new \App\Services\AgentAttachmentService())->resolve($message);

            // /create-blog returns a form. Reject old retail commands without invoking a model.
            // The agent never writes to the site: the owner reads the draft and saves it
            // through the same route the normal admin screens post to.
            $command = \App\Services\AgentDraftService::command($message);
            if ($command !== null) {
                if ($command === 'create-blog' && !module_on('blog')) {
                    $this->jsonResponse(['error'=>'Blog is disabled. Enable it in Site Settings before drafting an article.'],409);
                    return;
                }
                if ($command === 'add-product') {
                    $this->jsonResponse(['error'=>'Retail product drafting is retired in bapXcms.'],409);
                    return;
                }
                $draft = (new \App\Services\AgentDraftService(ai: new \App\Services\AiClient(trace: $trace)))->draft(
                    $command,
                    \App\Services\AgentDraftService::subject($message),
                    $attachments['context']
                );
                $draft['missing'] = $attachments['missing'];
                $outcome = match ($draft['mode']) {
                    'generated' => 'draft',
                    'manual' => 'manual',
                    default => 'draft_unavailable',
                };
                (new AuditLogService())->agentRun('admin', $outcome, $startedAt, $trace, $command);
                $this->jsonResponse(['draft' => $draft]);
                return;
            }
            $secrets = new SecretService();
            $modelConfig = $secrets->getModelConfig();
            $tools=new \App\Services\AgentToolRegistry(question:$message);
            $context='Retail commerce is retired. Use service, CMS and CRM abilities only.';
            $context.="\nUse an authorized tool for current operational records. Do not load unrelated data for ordinary writing or conversation.";
            if ($attachments['context'] !== '') {
                $context .= "\n\nDocuments the owner attached with @:" . $attachments['context'];
            }
            if (empty($modelConfig['apiKey'])) {
                (new AuditLogService())->agentRun('admin', 'error', $startedAt, $trace);
                $this->jsonResponse(['error'=>'Set up a model API key in Integrations before starting a chat.',
                    'response_mode'=>'unavailable','missing'=>$attachments['missing']],503);
                return;
            }
            if ($turnId !== null) $context .= $chat->promptContext();
            $answer = $this->callAiApi($modelConfig, $message, $context, $trace, $tools);
            $failed = $answer === '' || \App\Services\AiClient::isError($answer) || !$trace->hasCompletedInference();
            (new AuditLogService())->agentRun('admin', $failed ? 'error' : 'model', $startedAt, $trace);
            if ($failed) {
                $this->jsonResponse(['error'=>'The model could not answer. '.($trace->failureSummary() ?: 'No verified response').'. Retry or check Recent runs.',
                    'response_mode'=>'unavailable','missing'=>$attachments['missing']],502);
                return;
            }
            $response = ['answer' => $answer, 'answer_model'=>$trace->answerModel(), 'missing' => $attachments['missing']] + $tools->replyMetadata($trace);
            if ($response['response_mode']==='model_with_retrieval' && ($ui=$tools->observedUi($trace->id))!==null) $response['a2ui']=$ui;
            if ($turnId !== null) $chat->remember($turnId, $message, $response, $trace->id);
            $this->jsonResponse($response);
        } catch (\Throwable $e) {
            (new AuditLogService())->agentRun('admin', 'error', $startedAt, $trace);
            error_log('Owner agent failed: ' . get_class($e));
            $this->jsonResponse(['error'=>'The agent could not complete the request. Please try again.'],500);
        }
    }
    /**
     * The provider call now lives in AiClient, shared with the customer support agent,
     * which used to hardcode its own endpoint and model and so ignored whatever the
     * admin had configured here. This method keeps the admin's prompt and its
     * error-to-screen behaviour.
     */
    private function callAiApi(array $config, string $message, string $context, \App\Services\AgentRunTrace $trace, \App\Services\AgentToolRegistry $tools): string {
        // "Answer directly / give only the final answer" produced a bare "5" for
        // "how many enquiries came for orders" — and that 5 was the order count from
        // the statistics blob, not enquiries, of which there are none. A number with no
        // stated source is unverifiable, so the persona now asks for the figure, how it
        // was arrived at, and what was checked.
        $prompt = $tools->instructions($message) . "\nYou are the admin analyst for this service business, talking to its authorized owner. If the business identity or contact facts are relevant, look up the published site identity. "
            . "For operational questions be brief and concrete. For drafting, rewriting or explanations, follow the requested format and length.\n"
            . "When you give a number, say what it counts, where it came from, and any judgement you made "
            . "to arrive at it. If a word in the question is open to interpretation, say how you read it.\n"
            . "If the data shows none of something, say so plainly. Never substitute a different number that "
            . "happens to be available.\n"
            . "End with the single most useful next step, when there is one.\n"
            . "Do not restate your role, the context, the constraints or the question. Do not show your reasoning "
            . "or a plan.\n"
            . "You can look things up. Use the tools for current service operations, "
            . "support enquiry, article or campaign page, instead of saying you do not have the "
            . "information. Only report what a tool returned; never invent a booking, payment or a "
            . "figure.\n"
            . "\n" . \App\Services\AgentSessionService::redact($context) . "\n\nQuestion: " . \App\Services\AgentSessionService::redact($message);
        $client = new \App\Services\AiClient(trace: $trace);
        return $client->completeWithTools($prompt, $tools, requireTool:false,
            verifyAnswer:static function(string $answer) use ($message, $tools, $trace): ?string {
                $candidate = \App\Services\SupportBotService::verifiedReply($message, $answer, $tools, $trace);
                if ($candidate !== null && self::isBareFigure($candidate) && !self::wantsNumberOnly($message)) {
                    $trace->markProviderResponseUnusable('bare_figure');
                    return null;
                }
                return $candidate;
            }
        );
    }

    /** A reply that is only a number, with nothing saying what it counts. */
    private static function isBareFigure(string $answer): bool {
        $stripped = trim(preg_replace('/[\s*_`#.,:₹%-]+/u', '', $answer) ?? '');
        return $stripped !== '' && mb_strlen($stripped) <= 12 && preg_match('/^\d+$/', $stripped) === 1;
    }

    /** The owner explicitly asked for just the figure. */
    private static function wantsNumberOnly(string $question): bool {
        return (bool)preg_match(
            '/\b(?:just|only)\s+(?:the\s+)?(?:number|count|figure|total)\b'   // "just the number"
            . '|\b(?:number|count|figure|total)\s+only\b'                     // "the count only"
            . '|\bno\s+explanation\b/i',
            $question
        );
    }
    public function cmsPages(): void {
        $service=new \App\Services\CmsPageService();
        $pages=[];$editor=null;$pageError='';$schemaReady=null;
        try {
            $schemaReady=$service->ready();
            if ($schemaReady) $pages=$service->listing();
            if ($schemaReady && isset($_GET['slug'])) $editor=$service->editor(\App\Services\CmsPageService::slug($_GET['slug']));
        } catch (\DomainException | \InvalidArgumentException $e) {$pageError=$e->getMessage();}
        catch (\Throwable $e) {$pageError='Page storage is unavailable. Reload before editing.';error_log('CMS pages: '.get_class($e));}
        $pageForms = [];
        if ($editor !== null && in_array('enquiry_form', array_column(\App\Services\CmsPageService::editDocument($editor['state'])['sections'], 'type'), true)) {
            $pageForms = $service->availableForms();
        }
        $pageImages = [];
        if ($editor !== null && in_array('image_text', array_column(\App\Services\CmsPageService::editDocument($editor['state'])['sections'], 'type'), true)) {
            try { $pageImages = (new MediaService())->pageImages(); }
            catch (\Throwable $error) {
                $pageImages = null;
                error_log('Page image library unavailable: '.get_class($error));
            }
        }
        header('Cache-Control: private, no-store');
        $this->render('admin/cms-pages',['pageTitle'=>'Pages','pages'=>$pages,'editor'=>$editor,'pageError'=>$pageError,
            'schemaReady'=>$schemaReady,'pageImages'=>$pageImages,'pageForms'=>$pageForms]);
    }

    public function saveCmsPage(): void {
        $target='/admin/pages';
        try {
            if (($_POST['page_action']??null)==='initialize') {
                if (($_POST['confirm']??null)!=='1') throw new \InvalidArgumentException('Confirm page storage initialization.');
                (new \App\Services\CmsPageService())->initialize();
                $this->flash('Page storage is ready.','success');
                try {(new AuditLogService())->record('initialize','cms-page','cms_pages');}
                catch (\Throwable $e) {error_log('CMS schema audit unavailable after confirmed initialization');}
                $this->redirect($target);
            }
            $slug=\App\Services\CmsPageService::slug($_POST['slug']??null);
            $target.='?slug='.rawurlencode($slug);
            $action=$_POST['page_action']??null;
            if (!is_string($action)) throw new \InvalidArgumentException('Choose a page action.');
            $service=new \App\Services\CmsPageService();
            if ($action==='create') {
                $title=\App\Services\CmsSectionRegistry::text($_POST['title']??null,120);
                $service->create($slug,$title);
            } else {
                $revision=$_POST['revision']??null;
                if (!is_string($revision)) throw new \InvalidArgumentException('Page revision required.');
                $input=null;
                if (in_array($action,['publish','unpublish','restore','discard'],true)) {
                    if (($_POST['confirm']??null)!=='1') throw new \InvalidArgumentException('Confirm the page action.');
                } else {
                    if (!is_array($_POST['page']??null)) throw new \InvalidArgumentException('Page fields required.');
                    $input=\App\Services\CmsPageService::formDocument($_POST['page']);
                }
                $service->save($slug,$revision,$action,$input);
            }
            $this->flash(match($action) {'publish'=>'Page published.','unpublish'=>'Page unpublished.','restore'=>'Previous publication restored.','discard'=>'Draft discarded.',default=>'Draft saved.'},'success');
            try {(new AuditLogService())->record(explode(':',$action,2)[0],'cms-page',$slug);}
            catch (\Throwable $e) {error_log('CMS page audit unavailable after confirmed save');}
        } catch (\DomainException | \InvalidArgumentException $e) {$this->flash($e->getMessage(),'error');}
        catch (\Throwable $e) {error_log('CMS page write: '.get_class($e));$this->flash('Page change could not be confirmed. Reload before trying again.','error');}
        $this->redirect($target);
    }

    public function siteProfile(): void{
        $error='';$editor=null;$needsSetup=false;
        try {
            // An unavailable read or a legacy row must never look like an empty installation.
            $settings=(new SettingsService())->strictPublic();
            // Test mode short-circuits DatabaseService::read without checking storage.
            $needsSetup=$settings===[] && getenv('BAPX_TEST_MODE')!=='1';
            if (!$needsSetup) $editor=(new \App\Services\SiteProfileService())->editor();
        }
        catch (\DomainException | \InvalidArgumentException $e) {$error=$e->getMessage();}
        catch (\Throwable) {$error='Site profile settings are unavailable. Reload before editing.';}
        if ($needsSetup) {
            $this->render('admin/site-profile',['pageTitle'=>'Site profile','needsSetup'=>true]);
            return;
        }
        $navigationEditor=null;
        $navigationError='';
        try { $navigationEditor=(new \App\Services\SiteNavigationService())->editor(); }
        catch (\Throwable $e) {
            error_log('Menu editor unavailable: '.get_class($e));
            $navigationError='The menu could not be loaded. Reload before editing.';
        }
        $this->render('admin/site-profile',['pageTitle'=>'Site profile','navigationEditor'=>$navigationEditor,'navigationError'=>$navigationError,'editor'=>$editor,'profileError'=>$error,
            'publishedProfile'=>(new \App\Services\SiteProfileService())->published()]);
    }

    private function saveNavigation(): never {
        $action = is_string($_POST['navigation_action']??null) ? $_POST['navigation_action'] : '';
        $revision = is_string($_POST['navigation_revision']??null) ? $_POST['navigation_revision'] : '';
        try {
            if (array_key_exists('profile_action',$_POST)) throw new \InvalidArgumentException('Save one change at a time.');
            $input = null;
            if ($action==='save_draft') {
                $json = $_POST['navigation_items']??null;
                if (!is_string($json) || strlen($json)>64000 || !str_starts_with(ltrim($json),'[')) {
                    throw new \InvalidArgumentException('Send a list of menu links.');
                }
                try { $input=json_decode($json,true,6,JSON_THROW_ON_ERROR); }
                catch (\JsonException) { throw new \InvalidArgumentException('Enter a valid list of menu links.'); }
            } elseif (!in_array($action,['publish','discard','restore'],true) || ($_POST['confirm']??null)!=='1') {
                throw new \InvalidArgumentException('Confirm the menu action.');
            }
            (new \App\Services\SiteNavigationService())->save($action,$revision,$input);
        } catch (\DomainException | \InvalidArgumentException $error) {
            $this->flash($error->getMessage(),'error');
            $this->redirectToSection('/admin/site-profile', 'site-navigation');
        } catch (\Throwable $error) {
            error_log('Menu write unavailable: '.get_class($error));
            $this->flash('Menu change could not be confirmed. Reload before trying again.','error');
            $this->redirectToSection('/admin/site-profile', 'site-navigation');
        }
        try { (new AuditLogService())->record($action,'site-navigation','primary'); }
        catch (\Throwable) { error_log('Menu audit unavailable after confirmed save'); }
        $this->flash(match($action) {
            'save_draft'=>'Menu draft saved. Review the preview before publishing.',
            'publish'=>'Menu published.',
            'discard'=>'Menu draft discarded.',
            'restore'=>'Previous menu restored.',
        },'success');
        $this->redirectToSection('/admin/site-profile', 'site-navigation');
    }

    public function saveSiteProfile(): void{
        if (array_key_exists('navigation_action',$_POST)) $this->saveNavigation();
        $action=is_string($_POST['profile_action']??null)?$_POST['profile_action']:'';
        $revision=is_string($_POST['profile_revision']??null)?$_POST['profile_revision']:'';
        try {
            $input=null;
            if ($action==='save_draft') {
                $input=$_POST['profile']??null;
                if (!is_array($input)) throw new \InvalidArgumentException('Site profile fields are required.');
            } elseif (!in_array($action,['publish','discard','restore'],true)||($_POST['confirm']??null)!=='1') {
                throw new \InvalidArgumentException('Confirm the site profile action.');
            }
            (new \App\Services\SiteProfileService())->save($action,$revision,$input);
            $this->flash(match($action){
                'save_draft'=>'Draft saved. Review it before publishing.',
                'publish'=>'Site profile published.',
                'discard'=>'Draft discarded.',
                'restore'=>'Previous site profile restored.',
            },'success');
        } catch (\DomainException | \InvalidArgumentException $error) {
            $this->flash($error->getMessage(),'error');
            $this->redirect('/admin/site-profile');
        } catch (\Throwable $error) {
            error_log('Site profile write unavailable: '.get_class($error));
            $this->flash('Site profile change could not be confirmed. Reload before trying again.','error');
            $this->redirect('/admin/site-profile');
        }
        try {(new AuditLogService())->record($action,'site-profile','published-profile');}
        catch (\Throwable) {error_log('Site profile audit unavailable after confirmed save');}
        $this->redirect('/admin/site-profile');
    }

    public function appearance(): void{
        $service=new SettingsService();
        $revision='';$appearanceError='';
        try {$s=$service->appearanceRecord();$revision=ResourceService::revision($s);}
        catch (\DomainException $error) {$s=$service->public();$appearanceError=$error->getMessage();}
        catch (\Throwable) {$s=$service->public();$appearanceError='Site settings are unavailable. Reload before editing.';}
        $this->render('admin/appearance',['pageTitle'=>'Brand appearance','logo_url'=>$s['logo_url']??'','favicon_url'=>$s['favicon_url']??'','appearance_revision'=>$revision,'appearance_error'=>$appearanceError,
            'appearance_motion'=>\App\Services\BrandAssetService::effectiveInteraction($s)]+\App\Services\BrandAssetService::effectivePalette($s));
    }
    public function saveAppearance(): void{
        $service=new SettingsService();
        $assets=new \App\Services\BrandAssetService();
        try {
            $revision=is_string($_POST['appearance_revision']??null)?$_POST['appearance_revision']:'';
            $current=$service->appearanceForRevision($revision);
            $prepared=\App\Services\BrandAssetService::prepare($current,$_POST,$_FILES);
            $created=$assets->storeBatch($prepared['pending']);
            $patch=array_replace($prepared['patch'],$created);
            // Keep immutable assets and inventory records after any uncertain DB outcome.
            $store=new \App\Services\DatabaseService();
            foreach ($created as $url) $store->upsert('media_files',\App\Services\BrandAssetService::mediaRecord($url));
            $service->saveAppearancePatch($patch,$revision);
            $this->flash(isset($_POST['reset_palette'])?'Colours reset. Saved artwork is unchanged.':($patch===[]?'No appearance changes.':'Appearance saved.'),'success');
        } catch (\InvalidArgumentException | \DomainException $error) {
            $this->flash($error->getMessage(),'error');
            $this->redirect('/admin/appearance');
        } catch (\Throwable $error) {
            error_log('Appearance update failed: '.get_class($error));
            $this->flash('Appearance could not be confirmed. Reload the settings before trying again.','error');
            $this->redirect('/admin/appearance');
        }
        // Keep any unexpected audit failure separate from the confirmed persistence outcome.
        if ($patch!==[]) {
            try {(new AuditLogService())->record('save','appearance','brand',['changed_fields'=>array_keys($patch),'reset'=>!empty($_POST['reset_palette'])]);}
            catch (\Throwable) {error_log('Appearance audit unavailable after successful save');}
        }
        $this->redirect('/admin/appearance');
    }
    public function contactSubmissions(): void{
        // Campaign enquiries store their custom answers in form_data, which the generic
        // field list never showed. Pass the column flag so the saved answers appear in
        // the same review table the owner already uses; output is escaped in the view.
        $this->resource('Contact Submissions','contact_submissions',['name','email','phone','subject','message','status'],['formDataColumn'=>true]);
    }
    public function saveContactSubmission(): void{$this->save('contact_submissions');}
    public function deleteContactSubmission(): void{$this->delete('contact_submissions');}
    public function supportTickets(): void {
        header('Cache-Control: private, no-store');
        $service = new \App\Services\SupportTicketService();
        $tickets = $service->inbox();
        usort($tickets,static fn(array $a,array $b): int => strcmp((string)($b['updated_at'] ?? $b['created_at'] ?? ''),(string)($a['updated_at'] ?? $a['created_at'] ?? '')));
        $filter = is_string($_GET['status'] ?? null) && in_array($_GET['status'],['open','answered','closed'],true) ? $_GET['status'] : 'all';
        $search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']),0,120) : '';
        $selected = is_string($_GET['ticket'] ?? null) ? $service->find($_GET['ticket']) : null;
        $counts = ['all'=>count($tickets),'open'=>0,'answered'=>0,'closed'=>0];
        foreach ($tickets as $row) if (in_array($row['status'] ?? 'open',['open','answered','closed'],true)) $counts[$row['status'] ?? 'open']++;
        $tickets = array_values(array_filter($tickets,static fn(array $row): bool => ($filter==='all'||($row['status']??'open')===$filter) && ($search===''||str_contains(mb_strtolower(($row['customer_email']??'').' '.($row['message']??'').' '.($row['id']??'')),mb_strtolower($search)))));
        $selected ??= $tickets[0] ?? null;
        $timeline = []; $session = null; $archiveError = false;
        if ($selected) {
            try { $timeline = (new \App\Services\CustomerCrmService())->timeline((string)($selected['customer_email']??'')); } catch (\Throwable) {}
            if (!empty($selected['session_id'])) {
                try { $session = (new \App\Services\AgentSessionService())->get((string)$selected['session_id']); } catch (\Throwable) { $archiveError=true; }
            }
        }
        $this->render('admin/support-inbox',['pageTitle'=>'Support inbox','tickets'=>array_slice($tickets,0,100),'selected'=>$selected,'counts'=>$counts,'filter'=>$filter,'search'=>$search,'timeline'=>$timeline,'session'=>$session,'archiveError'=>$archiveError]);
    }
    public function saveSupportTicket(): void {
        $id = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : 'reply';
        $value = $_POST['value'] ?? $_POST['reply'] ?? '';
        try {
            if (!is_string($value) || !is_string($_POST['revision'] ?? null)) throw new \InvalidArgumentException('Reload the ticket before saving.');
            (new \App\Services\SupportTicketService())->update($id,$_POST['revision'],$action,$value);
            (new AuditLogService())->record('save','support_tickets',$id,['action'=>$action]);
            $this->flash($action==='reply'?'Reply saved for the customer to track.':($action==='note'?'Internal note added.':'Status updated.'),'success');
        } catch (\InvalidArgumentException | \DomainException $error) { $this->flash($error->getMessage(),'error'); }
        catch (\Throwable) { $this->flash('Unable to save ticket.','error'); }
        $this->redirect('/admin/support-tickets?ticket='.rawurlencode($id));
    }

    public function agentSessions(): void {
        header('Cache-Control: private, no-store');
        $service = new \App\Services\AgentSessionService();
        $items = []; $selected = null; $unavailable = false;
        try {
            $report=$service->recentReport();$items=$report['items'];$unavailable=$report['unavailable']!==[];
            if (is_string($_GET['session'] ?? null)) $selected=$service->get($_GET['session']);
        } catch (\Throwable) { $unavailable=true; }
        $this->render('admin/agent-sessions',['pageTitle'=>'Agent sessions','items'=>$items,'selected'=>$selected,'unavailable'=>$unavailable]);
    }

    public function agentSessionJson(string $id): void {
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow');
        try { $record=(new \App\Services\AgentSessionService())->get($id); }
        catch (\Throwable) { $this->jsonResponse(['error'=>'Archive unavailable.'],503); }
        if (!$record) $this->jsonResponse(['error'=>'Session not found or expired.'],404);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="agent-session-'.$id.'.json"');
        (new AuditLogService())->record('export','agent_sessions',$id);
        echo json_encode($record, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
        exit;
    }

    public function purgeAgentSessions(): void {
        try {
            if (($_POST['confirm']??null)!=='1') throw new \InvalidArgumentException('Confirm cleanup first.');
            $result = (new \App\Services\AgentSessionService())->purgeExpired();
            (new AuditLogService())->record('purge', 'private_agent_journals', 'expired', $result);
            $message = $result['count'].' expired private journal files removed. Historical remote records retained.';
            if (!$result['complete']) {
                $this->flash($message.' Cleanup stopped before it finished. Check file permissions and try again.', 'error');
            } else {
                $this->flash($message, 'success');
            }
        } catch (\Throwable) { $this->flash('Could not remove expired sessions.','error'); }
        $this->redirect('/admin/agent-sessions');
    }

    public function customers(): void {
        header('Cache-Control: private, no-store');
        $service = new \App\Services\CustomerCrmService();
        $search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']),0,120) : '';
        $email = is_string($_GET['email'] ?? null) && filter_var($_GET['email'],FILTER_VALIDATE_EMAIL) ? strtolower($_GET['email']) : '';
        $items = []; $timeline=[]; $unavailable=false;
        try { $items=$service->directory($search); if ($email!=='') $timeline=$service->timeline($email); }
        catch (\Throwable) { $unavailable=true; }
        $this->render('admin/customers',['pageTitle'=>'Customers','items'=>$items,'search'=>$search,'email'=>$email,'timeline'=>$timeline,'unavailable'=>$unavailable]);
    }
    public function emailInbox(): void{$this->render('admin/mailbox',['pageTitle'=>'Email Inbox','title'=>'Email Inbox','box'=>'inbox','items'=>(new MailStorageService())->inbox()]);}
    public function emailOutbox(): void{$this->render('admin/mailbox',['pageTitle'=>'Email Outbox','title'=>'Email Outbox','box'=>'outbox','items'=>(new MailStorageService())->outbox()]);}
    public function media(): void {
        $archived = ($_GET['view'] ?? '') === 'archive';
        $this->render('admin/media', [
            'pageTitle'=>'Media Library', 'archived'=>$archived, 'items'=>(new MediaService())->library($archived)
        ]);
    }

    public function archiveMedia(): void {
        $action = $_POST['action'] ?? '';
        $returnTo = $action === 'restore' ? '/admin/media?view=archive' : '/admin/media';
        if (($_POST['confirm_change'] ?? '') !== '1' || !in_array($action, ['archive', 'restore'], true)) {
            $this->flash('Confirm the selected action first.', 'error');
            $this->redirect($returnTo);
        }
        try {
            $result = (new MediaService())->setArchived(is_array($_POST['media_ids'] ?? null) ? $_POST['media_ids'] : [], $action === 'archive');
            foreach ($result['changed'] as $id) (new AuditLogService())->record($action, 'media', $id);
            $message = count($result['changed']) . ($action === 'archive' ? ' archived.' : ' restored.');
            if ($result['blocked']) $message .= ' ' . $result['blocked'] . ' protected or already changed.';
            if ($result['failed']) $message .= ' ' . $result['failed'] . ' could not be updated. Try again.';
            $this->flash($message, $result['failed'] || $result['blocked'] ? 'warning' : 'success');
        } catch (\InvalidArgumentException $error) {
            $this->flash($error->getMessage(), 'error');
        } catch (\Throwable) {
            $this->flash('Media usage could not be verified. Try again when the library is available.', 'error');
        }
        $this->redirect($returnTo);
    }
    /**
     * Every upload in the admin lands in the media library, whichever screen sent it.
     *
     * The agent chat uploads here too, and comes back to the chat rather than dumping
     * the owner on the media page mid-conversation. The return path is restricted to
     * this admin so a crafted form cannot bounce anyone off-site.
     */
    public function uploadMedia(): void{
        try {
            $uploaded=(new MediaService())->upload($_FILES['media_files'] ?? [], $_POST['context'] ?? 'shared', $_POST['description'] ?? null);
        } catch (\InvalidArgumentException $failure) {
            $this->flash($failure->getMessage(), 'error');
            $this->redirect('/admin/media');
        }
        (new AuditLogService())->record('upload','media','',['count'=>count($uploaded),'context'=>$_POST['context'] ?? 'shared']);
        $names = array_filter(array_map(fn($f) => basename((string)($f['url'] ?? $f['path'] ?? '')), $uploaded));
        $this->flash(
            count($uploaded).' media file'.(count($uploaded) === 1 ? '' : 's').' uploaded.'
            . ($names ? ' Attach with @'.implode(' or @', $names).'.' : ''),
            'success'
        );
        $redirect = (string)($_POST['redirect'] ?? '');
        $this->redirect(preg_match('#^/admin/[a-z0-9/-]*$#i', $redirect) ? $redirect : '/admin/media');
    }
    /** Test a pinned provider/model without changing production routing state. */
    public function testAi(): void {
        $this->validateCsrf();
        $mode=$_POST['probe_mode']??'text';
        $target=$_POST['probe_model']??'';
        if (!is_string($mode)||!is_string($target)||strlen($mode)>16||strlen($target)>200) {
            $result=['ok'=>false,'reason'=>'invalid_target','message'=>'Select a valid diagnostic mode and model.'];
        } else {
            try { $result=(new \App\Services\AiClient())->probe($mode,$target); }
            catch (\Throwable) { $result=['ok'=>false,'reason'=>'diagnostic_unavailable','message'=>'Unable to read diagnostic configuration.']; }
        }
        $_SESSION['ai_test_result']=$result;
        (new AuditLogService())->record('test','ai',(string)($result['model']??''),[
            'result'=>$result['ok']?'ok':'failed','mode'=>$result['mode']??'invalid',
            'reason'=>$result['reason'],'trace_id'=>$result['trace_id']??null,
            'duration_ms'=>$result['duration_ms']??null,'tool_calls'=>$result['tool_calls']??0,
            'steps'=>$result['steps']??[],
        ]);
        $this->redirect('/admin/integrations');
    }

    public function testEmail(): void{
        $to = trim((string)($_POST['test_email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['mail_test_result'] = ['ok'=>false,'transport'=>'','message'=>'Enter a valid email address.'];
            $this->redirect('/admin/integrations');
        }
        $mailer = new \App\Services\SmtpMailer((new SecretService())->all());
        if (!$mailer->configured()) {
            $_SESSION['mail_test_result'] = ['ok'=>false,'transport'=>'','message'=>'SMTP is not fully configured. Save the host, port, mailbox username, password and From Email above first.'];
            $this->redirect('/admin/integrations');
        }
        $transport = $mailer->transport();
        $sentAt = date('c');
        try {
            $mailer->send(
                $to,
                (new \App\Services\SiteProfileService())->mailSubject('Test email'),
                '<p>This is a test message sent from Admin &rarr; Integrations.</p>'
                . '<p>Transport: <strong>' . e($transport) . '</strong><br>From: <strong>' . e($mailer->fromEmail()) . '</strong><br>Sent: ' . e($sentAt) . '</p>'
                . '<p>If you received this, transactional email is working.</p>'
            );
            $_SESSION['mail_test_result'] = ['ok'=>true,'transport'=>$transport,'message'=>'Test email sent to ' . $to . ' from ' . $mailer->fromEmail() . '. Check the inbox, and the spam folder.'];
            (new AuditLogService())->record('test','email',$to,['transport'=>$transport,'result'=>'sent']);
        } catch (\Throwable $e) {
            $_SESSION['mail_test_result'] = ['ok'=>false,'transport'=>$transport,'message'=>$e->getMessage()];
            (new AuditLogService())->record('test','email',$to,['transport'=>$transport,'result'=>'failed','error'=>$e->getMessage()]);
        }
        $this->redirect('/admin/integrations');
    }
    public function blog(): void{
        $this->requireModule('blog');
        $blog = ($this->blogFixture??new \App\Services\BlogService());
        $history=[];$historySlug='';$historyError='';$historyPreview=null;
        if (is_string($_GET['history']??null)&&\App\Services\BlogService::validSlug($_GET['history'])) {
            $historySlug=$_GET['history'];
            try {$history=$blog->revisions($historySlug);
                if(is_string($_GET['version']??null))$historyPreview=$blog->revisionPreview($historySlug,$_GET['version']);
            }
            catch (\Throwable) {$historyError='Article revision storage unavailable.';}
        }
        // The editor's "Choose from uploads" picker needs the library, otherwise it
        // renders empty and the only way to set an image is to type a path.
        $this->render('admin/blog',[
            'pageTitle'=>'Blog','title'=>'Blog Posts',
            'posts'=>$blog->all(true),'categories'=>$blog->categories(),
            'publicationReport'=>$blog->publicationReport(),
            'history'=>$history,'historySlug'=>$historySlug,'historyError'=>$historyError,'historyPreview'=>$historyPreview,
            'mediaFiles'=>(new MediaService())->pickerFiles(),
            'currentAuthor'=>$this->currentAuthorName(),
        ]);
    }
    /** The signed-in admin's own name, falling back to a generic byline. */
    private function currentAuthorName(): string {
        $user = $_SESSION['user'] ?? [];
        foreach (['name', 'username'] as $key) {
            $value = trim((string)($user[$key] ?? ''));
            if ($value !== '') return $value;
        }
        $email = trim((string)($user['email'] ?? ''));
        if ($email !== '') return explode('@', $email)[0];
        return 'Admin';
    }

    public function saveBlog(): void{
        $this->requireModule('blog');
        $blog = ($this->blogFixture??new \App\Services\BlogService());
        $slug = is_string($_POST['slug'] ?? null) ? trim($_POST['slug']) : '';
        // Only a post that did not exist before triggers the newsletter, so editing an
        // article never re-mails everyone who already received it.
        $revision=$_POST['revision']??null;
        if(!is_string($revision)||($revision!=='new'&&!\App\Services\BlogRevisionStore::hashValid($revision))) {
            $this->flash('Reload the article before saving.','error');$this->redirect('/admin/blog');
        }

        // The date and the author are facts the site already knows, so it should not be
        // asking for them. Left blank they were saved blank, which is why a new post
        // showed no date and sorted to the bottom of the list. Both stay editable for
        // the case where a post is backdated or written by someone else.
        $post = $_POST;
        foreach (['slug','title','published_at','author','content'] as $field) if (isset($post[$field])&&!is_string($post[$field])) {
            $this->flash('Invalid article form.','error');$this->redirect('/admin/blog');
        }
        $post['slug']=$slug;
        if (trim((string)($post['published_at'] ?? '')) === '') {
            $existing = $slug !== '' ? $blog->find($slug) : null;
            $post['published_at'] = (string)($existing['published_at'] ?? '') ?: date('Y-m-d');
        }
        if (trim((string)($post['author'] ?? '')) === '') {
            $post['author'] = $this->currentAuthorName();
        }
        $post['updated_at'] = date('Y-m-d');
        try { $saved=$blog->save($post,$revision); }
        catch (\DomainException | \InvalidArgumentException $error) { $this->flash($error->getMessage(),'error'); $this->redirect('/admin/blog'); }
        catch (\Throwable $error) { $this->flash('Article save failed. No successful publication was recorded.','error'); $this->redirect('/admin/blog'); }
        (new AuditLogService())->record('save','blog',$saved['slug']);
        $sent = 0;
        if ($saved['_created'] && module_on('blog') && $blog->isPublic($saved) && ($_POST['notify_subscribers'] ?? '') === '1') {
            $sent = $this->sendBlogNewsletter(array_merge($post,$saved));
        }
        $this->flash($sent > 0 ? "Blog post saved. Newsletter sent to {$sent} subscriber(s)." : 'Blog post saved: '.\App\Services\BlogService::publicationState($saved).'.','success');
        $this->redirect('/admin/blog');
    }
    /** Registered customers only — the owner and consultants are not subscribers. */
    private function sendBlogNewsletter(array $post): int {
        try {
            $recipients = [];
            foreach ((new \App\Services\DatabaseService())->read('users') as $user) {
                $role = (string)($user['role'] ?? 'customer');
                if ($role !== 'customer') continue;
                $email = trim((string)($user['email'] ?? ''));
                if ($email !== '') $recipients[] = $email;
            }
            return (new MailQueueService())->enqueueBlogNewsletter($post, array_unique($recipients));
        } catch (\Throwable $e) {
            error_log('Blog newsletter failed: ' . $e->getMessage());
            return 0;
        }
    }
    /** Flip a post between published and hidden without opening the editor. */
    public function toggleBlog(): void{
        $this->requireModule('blog');
        $slug=is_string($_POST['slug']??null)?$_POST['slug']:'';
        try {
            $revision=$_POST['revision']??null;
            if(!is_string($revision))throw new \InvalidArgumentException('Reload the article before saving.');
            $saved=($this->blogFixture??new \App\Services\BlogService())->toggle($slug,$revision);
            (new AuditLogService())->record('save','blog.published',$slug,['published'=>$saved['published']]);
            $this->flash('Publication state: '.\App\Services\BlogService::publicationState($saved).'.','success');
        }catch(\DomainException | \InvalidArgumentException $error){$this->flash($error->getMessage(),'error');}
        catch(\Throwable){$this->flash('Publication could not be changed. Check article storage.','error');}
        $this->redirect('/admin/blog');
    }
    public function deleteBlog(): void{
        $this->requireModule('blog');
        $slug=is_string($_POST['slug']??null)?$_POST['slug']:'';
        try{
            $revision=$_POST['revision']??null;
            if(!is_string($revision))throw new \InvalidArgumentException('Reload the article before deleting.');
            ($this->blogFixture??new \App\Services\BlogService())->delete($slug,$revision);
            (new AuditLogService())->record('delete','blog',$slug);
            $this->flash('Blog post deleted; previous Markdown retained privately.','success');
        }catch(\DomainException | \InvalidArgumentException $error){$this->flash($error->getMessage(),'error');}
        catch(\Throwable){$this->flash('Article deletion could not be confirmed.','error');}
        $this->redirect('/admin/blog');
    }
    public function restoreBlog(): void{
        $this->requireModule('blog');
        $slug=is_string($_POST['slug']??null)?$_POST['slug']:'';
        try{
            if(($_POST['confirm']??null)!=='1'||!is_string($_POST['revision']??null)||!is_string($_POST['restore_revision']??null))throw new \InvalidArgumentException('Confirm the selected revision restore.');
            ($this->blogFixture??new \App\Services\BlogService())->restore($slug,$_POST['restore_revision'],$_POST['revision']);
            (new AuditLogService())->record('restore','blog',$slug,['revision'=>$_POST['restore_revision']]);
            $this->flash('Article content restored. Publication settings are unchanged.','success');
        }catch(\DomainException | \InvalidArgumentException $error){$this->flash($error->getMessage(),'error');}
        catch(\Throwable){$this->flash('Revision restore could not be confirmed.','error');}
        $this->redirect('/admin/blog?history='.rawurlencode($slug));
    }
    public function previewBlog(): void{
        $this->layout = 'app';
        $this->seoKey = 'blog.post';
        $content = (new MarkdownRenderer())->render($_POST['content'] ?? '');
        $meta = [
            'title' => $_POST['title'] ?? 'Preview',
            'slug' => $_POST['slug'] ?? '',
            'category' => $_POST['category'] ?? '',
            'excerpt' => $_POST['excerpt'] ?? '',
            'summary' => $_POST['summary'] ?? '',
            'published_at' => $_POST['published_at'] ?? date('Y-m-d'),
            'author' => $_POST['author'] ?? 'Admin',
            'og_image' => $_POST['og_image'] ?? '',
            'image_alt' => $_POST['image_alt'] ?? '',
            'source_url' => $_POST['source_url'] ?? '',
            'template' => $_POST['template'] ?? 'editorial',
        ];
        $slug = $_POST['slug'] ?? 'preview';
        $this->render('public/blog-post', [
            'content' => $content,
            'meta' => $meta,
            'slug' => $slug,
        ]);
    }
    public function aiDraftBlog(): void { $this->blogSuggestion('draft'); }
    public function enhanceBlogTitle(): void { $this->blogSuggestion('title'); }
    public function enhanceBlogContent(): void { $this->blogSuggestion('content'); }

    private function blogSuggestion(string $field): void {
        header('Cache-Control: private, no-store');
        try {
            if (!(new SettingsService())->strictModules()['blog']) $this->jsonResponse(['error'=>'Blog is disabled.'],404);
            $service=new BlogDraftService();
            if ($field==='draft') {
                if (BlogDraftService::field($_POST['content']??'', BlogDraftService::MAX_ARTICLE_BYTES)!=='') {
                    $this->jsonResponse(['error'=>'Use Enhance content to preserve an existing article.'],409);
                }
                $result=$service->draft(
                    BlogDraftService::field($_POST['template']??'editorial',32),
                    BlogDraftService::field($_POST['title']??'',600),
                    BlogDraftService::field($_POST['source_url']??'',2048)
                );
            } else {
                $result=$service->enhance($field,BlogDraftService::field($_POST[$field]??'', $field==='title'?600:BlogDraftService::MAX_ARTICLE_BYTES));
            }
            $status=$result['status'];unset($result['status']);
            $this->jsonResponse($result,$status);
        } catch (\InvalidArgumentException $error) {
            $this->jsonResponse(['error'=>$error->getMessage()],422);
        } catch (\Throwable $error) {
            error_log('Editorial suggestion failed: '.get_class($error));
            $this->jsonResponse(['error'=>'Editorial suggestion is unavailable. Original retained.'],503);
        }
    }
    public function taxReport(): void{
        $this->requireModule('shop');
        $orders = (new OrderService())->all();
        $orders = array_values(array_filter($orders, fn($o) => !empty($o['invoice_number'])));
        $from = (string)($_GET['from'] ?? '');
        $to = (string)($_GET['to'] ?? '');
        if ($from !== '') $orders = array_values(array_filter($orders, fn($o) => ($o['invoice_date'] ?? '') >= $from));
        if ($to !== '') $orders = array_values(array_filter($orders, fn($o) => ($o['invoice_date'] ?? '') <= $to . 'T23:59:59'));
        if (($_GET['format'] ?? '') === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="gst-tax-report.csv"');
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Invoice','Date','Customer','Place of Supply','Taxable','CGST','SGST','IGST','Total']);
            foreach ($orders as $o) fputcsv($handle, [$o['invoice_number']??'',substr($o['invoice_date']??'',0,10),$o['customer_email']??'',$o['place_of_supply']??'',$o['taxable_value']??0,$o['cgst_total']??0,$o['sgst_total']??0,$o['igst_total']??0,$o['total']??0]);
            fclose($handle); exit;
        }
        $totals = ['taxable'=>0,'cgst'=>0,'sgst'=>0,'igst'=>0,'tax'=>0,'gross'=>0];
        foreach ($orders as $o) {
            $totals['taxable'] += (float)($o['taxable_value'] ?? 0);
            $totals['cgst']    += (float)($o['cgst_total'] ?? 0);
            $totals['sgst']    += (float)($o['sgst_total'] ?? 0);
            $totals['igst']    += (float)($o['igst_total'] ?? 0);
            $totals['tax']     += (float)($o['cgst_total'] ?? 0) + (float)($o['sgst_total'] ?? 0) + (float)($o['igst_total'] ?? 0);
            $totals['gross']   += (float)($o['total'] ?? 0);
        }
        $this->render('admin/tax-report', ['pageTitle'=>'GST Tax Report','title'=>'GST Product Sales Report','orders'=>$orders,'from'=>$from,'to'=>$to,'totals'=>$totals]);
    }
    private function list(string $title, ?string $collection = null): void{$this->render('admin/list',['pageTitle' => $title, 'title' => $title, 'collection' => $collection, 'items'=>$collection ? (new ResourceService($collection))->all() : []]);}
    private function resource(string $title,string $collection,array $fields,array $extra=[]): void{$this->render('admin/resource',array_merge(['pageTitle' => $title, 'title' => $title, 'collection' => $collection, 'fields' => $fields, 'items'=>(new ResourceService($collection))->all(), 'mediaFiles'=>$this->mediaFor($collection)], $extra));}
    private function save(string $collection): void{
        $data=$this->cleanPost();
        // Saving the blank form created an empty record. Every collection here is
        // identified by a name or a code, so refuse when neither is present rather than
        // adding a nameless row the owner then has to hunt down and delete.
        $identifier = trim((string)($data['name'] ?? $data['code'] ?? $data['title'] ?? ''));
        if ($identifier === '') {
            $this->flash('Enter a name before saving.', 'error');
            $this->redirect('/admin/'.$collection);
        }
        $data=$this->mergeExistingRecord($collection, $data);
        if(isset($data['working_days']))$data['working_days']=$this->splitList($data['working_days']);
        if(isset($data['modes']))$data['modes']=$this->splitList($data['modes']);
        if(isset($data['languages']))$data['languages']=$this->splitList($data['languages']);
        try { $uploaded=$this->uploadedMedia($collection); }
        catch (\InvalidArgumentException $error) {
            $this->flash($error->getMessage(), 'error');
            $this->redirect('/admin/'.$collection);
        }
        $record=(new ResourceService($collection))->save($data);
        $entityName = (string)($record['name'] ?? $record['slug'] ?? '');
        if ($uploaded) (new MediaService())->recordUsage($uploaded, $collection, (string)($record['id'] ?? ''), $entityName);
        (new AuditLogService())->record('save',$collection,(string)($record['id'] ?? ''),['fields'=>array_keys($data),'uploaded_media'=>count($uploaded)]);
        $this->flash($collection==='consultants'?'Consultant profile saved.':'Saved.','success');
        $this->redirect('/admin/'.$collection);
    }
    private function saveProductRecord(): void{
        $data=$this->cleanPost();
        $data=$this->mergeExistingRecord('products', $data);
        // Product details are structured so the public product page can present them
        // consistently. Empty fields intentionally clear old imported values.
        foreach (['highlights', 'description_points'] as $field) {
            if (array_key_exists($field, $_POST)) $data[$field] = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$_POST[$field]) ?: []), static fn($line) => $line !== ''));
        }
        if (array_key_exists('specifications', $_POST)) {
            $data['specifications'] = $this->parseSpecifications((string)$_POST['specifications']);
        }
        // Explicit empty gallery fields clear images; omitted fields preserve them.
        // Existing database galleries are arrays, not strings.
        $gallery = $_POST['image_urls'] ?? $data['image_urls'] ?? [];
        $images = is_array($gallery) ? $gallery : $this->splitList((string)$gallery);
        $featured = trim((string)($_POST['image_url'] ?? $data['image_url'] ?? ''));
        if ($featured !== '') array_unshift($images, $featured);
        $uploaded=$this->uploadedMedia('products');
        $uploadedPaths=array_column($uploaded, 'url');
        $images=array_values(array_unique(array_filter(array_merge($images, $uploadedPaths))));
        $data['image_url']=$images[0] ?? '';
        $data['image_urls']=$images;
        $record=(new ResourceService('products'))->save($data);
        $entityName = (string)($record['name'] ?? $record['slug'] ?? '');
        if ($uploaded) (new MediaService())->recordUsage($uploaded, 'products', (string)($record['id'] ?? ''), $entityName);
        (new AuditLogService())->record('save','products',(string)($record['id'] ?? ''),['fields'=>array_keys($data),'uploaded_media'=>count($uploaded)]);
        $this->flash('Product saved.','success');
        $this->redirect('/admin/products');
    }
    private function delete(string $collection): void{
        $id=(string)($_POST['id']??'');
        (new ResourceService($collection))->delete($id);
        (new AuditLogService())->record('delete',$collection,$id);
        $this->flash('Deleted.','info');
        $this->redirect('/admin/'.$collection);
    }
    private function cleanPost(): array {
        return array_filter($_POST, fn($v) => $v !== '' && $v !== null);
    }
    private function mergeExistingRecord(string $collection, array $data): array {
        $id=(string)($data['id'] ?? '');
        if ($id === '') return $data;
        foreach ((new ResourceService($collection))->all() as $item) {
            if ((string)($item['id'] ?? '') === $id) return array_merge($item, $data);
        }
        return $data;
    }
    private function splitList(string $value): array {
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $value) ?: [])));
    }
    private function parseSpecifications(string $value): array {
        $specifications = [];
        foreach (preg_split('/\r\n|\r|\n/', $value) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $parts = preg_split('/\s*[:=]\s*/', $line, 2);
            if (count($parts) !== 2) continue;
            [$label, $detail] = array_map('trim', $parts);
            if ($label !== '' && $detail !== '') $specifications[$label] = $detail;
        }
        return $specifications;
    }
    private function uploadedMedia(string $collection): array { return (new MediaService())->upload($_FILES['media_files'] ?? [], $this->mediaContext($collection)); }
    private function mediaFor(string $collection): array { return in_array($collection, ['products','campaign_pages','consultants'], true) ? (new MediaService())->pickerFiles() : []; }
    private function mediaContext(string $collection): string { return match($collection){'products'=>'products','campaign_pages'=>'campaigns','consultants'=>'consultants',default=>'shared'}; }
    private function schemaFields(string $collection, array $fallback): array { return (new SchemaService())->adminFields($collection, $fallback); }

}
