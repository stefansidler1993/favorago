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

recoverPaidDispatches();

if (workflowsReady()) { autoConfirmCompleted(nowms()); if (!empty($cfg['billing_enabled']) && !empty($cfg['stripe_secret'])) reconcileRecurringPackages(); }
try{refreshReferralRewards();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('FavoraGo referrals: '.$e->getMessage());}
foreach (query("SELECT * FROM mail_queue WHERE status='pending' AND attempts<5 ORDER BY created LIMIT 40")->fetchAll() as $m) {
    try {
        $u = query('SELECT id,email,name FROM users WHERE id=?', [$m['owner']])->fetch();
        if (!$u || security($u['id'])['closed']) {
            query("UPDATE mail_queue SET status='skipped' WHERE id=?", [$m['id']]);
            continue;
        }
        $data = json_decode($m['payload'], true);
        $p = query('SELECT data FROM profiles WHERE id=?', [$u['id']])->fetchColumn();
        $p = $p ? json_decode($p, true) : [];
        $isAuth = !empty($data['auth']) || str_contains($data['body'] ?? '', '#security?');
        if ($isAuth && !empty($data['expires_at']) && (int)$data['expires_at'] <= time()) {
            query("UPDATE mail_queue SET status='skipped',payload=? WHERE id=?", [json_encode(['subject' => $data['subject'], 'body' => '[expired]']), $m['id']]);
            continue;
        }
        if (!$isAuth && isset($p['notifications']) && !$p['notifications']) {
            query("UPDATE mail_queue SET status='skipped' WHERE id=?", [$m['id']]);
            continue;
        }
        if (empty($data['push_sent']) && !$isAuth && !empty($cfg['vapid_private_key']) && class_exists('Minishlink\\WebPush\\WebPush')) {
            $push = new Minishlink\WebPush\WebPush(['VAPID' => ['subject' => $cfg['vapid_subject'], 'publicKey' => $cfg['vapid_public_key'], 'privateKey' => $cfg['vapid_private_key']]]);
            foreach (query('SELECT * FROM push_devices WHERE owner=?', [$u['id']])->fetchAll() as $device) {
                $report = $push->sendOneNotification(Minishlink\WebPush\Subscription::create(json_decode($device['data'], true)), json_encode(['title' => 'FavoraGo', 'body' => 'You have an update in FavoraGo.', 'url' => '/#notifications']));
                if ($report->isSubscriptionExpired()) query('DELETE FROM push_devices WHERE id=?', [$device['id']]);
            }
            $data['push_sent'] = true;
            query('UPDATE mail_queue SET payload=? WHERE id=?', [json_encode($data), $m['id']]);
        }
        if (empty($data['email_sent'])) {
            if (empty($cfg['smtp_host']) || !class_exists('PHPMailer\\PHPMailer\\PHPMailer')) continue;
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

        query("UPDATE mail_queue SET status='sent',payload=? WHERE id=?", [json_encode(['subject' => $data['subject'], 'body' => '[delivered]']), $m['id']]);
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
