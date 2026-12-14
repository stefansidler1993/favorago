<?php
// CLI only. Run every minute from cPanel cron. No HTTP endpoint.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$lock = fopen(__DIR__ . '/worker.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit;
require dirname(__DIR__) . '/public_html/api/bootstrap.php';
require dirname(__DIR__) . '/public_html/api/finance-core.php';
requireFeatures();
if (is_file(__DIR__ . '/vendor/autoload.php')) require __DIR__ . '/vendor/autoload.php';
try{giftWorker();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo gifts: '.$e->getMessage());}
$processed = 0;
$failed = 0;
try { recordPurge227(nowms()); }
catch(Throwable $e) { $failed++; error_log('FavoraGo certificate retention failed'); }
try { permitPurge229(nowms()); }
catch(Throwable $e) { $failed++; error_log('FavoraGo work permit retention failed'); }
// Recovery runs before email and payout processing. The worker lock protects this cursor.
require_once dirname(__DIR__).'/public_html/api/pending-payments.php';
if (!empty($cfg['stripe_secret'])) {
    $cursorFile=__DIR__.'/pending-payments.cursor';
    $cursor=is_file($cursorFile)?trim((string)file_get_contents($cursorFile)):'';
    $recovery=recoverPendingPaymentsBatch($cursor);
    if(file_put_contents($cursorFile,$recovery['cursor'],LOCK_EX)===false)error_log('FavoraGo could not persist pending payment cursor');
    $failed+=$recovery['failed'];
    if($recovery['checked'])echo 'Pending payments: checked='.$recovery['checked'].' recovered='.$recovery['recovered'].' failed='.$recovery['failed'].PHP_EOL;
}

require_once dirname(__DIR__).'/public_html/api/marketing210.php';
try{marketingReleaseWorker210();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();$failed++;error_log('FavoraGo loyalty reconciliation failed');}
require_once dirname(__DIR__).'/public_html/api/tips-core.php';
try{tipWorker();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo tips: recovery failed');}

recoverPaidDispatches();

if (workflowsReady()) { autoConfirmCompleted(nowms()); if (!empty($cfg['billing_enabled']) && !empty($cfg['stripe_secret'])) reconcileRecurringPackages(); }
try{refreshReferralRewards();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo referrals: '.$e->getMessage());}
require_once dirname(__DIR__).'/public_html/api/communications210.php';
$general210=rules210('general');
$queue210=[];
if (empty($general210['test_mode'])) {
    $queue210=query("SELECT * FROM mail_queue WHERE status='pending' AND attempts<5 ORDER BY created LIMIT 40")->fetchAll();
    if (empty($general210['maintenance'])) {
        try {
            $settings210=communicationSettings210();
            scheduleCommunications210($settings210,time());
            $queue210=array_merge($queue210,query("SELECT * FROM mail_queue WHERE status='scheduled210' AND attempts<5 ORDER BY created LIMIT 24")->fetchAll());
        } catch (Throwable $e) {error_log('FavoraGo reminder scheduling unavailable');}
    }
}
foreach ($queue210 as $m) {
    try {
        $u = query('SELECT id,email,name FROM users WHERE id=?', [$m['owner']])->fetch();
        if (!$u || security($u['id'])['closed']) {
            query("UPDATE mail_queue SET status='skipped' WHERE id=?", [$m['id']]);
            continue;
        }
        $data = json_decode($m['payload'], true);
        $p = query('SELECT data FROM profiles WHERE id=?', [$u['id']])->fetchColumn();
        $p = $p ? json_decode($p, true) : [];
        $scheduled210=$m['status']==='scheduled210';
        if ($scheduled210) {
            $data=prepareCommunication210($m,$u,$p,$settings210,$cfg);
            if (!$data) {
                query("UPDATE mail_queue SET status='skipped',payload=? WHERE id=?", ['{}',$m['id']]);
                continue;
            }
        }
        $isAuth = !empty($data['auth']) || str_contains($data['body'] ?? '', '#security?');
        if ($isAuth && !empty($data['expires_at']) && (int)$data['expires_at'] <= time()) {
            query("UPDATE mail_queue SET status='skipped',payload=? WHERE id=?", [json_encode(['subject' => $data['subject'], 'body' => '[expired]']), $m['id']]);
            continue;
        }
        if (!$isAuth && isset($p['notifications']) && !$p['notifications']) {
            query("UPDATE mail_queue SET status='skipped' WHERE id=?", [$m['id']]);
            continue;
        }
        if ((!$scheduled210 || !empty($data['send_push'])) && empty($data['push_sent']) && empty($data['push_checked']) && !$isAuth && !empty($cfg['vapid_private_key']) && class_exists('Minishlink\\WebPush\\WebPush')) {
            // A malformed or expired device must never hold up email or send again on an SMTP retry.
            $data['push_checked']=true;
            try {
                $push = new Minishlink\WebPush\WebPush(['VAPID' => ['subject' => $cfg['vapid_subject'], 'publicKey' => $cfg['vapid_public_key'], 'privateKey' => $cfg['vapid_private_key']]]);
                $route210=match ($data['event']??'') {
                    'document210', 'welcome210'=>'account',
                    'visit210', 'feedback210', 'unassigned210'=>'bookings',
                    'packageReminder210'=>'wallet?tab=payments',
                    default=>'notifications'
                };
                $payload210=json_encode(['title'=>'FavoraGo','body'=>$data['push_copy']??mailCopy($p['language']??'de')['updateTitle'],'url'=>'/#'.$route210]);
                foreach (query('SELECT * FROM push_devices WHERE owner=?', [$u['id']])->fetchAll() as $device) {
                    try {
                        $report=$push->sendOneNotification(Minishlink\WebPush\Subscription::create(json_decode($device['data'],true)),$payload210);
                        if ($report->isSubscriptionExpired()) query('DELETE FROM push_devices WHERE id=?', [$device['id']]);
                        if ($report->isSuccess()) $data['push_sent']=true;
                    } catch (Throwable $e) {error_log('FavoraGo push subscription unavailable');}
                }
            } catch (Throwable $e) {error_log('FavoraGo push configuration unavailable');}
            query('UPDATE mail_queue SET payload=? WHERE id=?', [json_encode($data), $m['id']]);
        }
        if ((!$scheduled210 || !empty($data['send_mail'])) && empty($data['email_sent'])) {
            if (empty($cfg['smtp_host']) || !class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
                if ($scheduled210) throw new RuntimeException('mailSetup');
                continue;
            }
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $cfg['smtp_host'];
            $mail->Port = $cfg['smtp_port'] ?? 587;
            $mail->SMTPAuth = true;
            $mail->Username = $cfg['smtp_user'];
            $mail->Password = $cfg['smtp_password'];
            $mail->SMTPSecure = ($cfg['smtp_port'] ?? 587) === 465 ? 'ssl' : 'tls';
            $mail->CharSet = 'UTF-8';
            $mail->setFrom($cfg['smtp_from'], 'FavoraGo');
            $mail->addAddress($u['email']);
            $data = refreshBookingMailAmounts($data, $u['id']);
            $rendered = renderTransactionalMail($data, $p, $u, $cfg);
            $mail->isHTML(true);
            $mail->Subject = $rendered['subject'];
            $mail->Body = $rendered['html'];
            $mail->AltBody = $rendered['text'];
            $logo = dirname(__DIR__) . '/public_html/favorago-logo-horizontal.png';
            if (is_file($logo)) $mail->addEmbeddedImage($logo, 'favorago-logo', 'favorago.png', 'base64', 'image/png');
            $mail->send();
            $data['email_sent'] = true;
            query('UPDATE mail_queue SET payload=? WHERE id=?', [json_encode($data), $m['id']]);
        }

        $delivered210=!$scheduled210||!empty($data['inbox_sent'])||!empty($data['sms_sent'])||!empty($data['push_sent'])||!empty($data['email_sent']);
        query("UPDATE mail_queue SET status=?,payload=? WHERE id=?", [$delivered210?'sent':'skipped', json_encode(['subject' => $data['subject'], 'body' => $delivered210?'[delivered]':'[skipped]']), $m['id']]);
        $processed++;
    } catch (Throwable $e) {
        query('UPDATE mail_queue SET attempts=attempts+1 WHERE id=?', [$m['id']]);
        $failed++;
    }
}
// Backfill display details only for existing bookings; preserve orphan payment records.
// Read Stripe state only, never charge again.
foreach (query("SELECT p.booking FROM payments p INNER JOIN bookings b ON b.id=p.booking LEFT JOIN financial_records f ON f.booking=p.booking WHERE p.intent_id IS NOT NULL AND p.status IN ('paid','refunded','partially_refunded','disputed') AND (f.data IS NULL OR JSON_EXTRACT(f.data,'$.payment_summary.version') IS NULL) ORDER BY p.created DESC LIMIT 20")->fetchAll() as $payment) {
    try {
        syncBookingPayment($payment['booking']);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $failed++;
        error_log('FavoraGo payment details backfill [booking=' . $payment['booking'] . ']: ' . $e->getMessage());
    }
}
if (bankWithdrawalsReady() && !empty($cfg['connect_enabled'])) foreach (query("SELECT id FROM bank_withdrawals WHERE status IN ('queued','waiting','processing','pending','in_transit') ORDER BY updated LIMIT 20")->fetchAll() as $group) processBankWithdrawal($group['id']);
if (workflowsReady() && !empty($cfg['connect_enabled'])) foreach (query("SELECT booking FROM withdrawal_requests WHERE status IN ('approved','processing')" . (bankWithdrawalsReady() ? " AND NOT EXISTS (SELECT 1 FROM bank_withdrawal_items i WHERE i.booking=withdrawal_requests.booking)" : '') . " ORDER BY updated LIMIT 25")->fetchAll() as $w) {
    processApprovedWithdrawal($w['booking']);
}
foreach (query("SELECT booking FROM financial_records WHERE (JSON_EXTRACT(data,'$.transfer_id') IS NOT NULL OR JSON_EXTRACT(data,'$.cash_offset_amount')>0) AND (JSON_EXTRACT(data,'$.disputed')=true OR JSON_EXTRACT(data,'$.refunded')>0 OR JSON_EXTRACT(data,'$.risk_hold')=true) ORDER BY updated DESC LIMIT 25")->fetchAll() as $b) {
    try {
        reconcileReversal($b['booking']);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $failed++;
    }
}
try{processSubscriptionDiscountDrafts();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo subscription discount worker: '.$e->getMessage());}
query('DELETE FROM access_tokens WHERE expires<?', [time() - 86400]);
query('DELETE FROM auth_attempts WHERE expires<?', [time() - 86400]);
echo 'Processed: ' . $processed . '; failed: ' . $failed . PHP_EOL;
