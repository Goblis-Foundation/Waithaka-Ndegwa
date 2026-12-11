<?php
declare(strict_types=1);
function comm_config():array{return ['owner'=>7];}
function reader_operations_summary():array{$GLOBALS['reads']++;if(!empty($GLOBALS['fail']))throw new RuntimeException('Unavailable');return ['enquiries_open'=>0,'enquiries_overdue'=>0];}
function comm_user_devices(int $id):array{if(!empty($GLOBALS['fail']))throw new RuntimeException('Unavailable');return [['enabled'=>true],['enabled'=>false]];}
function comm_get(string $key,array $default=[]):array{return $default;}
function comm_zone(string $zone):DateTimeZone{return new DateTimeZone($zone);}
function planner_day(int $id,string $date,string $zone):array{if(!empty($GLOBALS['fail']))throw new RuntimeException('Unavailable');return [['title'=>'past','start'=>time()-200,'end'=>time()-100,'status'=>'planned'],['title'=>'later','start'=>time()+100,'end'=>time()+200,'status'=>'planned'],['title'=>'cancelled','start'=>time(),'end'=>time()+200,'status'=>'cancelled']];}
require dirname(__DIR__).'/app/workspace_home.php';
function home_check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$GLOBALS['reads']=0;$a=workspace_home_snapshot(7);home_check($a['is_owner']&&$a['open']===0&&$a['devices']===1,'Known empty inbox and enabled-device count');home_check(count($a['activities'])===2&&$a['activities'][0]['title']==='past'&&$a['activities'][1]['title']==='later'&&$a['active_total']===2&&$a['agenda_counts']===['earlier'=>1,'now'=>0,'upcoming'=>1]&&$a['completed_total']===1,'Full chronological day retains earlier unfinished and separately lists cancelled work');
$b=workspace_home_snapshot(8);home_check(!$b['is_owner']&&!$b['can_communicate']&&$b['open']===null&&$GLOBALS['reads']===1,'Collaborators do not read owner inbox');
$GLOBALS['fail']=true;$c=workspace_home_snapshot(7);home_check($c['open']===null&&$c['devices']===null&&$c['activities']===null,'Unavailable inventories stay unknown');
$now=10000;$many=[];foreach(range(1,35)as$i)$many[]=['id'=>(string)$i,'title'=>'Item '.$i,'status'=>'planned','start'=>$now+$i,'end'=>$now+$i+300];$many[]=['title'=>'In progress','status'=>'confirmed','start'=>$now-1,'end'=>$now+100];$d=workspace_home_agenda(array_reverse($many),$now);home_check(count($d['activities'])===30&&$d['active_total']===36&&$d['activities'][0]['phase']==='now'&&$d['agenda_counts']['upcoming']===35,'Agenda count includes every activity, bounded display and chronology');
$paths=[];foreach(workspace_home_journeys()as[$name,$public,$private,$flow]){home_check(str_starts_with($public,'/')&&!str_starts_with($public,'/write')&&str_starts_with($private,'/write'),'Public/private routes are separate');$paths[]=$public;}home_check(count(array_unique($paths))===8,'Eight distinct visitor journeys after Opportunities retirement');
echo "PASS: dashboard unknown-state, owner privacy, daily priorities and public/private journey boundaries.\n";
