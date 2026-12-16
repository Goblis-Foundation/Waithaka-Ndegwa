<?php
declare(strict_types=1);
/** Local, owner-only read model. No external calls, replicated source bodies,
 * personal identifiers, signing artwork, credentials or query retention. */
function knowledge_owner(int $uid):void {
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Private executive records are unavailable.');
}
function knowledge_kinds():array{return ['project'=>'Projects','commitment'=>'Commitments','agreement'=>'Agreements','document'=>'Documents','folder'=>'Correspondence folders','letter'=>'Letters','job'=>'Commercial jobs','rate'=>'Rate cards','speech'=>'Speeches','trip'=>'Travel','session'=>'Field production','note'=>'Notes and reports','voice'=>'Voice notes','relationship'=>'Relationships'];}
function knowledge_path(string $kind,string $id):string{
 if($kind==='letter'){
  if(!preg_match('/^([a-f0-9]{32})\.([a-f0-9]{32})$/D',$id,$m))throw new InvalidArgumentException('Invalid letter selector.');
  return '/write/letters?id='.$m[1].'&letter='.$m[2];
 }
 field_nonce($id);
 return match($kind){
  'project'=>'/write/projects?id='.$id,'commitment'=>'/write/followups?id='.$id,'agreement'=>'/write/agreements?id='.$id,'document'=>'/write/documents?id='.$id,'folder'=>'/write/letters?id='.$id,
  'job'=>'/write/jobs?kind=job&id='.$id,'rate'=>'/write/jobs?kind=rate&id='.$id,'speech'=>'/write/speeches?id='.$id,
  'trip'=>'/write/travel?id='.$id,'session'=>'/write/live-studio?id='.$id,'note'=>'/write/notes?id='.$id,'voice'=>'/write/voice?id='.$id,
  'relationship'=>'/write/relationships?id='.$id,default=>throw new InvalidArgumentException('Unsupported source.')
 };
}
function knowledge_text(mixed $v,int $limit=240):string{
 if(!is_string($v)||!mb_check_encoding($v,'UTF-8'))return '';
 $v=trim((string)preg_replace('/[\x00-\x1f\x7f]/u',' ',$v));return mb_substr($v,0,$limit,'UTF-8');
}
/** Project only explicitly allowlisted display fields; never serialize source
 * records wholesale. Source paths are constructed from fixed local routes. */
function knowledge_row(string $kind,array $r,?array $folder=null,?array $classification=null):array{
 $id=(string)($r['id']??'');$entity=portfolio_record_context($r);
 $title=knowledge_text($r['title']??'');$ref='';$party='';
 $state=knowledge_text($r['state']??$r['status']??'',80);
 $archived=!empty($r['archived'])||in_array($state,['archived','withdrawn'],true);
 $updated=(int)($r['updated']??$r['created']??0);$version=(int)($r['version']??0);
 if($kind==='folder'){
  $entity='personal';$title=knowledge_text(letter_folder_label($r));$party=knowledge_text($r['recipient_identity']['name']??$r['title']);$state=$archived?'archived':'active';
 }elseif($kind==='letter'){
  if(!$folder)throw new InvalidArgumentException('Letter folder required.');
  $id=$folder['id'].'.'.$id;$entity='personal';$title=knowledge_text($r['subject']??'');$party=knowledge_text($folder['recipient_identity']['name']??$folder['title']);
  $ref=knowledge_text($r['reference']??'',40);$version=(int)($r['revision']??0);$updated=(int)($folder['updated']??0);
  $archived=!empty($folder['archived']);$state=$archived?'archived':(!empty($r['delivery'])?'delivery recorded':(letter_reviewed($r)?'reviewed':'draft'));
 }elseif($kind==='agreement'){
  $party=knowledge_text($r['counterparty']??'');
 }elseif($kind==='job'){
  $party=knowledge_text($r['quote']['client']['name']??'');$state=knowledge_text($r['quote_state']??'',80);
 }elseif($kind==='relationship'){
  $title=knowledge_text(relation_label($r));$party=knowledge_text($r['identity']['name']);$state=$archived?'archived':'active';
 }
 if($title==='')$title=knowledge_kinds()[$kind].' record';
 $row=['kind'=>$kind,'id'=>$id,'entity'=>$entity,'title'=>$title,'reference'=>$ref,'party'=>$party,'state'=>$state,'archived'=>$archived,
  'updated'=>$updated,'version'=>$version,'path'=>knowledge_path($kind,$id)];
 // Filing metadata is an owner-reviewed search projection, never original body or retention evidence.
 if($kind==='document'&&$classification!==null&&$classification['version']>0){
  $row['filing']=['category'=>doclib_categories()[$classification['category']],'folder'=>knowledge_text($classification['folder'],120),'tags'=>array_map(static fn($t)=>knowledge_text($t,40),$classification['tags']),'version'=>$classification['version']];
  $row['updated']=max($row['updated'],(int)$classification['updated']);
 }
 $row['digest']=field_digest($row);return $row;
}
function knowledge_owned(int $uid,string $kind,string $id):array{
 knowledge_owner($uid);knowledge_path($kind,$id);
 if($kind==='letter'){[$fid,$lid]=explode('.',$id);$f=letter_owned($uid,$fid);return knowledge_row($kind,letter_entry($f,$lid),$f);}
 $r=match($kind){
  'project'=>execproj_owned($uid,$id),'commitment'=>followup_owned($uid,$id),'agreement'=>agreement_owned($uid,$id),'document'=>docbox_owned($uid,$id),
  'folder'=>letter_owned($uid,$id),'job','rate'=>cj_owned($uid,$kind,$id),'speech'=>speech_owned($uid,$id),
  'trip','session'=>field_owned($uid,$kind,$id),'note'=>workspace_note_owned($uid,$id),'voice'=>voice_owned($uid,$id),
  'relationship'=>relation_owned($uid,$id),default=>throw new InvalidArgumentException('Unsupported source.')
 };return knowledge_row($kind,$r,null,$kind==='document'?doclib_meta($uid,$r):null);
}
function knowledge_collection(int $uid,string $kind):array{
 knowledge_owner($uid);
 if($kind==='letter'){
  $out=[];foreach(letter_folders($uid)as$f)foreach($f['letters']as$l)$out[]=knowledge_row($kind,$l,$f);return $out;
 }
 $rows=match($kind){
  'project'=>execproj_rows($uid),'commitment'=>followup_rows($uid),'agreement'=>agreement_rows($uid),'document'=>docbox_records($uid),'folder'=>letter_folders($uid),
  'job','rate'=>cj_rows($uid,$kind),'speech'=>speech_rows($uid),'trip','session'=>field_rows($uid,$kind),
  'note'=>array_values(array_filter(comm_records('notes.'.$uid,2000),static fn($r)=>(int)($r['user']??0)===$uid)),
  'voice'=>array_values(array_filter(comm_records('voice.'.$uid,200),static fn($r)=>(int)($r['user']??0)===$uid)),
  'relationship'=>relation_rows($uid),default=>throw new InvalidArgumentException('Unsupported source.')
 };
 if($kind==='document'){$catalogue=doclib_catalogue($uid);return array_map(static fn($r)=>knowledge_row($kind,$r,null,doclib_meta($uid,$r,$catalogue)),$rows);}
 return array_map(static fn($r)=>knowledge_row($kind,$r),$rows);
}
/** Milestones and instruction scopes are navigable only. They cannot be bound
 * to relationships or submitted as standalone sources for an action. */
function knowledge_search_kinds(bool $linking=false):array{
 return $linking?knowledge_kinds():knowledge_kinds()+['milestone'=>'Project milestones','instruction'=>'Organisation instructions'];
}
function knowledge_milestones(int $uid,string $entity):array{
 knowledge_owner($uid);$rows=[];
 foreach(execproj_rows($uid)as$p){
  $context=portfolio_record_context($p);
  if($entity!=='all'&&$entity!==$context)continue;
  $pid=execproj_id($p['id']??null);$project=knowledge_text($p['title']??null);
  if(($p['user']??null)!==$uid||$project===''||!is_array($p['milestones']??null))throw new RuntimeException('Project unavailable.');
  foreach($p['milestones']as$key=>$m){
   $mid=execproj_id($m['id']??null);$title=knowledge_text($m['title']??null);
   if($key!==$mid||$title===''||!is_int($m['updated']??null)||!in_array($m['state']??null,['open','in_progress','completed','cancelled'],true))throw new RuntimeException('Milestone unavailable.');
   $rows[]=['kind'=>'milestone','id'=>$pid.'.'.$mid,'entity'=>$context,'title'=>$title,'reference'=>$project,'party'=>'',
    'state'=>str_replace('_',' ',$m['state']),'archived'=>!empty($p['archived'])||!empty($m['archived']),'updated'=>$m['updated'],
    'path'=>'/write/projects?id='.$pid.'#milestone-'.$mid];
  }
 }
 return $rows;
}
function knowledge_instructions(int $uid,string $entity):array{
 knowledge_owner($uid);$rows=[];
 foreach(orgguide_entities()as$slug=>$group){
  if($entity!=='all'&&$entity!==$slug)continue;
  foreach(orgguide_tasks()as$task=>$label){
   // Validate the current revision through the source reader. Never search
   // instruction text, earlier revisions, reasons or evidence.
   $g=orgguide_get($uid,$slug,$task);
   if(trim($g['text'])==='')continue;
   $at=$g['history'][$g['version']-1]['at']??null;
   if(!is_int($at)||$at<=0)throw new RuntimeException('Instruction revision unavailable.');
   $rows[]=['kind'=>'instruction','id'=>$slug.'.'.$task,'entity'=>$slug,'title'=>$label,'reference'=>$group,'party'=>'',
    'state'=>'Revision '.$g['version'],'archived'=>false,'updated'=>$at,'path'=>'/write/instructions?entity='.$slug.'&task='.$task];
  }
 }
 return $rows;
}
function knowledge_filters(array $in,bool $linking=false):array{
 $filters=[];
 foreach(['query','project','recipient']as$name){
  $q=$in[$name]??'';
  if(!is_string($q)||!mb_check_encoding($q,'UTF-8')||mb_strlen($q)>160||preg_match('/[\x00-\x1f\x7f]/u',$q))throw new InvalidArgumentException('Use up to 160 characters per search field.');
  $filters[$name]=trim($q);
 }
 $entity=field_choice($in['entity']??'personal',['all'=>'All owner contexts']+portfolio_entities(),'organisation context');
 $kind=field_choice($in['kind']??'all',['all'=>'All sources']+knowledge_search_kinds($linking),'source type');
 $from=$in['from']??'';$to=$in['to']??'';
 if($from!=='')$from=comm_date($from);if($to!=='')$to=comm_date($to);
 if($from!==''&&$to!==''&&$from>$to)throw new InvalidArgumentException('Start date must precede end date.');
 if($filters['query']===''&&$filters['project']===''&&$filters['recipient']===''&&$entity==='all'&&$kind==='all'&&$from===''&&$to==='')throw new InvalidArgumentException('Enter a search or choose a specific context, type or date range.');
 return $filters+['entity'=>$entity,'kind'=>$kind,'from'=>$from,'to'=>$to,'archived'=>($in['archived']??null)==='1'];
}
function knowledge_matches(array $r,array $f):bool{
 if(($f['entity']!=='all'&&$r['entity']!==$f['entity'])||($f['kind']!=='all'&&$r['kind']!==$f['kind'])||(!$f['archived']&&$r['archived']))return false;
 if(($f['recipient']??'')!==''&&mb_stripos($r['party'],$f['recipient'],0,'UTF-8')===false)return false;
 if(($f['project']??'')!==''){
  $parent=match($r['kind']){'project'=>$r['title'],'milestone'=>$r['reference'],default=>''};
  if(mb_stripos($parent,$f['project'],0,'UTF-8')===false)return false;
 }
 $date=$r['updated']>0?(new DateTimeImmutable('@'.$r['updated']))->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('Y-m-d'):'';
 if(($f['from']!==''&&($date===''||$date<$f['from']))||($f['to']!==''&&($date===''||$date>$f['to'])))return false;
 $hay=$r['title'].' '.$r['reference'].' '.$r['party'];if(isset($r['filing']))$hay.=' '.$r['filing']['category'].' '.$r['filing']['folder'].' '.implode(' ',$r['filing']['tags']);
 foreach(preg_split('/\s+/u',$f['query'],-1,PREG_SPLIT_NO_EMPTY)?:[]as$word)if(mb_stripos($hay,$word,0,'UTF-8')===false)return false;
 return true;
}
function knowledge_search(int $uid,array $f,bool $linking=false):array{
 knowledge_owner($uid);$kinds=array_keys(knowledge_search_kinds($linking));
 if($f['kind']!=='all')$kinds=array_intersect($kinds,[$f['kind']]);
 if(($f['project']??'')!=='')$kinds=array_intersect($kinds,['project','milestone']);
 if(($f['recipient']??'')!=='')$kinds=array_intersect($kinds,['folder','letter','agreement','job','relationship']);
 if(!$kinds)throw new InvalidArgumentException('Choose a source that supports the selected filters. Use project or recipient separately.');
 $matches=[];$coverage=[];$total=0;
 foreach($kinds as$kind){
  try{
   $rows=match($kind){
    'milestone'=>knowledge_milestones($uid,$f['entity']),
    'instruction'=>knowledge_instructions($uid,$f['entity']),
    default=>knowledge_collection($uid,$kind)
   };
   $sourceMatches=[];
   foreach($rows as$r)if(knowledge_matches($r,$f))$sourceMatches[]=$r;
   $count=count($sourceMatches);
   array_push($matches,...$sourceMatches);
   $coverage[$kind]=['state'=>'read','matched'=>$count];$total+=$count;
  }catch(Throwable){$coverage[$kind]=['state'=>'unavailable','matched'=>null];}
 }
 usort($matches,static fn($a,$b)=>[$b['updated'],$b['kind'],$b['id']]<=>[$a['updated'],$a['kind'],$a['id']]);
 return ['rows'=>array_slice($matches,0,80),'total'=>$total,'coverage'=>$coverage,'limited'=>$total>80];
}
/** One private relationship master per reviewed name/type/distinction and
 * organisation context. No automatic cross-account contact copying. */
function relation_key(int $uid,string $id):string{return 'relationship.record.'.$uid.'.'.field_nonce($id);}
function relation_owned(int $uid,string $id):array{
 knowledge_owner($uid);$r=comm_get(relation_key($uid,$id));if(!$r||($r['owner']??null)!==$uid||($r['id']??null)!==$id)throw new InvalidArgumentException('Private relationship unavailable.');return $r;
}
function relation_rows(int $uid):array{
 knowledge_owner($uid);$rows=array_values(array_filter(comm_records('relationship.record.'.$uid,300),static fn($r)=>($r['owner']??null)===$uid));
 usort($rows,static fn($a,$b)=>[$b['updated'],$b['id']]<=>[$a['updated'],$a['id']]);return $rows;
}
function relation_label(array $r):string{return $r['identity']['name'].($r['identity']['distinction']!==''?' — '.$r['identity']['distinction']:'');}
function relation_contact(array $in):array{
 $email=letter_text($in['email']??'',180,'contact email',false);
 if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Enter a valid email or leave it blank.');
 return ['email'=>$email,'phone'=>letter_text($in['phone']??'',80,'contact telephone',false),'role'=>letter_text($in['role']??'',180,'role / department',false),'evidence'=>letter_text($in['evidence']??'',500,'contact source or verification note',false)];
}
function relation_create(int $uid,array $in):array{
 knowledge_owner($uid);field_confirm($in);$identity=letter_recipient_identity($in);$entity=portfolio_context($in['entity']??null);
 if($entity==='unassigned')throw new InvalidArgumentException('Select the relationship context.');
 $id=substr(hash('sha256','relationship|'.$uid.'|'.$entity.'|'.$identity['key']),0,32);
 return comm_lock('relationship.'.$uid,function()use($uid,$id,$identity,$entity,$in){
  $old=comm_get(relation_key($uid,$id));if($old)return relation_owned($uid,$id);
  if(count(relation_rows($uid))>=300)throw new RuntimeException('Relationship capacity reached; preserve existing records.');
  $r=['id'=>$id,'owner'=>$uid,'entity'=>$entity,'identity'=>$identity,'contact'=>relation_contact($in),'links'=>[],'archived'=>false,'version'=>1,'created'=>time(),'updated'=>time()];
  comm_put(relation_key($uid,$id),$r);return $r;
 });
}
function relation_change(int $uid,string $id,array $in,string $action):array{
 knowledge_owner($uid);field_confirm($in);
 return comm_lock('relationship.'.$uid,function()use($uid,$id,$in,$action){
  $r=relation_owned($uid,$id);field_revision($r,$in);
  if($action==='archive')$r['archived']=!$r['archived'];
  elseif($r['archived'])throw new InvalidArgumentException('Reopen the relationship before editing.');
  elseif($action==='contact')$r['contact']=relation_contact($in);
  elseif($action==='link'){
   $kind=field_choice($in['source_kind']??null,array_diff_key(knowledge_kinds(),['relationship'=>true]),'source type');
   $sourceId=$in['source_id']??null;if(!is_string($sourceId))throw new InvalidArgumentException('Select a source.');
   $s=knowledge_owned($uid,$kind,$sourceId);
   if($s['entity']!==$r['entity']||$s['archived']||!is_string($in['source_digest']??null)||!hash_equals($s['digest'],$in['source_digest']))
    throw new InvalidArgumentException('Source changed, is archived, or belongs to a different context. Review the original again.');
   if(in_array($kind,['folder','letter'],true)){
    $fid=explode('.',$sourceId)[0];$f=letter_owned($uid,$fid);
    if(($f['recipient_identity']['key']??null)!==$r['identity']['key'])throw new InvalidArgumentException('Correspondence belongs to a different recipient identity.');
   }
   $key=$kind.':'.$sourceId;$prior=$r['links'][$key]??null;
   if($prior&&!$prior['retired']&&hash_equals($prior['digest'],$s['digest']))return $r;
   if(!$prior&&count($r['links'])>=150)throw new RuntimeException('Relationship source link capacity reached.');
   $r['links'][$key]=['kind'=>$kind,'id'=>$sourceId,'digest'=>$s['digest'],'linked_at'=>time(),'retired'=>false];
  }elseif($action==='unlink'){
   $key=$in['link_key']??null;if(!is_string($key)||!isset($r['links'][$key]))throw new InvalidArgumentException('Choose a current association.');
   $r['links'][$key]['retired']=true;$r['links'][$key]['retired_at']=time();
  }else throw new InvalidArgumentException('Choose a relationship action.');
  $r['version']++;$r['updated']=time();comm_put(relation_key($uid,$id),$r);return $r;
 });
}
function relation_timeline(int $uid,array $r):array{
 knowledge_owner($uid);if(($r['owner']??null)!==$uid)throw new InvalidArgumentException('Private relationship unavailable.');
 $rows=[];
 foreach($r['links']as$key=>$link){
  if($link['retired'])continue;
  try{
   $s=knowledge_owned($uid,$link['kind'],$link['id']);
   if($s['entity']!==$r['entity'])throw new InvalidArgumentException('Context changed.');
   $rows[]=['key'=>$key,'source'=>$s,'status'=>$s['archived']?'source archived':(hash_equals($link['digest'],$s['digest'])?'reviewed link':'source changed — review again'),'at'=>$link['linked_at']];
  }catch(Throwable){$rows[]=['key'=>$key,'source'=>null,'status'=>'source unavailable — review','at'=>$link['linked_at']];}
 }
 usort($rows,static fn($a,$b)=>$b['at']<=>$a['at']);return $rows;
}
function relation_correspondence(int $uid,array $r):array{
 knowledge_owner($uid);if(($r['owner']??null)!==$uid||$r['entity']!=='personal')return [];
 return array_values(array_filter(letter_folders($uid),static fn($f)=>($f['recipient_identity']['key']??null)===$r['identity']['key']));
}
function knowledge_dispatch(string $path):bool{
 if(!in_array($path,['/write/knowledge','/write/relationships'],true))return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);echo 'This executive workspace is private.';return true;}
 $error='';$relationship=null;$prefill=null;$result=null;$filters=['query'=>'','entity'=>'personal','kind'=>'all','from'=>'','to'=>'','archived'=>false];$rows=[];$timeline=[];$folders=[];$coverageError=false;
 try{
  if(isset($_GET['id'])&&$path==='/write/relationships')$relationship=relation_owned($uid,field_nonce($_GET['id']));
  if(isset($_GET['relationship'])&&$path==='/write/knowledge'){$relationship=relation_owned($uid,field_nonce($_GET['relationship']));$filters['entity']=$relationship['entity'];}
  if(isset($_GET['recipient_folder'])&&$path==='/write/relationships'&&!$relationship){$f=letter_owned($uid,field_nonce($_GET['recipient_folder']));$prefill=$f['recipient_identity']??null;}
 }catch(Throwable){not_found();return true;}
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';
  if($path==='/write/knowledge'&&$action==='search'){
   $filters=knowledge_filters($_POST,$relationship!==null);if($relationship&&$filters['entity']!==$relationship['entity'])throw new InvalidArgumentException('Search the exact relationship context.');
   if(!journeys_rate_limit('private-knowledge-search',(string)$uid,60,3600))throw new RuntimeException('Search limit reached. Try again later.');
   $result=knowledge_search($uid,$filters,$relationship!==null);
  }elseif($path==='/write/relationships'&&$action==='create'){
   $r=relation_create($uid,$_POST);redirect(url('/write/relationships?id='.$r['id']));
  }elseif($path==='/write/relationships'&&$relationship&&in_array($action,['link','unlink','contact','archive'],true)){
   $r=relation_change($uid,$relationship['id'],$_POST,$action);flash('success','Private relationship updated. No message or provider action was taken.');redirect(url('/write/relationships?id='.$r['id']));
  }else throw new InvalidArgumentException('Choose a supported action.');
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'The private action could not be confirmed.';}}
 if($path==='/write/relationships'){
  try{$rows=relation_rows($uid);if($relationship){$relationship=relation_owned($uid,$relationship['id']);$timeline=relation_timeline($uid,$relationship);$folders=relation_correspondence($uid,$relationship);}}catch(Throwable){$coverageError=true;}
 }
 render_write('knowledge',['writeTitle'=>$path==='/write/knowledge'?'Private knowledge search':'Relationships Centre','knowledgePath'=>$path,'knowledgeFilters'=>$filters,
  'knowledgeResult'=>$result,'relationship'=>$relationship,'relationRows'=>$rows,'relationTimeline'=>$timeline,'relationFolders'=>$folders,'relationPrefill'=>$prefill,'knowledgeError'=>$error,'knowledgeCoverageError'=>$coverageError]);return true;
}
