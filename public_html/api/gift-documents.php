<?php
require_once __DIR__.'/money-chf.php';
function giftCopy(string $lang):array {static $all=null;$all??=json_decode(file_get_contents(__DIR__.'/gift-i18n.json'),true);return $all[$lang]??$all['de'];}
function giftEscape(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function giftMessageBody(string $message):string {
 $body=trim($message);do{$changed=false;foreach(['de','es','en','fr','it'] as $lang){$tag=giftCopy($lang)['brandTagline'];if(str_ends_with($body,$tag)){$body=rtrim(substr($body,0,-strlen($tag)));$changed=true;}}}while($changed);return $body;
}
function giftSignedMessage(string $message,string $lang):string {return ($body=giftMessageBody($message))!==''?$body."\n\n".giftCopy($lang)['brandTagline']:giftCopy($lang)['brandTagline'];}
function giftPdfEngine():void {$path=dirname(__DIR__,2).'/favorago-private/pdf-engine/dompdf/autoload.inc.php';if(!is_file($path)||!extension_loaded('dom')||!extension_loaded('mbstring'))throw new RuntimeException('documentSetupRequired');require_once $path;}
function giftPdfIcon(string $name,int $size=18):string {
 $paths=[
 'heart'=>'<path fill="#168451" d="M12 21 3 12C-3 5 6-2 12 5 18-2 27 5 21 12Z"/>',
 'cake'=>'<path fill="#e4f3ec" stroke="#168451" stroke-width="1.5" d="M3 11h18v10H3z"/><path fill="none" stroke="#0866b1" stroke-width="1.5" d="M2 21h20M3 15q3 3 6 0 3 3 6 0 3 3 6 0M7 11V7m5 4V7m5 4V7"/><path fill="#e6aa42" d="m7 2-2 3q2 3 4 0Zm5 0-2 3q2 3 4 0Zm5 0-2 3q2 3 4 0Z"/>',
 'home'=>'<path fill="#e4f3ec" stroke="#168451" stroke-width="1.5" stroke-linejoin="round" d="m2 11 10-9 10 9-3 0v10H5V11Z"/><path fill="#0866b1" d="M10 14h4v7h-4z"/>',
 'thanks'=>'<path fill="#edf5fb" stroke="#0866b1" stroke-width="1.4" stroke-linejoin="round" d="m2 20 7-8 2-9q1-2 2 0l2 9 7 8-6 3-4-7-4 7Z"/><path stroke="#168451" stroke-width="1.5" d="M12 5v11"/>',
 'gift'=>'<path fill="#e5f4eb" d="M3 9h18v12H3z"/><g fill="none" stroke="#168451" stroke-width="1.6" stroke-linejoin="round"><path d="M2 6h20v5H2zM4 11v10h16V11M12 6v15"/><path d="M12 6C1 7 6-4 12 6Zm0 0c11 1 6-10 0 0Z"/></g>'
 ];
 $svg='<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24">'.($paths[$name]??$paths['gift']).'</svg>';
 return '<img width="'.$size.'" height="'.$size.'" style="vertical-align:middle" alt="" src="data:image/svg+xml;base64,'.base64_encode($svg).'">';
}
function giftPdfMessage(string $message):string {
 $html=giftEscape(giftMessageBody($message));
 foreach(['❤️'=>'heart','💚'=>'heart','❤'=>'heart','🎂'=>'cake','🏡'=>'home','🙏'=>'thanks','🎁'=>'gift'] as $symbol=>$icon)$html=str_replace($symbol,giftPdfIcon($icon,15),$html);
 return nl2br($html,false);
}
function giftPdfHtml(array $row,?string $lang=null):string {global $cfg;
 $d=json_decode($row['data'],true);
 // Only a manual download overrides the language stored at purchase.
 if(!in_array($lang,['de','en','es','fr','it'],true))$lang=$d['lang']??'de';
 $amount=formatSwissFrancs((int)$row['amount']/100,true,$lang);
 $amountHtml=str_replace('CHF','<span class="currency">CHF</span>',giftEscape($amount));
 $t=giftCopy($lang);$e=fn($v)=>giftEscape((string)$v);$code=giftOpen($row['secret']);
 $logo=dirname(__DIR__).'/favorago-logo-horizontal.png';$image=is_file($logo)?'<img width="184" src="data:image/png;base64,'.base64_encode(file_get_contents($logo)).'">':'<strong style="font-size:24px;color:#0866b1">FavoraGo</strong>';
 $test=str_contains($cfg['stripe_secret']??'','_test_');$message=giftPdfMessage($d['message']);$long=mb_strlen($d['message'])>350;
 $html='<html><head><meta charset="UTF-8"><style>
 @page{margin:28px 34px 112px}body{font-family:DejaVu Sans,sans-serif;color:#173c55;font-size:10px;line-height:1.45}table{border-collapse:collapse;width:100%}td{vertical-align:top}.header td{vertical-align:middle;padding-bottom:17px}.header .right{text-align:right;color:#527d6d;font-size:9px;letter-spacing:1px}.hero{background:#103c59;border-radius:17px;padding:23px 26px;color:#fff}.eyebrow{font-size:9px;letter-spacing:2px;color:#bde7cd;text-transform:uppercase}h1{font-size:23px;line-height:1.25;margin:9px 0 0;font-weight:bold}.value{width:195px;text-align:right;vertical-align:middle}.amount{display:inline-block;font-size:32px;font-weight:bold;line-height:1.25;white-space:nowrap;color:#ffffff;background:#1c5875;padding:12px 14px;border:1px solid #56899d;border-radius:12px}.currency{font-size:24px;font-weight:bold;color:#d5f5e1}.badges{font-size:9px;margin-top:18px;color:#dceee8}.personal{padding:19px 23px;background:#f3f8f6;border:1px solid #dbe9e1;border-radius:14px;margin-top:14px}.names td{width:50%;padding-bottom:10px}.label{font-size:8px;letter-spacing:1px;color:#5b8074;text-transform:uppercase}.name{font-size:13px;font-weight:bold;word-wrap:break-word;margin-top:3px}.message{font-size:'.($long?'10':'11').'px;line-height:1.6;word-wrap:break-word}.signature{font-size:10px;font-weight:bold;color:#15734c;border-top:1px solid #ccded4;padding-top:10px;margin-top:12px}.redeem{border:1px solid #cbdce8;border-radius:12px;padding:15px 20px;margin-top:14px;background:#f8fbfe;text-align:center}.code{font-family:DejaVu Sans Mono,monospace;font-weight:bold;font-size:13px;letter-spacing:1px;color:#135b87;margin:7px 0}.redeem .label{color:#57778c}.balance-note{font-size:8px;color:#69818f;margin-top:5px}.steps{margin-top:18px}.steps td{width:33.33%;padding:0 12px 0 0}.number{color:#168451;font-size:12px;font-weight:bold}.step-title{font-size:9px;font-weight:bold;margin:4px 0}.step-text{font-size:8px;color:#627d8c}.footer{position:fixed;bottom:-86px;left:0;right:0;height:74px;border-top:1px solid #dce5eb;margin-top:0;padding-top:10px;color:#6b818e;font-size:7px;line-height:1.5}.footer .brandline{font-size:8px;color:#214e66;margin-top:8px}.test{background:#fff3cc;color:#785d12;padding:6px 10px;font-size:8px;text-align:center;border-radius:6px;margin-bottom:10px}
 </style></head><body>'.($test?'<div class="test">'.$e($t['test']).'</div>':'').'<table class="header"><tr><td>'.$image.'</td><td class="right">'.giftPdfIcon('gift',30).'<br>'.$e($t['gifts']).'</td></tr></table><div class="hero"><table><tr><td><div class="eyebrow">'.$e($t['gifts']).'</div><h1>'.$e($t['hero']).'</h1></td><td class="value"><div class="amount">'.$amountHtml.'</div></td></tr></table><div class="badges">'.$e($t['noExpiry']).' &nbsp; / &nbsp; '.$e($t['split']).'</div></div><div class="personal"><table class="names"><tr><td><div class="label">'.$e($t['for']).'</div><div class="name">'.$e($d['recipient']).'</div></td><td><div class="label">'.$e($t['from']).'</div><div class="name">'.$e($d['sender']).'</div></td></tr></table>'.($message!==''?'<div class="message">'.$message.'</div>':'').'<div class="signature">'.$e($t['brandTagline']).'</div></div><div class="redeem"><div class="label">'.$e($t['code']).'</div><div class="code">'.$e($code).'</div><div class="balance-note">'.$e($t['balanceNote']).'</div></div><table class="steps"><tr>';
 for($i=1;$i<=3;$i++)$html.='<td><div class="number">0'.$i.'</div><div class="step-title">'.$e($t['pdfStep'.$i]).'</div><div class="step-text">'.$e($t['pdfStep'.$i.'Help']).'</div></td>';
 return str_replace('<body>','<body><div class="footer">'.$e($t['termsText']).'<div class="brandline">FavoraGo · favorago.ch · General Herzog-Strasse 41, 5600 Lenzburg</div></div>',$html).'</tr></table></body></html>';
}
function giftPdf(array $row,?string $lang=null):string {
 giftPdfEngine();$options=new Dompdf\Options();$options->set('isRemoteEnabled',false);$options->set('isPhpEnabled',false);$options->set('isJavascriptEnabled',false);
 $pdf=new Dompdf\Dompdf($options);$pdf->setPaper('A4');$pdf->loadHtml(giftPdfHtml($row,$lang),'UTF-8');$pdf->render();return $pdf->output();
}
function giftMailSetup():array {global $cfg;
 $autoload=dirname(__DIR__,2).'/favorago-private/vendor/autoload.php';if(is_file($autoload)){try{require_once $autoload;}catch(Throwable $e){error_log('FavoraGo gift mail: mailer dependency unavailable');}}
 $smtp=!empty($cfg['smtp_host'])&&!empty($cfg['smtp_user'])&&!empty($cfg['smtp_password'])&&!empty($cfg['smtp_from']);
 return ['smtp'=>$smtp,'mailer'=>class_exists('PHPMailer\\PHPMailer\\PHPMailer'),'pdf'=>is_file(dirname(__DIR__,2).'/favorago-private/pdf-engine/dompdf/autoload.inc.php')&&extension_loaded('dom')&&extension_loaded('mbstring')];
}
function giftMailError(Throwable $e,string $stage):string {
 if($stage==='pdf')return 'mailPdfError';$text=strtolower($e->getMessage());
 if(str_contains($text,'authenticat'))return 'mailAuthError';
 if(str_contains($text,'connect')||str_contains($text,'timed out')||str_contains($text,'timeout'))return 'mailConnectionError';
 if(str_contains($text,'address')||str_contains($text,'recipient'))return 'mailAddressError';
 return 'mailSendError';
}
function giftDeliverPending(?string $card=null,?string $target=null):array {global $cfg;
 $result=['sent'=>0,'failed'=>0,'queued'=>0];
 if(function_exists('rules210')&&!empty(rules210('general')['test_mode']))return $result+['error'=>'mailSetup'];
 $setup=giftMailSetup();
 if(in_array(false,$setup,true)){error_log('FavoraGo gift mail: mailSetup');return $result+['error'=>'mailSetup'];}

 foreach(['gift_deliveries'=>false,'gift_buyer_deliveries'=>true] as $queue=>$buyer){if($target!==null&&$target!==($buyer?'buyer':'recipient'))continue;
 $args=$card?[$card]:[];$where=$card?' AND g.id=?':'';
 foreach(query("SELECT g.* FROM gift_cards g JOIN $queue m ON m.card=g.id WHERE m.status='pending' AND m.attempts<5 AND g.status='active'$where ORDER BY m.updated LIMIT 15",$args)->fetchAll() as $row){
 $lock='fg-gift-mail-'.($buyer?'b-':'r-').$row['id'];if((int)query('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()!==1){$result['queued']++;continue;}
 $stage='mail';try{
 $delivery=query("SELECT * FROM $queue WHERE card=?",[$row['id']])->fetch();$fresh=query('SELECT * FROM gift_cards WHERE id=?',[$row['id']])->fetch();
 if(!$delivery||$delivery['status']!=='pending'||(int)$delivery['attempts']>=5||!$fresh||$fresh['status']!=='active')continue;
 $row=$fresh;query("UPDATE $queue SET attempts=attempts+1,updated=? WHERE card=?",[nowms(),$row['id']]);
 $stage='pdf';$attachment=giftPdf($row);$stage='mail';
 $d=json_decode($row['data'],true);$t=giftCopy($d['lang']);$mail=new PHPMailer\PHPMailer\PHPMailer(true);$mail->isSMTP();$mail->Timeout=15;$mail->Timelimit=30;$mail->Host=$cfg['smtp_host'];$mail->Port=$cfg['smtp_port']??587;$mail->SMTPAuth=true;$mail->Username=$cfg['smtp_user'];$mail->Password=$cfg['smtp_password'];$mail->SMTPSecure=(int)$mail->Port===465?'ssl':'tls';$mail->CharSet='UTF-8';$mail->setFrom($cfg['smtp_from'],'FavoraGo');$mail->addAddress($buyer?$d['buyer_email']:$d['email'],$buyer?$d['sender']:$d['recipient']);$mail->MessageID='<gift-'.($buyer?'buyer-':'').$row['id'].'@favorago.ch>';$mail->Subject=$buyer?$t['buyerSubject']:$t['emailSubject'];$mail->isHTML(true);$logo=dirname(__DIR__).'/favorago-logo-horizontal.png';$brand='<h2 style="color:#0866b1">FavoraGo</h2>';if(is_file($logo)){$mail->addEmbeddedImage($logo,'favorago-gift-logo','favorago-logo.png');$brand='<img src="cid:favorago-gift-logo" alt="FavoraGo" width="180" style="display:block;max-width:100%;height:auto;margin-bottom:24px">';}
 $e=fn($s)=>giftEscape((string)$s);$value=formatSwissFrancs((int)$row['amount']/100,true,$d['lang']);$mail->Body='<div style="background:#eff5f8;padding:28px;font-family:Arial,sans-serif;color:#173d58"><div style="max-width:600px;margin:auto;background:white;border-radius:18px;padding:32px">'.$brand.'<p>'.$e($t['for']).' '.$e($d['recipient']).'</p><h1>'.$e($t['hero']).'</h1><p style="font-size:38px;color:#15754e;font-weight:bold">'.$value.'</p><p>'.$e($buyer?$t['buyerIntro']:$t['emailIntro']).'</p><blockquote style="border-left:3px solid #64ad80;padding:12px;white-space:pre-wrap">'.$e(giftMessageBody($d['message'])).'<p style="font-weight:bold;color:#17744f;margin:12px 0 0">'.$e($t['brandTagline']).'</p></blockquote><p>'.$e($t['from']).' <b>'.$e($d['sender']).'</b></p><p>'.$e($t['noExpiry']).' · '.$e($t['split']).'</p><p>'.$e($t['useHelp']).'</p><a href="https://favorago.ch/#gifts?view=wallet" style="display:inline-block;background:#0866b1;color:white;padding:14px 20px;border-radius:10px;text-decoration:none">FavoraGo →</a></div></div>';
 $mail->AltBody=($buyer?$t['buyerIntro']:$t['emailIntro'])."\n".$value."\n".giftSignedMessage($d['message'],$d['lang'])."\n".$t['useHelp'];$mail->addStringAttachment($attachment,'FavoraGo_Gutschein.pdf','base64','application/pdf');$mail->send();$result['sent']++;query("UPDATE $queue SET status='sent',updated=?,last_error=NULL WHERE card=?",[nowms(),$row['id']]);
 }catch(Throwable $e){$result['failed']++;$error=giftMailError($e,$stage);query("UPDATE $queue SET status=IF(attempts>=5,'failed','pending'),updated=?,last_error=? WHERE card=?",[nowms(),$error,$row['id']]);error_log('FavoraGo gift mail '.$row['id'].' '.($buyer?'buyer':'recipient').': '.$error);}
 finally{query('SELECT RELEASE_LOCK(?)',[$lock]);}
 }}return $result;
}
