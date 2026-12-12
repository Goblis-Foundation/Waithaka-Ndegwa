<?php
declare(strict_types=1);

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
/** Dashboard reads saved local records only; it never refreshes or activates a provider. */
function workspace_home_snapshot(int $uid): array {
    $cfg=comm_config();$owner=(int)($cfg['owner']??0);
    $out=['can_communicate'=>$owner===0||$owner===$uid,'is_owner'=>$owner>0&&$owner===$uid,
        'open'=>null,'overdue'=>null,'devices'=>null,'activities'=>null,'active_total'=>null,
        'timezone'=>'Africa/Nairobi','calendar_observed'=>null,'calendar_incomplete'=>null,'calendar_coverage'=>[],'completed'=>null,'completed_total'=>null,'agenda_counts'=>null,'reminder_sequence'=>null,'reminder_enabled'=>null,'worker_heartbeat'=>null,'worker_enabled'=>!empty($cfg['worker']),'followup_critical'=>null,'followup_checked'=>null,'followup_state'=>null,'observed_at'=>time()];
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
    return $out;
}

/** Public-to-private journey pairs contain routes only, never reader or provider data. */
function workspace_home_journeys(): array {
    return [
        ['Writing','/my-thoughts','/write#library','Draft → preview → publish'],
        ['Meetings','/book','/write/meetings','Request → review → confirm'],
        ['Contact','/contact','/write/communication?tab=inbox','Enquiry → follow-up → resolution'],
        ['Subscribers','/newsletter','/write/newsletter','Consent → edition review → delivery'],
        ['Founder stories','/founders','/write/journeys/founders','Submission → exact-copy approval → publication'],
        ['Sponsored publishing','/advertise','/write/desk','Brief → approval → fulfilment'],
        ['Goal 2030','/about#goals-2030','/write/impact','Approved source → evidence → public report'],
        ['Support','/contribute','/write/connections#integrations-finance','Checkout → verified callback → reconciliation'],
    ];
}
