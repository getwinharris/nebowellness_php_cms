<?php
declare(strict_types=1);
namespace App\Services;

/** The published price list omits the owner controls used by the booking flow. */
final class ConsultationFeeService {
    public const CURRENCIES=['INR'=>'₹','USD'=>'USD ','EUR'=>'€','GBP'=>'£','SGD'=>'SGD ','AED'=>'AED ','AUD'=>'AUD ','CAD'=>'CAD '];
    public const LIMIT=20;
    public const SOURCE='/contact#consultation-fees';
    public const PUBLIC_SCOPE='Published consultation display fees only. An enquiry does not confirm an appointment or initiate payment.';
    public function __construct(private DatabaseService $store=new DatabaseService()) {}

    private static function text(mixed $value,int $limit,bool $required=false): string {
        if (!is_string($value)||!mb_check_encoding($value,'UTF-8')) throw new \InvalidArgumentException('Enter valid text.');
        $value=trim($value);
        if (mb_strlen($value)>$limit||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$value)||($required&&$value==='')) throw new \InvalidArgumentException('Check required text and length limits.');
        return $value;
    }
    public static function lines(mixed $value): array {
        if (!is_string($value)) throw new \InvalidArgumentException('Enter one inclusion per line.');
        $lines=array_values(array_filter(array_map('trim',preg_split('/\R/u',self::text($value,4000))?:[]),static fn(string $line):bool=>$line!==''));
        if (count($lines)>20) throw new \InvalidArgumentException('Use at most 20 inclusions.');
        return array_map(static fn(string $line):string=>self::text($line,200,true),$lines);
    }
    public static function minorUnits(mixed $amount): int {
        if (!is_string($amount)||!preg_match('/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/D',$amount)) throw new \InvalidArgumentException('Enter a nonnegative amount with at most two decimal places.');
        $parts=explode('.',$amount,2);
        return (int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
    }
    private static function whole(mixed $value,int $min,int $max): int {
        if ((!is_string($value)&&!is_int($value))||!preg_match('/^[0-9]{1,4}$/D',(string)$value)|| (int)$value<$min||(int)$value>$max) throw new \InvalidArgumentException('Check duration and display order.');
        return (int)$value;
    }
    public static function normalize(array $input,string $id): array {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/D',$id)) throw new \InvalidArgumentException('Invalid fee record.');
        $currency=$input['currency']??null;
        if (!is_string($currency)||!isset(self::CURRENCIES[$currency])) throw new \InvalidArgumentException('Select a supported currency.');
        $status=$input['status']??null;
        if (!in_array($status,['draft','published'],true)) throw new \InvalidArgumentException('Select draft or published.');
        $min=self::whole($input['min_minutes']??null,1,1440);$max=self::whole($input['max_minutes']??null,1,1440);
        if ($max<$min) throw new \InvalidArgumentException('Maximum duration cannot be below minimum duration.');
        $amount=self::minorUnits($input['amount']??null);
        $bookable=array_key_exists('bookable',$input)?$input['bookable']:true;
        $pay=array_key_exists('payment_enabled',$input)?$input['payment_enabled']:false;
        foreach ([$bookable,$pay] as $flag) {
            if (!in_array($flag,[true,false,'1','0'],true)) throw new \InvalidArgumentException('Check booking and payment options.');
        }
        if ($pay && ($currency!=='INR' || $amount<100 || $amount>99999999)) {
            throw new \InvalidArgumentException('Online payment requires an INR fee between ₹1 and ₹999,999.99.');
        }
        return ['id'=>$id,'badge'=>self::text($input['badge']??'',60),'title'=>self::text($input['title']??null,100,true),'description'=>self::text($input['description']??'',500),
            'amount_minor'=>$amount,'currency'=>$currency,'min_minutes'=>$min,'max_minutes'=>$max,
            'bookable'=>(bool)$bookable,'payment_enabled'=>(bool)$pay,
            'display_order'=>self::whole($input['display_order']??0,0,9999),'status'=>$status,'inclusions'=>self::lines($input['inclusions']??'')];
    }
    public static function isFeeQuestion(string $question): bool {
        return (bool)preg_match('/\b(fees?|prices?|pricing|costs?|charges?|included|inclusions?|how much|how long|duration|minutes)\b/i',$question)
            && (bool)preg_match('/\b(consultations?|follow[ ‐‑–—-]?up|initial|online|fees?)\b/iu',$question);
    }
    /** Check currency and amount together, using only the published fee evidence. */
    public static function matchesNamedPrice(string $question,string $answer,array $catalogue,array $programme=[]): bool {
        $fees=$catalogue['fees']??[];
        if (!$fees) return true;
        $asksPrice=(bool)preg_match('/\b(fees?|prices?|pricing|costs?|charges?|how much)\b/i',$question);
        $normalize=static fn(string $text): string => preg_replace(
            ['/(?<=\pL)[\h‐‑–—-]+(?=\pL)/u','/\bfollow ?ups?\b/','/\bconsultations\b/'],
            [' ','follow up','consultation'],mb_strtolower(str_replace(['**','__','`'],'',$text))
        );
        $question=$normalize($question);
        $answer=$normalize($answer);
        $byTitle=[];
        foreach ($fees as $fee) {
            $title=$normalize(trim((string)($fee['title']??'')));
            if ($title!=='') $byTitle[$title][]=$fee;
        }
        if (!$byTitle) return true;

        // Match longer titles first so "consultation" cannot steal "initial consultation".
        $titles=array_keys($byTitle);
        usort($titles,static fn($a,$b)=>strlen((string)$b)<=>strlen((string)$a));
        $names='~(?<![\pL\pN])('.implode('|',array_map(static fn($s)=>preg_quote((string)$s,'~'),$titles)).')(?![\pL\pN])~u';
        // Keep separately evidenced programme sentences out of the consultation catalogue.
        // A mixed sentence or an unknown amount still goes through the strict check.
        $programmeTitle=$normalize(trim((string)($programme['title']??'')));
        if ($programmeTitle!=='' && !empty($programme['body'])) {
            $published=self::moneyClaims($normalize($programme['body']));
            if ($published) {
                $sentences=preg_split('/(?<=[.!?])\s+|[\r\n;]+/u',$answer);
                foreach ($sentences as $index=>$sentence) {
                    if (!str_contains($sentence,$programmeTitle) || preg_match($names,$sentence)
                        || preg_match('/\b(?:consultation|follow up)\b/',$sentence)) continue;
                    $claims=self::moneyClaims($sentence);
                    if (!$claims) continue;
                    foreach ($claims as $claim) if (!in_array($claim,$published,true)) return false;
                    unset($sentences[$index]);
                }
                $answer=implode("\n",$sentences);
            }
        }
        preg_match_all($names,$question,$requested);
        $required=array_fill_keys($requested[0],true);
        $parts=preg_split($names,$answer,-1,PREG_SPLIT_DELIM_CAPTURE);
        if ($parts===false) return false;
        if (count($parts)===1) {
            $matched=self::matchesFeeAmount($answer,$required ? $byTitle[array_key_first($required)] : $fees);
            if ($matched===null) return !$asksPrice || !$required;
            return $matched && count($required)<=1;
        }
        // Accept label-first or amount-first lists. Ambiguous mixed orders fail closed.
        $leading=self::matchesFeeAmount($parts[0],$byTitle[$parts[1]]);
        if ($leading===false) return false;
        for ($i=1;$i<count($parts);$i+=2) {
            $title=$parts[$i];
            $claim=$parts[$leading ? $i-1 : $i+1];
            $matched=self::matchesFeeAmount($claim,$byTitle[$title]);
            if ($matched===false) return false;
            if ($matched) unset($required[$title]);
        }
        if ($leading && self::matchesFeeAmount(end($parts),$fees)!==null) return false;
        return !$asksPrice || !$required;
    }

    /** Null means no monetary claim. Every explicit price must match a candidate fee. */
    private static function matchesFeeAmount(string $text,array $fees): ?bool {
        $claims=self::moneyClaims($text);
        if ($claims===false) return false;
        if (!$claims) {
            if (preg_match('/\b(?:is free|no charge|free of charge)\b/',$text)) {
                return in_array(0,array_column($fees,'amount_minor'),true);
            }
            return null;
        }
        foreach ($claims as [$currencyCode,$minor]) {
            foreach ($fees as $fee) {
                if ($currencyCode===$fee['currency'] && $minor===$fee['amount_minor']) continue 2;
            }
            return false;
        }
        return true;
    }

    /** Explicit currency and minor-unit pairs. Reject ambiguous and malformed amounts. */
    private static function moneyClaims(string $text): array|false {
        // A provider may include both the local symbol and the ISO code.
        foreach (['₹'=>'inr','£'=>'gbp','€'=>'eur'] as $symbol=>$code) {
            $text=preg_replace('~(?<!\pL)'.$code.'\h*'.$symbol.'\h*(?=\d)~u',$symbol,$text);
            $text=preg_replace('~('.$symbol.'\h*\d[\d,.]*)\h*(?:\('.$code.'\)|'.$code.'\b(?!\h*\d))~u','$1',$text);
        }
        $units=['₹'=>'INR','€'=>'EUR','£'=>'GBP','rs.'=>'INR','rs'=>'INR','rupees'=>'INR','rupee'=>'INR'];
        $currency='(?:₹|€|£|rs\.?|rupees?|'.strtolower(implode('|',array_keys(self::CURRENCIES))).')';
        $number='(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d{1,2})?';
        $pattern='~(?<![\pL\pN.,])(?:('.$currency.')\h*('.$number.')|('.$number.')\h*('.$currency.'))(?![\pL\pN]|[.,]\d)~u';
        preg_match_all($pattern,$text,$matches,PREG_SET_ORDER);
        // A stray symbol, malformed amount or open-ended range is not a verified price.
        $rest=preg_replace($pattern,'#',$text);
        if ($rest===null || preg_match('~\p{Sc}|(?<!\pL)'.$currency.'(?!\pL)|#\h*(?:[-‐‑–—]|to|or)\h*\d|\d\h*[-‐‑–—]\h*#~u',$rest)) return false;
        $claims=[];
        foreach ($matches as $match) {
            $unit=$match[1]!==''?$match[1]:$match[4];
            $currencyCode=$units[$unit]??strtoupper($unit);
            try {
                $minor=self::minorUnits(str_replace(',','',$match[2]!==''?$match[2]:$match[3]));
            } catch (\InvalidArgumentException) {
                return false;
            }
            $claims[]=[$currencyCode,$minor];
        }
        return $claims;
    }

    public static function amountInput(int $minor): string {
        return intdiv($minor,100).'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT);
    }
    public static function price(array $row, bool $currencyCode=false): string {
        $minor=(int)$row['amount_minor'];
        $prefix=$currencyCode ? $row['currency'].' ' : self::CURRENCIES[$row['currency']];
        return $prefix.number_format(intdiv($minor,100)).($minor%100?'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT):'');
    }
    public static function duration(array $row): string {
        return $row['min_minutes'].($row['min_minutes']===$row['max_minutes']?'':'–'.$row['max_minutes']).' minutes';
    }
    /** Validate stored data too; a malformed record must not display a false fee. */
    public static function fromSettings(array $settings,bool $publishedOnly=true): array {
        $rows=$settings['consultation_fees']??[];
        $shared=$settings['consultation_inclusions']??[];
        if (!is_array($rows)||!array_is_list($rows)||count($rows)>self::LIMIT||!is_array($shared)||!array_is_list($shared)||count(array_filter($shared,'is_string'))!==count($shared)) throw new \DomainException('Invalid consultation catalogue.');
        $out=[];$seen=[];
        foreach ($rows as $row) {
            if (!is_array($row)||!is_int($row['amount_minor']??null)||$row['amount_minor']<0||$row['amount_minor']>999999999||!is_array($row['inclusions']??null)||!array_is_list($row['inclusions'])||count(array_filter($row['inclusions'],'is_string'))!==count($row['inclusions'])||!is_string($row['id']??null)||isset($seen[$row['id']])) throw new \DomainException('Invalid consultation record.');
            $seen[$row['id']]=true;
            $row=self::normalize(array_replace($row,['amount'=>self::amountInput($row['amount_minor']),'inclusions'=>implode("\n",$row['inclusions'])]),$row['id']);
            if ($publishedOnly&&$row['status']!=='published') continue;
            $out[]=$row;
        }
        usort($out,static fn(array $a,array $b):int=>($a['display_order']<=>$b['display_order'])?:strcmp($a['id'],$b['id']));
        return ['fees'=>$out,'inclusions'=>self::lines(implode("\n",$shared))];
    }
    public function settings(): array {
        $settings=$this->store->find('settings',SettingsService::SETTINGS_ID);
        if (!$settings) throw new \DomainException('Site settings are unavailable.');
        return $settings;
    }
    public function published(): array {
        $catalog=self::fromSettings($this->settings());
        $catalog['fees']=array_map(static fn(array $row):array=>array_diff_key($row,['status'=>true,'display_order'=>true,'badge'=>true,'bookable'=>true,'payment_enabled'=>true])+['display_price'=>self::price($row),'duration'=>self::duration($row)],$catalog['fees']);
        if (!$catalog['fees']) $catalog['inclusions']=[];
        return $catalog+['source'=>self::SOURCE,'scope'=>self::PUBLIC_SCOPE];
    }
    public function save(array $input,string $revision): void {
        $settings=$this->settings();
        $catalog=self::fromSettings($settings,false);
        $patch=['id'=>SettingsService::SETTINGS_ID];
        if (($input['fee_action']??'')==='schedule') {
            $patch['booking_schedule']=BookingSchedule::normalize($input);
        } elseif (($input['fee_action']??'')==='inclusions') {
            $patch['consultation_inclusions']=self::lines($input['shared_inclusions']??null);
        } elseif (($input['fee_action']??'')==='save') {
            $id=$input['fee_id']??'';
            if (!is_string($id)) throw new \InvalidArgumentException('Invalid fee identifier.');
            $rows=$catalog['fees'];$existing=null;
            foreach ($rows as $index=>$row) if ($row['id']===$id) {$existing=$index;break;}
            if ($id===''&&count($rows)>=self::LIMIT) throw new \DomainException('The catalogue is full. Edit an existing entry.');
            if ($id!==''&&$existing===null) throw new \DomainException('This fee record no longer exists.');
            if ($existing!==null) $input+=array_intersect_key($rows[$existing],['badge'=>true,'bookable'=>true,'payment_enabled'=>true]);
            $record=self::normalize($input,$id===''?'fee-'.bin2hex(random_bytes(8)):$id);
            if ($existing===null) $rows[]=$record; else $rows[$existing]=$record;
            $patch['consultation_fees']=$rows;
        } else throw new \InvalidArgumentException('Unknown fee action.');
        $this->store->upsertIfRevision('settings',$patch,$revision);
        SettingsService::flushCache();
    }
}
