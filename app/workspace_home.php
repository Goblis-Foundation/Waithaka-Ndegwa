<?php
declare(strict_types=1);
require_once __DIR__.'/ai_spend.php';

function workspace_home_agenda(array $rows,int $now):array {
 usort($rows,static fn($a,$b)=>[$a['start'],$a['end'],(string)($a['id']??'')]<=>[$b['start'],$b['end'],(string)($b['id']??'')]);
 $active=[];$done=[];$counts=['earlier'=>0,'now'=>0,'upcoming'=>0];
 foreach($rows as$r){
  if(in_array($r['status']??'',['cancelled','completed','declined'],true)){$done[]=$r;continue;}
  $phase=$r['end']<=$now?'earlier':($r['start']<=$now?'now':'upcoming');
  $r['phase']=$phase;$counts[$phase]++;$active[]=$r;
 }
 return ['activities'=>array_slice($active,0,30),'active_total'=>count($active),'completed'=>array_slice($done,0,30),'completed_total'=>count($done),'agenda_counts'=>$counts];
}
/** Minimal retained work queues for the signed-in writer. Separate failures
 * preserve the remaining dashboard, and never become a false zero. */
/** Separate private inventories; do not infer a ChatGPT project from a local project name. */
function workspace_home_projects(int $uid):array {
 $out=['native_projects'=>null,'local_projects'=>null];
 if($uid<1)return $out;
 try{
  $native=[];foreach(chatlaunch_list($uid,'all','',false)as$l){
   if(($l['kind']??'')!=='project')continue;
   $native[]=['id'=>$l['id']??'','title'=>$l['title'],'url'=>$l['url'],'entity'=>portfolio_record_context($l),'pinned'=>(bool)$l['pinned'],'workspace'=>$l['workspace'],'bound_id'=>$l['local_project']??''];
  }
  $out['native_projects']=$native;
 }catch(Throwable){}
 try{
  $local=[];foreach(execproj_rows($uid)as$p){
   if((int)($p['user']??0)!==$uid)continue;
   $local[]=['id'=>execproj_id($p['id']),'title'=>$p['title'],'state'=>$p['state'],'entity'=>portfolio_record_context($p),'due'=>$p['due'],'updated'=>(int)($p['updated']??0)];
  }
  usort($local,static fn($a,$b)=>[!in_array($a['state'],['active','on_hold'],true),-$a['updated'],mb_strtolower($a['title']),$a['id']]<=>[!in_array($b['state'],['active','on_hold'],true),-$b['updated'],mb_strtolower($b['title']),$b['id']]);
  $out['local_projects']=$local;
 }catch(Throwable){}
 if(is_array($out['native_projects'])){
  $localById=array_column($out['local_projects']??[],null,'id');
  $boundCounts=[];foreach($out['native_projects']as$r)if(is_string($r['bound_id'])&&$r['bound_id']!=='')$boundCounts[$r['bound_id']]=($boundCounts[$r['bound_id']]??0)+1;
  foreach($out['native_projects']as&$r){
   $bound=$r['bound_id'];unset($r['bound_id']);$r['local_project']=null;$r['link_state']='unlinked';
   if($bound!==''){
    $r['link_state']='review';$p=is_string($bound)?($localById[$bound]??null):null;
    if($p&&($boundCounts[$bound]??0)===1&&$p['entity']===$r['entity']&&$r['entity']!=='unassigned'){$r['local_project']=$p['id'];$r['link_state']='linked';}
   }
  }unset($r);
 }
 return $out;
}
function workspace_home_work(int $uid,int $now):array {
 $out=['commitments_open'=>null,'commitments_due'=>null,'commitment_queue'=>null,'projects_active'=>null,'documents_review'=>null];
 try{
  $rows=[];foreach(followup_rows($uid)as$r){
   if((int)($r['user']??0)!==$uid||($r['state']??'')!=='open')continue;
   $deadline=followup_deadline($r,$now);$rows[]=['id'=>followup_id($r['id']),'title'=>$r['title'],'entity'=>portfolio_record_context($r),'due'=>$r['due'],'timezone'=>$r['timezone'],'deadline'=>$deadline,'state'=>'open','created'=>(int)($r['created']??0)];
  }
  usort($rows,static fn($a,$b)=>[followup_rank($a),$a['due']?:'9999-12-31',$a['created'],$a['id']]<=>[followup_rank($b),$b['due']?:'9999-12-31',$b['created'],$b['id']]);
  $out['commitments_open']=count($rows);$out['commitments_due']=count(array_filter($rows,static fn($r)=>in_array($r['deadline'],['overdue','today','soon'],true)));$out['commitment_queue']=array_slice($rows,0,5);
 }catch(Throwable){}
 try{$out['projects_active']=count(array_filter(execproj_rows($uid),static fn($r)=>(int)($r['user']??0)===$uid&&($r['state']??'')==='active'));}catch(Throwable){}
 try{$out['documents_review']=count(array_filter(docbox_records($uid),static fn($r)=>(int)($r['owner']??0)===$uid&&empty($r['archived'])&&($r['state']??'')!=='reviewed'));}catch(Throwable){}
 return $out;
}

/** Only counts cross into the dashboard. Sender checks and held notices can fail independently. */
function workspace_home_booking(int $uid, array $cfg): array {
    $out=['booking_notices'=>null,'booking_unmatched'=>null,'booking_senders'=>null];
    if($uid<1||(int)($cfg['owner']??0)!==$uid)return $out;
    try {
        $unmatched=0;
        $out['booking_notices']=booking_notice_open_count($uid,$unmatched);
        $out['booking_unmatched']=$unmatched;
    } catch(Throwable) { /* A missing inventory is not an empty queue. */ }
    try {
        $links=booking_sender_links(booking_mailboxes($uid),$uid);
        if($links){
            $confirmed=count(array_filter($links,static fn(array $link):bool=>($link['state']??null)==='confirmed'));
            $out['booking_senders']=['confirmed'=>$confirmed,'total'=>count($links),'enabled'=>!empty($cfg['enabled'])];
        }
    } catch(Throwable) { /* Keep the notice count when the sender store is unavailable. */ }
    return $out;
}

/** Dashboard reads saved local records only; it never refreshes or activates a provider. */
function workspace_home_snapshot(int $uid): array {
    $cfg=comm_config();$owner=(int)($cfg['owner']??0);
    $out=['can_communicate'=>$owner===0||$owner===$uid,'is_owner'=>$owner>0&&$owner===$uid,
        'open'=>null,'overdue'=>null,'devices'=>null,'activities'=>null,'active_total'=>null,
        'timezone'=>'Africa/Nairobi','calendar_observed'=>null,'calendar_incomplete'=>null,'calendar_coverage'=>[],'completed'=>null,'completed_total'=>null,'agenda_counts'=>null,'reminder_sequence'=>null,'reminder_enabled'=>null,'worker_heartbeat'=>null,'worker_enabled'=>!empty($cfg['worker']),'followup_critical'=>null,'followup_checked'=>null,'followup_state'=>null,'observed_at'=>time(),'ai_spend_attention'=>null];
    if($out['can_communicate'])try{$r=reader_operations_summary();$out['open']=(int)$r['enquiries_open'];$out['overdue']=(int)$r['enquiries_overdue'];}catch(Throwable){}
    try{$out['devices']=count(array_filter(comm_user_devices($uid),static fn($d)=>!empty($d['enabled'])));}catch(Throwable){}
    try{
        $prefs=comm_get('planner.preferences.'.$uid,['timezone'=>'Africa/Nairobi']);$zone=comm_zone($prefs['timezone']??'Africa/Nairobi');
        $out['timezone']=$zone->getName();$date=(new DateTimeImmutable('now',$zone))->format('Y-m-d');
        $out=array_replace($out,workspace_home_agenda(planner_day($uid,$date,$out['timezone']),$out['observed_at']));
        $snapshot=comm_get('planner.calendar.'.$uid);$out['calendar_observed']=$snapshot['observed']??null;$out['calendar_incomplete']=!empty($snapshot['errors'])||!empty($snapshot['truncated']);
        if($out['is_owner'])try{$out['calendar_coverage']=planner_calendar_coverage($uid,$date,$out['timezone'],$out['observed_at']);}catch(Throwable){/* Keep the saved agenda available. */}
        $out['reminder_sequence']=$prefs['reminder_sequence']??'paired';
        $notify=comm_get('preferences.'.$uid,[]);$out['reminder_enabled']=!empty($notify['enabled'])&&in_array('planner',$notify['categories']??[],true);
        if($out['is_owner']){$out['worker_heartbeat']=comm_get('planner.worker',[])['heartbeat']??null;$f=comm_get('followup.worker.'.$uid);$out['followup_critical']=$f['critical']??null;$out['followup_checked']=$f['heartbeat']??null;$out['followup_state']=$f['state']??null;}
    }catch(Throwable){/* Unavailable is not an empty day. */}
    if($out['is_owner'])try{$out['ai_spend_attention']=ai_spend_attention($uid,$out['observed_at']);}catch(Throwable){/* Unavailable is not zero or a safe spending status. */}
    return array_replace($out,workspace_home_booking($uid,$cfg),workspace_home_work($uid,$out['observed_at']),workspace_home_projects($uid));
}

/** Public-to-private journey pairs contain routes only, never reader or provider data. */
function workspace_home_journeys(bool $owner=false): array {
    $journeys=[
        ['Writing','/my-thoughts','/write/articles','Draft → preview → publish'],
        ['Meetings','/book','/write/meetings','Request → review → confirm'],
        ['Contact','/contact','/write/communication?tab=inbox','Enquiry → follow-up → resolution'],
        ['Subscribers','/newsletter','/write/newsletter','Consent → edition review → delivery'],
        ['Founder stories','/founders','/write/journeys/founders','Submission → exact-copy approval → publication'],
        ['Sponsored publishing','/advertise','/write/desk','Brief → approval → fulfilment'],
        ['Goal 2030','/about#goals-2030','/write/impact','Approved source → evidence → public report'],
        ['Support','/contribute','/write/connections#integrations-finance','Checkout → verified callback → reconciliation'],
    ];
    if($owner)$journeys[]=['Opportunities','/opportunities','/write/desk/reviews','Research → verify individual eligibility → publish → review deadlines'];
    return $journeys;
}
