<?php
declare(strict_types=1);

function communicationCopy210(string $lang):array {
    static $copy=null;
    $copy??=json_decode(file_get_contents(__DIR__.'/communications-copy210.json'),true,16,JSON_THROW_ON_ERROR);
    return $copy[$lang]??$copy['de'];
}

// Called after checking template identity. Never receive access URLs, financial data, OTPs or account credentials.
function communicationText210(string $key,string $lang,string $title,string $body,array $vars,array $settings):array {
    if (in_array($key,['verify','reset','legacyUpdate'],true)) return [$title,$body];
    foreach ($settings['templates']??[] as $row) {
        if (($row['event']??'')!==$key) continue;
        $placeholders=[];
        foreach (['name','service','date'] as $k) {
            $placeholders['{'.$k.'}']=trim(preg_replace('/[\x00-\x1f\x7f]+/u',' ',(string)($vars[$k]??'')));
        }
        $replace=static function(string $value,string $fallback)use($placeholders):string{
            if (trim($value)==='') return $fallback;
            foreach ($placeholders as $k=>$v) if ($v==='' && str_contains($value,$k)) return $fallback;
            return strtr(trim($value),$placeholders);
        };
        return [$replace($row['title'][$lang]??'',$title),$replace($row['message'][$lang]??'',$body)];
    }
    return [$title,$body];
}

