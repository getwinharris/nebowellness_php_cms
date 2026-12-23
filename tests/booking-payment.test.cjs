'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');

const setup = String.raw`
namespace App\Integrations\Cashfree {
    // No external requests. Exercise production JSON serialization and response parsing.
    function curl_init($url) { return (object)['url'=>$url,'payload'=>null]; }
    function curl_setopt($handle,$option,$value) {
        if ($option===CURLOPT_POSTFIELDS) $handle->payload=json_decode($value,true,flags:JSON_THROW_ON_ERROR);
    }
    function curl_setopt_array($handle,$options) { $handle->headers=$options[CURLOPT_HTTPHEADER]; }
    function curl_getinfo($handle,$option) { return 200; }
    function curl_exec($handle) {
        global $calls,$order,$capture;
        $key='';
        foreach ($handle->headers as $header) {
            if (str_starts_with($header,'x-idempotency-key: ')) $key=substr($header,strlen('x-idempotency-key: '));
        }
        $calls[]=[$handle->url,$handle->payload,$key];
        if ($handle->payload) $order=$handle->payload+['order_status'=>'ACTIVE','payment_session_id'=>'synthetic-session'];
        return json_encode(str_ends_with($handle->url,'/payments') ? [$capture] : $order);
    }
}
namespace {
use App\Services\{AppointmentService as Booking, BookingSchedule, ConsultationFeeService};
use App\Integrations\Cashfree\CashfreeClient;
require 'app/bootstrap.php';
function rejects(callable $check): void {
    try { $check(); } catch (DomainException|RuntimeException $e) { return; }
    throw new Exception('An invalid payment was accepted.');
}
$now = strtotime('2030-01-07 07:00:00');
$settings = ['booking_schedule'=>array_replace(BookingSchedule::fromSettings([]),['enabled'=>true])];
$settings['consultation_fees'][] = ConsultationFeeService::normalize([
    'title'=>'Initial','amount'=>'1000','currency'=>'INR','status'=>'published',
    'min_minutes'=>75,'max_minutes'=>75,'payment_enabled'=>true,
], 'initial');
$id = str_repeat('e',24);
$owner = str_repeat('a',48);
$details = ['name'=>'Sample','email'=>'sample@example.test','phone'=>'9876543210','consent'=>'1',
    'visit_mode'=>'clinic','amount'=>1,'payment_mode'=>'live','status'=>'confirmed'];
function hold(array $settings): array {
    global $id,$owner,$now;
    $fee = Booking::fee($settings,'initial');
    $revision = Booking::revision($fee,BookingSchedule::fromSettings($settings));
    return Booking::transition($settings,[],'hold',compact('id','owner','revision') +
        ['date'=>'2030-01-07','time'=>'09:00','service_id'=>'initial'],$now);
}
$held = hold($settings);
$data = compact('id','owner','details');
$row = Booking::transition($settings,[$held],'confirm',$data+['payment_mode'=>'test'],$now);
$session = Booking::cashfreeSession($row);
`;
function run(body) {
    return JSON.parse(execFileSync('php',['-r',setup+body+'}'],{encoding:'utf8'}));
}

test('server-priced booking binds environment, starts pending and leaves offline bookings independent',()=>{
    const result=run(String.raw`
        rejects(fn()=>Booking::transition($settings,[$held],'confirm',$data,$now));
        rejects(fn()=>CashfreeClient::checkoutMode($session,'live'));
        rejects(fn()=>Booking::transition($settings,[$row],'attach_order',
            ['id'=>$id,'owner'=>'stranger','order_id'=>$session['order_id']],$now));
        $settings['consultation_fees'][0]['payment_enabled']=false;
        $offline=Booking::transition($settings,[hold($settings)],'confirm',$data,$now);
        rejects(fn()=>Booking::cashfreeSession($offline));
        echo json_encode([$row['status'],$session['payment_mode'],$session['fee_paise'],$offline['status']]);
    `);
    assert.deepEqual(result,['payment_pending','test',100000,'confirmed']);
});

test('Cashfree order creation, retry, signed delivery and capture stay scoped to the held appointment',()=>{
    const result=run(String.raw`
        $calls=[];
        $order=[];
        $capture=[];
        $gateway=new CashfreeClient('test','app','fixture');
        $stamp=(string)(time()*1000);
        $raw='{"type":"PAYMENT_SUCCESS_WEBHOOK"}';
        $signature=base64_encode(hash_hmac('sha256',$stamp.$raw,'fixture',true));
        if (!$gateway->authentic($raw,$stamp,$signature) || $gateway->authentic($raw.' ',$stamp,$signature)) throw new Exception('Signature failure');
        $new=$session;
        unset($new['order_id']);
        $checkout=$gateway->checkout($new,$row['phone'],'https://clinic.test');
        $row=Booking::transition($settings,[$row],'attach_order',compact('owner','id')+['order_id'=>$checkout['id']],$now);
        if (empty($row['payment']['created'])) throw new Exception('Order not linked');
        $gateway->checkout($session,'','https://clinic.test');
        rejects(fn()=>$gateway->verifiedPayment($session));
        $order['order_status']='PAID';
        $capture=['order_id'=>$session['order_id'],'cf_payment_id'=>123,'payment_currency'=>'INR',
            'payment_status'=>'SUCCESS','payment_amount'=>1000,'is_captured'=>false];
        rejects(fn()=>$gateway->verifiedPayment($session));
        $capture['is_captured']=true;
        rejects(fn()=>$gateway->verifiedPayment($session,'124'));
        $payment=$gateway->verifiedPayment($session,'123');
        foreach (['amount'=>10,'currency'=>'USD','status'=>'pending','mode'=>'live','id'=>'','order_id'=>'other','provider'=>'other'] as $k=>$v) {
            rejects(fn()=>Booking::transition($settings,[$row],'capture',
                ['id'=>$id,'payment'=>array_replace($payment,[$k=>$v])],$now));
        }
        $data=compact('id','payment');
        $paid=Booking::transition($settings,[$row],'capture',$data,$now);
        $again=Booking::transition($settings,[$paid],'capture',$data,$row['expires']+1);
        $late=Booking::transition($settings,[$row],'capture',$data,$row['expires']);
        $data['payment']['id']='124';
        rejects(fn()=>Booking::transition($settings,[$paid],'capture',$data,$now));
        echo json_encode([$calls[0],$calls[1],$paid['status'],$again===$paid,$late['status'],
            Booking::busy([$late],$now),$row['expires']]);
    `);
    const [[url,order,key],[retry,body],status,same,late,busy,expiry]=result;
    assert.equal(url,'https://sandbox.cashfree.com/pg/orders');
    assert.match(key,/^[a-f0-9-]{36}$/);
    assert.equal(order.order_amount,1000);
    assert.equal(Date.parse(order.order_expiry_time),expiry*1000);
    assert.equal(order.order_meta.return_url,'https://clinic.test/book/return/'+'e'.repeat(24));
    assert.equal(order.order_meta.notify_url,'https://clinic.test/payment/booking/cashfree/webhook/test/'+'e'.repeat(24));
    assert.equal(retry,url+'/'+order.order_id);
    assert.equal(body,null);
    assert.deepEqual([status,same,late,busy],['confirmed',true,'payment_review',[]]);
});

test('a hold expires, cannot be transferred and cannot confirm stale or conflicting terms',()=>{
    const result=run(String.raw`
        $settings['consultation_fees'][0]['payment_enabled']=false;
        $held=hold($settings);
        $conflict=['id'=>str_repeat('b',24),'owner'=>'other','revision'=>$held['booking_revision'],
            'service_id'=>'initial','date'=>'2030-01-07','time'=>'09:30'];
        rejects(fn()=>Booking::transition($settings,[$held],'hold',$conflict,$now));
        rejects(fn()=>Booking::transition($settings,[$held],'confirm',$data,$held['expires']));
        rejects(fn()=>Booking::transition($settings,[$held],'confirm',['owner'=>'other']+$data,$now));
        $second=Booking::transition($settings,[$held],'hold',$conflict,$held['expires']);
        $stale=$settings;
        $stale['consultation_fees'][0]['amount_minor']+=5000;
        rejects(fn()=>Booking::transition($stale,[$held],'confirm',$data,$now));
        $stale=$settings;
        $stale['booking_schedule']['enabled']=false;
        rejects(fn()=>Booking::transition($stale,[$held],'confirm',$data,$now));
        $confirmed=Booking::transition($settings,[$held],'confirm',$data,$now);
        $replay=Booking::transition($settings,[$confirmed],'confirm',$data,$now+60);
        rejects(fn()=>Booking::transition($settings,[$confirmed],'intake',$data+['email'=>'another@example.test','intake'=>[]],$now+30));
        echo json_encode([$second['status'],$confirmed===$replay,$confirmed['status']]);
    `);
    assert.deepEqual(result,['held',true,'confirmed']);
});
