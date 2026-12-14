<?php
require_once __DIR__.'/money-chf.php';
require_once __DIR__.'/communications-template210.php';
// Transactional mail: allowlisted snapshots, inline styles and a plain-text equivalent.
function mailCopy(string $language):array {
 static $all=null;$all??=json_decode(file_get_contents(__DIR__.'/email-i18n.json'),true,512,JSON_THROW_ON_ERROR);
 return $all[$language]??$all['de'];
}
function mailEscape(mixed $value):string {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function mailOrigin(string $origin):string {
 $p=parse_url($origin);if(!$p||!in_array($p['scheme']??'',['https','http'],true)||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment']))throw new InvalidArgumentException('Invalid email origin');
 if($p['scheme']==='http'&&!in_array($p['host'],['localhost','127.0.0.1','[::1]'],true))throw new InvalidArgumentException('HTTPS required for email origin');
 return rtrim($origin,'/');
}
function mailDate(string $date):string {
 try{return (new DateTimeImmutable($date))->setTimezone(new DateTimeZone('Europe/Zurich'))->format('d.m.Y · H:i');}catch(Throwable $e){return '';}
}
function mailBookingSnapshot(array $b,string $owner,string $language,array $catalog=[]):array {
 $d=json_decode($b['data']??'{}',true)?:[];$customer=($b['customer']??'')===$owner;
 $provider=in_array($owner,[$b['provider']??null,$b['offered']??null],true);
 // A previous provider may receive cancellation/reassignment notices, but no booking details.
 if(!$customer&&!$provider)return [];
 $t=mailCopy($language);$service=$b['service']??'';
 $name=$catalog['names'][$language]??$catalog['names']['de']??$t['service_'.$service]??$t['service'];
 $snapshot=['reference'=>$b['id'],'service'=>$name,'date'=>mailDate($b['date']??''),'postcode'=>$b['postcode']??'','hours'=>!empty($d['duration_pending'])?'':($d['hours']??'')];
 $w=$d['time_window']??null;
 if(is_array($w)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$w['day']??'')&&preg_match('/^\d{2}:\d{2}$/',$w['from']??'')&&preg_match('/^\d{2}:\d{2}$/',$w['to']??'')){
  $snapshot['date']=substr($w['day'],8,2).'.'.substr($w['day'],5,2).'.'.substr($w['day'],0,4).' · '.$w['from'].'–'.$w['to'];$snapshot['window']=true;
 }
 if($customer&&($b['status']??'')==='completion'&&!empty($d['auto_confirm_at'])&&empty($d['completion_hold']))$snapshot['deadline']=mailDate('@'.(int)($d['auto_confirm_at']/1000));
 // Do not expose customer gross amounts, commission or contact details in provider email.
 return $snapshot;
}
function enqueueEventMail(string $owner,string $booking,string $kind,?string $accessUrl=null):void {
 if(!featuresReady()||(function_exists('rules210')&&!empty(rules210('general')['test_mode'])))return;
 $p=query('SELECT data FROM profiles WHERE id=?',[$owner])->fetchColumn();$p=$p?json_decode($p,true):[];
 $language=in_array($p['language']??'',['de','en','es','fr','it'],true)?$p['language']:'de';
 $b=$booking?query('SELECT * FROM bookings WHERE id=?',[$booking])->fetch():false;
 $payload=['template'=>2,'event'=>$kind,'language'=>$language,'name'=>$p['name']??'','body'=>'','auth'=>in_array($kind,['reset','verify'],true),'booking'=>[],'provider'=>false];
 if($b){$catalog=query('SELECT data FROM service_catalog WHERE id=?',[$b['service']])->fetchColumn();$payload['booking']=mailBookingSnapshot($b,$owner,$language,$catalog?json_decode($catalog,true):[]);$payload['provider']=$b['customer']!==$owner;}
 if($b)$payload=refreshBookingMailAmounts($payload,$owner,$b);
 if($accessUrl!==null){$payload['access_url']=$accessUrl;$payload['expires_at']=time()+1800;}
 $t=mailCopy($language);$payload['subject']='FavoraGo · '.($t[$kind.'Title']??$t['updateTitle']);
 query('INSERT INTO mail_queue(id,owner,payload,created) VALUES(?,?,?,?)',[uid(),$owner,json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),nowms()]);
}
// Revalidate queued amounts against the recipient and raw booking before delivery.
function refreshBookingMailAmounts(array $payload,string $owner,?array $booking=null):array {
 $reference=$payload['booking']['reference']??null;
 if(($payload['template']??0)!==2||!$reference)return $payload;
 $b=$booking??query('SELECT * FROM bookings WHERE id=?',[$reference])->fetch();
 unset($payload['booking']['amount'],$payload['booking']['netAmount'],$payload['booking']['paidAmount']);
 if(!$b)return $payload;
 $customer=($b['customer']??null)===$owner;
 $provider=!$customer&&in_array($owner,[$b['provider']??null,$b['offered']??null],true);
 $payload['provider']=!$customer;
 if(!$customer&&!$provider){$payload['booking']=[];return $payload;}
 $d=json_decode($b['data'],true)?:[];$kind=$payload['event']??'';
 if(!in_array($kind,['paid','offered','confirmed','pending','quote_sent'],true))return $payload;
 if($provider){$amount=providerNet($d);$field='netAmount';}
 else {
  $payment=query('SELECT amount,status FROM payments WHERE booking=?',[$reference])->fetch();
  if($payment&&$payment['status']==='paid'){$amount=(int)$payment['amount']/100;$field='paidAmount';}
  elseif($kind==='paid')return $payload;
  else {$amount=$kind==='quote_sent'?($d['quote']['amount']??null):($d['estimate']??null);if($kind==='quote_sent'&&is_numeric($amount)){require_once __DIR__.'/subscription-discount.php';$quoted=applyOneOffDiscount(array_replace($d,['estimate'=>$amount]));$amount=$quoted['estimate'];}$field='amount';}
 }
 if(is_numeric($amount)&&$amount>0)$payload['booking'][$field]=formatSwissFrancs((float)$amount,true,$payload['language']??'de');
 return $payload;
}
function isLegacyGenericMail(array $payload):bool {
 if(($payload['template']??0)===2||!empty($payload['auth']))return false;
 $body=preg_replace('/\s+/u',' ',trim((string)($payload['body']??'')));
 return strcasecmp($body,'Your booking has an update. Open FavoraGo to view the details.')===0;
}
function renderTransactionalMail(array $payload,array $profile,array $user,array $config):array {
 $lang=$payload['language']??$profile['language']??'de';if(!in_array($lang,['de','en','es','fr','it'],true))$lang='de';$t=mailCopy($lang)+communicationCopy210($lang);$origin=mailOrigin($config['origin']);
 $event=$payload['event']??'update';$auth=in_array($event,['reset','verify'],true)||!empty($payload['auth'])||str_contains($payload['body']??'','#security?');
 $provider=!empty($payload['provider']);$key=$event;
 if($provider)$key=['offered'=>'providerOffer','completion'=>'providerCompletion','completed'=>'providerCompleted','pending'=>'update','cancelled'=>'providerCancelled'][$event]??$event;
 if(in_array($event,['packageScheduleReview','packageInvoiceReview'],true))$key='packageReview';
 $title=$t[$key.'Title']??$t['updateTitle'];$intro=$t[$key.'Body']??$t['updateBody'];
 $route=str_starts_with($event,'withdrawal')?'earnings':($event==='supportReply'?'help':(str_starts_with($event,'package')?'wallet':($provider&&$event==='offered'?'jobs':'bookings')));
 if($event==='welcome210'||$event==='document210')$route='account';
 $url=$origin.'/#'.$route;$action=$t['open'];$legacy=($payload['template']??0)!==2;
 if($legacy&&isLegacyGenericMail($payload)){
  // Old queue rows have no event/booking identity. Never guess a reservation or send the old English placeholder.
  $title=$t['legacyUpdateTitle'];$intro=$t['legacyUpdateBody'];$url=$origin.'/#notifications';$action=$t['viewNotifications'];
 }elseif($legacy){
  // Preserve pending legacy text and authentication links without interpreting user HTML.
  $title=preg_replace('/^FavoraGo\s*·\s*/u','',preg_replace('/[\r\n]+/',' ',(string)($payload['subject']??$title)));$intro=str_replace('\\n',"\n",$payload['body']??$intro);
  if($auth&&preg_match('~https?://[^\s]+~',$intro,$m))$payload['access_url']=$m[0];
 }
 if($auth){$candidate=$payload['access_url']??'';if(!str_starts_with($candidate,$origin.'/#security?')||preg_match('/[\r\n]/',$candidate))throw new InvalidArgumentException('Invalid access link');$url=$candidate;$action=$t[$event.'Title']??$t['open'];}
 $name=$payload['name']??$user['name']??'';$hello=$t['hello'].($name!==''?' '.$name:'').',';
 $rows=[];$b=$payload['booking']??[];
 if(!$auth&&!$legacy&&function_exists('rules210')){
  [$title,$intro]=communicationText210($key,$lang,$title,$intro,['name'=>$name,'service'=>$b['service']??'','date'=>$b['date']??''],rules210('communications'));
 }
 if($provider){unset($b['amount'],$b['paidAmount']);}else{unset($b['netAmount']);}
 foreach(['reference'=>'reference','service'=>'service','date'=>'date','postcode'=>'area','hours'=>'duration','deadline'=>'deadline','amount'=>'amount','netAmount'=>'netAmount','paidAmount'=>'paidAmount'] as $field=>$label){if(isset($b[$field])&&$b[$field]!=='')$rows[]=[$t[$label],(string)$b[$field].($field==='date'?' · '.$t[!empty($b['window'])?'window':'exact']:'')];}
 $plain=$hello."\n\n".$title."\n\n".$intro."\n\n";
 $table='';foreach($rows as [$label,$value]){$plain.=$label.': '.$value."\n";$table.='<tr><td style="padding:12px 16px;border-bottom:1px solid #e4ebf1;color:#526579;font-size:13px;vertical-align:top;width:38%">'.mailEscape($label).'</td><td style="padding:12px 16px;border-bottom:1px solid #e4ebf1;color:#16334c;font-size:14px;word-break:break-word">'.mailEscape($value).'</td></tr>';}
 $note=$auth?$t['security']:$t['footer'];
 $plain.="\n".$action.': '.$url."\n\n".$note."\n\n".$t['help'].': '.$origin.'/#help'.(!$auth?"\n".$t['settings'].': '.$origin.'/#account':'');
 $e=fn($v)=>mailEscape($v);
 $html='<!doctype html><html lang="'.$e($lang).'"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$e($title).'</title></head><body style="margin:0;padding:0;background:#f2f6fa;font-family:Arial,Helvetica,sans-serif;color:#16334c"><div style="display:none;max-height:0;overflow:hidden;mso-hide:all">'.$e($intro).'</div><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f2f6fa"><tr><td align="center" style="padding:28px 12px"><table role="presentation" width="600" cellspacing="0" cellpadding="0" style="width:100%;max-width:600px;background:#ffffff;border:1px solid #dce6ef;border-radius:18px;overflow:hidden"><tr><td style="height:5px;background:#079bc8;font-size:0;line-height:0">&nbsp;</td></tr><tr><td style="padding:28px 28px 18px"><img src="cid:favorago-logo" width="158" alt="FavoraGo" style="display:block;border:0;width:158px;max-width:100%;height:auto"></td></tr><tr><td style="padding:8px 28px 28px"><p style="font-size:15px;line-height:1.6;margin:0 0 16px">'.$e($hello).'</p><h1 style="font-size:26px;line-height:1.25;letter-spacing:-0.5px;color:#103e65;margin:0 0 16px">'.$e($title).'</h1><p style="font-size:16px;line-height:1.7;color:#476078;margin:0 0 24px">'.nl2br($e($intro)).'</p>'.($table?'<table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e4ebf1;border-radius:10px;background:#f8fbfd;margin:0 0 26px">'.$table.'</table>':'').'<table role="presentation" cellpadding="0" cellspacing="0"><tr><td bgcolor="#075bb5" style="border-radius:8px"><a href="'.$e($url).'" style="display:inline-block;padding:15px 24px;border:1px solid #075bb5;border-radius:8px;color:#ffffff;text-decoration:none;font-weight:bold;font-size:15px">'.$e($action).'</a></td></tr></table><p style="font-size:12px;line-height:1.7;color:#617487;margin:24px 0 0;overflow-wrap:anywhere;word-break:break-word">'.$e($note).'</p>'.($auth?'<p style="font-size:12px;word-break:break-all"><a href="'.$e($url).'" style="color:#075bb5">'.$e($url).'</a></p>':'').'</td></tr><tr><td style="padding:22px 28px;background:#edf7f3;border-top:1px solid #d7e9e1;font-size:13px;line-height:1.8"><strong style="color:#075bb5">Favora<span style="color:#257b31">Go</span></strong><br><a href="'.$e($origin.'/#help').'" style="color:#075bb5;text-decoration:underline">'.$e($t['help']).'</a>'.(!$auth?' &nbsp;·&nbsp; <a href="'.$e($origin.'/#account').'" style="color:#075bb5;text-decoration:underline">'.$e($t['settings']).'</a>':'').'</td></tr></table></td></tr></table></body></html>';
 return ['subject'=>'FavoraGo · '.preg_replace('/[\r\n]+/',' ',$title),'html'=>$html,'text'=>$plain,'auth'=>$auth];
}
