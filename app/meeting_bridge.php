<?php
declare(strict_types=1);

/** Connect already-observed meeting data and explicitly selected artifacts to
 * the existing private notes/AI workbench. No provider writes or AI calls. */
function meeting_bridge_platforms():array {
 return ['google'=>'Google Meet','zoom'=>'Zoom','webex'=>'Cisco Webex','microsoft'=>'Microsoft Teams'];
}
function meeting_bridge_provider(mixed $p):string {
 if(!is_string($p)||!isset(meeting_bridge_platforms()[$p]))throw new InvalidArgumentException('Choose one of the four meeting platforms.');
 return $p;
}
function meeting_bridge_time(mixed $value,mixed $zone):?int {
 if(!is_string($value)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d{1,9})?(Z|[+-]\d{2}:\d{2})?$/D',$value,$m))return null;
 if(!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||(int)$m[4]>23||(int)$m[5]>59||(int)$m[6]>59)return null;
 try{
  $offset=$m[7]??'';
  if($offset!==''&&$offset!=='Z'&&(abs((int)substr($offset,0,3))>14||(int)substr($offset,4,2)>59||abs((int)substr($offset,0,3))===14&&(int)substr($offset,4,2)!==0))return null;
  // Fractional seconds are unnecessary for the agenda, and Graph may use seven digits.
  $local=substr($value,0,19);$canonical=$local.$offset;
  $tz=$offset!==''?new DateTimeZone('UTC'):new DateTimeZone(is_string($zone)&&$zone!==''?$zone:'UTC');
  $d=new DateTimeImmutable($canonical,$tz);
  if($d->format('Y-m-d\TH:i:s')!==$local)return null;
  // An offset-free DST fold is ambiguous. Do not silently choose one of two instants.
  if($offset===''){
   $ts=$d->getTimestamp();$trans=$tz->getTransitions($ts-86400,$ts+86400);
   if(is_array($trans))for($i=1;$i<count($trans);$i++)if($trans[$i]['offset']<$trans[$i-1]['offset']){
    $wall=strtotime($local.'Z');$lo=$trans[$i]['ts']+$trans[$i]['offset'];$hi=$trans[$i]['ts']+$trans[$i-1]['offset'];
    if($wall>=$lo&&$wall<$hi)return null;
   }
  }
  return $d->getTimestamp();
 }catch(Throwable){return null;}
}
function meeting_bridge_interval(string $p,array $m):array {
 meeting_bridge_provider($p);
 $zone=$p==='microsoft'?($m['start']['timeZone']??'UTC'):($m['timezone']??'UTC');
 $start=meeting_bridge_time($p==='microsoft'?($m['start']['dateTime']??null):($m['start_time']??$m['start']??null),$zone);$end=null;
 if($start!==null){
  if($p==='zoom'){
   $duration=filter_var($m['duration']??null,FILTER_VALIDATE_INT);if($duration!==false&&$duration>=1&&$duration<=10080)$end=$start+$duration*60;
  }elseif($p==='microsoft')$end=meeting_bridge_time($m['end']['dateTime']??null,$m['end']['timeZone']??$zone);
  else $end=meeting_bridge_time($m['end']??null,$zone);
 }
 if($start===null||$end===null||$end<=$start)$end=null;
 $raw=$p==='zoom'?($m['uuid']??$m['id']??null):($m['id']??null);
 $ref=(is_string($raw)||is_int($raw))&&(string)$raw!==''&&strlen((string)$raw)<=1024?hash('sha256',(string)$raw):'';
 return ['start_ts'=>$start,'end_ts'=>$end,'provider_reference'=>$ref];
}
function meeting_bridge_snapshot(int $uid):array {
 if($uid<1)throw new InvalidArgumentException('Sign in to your meeting workspace.');
 $snapshot=comm_get('planner.calendar.'.$uid);$rows=[];
 foreach($snapshot['events']??[]as$r){
  if(!is_array($r)||!isset(meeting_bridge_platforms()[$r['source']??''])||!is_string($r['id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$r['id'])||!is_int($r['start']??null)||!is_int($r['end']??null)||$r['end']<=$r['start']||!is_string($r['title']??null)||!empty($r['all_day']))continue;
  $platform=$r['source'];
  // Outlook and Calendar may also include ordinary appointments. Only label a
  // calendar row as a provider meeting if it contains a validated join URL.
  $join=is_string($r['join']??null)?$r['join']:'';
  if($platform==='google'){
   if($join==='')continue;$match=null;
   foreach(array_keys(meeting_bridge_platforms())as$p)try{if(meetings_link($join,$p)!==''){$match=$p;break;}}catch(InvalidArgumentException){}
   if($match===null)continue;$platform=$match;
  }elseif($platform==='microsoft'&&$join==='')continue;
  try{$join=meetings_link($join,$platform);}catch(InvalidArgumentException){$join='';}
  if(($r['source']==='microsoft'||$r['source']==='google')&&$join==='')continue;
  $reference=hash('sha256',json_encode([$r['source'],$r['account_id']??null,$r['calendar_id']??null,$r['source_account']??null,$r['event_id']??null,$r['provider_reference']??null,$r['start'],($r['event_id']??'')===''&&($r['provider_reference']??'')===''?$r['id']:null],JSON_THROW_ON_ERROR));
  $row=['id'=>$r['id'],'provider'=>$platform,'title'=>$r['title'],'start'=>$r['start'],'end'=>$r['end'],'estimated'=>!empty($r['end_estimated']),'stale'=>!empty($r['stale'])||($snapshot['observed']??0)<time()-900,'observed'=>(int)($snapshot['observed']??0),'reference'=>$reference,'join'=>$join];
  $row['selection']=hash('sha256',json_encode([$row['reference'],$row['title'],$row['start'],$row['end'],$row['observed'],$row['estimated']],JSON_THROW_ON_ERROR));
  // Use the full selected row hash to avoid ambiguous legacy IDs.
  $rows[$row['selection']]=$row;
 }
 uasort($rows,static fn($a,$b)=>[$a['start'],$a['reference']]<=>[$b['start'],$b['reference']]);
 return ['rows'=>$rows,'observed'=>$snapshot['observed']??null,'incomplete'=>!empty($snapshot['errors'])||!empty($snapshot['truncated'])];
}
function meeting_bridge_note(int $uid,array $in):array {
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm retaining this selected information privately. No AI is called.');
 $entity=portfolio_context($in['entity']??null);$zone=comm_zone(planner_effective_preferences($uid)['timezone']);
 $kind=$in['kind']??'';
 if($kind==='schedule'){
  $selection=$in['selection']??null;$rows=meeting_bridge_snapshot($uid)['rows'];if(!is_string($selection)||!isset($rows[$selection]))throw new InvalidArgumentException('The selected meeting observation changed. Review the current agenda.');
  $r=$rows[$selection];$provider=$r['provider'];$title=mb_substr($r['title'],0,240);
  $start=(new DateTimeImmutable('@'.$r['start']))->setTimezone($zone);$end=(new DateTimeImmutable('@'.$r['end']))->setTimezone($zone);$date=$start->format('Y-m-d');
  $text="Scheduled meeting information only; this does not establish attendance, discussion, decisions or commitments.\nPlatform: ".meeting_bridge_platforms()[$provider]."\nScheduled start: ".$start->format('Y-m-d H:i T')."\n".($r['estimated']?'Estimated end (placeholder): ':'Scheduled end: ').$end->format('Y-m-d H:i T')."\nObserved: ".gmdate('c',$r['observed']).($r['stale']?' (last known; refresh provider before relying on time)':'')."\n\nAgenda / notes: add the actual discussion here.";
  $request=substr(hash('sha256','meeting-schedule|'.$r['reference']),0,32);$source=['kind'=>'schedule','provider'=>$provider,'reference'=>$r['reference'],'observed'=>$r['observed'],'start'=>$r['start'],'end'=>$r['end'],'end_estimated'=>$r['estimated']];
 }elseif($kind==='google_transcript'){
  $id=$in['copy']??null;if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id))throw new InvalidArgumentException('Choose your saved Google Meet transcript.');
  $copy=gmeet_owned($id,$uid);if(isset($copy['entity'])&&$copy['entity']!==$entity)throw new InvalidArgumentException('Use the organisation retained with this transcript.');$entries=$copy['entries']??[];$first=filter_var($in['first']??null,FILTER_VALIDATE_INT);$last=filter_var($in['last']??null,FILTER_VALIDATE_INT);
  if($first===false||$last===false||$first<1||$last<$first||$last>count($entries))throw new InvalidArgumentException('Choose an exact range of saved transcript entries.');
  $provider='google';$title=reader_text($in['title']??'','Meeting title',240,true);
  $start=new DateTimeImmutable($copy['artifact']['start']);$date=$start->setTimezone($zone)->format('Y-m-d');
  $text="Selected Google Meet transcript excerpt (automated transcription; verify accuracy).\nEntries ".$first."–".$last." of ".count($entries).".\n";
  foreach(array_slice($entries,$first-1,$last-$first+1)as$entry)$text.="\nSpeaker ".(int)$entry['speaker']." · ".$entry['start']."\n".$entry['text']."\n";
  if(mb_strlen($text)>18000)throw new InvalidArgumentException('This selection exceeds the notes limit. Select a smaller range; the full saved transcript is unchanged.');
  $digest=hash('sha256',$text);$request=substr(hash('sha256','meeting-transcript|'.$id.'|'.$first.'|'.$last.'|'.$digest),0,32);
  $source=['kind'=>'google_transcript','provider'=>$provider,'reference'=>$id,'first'=>$first,'last'=>$last,'total'=>count($entries),'digest'=>$digest,'observed'=>(int)$copy['imported_at']];
 }elseif(in_array($kind,['manual','meet_addon'],true)){
  if($kind==='meet_addon'&&($entity==='unassigned'||($in['provider']??null)!=='google'))throw new InvalidArgumentException('Choose an explicit organisation for the Google Meet add-on handoff.');
  $provider=meeting_bridge_provider($in['provider']??null);$title=reader_text($in['title']??'','Meeting title',240,true);$date=comm_date($in['date']??'');
  $request=reader_text($in['request_id']??'','Request',32,true);if(!preg_match('/^[a-f0-9]{32}$/D',$request))throw new InvalidArgumentException('Reload the meeting capture form.');
  $text="User-provided meeting notes or transcript (not fetched or independently verified by this workspace).\nPlatform: ".meeting_bridge_platforms()[$provider]."\n\n".reader_text($in['notes']??'','Meeting notes or transcript',17500,true);
  $source=['kind'=>'manual','provider'=>$provider,'reference'=>hash('sha256',$request),'observed'=>time()];
  if($kind==='meet_addon'){
   $text="User-pasted Google Meet add-on scratchpad or shared agenda. This is not provider-fetched evidence, verified attendance, or approved minutes.\n\n".$text;
   $source['origin']='user-reported Meet add-on handoff';
   $source['digest']=hash('sha256',$text);
  }
 }else throw new InvalidArgumentException('Choose a meeting capture method.');
 return workspace_note_save($uid,['request_id'=>$request,'title'=>$title,'date'=>$date,'notes'=>$text,'report'=>'','entity'=>$entity],$source);
}
function meeting_bridge_dispatch(string $path):bool {
 if($path!=='/write/meetings/workbench')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];$error='';$copy=null;
 if(isset($_GET['copy']))try{if(!is_string($_GET['copy']))throw new InvalidArgumentException('Choose a saved transcript.');$copy=gmeet_owned($_GET['copy'],$uid);}catch(Throwable){not_found();return true;}
 if(is_post()){verify_csrf();try{
  if(!journeys_rate_limit('meeting-bridge',(string)$uid,30,3600))throw new RuntimeException('Meeting capture limit reached.');
  $note=meeting_bridge_note($uid,$_POST);flash('success','Private meeting notes opened. No provider meeting, invitation or AI request was created.');redirect(url('/write/notes?id='.$note['id']));
 }catch(InvalidArgumentException|RuntimeException $e){$error=$e->getMessage();}}
 try{$provider=meeting_bridge_provider($_GET['provider']??'google');}catch(InvalidArgumentException){$provider='google';}
 $addonCapture=($_GET['capture']??null)==='meet-addon'||(is_post()&&($_POST['kind']??null)==='meet_addon');
 if($addonCapture)$provider='google';
 $snapshot=meeting_bridge_snapshot($uid);
 $selection=is_string($_GET['selection']??null)?$_GET['selection']:'';$selected=$snapshot['rows'][$selection]??null;
 render_write('meeting_bridge',['writeTitle'=>'Meeting workbench connections','snapshot'=>$snapshot,'selected'=>$selected,'copy'=>$copy,'provider'=>$provider,'error'=>$error,'addonCapture'=>$addonCapture]);return true;
}
