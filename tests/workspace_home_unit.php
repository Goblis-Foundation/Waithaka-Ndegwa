<?php
declare(strict_types=1);
function comm_config():array{return ['owner'=>7];}
function booking_notice_open_count(int $uid,int &$unmatched=0):int{
 $GLOBALS['notice_reads'][]=$uid;
 $unmatched=1;
 if(!empty($GLOBALS['fail']))throw new RuntimeException('Held notices unavailable');
 return $GLOBALS['notice_count']??2;
}
function booking_mailboxes(int $uid):array{
 $GLOBALS['sender_reads'][]=$uid;
 if(!empty($GLOBALS['sender_unavailable']))throw new RuntimeException('Sender inventory unavailable');
 return [['state'=>'confirmed','label'=>'Private sender'],['state'=>'renewal'],['state'=>'disconnected'],['state'=>'pending']];
}
function booking_sender_links(array $records,int $uid):array{return $records;}
function comm_records(string $prefix,int $limit):array{
 $GLOBALS['spend_reads']=($GLOBALS['spend_reads']??0)+1;
 if($prefix!=='ai.spend.7'||$limit!==300)throw new LogicException('Owner budget scope expected');
 if(!empty($GLOBALS['fail']))throw new RuntimeException('Budget register unavailable');
 return [['owner'=>7,'month'=>gmdate('Y-m'),'budget'=>10000,'threshold'=>80,'observations'=>[],'scope'=>'private budget scope']];
}
function reader_operations_summary():array{$GLOBALS['reads']++;if(!empty($GLOBALS['fail']))throw new RuntimeException('Unavailable');return ['enquiries_open'=>0,'enquiries_overdue'=>0];}
function comm_user_devices(int $id):array{if(!empty($GLOBALS['fail']))throw new RuntimeException('Unavailable');return [['enabled'=>true],['enabled'=>false]];}
function comm_get(string $key,array $default=[]):array{return $default;}
function comm_zone(string $zone):DateTimeZone{return new DateTimeZone($zone);}
function planner_day(int $id,string $date,string $zone):array{if(!empty($GLOBALS['fail']))throw new RuntimeException('Unavailable');return [['title'=>'past','start'=>time()-200,'end'=>time()-100,'status'=>'planned'],['title'=>'later','start'=>time()+100,'end'=>time()+200,'status'=>'planned'],['title'=>'cancelled','start'=>time(),'end'=>time()+200,'status'=>'cancelled']];}
function followup_rows(int $uid):array{
 if(!empty($GLOBALS['fail']))throw new RuntimeException('Unavailable');
 if($uid!==7)return [];
 $out=[];foreach(['later','soon','today','overdue','undated','later','completed']as$i=>$deadline)$out[]=['id'=>str_pad(dechex($i+1),32,'0',STR_PAD_LEFT),'user'=>7,'title'=>'Commitment '.$i,'state'=>$deadline==='completed'?'completed':'open','due'=>$deadline==='undated'?'':'2026-12-'.str_pad((string)($i+10),2,'0',STR_PAD_LEFT),'timezone'=>'Africa/Nairobi','entity'=>'personal','deadline'=>$deadline,'created'=>$i];
 $out[]=['id'=>str_repeat('e',32),'user'=>8,'state'=>'open','title'=>'Other writer private title','due'=>'2026-12-12','timezone'=>'Africa/Nairobi','entity'=>'personal','deadline'=>'overdue'];
 return $out;
}
function followup_id(string $id):string{return $id;}
function followup_deadline(array $r,int $now):string{return $r['deadline'];}
function followup_rank(array $r):int{return ['overdue'=>0,'today'=>1,'soon'=>2,'undated'=>4,'later'=>5][$r['deadline']]??5;}
function portfolio_record_context(array $r):string{return $r['entity'];}
function execproj_id(string $id):string{return $id;}
function execproj_rows(int $uid):array{if(!empty($GLOBALS['fail']))throw new RuntimeException('Unavailable');return $uid===7?[['user'=>7,'state'=>'active','id'=>str_repeat('a',32),'title'=>'Current local plan','entity'=>'personal','due'=>'','updated'=>10],['user'=>7,'state'=>'completed','id'=>str_repeat('b',32),'title'=>'Retained completed plan','entity'=>'personal','due'=>'','updated'=>20],['user'=>8,'state'=>'active','id'=>str_repeat('c',32),'title'=>'Other writer private plan','entity'=>'personal','due'=>'','updated'=>30]]:[];}
function chatlaunch_list(int $uid,string $entity,string $q,bool $archived):array{if(!empty($GLOBALS['fail']))throw new RuntimeException('Unavailable');if($uid!==7)return [];return [
 ['kind'=>'project','title'=>'Pinned native project','url'=>'https://chatgpt.com/g/g-p-'.str_repeat('a',32).'/project','entity'=>'personal','pinned'=>true,'workspace'=>'Fixture','id'=>str_repeat('d',32),'local_project'=>str_repeat('a',32)],
 ['kind'=>'conversation','title'=>'Native conversation not a project','url'=>'https://chatgpt.com/c/aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa','entity'=>'personal','pinned'=>false,'workspace'=>'Fixture'],
 ['kind'=>'project','title'=>'Second native project','url'=>'https://chatgpt.com/g/g-p-'.str_repeat('b',32).'/project','entity'=>'personal','pinned'=>false,'workspace'=>'Fixture','id'=>str_repeat('e',32),'local_project'=>str_repeat('c',32)]
];}
function docbox_records(int $uid):array{if(!empty($GLOBALS['fail']))throw new RuntimeException('Unavailable');return $uid===7?[['owner'=>7,'state'=>'stored'],['owner'=>7,'state'=>'reviewed'],['owner'=>7,'state'=>'stored','archived'=>true],['owner'=>8,'state'=>'stored']]:[];}

require dirname(__DIR__).'/app/workspace_home.php';
function home_check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$GLOBALS['reads']=0;$GLOBALS['spend_reads']=0;$a=workspace_home_snapshot(7);home_check($a['is_owner']&&$a['open']===0&&$a['devices']===1,'Known empty inbox and enabled-device count');home_check(count($a['activities'])===2&&$a['activities'][0]['title']==='past'&&$a['activities'][1]['title']==='later'&&$a['active_total']===2&&$a['agenda_counts']===['earlier'=>1,'now'=>0,'upcoming'=>1]&&$a['completed_total']===1,'Full chronological day retains earlier unfinished and separately lists cancelled work');
home_check($GLOBALS['spend_reads']===1&&$a['ai_spend_attention']['current_budgets']===1&&$a['ai_spend_attention']['unknown']===1&&!str_contains(json_encode($a['ai_spend_attention']),'private budget scope'),'Dashboard shows owner aggregate without exposing billing labels.');
$b=workspace_home_snapshot(8);home_check(!$b['is_owner']&&!$b['can_communicate']&&$b['open']===null&&$GLOBALS['reads']===1,'Collaborators do not read owner inbox');
home_check($GLOBALS['spend_reads']===1&&$b['ai_spend_attention']===null,'Other writers never read owner budget register.');
home_check($a['booking_notices']===2&&$a['booking_senders']===['confirmed'=>1,'total'=>4,'enabled'=>false],'Only exact confirmed senders count, separately from the availability switch.');
home_check(!str_contains(json_encode($a),'Private sender'),'Sender details stay in the dedicated owner review.');
home_check(workspace_home_booking(7,['owner'=>0])===['booking_notices'=>null,'booking_unmatched'=>null,'booking_senders'=>null],'An unassigned workspace has no booking summary.');
home_check($b['booking_notices']===null&&$b['booking_senders']===null&&$GLOBALS['sender_reads']===[7]&&$GLOBALS['notice_reads']===[7],'Only the assigned owner reads either booking inventory.');
$GLOBALS['notice_count']=0;$GLOBALS['sender_unavailable']=true;
home_check(workspace_home_booking(7,comm_config())===['booking_notices'=>0,'booking_unmatched'=>1,'booking_senders'=>null],'An unmatched hold stays visible even with no verified current notices or sender store.');
$GLOBALS['sender_unavailable']=false;
$GLOBALS['fail']=true;$c=workspace_home_snapshot(7);home_check($c['open']===null&&$c['devices']===null&&$c['activities']===null,'Unavailable inventories stay unknown');
home_check($GLOBALS['spend_reads']===2&&$c['ai_spend_attention']===null,'Unavailable budget register is unknown, not a false zero.');
home_check($c['booking_notices']===null&&$c['booking_senders']['confirmed']===1,'An unreadable queue stays unknown, and sender checks still work.');
$now=10000;$many=[];foreach(range(1,35)as$i)$many[]=['id'=>(string)$i,'title'=>'Item '.$i,'status'=>'planned','start'=>$now+$i,'end'=>$now+$i+300];$many[]=['title'=>'In progress','status'=>'confirmed','start'=>$now-1,'end'=>$now+100];$d=workspace_home_agenda(array_reverse($many),$now);home_check(count($d['activities'])===30&&$d['active_total']===36&&$d['activities'][0]['phase']==='now'&&$d['agenda_counts']['upcoming']===35,'Agenda count includes every activity, bounded display and chronology');
$paths=[];foreach(workspace_home_journeys()as[$name,$public,$private,$flow]){home_check(str_starts_with($public,'/')&&!str_starts_with($public,'/write')&&str_starts_with($private,'/write'),'Public/private routes are separate');$paths[]=$public;}home_check(count(array_unique($paths))===8,'Eight distinct shared visitor journeys');
$ownerJourneys=workspace_home_journeys(true);home_check(count($ownerJourneys)===9&&$ownerJourneys[8][1]==='/opportunities'&&$ownerJourneys[8][2]==='/write/desk/reviews','Restored individual opportunities are manageable from the owner dashboard without exposing the owner-only destination to other users.');

$GLOBALS['fail']=false;$work=workspace_home_work(7,10000);
home_check($work['commitments_open']===6&&$work['commitments_due']===3&&count($work['commitment_queue'])===5,'Bounded priority queue with full retained counts.');
home_check(array_column($work['commitment_queue'],'deadline')===['overdue','today','soon','undated','later'],'Prioritize deadlines then undated and later obligations.');
home_check($work['projects_active']===1&&$work['documents_review']===1,'Count active projects and unarchived unreviewed documents only for this writer.');
home_check(!str_contains(json_encode($work),'Other writer private title'),'No cross-writer title in dashboard.');
$other=workspace_home_work(8,10000);home_check($other['commitments_open']===0&&$other['projects_active']===0&&$other['documents_review']===0,'Other writer sees their own empty inventory.');
$GLOBALS['fail']=true;$failed=workspace_home_work(7,10000);home_check($failed['commitments_open']===null&&$failed['commitment_queue']===null&&$failed['projects_active']===null&&$failed['documents_review']===null,'Unavailable workload sources remain unknown.');
home_check(workspace_home_journeys()[0][2]==='/write/articles','Writing journey points to dedicated library.');

$GLOBALS['fail']=false;$directory=workspace_home_projects(7);
home_check(array_column($directory['native_projects'],'title')===['Pinned native project','Second native project'],'Native directory retains project shortcuts only, preserving pin order.');
home_check(array_column($directory['local_projects'],'title')===['Current local plan','Retained completed plan'],'Retained local plans remain distinct, current plans first, other owner excluded.');
home_check($directory['native_projects'][0]['local_project']===str_repeat('a',32)&&$directory['native_projects'][0]['link_state']==='linked','Linked native project resolves to owned local working plan.');
home_check($directory['native_projects'][1]['local_project']===null&&$directory['native_projects'][1]['link_state']==='review','Unavailable or other-writer plan is never exposed through a native shortcut.');
home_check(workspace_home_projects(8)===['native_projects'=>[],'local_projects'=>[]],'Project inventory is writer isolated.');
$GLOBALS['fail']=true;home_check(workspace_home_projects(7)===['native_projects'=>null,'local_projects'=>null],'Unavailable inventory is not a verified empty list.');
echo "PASS: dashboard unknown-state, owner privacy, daily priorities and public/private journey boundaries.\n";
