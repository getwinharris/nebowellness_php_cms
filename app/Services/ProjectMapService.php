<?php
namespace App\Services;
final class ProjectMapService {
    private const RUNTIME_JSON_STORES = [
        'test_race',
    ];

    public const SHARED_CONTROLLERS = ['BaseController'];
    public const SHARED_SERVICES = ['SeoService', 'SmtpMailer', 'ImageOptimizerService', 'DocsMapService', 'RateLimiter', 'KnowledgeGraphService'];
    /** Non-route dependencies shared by the flowchart and knowledge index. */
    public const SERVICE_LINKS = [
        ['DatabaseService', 'uses', 'AddressService'],
        ['MediaService', 'uses', 'ImageOptimizerService'],
        ['AgentToolRegistry', 'implements', 'ModelToolSet'],
        ['ProviderProbeTools', 'implements', 'ModelToolSet'],
        ['AiClient', 'uses', 'ModelToolSet'],
        ['PublicDiscoveryService', 'uses', 'ProjectMapService'],
        ['DocsMapService', 'uses', 'ProjectMapService'],
        ['KnowledgeGraphService', 'uses', 'ProjectMapService'],
    ];
    public const SHARED_VIEWS = ['admin/_site-navigation', 'partials/site-navigation', 'partials/chat-directory', 'partials/account-landscape', 'account/_nav', 'admin/_campaign-fields', 'admin/_campaign-details', 'admin/_cashfree', 'admin/_credential-input', 'admin/_agent-setup', 'layouts/admin', 'layouts/app', 'partials/care-icon', 'partials/home-figures', 'partials/therapy-products', 'partials/campaign-overview', 'partials/campaign-enquiry', 'partials/cms-page-document', 'partials/cms-text-section', 'partials/cms-dynamic-section', 'public/404'];
    public const KNOWN_UNWIRED_COLLECTIONS = ['wallet_transactions'];

    /** Public reads have fixed routes and handlers. An ability name is never taken from user input. */
    public const PUBLIC_READS = [
        'published_site_identity'=>['/api/v1/public/site','siteIdentity'],
        'search_clinic_knowledge'=>['/api/v1/public/search','searchClinic'],
        'search_articles'=>['/api/v1/public/articles/search','searchArticles'],
        'published_programmes'=>['/api/v1/public/programmes','programmes'],
        'published_programme_detail'=>['/api/v1/public/programmes/{slug}','programmeDetail'],
        'published_programme_form'=>['/api/v1/public/programmes/{slug}/form','programmeForm'],
        'published_practitioners'=>['/api/v1/public/practitioners','practitioners'],
        'published_consultation_fees'=>['/api/v1/public/consultation-fees','consultationFees'],
    ];

    public static function registry(): array {
        $routes = [
            ['method'=>'GET','path'=>'/','name'=>'home','page'=>'public/home','controller'=>'PublicController@home','services'=>['ManagedMediaStore','SiteProfileService','ConsultationFeeService','ClinicContactService','CampaignPageService','ConsultantService','PublicDiscoveryService','SettingsService']],
            ['method'=>'GET','path'=>'/pages/{slug}','name'=>'cms.page','page'=>'public/cms-page','controller'=>'PublicController@cmsPage','services'=>['CmsPageService','CmsSectionRegistry','CampaignPageService','CmsDynamicSectionService','NativeAbilityRegistry','MarkdownRenderer','SeoService']],
            ['method'=>'GET','path'=>'/about','name'=>'about','page'=>'public/about','controller'=>'PublicController@about','services'=>[]],
            ['method'=>'GET','path'=>'/sri-panchami-spiritual','name'=>'spiritual','redirects'=>['/about'],'controller'=>'PublicController@spiritual','services'=>[]],
            ['method'=>'GET','path'=>'/spiritual','name'=>'spiritual.short','redirects'=>['/about'],'controller'=>'PublicController@spiritual','services'=>[]],
            ['method'=>'GET','path'=>'/terms','name'=>'terms','page'=>'public/terms','controller'=>'PublicController@terms','services'=>[]],
            ['method'=>'POST','path'=>'/audience/count','name'=>'audience.count','page'=>'public/privacy','controller'=>'PublicController@countPage','services'=>['PageMetricsService','DatabaseService']],
            ['method'=>'GET','path'=>'/privacy','name'=>'privacy','page'=>'public/privacy','controller'=>'PublicController@privacy','services'=>[]],

            ['method'=>'GET','path'=>'/account/intake','name'=>'booking.intake','page'=>'account/intake','controller'=>'PublicController@intake','services'=>['AppointmentService','AuthService']],
            ['method'=>'POST','path'=>'/account/intake','name'=>'booking.intake.save','page'=>'account/intake','controller'=>'PublicController@intake','services'=>['AppointmentService','AuthService']],
            ['method'=>'GET','path'=>'/book','name'=>'booking','page'=>'public/book','controller'=>'PublicController@book','services'=>['AppointmentService','BookingSchedule','ConsultationFeeService','SiteProfileService']],
            ['method'=>'POST','path'=>'/book','name'=>'booking.action','page'=>'public/book','controller'=>'PublicController@bookAction','services'=>['AppointmentService','BookingSchedule','BookingVerificationService','EmailOtpService','SecretService','ConsultationFeeService','MailQueueService','DatabaseService']],
            ['method'=>'POST','path'=>'/book/pay','name'=>'booking.pay','page'=>'public/booking-checkout','controller'=>'PublicController@bookingPay','services'=>['AppointmentService','SecretService','MailQueueService','DatabaseService']],
            ['method'=>'GET','path'=>'/book/return/{id}','name'=>'booking.return','controller'=>'PublicController@bookingReturn','redirects'=>['/book'],'services'=>['AppointmentService','DatabaseService']],
            ['method'=>'POST','path'=>'/payment/booking/cashfree/webhook/{mode}/{id}','name'=>'booking.cashfree.webhook','page'=>'public/book','controller'=>'PublicController@bookingWebhook','services'=>['AppointmentService','SecretService','MailQueueService','DatabaseService']],
            ['method'=>'GET','path'=>'/book/calendar','name'=>'booking.calendar','page'=>'public/book','controller'=>'PublicController@bookingCalendar','services'=>['AppointmentService','DatabaseService']],
            ['method'=>'GET','path'=>'/consult','name'=>'consult','redirects'=>['/contact'],'controller'=>'PublicController@consult','services'=>[]],
            ['method'=>'GET','path'=>'/consult/{slug}','name'=>'consult.show','redirects'=>['/contact'],'controller'=>'PublicController@consultant','services'=>[]],
            ['method'=>'GET','path'=>'/temples','name'=>'temples','redirects'=>['/about'],'controller'=>'PublicController@temples','services'=>[]],
            ['method'=>'GET','path'=>'/temples/{slug}','name'=>'temple.show','redirects'=>['/about'],'controller'=>'PublicController@temple','services'=>[]],
            ['method'=>'GET','path'=>'/campaigns','name'=>'campaigns','page'=>'public/campaigns','controller'=>'PublicController@campaigns','services'=>['ManagedMediaStore','CampaignPageService']],
            ['method'=>'GET','path'=>'/campaigns/{slug}','name'=>'campaign.show','page'=>'public/campaign','controller'=>'PublicController@campaign','services'=>['ManagedMediaStore','CampaignPageService','CmsSectionRegistry','MarkdownRenderer','SeoService']],
            ['method'=>'POST','path'=>'/campaigns/{slug}/enquire','name'=>'campaign.enquire','page'=>'public/campaign','controller'=>'PublicController@campaignEnquire','services'=>['CampaignPageService','ContactService','MailQueueService']],
            ['method'=>'POST','path'=>'/mcp','name'=>'mcp.post','page'=>'public/404','controller'=>'McpController@handle','services'=>['McpReadService','McpGrantService','NativeAbilityRegistry','SiteProfileService','SettingsService','RateLimiter','DatabaseService']],
            ['method'=>'GET','path'=>'/mcp','name'=>'mcp.get','page'=>'public/404','controller'=>'McpController@handle','services'=>['McpReadService','McpGrantService','NativeAbilityRegistry','SiteProfileService','SettingsService','RateLimiter','DatabaseService']],
            ['method'=>'DELETE','path'=>'/mcp','name'=>'mcp.delete','page'=>'public/404','controller'=>'McpController@handle','services'=>['McpReadService','McpGrantService','NativeAbilityRegistry','SiteProfileService','SettingsService','RateLimiter','DatabaseService']],
            ['method'=>'PUT','path'=>'/mcp','name'=>'mcp.put','page'=>'public/404','controller'=>'McpController@handle','services'=>['McpReadService','McpGrantService','NativeAbilityRegistry','SiteProfileService','SettingsService','RateLimiter','DatabaseService']],
            ['method'=>'PATCH','path'=>'/mcp','name'=>'mcp.patch','page'=>'public/404','controller'=>'McpController@handle','services'=>['McpReadService','McpGrantService','NativeAbilityRegistry','SiteProfileService','SettingsService','RateLimiter','DatabaseService']],
            ['method'=>'OPTIONS','path'=>'/mcp','name'=>'mcp.options','page'=>'public/404','controller'=>'McpController@handle','services'=>['McpReadService','McpGrantService','NativeAbilityRegistry','SiteProfileService','SettingsService','RateLimiter','DatabaseService']],
            ['method'=>'HEAD','path'=>'/mcp','name'=>'mcp.head','page'=>'public/404','controller'=>'McpController@handle','services'=>['McpReadService','McpGrantService','NativeAbilityRegistry','SiteProfileService','SettingsService','RateLimiter','DatabaseService']],
            ['method'=>'GET','path'=>'/is-sha-valid','name'=>'release.identity','page'=>'public/404','controller'=>'ApiController@releaseIdentity','services'=>['ReleaseIdentityService']],
            ['method'=>'GET','path'=>'/api','name'=>'api.index','page'=>'public/404','controller'=>'ApiController@index','services'=>['SettingsService','PublicDiscoveryService','NativeAbilityRegistry']],
            ['method'=>'GET','path'=>'/api/temples','name'=>'api.temples','page'=>'public/404','controller'=>'ApiController@temples','services'=>[]],
            ['method'=>'GET','path'=>'/manifest.json','name'=>'site.manifest','page'=>'public/404','controller'=>'PublicController@manifest','services'=>['SettingsService','SiteProfileService']],
            ['method'=>'GET','path'=>'/admin/manifest.json','name'=>'admin.manifest','page'=>'public/404','controller'=>'PublicController@manifest','services'=>['SettingsService','SiteProfileService']],
            ['method'=>'GET','path'=>'/openapi.json','name'=>'discovery.openapi','page'=>'public/openapi','controller'=>'PublicController@discoveryContract','services'=>['SeoService','SiteProfileService','PublicDiscoveryService','NativeAbilityRegistry','SettingsService']],
            ['method'=>'GET','path'=>'/robots.txt','name'=>'discovery.robots','page'=>'public/robots','controller'=>'PublicController@robots','services'=>['SeoService']],
            ['method'=>'GET','path'=>'/llms.txt','name'=>'discovery.directory','page'=>'public/discovery-text','controller'=>'PublicController@publicDirectory','services'=>['PublicDiscoveryService','SiteProfileService','CmsPageService','BlogService','CampaignPageService','SettingsService','SeoService']],
            ['method'=>'GET','path'=>'/ai-assistants','name'=>'discovery.guide','page'=>'public/cms-page','controller'=>'PublicController@assistantGuide','services'=>['PublicDiscoveryService','CmsPageService','CmsSectionRegistry','MarkdownRenderer','McpReadService','SeoService']],
            ['method'=>'GET','path'=>'/ai-assistants.txt','name'=>'discovery.instructions','page'=>'public/discovery-text','controller'=>'PublicController@assistantInstructions','services'=>['PublicDiscoveryService','McpReadService','SeoService']],
            ['method'=>'GET','path'=>'/sitemap.xml','name'=>'sitemap','page'=>'public/sitemap','controller'=>'PublicController@sitemap','services'=>['PublicDiscoveryService','CmsPageService','BlogService','CampaignPageService','SettingsService','SeoService']],
            ['method'=>'GET','path'=>'/contact','name'=>'contact','page'=>'public/contact','controller'=>'PublicController@contact','services'=>['SiteProfileService','ClinicContactService','ConsultationFeeService']],
            ['method'=>'POST','path'=>'/contact','name'=>'contact.post','page'=>'public/contact','controller'=>'PublicController@contact','services'=>['SiteProfileService','ContactService','ConsultationFeeService']],
            ['method'=>'POST','path'=>'/forms/email-otp','name'=>'forms.email-otp','page'=>'public/contact','controller'=>'PublicController@sendEmailOtp','services'=>['EmailOtpService','SmtpMailer','SecretService']],
            ['method'=>'GET','path'=>'/login','name'=>'login','page'=>'public/login','controller'=>'PublicController@login','services'=>['AuthService']],
            ['method'=>'GET','path'=>'/forgot-password','name'=>'forgot-password','page'=>'public/forgot-password','controller'=>'AuthController@forgotPassword','services'=>['PasswordResetService']],
            ['method'=>'POST','path'=>'/forgot-password','name'=>'forgot-password.post','page'=>'public/forgot-password','controller'=>'AuthController@forgotPasswordPost','services'=>['PasswordResetService']],
            ['method'=>'GET','path'=>'/reset-password','name'=>'reset-password','page'=>'public/reset-password','controller'=>'AuthController@resetPassword','services'=>['PasswordResetService']],
            ['method'=>'POST','path'=>'/reset-password','name'=>'reset-password.post','page'=>'public/reset-password','controller'=>'AuthController@resetPasswordPost','services'=>['PasswordResetService']],
            ['method'=>'GET','path'=>'/auth/google','name'=>'auth.google','page'=>'public/login','controller'=>'AuthController@googleRedirect','services'=>['SecretService','GoogleCustomerAuthService']],
            ['method'=>'GET','path'=>'/auth/google/callback','name'=>'auth.google.callback','page'=>'public/login','controller'=>'AuthController@callback','services'=>['SecretService','DatabaseService','GoogleCustomerAuthService','AuthService','AuditLogService']],
            ['method'=>'GET','path'=>'/register','name'=>'register','page'=>'public/register','controller'=>'AuthController@register','services'=>[]],
            ['method'=>'POST','path'=>'/register','name'=>'register.post','page'=>'public/register','controller'=>'AuthController@registerPost','services'=>['DatabaseService']],
            ['method'=>'POST','path'=>'/login','name'=>'login.post','page'=>'public/login','controller'=>'AuthController@loginPost','services'=>['DatabaseService']],
            ['method'=>'GET','path'=>'/logout','name'=>'logout','page'=>'public/login','controller'=>'AuthController@logout','services'=>['AuthService']],
            ['method'=>'GET','path'=>'/account/dashboard','name'=>'account.dashboard','redirects'=>['/account/therapy', '/admin'],'controller'=>'AccountController@dashboard','services'=>['AuthService']],
            ['method'=>'GET','path'=>'/account/dashboard/orders','name'=>'account.dashboard.orders','page'=>'account/orders','controller'=>'AccountController@orders','services'=>['AuthService','OrderService','ReviewService']],
            ['method'=>'GET','path'=>'/account/dashboard/sessions','name'=>'account.dashboard.sessions','redirects'=>['/account/therapy'],'controller'=>'AccountController@bookings','services'=>['AuthService']],
            ['method'=>'GET','path'=>'/account/dashboard/install','name'=>'account.dashboard.install','page'=>'account/install','controller'=>'AccountController@install','services'=>['AuthService']],
            ['method'=>'GET','path'=>'/account/therapy','name'=>'account.therapy','page'=>'account/therapy','controller'=>'TherapyController@account','services'=>['TherapySessionService','AuthService']],
            ['method'=>'GET','path'=>'/account/therapy/{id}/receipt','name'=>'account.therapy.receipt','page'=>'account/therapy-receipt','controller'=>'TherapyController@receipt','services'=>['TherapySessionService','AuthService']],
            ['method'=>'POST','path'=>'/account/therapy/{id}/pay','name'=>'account.therapy.pay','page'=>'account/therapy-checkout','controller'=>'TherapyController@checkout','services'=>['TherapySessionService','SecretService','AuthService']],
            ['method'=>'POST','path'=>'/account/therapy/{id}/verify','name'=>'account.therapy.verify','page'=>'account/therapy','controller'=>'TherapyController@verify','services'=>['TherapySessionService','PaymentService','AuthService']],
            ['method'=>'POST','path'=>'/payment/therapy/webhook/{mode}','name'=>'therapy.webhook','page'=>'account/therapy','controller'=>'TherapyController@webhook','services'=>['TherapySessionService','SecretService']],
            ['method'=>'POST','path'=>'/payment/therapy/cashfree/webhook/{mode}','name'=>'therapy.cashfree.webhook','page'=>'account/therapy','controller'=>'TherapyController@cashfreeWebhook','services'=>['TherapySessionService','SecretService']],
            ['method'=>'GET','path'=>'/account/therapy/{id}/cashfree-return','name'=>'account.therapy.cashfree-return','page'=>'account/therapy','controller'=>'TherapyController@cashfreeReturn','services'=>['TherapySessionService','AuthService']],
            ['method'=>'GET','path'=>'/admin/therapy','name'=>'admin.therapy','page'=>'admin/therapy','controller'=>'TherapyController@inbox','services'=>['TherapySessionService','ConsultantService','AuthService']],
            ['method'=>'POST','path'=>'/admin/therapy/{id}','name'=>'admin.therapy.triage','page'=>'admin/therapy','controller'=>'TherapyController@triage','services'=>['TherapySessionService','ConsultantService','AuditLogService','AuthService']],
            ['method'=>'GET','path'=>'/account/orders','name'=>'account.orders.legacy','redirects'=>['/account/dashboard/orders'],'controller'=>'AccountController@legacyOrders','services'=>['AuthService']],
            ['method'=>'GET','path'=>'/account/orders/{orderId}/invoice','name'=>'account.invoice','page'=>'account/invoice','controller'=>'AccountController@invoice','services'=>['AuthService','OrderService','SettingsService','TaxService']],
            ['method'=>'GET','path'=>'/account/orders/{orderId}','name'=>'account.order','page'=>'account/order','controller'=>'AccountController@order','services'=>['AuthService','OrderService','SettingsService']],
            ['method'=>'GET','path'=>'/account/bookings','name'=>'account.bookings.legacy','redirects'=>['/account/therapy'],'controller'=>'AccountController@legacyBookings','services'=>['AuthService']],
            ['method'=>'POST','path'=>'/api/consultations/{id}/status','name'=>'api.consultation.status','page'=>'admin/list','controller'=>'ConsultationController@status','services'=>['AuthService','ConsultationService']],
            ['method'=>'GET','path'=>'/admin','name'=>'admin.dashboard','page'=>'admin/dashboard','controller'=>'AdminController@dashboard','services'=>['BusinessDashboardService','PageMetricsService','CampaignPageService','AppointmentService','ContactService','SupportTicketService','AuditLogService','SettingsService','SecretService']],
            ['method'=>'GET','path'=>'/admin/consultants','name'=>'admin.consultants','page'=>'admin/consultant-form','controller'=>'AdminController@consultants','services'=>['MediaService','ManagedMediaStore','ConsultantService','SchemaService']],
            ['method'=>'GET','path'=>'/admin/appointments','name'=>'admin.appointments','page'=>'admin/list','controller'=>'AdminController@appointments','services'=>['AppointmentService']],
            ['method'=>'GET','path'=>'/admin/consultation-analytics','name'=>'admin.consultation-analytics','page'=>'admin/consultation-analytics','controller'=>'AdminController@consultationAnalytics','services'=>['ConsultationService']],
            ['method'=>'GET','path'=>'/admin/campaigns','name'=>'admin.campaigns','page'=>'admin/resource','controller'=>'AdminController@campaigns','services'=>['MediaService','ManagedMediaStore','ResourceService','SchemaService']],
            ['method'=>'GET','path'=>'/admin/settings','name'=>'admin.settings','page'=>'admin/settings','controller'=>'AdminController@settings','services'=>['SettingsService','ClinicContactService','ConsultationFeeService']],
            ['method'=>'POST','path'=>'/admin/settings/save','name'=>'admin.settings.save','page'=>'admin/settings','controller'=>'AdminController@saveSettings','services'=>['ConsultationFeeService','ClinicContactService','SettingsService','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/settings/admin-credentials','name'=>'admin.settings.admin-credentials','page'=>'admin/settings','controller'=>'AdminController@saveAdminCredentials','services'=>['EnvService','AuditLogService']],
            ['method'=>'GET','path'=>'/admin/pagespeed','name'=>'admin.pagespeed','page'=>'admin/pagespeed','controller'=>'AdminController@pageSpeed','services'=>['SecretService']],
            ['method'=>'POST','path'=>'/admin/pagespeed/run','name'=>'admin.pagespeed.run','page'=>'admin/pagespeed','controller'=>'AdminController@runPageSpeed','services'=>['SecretService','AuditLogService']],
            ['method'=>'GET','path'=>'/admin/search-performance','name'=>'admin.search-performance','page'=>'admin/search-performance','controller'=>'AdminController@searchPerformance','services'=>['SecretService']],
            ['method'=>'GET','path'=>'/admin/integrations','name'=>'admin.integrations','page'=>'admin/integrations','controller'=>'AdminController@integrations','services'=>['CashfreeConnection','CashfreeSettings','SettingsService','PaymentService','SecretService','GoogleCustomerAuthService']],
            ['method'=>'GET','path'=>'/admin/agent','name'=>'admin.agent','page'=>'admin/agent','controller'=>'AdminController@agent','services'=>['OwnerIntegrationSetup','AgentConversation','SecretService','AgentAttachmentService','DatabaseService']],
            ['method'=>'GET','path'=>'/admin/agent-activity','name'=>'admin.agent-activity','page'=>'admin/agent-activity','controller'=>'AdminController@agentActivity','services'=>['AuditLogService','SecretService','AgentRunTrace','DatabaseService']],
            ['method'=>'POST','path'=>'/admin/agent/ask','name'=>'admin.agent.ask','page'=>'admin/agent','controller'=>'AdminController@agentAsk','services'=>['AgentSessionService','PrivateAgentJournalStore','ConsultationFeeService','ClinicKnowledgeService','AgentConversation','SecretService','AgentContextService','AuditLogService','AgentAttachmentService','AgentDraftService','AgentToolRegistry','NativeAbilityRegistry','SiteProfileService','A2uiCatalogService','AbilitySchema','OwnerAbilityService','AgentRunTrace','AiReplyCleaner','AiClient','AiModelRouter']],
            ['method'=>'GET','path'=>'/admin/contact-submissions','name'=>'admin.contact-submissions','page'=>'admin/resource','controller'=>'AdminController@contactSubmissions','services'=>['ContactService']],
            ['method'=>'POST','path'=>'/admin/contact_submissions/save','name'=>'admin.contact-submissions.save','page'=>'admin/resource','controller'=>'AdminController@saveContactSubmission','services'=>['ResourceService','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/contact_submissions/delete','name'=>'admin.contact-submissions.delete','page'=>'admin/resource','controller'=>'AdminController@deleteContactSubmission','services'=>['ResourceService','AuditLogService']],
            ['method'=>'GET','path'=>'/admin/email-inbox','name'=>'admin.email-inbox','page'=>'admin/mailbox','controller'=>'AdminController@emailInbox','services'=>['MailStorageService']],
            ['method'=>'GET','path'=>'/admin/email-outbox','name'=>'admin.email-outbox','page'=>'admin/mailbox','controller'=>'AdminController@emailOutbox','services'=>['MailStorageService']],
            ['method'=>'GET','path'=>'/admin/customers','name'=>'admin.customers','page'=>'admin/customers','controller'=>'AdminController@customers','services'=>['CustomerCrmService']],
            ['method'=>'GET','path'=>'/admin/agent-sessions','name'=>'admin.agent-sessions','page'=>'admin/agent-sessions','controller'=>'AdminController@agentSessions','services'=>['AgentSessionService','PrivateAgentJournalStore']],
            ['method'=>'GET','path'=>'/admin/agent-sessions/{id}/json','name'=>'admin.agent-sessions.json','page'=>'admin/agent-sessions','controller'=>'AdminController@agentSessionJson','services'=>['AgentSessionService','PrivateAgentJournalStore','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/agent-sessions/purge','name'=>'admin.agent-sessions.purge','page'=>'admin/agent-sessions','controller'=>'AdminController@purgeAgentSessions','services'=>['AgentSessionService','PrivateAgentJournalStore','AuditLogService']],
            ['method'=>'GET','path'=>'/admin/support-tickets','name'=>'admin.support-tickets','page'=>'admin/support-inbox','controller'=>'AdminController@supportTickets','services'=>['DatabaseService','SupportTicketService','AgentSessionService','PrivateAgentJournalStore','CustomerCrmService']],
            ['method'=>'POST','path'=>'/admin/support-tickets/save','name'=>'admin.support-tickets.save','page'=>'admin/support-inbox','controller'=>'AdminController@saveSupportTicket','services'=>['SupportTicketService','AuditLogService']],
            ['method'=>'GET','path'=>'/admin/pages','name'=>'admin.pages','page'=>'admin/cms-pages','controller'=>'AdminController@cmsPages','services'=>['CmsPageService','CmsSectionRegistry','CampaignPageService','MediaService','CmsDynamicSectionService','NativeAbilityRegistry','MarkdownRenderer']],
            ['method'=>'POST','path'=>'/admin/pages/save','name'=>'admin.pages.save','page'=>'admin/cms-pages','controller'=>'AdminController@saveCmsPage','services'=>['CmsPageService','CmsSectionRegistry','CampaignPageService','AuditLogService','DatabaseService','MediaService']],
            ['method'=>'GET','path'=>'/admin/site-profile','name'=>'admin.site-profile','page'=>'admin/site-profile','controller'=>'AdminController@siteProfile','services'=>['SiteNavigationService','CmsPageService','ConsultantService','SettingsService','SiteProfileService','BrandAssetService']],
            ['method'=>'POST','path'=>'/admin/site-profile/save','name'=>'admin.site-profile.save','page'=>'admin/site-profile','controller'=>'AdminController@saveSiteProfile','services'=>['SiteNavigationService','CmsPageService','ConsultantService','SettingsService','SiteProfileService','AuditLogService','DatabaseService']],
            ['method'=>'GET','path'=>'/admin/appearance','name'=>'admin.appearance','page'=>'admin/appearance','controller'=>'AdminController@appearance','services'=>['SettingsService','BrandAssetService','SiteProfileService']],
            ['method'=>'POST','path'=>'/admin/appearance/save','name'=>'admin.appearance.save','page'=>'admin/appearance','controller'=>'AdminController@saveAppearance','services'=>['SettingsService','BrandAssetService','DatabaseService','AuditLogService']],
            ['method'=>'GET','path'=>'/admin/media','name'=>'admin.media','page'=>'admin/media','controller'=>'AdminController@media','services'=>['MediaService']],
            ['method'=>'POST','path'=>'/admin/media/archive','name'=>'admin.media.archive','page'=>'admin/media','controller'=>'AdminController@archiveMedia','services'=>['MediaService','AuditLogService','DatabaseService']],
            ['method'=>'POST','path'=>'/admin/media/upload','name'=>'admin.media.upload','page'=>'admin/media','controller'=>'AdminController@uploadMedia','services'=>['ManagedMediaStore','MediaService','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/consultants/save','name'=>'admin.consultants.save','page'=>'admin/consultant-form','controller'=>'AdminController@saveConsultant','services'=>['MediaService','ManagedMediaStore','ResourceService','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/consultants/delete','name'=>'admin.consultants.delete','page'=>'admin/consultant-form','controller'=>'AdminController@deleteConsultant','services'=>['ResourceService','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/campaign_pages/save','name'=>'admin.campaigns.save','page'=>'admin/resource','controller'=>'AdminController@saveCampaign','services'=>['ManagedMediaStore','ResourceService','CampaignPageService','MarkdownRenderer','CmsSectionRegistry','MediaService','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/campaign_pages/delete','name'=>'admin.campaigns.delete','page'=>'admin/resource','controller'=>'AdminController@deleteCampaign','services'=>['ResourceService','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/integrations/test-email','name'=>'admin.integrations.test-email','page'=>'admin/integrations','controller'=>'AdminController@testEmail','services'=>['SecretService','SmtpMailer','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/integrations/test-ai','name'=>'admin.integrations.test-ai','page'=>'admin/integrations','controller'=>'AdminController@testAi','services'=>['SecretService','AiClient','ProviderProbeTools','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/integrations/save','name'=>'admin.integrations.save','page'=>'admin/integrations','controller'=>'AdminController@saveIntegrations','services'=>['OwnerIntegrationSetup','CashfreeConnection','CashfreeSettings','SecretService','AuditLogService']],
            ['method'=>'POST','path'=>'/consultation/initiate','name'=>'consultation.initiate','redirects'=>['/contact'],'controller'=>'ConsultationController@initiate','services'=>['AuthService']],
            ['method'=>'GET','path'=>'/support','name'=>'support.page','page'=>'public/support','controller'=>'SupportController@page','services'=>['SiteProfileService','ClinicContactService','SettingsService','SeoService']],
            ['method'=>'POST','path'=>'/support/ask','name'=>'support.ask','page'=>'public/support','controller'=>'SupportController@ask','services'=>['SettingsService','RateLimiter','AgentSessionService','PrivateAgentJournalStore','ConsultationFeeService','ClinicKnowledgeService','ClinicContactService','AgentConversation','SupportBotService','AgentToolRegistry','NativeAbilityRegistry','SiteProfileService','A2uiCatalogService','AbilitySchema','AgentContextService','SupportTicketService','AuditLogService','AgentRunTrace','AiClient','AiModelRouter','AiReplyCleaner']],

            ['method'=>'GET','path'=>'/docs','name'=>'docs.index','page'=>'public/blog','controller'=>'PublicController@docs','services'=>[]],
            ['method'=>'GET','path'=>'/help/{slug}','name'=>'help.show','page'=>'public/blog-post','controller'=>'PublicController@doc','services'=>[]],
            ['method'=>'POST','path'=>'/remotedb','name'=>'api.remotedb','page'=>'public/404','controller'=>'RemoteDbController@__invoke','services'=>['CashfreeConnection','AuditLogService','DatabaseService','SecretService','CmsPageService','MediaService']],
            ['method'=>'GET','path'=>'/blog','name'=>'blog.index','page'=>'public/blog','controller'=>'BlogController@index','services'=>['BlogService','MarkdownRenderer']],
            ['method'=>'GET','path'=>'/blog/{slug}','name'=>'blog.show','page'=>'public/blog-post','controller'=>'BlogController@show','services'=>['BlogService','MarkdownRenderer']],
            ['method'=>'GET','path'=>'/blog/category/{slug}','name'=>'blog.category','page'=>'public/blog','controller'=>'BlogController@category','services'=>['BlogService','MarkdownRenderer']],
            ['method'=>'GET','path'=>'/admin/blog','name'=>'admin.blog','page'=>'admin/blog','controller'=>'AdminController@blog','services'=>['BlogService','BlogRevisionStore']],
            ['method'=>'POST','path'=>'/admin/blog/save','name'=>'admin.blog.save','page'=>'admin/blog','controller'=>'AdminController@saveBlog','services'=>['BlogService','BlogRevisionStore','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/blog/toggle','name'=>'admin.blog.toggle','page'=>'admin/blog','controller'=>'AdminController@toggleBlog','services'=>['BlogService','BlogRevisionStore','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/blog/delete','name'=>'admin.blog.delete','page'=>'admin/blog','controller'=>'AdminController@deleteBlog','services'=>['BlogService','BlogRevisionStore','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/blog/restore','name'=>'admin.blog.restore','page'=>'admin/blog','controller'=>'AdminController@restoreBlog','services'=>['BlogService','BlogRevisionStore','AuditLogService']],
            ['method'=>'POST','path'=>'/admin/blog/preview','name'=>'admin.blog.preview','page'=>'admin/blog','controller'=>'AdminController@previewBlog','services'=>['BlogService','BlogRevisionStore','MarkdownRenderer']],
            ['method'=>'POST','path'=>'/admin/blog/enhance-title','name'=>'admin.blog.enhance-title','page'=>'admin/blog','controller'=>'AdminController@enhanceBlogTitle','services'=>['BlogDraftService','AiClient','SecretService']],
            ['method'=>'POST','path'=>'/admin/blog/enhance-content','name'=>'admin.blog.enhance-content','page'=>'admin/blog','controller'=>'AdminController@enhanceBlogContent','services'=>['BlogDraftService','AiClient','SecretService']],
            ['method'=>'POST','path'=>'/admin/blog/ai-draft','name'=>'admin.blog.ai-draft','page'=>'admin/blog','controller'=>'AdminController@aiDraftBlog','services'=>['BlogDraftService','AiClient','SecretService']],


        ];
        foreach (self::PUBLIC_READS as $name=>[$path,$handler]) {
            $dependencies = match ($name) {
                'published_site_identity'=>['SiteProfileService','ClinicContactService'],
                'search_articles'=>['ClinicKnowledgeService','BlogService'],
                'search_clinic_knowledge'=>['ClinicKnowledgeService','BlogService','ConsultantService','ConsultationFeeService','CampaignPageService'],
                'published_practitioners'=>['ClinicKnowledgeService','ConsultantService'],
                'published_consultation_fees'=>['ConsultationFeeService'],
                'published_programme_form'=>['CampaignPageService'],
                default=>['ClinicKnowledgeService','CampaignPageService'],
            };
            $routes[] = ['method'=>'GET','path'=>$path,'name'=>'api.v1.'.$name,'page'=>'public/openapi',
                'controller'=>'ApiController@'.$handler,'services'=>array_merge($dependencies,
                    ['SettingsService','PublicDiscoveryService','NativeAbilityRegistry','AbilitySchema','RateLimiter'])];
        }
        foreach ($routes as &$route) {
            if ((str_starts_with($route['path'], '/admin') || str_starts_with($route['path'], '/reviews')) && !in_array('AuthService', $route['services'], true) && !str_starts_with($route['path'], '/admin/sw.js') && !str_starts_with($route['path'], '/admin/manifest.json')) {
                $route['services'][] = 'AuthService';
            }
        }
        unset($route);
        return ['routes'=>$routes];
    }
    public static function validate(array $map): array {
        $services = $map['services'] ?? self::phpBasenames(app_path('app/Services'));
        $schema = require app_path('storage/schema/collections.php');
        $collections = $map['collections'] ?? array_keys($schema['collections'] ?? []);
        $missingRouteMappings = array_values(array_filter($map['routes'] ?? [], fn($r) => empty($r['controller']) || (empty($r['page']) && empty($r['redirects']))));
        $used = array_unique(array_merge(...array_map(fn($r) => $r['services'] ?? [], $map['routes'] ?? [])));
        $missingServices = array_values(array_diff($used, $services));
        return ['missing_route_mappings'=>$missingRouteMappings,'missing_services'=>$missingServices,'missing_collections'=>[]];
    }

    public static function scan(): array {
        $map = self::registry();
        $schema = require app_path('storage/schema/collections.php');
        $schemaCollections = array_keys($schema['collections'] ?? []);

        $controllers = self::phpBasenames(app_path('app/Controllers'));
        $services = self::phpBasenames(app_path('app/Services'));
        $views = self::viewNames(app_path('views'));
        $integrations = self::phpBasenames(app_path('integrations'));
        $tools = self::phpBasenames(app_path('cli'));
        if (is_file(app_path('cli/bapXcms'))) $tools[] = 'bapXcms';
        $storageFiles = self::jsonBasenames(app_path('storage/data'));

        $routeControllers = array_values(array_unique(array_map(
            fn($route) => explode('@', (string)($route['controller'] ?? ''))[0] ?? '',
            $map['routes']
        )));
        $routeControllers = array_values(array_filter($routeControllers));
        $routeServices = array_values(array_unique(array_merge(...array_map(fn($route) => $route['services'], $map['routes']))));
        $routeViews = array_values(array_unique(array_filter(array_map(fn($route) => $route['page'] ?? '', $map['routes']))));
        $menus = self::menuPaths();
        $navigation = array_values(array_unique(array_merge(...array_values($menus))));
        $getRoutePaths = array_values(array_unique(array_map(
            fn($route) => (string)$route['path'],
            array_filter($map['routes'], fn($route) => ($route['method'] ?? 'GET') === 'GET')
        )));

        $sharedControllers = self::SHARED_CONTROLLERS;
        $sharedServices = array_merge(self::SHARED_SERVICES, array_column(self::SERVICE_LINKS, 2));
        $sharedViews = self::SHARED_VIEWS;
        $knownUnwiredCollections = self::KNOWN_UNWIRED_COLLECTIONS;

        // Preview and suggestion handlers return unsaved content. Publishing remains audited.
        $editorPreviews = ['admin.blog.preview', 'admin.blog.ai-draft', 'admin.blog.enhance-title', 'admin.blog.enhance-content'];
        $adminPostRoutes = array_filter($map['routes'], static fn($route) =>
            str_starts_with($route['path'], '/admin/') && $route['method'] === 'POST'
            && !in_array($route['name'], $editorPreviews, true)
        );
        $allScCollections = array_values(array_unique(array_merge(...array_values(self::serviceCollections()))));

        $gaps = [
            'missing_route_mappings' => array_values(array_filter($map['routes'], fn($route) => empty($route['controller']) || (empty($route['page']) && empty($route['redirects'])))),
            'missing_controller_files' => array_values(array_diff($routeControllers, $controllers)),
            'missing_service_files' => array_values(array_diff($routeServices, $services)),
            'missing_view_files' => array_values(array_diff($routeViews, $views)),
            'navigation_without_get_route' => array_values(array_diff($navigation, $getRoutePaths)),
            'unwired_controllers' => array_values(array_diff($controllers, $routeControllers, $sharedControllers)),
            'unwired_services' => array_values(array_diff($services, $routeServices, $sharedServices)),
            'unwired_views' => array_values(array_diff($views, $routeViews, $sharedViews)),
            'admin_mutations_without_audit' => array_values(array_filter($adminPostRoutes, fn($r) => !in_array('AuditLogService', $r['services'] ?? [], true))),
            'unwired_schema_collections' => array_values(array_diff($schemaCollections, $allScCollections, $knownUnwiredCollections)),
        ];

        return [
            'routes' => $map['routes'],
            'controllers' => $controllers,
            'services' => $services,
            'views' => $views,
            'navigation' => $navigation,
            'menus' => $menus,
            'integrations' => $integrations,
            'schema_collections' => $schemaCollections,
            'storage_files' => $storageFiles,
            'tools' => $tools,
            'gaps' => $gaps,
            'summary' => [
                'routes' => count($map['routes']),
                'controllers' => count($controllers),
                'services' => count($services),
                'views' => count($views),
                'integrations' => count($integrations),
                'schema_collections' => count($schemaCollections),
                'storage_files' => count($storageFiles),
                'tools' => count($tools),
                'gaps' => array_sum(array_map('count', $gaps)),
            ],
        ];
    }

    private static function routeDesc(string $path, string $method = 'GET'): string {
        $methodPath = $path . '|' . $method;
        $descs = [
            '/docs'           => 'Documentation landing — blog categories overview',
            '/blog'           => 'Blog listing — all posts with category filters',
            '/blog/{slug}'    => 'Blog post — rendered from GitHub-sourced markdown',
            '/blog/category/{slug}' => 'Blog listing filtered by category',
            '/'                => 'Nebo Lifestyle Clinic home — editorial hero, programs, team, contact',
            '/about'           => 'About Nebo — foundation, values, CTA',
            '/sri-panchami-spiritual' => 'Legacy URL — redirects to About Nebo',
            '/spiritual'        => 'Legacy URL — redirects to About Nebo',
            '/terms'           => 'Terms of Service — 15 sections, legal',
            '/audience/count|POST' => 'Count an opted-in page view or booking click',
            '/privacy'         => 'Privacy Policy — 14 sections, data handling',
            '/consult'         => 'Retired consultation URL — redirects to Contact',
            '/consult/{slug}'  => 'Retired consultant URL — redirects to Contact',
            '/temples'         => 'Legacy URL — redirects to About Nebo',
            '/temples/{slug}'  => 'Legacy URL — redirects to About Nebo',
            '/campaigns'      => 'Published wellness campaign index',
            '/campaigns/{slug}' => 'Published wellness campaign landing page',
            '/shop'            => 'Product shop — grid with pill actions',
            '/categories'      => 'Products filtered by category',
            '/product/{slug}'  => 'Product detail — gallery, add-to-cart, buy-now',
            '/contact'         => 'Contact form GET',
            '/contact|POST'    => 'Contact form POST submission',
            '/login'           => 'Login page — email/username + Google OAuth',
            '/logout'          => 'Logout — session destroy, redirect',
            '/register'        => 'Register page — identity, default delivery address, password, terms',
            '/register|POST'   => 'Register POST — create user and default address, accept terms',
            '/login|POST'      => 'Login POST — authenticate, session start',
            '/forgot-password' => 'Forgot password page',
            '/forgot-password|POST' => 'Forgot password POST — generate reset token',
            '/reset-password'  => 'Reset password page with token',
            '/reset-password|POST'  => 'Reset password POST — update hash',
            '/auth/google'     => 'Google OAuth redirect',
            '/auth/google/callback' => 'Google OAuth callback — customer sign-in or separate admin Analytics consent',
            '/cart'            => 'Cart page — items, qty, totals',
            '/checkout'        => 'Checkout page — address, Razorpay payment',
            '/cart/add'        => 'Cart — add item',
            '/cart/remove'     => 'Cart — remove item',
            '/cart/update'     => 'Cart — update quantity',
            '/checkout/create-order' => 'Checkout — create Razorpay order',
            '/payment/verify'  => 'Checkout — verify payment, create order',
            '/payment/stripe/return' => 'Checkout — verify Stripe session, create order, show confirmation',
            '/create-order'    => 'API checkout — Razorpay order',
            '/verify-payment'  => 'API checkout — verify payment',
            '/account/dashboard' => 'Account entry — customer requests or admin dashboard',
            '/account/dashboard/orders' => 'Past receipts',
            '/account/dashboard/sessions' => 'Retired session URL — redirects to therapy requests',
            '/account/dashboard/install' => 'Install App — customer installation guidance',
            '/account/orders'  => 'Legacy account orders redirect',
            '/account/bookings' => 'Legacy account booking URL — redirects to therapy requests',
            '/api/consultations/{id}/status|POST' => 'API — update appointment status',
            '/consultation/initiate|POST' => 'Retired consultation submission — redirects to /contact#contact-form',
            '/reviews/product|POST'    => 'Submit product review',
            '/support/ask|POST' => 'Support chat and session tools',


            '/admin'            => 'Admin dashboard — business activity, GA4 and campaign performance',
            '/admin/products'   => 'Admin — manage products',
            '/admin/categories' => 'Admin — manage categories',
            '/admin/coupons'    => 'Admin — manage coupons',
            '/admin/orders'     => 'Admin — order list',
            '/admin/orders/{id}' => 'Admin — order detail, status update',
            '/admin/orders/{id}/status|POST' => 'Admin — update order status + email',
            '/admin/shipping'   => 'Admin — shipping settings',
            '/admin/consultants' => 'Admin — manage consultants',
            '/admin/appointments' => 'Admin — session list',
            '/admin/consultation-analytics' => 'Admin — consultation metrics',
            '/admin/campaigns'  => 'Admin — manage campaign landing pages',
            '/admin/settings'   => 'Admin — site settings',
            '/admin/settings/save|POST' => 'Admin — save settings',
            '/admin/settings/admin-credentials|POST' => 'Admin — save admin login',
            '/admin/integrations' => 'Admin — API keys, integrations',
            '/admin/backups'    => 'Admin — backup list',
            '/admin/audit-log'  => 'Admin — audit log',
            '/admin/contact-submissions' => 'Admin — contact form entries',
            '/admin/contact_submissions/save|POST' => 'Admin — save contact submission',
            '/admin/contact_submissions/delete|POST' => 'Admin — delete contact submission',
            '/admin/support-tickets' => 'Admin — support tickets',
            '/admin/pages' => 'Admin — native pages',
            '/admin/pages/save|POST' => 'Admin — save/publish page',
            '/admin/site-profile' => 'Admin — site identity profile',
            '/admin/site-profile/save|POST' => 'Admin — save/publish site profile',
            '/admin/appearance' => 'Admin — artwork, colours, pointer and cards',
            '/admin/appearance/save|POST' => 'Admin — save brand appearance and interaction settings',
            '/admin/media'      => 'Admin — media library',
            '/admin/media/upload|POST' => 'Admin — upload media',
            '/admin/products/save|POST' => 'Admin — create/update product',
            '/admin/products/delete|POST' => 'Admin — delete product',
            '/admin/categories/save|POST' => 'Admin — create/update category',
            '/admin/categories/delete|POST' => 'Admin — delete category',
            '/admin/coupons/save|POST' => 'Admin — create/update coupon',
            '/admin/coupons/delete|POST' => 'Admin — delete coupon',
            '/admin/consultants/save|POST' => 'Admin — create/update consultant',
            '/admin/consultants/delete|POST' => 'Admin — delete consultant',
            '/admin/campaign_pages/save|POST' => 'Admin — create/update campaign page',
            '/admin/campaign_pages/delete|POST' => 'Admin — delete campaign page',
            '/admin/integrations/save|POST' => 'Admin — save integration secrets',
            '/remotedb|POST' => 'Remote DB query endpoint — proxies SQL to production MySQL',

        ];
        if (isset($descs[$methodPath])) return $descs[$methodPath];
        if (isset($descs[$path])) return $descs[$path];
        return '';
    }

    public static function renderSystematicMermaid(): string {
        $scan = self::scan();
        $lines = [
            'flowchart LR',
            '  classDef gap fill:#fee2e2,stroke:#b91c1c,color:#7f1d1d',
            '  classDef route fill:#e0f2fe,stroke:#0369a1,color:#0c4a6e',
            '  classDef code fill:#ecfdf5,stroke:#047857,color:#064e3b',
            '  classDef data fill:#fef3c7,stroke:#b45309,color:#78350f',
            '  classDef tool fill:#ede9fe,stroke:#6d28d9,color:#3b0764',
            '  classDef arch fill:#f1f5f9,stroke:#475569,color:#1e293b',
            '  classDef nav fill:#fff7ed,stroke:#c2410c,color:#7c2d12',
            '',
        ];

        $summary = $scan['summary'];
        $lines[] = '  subgraph ARCH["Architecture Overview — ' . $summary['routes'] . ' routes, ' . $summary['controllers'] . ' controllers, ' . $summary['services'] . ' services, ' . $summary['views'] . ' views, ' . $summary['storage_files'] . ' data files, ' . $summary['tools'] . ' tools"]';
        $lines[] = '    arch_routes["> Routes: ' . $summary['routes'] . ' (Public + Auth + Payment + Admin + Support)"]:::arch';
        $lines[] = '    arch_ctrl["> Controllers: ' . $summary['controllers'] . '"]:::arch';
        $lines[] = '    arch_svc["> Services: ' . $summary['services'] . '"]:::arch';
        $lines[] = '    arch_views["> Views: ' . $summary['views'] . '"]:::arch';
        $lines[] = '    arch_data["> Collections: ' . $summary['schema_collections'] . ' schema | ' . $summary['storage_files'] . ' files"]:::arch';
        $lines[] = '    arch_tools["> Tools: ' . $summary['tools'] . '"]:::arch';
        $lines[] = '    arch_gaps["> Gaps: ' . $summary['gaps'] . '"]:::arch';
        $lines[] = '    arch_routes -.-> arch_ctrl -.-> arch_svc -.-> arch_data';
        $lines[] = '    arch_ctrl -.-> arch_views';
        $lines[] = '  end';
        $lines[] = '';

        foreach (['PUBLIC', 'AUTH', 'PAYMENT', 'SUPPORT', 'ADMIN'] as $domain) {
            $routes = array_values(array_filter($scan['routes'], fn($route) => self::routeDomain($route) === $domain));
            $lines[] = '  subgraph ROUTES_' . $domain . '["' . $domain . ' Routes"]';
            foreach ($routes as $route) {
                $id = self::routeId($route);
                $mp = ($route['method'] ?? 'GET') . ' ' . ($route['path'] ?? '');
                $desc = self::routeDesc($route['path'] ?? '', $route['method'] ?? 'GET');
                $label = $desc ? $mp . ' — ' . $desc : $mp;
                $lines[] = '    ' . $id . '["' . self::label($label) . '"]:::route';
            }
            $lines[] = '  end';
            $lines[] = '';
        }

        $lines[] = '  subgraph NAVIGATION["Navigation Paths"]';
        foreach ($scan['navigation'] as $path) {
            $lines[] = '    ' . self::navId($path) . '["' . self::label($path) . '"]:::nav';
        }
        $lines[] = '  end';
        $lines[] = '';

        $groups = [
            'CONTROLLERS' => ['Controllers', $scan['controllers'], 'controllerId', 'code'],
            'SERVICES' => ['Services', $scan['services'], 'serviceId', 'code'],
            'VIEWS' => ['Views', $scan['views'], 'viewId', 'code'],
            'INTEGRATIONS' => ['Integrations', $scan['integrations'], 'integrationId', 'code'],
            'SCHEMA' => ['Schema Collections', $scan['schema_collections'], 'collectionId', 'data'],
            'STORAGE' => ['Storage Data Files', $scan['storage_files'], 'storageId', 'data'],
            'TOOLS' => ['Tools', $scan['tools'], 'toolId', 'tool'],
        ];

        foreach ($groups as $key => [$title, $items, $method, $class]) {
            if (empty($items)) continue;
            $lines[] = '  subgraph ' . $key . '["' . $title . '"]';
            foreach ($items as $item) {
                $lines[] = '    ' . self::{$method}($item) . '["' . self::label($item) . '"]:::' . $class;
            }
            $lines[] = '  end';
            $lines[] = '';
        }

        $gapNodes = [];
        $lines[] = '  subgraph GAPS["Gaps & Missing Links"]';
        foreach ($scan['gaps'] as $kind => $items) {
            foreach ($items as $index => $item) {
                if ($kind === 'admin_mutations_without_audit' && is_array($item)) {
                    $label = (($item['method'] ?? '') . ' ' . ($item['path'] ?? '') . ' — missing AuditLogService');
                } elseif (is_array($item)) {
                    $label = (($item['method'] ?? '') . ' ' . ($item['path'] ?? '') . ' missing mapping');
                } else {
                    $label = ($kind . ': ' . $item);
                }
                $id = 'gap_' . substr(md5($kind . $index . $label), 0, 10);
                $gapNodes[] = [$kind, $item, $id];
                $lines[] = '    ' . $id . '["' . self::label($label) . '"]:::gap';
            }
        }
        if ($gapNodes === []) {
            $lines[] = '    no_gaps["No detected gaps"]:::data';
        }
        $lines[] = '  end';
        $lines[] = '';

        foreach ($scan['routes'] as $route) {
            $routeId = self::routeId($route);
            $controller = (string)($route['controller'] ?? '');
            [$controllerClass] = array_pad(explode('@', $controller), 2, '');
            if ($controllerClass !== '') {
                $lines[] = '  ' . $routeId . ' --> ' . self::controllerId($controllerClass);
            }
            foreach ($route['redirects'] ?? [] as $target) {
                $lines[] = '  ' . $routeId . ' -. redirects .-> ' . self::routeId(['method'=>'GET', 'path'=>$target]);
            }
            foreach ($route['services'] ?? [] as $service) {
                $lines[] = '  ' . self::controllerId($controllerClass) . ' --> ' . self::serviceId($service);
            }
            if (!empty($route['page'])) {
                $lines[] = '  ' . self::controllerId($controllerClass) . ' -. renders .-> ' . self::viewId((string)$route['page']);
            }
        }
        foreach ([
            'public/home' => ['home-figures', 'care-icon', 'therapy-products'],
            'public/campaigns' => ['therapy-products'],
            'layouts/app' => ['care-icon'],
            'partials/site-navigation' => ['care-icon'],
            'partials/cms-page-document' => ['cms-dynamic-section'],
        ] as $source => $partials) {
            foreach ($partials as $partial) {
                $lines[] = '  ' . self::viewId($source) . ' -. includes .-> ' . self::viewId('partials/' . $partial);
            }
        }
        $lines[] = '  ' . self::viewId('admin/integrations') . ' -. includes .-> ' . self::viewId('admin/_cashfree');
        $lines[] = '  ' . self::viewId('admin/resource') . ' -. includes .-> ' . self::viewId('admin/_campaign-fields');
        $lines[] = '  ' . self::viewId('admin/resource') . ' -. includes .-> ' . self::viewId('admin/_campaign-details');
        $lines[] = '  ' . self::controllerId('AdminController') . ' -. previews .-> ' . self::viewId('partials/campaign-overview');
        $lines[] = '  ' . self::viewId('admin/site-profile') . ' -. includes .-> ' . self::viewId('admin/_site-navigation');
        $lines[] = '  ' . self::viewId('layouts/app') . ' -. includes .-> ' . self::viewId('partials/site-navigation');
        foreach (['public/login', 'public/register', 'public/forgot-password', 'public/reset-password'] as $authView) {
            $lines[] = '  ' . self::viewId($authView) . ' -. includes .-> ' . self::viewId('partials/account-landscape');
        }
        $lines[] = '  ' . self::viewId('layouts/app') . ' -. includes .-> ' . self::viewId('partials/chat-directory');
        $lines[] = '  ' . self::viewId('admin/agent') . ' -. includes .-> ' . self::viewId('partials/chat-directory');
        foreach (self::PUBLIC_READS as [$path]) {
            $lines[] = '  ' . self::viewId('partials/chat-directory') . ' -. reads .-> ' . self::routeId(['method'=>'GET','path'=>$path]);
        }
        $lines[] = '  ' . self::viewId('layouts/app') . ' -. support contact .-> ' . self::serviceId('ClinicContactService');
        $lines[] = '  ' . self::serviceId('SmtpMailer') . ' -. sender name .-> ' . self::serviceId('SiteProfileService');
        $lines[] = '  ' . self::viewId('layouts/app') . ' -. published .-> ' . self::serviceId('SiteNavigationService');
        $lines[] = '  ' . self::viewId('public/campaign') . ' -. includes .-> ' . self::viewId('partials/campaign-enquiry');
        $lines[] = '  ' . self::viewId('partials/cms-page-document') . ' -. includes .-> ' . self::viewId('partials/campaign-enquiry');
        $lines[] = '  ' . self::viewId('partials/campaign-enquiry') . ' -. submits .-> ' . self::controllerId('PublicController');
        $lines[] = '  ' . self::viewId('public/campaign') . ' -. includes .-> ' . self::viewId('partials/campaign-overview');
        $lines[] = '  ' . self::viewId('partials/campaign-overview') . ' -. includes .-> ' . self::viewId('partials/cms-text-section');
        $lines[] = '  ' . self::viewId('partials/cms-page-document') . ' -. includes .-> ' . self::viewId('partials/cms-text-section');

        $routeByGetPath = [];
        foreach ($scan['routes'] as $route) {
            if (($route['method'] ?? 'GET') === 'GET') $routeByGetPath[(string)$route['path']] = $route;
        }
        foreach ($scan['menus'] as $view => $paths) {
            foreach ($paths as $path) {
                $lines[] = '  ' . self::viewId($view) . ' -. links .-> ' . self::navId($path);
            }
        }
        foreach ($scan['navigation'] as $path) {
            if (isset($routeByGetPath[$path])) {
                $lines[] = '  ' . self::navId($path) . ' --> ' . self::routeId($routeByGetPath[$path]);
            }
        }

        foreach ($scan['controllers'] as $controller) {
            if (is_subclass_of('App\\Controllers\\' . $controller, \App\Controllers\BaseController::class)) {
                $lines[] = '  ' . self::controllerId($controller) . ' --> ' . self::controllerId('BaseController');
            }
        }
        $lines[] = '  ' . self::controllerId('BaseController') . ' --> ' . self::serviceId('SeoService');
        foreach (self::SERVICE_LINKS as [$from, $relation, $to]) {
            $lines[] = '  ' . self::serviceId($from) . ' -. ' . $relation . ' .-> ' . self::serviceId($to);
        }

        foreach (self::serviceCollections() as $service => $collections) {
            foreach ($collections as $collection) {
                $lines[] = '  ' . self::serviceId($service) . ' --> ' . self::collectionId($collection);
            }
        }
        foreach ($scan['schema_collections'] as $collection) {
            if (in_array($collection, $scan['storage_files'], true)) {
                $lines[] = '  ' . self::collectionId($collection) . ' --> ' . self::storageId($collection);
            }
        }
        $lines[] = '  ' . self::controllerId('AuthController') . ' --> ' . self::integrationId('GoogleOAuthClient');
        $lines[] = '  ' . self::controllerId('AdminController') . ' --> ' . self::integrationId('CashfreeClient');
        $lines[] = '  ' . self::controllerId('TherapyController') . ' --> ' . self::integrationId('CashfreeClient');
        $lines[] = '  ' . self::controllerId('TherapyController') . ' --> ' . self::integrationId('RazorpayClient');
        $lines[] = '  ' . self::controllerId('AdminController') . ' --> ' . self::integrationId('GoogleSiteKitClient');
        $lines[] = '  ' . self::controllerId('AdminController') . ' --> ' . self::integrationId('PageSpeedClient');
        foreach (['generate-code-map', 'generate-project-map', 'validate-project-map', 'generate-project-index'] as $tool) {
            $lines[] = '  ' . self::toolId($tool) . ' --> ' . self::serviceId('ProjectMapService');
        }
        $lines[] = '  ' . self::toolId('generate-okf-bundle') . ' --> ' . self::serviceId('KnowledgeGraphService');
        $lines[] = '  ' . self::toolId('generate-docs-map') . ' --> ' . self::serviceId('DocsMapService');
        if (in_array('generate-project-map', $scan['tools'], true)) {
            $lines[] = '  ' . self::toolId('generate-project-map') . ' --> systematic_map["docs/systematic-map.mmd"]:::data';
        }
        if (in_array('validate-project-map', $scan['tools'], true)) {
            $lines[] = '  ' . self::toolId('validate-project-map') . ' --> systematic_map';
        }
        if (in_array('smoke-local', $scan['tools'], true)) {
            $lines[] = '  ' . self::toolId('smoke-local') . ' --> ROUTES_PUBLIC';
            $lines[] = '  ' . self::toolId('smoke-local') . ' --> ROUTES_ADMIN';
        }

        foreach ($gapNodes as [$kind, $item, $id]) {
            if (is_string($item)) {
                if (str_contains($kind, 'service')) {
                    $lines[] = '  ' . $id . ' -. missing .-> ' . self::serviceId($item);
                } elseif (str_contains($kind, 'view')) {
                    $lines[] = '  ' . $id . ' -. missing .-> ' . self::viewId($item);
                } elseif (str_contains($kind, 'controller')) {
                    $lines[] = '  ' . $id . ' -. missing .-> ' . self::controllerId($item);
                } elseif (str_contains($kind, 'schema') || str_contains($kind, 'collection')) {
                    $lines[] = '  ' . $id . ' -. missing .-> ' . self::collectionId($item);
                }
            } elseif (is_array($item) && !empty($item['controller'])) {
                [$ctrlClass] = array_pad(explode('@', (string)$item['controller']), 2, '');
                if ($ctrlClass !== '') {
                    $lines[] = '  ' . $id . ' -. missing .-> ' . self::controllerId($ctrlClass);
                }
            }
        }

        // Repeated routes can share an identical edge. Keep distinct labels and structural lines.
        $seen = [];
        $result = [];
        foreach ($lines as $line) {
            if (preg_match('/^  \w+ (?:-->|-\.)/', $line)) {
                if (isset($seen[$line])) continue;
                $seen[$line] = true;
            }
            $result[] = $line;
        }
        return implode("\n", $result) . "\n";
    }

    public static function phpBasenames(string $dir): array {
        if (!is_dir($dir)) return [];
        $files = iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)));
        $names = [];
        foreach ($files as $file) {
            if ($file->getExtension() === 'php') $names[] = $file->getBasename('.php');
        }
        sort($names);
        return $names;
    }

    private static function viewNames(string $dir): array {
        if (!is_dir($dir)) return [];
        $files = iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)));
        $names = [];
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') continue;
            $relative = str_replace($dir . '/', '', $file->getPathname());
            $names[] = substr($relative, 0, -4);
        }
        sort($names);
        return $names;
    }

    private static function jsonBasenames(string $dir): array {
        if (!is_dir($dir)) return [];
        $names = [];
        foreach (glob($dir . '/*.json') ?: [] as $file) {
            $name = basename($file, '.json');
            if (in_array($name, self::RUNTIME_JSON_STORES, true)) continue;
            $names[] = $name;
        }
        sort($names);
        return $names;
    }

    public static function serviceCollections(): array {
        $mapping = [];
        static $collectionPattern = '/((?:\$this->store|\$db|\$this)\s*->\s*(?:find|read|create|write|upsert|delete)\s*\(\s*)([\'"])([a-z_]+)\2\s*[\),]/';
        static $resourcePattern = '/new\s+ResourceService\s*\(\s*([\'"])([a-z_]+)\1\s*\)/';

        foreach (self::phpFiles(app_path('app/Services')) as $file) {
            $content = file_get_contents($file);
            $name = basename($file, '.php');
            $collections = [];

            preg_match_all($collectionPattern, $content, $direct, PREG_SET_ORDER);
            foreach ($direct as $m) {
                $collections[$m[3]] = true;
            }

            if ($collections) {
                $mapping[$name] = array_keys($collections);
            }
        }

        $resourceCollections = [];
        foreach (self::phpFiles(app_path('app/Controllers')) as $file) {
            $content = file_get_contents($file);
            preg_match_all($resourcePattern, $content, $matches, PREG_SET_ORDER);
            foreach ($matches as $m) {
                $resourceCollections[$m[2]] = true;
            }
        }
        if ($resourceCollections) {
            $mapping['ResourceService'] = array_keys($resourceCollections);
        }

        self::applyManualOverrides($mapping);

        return $mapping;
    }

    private static function phpFiles(string $dir): array {
        if (!is_dir($dir)) return [];
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->getExtension() === 'php') $files[] = $f->getPathname();
        }
        sort($files);
        return $files;
    }

    private static function applyManualOverrides(array &$mapping): void {
        $overrides = [
            'AgentContextService' => ['users', 'orders', 'appointments', 'support_tickets'],
            'CustomerCrmService' => ['users','contact_submissions','support_tickets','therapy_sessions','orders'],
            'TherapySessionService'=>['therapy_sessions','contact_submissions','campaign_pages'],
            'ClinicKnowledgeService'=>['consultants','campaign_pages','settings'],
            'ConsultationFeeService'=>['settings'],
            'OwnerAbilityService'=>['users','consultants','appointments','support_tickets','orders','products','campaign_pages','contact_submissions'],
            'CommerceAbilityService'=>['orders','products','categories','coupons'],
            'ClinicContactService'=>['settings'],
            'SiteNavigationService'=>['settings','cms_pages','consultants'],
            'DatabaseService' => ['users', 'addresses', 'products', 'orders', 'appointments', 'consultation_messages', 'consultation_signals', 'secrets', 'mail_inbox', 'mail_outbox', 'contact_submissions'],
        ];
        foreach ($overrides as $service => $cols) {
            $existing = $mapping[$service] ?? [];
            $mapping[$service] = array_values(array_unique(array_merge($existing, $cols)));
        }
    }

    /** Possible menu GET destinations across roles and module states, without reading installation data. */
    private static function menuPaths(): array {
        $menus = [];
        foreach (['layouts/admin', 'layouts/app', 'account/_nav'] as $view) {
            $template = file_get_contents(app_path('views/' . $view . '.php'));
            if ($template === false) throw new \RuntimeException("Cannot inspect navigation in {$view}");
            preg_match_all('~<a\s[^>]*?\bhref=["\'](/(?!/)[^"\'<>]*)["\']~i', $template, $links);
            $menus[$view] = array_map(static fn($url) => parse_url($url, PHP_URL_PATH), $links[1]);
        }
        $menus['partials/site-navigation'] = SiteNavigationService::destinationPaths();
        foreach ($menus as $view => $paths) {
            $menus[$view] = array_values(array_unique($paths));
            sort($menus[$view]);
        }
        return $menus;
    }

    private static function routeDomain(array $route): string {
        $path = (string)($route['path'] ?? '');
        if (str_starts_with($path, '/admin')) return 'ADMIN';
        if (str_starts_with($path, '/support')) return 'SUPPORT';
        if (str_starts_with($path, '/auth') || in_array($path, ['/login', '/logout', '/register', '/forgot-password', '/reset-password'], true)) return 'AUTH';
        if (str_starts_with($path, '/cart') || str_starts_with($path, '/checkout') || str_starts_with($path, '/payment') || str_starts_with($path, '/recharge') || in_array($path, ['/create-order', '/verify-payment'], true)) return 'PAYMENT';
        return 'PUBLIC';
    }

    private static function label(string $value): string {
        return str_replace(['\\', '"'], ['\\\\', '\"'], $value);
    }

    private static function nodeId(string $prefix, string $value): string {
        $stable = preg_replace('/[^a-zA-Z0-9]/', '_', $value);
        $stable = preg_replace('/_+/', '_', $stable);
        $stable = trim($stable, '_');
        return $prefix . '_' . strtolower(substr($stable, 0, 48));
    }

    private static function routeId(array $route): string { return self::nodeId('route', ($route['method'] ?? '') . ' ' . ($route['path'] ?? '')); }
    private static function controllerId(string $name): string { return self::nodeId('controller', $name); }
    private static function serviceId(string $name): string { return self::nodeId('service', $name); }
    private static function viewId(string $name): string { return self::nodeId('view', $name); }
    private static function integrationId(string $name): string { return self::nodeId('integration', $name); }
    private static function collectionId(string $name): string { return self::nodeId('collection', $name); }
    private static function storageId(string $name): string { return self::nodeId('storage', $name); }
    private static function toolId(string $name): string { return self::nodeId('tool', $name); }
    private static function navId(string $name): string { return $name === '/' ? 'nav_root' : self::nodeId('nav', $name); }
}
