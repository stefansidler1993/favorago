<?php
declare(strict_types=1);

require_once __DIR__.'/communications-template210.php';

// All reminders share the transactional queue. Stable IDs survive cron restarts and repeated webhook notifications.
function communicationId210(string $event,string $owner,string $source,int $anchor):string {
    return substr(hash('sha256',implode('|',['fg210',$event,$owner,$source,$anchor])),0,32);
}
function communicationChannels210(array $settings,string $event):array {
    return [
        'inbox'=>!empty($settings['inbox']),
        'mail'=>!empty($settings['mail']),
        'push'=>!empty($settings['push']),
        'sms'=>$event==='visit210' && !empty($settings['sms'])
    ];
}
function queueCommunication210(string $event,string $owner,string $source,int $anchor,array $settings):void {
    $channels=communicationChannels210($settings,$event);
    if (!in_array(true,$channels,true) || $owner==='') return;
    $id=communicationId210($event,$owner,$source,$anchor);
    $payload=json_encode(compact('event','source','anchor','channels'),JSON_THROW_ON_ERROR);
    query("INSERT INTO mail_queue(id,owner,payload,created,status) VALUES(?,?,?,?,'scheduled210') ON DUPLICATE KEY UPDATE id=id",[$id,$owner,$payload,nowms()]);
}
function welcomeCommunication210(string $owner):void {
    if (!function_exists('rules210') || !empty(rules210('general')['test_mode'])) return;
    $c=rules210('communications');
    if (!empty($c['welcome'])) queueCommunication210('welcome210',$owner,'',0,$c);
}
function documentSource210(array $row):string {
    // Store only a digest. Document types and files do not enter the queue.
    return hash('sha256',$row['document'].'|'.$row['valid_until']);
}
function documentDate210(array $row):int {
    return $row['valid_until']===''?0:(new DateTimeImmutable($row['valid_until'].' 23:59:59',new DateTimeZone('Europe/Zurich')))->getTimestamp();
}
function renewalDate210(array $d,int $now):int {
    if (!empty($d['cancel_at_period_end']) || (int)($d['pause_until']??0)>$now) return 0;
    $resume=(int)($d['resume_billing_at']??0);
    return $resume>$now?$resume:(int)($d['next_billing_at']??0);
}
function communicationSettings210():array {
    return [
        'communication'=>rules210('communications'),
        'review'=>rules210('reviews'),
        'policy'=>rules210('policy'),
        'partner'=>rules210('partners')
    ];
}

// SQL fragments are hardcoded here. Limits apply to new notices, not to the first page of bookings.
function scheduleCommunications210(array $cfgs,int $now):void {
    $c=$cfgs['communication'];$r=$cfgs['review'];$p=$cfgs['policy'];$partners=$cfgs['partner'];
    $collect=static function(string $event,string $owner,string $anchor,string $condition,array $args,bool $subscription=false)use($c):void{
        $table=$subscription?'recurring_enrollments':'bookings';
        if (!in_array(true,communicationChannels210($c,$event),true)) return;
        $key="LEFT(SHA2(CONCAT_WS('|','fg210',?,$owner,b.id,$anchor),256),32)";
        $sql="SELECT b.id, $owner AS target, $anchor AS stamp FROM $table b LEFT JOIN mail_queue q ON q.id=$key WHERE q.id IS NULL AND ($condition) ORDER BY stamp,b.id LIMIT 30";
        foreach (query($sql,[$event,...$args])->fetchAll() as $row) {
            queueCommunication210($event,$row['target'],$row['id'],(int)$row['stamp'],$c);
        }
    };
    if ($lead=(int)$c['lead_hours']) {
        foreach (['b.customer','b.provider'] as $owner) {
            $collect('visit210',$owner,'b.start_at',"b.status='confirmed' AND b.provider IS NOT NULL AND b.start_at>? AND b.start_at<=?",[$now,$now+3600*$lead]);
        }
    }
    if ($minutes=(int)$c['pending_minutes']) {
        $stamp="COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.dispatch_paid_at')) AS UNSIGNED),b.created)";
        $collect('unassigned210','b.customer',$stamp,"b.status='pending' AND b.provider IS NULL AND b.start_at>? AND $stamp<=? AND COALESCE(JSON_EXTRACT(b.data,'$.submission_draft'),false)<>true",[$now,($now-60*$minutes)*1000]);
    }
    $delay=(int)$r['reminder_hours']*3600;
    $life=(int)$r['prompt_days']*86400;
    if ($delay>0 && $delay<$life) {
        $stamp="CAST(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.confirmed_at')) AS UNSIGNED)";
        $collect('feedback210','b.customer',$stamp,"b.status='completed' AND JSON_EXTRACT(b.data,'$.review.rating') IS NULL AND $stamp>? AND $stamp<=? AND NOT EXISTS(SELECT 1 FROM bookings recent WHERE recent.customer=b.customer AND recent.status='completed' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(recent.data,'$.confirmed_at')) AS UNSIGNED)>$stamp)",[($now-$life)*1000,($now-$delay)*1000]);
    }
    if (!empty($p['reminder_days']) && workflowsReady()) {
        $next="CAST(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.next_billing_at')) AS UNSIGNED)";
        $resume="CAST(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.resume_billing_at')) AS UNSIGNED)";
        $stamp="IF($resume>$now,$resume,$next)";
        $collect('packageReminder210','b.owner',$stamp,"b.status='active' AND b.subscription IS NOT NULL AND $stamp>? AND $stamp<=? AND COALESCE(JSON_EXTRACT(b.data,'$.cancel_at_period_end'),false)<>true AND COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.pause_until')) AS UNSIGNED),0)<=?",[$now,$now+(int)$p['reminder_days']*86400,$now],true);
    }
    if (!empty($partners['remind_days'])) foreach ($partners['documents']??[] as $doc) {
        $expiry=documentDate210($doc);
        if ($expiry>$now && $expiry<=$now+86400*(int)$partners['remind_days']) {
            queueCommunication210('document210',$doc['provider'],documentSource210($doc),$expiry,$c);
        }
    }
}

// Recheck time, ownership and current state before delivery, even when the mailer retries later.
function communicationDue210(array $job,array $cfgs,int $now,?array $row):bool {
    $c=$cfgs['communication'];$r=$cfgs['review'];$p=$cfgs['policy'];$partners=$cfgs['partner'];
    $when=(int)$job['anchor'];$owner=$job['owner'];$event=$job['event'];
    if ($event==='welcome210') return !empty($c['welcome']) && (int)$job['created']>($now-86400)*1000;
    if ($event==='document210') {
        if (empty($partners['remind_days']) || $when<=$now || $when>$now+86400*(int)$partners['remind_days']) return false;
        foreach ($partners['documents']??[] as $doc) {
            if ($doc['provider']===$owner && documentSource210($doc)===$job['source'] && documentDate210($doc)===$when) return true;
        }
        return false;
    }
    if (!$row || $row['id']!==$job['source']) return false;
    $d=json_decode($row['data'],true)?:[];
    if ($event==='packageReminder210') {
        return $owner===$row['owner'] && $row['status']==='active' && !empty($row['subscription'])
            && renewalDate210($d,$now)===$when && $when>$now && $when<=$now+86400*(int)$p['reminder_days'];
    }
    if (!empty($d['submission_draft'])) return false;
    if ($event==='visit210') return $row['status']==='confirmed' && !empty($row['provider'])
        && in_array($owner,[$row['customer'],$row['provider']],true)
        && (int)$row['start_at']===$when && $when>$now && $when<=$now+3600*(int)$c['lead_hours'];
    if ($owner!==$row['customer']) return false;
    if ($event==='unassigned210') return !empty($c['pending_minutes']) && $row['status']==='pending' && empty($row['provider'])
        && (int)$row['start_at']>$now && $when===(int)($d['dispatch_paid_at']??$row['created'])
        && $when<=($now-60*(int)$c['pending_minutes'])*1000 && (empty($d['dispatch_after_payment']) || !empty($d['dispatch_paid_at']));
    if ($event==='feedback210') return $row['status']==='completed' && empty($d['review']) && !empty($r['reminder_hours'])
        && $when===(int)($d['confirmed_at']??0) && $when>($now-86400*(int)$r['prompt_days'])*1000
        && $when<=($now-3600*(int)$r['reminder_hours'])*1000;
    return false;
}

function communicationSmsAllowed210(array $c,array $profile,array $security,array $cfg):bool {
    $phone=$security['phone']??'';
    return !empty($c['sms']) && (int)$c['sms_max']>0 && ($profile['notifications']??false)===true
        && ($profile['sms_reminders']??false)===true && !empty($profile['sms_consent_at'])
        && empty($security['closed']) && preg_match('/^\+[1-9][0-9]{7,14}$/D',$phone)
        && hash_equals($profile['sms_recipient']??'',hash('sha256',$phone))
        && preg_match('/^MG[a-fA-F0-9]{32}$/D',$c['sms_sid']??'')
        && preg_match('/^AC[a-fA-F0-9]{32}$/D',$cfg['twilio_sid']??'') && !empty($cfg['twilio_token']);
}
function communicationSms210(array $c,array $cfg,string $number,string $text):bool {
    // The reminder budget is a sublimit. Also honour the shared global limit enforced for verification.
    $day=(new DateTimeImmutable('now',new DateTimeZone('Europe/Zurich')))->format('Y-m-d');
    $bucket=hash('sha256','reminder-sms:'.$day);
    query("INSERT INTO auth_attempts(bucket,attempts,expires) VALUES(?,1,?) ON DUPLICATE KEY UPDATE attempts=attempts+1",[$bucket,time()+172800]);
    if ((int)query("SELECT attempts FROM auth_attempts WHERE bucket=?",[$bucket])->fetchColumn()>(int)$c['sms_max']) return false;
    $global=hash('sha256','sms-global:'.intdiv(time(),86400));
    query("INSERT INTO auth_attempts(bucket,attempts,expires) VALUES(?,1,?) ON DUPLICATE KEY UPDATE attempts=attempts+1",[$global,time()+86400]);
    if ((int)query("SELECT attempts FROM auth_attempts WHERE bucket=?",[$global])->fetchColumn()>(int)($cfg['sms_daily_limit']??100)) return false;
    $url='https://api.twilio.com/2010-04-01/Accounts/'.$cfg['twilio_sid'].'/Messages.json';
    $response=httpJson($url,'POST',['MessagingServiceSid'=>$c['sms_sid'],'To'=>$number,'Body'=>$text],[],[$cfg['twilio_sid'],$cfg['twilio_token']]);
    return !empty($response['sid']);
}


// Called by the CLI worker only. Reuse its SMTP and Web Push clients, recipients and retry controls.
function prepareCommunication210(array $message,array $user,array $profile,array $settings,array $cfg):?array {
    $owner=$user['id'];$security=security($owner);$c=$settings['communication'];
    if (empty($profile['notifications']) || !empty($security['closed']) || isBlocked($owner)) return null;
    $job=json_decode($message['payload'],true,16,JSON_THROW_ON_ERROR);
    $event=$job['event'];$source=$job['source'];
    $booking=in_array($event,['visit210','unassigned210','feedback210'],true);
    $row=null;
    if ($booking) $row=query('SELECT * FROM bookings WHERE id=?',[$source])->fetch()?:null;
    elseif ($event==='packageReminder210') $row=query('SELECT * FROM recurring_enrollments WHERE id=?',[$source])->fetch()?:null;
    $job['owner']=$owner;$job['created']=$message['created'];
    if (!communicationDue210($job,$settings,time(),$row)) return null;
    $enabled=communicationChannels210($c,$event);
    $allow=static fn($key)=>$enabled[$key] && !empty($job['channels'][$key]);
    $lang=in_array($profile['language']??'',['es','en','de','fr','it'],true)?$profile['language']:'de';
    $title=communicationCopy210($lang)[$event.'Title'];
    $job['language']=$lang;$job['template']=2;$job['subject']='FavoraGo · '.$title;
    $job['name']=$user['name'];$job['body']='';$job['booking']=[];$job['provider']=false;
    if ($booking) {
        $catalog=query('SELECT data FROM service_catalog WHERE id=?',[$row['service']])->fetchColumn();
        $job['booking']=mailBookingSnapshot($row,$owner,$lang,$catalog?json_decode($catalog,true):[]);
        $job['provider']=$owner!==$row['customer'];
    }
    if ($allow('inbox')) {
        query("INSERT INTO notifications(id,owner,booking,kind,created) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id",[$message['id'],$owner,$booking?$source:'',$event,nowms()]);
        $job['inbox_sent']=true;
    }
    if (empty($job['sms_claimed']) && $allow('sms') && communicationSmsAllowed210($c,$profile,$security,$cfg)) {
        // A timeout might occur after provider acceptance. Reserve this SMS before the call and never retry automatically.
        $job['sms_claimed']=true;
        $update=query("UPDATE mail_queue SET payload=? WHERE id=? AND status='scheduled210' AND JSON_EXTRACT(payload,'$.sms_claimed') IS NULL",[json_encode($job,JSON_THROW_ON_ERROR),$message['id']]);
        if ($update->rowCount()===1) {
            try {
                $job['sms_sent']=communicationSms210($c,$cfg,$security['phone'],'FavoraGo · '.$title.' · '.$job['booking']['date']);
            } catch(Throwable $e) {
                $job['sms_sent']=false;
            }
            if (empty($job['sms_sent'])) error_log('FavoraGo SMS reminder skipped or not confirmed');
            query('UPDATE mail_queue SET payload=? WHERE id=?',[json_encode($job,JSON_THROW_ON_ERROR),$message['id']]);
        }
    }
    $job['send_push']=$allow('push');
    $job['send_mail']=$allow('mail') && !empty($security['email_verified']);
    $job['push_copy']=$title;
    return $job;
}

