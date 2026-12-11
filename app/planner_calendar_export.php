<?php
declare(strict_types=1);

/** Explicitly reviewed private Google Calendar copy of one local program item.
 * This is not an invitation, automatic synchronizer or grant expansion.
 * Persist before POST; uncertain outcomes reconcile by GET, never by blind retry. */
function planner_export_key(int $uid,string $id):string {
 if($uid<1||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Choose a program item.');
 return 'planner.export.'.$uid.'.'.$id;
}
function planner_export_read(int $uid,string $id):array {return comm_get(planner_export_key($uid,$id));}
function planner_export_fingerprint(array $a):string {
 return hash('sha256',publishing_json([(int)$a['id'],(int)$a['user_id'],$a['google_sub'],$a['display_name'],$a['status'],$a['verified_at'],$a['scopes_json'],$a['selected_json'],$a['calendars_json']]));
}
function planner_export_choices(int $uid):array {
 $out=[];
 foreach(google_calendar_accounts($uid)as$a){
  if($a['status']!=='connected'||!planner_calendar_write_allowed(publishing_decode($a['scopes_json'])))continue;
  $fingerprint=planner_export_fingerprint($a);$selected=publishing_decode($a['selected_json']);
  foreach(publishing_decode($a['calendars_json'])as$c){
   $id=$c['id']??null;if(!is_string($id)||$id===''||$id==='primary'||strlen($id)>1024||($c['access']??'')!=='owner'||!in_array($id,$selected,true))continue;
   $choice=['account_id'=>(int)$a['id'],'subject'=>$a['google_sub'],'account'=>$a['display_name'],'calendar_id'=>$id,'calendar'=>$c['name']??$id,'fingerprint'=>$fingerprint];
   $out[hash('sha256',publishing_json([$choice['account_id'],$id,$fingerprint]))]=$choice;
  }
 }
 return $out;
}
function planner_export_digest(array $r):string {
 return hash('sha256',publishing_json([$r['item'],$r['owner'],$r['item_version'],$r['title'],$r['start'],$r['end'],$r['timezone'],$r['entity'],$r['destination'],$r['event_id']]));
}
function planner_export_same_source(array $r,array $item):bool {
 return (int)($r['owner']??0)===(int)$item['user']&&($r['item']??'')===$item['id']&&(int)($r['item_version']??0)===(int)$item['version']&&($item['status']??'')==='planned'&&$r['title']===$item['title']&&$r['start']===$item['start']&&$r['end']===$item['end']&&$r['timezone']===$item['timezone']&&$r['entity']===portfolio_record_context($item);
}
function planner_export_prepare(int $uid,string $id,array $in):array {
 return comm_lock('planner.'.$uid,function()use($uid,$id,$in){
  $item=planner_owned($uid,$id);$prior=planner_export_read($uid,$id);
  if(($item['status']??'')!=='planned'||$item['start']<=time()||(string)$item['version']!==(string)($in['version']??''))throw new RuntimeException('Choose the current version of a future planned activity.');
  if($prior&&$prior['state']!=='draft')throw new RuntimeException('An export already exists. Reconcile it instead of creating another event.');
  if((string)($prior['revision']??0)!==(string)($in['revision']??''))throw new RuntimeException('The calendar proposal changed. Reload it.');
  $key=$in['destination']??null;$choices=planner_export_choices($uid);
  if(!is_string($key)||!isset($choices[$key]))throw new InvalidArgumentException('Choose one current selected owned calendar with an event-write grant.');
  $d=$choices[$key];$r=['owner'=>$uid,'item'=>$id,'item_version'=>(int)$item['version'],'title'=>$item['title'],'start'=>(int)$item['start'],'end'=>(int)$item['end'],'timezone'=>$item['timezone'],'entity'=>portfolio_record_context($item),'destination'=>$d,'event_id'=>'vnp'.hash('sha256',$uid.'|'.$id),'state'=>'draft','revision'=>(int)($prior['revision']??0)+1,'prepared_at'=>time(),'audit'=>[]];
  $r['digest']=planner_export_digest($r);comm_put(planner_export_key($uid,$id),$r);return $r;
 });
}
function planner_export_state(array $r,string $state):array {
 $r['state']=$state;$r['revision']++;$r['updated_at']=time();$r['audit'][]=['state'=>$state,'at'=>time()];$r['audit']=array_slice($r['audit'],-100);
 comm_put(planner_export_key((int)$r['owner'],$r['item']),$r);return $r;
}
function planner_export_payload(array $r):array {
 return ['id'=>$r['event_id'],'summary'=>$r['title'],'start'=>['dateTime'=>gmdate(DATE_ATOM,$r['start']),'timeZone'=>$r['timezone']],'end'=>['dateTime'=>gmdate(DATE_ATOM,$r['end']),'timeZone'=>$r['timezone']],'visibility'=>'private','transparency'=>'opaque','reminders'=>['useDefault'=>false],'extendedProperties'=>['private'=>['wnPlannerItem'=>$r['item'],'wnPlannerDigest'=>$r['digest']]]];
}
function planner_export_base(string $calendar):string {return 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($calendar).'/events';}
function planner_export_time(mixed $value):int {
 if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:Z|[+-]\d{2}:\d{2})$/D',$value))throw new RuntimeException('Calendar returned an invalid time.');
 try{return (new DateTimeImmutable($value))->getTimestamp();}catch(Throwable){throw new RuntimeException('Calendar returned an invalid time.');}
}
function planner_export_matches(array $r,array $e):bool {
 try{return ($e['id']??'')===$r['event_id']&&($e['status']??'')==='confirmed'&&($e['summary']??'')===$r['title']&&planner_export_time($e['start']['dateTime']??null)===$r['start']&&planner_export_time($e['end']['dateTime']??null)===$r['end']&&($e['visibility']??'')==='private'&&($e['transparency']??'opaque')==='opaque'&&!empty($e['organizer']['self'])&&empty($e['attendees'])&&empty($e['attendeesOmitted'])&&empty($e['recurrence'])&&empty($e['conferenceData'])&&empty($e['attachments'])&&empty($e['description'])&&empty($e['location'])&&($e['reminders']['useDefault']??null)===false&&empty($e['reminders']['overrides'])&&($e['extendedProperties']['private']['wnPlannerItem']??'')===$r['item']&&($e['extendedProperties']['private']['wnPlannerDigest']??'')===$r['digest']&&is_string($e['etag']??null)&&$e['etag']!=='';}catch(Throwable){return false;}
}
function planner_export_account(array $r,bool $readOnlyReconcile=false):array {
 $a=google_calendar_owned((int)$r['destination']['account_id'],(int)$r['owner']);
 $d=$r['destination'];if($a['status']!=='connected'||!hash_equals($d['subject'],$a['google_sub'])||(!$readOnlyReconcile&&(!hash_equals($d['fingerprint'],planner_export_fingerprint($a))||!planner_calendar_write_allowed(publishing_decode($a['scopes_json']))))||!in_array($d['calendar_id'],publishing_decode($a['selected_json']),true))throw new RuntimeException('The calendar account, selection or grant changed. Prepare or reconcile with the original account; never switch automatically.');
 return $a;
}
function planner_export_headers(array $r,callable $http,callable $token,bool $readOnlyReconcile=false):array {
 $a=planner_export_account($r,$readOnlyReconcile);$h=publishing_bearer($token($a));planner_export_account($r,$readOnlyReconcile);
 $who=$http('GET','https://openidconnect.googleapis.com/v1/userinfo',$h)['data']??[];
 if(($who['sub']??null)!==$r['destination']['subject']||($who['email_verified']??null)!==true)throw new RuntimeException('Calendar identity could not be independently verified.');
 owner_identity_require_primary((string)($who['email']??''));
 $calendar=$http('GET','https://www.googleapis.com/calendar/v3/users/me/calendarList/'.rawurlencode($r['destination']['calendar_id']),$h)['data']??[];
 if(($calendar['id']??'')!==$r['destination']['calendar_id']||($calendar['accessRole']??'')!=='owner'||!empty($calendar['deleted']))throw new RuntimeException('The exact calendar is no longer owned or accessible.');
 return $h;
}
function planner_export_lookup(array $r,array $h,callable $http):?array {
 try{$data=$http('GET',planner_export_base($r['destination']['calendar_id']).'/'.$r['event_id'],$h)['data']??null;if(!is_array($data)||!isset($data['id']))throw new RuntimeException('Calendar readback did not return an event.');return $data;}
 catch(PublishingRemoteException $e){if($e->httpStatus===404)return null;throw $e;}
}
function planner_export_freebusy(array $h,array $ids,int $start,int $end,callable $http):void {
 if(!$ids)return;
 if(count($ids)>30)throw new RuntimeException('Too many calendars in a conflict check.');
 $body=['timeMin'=>gmdate(DATE_ATOM,$start),'timeMax'=>gmdate(DATE_ATOM,$end),'items'=>array_map(static fn($id)=>['id'=>$id],$ids)];
 $result=$http('POST','https://www.googleapis.com/calendar/v3/freeBusy',$h,$body)['data']['calendars']??null;
 if(!is_array($result))throw new RuntimeException('Calendar availability is unavailable.');
 foreach($ids as$id){$c=$result[$id]??null;if(!is_array($c)||!empty($c['errors'])||!isset($c['busy'])||!is_array($c['busy']))throw new RuntimeException('At least one selected calendar could not be checked.');
  foreach($c['busy']as$b){$s=planner_export_time($b['start']??null);$e=planner_export_time($b['end']??null);if($e<=$s)throw new RuntimeException('Calendar availability returned an invalid interval.');if(comm_overlap($start,$end,$s,$e))throw new RuntimeException('A selected calendar is busy at this time. Review the original calendars before continuing.');}
 }
}
function planner_export_local_conflicts(int $uid,array $r,array $cfg):void {
 foreach(planner_rows($uid)as$p)if($p['id']!==$r['item']&&!in_array($p['status'],['cancelled','completed'],true)&&comm_overlap($r['start'],$r['end'],$p['start'],$p['end']))throw new RuntimeException('Another local program activity overlaps this time.');
 if((int)($cfg['owner']??0)===$uid){
  $buffer=(int)($cfg['buffer']??0)*60;
  foreach(comm_records('booking')as$b)if(booking_reservation_active($b['status']??null)){
   if(!is_int($b['start']??null)||!is_int($b['end']??null)||$b['end']<=$b['start'])throw new RuntimeException('A retained booking has incomplete timing. Review it before scheduling another event.');
   if(comm_overlap($r['start'],$r['end'],$b['start']-$buffer,$b['end']+$buffer))throw new RuntimeException('A website booking or its buffer overlaps this activity.');
  }
  foreach(booking_blocks_busy($cfg)as[$s,$e])if(comm_overlap($r['start'],$r['end'],$s,$e))throw new RuntimeException('A travel or time-off block overlaps this activity.');
 }
 $snapshot=comm_get('planner.calendar.'.$uid);
 foreach($snapshot['events']??[]as$e)if(($e['source']??'')!=='google'&&comm_overlap($r['start'],$r['end'],$e['start'],$e['end']))throw new RuntimeException('A previously observed non-Google meeting overlaps this time. Review the source meeting and refresh.');
}
function planner_export_availability(int $uid,array $r,array $h,callable $http,callable $token,array $cfg):void {
 $accounts=google_calendar_accounts($uid);$checked=[];$total=0;$active=0;
 foreach($accounts as$a){
  $ids=publishing_decode($a['selected_json']);if(!$ids)continue;
  if($a['status']!=='connected'||++$active>10||($total+=count($ids))>90)throw new RuntimeException('Selected calendar coverage is unavailable or exceeds the synchronous check limit.');
  $headers=(int)$a['id']===(int)$r['destination']['account_id']?$h:publishing_bearer($token($a));
  planner_export_freebusy($headers,$ids,$r['start'],$r['end'],$http);$checked[(int)$a['id']]=true;
 }
 if(empty($checked[$r['destination']['account_id']]))throw new RuntimeException('Destination availability was not checked.');
 if((int)($cfg['owner']??0)===$uid&&!empty($cfg['enabled'])){
  foreach($cfg['required_accounts']??[]as$id)if(empty($checked[(int)$id]))throw new RuntimeException('A required booking conflict calendar was not checked.');
  $c=comm_writer_connection($cfg);planner_export_freebusy(publishing_bearer(publishing_access_token($c)),[$c['selected_resource']],$r['start'],$r['end'],$http);
  if(!empty($cfg['microsoft_required'])){
   $data=$http('GET','https://graph.microsoft.com/v1.0/me/calendarView?'.http_build_query(['startDateTime'=>gmdate(DATE_ATOM,$r['start']),'endDateTime'=>gmdate(DATE_ATOM,$r['end']),'$top'=>1000,'$select'=>'start,end,isCancelled,showAs']),array_merge(publishing_bearer(meetings_access_token('microsoft',$uid)),['Prefer: outlook.timezone="UTC"']))['data'];
   foreach(ms_busy_rows($data)as[$s,$e])if(comm_overlap($r['start'],$r['end'],$s,$e))throw new RuntimeException('A required Outlook calendar is busy.');
  }
 }
 if(function_exists('ms_booking_busy'))foreach(ms_booking_busy($uid,gmdate(DATE_ATOM,$r['start']),gmdate(DATE_ATOM,$r['end']))as[$s,$e])if(comm_overlap($r['start'],$r['end'],$s,$e))throw new RuntimeException('A required Microsoft calendar is busy.');
}
function planner_export_execute(int $uid,string $id,array $in,?callable $http=null,?callable $token=null):array {
 $http??='publishing_http';$token??='google_calendar_token';
 // Reservation lock also serializes local website booking decisions. Provider changes outside
 // the application can still race with any availability check; never promise atomic free/busy.
 return comm_lock('reservations',function()use($uid,$id,$in,$http,$token){
  return comm_lock('planner.'.$uid,function()use($uid,$id,$in,$http,$token){
   $r=planner_export_read($uid,$id);$item=planner_owned($uid,$id);
   if(!$r||$r['state']!=='draft'||(string)$r['revision']!==(string)($in['revision']??'')||!is_string($in['digest']??null)||!hash_equals($r['digest'],$in['digest'])||!hash_equals($r['digest'],planner_export_digest($r))||($in['confirm']??'')!=='1')throw new RuntimeException('Review and confirm the exact calendar proposal.');
   if(!planner_export_same_source($r,$item)||$r['start']<=time())throw new RuntimeException('The program item changed or its time passed. Prepare a fresh proposal.');
   $cfg=comm_config();planner_export_local_conflicts($uid,$r,$cfg);
   $h=planner_export_headers($r,$http,$token);$existing=planner_export_lookup($r,$h,$http);
   if($existing!==null){
    if(!planner_export_matches($r,$existing)){planner_export_state($r,'unconfirmed');throw new RuntimeException('An event with this reserved identifier already exists. Check the original calendar; no replacement was made.');}
    $r['etag']=$existing['etag'];return planner_export_state($r,'verified');
   }
   planner_export_availability($uid,$r,$h,$http,$token,$cfg);planner_export_account($r);
   $r=planner_export_state($r,'attempting');
   try{
    $http('POST',planner_export_base($r['destination']['calendar_id']).'?sendUpdates=none',$h,planner_export_payload($r),false,true);
    $event=planner_export_lookup($r,$h,$http);
    if($event===null||!planner_export_matches($r,$event))throw new RuntimeException('Event readback did not match the reviewed proposal.');
    $r['etag']=$event['etag'];return planner_export_state($r,'verified');
   }catch(Throwable){planner_export_state($r,'unconfirmed');throw new RuntimeException('Calendar creation is unconfirmed. Reconcile by reading the original event; do not submit it again.');}
  });
 });
}
function planner_export_reconcile(int $uid,string $id,array $in,?callable $http=null,?callable $token=null):array {
 $http??='publishing_http';$token??='google_calendar_token';
 return comm_lock('planner.'.$uid,function()use($uid,$id,$in,$http,$token){
  planner_owned($uid,$id);$r=planner_export_read($uid,$id);
  if(!$r||!in_array($r['state'],['attempting','unconfirmed','verified','needs_review'],true)||(string)$r['revision']!==(string)($in['revision']??''))throw new RuntimeException('Reload the existing calendar operation.');
  // Reauthorization may refresh the grant, but read-only reconciliation may only use the original subject and exact selected owned calendar.
  $h=planner_export_headers($r,$http,$token,true);$event=planner_export_lookup($r,$h,$http);
  if($event===null||!planner_export_matches($r,$event))return planner_export_state($r,'needs_review');
  $r['etag']=$event['etag'];return planner_export_state($r,'verified');
 });
}
/** Match only exact verified copies that still represent an open local activity.
 * A changed or deleted source/remote event is not silently hidden. */
function planner_export_links(int $uid,array $items):array {
 $byId=[];foreach($items as$i)$byId[$i['id']]=$i;$links=[];
 foreach(comm_records('planner.export.'.$uid,5000)as$r){
  $item=$byId[$r['item']??'']??null;
  if(($r['state']??'')!=='verified'||!$item||($item['status']??'')!=='planned')continue;
  if($item['title']!==$r['title']||$item['start']!==$r['start']||$item['end']!==$r['end']||portfolio_record_context($item)!==$r['entity'])continue;
  $links[$r['destination']['calendar_id'].'|'.$r['event_id']]=$r;
 }
 return $links;
}
function planner_export_protected_notice(array $account,string $calendar):bool {
 if(booking_protected_sender($calendar)||owner_identity_is_alias($calendar))return true;
 foreach(['isaac@ubunifuinstitute.com','isaac@goblisfoundation.org','isaac@afritracelink.com']as$email)if(owner_identity_label_is((string)($account['display_name']??''),$email))return true;
 return false;
}
function planner_export_duplicate(array $links,array $remote,bool $forReminder=false):bool {
 $r=$links[($remote['calendar_id']??'').'|'.($remote['event_id']??'')]??null;
 return $r!==null&&($remote['source']??'')==='google'&&$remote['title']===$r['title']&&$remote['start']===$r['start']&&$remote['end']===$r['end']&&($forReminder||($remote['etag']??'')===($r['etag']??null))&&empty($remote['stale']);
}
function planner_export_dispatch(string $path):bool {
 if($path!=='/write/program/calendar')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];$error='';
 try{$id=planner_text($_GET['id']??'','Item',32,true);$item=planner_owned($uid,$id);}catch(InvalidArgumentException){not_found();return true;}
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';
  if($action==='prepare'){planner_export_prepare($uid,$id,$_POST);flash('success','Exact calendar proposal prepared. Nothing has been written to Google.');}
  elseif($action==='execute'){planner_export_execute($uid,$id,$_POST);flash('success','Private calendar event independently verified. No guest invitation requested.');}
  elseif($action==='reconcile'){$r=planner_export_reconcile($uid,$id,$_POST);flash('success',$r['state']==='verified'?'Original calendar event verified.':'Readback differs or is unavailable. Review the original calendar; no event was created or changed.');}
  else throw new InvalidArgumentException('Choose a calendar action.');
  redirect(url('/write/program/calendar?id='.$id));
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'The calendar operation could not be completed. Review the saved operation before proceeding.';}}
 $item=planner_owned($uid,$id);$operation=planner_export_read($uid,$id);$choices=planner_export_choices($uid);
 render_write('planner_calendar_export',['writeTitle'=>'Private calendar export','item'=>$item,'operation'=>$operation,'choices'=>$choices,'error'=>$error]);return true;
}
