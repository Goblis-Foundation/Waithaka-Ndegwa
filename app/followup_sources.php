<?php
declare(strict_types=1);

/** Read-only projections of existing source-owned work. The register never
 * acknowledges, edits, sends or retries correspondence or applications. */
function followup_utc_timestamp(mixed $value):?int {
 if(!is_string($value)||$value==='')return null;
 $d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new DateTimeZone('UTC'));
 return $d&&$d->format('Y-m-d H:i:s')===$value?$d->getTimestamp():null;
}
function followup_enquiry_exception(array $row,int $now):?array {
 $id=(int)($row['id']??0);if($id<1||!in_array($row['status']??'',['new','in_review','waiting'],true))return null;
 $stamp=followup_utc_timestamp($row['next_action_at']??null);$reason='No next-action date recorded; review in the enquiry register.';
 if($stamp!==null){$reason=$stamp<=$now?'Follow-up is due or overdue.':'Scheduled follow-up.';$reason.=' Recorded time: '.gmdate('Y-m-d H:i',$stamp).' UTC.';}
 elseif(!empty($row['next_action_at']))$reason='Saved next-action date is invalid. Review the original enquiry.';
 if(!empty($row['next_action']))$reason.=' Next action: '.mb_substr((string)$row['next_action'],0,240);
 return ['kind'=>'website enquiry','title'=>'Enquiry #'.$id.' · '.str_replace('_',' ',$row['status']),'entity'=>'unassigned','reason'=>$reason,'url'=>'/write/readers/enquiries/'.$id,'critical'=>$stamp!==null?$stamp<=$now+259200:!empty($row['next_action_at'])||$row['status']==='new','due_sort'=>$stamp??PHP_INT_MAX];
}
function followup_application_exception(array $row,int $uid,int $now):?array {
 $id=$row['id']??null;if((int)($row['owner']??0)!==$uid||($row['capacity']??'')!=='individual'||!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id))return null;
 $status=$row['status']??'';if(!in_array($status,['submitted','shortlisted','awarded','declined','withdrawn'],true))return null;
 $due=(string)($row['next_review']??'');$action=(string)($row['next_action']??'');
 if($due===''&&$action===''&&!in_array($status,['submitted','shortlisted'],true))return null;
 $tz=new DateTimeZone('Africa/Nairobi');$local=(new DateTimeImmutable('@'.$now))->setTimezone($tz);$date=$local->format('Y-m-d');$soon=$local->modify('+3 days')->format('Y-m-d');
 $day=DateTimeImmutable::createFromFormat('!Y-m-d',$due,$tz);$valid=$day!==false&&$day->format('Y-m-d')===$due;
 $reason=$due===''?'No review date recorded.':(!$valid?'Invalid recorded review date.':($due<$date?'Review overdue.':($due===$date?'Review due today.':'Scheduled review.')).' Recorded review date: '.$due.' (Nairobi).');
 if($action!=='')$reason.=' Next action: '.mb_substr($action,0,240);
 return ['kind'=>'personal application','title'=>mb_substr((string)($row['title']??'Application'),0,200).' · '.$status,'entity'=>'personal','reason'=>$reason,'url'=>'/write/applications?id='.$id,'critical'=>$due!==''&&(!$valid||$due<=$soon),'due_sort'=>$valid?$day->getTimestamp():PHP_INT_MAX];
}
function followup_mail_exception(array $row,int $now):?array {
 $id=(int)($row['id']??0);$status=$row['status']??'';if($id<1||!in_array($status,['pending','sending','failed','ambiguous'],true))return null;
 $stamp=followup_utc_timestamp($row[$status==='sending'?'claimed_at':'available_at']??null);
 if(in_array($status,['pending','sending'],true)&&$stamp!==null&&$stamp>$now-900)return null;
 return ['kind'=>'correspondence delivery','title'=>'Outgoing email #'.$id.' · '.$status,'entity'=>'unassigned','reason'=>in_array($status,['ambiguous','sending'],true)?'Outcome not verified. Inspect provider evidence; do not automatically resend.':($status==='failed'?'Saved delivery failure; review the original record.':'Queue remains pending past its expected processing window.'),'url'=>'/write/correspondence?view=outgoing&q='.$id,'critical'=>true,'due_sort'=>$stamp??PHP_INT_MAX];
}
function followup_extra_sources(int $uid,string $selected,int $now):array {
 $rows=[];$errors=[];
 if($uid<1||(int)(comm_config()['owner']??0)!==$uid)return ['rows'=>$rows,'errors'=>$errors];
 if(in_array($selected,['all','unassigned'],true)){
  try{
   $q=db()->query("SELECT r.id,r.status,r.next_action,r.next_action_at FROM reader_enquiries r WHERE r.status IN ('new','in_review','waiting') AND NOT EXISTS(SELECT 1 FROM reader_enquiry_trash t WHERE t.enquiry_id=r.id) ORDER BY r.next_action_at IS NULL,r.next_action_at,r.id LIMIT 2001");
   $found=$q->fetchAll();if(count($found)>2000){$errors[]='Website enquiry coverage exceeds the 2,000-record scan limit. Review the enquiry register.';$found=array_slice($found,0,2000);}
   foreach($found as$r)if($item=followup_enquiry_exception($r,$now))$rows[]=$item;
  }catch(Throwable){$errors[]='Website enquiry follow-up records unavailable.';}
  try{
   $cutoff=gmdate('Y-m-d H:i:s',$now-900);
   $q=db()->prepare("SELECT id,status,available_at,claimed_at FROM email_outbox WHERE status IN ('failed','ambiguous') OR (status='pending' AND (available_at IS NULL OR available_at<=?)) OR (status='sending' AND (claimed_at IS NULL OR claimed_at<=?)) ORDER BY id DESC LIMIT 1001");$q->execute([$cutoff,$cutoff]);$found=$q->fetchAll();
   if(count($found)>1000){$errors[]='Correspondence delivery coverage exceeds the 1,000-record scan limit. Review the correspondence log.';$found=array_slice($found,0,1000);}
   foreach($found as$r)if($item=followup_mail_exception($r,$now))$rows[]=$item;
  }catch(Throwable){$errors[]='Local correspondence delivery records unavailable.';}
  try{
   foreach(comm_records('mail',10000)as$j){
    $state=$j['status']??'';if(!in_array($state,['review','manual_review','sending','pending'],true))continue;
    if(in_array($state,['sending','pending'],true)&&(int)($j['started']??$j['created']??0)>$now-900)continue;
    $id=$j['booking']??'';if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))continue;
    $rows[]=['kind'=>'booking correspondence','title'=>'Booking message · '.str_replace('_',' ',$state),'entity'=>'unassigned','reason'=>$state==='manual_review'?'Institutional correspondence is held for your personal review. No automatic send or retry.':'Check the saved message outcome in the booking workspace. No automatic retry from this register.','url'=>'/write/booking-review?id='.$id,'critical'=>true,'due_sort'=>(int)($j['created']??PHP_INT_MAX)];
   }
  }catch(Throwable){$errors[]='Booking correspondence records unavailable.';}
  try{
   $drafts=0;foreach(comm_records('draft',2000)as$d)if((int)($d['user']??0)===$uid&&(($d['status']??'')==='review'||(($d['status']??'')==='creating'&&(int)($d['at']??0)<=$now-900)))$drafts++;
   if($drafts)$rows[]=['kind'=>'draft reconciliation','title'=>$drafts.' local draft operation(s) require review','entity'=>'unassigned','reason'=>'Inspect the saved operation and original provider personally. Do not create a replacement automatically.','url'=>'/write/correspondence?view=drafts','critical'=>true,'due_sort'=>0];
  }catch(Throwable){$errors[]='Local draft-operation records unavailable.';}
 }
 if(in_array($selected,['all','personal'],true)){
  try{foreach(comm_records('personal.application',2000)as$r)if($item=followup_application_exception($r,$uid,$now))$rows[]=$item;}catch(Throwable){$errors[]='Personal application review records unavailable.';}
 }
 return ['rows'=>$rows,'errors'=>$errors];
}
