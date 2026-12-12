<?php
declare(strict_types=1);

/** Explicit, finite weekly series. Existing items are never moved, deleted,
 * re-opened or recreated. Only local private planner records may be generated. */
function recurrence_key(int $uid,string $id):string {
 if($uid<1)throw new InvalidArgumentException('Sign in to your workspace.');
 return 'planner.series.'.$uid.'.'.followup_id($id);
}
function recurrence_owned(int $uid,string $id):array {
 $r=comm_get(recurrence_key($uid,$id));if(!$r||(int)($r['user']??0)!==$uid||($r['id']??'')!==$id)throw new InvalidArgumentException('Recurring series unavailable.');return $r;
}
function recurrence_rows(int $uid):array {
 return array_values(array_filter(comm_records('planner.series.'.$uid,50),static fn($r)=>(int)($r['user']??0)===$uid));
}
function recurrence_fields(int $uid,array $in,int $now):array {
 $zone=comm_zone($in['timezone']??followup_timezone($uid))->getName();$tz=comm_zone($zone);
 $first=comm_date($in['first']??null);$last=comm_date($in['last']??null);
 $a=new DateTimeImmutable($first.' 12:00',$tz);$b=new DateTimeImmutable($last.' 12:00',$tz);
 if($first>$last||$a->diff($b)->days>89)throw new InvalidArgumentException('Choose a finite series of at most 90 calendar dates.');
 $start=$in['start_time']??null;$end=$in['end_time']??null;
 foreach([$start,$end]as$t)if(!is_string($t)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$t))throw new InvalidArgumentException('Choose valid local activity times.');
 if($end<=$start)throw new InvalidArgumentException('A recurring occurrence must end later on the same local date.');
 $days=$in['days']??null;if(!is_array($days)||!array_is_list($days)||!$days||count($days)>7)throw new InvalidArgumentException('Select weekdays.');
 $picked=[];foreach($days as$d){if(!is_scalar($d)||!preg_match('/^[1-7]$/D',(string)$d)||isset($picked[(int)$d]))throw new InvalidArgumentException('Choose distinct weekdays.');$picked[(int)$d]=true;}
 $days=array_keys($picked);sort($days,SORT_NUMERIC);
 $title=planner_text($in['title']??'','Title',240,true);$kind=$in['kind']??'task';$priority=$in['priority']??'normal';
 if(!in_array($kind,['task','focus','travel','project','personal','meeting'],true)||!in_array($priority,['low','normal','high'],true))throw new InvalidArgumentException('Choose activity type and priority.');
 $notes=planner_text($in['notes']??'','Notes',2000);$entity=portfolio_context($in['entity']??null);
 $r=compact('zone','first','last','start','end','days','title','kind','priority','notes','entity');
 if(!recurrence_dates($r))throw new InvalidArgumentException('No selected weekday falls within this series.');
 return $r;
}
function recurrence_dates(array $r):array {
 // UTC date arithmetic preserves intended local calendar labels across DST.
 $d=new DateTimeImmutable($r['first'].'T12:00:00Z');$last=new DateTimeImmutable($r['last'].'T12:00:00Z');$out=[];
 while($d<=$last){if(in_array((int)$d->format('N'),$r['days'],true))$out[]=$d->format('Y-m-d');$d=$d->modify('+1 day');if(count($out)>90)throw new RuntimeException('Series exceeds the supported bound.');}
 return $out;
}
function recurrence_interval(array $r,string $date):array {
 $start=planner_time($date.'T'.$r['start'],$r['zone']);$end=planner_time($date.'T'.$r['end'],$r['zone']);
 if($end<=$start)throw new InvalidArgumentException('Local time interval is invalid.');return [$start,$end];
}
function recurrence_create(int $uid,array $in,int $now):array {
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm this finite private recurring series.');
 $nonce=followup_id($in['request_id']??null);$id=substr(hash('sha256','recurring-series|'.$uid.'|'.$nonce),0,32);
 $fields=recurrence_fields($uid,$in,$now);$digest=hash('sha256',json_encode($fields,JSON_THROW_ON_ERROR));
 return comm_lock('planner.series.'.$uid,function()use($uid,$id,$fields,$digest,$now){
  $prior=comm_get(recurrence_key($uid,$id));if($prior){if((int)$prior['user']!==$uid||!hash_equals($prior['digest'],$digest))throw new RuntimeException('This form was used for different content. Reload.');return $prior;}
  $today=(new DateTimeImmutable('@'.$now))->setTimezone(comm_zone($fields['zone']))->format('Y-m-d');
  if($fields['first']<$today)throw new InvalidArgumentException('A new series cannot begin before today.');
  if($fields['first']>(new DateTimeImmutable($today.'T12:00:00Z'))->modify('+90 days')->format('Y-m-d'))throw new InvalidArgumentException('Choose a starting date within 90 days.');
  if(count(recurrence_rows($uid))>=50)throw new RuntimeException('The series register has reached its retained-record limit.');
  $r=$fields+['id'=>$id,'user'=>$uid,'digest'=>$digest,'state'=>'active','version'=>1,'created'=>$now,'updated'=>$now,'occurrences'=>[],'history'=>[['at'=>$now,'state'=>'active','reason'=>'Explicitly approved finite private series']]];
  comm_put(recurrence_key($uid,$id),$r);return $r;
 });
}
function recurrence_change(int $uid,string $id,array $in,int $now):array {
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm this series decision.');
 $state=$in['state']??null;$reason=planner_text($in['reason']??'','Decision reason',500,true);
 if(!in_array($state,['active','paused','retired'],true))throw new InvalidArgumentException('Choose a series disposition.');
 return comm_lock('planner.series.'.$uid,function()use($uid,$id,$in,$now,$state,$reason){
  $r=recurrence_owned($uid,$id);if((string)$r['version']!==(string)($in['version']??''))throw new RuntimeException('This series changed. Reload.');
  if($r['state']==='retired')throw new InvalidArgumentException('Retired series are retained; create a new series if needed.');
  if($r['state']===$state)return $r;
  if(count($r['history'])>=100)throw new RuntimeException('Series history limit reached.');
  $r['state']=$state;$r['version']++;$r['updated']=$now;$r['history'][]=['at'=>$now,'state'=>$state,'reason'=>$reason];
  comm_put(recurrence_key($uid,$id),$r);return $r;
 });
}
function recurrence_item_id(int $uid,string $series,string $date):string {
 return substr(hash('sha256','recurring-occurrence|'.$uid.'|'.$series.'|'.$date),0,32);
}
function recurrence_busy(int $uid,array $items,array $cfg,array $snapshot,?int $now=null):array {
 $out=[];$add=static function(mixed $s,mixed $e,string $kind)use(&$out):void{
  if(!is_int($s)||!is_int($e)||$e<=$s)throw new RuntimeException('An existing activity has incomplete timing.');
  $out[]=[$s,$e,$kind];
 };
 foreach($items as$p)if(!in_array($p['status']??'',['cancelled','completed'],true))$add($p['start']??null,$p['end']??null,'local activity');
 if((int)($cfg['owner']??0)===$uid){
  $minutes=filter_var($cfg['buffer']??0,FILTER_VALIDATE_INT);if($minutes===false||$minutes<0||$minutes>120)throw new RuntimeException('Booking buffer needs review.');
  foreach(comm_records('booking')as$b)if(booking_reservation_active($b['status']??null)){
   if(!is_int($b['start']??null)||!is_int($b['end']??null)||$b['end']<=$b['start'])throw new RuntimeException('An existing booking has incomplete timing.');
   $add($b['start']-$minutes*60,$b['end']+$minutes*60,'website booking or buffer');
  }
  foreach(booking_blocks_busy($cfg)as[$s,$e])$add($s,$e,'travel or time off');
 }
 foreach($snapshot['events']??[]as$e)if(!in_array($e['status']??'',['cancelled','declined'],true))$add($e['start']??null,$e['end']??null,'saved calendar observation');
 if(function_exists('gcs_local_busy'))foreach(gcs_local_busy($uid,$now??time())as[$s,$e])$add($s,$e,'selected Google observation');
 if(function_exists('msdelta_local_busy'))foreach(msdelta_local_busy($uid,$now??time())as[$s,$e])$add($s,$e,'selected Outlook observation');
 return $out;
}
/** Time-only observation summary: merge overlapping/adjacent busy intervals
 * within one provider, never infer event identity or create an activity. */
function planner_coverage_intervals(array $intervals,int $begin,int $end):array {
 $out=[];foreach($intervals as$r){if(!is_array($r)||!is_int($r[0]??null)||!is_int($r[1]??null)||$r[1]<=$r[0])throw new RuntimeException('Calendar observation timing needs review.');$s=max($begin,$r[0]);$e=min($end,$r[1]);if($s<$e)$out[]=[$s,$e];}
 usort($out,static fn($a,$b)=>$a<=>$b);$merged=[];foreach($out as[$s,$e]){$i=count($merged)-1;if($i>=0&&$s<=$merged[$i][1])$merged[$i][1]=max($e,$merged[$i][1]);else $merged[]=[$s,$e];}
 return ['blocks'=>array_slice($merged,0,12),'total'=>count($merged)];
}
function planner_calendar_coverage(int $uid,string $date,string $zone,int $now):array {
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))return [];
 $tz=comm_zone($zone);$day=(new DateTimeImmutable('@'.$now))->setTimezone($tz)->format('Y-m-d');comm_date($date);
 $last=(new DateTimeImmutable($day.'T12:00:00Z'))->modify('+13 days')->format('Y-m-d');
 $begin=(new DateTimeImmutable($date.' 00:00:00',$tz))->getTimestamp();$end=(new DateTimeImmutable($date.' 00:00:00',$tz))->modify('+1 day')->getTimestamp();
 $sources=[
  ['name'=>'Google Calendar','href'=>'/write/google/sync','enabled'=>static fn()=>!empty(gcs_config($uid)['enabled']),'read'=>static fn()=>gcs_local_busy($uid,$now)],
  ['name'=>'Outlook','href'=>'/write/microsoft#calendar-continuity','enabled'=>static function()use($uid){foreach(ms_accounts()as$slot=>$email)if(!empty(msdelta_policy($slot,$uid)['enabled']))return true;return false;},'read'=>static fn()=>msdelta_local_busy($uid,$now)],
 ];
 $rows=[];foreach($sources as$source){
  $row=['name'=>$source['name'],'href'=>$source['href'],'state'=>'review','blocks'=>[],'total'=>0];
  try{
   if(!$source['enabled']())$row['state']='disabled';
   elseif($date<$day||$date>$last)$row['state']='outside';
   else $row=array_replace($row,planner_coverage_intervals($source['read'](),$begin,$end),['state'=>'observed']);
  }catch(Throwable){/* Never disclose a provider error, title, account or token. */}
  $rows[]=$row;
 }
 return $rows;
}
function recurrence_overlap(array $busy,int $s,int $e):?string {
 foreach($busy as[$a,$b,$kind])if(comm_overlap($s,$e,$a,$b))return $kind;return null;
}
function recurrence_receipt(array $r,string $date,string $state,int $now,string $reason='',?string $item=null):array {
 $prior=$r['occurrences'][$date]??null;
 if($prior&&$prior['state']===$state&&($prior['reason']??'')===$reason&&($prior['item']??null)===$item)return $prior;
 return ['state'=>$state,'first_seen'=>$prior['first_seen']??$now,'at'=>$now,'reason'=>$reason,'item'=>$item,'previous_blocker'=>$prior&&$prior['state']==='blocked'?$prior['reason']:($prior['previous_blocker']??'')];
}
/** Roll only within a reviewed finite series and the next 14 local dates.
 * All occurrence receipts + generated items are committed atomically. Existing
 * items remain authoritative after edits, cancellation or completion. */
function recurrence_generate(int $uid,int $now):array {
 return comm_lock('planner.series.'.$uid,function()use($uid,$now){
  // Match the website reservation lock order; no external API or provider mutation.
  return comm_lock('reservations',function()use($uid,$now){
   return comm_lock('planner.'.$uid,function()use($uid,$now){
    $series=recurrence_rows($uid);$items=planner_rows($uid);$byId=array_column($items,null,'id');$cfg=comm_config();$snapshot=comm_get('planner.calendar.'.$uid);
    $coverage=true;try{$busy=recurrence_busy($uid,$items,$cfg,$snapshot,$now);}catch(Throwable){$coverage=false;$busy=[];}
    $result=['created'=>0,'blocked'=>0,'missed'=>0,'review'=>0];
    usort($series,static fn($a,$b)=>[$a['created'],$a['id']]<=>[$b['created'],$b['id']]);
    return followup_atomic(function()use($uid,$now,$series,$byId,$coverage,$busy,$result){
     foreach($series as$r){
      if($r['state']==='retired')continue;
      $original=$r['occurrences'];$day=(new DateTimeImmutable('@'.$now))->setTimezone(comm_zone($r['zone']))->format('Y-m-d');
      $horizon=(new DateTimeImmutable($day.'T12:00:00Z'))->modify('+13 days')->format('Y-m-d');
      foreach(recurrence_dates($r)as$date){
       if($date>$horizon)break;
       $prior=$r['occurrences'][$date]??null;$id=recurrence_item_id($uid,$r['id'],$date);
       if($prior&&in_array($prior['state'],['created','missed','time_review'],true))continue;
       if(isset($byId[$id])){
        $item=$byId[$id];if((int)($item['user']??0)!==$uid||($item['series_source']['id']??'')!==$r['id']||($item['series_source']['date']??'')!==$date)throw new RuntimeException('Recurring occurrence identity mismatch.');
        $r['occurrences'][$date]=recurrence_receipt($r,$date,'created',$now,'',$id);continue;
       }
       try{[$s,$e]=recurrence_interval($r,$date);}catch(InvalidArgumentException){
        $r['occurrences'][$date]=recurrence_receipt($r,$date,'time_review',$now,'Nonexistent or ambiguous local time; choose an individual replacement manually.');$result['review']++;continue;
       }
       if($s<=$now){
        $r['occurrences'][$date]=recurrence_receipt($r,$date,'missed',$now,$r['state']==='paused'?'Series paused when scanned; original occurrence retained.':'Original start passed without an activity. Review rather than backdate.');$result['missed']++;continue;
       }
       if($r['state']==='paused')continue;
       $block=!$coverage?'Existing timing coverage unavailable':recurrence_overlap($busy,$s,$e);
       if(!$block&&count($byId)>=5000)$block='Planner capacity reached';
       if($block){$r['occurrences'][$date]=recurrence_receipt($r,$date,'blocked',$now,$block);$result['blocked']++;continue;}
       if($result['created']>=50)continue; // Remaining dates stay visible as not generated; next scan continues.
       // No recipient, external invitation or calendar export.
       $fields=planner_fields(['title'=>$r['title'],'start'=>$date.'T'.$r['start'],'end'=>$date.'T'.$r['end'],'kind'=>$r['kind'],'priority'=>$r['priority'],'notes'=>$r['notes'],'reminder'=>20,'reminder_sequence'=>'paired','recipients'=>''],$r['zone']);
       $item=$fields+['entity'=>$r['entity'],'id'=>$id,'user'=>$uid,'status'=>'planned','created'=>$now,'updated'=>$now,'version'=>1,'series_source'=>['id'=>$r['id'],'date'=>$date],'history'=>[['at'=>$now,'action'=>'recurring series generated','series'=>$r['id'],'date'=>$date]]];
       comm_put('planner.item.'.$uid.'.'.$id,$item);$byId[$id]=$item;$busy[]=[$s,$e,'local activity'];
       $r['occurrences'][$date]=recurrence_receipt($r,$date,'created',$now,'',$id);$result['created']++;
      }
      if($r['occurrences']!==$original){$r['updated']=$now;$r['version']++;comm_put(recurrence_key($uid,$r['id']),$r);}
     }
     return $result;
    });
   });
  });
 });
}
function recurrence_exceptions(int $uid,int $now,string $selected,array $items):array {
 $out=[];
 foreach(recurrence_rows($uid)as$r){if(!portfolio_match($r,$selected))continue;
  $url='/write/program/recurring?id='.$r['id'];$local=(new DateTimeImmutable('@'.$now))->setTimezone(comm_zone($r['zone']));$day=$local->format('Y-m-d');
  $horizon=$local->modify('+13 days')->format('Y-m-d');
  foreach(recurrence_dates($r)as$date){
   if($date>$horizon)break;
   $o=$r['occurrences'][$date]??null;$state=$o['state']??'not_generated';$reason='';$critical=false;
   if($state==='created'){
    if(!isset($items[$o['item']])){$reason='Previously generated item is unavailable; review the source. It will not be recreated automatically.';$critical=true;}
   }elseif(isset($o['resolution']))continue;
   elseif(in_array($state,['missed','time_review'],true)){$reason=$o['reason'];$critical=true;}
   elseif($r['state']==='retired')continue;
   elseif($state==='blocked'){$reason='Blocked recurring occurrence: '.$o['reason'].'.';$critical=$date<=$local->modify('+3 days')->format('Y-m-d')&&$r['state']==='active';}
   elseif($r['state']==='active'){
    $reason='Approved occurrence has not yet been generated. Run or inspect the existing worker.';$critical=$date<=$local->modify('+1 day')->format('Y-m-d');
   }
   if($reason!=='')$out[]=['kind'=>'recurring activity','title'=>$r['title'].' · '.$date,'entity'=>$r['entity'],'reason'=>$reason,'url'=>$url.'#occurrence-'.$date,'critical'=>$critical,'due_sort'=>(new DateTimeImmutable($date.'T12:00:00Z'))->getTimestamp()];
  }
 }
 return $out;
}
function recurrence_resolve(int $uid,string $id,array $in,int $now):array {
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm resolution of this occurrence.');
 $date=comm_date($in['date']??null);$reason=planner_text($in['reason']??'','Resolution evidence',500,true);
 return comm_lock('planner.series.'.$uid,function()use($uid,$id,$in,$now,$date,$reason){
  $r=recurrence_owned($uid,$id);if((string)$r['version']!==(string)($in['version']??''))throw new RuntimeException('The series changed. Reload.');
  $o=$r['occurrences'][$date]??null;if(!$o||!in_array($o['state'],['missed','time_review'],true)||isset($o['resolution']))throw new InvalidArgumentException('Choose an unresolved missed or invalid-time occurrence.');
  $r['occurrences'][$date]['resolution']=['at'=>$now,'reason'=>$reason];$r['version']++;$r['updated']=$now;comm_put(recurrence_key($uid,$id),$r);return $r;
 });
}
function recurrence_dispatch(string $path):bool {
 if($path!=='/write/program/recurring')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];$error='';$series=null;
 if(isset($_GET['id']))try{$series=recurrence_owned($uid,followup_id($_GET['id']));}catch(InvalidArgumentException){not_found();return true;}
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';
  if($action==='create'){$series=recurrence_create($uid,$_POST,time());flash('success','Finite private series approved. Generate upcoming activities now, or use the existing enabled owner worker.');}
  elseif($action==='generate'){if(($_POST['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm generating upcoming activities from approved series.');$res=recurrence_generate($uid,time());flash('success',$res['created'].' local activities generated; '.$res['blocked'].' blocked; '.$res['missed'].' missed; '.$res['review'].' time reviews. No calendar invitation or email was sent.');}
  elseif($series&&($_POST['series']??'')===$series['id']&&$action==='state'){$series=recurrence_change($uid,$series['id'],$_POST,time());flash('success','Series decision saved. Existing activities are unchanged.');}
  elseif($series&&($_POST['series']??'')===$series['id']&&$action==='resolve'){$series=recurrence_resolve($uid,$series['id'],$_POST,time());flash('success','Occurrence review retained. No activity was backdated.');}
  else throw new InvalidArgumentException('Choose a recurring activity action.');
  redirect(url('/write/program/recurring'.($series?'?id='.$series['id']:'')));
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'The series action could not be completed. Saved records remain unchanged.';if($series)$series=recurrence_owned($uid,$series['id']);}}
 $all=recurrence_rows($uid);$prefs=planner_effective_preferences($uid);$worker=comm_get('planner.series.worker.'.$uid);$cfg=comm_config();$workerEnabled=!empty($cfg['worker'])&&(int)($cfg['owner']??0)===$uid;
 render_write('recurring_program',['writeTitle'=>'Recurring activities','series'=>$series,'allSeries'=>$all,'prefs'=>$prefs,'worker'=>$worker,'workerEnabled'=>$workerEnabled,'error'=>$error]);return true;
}
function recurrence_work(int $uid,int $now):void {
 if($uid<1)return;
 $key='planner.series.worker.'.$uid;$last=comm_get($key);
 if(($last['attempted']??0)>$now-900)return;
 comm_put($key,['attempted'=>$now,'state'=>'running','heartbeat'=>$last['heartbeat']??null]);
 try{$r=recurrence_generate($uid,$now);comm_put($key,['attempted'=>$now,'heartbeat'=>$now,'state'=>'checked','counts'=>$r]);}
 catch(Throwable){comm_put($key,['attempted'=>$now,'heartbeat'=>$last['heartbeat']??null,'state'=>'review required']);}
}
