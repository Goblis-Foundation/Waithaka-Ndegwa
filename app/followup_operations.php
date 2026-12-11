<?php
declare(strict_types=1);

/** Read-only follow-through over the personal site's authoritative delivery and
 * payment records. No retry, publish, checkout, settlement, message or API call.
 * Legacy payment timestamps use the application's +03:00 database session;
 * publishing and newsletter timestamps are explicitly UTC. */
function followup_delivery_exception(array $r,int $now):?array {
 $id=(int)($r['id']??0);$package=(int)($r['package_id']??0);$state=$r['status']??'';
 if($id<1||$package<1||in_array($state,['published','cancelled'],true))return null;
 $scheduled=followup_utc_timestamp($r['scheduled_at']??null);$next=followup_utc_timestamp($r['next_check_at']??null);$locked=followup_utc_timestamp($r['locked_at']??null);
 $critical=false;$reason='';
 if(in_array($state,['failed','reconnect','ambiguous'],true)){
  $critical=true;$reason=match($state){'ambiguous'=>'Delivery outcome is uncertain. Check the existing provider receipt; never blindly publish again.','reconnect'=>'The saved delivery needs its authorised connection reviewed.',default=>'The original delivery failed; inspect its existing record before deciding how to recover.'};
 }elseif(in_array($state,['processing','delivered'],true)){
  $critical=($next!==null&&$next<=$now-900)||($next===null&&($locked??$scheduled??0)<=$now-3600);
  $reason='Accepted or processing is not evidence of completed publication. '.($critical?'Verification is overdue.':'Verification remains pending.');
 }elseif(in_array($state,['scheduled','assisted','reminder_queued','reminder_sent'],true)){
  $critical=$scheduled===null||$scheduled<=$now-900;
  if(!$critical&&$state==='scheduled'&&$scheduled>$now+259200)return null;
  $reason=$scheduled===null?'The saved publication time is unavailable.':($critical?'Scheduled publication remains unverified past its slot.':'Scheduled or assisted delivery still needs follow-through.');
  if($state==='reminder_sent')$reason.=' A reminder is not publication evidence.';
 }else{$reason='Unrecognised local delivery state; inspect the original job.';$critical=true;}
 if($scheduled!==null)$reason.=' Original slot: '.gmdate('Y-m-d H:i',$scheduled).' UTC.';
 return ['kind'=>'publishing delivery','title'=>'Delivery #'.$id.' · '.mb_substr((string)($r['title']??'Publication'),0,180).' · '.mb_substr((string)($r['channel_name']??'Channel'),0,60),'entity'=>'personal','reason'=>$reason,'url'=>'/write/publishing/'.$package,'critical'=>$critical,'due_sort'=>$next??$scheduled??PHP_INT_MAX];
}
function followup_newsletter_exception(array $r,int $now):?array {
 $id=(int)($r['id']??0);$state=$r['status']??'';if($id<1)return null;
 $failed=(int)($r['failed']??0);$ambiguous=(int)($r['ambiguous']??0);$remaining=(int)($r['remaining']??0);$at=followup_utc_timestamp($r['scheduled_at']??null);
 $critical=$failed>0||$ambiguous>0;$parts=[];
 if($failed)$parts[]=$failed.' failed delivery record(s).';
 if($ambiguous)$parts[]=$ambiguous.' uncertain delivery record(s); do not automatically resend.';
 if(in_array($state,['scheduled','sending','paused'],true)){
  $late=$at===null||$at<=$now-900;$critical=$critical||$late;
  $parts[]=ucfirst($state).' edition; '.$remaining.' delivery record(s) pending or queued.';
  if($late)$parts[]='Original scheduled release requires review.';
 }elseif($state==='completed'&&$remaining>0){$critical=true;$parts[]='Processing marked complete but pending or queued records remain.';}
 if(!$parts)return null;
 if($at!==null)$parts[]='Original slot: '.gmdate('Y-m-d H:i',$at).' UTC.';
 return ['kind'=>'newsletter delivery','title'=>'Edition #'.$id.' · '.mb_substr((string)($r['title']??'Newsletter'),0,180),'entity'=>'personal','reason'=>implode(' ',$parts).' Provider acceptance is not confirmed recipient delivery.','url'=>'/write/newsletter/'.$id.'/report','critical'=>$critical,'due_sort'=>$at??PHP_INT_MAX];
}
function followup_payment_timestamp(mixed $v):?int {
 if(!is_string($v)||$v==='')return null;
 $d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$v,new DateTimeZone('Africa/Nairobi'));
 return $d&&$d->format('Y-m-d H:i:s')===$v?$d->getTimestamp():null;
}
function followup_payment_exception(array $r,int $now):?array {
 $id=(int)($r['id']??0);if($id<1)return null;
 $state=$r['reconciliation_state']??null;$status=$r['status']??'';$method=$r['method']??'';
 $next=followup_payment_timestamp($r['next_attempt_at']??null);$created=followup_payment_timestamp($r['created_at']??null);
 $reason='';$urgent=false;
 if($state==='review'){$reason='Payment evidence or provider identity needs review.';$urgent=true;}
 elseif($state==='reversed'){$reason='A verified reversal is retained. Review the financial record and any associated receipt if needed; this does not establish an outstanding refund obligation.';}
 elseif($state==='retry'){$reason='A verification attempt remains unconfirmed.';$urgent=$next===null||$next<=$now-900;}
 elseif($status==='completed'){
  if($state!=='verified'||($r['provider_environment']??'')!=='live'){$reason='Completed local status lacks verified live reconciliation evidence.';$urgent=($r['provider_environment']??'')!=='sandbox';}
  elseif(($r['verification_level']??'')!=='amount_currency_status'){$reason='The ledger has limited verification. Review any separate statement-backed receipt before treating the contribution as fully reconciled.';}
 }elseif($state==='pending'&&$status==='pending'&&($created===null||$created<=$now-3600)&&($next===null||$next<=$now-900)){
  $reason='Pending checkout verification is overdue. This is not evidence of money received or a debt owed.';$urgent=true;
 }
 if($reason==='')return null;
 return ['kind'=>'payment reconciliation','title'=>'Contribution #'.$id.' · '.(in_array($method,['paypal','pesapal','mpesa'],true)?$method:'payment'),'entity'=>'personal','reason'=>$reason,'url'=>'/write/payment-review?id='.$id,'critical'=>$urgent,'due_sort'=>$next??$created??PHP_INT_MAX];
}
function followup_monthly_exception(array $r,int $now):?array {
 $id=$r['id']??null;if(!is_string($id)||!preg_match('/^MONTHLY-[A-F0-9]{24}$/D',$id))return null;
 $state=$r['status']??'';$failed=max(0,(int)($r['failed_payments']??0));$review=!empty($r['review']);$notice=!empty($r['refresh_due']);$next=(int)($r['next_check']??0);
 $creationUnknown=$state==='CREATION_UNCONFIRMED'||($state==='CREATING'&&(int)($r['created']??0)<=$now-900);
 $closed=in_array($state,['CANCELLED','EXPIRED'],true);$stale=!$closed&&$next>0&&$next<=$now-900;
 if($closed&&!$review&&!$notice)return null;
 if(!$creationUnknown&&!$review&&!$notice&&!$stale&&$state!=='SUSPENDED'&&$failed===0)return null;
 $parts=[];if($creationUnknown)$parts[]='Original subscription setup outcome is uncertain; do not blindly create another subscription.';if($review)$parts[]='Saved refund or reversal notice requires review.';if($notice)$parts[]='Provider status refresh requested.';if($stale)$parts[]='Saved status check is overdue.';if($state==='SUSPENDED')$parts[]='Subscription suspended.';if($failed)$parts[]=$failed.' recorded failed payment(s).';
 return ['kind'=>'monthly support','title'=>'Subscription record '.$id,'entity'=>'personal','reason'=>implode(' ',$parts).' A mandate is not evidence that any instalment was paid.','url'=>'/write/monthly-support?id='.$id,'critical'=>$creationUnknown||$review||$stale||$state==='SUSPENDED'||$failed>0,'due_sort'=>$next>0?$next:PHP_INT_MAX];
}
function followup_operational_sources(int $uid,string $selected,int $now):array {
 $rows=[];$errors=[];
 if($uid<1||(int)(comm_config()['owner']??0)!==$uid||!in_array($selected,['all','personal'],true))return ['rows'=>$rows,'errors'=>$errors];
 $bounded=static function(array $found,int $limit,string $name)use(&$errors):array{if(count($found)>$limit){$errors[]=$name.' exceeds the '.$limit.'-record scan limit. Review its authoritative workspace.';return array_slice($found,0,$limit);}return $found;};
 try{
  $q=db()->prepare("SELECT j.id,j.status,j.scheduled_at,j.next_check_at,j.locked_at,p.id package_id,p.title,c.name channel_name FROM publishing_jobs j JOIN publishing_revisions r ON r.id=j.revision_id JOIN publishing_packages p ON p.id=r.package_id JOIN publishing_channels c ON c.id=j.channel_id WHERE j.status NOT IN ('published','cancelled') AND (j.status<>'scheduled' OR j.scheduled_at IS NULL OR j.scheduled_at<=?) ORDER BY j.scheduled_at,j.id LIMIT 1001");
  $q->execute([gmdate('Y-m-d H:i:s',$now+259200)]);
  foreach($bounded($q->fetchAll(),1000,'Publishing coverage')as$r)if($x=followup_delivery_exception($r,$now))$rows[]=$x;
 }catch(Throwable){$errors[]='Publishing delivery evidence unavailable.';}
 try{
  // Campaign-level aggregates avoid copying subscriber details or generating
  // one additional reminder per recipient.
  $q=db()->query("SELECT c.id,c.title,c.status,c.scheduled_at,COALESCE(SUM(d.status='failed'),0) failed,COALESCE(SUM(d.status='ambiguous'),0) ambiguous,COALESCE(SUM(d.status IN ('pending','queued')),0) remaining FROM newsletter_campaigns c LEFT JOIN newsletter_deliveries d ON d.campaign_id=c.id GROUP BY c.id,c.title,c.status,c.scheduled_at HAVING c.status IN ('scheduled','sending','paused') OR failed>0 OR ambiguous>0 OR (c.status='completed' AND remaining>0) ORDER BY c.scheduled_at,c.id LIMIT 501");
  foreach($bounded($q->fetchAll(),500,'Newsletter coverage')as$r)if($x=followup_newsletter_exception($r,$now))$rows[]=$x;
 }catch(Throwable){$errors[]='Newsletter delivery evidence unavailable.';}
 try{
  $local=static fn(int $t)=>(new DateTimeImmutable('@'.$t))->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('Y-m-d H:i:s');
  $q=db()->prepare("SELECT c.id,c.method,c.status,c.created_at,r.state reconciliation_state,r.provider_environment,r.verification_level,r.next_attempt_at FROM contributions c LEFT JOIN payment_reconciliation r ON r.contribution_id=c.id WHERE r.state IN ('review','retry','reversed') OR (c.status='completed' AND (COALESCE(r.state,'')<>'verified' OR COALESCE(r.provider_environment,'')<>'live' OR COALESCE(r.verification_level,'')<>'amount_currency_status')) OR (c.status='pending' AND r.state='pending' AND (c.created_at IS NULL OR c.created_at<=?) AND (r.next_attempt_at IS NULL OR r.next_attempt_at<=?)) ORDER BY CASE WHEN r.state='review' THEN 0 WHEN r.state='retry' THEN 1 WHEN r.state='reversed' THEN 3 ELSE 2 END,c.id LIMIT 1001");$q->execute([$local($now-3600),$local($now-900)]);
  foreach($bounded($q->fetchAll(),1000,'Payment reconciliation coverage')as$r)if($x=followup_payment_exception($r,$now))$rows[]=$x;
 }catch(Throwable){$errors[]='Contribution reconciliation evidence unavailable.';}
 try{
  foreach(comm_records('giving.monthly.record',2000)as$r)if($x=followup_monthly_exception($r,$now))$rows[]=$x;
 }catch(Throwable){$errors[]='Monthly support status unavailable.';}
 try{
  $pending=0;$earliest=PHP_INT_MAX;
  foreach(comm_records('wise.event',2000)as$r)if(empty($r['test'])&&($r['status']??'')==='awaiting reconciliation'){$pending++;$earliest=min($earliest,(int)($r['received']??PHP_INT_MAX));}
  if($pending)$rows[]=['kind'=>'Wise notification evidence','title'=>$pending.' retained notification(s) awaiting reconciliation','entity'=>'personal','reason'=>'Signed balance notifications are not verified contributions. Inspect the receiving account and original event records. This inventory may include already reviewed notifications; no automatic receipt or payment recognition.','url'=>'/write/wise','critical'=>false,'due_sort'=>$earliest];
 }catch(Throwable){$errors[]='Wise event evidence unavailable.';}
 return ['rows'=>$rows,'errors'=>$errors];
}
/** Exact minimal local contribution view, owner only. No payment mutation. */
function followup_payment_dispatch(string $path):bool {
 if($path!=='/write/payment-review')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);echo 'Owner access required.';return true;}
 $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if($id===false){not_found();return true;}
 $q=db()->prepare('SELECT c.id,c.reference,c.method,c.amount,c.currency,c.status,c.created_at,r.state reconciliation_state,r.provider_environment,r.verification_level,r.attempts,r.last_checked_at,r.verified_at,r.next_attempt_at FROM contributions c LEFT JOIN payment_reconciliation r ON r.contribution_id=c.id WHERE c.id=?');$q->execute([$id]);$record=$q->fetch();
 if(!$record){not_found();return true;}
 render_write('payment_review',['writeTitle'=>'Payment reconciliation record','paymentRecord'=>$record,'paymentException'=>followup_payment_exception($record,time())]);return true;
}
