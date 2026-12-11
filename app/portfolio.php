<?php
declare(strict_types=1);

/** Personal organisational context, not an entitlement or a remote tenant.
 * Never derive a provider identity, privilege or sharing permission from a tag. */
function portfolio_entities():array {
 return ['unassigned'=>'Unclassified','personal'=>'Waithaka Ndegwa · personal','ubunifu-institute'=>'Ubunifu Institute','goblis-foundation'=>'Goblis Foundation','goblis-group'=>'Goblis Group','labl-group'=>'Labl Group','afritrace-link'=>'AfriTrace Link','afrisol-technologies'=>'Afrisol Technologies','kenlife'=>'Kenlife','crostar-energy'=>'Crostar Energy','heracles-engineering'=>'Heracles Engineering','waithaka-agrifarm'=>'Waithaka AgriFarm','uraibu-capital'=>'Uraibu Capital','tanlife-group'=>'Tanlife Group','other'=>'Other / partner'];
}
function portfolio_context(mixed $v):string {
 if($v===null||$v==='')return 'unassigned';
 if(!is_string($v)||!array_key_exists($v,portfolio_entities()))throw new InvalidArgumentException('Choose a valid organisation context.');
 return $v;
}
function portfolio_record_context(array $r):string {
 try{return portfolio_context($r['entity']??null);}catch(InvalidArgumentException){return 'unassigned';}
}
function portfolio_label(array $r):string {return portfolio_entities()[portfolio_record_context($r)];}
function portfolio_select(mixed $v):string {
 if($v===null||$v==='all')return 'all';
 return portfolio_context($v);
}
function portfolio_match(array $r,string $selected):bool {return $selected==='all'||portfolio_record_context($r)===$selected;}
/** All three collections are owner-scoped saved records; no provider/network call.
 * Incomplete reads are represented by null counts and named errors, not zero. */
function portfolio_summary(int $uid,string $selected,int $now):array {
 if($uid<1)throw new InvalidArgumentException('Sign in to your workspace.');
 $selected=portfolio_select($selected);
 $notes=null;$program=null;$workbenches=null;$errors=[];
 try{$notes=array_values(array_filter(comm_records('notes.'.$uid,2000),static fn($r)=>(int)($r['user']??0)===$uid));}catch(Throwable){$errors[]='Notes could not be read.';}
 try{$program=array_values(array_filter(planner_rows($uid),static fn($r)=>(int)($r['user']??0)===$uid));}catch(Throwable){$errors[]='Program activities could not be read.';}
 try{$workbenches=array_values(array_filter(comm_records('meeting.workbench.'.$uid,2000),static fn($r)=>(int)($r['owner']??0)===$uid));}catch(Throwable){$errors[]='Meeting review records could not be read.';}
 $counts=[];foreach(portfolio_entities()as$key=>$label)$counts[$key]=['label'=>$label,'notes'=>$notes===null?null:0,'open'=>$program===null?null:0,'overdue'=>$program===null?null:0,'review'=>$notes===null||$workbenches===null?null:0];
 $meetingByNote=[];foreach($workbenches??[]as$r){if(is_string($r['note_id']??null))$meetingByNote[$r['note_id']]=$r;}
 $noteRows=[];$activityRows=[];
 foreach($notes??[]as$n){
  $context=portfolio_record_context($n);$counts[$context]['notes']++;
  $workbench=$meetingByNote[$n['id']]??null;$state=$workbenches===null?'unavailable':'not started';
  if($workbench){$state=!meeting_current($workbench,$n)?'source changed':(($workbench['state']??'')==='reviewed'?'reviewed':'draft');if($state!=='reviewed')$counts[$context]['review']++;}
  if(portfolio_match($n,$selected))$noteRows[]=['id'=>$n['id'],'entity'=>$context,'title'=>$n['title'],'date'=>$n['date'],'updated'=>(int)$n['updated'],'meeting_state'=>$state];
 }
 foreach($program??[]as$r){
  if(in_array($r['status']??'',['cancelled','completed'],true))continue;
  $context=portfolio_record_context($r);$counts[$context]['open']++;
  if((int)$r['end']<=$now)$counts[$context]['overdue']++;
  if(portfolio_match($r,$selected))$activityRows[]=['id'=>$r['id'],'entity'=>$context,'title'=>$r['title'],'start'=>(int)$r['start'],'end'=>(int)$r['end'],'timezone'=>$r['timezone'],'project'=>$r['project']??'','overdue'=>(int)$r['end']<=$now];
 }
 usort($noteRows,static fn($a,$b)=>[$b['updated'],$b['id']]<=>[$a['updated'],$a['id']]);
 usort($activityRows,static fn($a,$b)=>[$a['start'],$a['id']]<=>[$b['start'],$b['id']]);
 $booking=[];$cfg=[];try{$cfg=comm_config();}catch(Throwable){$errors[]='Booking configuration could not be read.';}
 if((int)($cfg['owner']??0)===$uid){
  try{$records=comm_records('booking-mailbox.'.$uid,30);
   foreach(booking_public_requested_links()as$slug=>$definition){
    try{$identity=booking_public_alias_resolve($cfg,$slug,$records);$booking[$slug]=['label'=>$definition['label'],'state'=>empty($cfg['enabled'])?'identity configured; booking disabled':'identity configured locally','path'=>'/book/'.$slug];}
    catch(Throwable){$booking[$slug]=['label'=>$definition['label'],'state'=>'identity unavailable or needs review','path'=>'/book/'.$slug];}
   }
  }catch(Throwable){$errors[]='Booking identity inventory could not be read.';}
 }
 $totals=['notes'=>$notes===null?null:count($noteRows),'open'=>$program===null?null:count($activityRows),'overdue'=>$program===null?null:count(array_filter($activityRows,static fn($a)=>$a['overdue'])),'review'=>$notes===null||$workbenches===null?null:array_sum(array_column($selected==='all'?$counts:[$counts[$selected]],'review'))];
 return ['counts'=>$counts,'totals'=>$totals,'notes'=>array_slice($noteRows,0,25),'activities'=>array_slice($activityRows,0,30),'booking'=>$booking,'errors'=>$errors,'observed'=>$now];
}
function portfolio_dispatch(string $path):bool {
 if($path!=='/write/portfolio')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD']);$uid=(int)current_user()['id'];$error='';
 try{$selected=portfolio_select($_GET['entity']??null);}catch(InvalidArgumentException $e){$selected='all';$error=$e->getMessage();}
 $snapshot=portfolio_summary($uid,$selected,time());
 render_write('portfolio',['writeTitle'=>'Executive portfolio','selected'=>$selected,'snapshot'=>$snapshot,'error'=>$error]);return true;
}
