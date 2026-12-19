<?php
namespace Services;
class DuplicateRules {
    public static function observation(array $d): ?string {
        if (array_key_exists('observed_day',$d) || array_key_exists('observed_period',$d)) {
            $day=trim((string)($d['observed_day']??''));
            $period=$d['observed_period']??'';
            if (!in_array($period,['','AM','PM'],true)) fail('Buổi phát hiện không hợp lệ.');
            if ($day==='') return null;
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$day);
            if (!$date || $date->format('Y-m-d')!==$day || $day>date('Y-m-d')) fail('Ngày phát hiện không hợp lệ.');
            if ($period==='') return null;
            $value=$day.($period==='AM'?' 00:00:00':' 12:00:00');
        } else {
            $raw=$d['observed_at']??null;
            if (!$raw) return null;
            if (!strtotime($raw)) fail('Thời điểm phát hiện không hợp lệ.');
            $value=date('Y-m-d',strtotime($raw)).(date('H',strtotime($raw))<12?' 00:00:00':' 12:00:00');
            if (strtotime($raw)>time()) fail('Thời điểm phát hiện không được ở tương lai.');
        }
        if (strtotime($value)>time()) fail('Buổi phát hiện không được ở tương lai.');
        return $value;
    }
    public static function relative(array $d): ?string {
        $v=$d['relative_to_repair']??null;
        if ($v!==null && !in_array($v,['BEFORE','AFTER'],true)) fail('Lựa chọn trước/sau sửa chữa không hợp lệ.');
        return $v;
    }
    public static function classify(?string $resolved,?string $observed,?string $relative=null): string {
        if (!$resolved) return 'POSSIBLE_DUPLICATE';
        if ($observed) {
            $t=strtotime($observed);$r=strtotime($resolved);
            if ($t >= $r) return 'POSSIBLE_RECURRENCE';
            if ($t+12*3600 <= $r) return 'PAST_EVENT';
        }
        return match($relative){'BEFORE'=>'PAST_EVENT','AFTER'=>'POSSIBLE_RECURRENCE',default=>'NEEDS_TIME'};
    }
    public static function cosine(array $a,array $b): float {
        if (count($a)!==384 || count($b)!==384) return 0;
        $dot=0;$na=0;$nb=0;
        foreach($a as $i=>$x){$dot+=$x*$b[$i];$na+=$x*$x;$nb+=$b[$i]*$b[$i];}
        return $na && $nb ? $dot/sqrt($na*$nb) : 0;
    }
    public static function symptom(string $text): string {
        $text=mb_strtolower($text);
        foreach (['/không (lên nguồn|khởi động)|bật.*không (được|lên)/u'=>'Không khởi động / không lên nguồn','/chảy nước|rỉ nước|nhỏ nước/u'=>'Rò rỉ hoặc chảy nước','/bị mờ|hình.*mờ|không rõ/u'=>'Hình ảnh hoặc chữ không rõ','/không (lạnh|mát)/u'=>'Không làm mát','/mất mạng|không.*kết nối|wifi.*yếu/u'=>'Không kết nối / kết nối yếu'] as $pattern=>$label) if(preg_match($pattern,$text)) return $label;
        return 'Triệu chứng tương tự, cần bạn đối chiếu';
    }
}

