<?php
declare(strict_types=1);

function validate210_communications(array $v):void {
    foreach (['phone','whatsapp'] as $key) {
        if (($v[$key]??'')!=='' && !preg_match('/^\+[1-9][0-9]{7,14}$/D',$v[$key])) throw new InvalidArgumentException($key);
    }
    if (($v['email']??'')!=='' && (!filter_var($v['email'],FILTER_VALIDATE_EMAIL) || preg_match('/[?#<>]/',$v['email']))) throw new InvalidArgumentException('email');
    if ((!empty($v['sms']) || ($v['sms_sid']??'')!=='') && !preg_match('/^MG[a-fA-F0-9]{32}$/D',$v['sms_sid']??'')) throw new InvalidArgumentException('sms_sid');
    if (!empty($v['sms']) && empty($v['sms_max'])) throw new InvalidArgumentException('sms_max');
    $events=[];
    foreach ($v['templates']??[] as $row) {
        if (isset($events[$row['event']]) || in_array($row['event'],['verify','reset'],true)) throw new InvalidArgumentException('templates');
        $events[$row['event']]=true;
        foreach (['title','message'] as $k) foreach ($row[$k]??[] as $s) {
            $check=str_replace(['{name}','{service}','{date}'],'',$s);
            if (preg_match('/[{}<>]|https?:\/\/|www\.|[\x00-\x08\x0b\x0c\x0e-\x1f]/iu',$check) ||
                ($k==='title' && preg_match('/[\r\n]/',$s))) throw new InvalidArgumentException('templates');
        }
    }
}

