'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {mkdtempSync,rmSync} = require('node:fs');
const {tmpdir} = require('node:os');
const path = require('node:path');

// Synthetic, isolated PHP requests. No provider can be reached.
function run(body) {
    const dir = mkdtempSync(path.join(tmpdir(),'booking-otp-'));
    try {
        const output = execFileSync('php',['-d','disable_functions=curl_exec,mail,fsockopen,stream_socket_client','-r',String.raw`
namespace App\Services {
    function curl_init($url) { return (object)['url'=>$url]; }
    function curl_setopt_array($ch,$args) { $ch->args=$args; }
    function curl_getinfo($ch,$flag) { return $GLOBALS['http'] ?? 200; }
    function curl_exec($ch) {
        global $keys,$result,$calls;
        parse_str($ch->args[CURLOPT_POSTFIELDS],$fields);
        if ($ch->args[CURLOPT_USERPWD] !== $keys['twilio_key_sid'].':'.$keys['twilio_key_secret']) throw new \Exception('API credentials');
        $calls[]=[$ch->url,$fields];
        return json_encode($result);
    }
}
namespace {
    use App\Services\{BookingVerificationService as Verify, BookingSchedule, SecretService, AppointmentService, ConsultationFeeService};
    function storage_path($name) { return getenv('OTP_TMP').'/'.$name; }
    foreach (['BookingSchedule','ConsultationFeeService','RateLimiter','SecretService','BookingVerificationService','AppointmentService'] as $name) require 'app/Services/'.$name.'.php';
    function check(bool $valid): void { if (!$valid) throw new Exception('Unexpected result'); }
    function rejects(callable $run): void {
        try { $run(); } catch (DomainException|InvalidArgumentException $e) { return; }
        throw new Exception('Expected rejection');
    }
    $_SESSION=[];
    $calls=[];
    $keys=['twilio_service_sid'=>'VA'.str_repeat('1',32),'twilio_key_sid'=>'SK'.str_repeat('2',32),'twilio_key_secret'=>str_repeat('a',32)];
    $hold=['booking_owner'=>'fixture','id'=>'held','status'=>'held','expires'=>time()+600];
    $input=['email'=>'visitor@example.test','phone'=>'9876543210','otp'=>'123456'];
    $result=['status'=>'pending','channel'=>'whatsapp','sid'=>'VE'.str_repeat('a',32),'to'=>'+919876543210','service_sid'=>$keys['twilio_service_sid']];
    $service=new Verify($keys);
    ${body}
    echo 'passed';
}`],{env:{PATH:process.env.PATH,OTP_TMP:dir},encoding:'utf8'});
        assert.equal(output,'passed');
    } finally { rmSync(dir,{recursive:true,force:true}); }
}

test('booking verifies the returned SID, contact and channel in the original session only',()=>run(String.raw`
    $service->send($hold,'whatsapp',$input);
    check($calls[0]===['https://verify.twilio.com/v2/Services/'.$keys['twilio_service_sid'].'/Verifications',['To'=>$result['to'],'Channel'=>'whatsapp']]);
    rejects(fn()=>$service->send($hold,'whatsapp',$input));
    rejects(fn()=>$service->verify($hold,'sms',$input));
    foreach (['id'=>'another','booking_owner'=>'different','status'=>'cancelled','expires'=>time()-1] as $key=>$value) {
        rejects(fn()=>$service->verify([$key=>$value]+$hold,'whatsapp',$input));
    }
    foreach (['email'=>'other@example.test','phone'=>'8888888888'] as $key=>$value) {
        rejects(fn()=>$service->verify($hold,'whatsapp',[$key=>$value]+$input));
    }
    $saved=$_SESSION;
    $_SESSION=[];
    rejects(fn()=>$service->verify($hold,'whatsapp',$input));
    $_SESSION=$saved;
    check(count($calls)===1);
    rejects(fn()=>$service->verify($hold,'whatsapp',$input));
    $result['status']='approved';
    $sid=$result['sid'];
    $result['sid']='VE'.str_repeat('2',32);
    rejects(fn()=>$service->verify($hold,'whatsapp',$input));
    $result['sid']=$sid;
    $service->verify($hold,'whatsapp',$input);
    check(end($calls)===['https://verify.twilio.com/v2/Services/'.$keys['twilio_service_sid'].'/VerificationCheck',['VerificationSid'=>$sid,'Code'=>'123456']]);
    check(!str_contains(json_encode($_SESSION),'123456'));
    $service->verify($hold,'whatsapp',$input);
    check(count($calls)===4);
`));

test('booking codes fail closed on provider and configuration errors, expire and enforce attempt limits',()=>run(String.raw`
    $result['channel']='sms';
    rejects(fn()=>(new Verify([]))->send($hold,'sms',$input));
    check(!$calls);
    $http=503;
    rejects(fn()=>$service->send($hold,'sms',$input));
    check(empty($_SESSION['booking_challenge']));
    $http=201;
    $service->send($hold,'sms',$input);
    $saved=$_SESSION;
    $_SESSION['booking_challenge']['expires']=time()-1;
    rejects(fn()=>$service->verify($hold,'sms',$input));
    $_SESSION=$saved;
    for ($i=0;$i<5;$i++) rejects(fn()=>$service->verify($hold,'sms',$input));
    $result['status']='approved';
    rejects(fn()=>$service->verify($hold,'sms',$input));
    check(count($calls)===7);
    $schedule=BookingSchedule::fromSettings([]);
    check($schedule['verification']==='none');
    rejects(fn()=>BookingSchedule::normalize(['verification'=>'invalid']+$schedule));
    foreach (array_keys($keys) as $key) check(SecretService::integrationChanges([$key=>''])===[]);
    check(SecretService::integrationChanges($keys)===$keys);
    rejects(fn()=>SecretService::integrationChanges(['twilio_service_sid'=>'invalid']));
`));

test('the booking transition does not accept unverified details on an OTP schedule',()=>run(String.raw`
    $now=strtotime('2030-01-07 00:00:00 UTC');
    $schedule=BookingSchedule::normalize(['verification'=>'sms','enabled'=>true]+BookingSchedule::fromSettings([]));
    $fee=ConsultationFeeService::normalize(['title'=>'Visit','amount'=>'500','min_minutes'=>30,'max_minutes'=>30,'currency'=>'INR','status'=>'published'],'visit');
    $settings=['booking_schedule'=>$schedule,'consultation_fees'=>[$fee]];
    $base=['id'=>'one','owner'=>'sample'];
    $held=AppointmentService::transition($settings,[],'hold',$base+['service_id'=>'visit','date'=>'2030-01-07','time'=>'09:00','revision'=>AppointmentService::revision($fee,$schedule)],$now);
    $data=$base+['details'=>$input+['name'=>'Sample','consent'=>'1','visit_mode'=>'clinic','verification_channel'=>'sms']];
    rejects(fn()=>AppointmentService::transition($settings,[$held],'confirm',$data,$now));
    $saved=AppointmentService::transition($settings,[$held],'confirm',$data+['verification_channel'=>'sms'],$now);
    check($saved['status']==='confirmed' && !isset($saved['otp']) && $saved['verification_channel']==='sms');
`));
