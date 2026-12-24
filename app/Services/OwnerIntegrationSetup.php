<?php
declare(strict_types=1);
namespace App\Services;

use App\Integrations\GoogleSiteKit\GoogleSiteKitClient;

/** Trusted owner UI only. No model-supplied fields, destinations or write actions. */
final class OwnerIntegrationSetup {
    // Provider, owner section, instructions, official guide/console and permitted fields.
    private const PROVIDERS = [
        'cashfree-live' => ['Cashfree · Live', 'cashfree',
            'Open Payment Gateway → Developers → API Keys in live mode. Copy the App ID and secret together.',
            'https://merchant.cashfree.com/merchant/pg#api-key', ['cashfree_live_app_id','cashfree_live_secret_key']],
        'cashfree-test' => ['Cashfree · Sandbox', 'cashfree',
            'Switch the merchant dashboard to test mode. Copy the sandbox App ID and secret from API Keys.',
            'https://merchant.cashfree.com/merchant/pg#api-key', ['cashfree_test_app_id','cashfree_test_secret_key']],
        'ai' => ['AI model', 'model-settings', 'Use the key for your configured model provider.', '', ['ai_api_key']],
        'twilio' => ['Twilio Verify', 'mail-settings',
            'Create an API key in Twilio Console. Save the SID and secret, then copy the service SID from Verify → Services. Booking verification is enabled separately.',
            'https://www.twilio.com/docs/iam/api-keys/keys-in-console', ['twilio_key_sid','twilio_key_secret','twilio_service_sid']],
        'smtp' => ['Outgoing email', 'mail-settings',
            'Use the password supplied by your SMTP provider. For Gmail, generate an app password. Check the host and sender address in Integrations.',
            'https://support.google.com/mail/answer/185833', ['smtp_password']],
        'google' => ['Google sign-in', 'google-login',
            'In Google Cloud, choose the web application under OAuth 2.0 Client IDs. Register the redirect URL shown in Integrations and copy the client ID and secret.',
            'https://console.cloud.google.com/apis/credentials', ['google_client_id','google_client_secret']],
        'reports' => ['Google reporting', 'google-reporting',
            'Create a JSON key for a service account. Grant it read access to the reporting properties and set their IDs in Integrations.',
            'https://docs.cloud.google.com/iam/docs/keys-create-delete', ['google_reporting_key']],
        'pagespeed' => ['PageSpeed Insights', 'pagespeed-settings',
            'Enable the PageSpeed Insights API in your project. Create an API key restricted to that API.',
            'https://developers.google.com/speed/docs/insights/v5/get-started', ['google_pagespeed_key']],
        'razorpay-live' => ['Razorpay · Live', 'razorpay-settings',
            'Select live mode in Razorpay. Copy the pair from Account & Settings → API Keys. Use the secret configured for the live webhook.',
            'https://razorpay.com/docs/payments/dashboard/account-settings/', ['razorpay_live_key_id','razorpay_live_key_secret','therapy_webhook_live']],
        'razorpay-test' => ['Razorpay · Test', 'razorpay-settings',
            'Select test mode in Razorpay. Copy the test pair from Account & Settings → API Keys. Use the secret configured for the test webhook.',
            'https://razorpay.com/docs/payments/dashboard/account-settings/', ['razorpay_test_key_id','razorpay_test_key_secret','therapy_webhook_test']],
        'stripe' => ['Stripe', 'stripe-settings',
            'Open the API keys page in the appropriate Stripe environment. Copy the secret key, keeping the publishable key separate.',
            'https://dashboard.stripe.com/apikeys', ['stripe_secret_key']],
        'turn' => ['WebRTC · TURN', 'turn-settings',
            'Request a credential for the username on your TURN server. Check the server and username in Integrations. The example shows coturn configuration.',
            'https://github.com/coturn/coturn/blob/master/examples/etc/turnserver.conf', ['turn_credential']],
    ];

    public static function cards(SecretService $service, array $model): array {
        $storageRevision = null;
        try {
            $settings = $service->all(true, $storageRevision);
        } catch (\Throwable) {
            return [];
        }
        $labels = SecretService::FORM_CREDENTIALS + [
            'cashfree_live_app_id'=>'Live App ID', 'cashfree_live_secret_key'=>'Live secret key',
            'cashfree_test_app_id'=>'Sandbox App ID', 'cashfree_test_secret_key'=>'Sandbox secret key',
            'google_reporting_key'=>'Service account JSON key',
        ];
        $cards = [];
        foreach (self::PROVIDERS as $id => [$title,$section,$help,$url,$names]) {
            $cashfree = $section === 'cashfree';
            $available = !$cashfree || empty($settings['cashfree_unavailable']);
            if ($id==='ai') {
                $host = strtolower((string)parse_url($model['endpoint'] ?? '', PHP_URL_HOST));
                $url = match ($host) {
                    'generativelanguage.googleapis.com'=>'https://aistudio.google.com/apikey',
                    'api.openai.com'=>'https://platform.openai.com/api-keys',
                    'api.anthropic.com'=>'https://platform.claude.com/docs/en/manage-claude/api-keys',
                    default=>'',
                };
                $help = $host ? "Create a key for the configured provider ($host). Check the model and run the diagnostic in Integrations." :
                    'Choose a valid model endpoint in Integrations first.';
                $available = $host !== '';
            }
            $fields = [];
            foreach ($names as $name) {
                $saved = $name === 'ai_api_key' ? !empty($model['configured']) : trim((string)($settings[$name] ?? '')) !== '';
                $fields[$name] = ['label'=>$labels[$name],'saved'=>$saved];
            }
            $cards[$id] = compact('title','section','help','url','available','fields') + [
                'revision'=>$cashfree ? ($settings['cashfree_revision'] ?? '') : $storageRevision,
            ];
            if ($cashfree && $available) {
                $cards[$id]['mode'] = $settings['cashfree_mode'] ?? 'test';
                $cards[$id]['origin'] = $settings['cashfree_test_origin'] ?? '';
            }
        }
        return $cards;
    }

    public static function save(string $id, array $input, SecretService $service): string {
        $provider = self::PROVIDERS[$id] ?? null;
        $fields = $input['setup_fields'] ?? null;
        $revision = $input['setup_revision'] ?? null;
        if (!$provider || $provider[1] === 'cashfree' || !is_array($fields) || !is_string($revision) ||
            array_diff(array_keys($fields), $provider[4])) {
            throw new \InvalidArgumentException('Choose a valid integration and try again.');
        }
        $changes = [];
        foreach ($fields as $name=>$value) {
            if (!is_string($value) || strlen($value)>($name==='google_reporting_key' ? 16384 : 1024) ||
                preg_match('/[\x00-\x1F\x7F]/', $value) && $name!=='google_reporting_key') {
                throw new \InvalidArgumentException('Check the credential format and try again.');
            }
            if (trim($value) !== '') $changes[$name] = $value;
        }
        if (!$changes) throw new \InvalidArgumentException('Enter a credential before saving.');
        $changes = SecretService::integrationChanges(GoogleSiteKitClient::settings($changes));
        $service->save($changes, $revision);
        return $provider[1];
    }
}
