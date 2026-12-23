<?php
declare(strict_types=1);
namespace App\Services;

/** One active challenge per browser. No code or provider SID belongs in appointments. */
final class BookingVerificationService
{
    public function __construct(private ?array $credentials = null) {}

    private static function contact(array $hold, string $channel, array $input): array
    {
        if ($hold['status'] !== 'held' || $hold['expires'] <= time() || !in_array($channel,['email','sms','whatsapp'],true)) {
            throw new \DomainException('This reservation cannot receive a code. Please check your booking.');
        }
        $email = strtolower(trim($input['email'] ?? ''));
        $phone = preg_replace('/[ ()-]/','',$input['phone'] ?? '');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254) throw new \InvalidArgumentException('Enter a valid email address.');
        if (!preg_match('/^\+?[0-9]{10,15}$/D',$phone)) throw new \InvalidArgumentException('Enter a valid mobile number.');
        if ($channel !== 'email') {
            if (preg_match('/^(?:91)?([6-9]\d{9})$/D',$phone,$match)) $phone = '+91'.$match[1];
            if (!preg_match('/^\+[1-9]\d{9,14}$/D',$phone)) throw new \InvalidArgumentException('Include the country code, for example +91 for India.');
        }
        $binding = hash('sha256',implode("\0",['booking',$hold['id'],$hold['booking_owner'],$channel,$email,$phone]));
        return [$binding, $channel === 'email' ? $email : $phone];
    }

    public function send(array $hold, string $channel, array $input): void
    {
        [$binding,$to] = self::contact($hold,$channel,$input);
        if (($_SESSION['booking_challenge']['sent'] ?? 0) + 60 > time()) throw new \DomainException('Wait one minute before requesting another code.');
        if (!(new RateLimiter())->consume('booking-destination:'.hash('sha256',$to),4,600)) {
            throw new \DomainException('Too many codes requested. Please try again later.');
        }
        $challenge = ['binding'=>$binding,'attempts'=>0,'sent'=>time(),'expires'=>min($hold['expires'],time()+600)];
        if ($channel==='email') {
            try {
                (new EmailOtpService())->send('booking:'.$binding,$to);
            } catch (\Throwable) {
                throw new \DomainException('We could not send the email code. Try again or contact the clinic.');
            }
        } else {
            $result = $this->request('Verifications',['To'=>$to,'Channel'=>$channel]);
            if (($result['status'] ?? '') !== 'pending' || ($result['to'] ?? '') !== $to || ($result['channel'] ?? '') !== $channel
                || !preg_match('/^VE[0-9a-fA-F]{32}$/D',$result['sid'] ?? '')) {
                throw new \DomainException('We could not send a verification code. Try again or contact the clinic.');
            }
            $challenge['sid'] = $result['sid'];
        }
        $_SESSION['booking_challenge'] = $challenge;
    }

    public function verify(array $hold, string $channel, array $input): void
    {
        [$binding,$to] = self::contact($hold,$channel,$input);
        $record = $_SESSION['booking_challenge'] ?? [];
        if (($record['binding'] ?? '') !== $binding || $record['expires'] <= time()) {
            throw new \DomainException('Request a new code for these contact details.');
        }
        // Permit a retry for the same hold if persistence failed after provider approval.
        if (!empty($record['approved'])) return;
        if ($record['attempts'] >= 5) throw new \DomainException('Too many attempts. Request a new code.');
        $_SESSION['booking_challenge']['attempts']++;
        $code = trim($input['otp'] ?? '');
        $verified = false;
        if (preg_match('/^[0-9]{6}$/D',$code)) {
            if ($channel==='email') {
                $email = new EmailOtpService();
                $verified = $email->verify('booking:'.$binding,$to,$code);
                if ($verified) $email->consume('booking:'.$binding,$to);
            } else {
                $result = $this->request('VerificationCheck',['VerificationSid'=>$record['sid'],'Code'=>$code]);
                $verified = ($result['sid'] ?? '') === $record['sid'] && ($result['status'] ?? '') === 'approved'
                    && ($result['to'] ?? '') === $to && ($result['channel'] ?? '') === $channel;
            }
        }
        if (!$verified) throw new \DomainException('Check the six-digit code or request a new one.');
        $_SESSION['booking_challenge']['approved'] = true;
    }

    // https://www.twilio.com/docs/verify/api/verification
    // https://www.twilio.com/docs/verify/api/verification-check
    private function request(string $endpoint, array $fields): array
    {
        $keys = $this->credentials ?? (new SecretService())->all();
        $service = $keys['twilio_service_sid'] ?? '';
        $error = new \DomainException('Mobile verification is unavailable. Try again or contact the clinic.');
        if (!preg_match('/^VA[0-9a-fA-F]{32}$/D',$service) || empty($keys['twilio_key_sid']) || empty($keys['twilio_key_secret'])) throw $error;
        $curl = curl_init('https://verify.twilio.com/v2/Services/'.$service.'/'.$endpoint);
        curl_setopt_array($curl,[
            CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($fields),
            CURLOPT_USERPWD=>$keys['twilio_key_sid'].':'.$keys['twilio_key_secret'],
            CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>8, CURLOPT_FOLLOWLOCATION=>false,
        ]);
        $raw = curl_exec($curl);
        $status = curl_getinfo($curl,CURLINFO_HTTP_CODE);
        if ($status===404 && $endpoint==='VerificationCheck') throw new \DomainException('Request a new code. The previous one is no longer available.');
        if ($status===429) throw new \DomainException('Too many attempts. Please wait before trying again.');
        $result = is_string($raw) ? json_decode($raw,true) : null;
        if (!in_array($status,[200,201],true) || !is_array($result) || ($result['service_sid'] ?? '') !== $service) throw $error;
        return $result;
    }
}
