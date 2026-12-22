<?php
use App\Integrations\Cashfree\CashfreeClient;
use App\Services\TherapySessionService;

$tests['Cashfree provider mode, webhook signature and non-customer probe are isolated'] = function (): void {
    routeExists('/payment/therapy/cashfree/webhook/{mode}');
    routeExists('/account/therapy/{id}/cashfree-return');
    routeExists('/account/therapy/{id}/receipt');
    foreach (['live'=>'test','test'=>'live'] as $mode=>$other) {
        assertSame($mode, CashfreeClient::checkoutMode(['payment_status'=>'offered'], $mode), 'A new order uses the active environment');
        foreach (['ordering','pending'] as $state) {
            $request = ['payment_status'=>$state, 'payment_mode'=>$mode];
            assertSame($mode, CashfreeClient::checkoutMode($request, $mode), 'Resume in the same payment environment');
            try { CashfreeClient::checkoutMode($request, $other); assertTrue(false, 'Do not launch checkout after changing environment'); }
            catch (DomainException) {}
            try { CashfreeClient::checkoutMode(['payment_status'=>$state], $mode); assertTrue(false, 'Missing order environment'); }
            catch (DomainException) {}
        }
    }
    $test = 'https://staging.example.org';
    assertSame($test, CashfreeClient::siteOrigin($test.'/', 'test', $test), 'Explicit sandbox origin');
    assertSame($test, CashfreeClient::siteOrigin($test, 'live', ''), 'Independent HTTPS production site');
    foreach ([[$test,'test',''], [$test,'live',$test], ['https://www.nebowellness.com','test','https://www.nebowellness.com'],
        ['https://localhost','live',''], ['https://user@shop.test','test',''], ['http://site.test','test','']] as $case) {
        try { CashfreeClient::siteOrigin(...$case); assertTrue(false, 'Unsafe origin'); } catch (DomainException) {}
    }
    $raw = '{"type":"PAYMENT_SUCCESS_WEBHOOK","data":{"amount":12.00}}';
    $stamp = (string)(time()*1000);
    $sign = static fn($ts)=>base64_encode(hash_hmac('sha256', $ts.$raw, 'synthetic', true));
    $client = new CashfreeClient('test','fixture','synthetic');
    assertTrue($client->authentic($raw, $stamp, $sign($stamp)), 'Unmodified raw bytes verify');
    assertTrue(!$client->authentic($raw.' ', $stamp, $sign($stamp)), 'Modified body');
    assertTrue(!$client->authentic($raw, $stamp, 'invalid'), 'Wrong signature');
    $expired = (string)((time()-350)*1000);
    assertTrue(!$client->authentic($raw, $expired, $sign($expired)), 'Stale notification');
    foreach ([[404,'order_not_found','reachable'],[404,'other','inconclusive'],[401,'','unauthorized'],[500,'','inconclusive'],[200,'','inconclusive']] as [$http,$code,$expected]) {
        $client = new CashfreeClient('test','fixture','synthetic', static function($url,$body) use ($http,$code) {
            if ($body !== null || !preg_match('~^https://sandbox\.cashfree\.com/pg/orders/probe_[0-9a-f]{32}/payments/12345678$~D',$url)) return [500,[]];
            return [$http, ['code'=>$code]];
        });
        assertSame($expected, $client->probe(), 'Probe distinguishes documented 404, authentication and transport failures');
    }
};

$tests['Cashfree programme fee, idempotent order recovery and provider settlement'] = function (): void {
    $now = 1700000000;
    $available = static fn()=>true;
    $refuse = static function(callable $operation): void {
        try { $operation(); } catch (DomainException | RuntimeException) { return; }
        assertTrue(false, 'Expected payment rejection');
    };
    $base = TherapySessionService::fromIntake(['id'=>'request','campaign_slug'=>'sample','customer_id'=>'user']);
    $approval = ['revision'=>'0','start'=>'2030-01-01T15:00','duration'=>'60','assignee_id'=>'clinic','assigned_to'=>'Team',
        'status'=>'approved','timezone'=>'UTC','fee'=>'12.05','fee_description'=>'Session'];
    $triage = static fn($request, $input, $price)=>TherapySessionService::update($request,'triage',$input,$available,$now,$price);
    $refuse(fn()=> $triage($base,$approval,0));
    $refuse(fn()=> $triage($base,['fee'=>'0']+$approval,1205));
    $refuse(fn()=> $triage($base,['fee'=>'12.06']+$approval,1205));
    $refuse(fn()=> $triage(['user_id'=>'']+$base,$approval,1205));
    assertSame('none',$triage(['user_id'=>'']+$base,['fee'=>'0']+$approval,0)['payment_status'],'No purchase required for ordinary guest requests');
    $approved = $triage($base,$approval,1205);
    $edit = ['revision'=>(string)$approved['revision'],'note'=>'Follow up'] + $approval;
    assertSame(1205, TherapySessionService::triageFee($approved, 0), 'An unavailable checkout must still display the original offer');
    $updated = $triage($approved, $edit, 0);
    assertSame('offered', $updated['payment_status'], 'Saving an unrelated note preserves the approved offer');
    assertSame(1205, $updated['fee_paise'], 'An unavailable programme never silently waives the fee');
    $refuse(fn()=> $triage($approved, ['fee'=>'0']+$edit, 0));
    $refuse(fn()=> $triage($approved, ['status'=>'confirmed','fee'=>'0']+$edit, 0));
    $refuse(fn()=> $triage($approved, ['status'=>'confirmed']+$edit, 0));
    $start = static fn($fee,$owner='user')=>TherapySessionService::update($approved,'start_order',['mode'=>'test','user_id'=>$owner],$available,$now,$fee);
    $refuse(fn()=> $start(1205,'different'));
    $refuse(fn()=> $start(0));
    $refuse(fn()=> $start(1206));
    $ordering = $start(1205);
    $history = [];
    $record = [];
    $payments = [];
    $transport = static function($url,$payload,$uuid) use (&$history,&$record,&$payments) {
        $history[] = [$url,$payload,$uuid];
        if ($payload !== null) {
            if ($record !== []) return [409,[]];
            $record = $payload + ['payment_session_id'=>'session_fixture','order_status'=>'ACTIVE'];
            return [200,$record];
        }
        return [200,str_ends_with($url,'/payments') ? $payments : $record];
    };
    $client = new CashfreeClient('test','fixture','synthetic',$transport);
    $refuse(fn()=> $client->checkout($ordering,'','https://site.test'));
    $order = $client->checkout($ordering,'+91 9876543210','https://site.test');
    assertSame($order, $client->checkout($ordering,'9876543210','https://site.test'), 'Recover duplicate order');
    assertSame($history[0],$history[1],'Retry uses stable idempotency key and same payload');
    assertSame(12.05,$record['order_amount'],'Cashfree receives rupees');
    assertSame('https://sandbox.cashfree.com/pg/orders',$history[0][0],'Sandbox host');
    assertSame(['customer_id','customer_phone'],array_keys($record['customer_details']),'No notes, names or programme details');
    assertSame('https://site.test/payment/therapy/cashfree/webhook/test',$record['order_meta']['notify_url'],'Sandbox notification target');
    $pending = TherapySessionService::update($ordering,'attach_order',['order'=>$order],$available,$now);
    $refuse(fn()=> $client->verifiedPayment($pending));
    $record['order_status'] = 'PAID';
    $success = ['payment_status'=>'SUCCESS','is_captured'=>true,'order_id'=>$order['id'],'payment_currency'=>'INR',
        'payment_amount'=>'12.05','cf_payment_id'=>123456];
    $payments = [$success];
    foreach (['order_amount'=>12.01,'order_id'=>'different','order_currency'=>'USD','customer_details'=>['customer_id'=>'wrong']] as $key=>$value) {
        $saved = $record[$key]; $record[$key] = $value;
        $refuse(fn()=> $client->verifiedPayment($pending));
        $record[$key] = $saved;
    }
    foreach (['payment_amount'=>'12.055','payment_currency'=>'USD','payment_status'=>'FAILED','is_captured'=>false,'order_id'=>'other','cf_payment_id'=>'abc'] as $key=>$value) {
        $payments = [[$key=>$value]+$success];
        $refuse(fn()=> $client->verifiedPayment($pending));
    }
    $payments = [$success,$success];
    $refuse(fn()=> $client->verifiedPayment($pending));
    $payments = [['payment_status'=>'FAILED'],$success];
    $refuse(fn()=> $client->verifiedPayment($pending,'other'));
    $payment = $client->verifiedPayment($pending,'123456');
    $capture = static fn($session,$proof)=>TherapySessionService::update($session,'capture',['payment'=>$proof],$available,$now);
    $refuse(fn()=> $capture($pending,['mode'=>'live']+$payment));
    $refuse(fn()=> $capture($pending,['provider'=>'razorpay']+$payment));
    $paid = $capture($pending,$payment);
    assertSame('confirmed',$paid['status'],'Verified available session');
    $receipt = ['provider'=>'Cashfree','test'=>true,'fee_paise'=>1205,'reference_suffix'=>'3456'];
    assertSame($receipt, TherapySessionService::paymentReceipt($paid), 'Only the exact amount, provider, environment and masked reference are printable');
    foreach ([$approved,$ordering,$pending] as $row) {
        assertSame(null, TherapySessionService::paymentReceipt($row), 'A payment attempt does not create a receipt');
    }
    foreach (['fee_paise'=>'1205','payment_mode'=>'','payment_provider'=>'other','order_id'=>'different','payment_id'=>'bad','user_id'=>'other'] as $field=>$value) {
        assertSame(null, TherapySessionService::paymentReceipt([$field=>$value]+$paid), 'Malformed or mismatched capture record');
    }
    $waiting = TherapySessionService::update($pending,'capture',['payment'=>$payment],static fn()=>false,$now);
    assertSame('approved', $waiting['status'], 'A lost time stays unconfirmed');
    assertSame($receipt, TherapySessionService::paymentReceipt($waiting), 'A captured fee is acknowledged even if the time is unavailable');
    assertSame($receipt, TherapySessionService::paymentReceipt($capture(['status'=>'cancelled']+$pending,$payment)), 'Late capture has an acknowledgement');
    $legacy = ['payment_mode'=>'live','order_id'=>'order_original','payment_id'=>'pay_original6789']+$paid;
    unset($legacy['payment_provider']);
    assertSame(['provider'=>'Razorpay','test'=>false,'fee_paise'=>1205,'reference_suffix'=>'6789'], TherapySessionService::paymentReceipt($legacy), 'Preserve captured legacy service payments');
    assertSame($paid,$capture($paid,$payment),'Browser and webhook delivery are idempotent');
    $refuse(fn()=> $capture($paid,['id'=>'123457']+$payment));
    assertSame('cancelled',$capture(['status'=>'cancelled']+$pending,$payment)['status'],'Late capture never reopens a cancellation');
};

$tests['Cashfree owner settings isolate environments, require consent and detect changes'] = function (): void {
    $class = App\Services\CashfreeSettings::class;
    $live = ['cashfree_live_app_id'=>'fixture_app','cashfree_live_secret_key'=>'synthetic_prod_secret'];
    $saved = $class::changes(['cashfree_mode'=>'test'] + $live, []);
    assertSame('test', $saved['cashfree_mode'], 'Storing a live pair must not activate it');
    foreach ([
        ['cashfree_mode'=>'live']+$live,
        ['cashfree_mode'=>'test','cashfree_live_app_id'=>'only_one'],
        ['cashfree_mode'=>'test','cashfree_test_app_id'=>'fixture_app','cashfree_test_secret_key'=>'synthetic_prod_secret'],
        ['cashfree_mode'=>'test','cashfree_test_origin'=>'https://merchant.test/path'],
        ['cashfree_mode'=>'live','confirm_live'=>'1'],
    ] as $input) {
        try { $class::changes($input, []); assertTrue(false, 'Unsafe settings accepted'); } catch (InvalidArgumentException) {}
    }
    assertSame('live',$class::changes(['cashfree_mode'=>'live','confirm_live'=>'1'],$saved)['cashfree_mode'],'Explicit activation');
    $dir = sys_get_temp_dir().'/bapxcms-cf-'.bin2hex(random_bytes(10));
    putenv('BAPX_CASHFREE_FIXTURE_DIR='.$dir);
    try {
        $sealed = $class::seal($saved);
        assertSame($saved,$class::unseal($sealed),'Authenticated credential round trip');
        assertTrue(str_starts_with($sealed,'gcm1.'), 'Versioned OpenSSL envelope');
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(24);
            $prior = base64_encode($nonce.sodium_crypto_secretbox(json_encode($saved),$nonce,file_get_contents($dir.'/settings.key')));
            assertSame($saved,$class::unseal($prior),'Existing Sodium envelope survives hosting change');
        }
        $bytes = base64_decode(substr($sealed,5));
        $bytes[0] = chr(ord($bytes[0]) ^ 1);
        try { $class::unseal('gcm1.'.base64_encode($bytes)); assertTrue(false,'Modified envelope accepted'); } catch (RuntimeException $e) {
            assertSame('Payment settings unavailable.',$e->getMessage(),'Modified envelope rejected');
        }
        unlink($dir.'/settings.key');
        try { $class::unseal($sealed); assertTrue(false,'Missing key accepted'); } catch (RuntimeException $e) {
            assertSame('Private payment key unavailable.',$e->getMessage(),'No key regeneration on read');
        }
    } finally {
        putenv('BAPX_CASHFREE_FIXTURE_DIR');
        if (is_file($dir.'/settings.key')) unlink($dir.'/settings.key');
        if (is_dir($dir)) rmdir($dir);
    }
};
