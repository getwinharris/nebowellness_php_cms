<?php
declare(strict_types=1);
namespace App\Services;

/** A single public contact source. Numbers are maintained by the owner. */
final class ClinicContactService {
    public function __construct(private SettingsService $settings = new SettingsService()) {}
    public static function normalize(mixed $input): array {
        if (!is_string($input)) throw new \InvalidArgumentException('Enter one international number per line.');
        $numbers=[];
        foreach (preg_split('/[\r\n,]+/',$input) ?: [] as $part) {
            $part=trim($part);
            if ($part==='') continue;
            $number=preg_replace('/[\s()-]+/','',$part);
            if (!preg_match('/^\+[1-9][0-9]{7,14}$/D',$number)) throw new \InvalidArgumentException('Use international phone numbers beginning with + and country code.');
            $numbers[]=$number;
        }
        $numbers=array_values(array_unique($numbers));
        if (count($numbers)>4) throw new \InvalidArgumentException('Use at most four numbers per channel.');
        return $numbers;
    }

    public function channels(): array {
        return self::channelsFromSettings($this->settings->public());
    }

    public static function channelsFromSettings(array $s): array {
        $out=[];
        foreach (['phones'=>'clinic_phones','whatsapp'=>'clinic_whatsapp'] as $key=>$field) {
            $items=is_array($s[$field]??null)?$s[$field]:[];
            $out[$key]=array_slice(array_values(array_filter($items,static fn($n):bool=>is_string($n)&&preg_match('/^\+[1-9][0-9]{7,14}$/D',$n)===1)),0,4);
        }
        return $out;
    }
    public static function whatsappUrl(string $number, string $text = ''): string {
        if (!preg_match('/^\+[1-9][0-9]{7,14}$/D',$number)) throw new \InvalidArgumentException('Invalid WhatsApp destination.');
        return 'https://wa.me/'.substr($number,1).($text!==''?'?text='.rawurlencode($text):'');
    }
    /** Only fixed, neutral messages can cross the boundary to WhatsApp. */
    private const TOPICS = [
        'general'=>'Hello, I have a question for your team.',
        'fees'=>'Hello, I would like help with fees or payment.',
        'consultation'=>'Hello, I would like help requesting a consultation.',
        'programmes'=>'Hello, I would like help choosing a programme.',
        'support'=>'Hello, I would like help with a support request.',
    ];

    public static function supportNumber(array $settings): string {
        $numbers = self::channelsFromSettings($settings)['whatsapp'];
        // Existing installations use their first number until the owner makes a choice.
        if (!array_key_exists('support_whatsapp',$settings)) return $numbers[0] ?? '';
        $number = $settings['support_whatsapp'];
        return is_string($number) && in_array($number,$numbers,true) ? $number : '';
    }

    public function supportHandoff(): ?array {
        $number = self::supportNumber($this->settings->public());
        if ($number==='') return null;
        $topics = self::TOPICS;
        if (!$this->settings->moduleEnabled('campaigns')) unset($topics['programmes']);
        return ['url'=>self::whatsappUrl($number),'topics'=>$topics];
    }

    public function handoffUrl(string $topic): ?string {
        $config = $this->supportHandoff();
        if (!isset($config['topics'][$topic])) return null;
        return $config['url'].'?text='.rawurlencode($config['topics'][$topic]);
    }

    public function handoff(string $question): ?array {
        $config = $this->supportHandoff();
        if (!$config) return null;
        $topic = match(true) {
            (bool)preg_match('/\b(prices?|fees?|costs?|payments?)\b/i',$question)=>'fees',
            (bool)preg_match('/\b(book|appointment|consultation)\b/i',$question)=>'consultation',
            (bool)preg_match('/\b(programs?|programmes?|services?)\b/i',$question)=>'programmes',
            (bool)preg_match('/\b(ticket|support|issue|problem)\b/i',$question)=>'support',
            default=>'general',
        };
        // History may be replayed after channel changes. Never retain a destination in the turn.
        return ['type'=>'whatsapp','label'=>'Continue on WhatsApp','topic'=>isset($config['topics'][$topic]) ? $topic : 'general'];
    }
}
