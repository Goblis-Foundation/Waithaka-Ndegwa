<?php
declare(strict_types=1);

/** Private directory of native ChatGPT locations. Never proxy, fetch, frame,
 * scrape, sign in to, or modify ChatGPT. URLs are retained only as bookmarks. */
function chatlaunch_url(mixed $value):array {
 if(!is_string($value)||strlen($value)>700)throw new InvalidArgumentException('Use an original ChatGPT project or conversation address.');
 $v=trim($value);
 // Exact canonical HTTPS host and supported private path shapes only. Reject
 // shares, invitations, credentials, ports, queries, fragments and encoded paths.
 $uuid='[a-fA-F0-9]{8}-[a-fA-F0-9]{4}-[a-fA-F0-9]{4}-[a-fA-F0-9]{4}-[a-fA-F0-9]{12}';
 $project='g-p-[a-fA-F0-9]{32}(?:-[a-zA-Z0-9-]{1,160})?';
 if(preg_match('~^https://chatgpt\.com/g/('.$project.')/project/?$~D',$v,$m))return ['url'=>'https://chatgpt.com/g/'.$m[1].'/project','kind'=>'project','identity'=>'project:'.strtolower(substr($m[1],4,32))];
 if(preg_match('~^https://chatgpt\.com/g/('.$project.')/c/('.$uuid.')/?$~D',$v,$m))return ['url'=>'https://chatgpt.com/g/'.$m[1].'/c/'.strtolower($m[2]),'kind'=>'conversation','identity'=>'conversation:'.strtolower($m[2])];
 if(preg_match('~^https://chatgpt\.com/c/('.$uuid.')/?$~D',$v,$m))return ['url'=>'https://chatgpt.com/c/'.strtolower($m[1]),'kind'=>'conversation','identity'=>'conversation:'.strtolower($m[1])];
 throw new InvalidArgumentException('Copy the private project or conversation address from the signed-in ChatGPT address bar, without any query or fragment. Do not use Share or Invite links.');
}
function chatlaunch_key(int $uid):string {
 if($uid<1)throw new InvalidArgumentException('Sign in to your workspace.');
 return 'chatgpt.launchpad.'.$uid;
}
function chatlaunch_get(int $uid):array {
 $r=comm_get(chatlaunch_key($uid),['owner'=>$uid,'version'=>0,'links'=>[]]);
 if(($r['owner']??null)!==$uid||!is_array($r['links']??null)||count($r['links'])>200)throw new RuntimeException('Private ChatGPT directory needs review.');
 return $r;
}
function chatlaunch_label(mixed $v,string $field,int $max,bool $required=false):string {
 try{return reader_text($v??'',$field,$max,$required);}catch(ReaderValidationException $e){throw new InvalidArgumentException($e->getMessage());}
}
function chatlaunch_parse(array $in):array {
 $text=$in['links']??null;
 if(!is_string($text)||strlen($text)>30000||!mb_check_encoding($text,'UTF-8'))throw new InvalidArgumentException('Paste up to 40 original addresses, one per line.');
 $entity=portfolio_context($in['entity']??null);
 $workspace=chatlaunch_label($in['workspace']??'','ChatGPT account/workspace label',100);
 $lines=preg_split('/\r\n|\r|\n/',$text);$out=[];
 foreach($lines as$i=>$line){
  $line=trim($line);if($line==='')continue;
  if(count($out)>=40)throw new InvalidArgumentException('Import up to 40 addresses at a time.');
  $parts=explode('|',$line,2);
  try{
   $link=chatlaunch_url(count($parts)===2?trim($parts[1]):$parts[0]);
   $title=chatlaunch_label(count($parts)===2?trim($parts[0]):($link['kind']==='project'?'ChatGPT project':'ChatGPT conversation'),'Label',160,true);
  }catch(InvalidArgumentException $e){throw new InvalidArgumentException('Line '.($i+1).': '.$e->getMessage());}
  $id=substr(hash('sha256',$link['identity']),0,32);
  if(isset($out[$id]))throw new InvalidArgumentException('Line '.($i+1).': duplicate native address in this batch.');
  $out[$id]=$link+['id'=>$id,'title'=>$title,'workspace'=>$workspace,'entity'=>$entity];
 }
 if(!$out)throw new InvalidArgumentException('Paste at least one private native address.');
 return $out;
}
function chatlaunch_import(int $uid,array $in):array {
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm saving these private shortcuts.');
 $incoming=chatlaunch_parse($in);
 return comm_lock('chatgpt.launchpad.'.$uid,function()use($uid,$incoming){
  $r=chatlaunch_get($uid);$created=0;$duplicates=0;
  foreach($incoming as$id=>$link){
   if(isset($r['links'][$id])){$duplicates++;continue;} // Preserve labels, archive state and original address.
   if(count($r['links'])>=200)throw new RuntimeException('The directory has reached 200 retained shortcuts. No partial import was saved.');
   $r['links'][$id]=$link+['pinned'=>false,'archived'=>false,'version'=>1,'created'=>time(),'updated'=>time()];$created++;
  }
  if($created){$r['version']++;comm_put(chatlaunch_key($uid),$r);}
  return ['created'=>$created,'duplicates'=>$duplicates];
 });
}
function chatlaunch_edit(int $uid,array $in):array {
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm this local shortcut change.');
 $id=$in['id']??null;if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Choose a saved shortcut.');
 $title=chatlaunch_label($in['title']??'','Shortcut label',160,true);$workspace=chatlaunch_label($in['workspace']??'','Account/workspace label',100);$entity=portfolio_context($in['entity']??null);
 $pinned=($in['pinned']??'')==='1';$archived=($in['archived']??'')==='1';
 return comm_lock('chatgpt.launchpad.'.$uid,function()use($uid,$id,$in,$title,$workspace,$entity,$pinned,$archived){
  $r=chatlaunch_get($uid);$link=$r['links'][$id]??null;
  if(!$link)throw new InvalidArgumentException('Shortcut unavailable.');
  if((string)$link['version']!==(string)($in['version']??''))throw new RuntimeException('This shortcut changed. Reload.');
  if(!empty($link['local_project'])&&portfolio_record_context($link)!==$entity)throw new InvalidArgumentException('Unlink the local working plan before changing this shortcut organisation.');
  $link=array_replace($link,compact('title','workspace','entity','pinned','archived'));
  $link['version']++;$link['updated']=time();$r['links'][$id]=$link;$r['version']++;
  comm_put(chatlaunch_key($uid),$r);return $link;
 });
}
function chatlaunch_list(int $uid,string $entity,string $q,bool $archived):array {
 $r=chatlaunch_get($uid);$rows=[];
 foreach($r['links']as$link){
  if((bool)$link['archived']!==$archived||!portfolio_match($link,$entity))continue;
  if($q!==''&&mb_stripos($link['title'].' '.$link['workspace'].' '.portfolio_label($link),$q)===false)continue;
  // Validate again before rendering links; fail closed if saved URL changes.
  $v=chatlaunch_url($link['url']);if($v['identity']!==$link['identity']||$v['kind']!==$link['kind'])throw new RuntimeException('Saved shortcut identity needs review.');
  $rows[]=$link;
 }
 usort($rows,static fn($a,$b)=>[!$a['pinned'],mb_strtolower($a['title']),$a['id']]<=>[!$b['pinned'],mb_strtolower($b['title']),$b['id']]);
 return $rows;
}
/** A local link is not an entitlement to native ChatGPT data. Preserve both
 * original records; the private directory and project register remain separate. */
function chatlaunch_project_link(int $uid,array $in):array {
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm this local project association.');
 $id=execproj_id($in['id']??null);$op=$in['operation']??null;
 if(!in_array($op,['existing','create','unlink'],true))throw new InvalidArgumentException('Choose how to work with this saved project.');
 return comm_lock('chatgpt.launchpad.'.$uid,static function()use($uid,$id,$op,$in){
  return comm_lock('executive.project.'.$uid,static function()use($uid,$id,$op,$in){
   return followup_atomic(static function()use($uid,$id,$op,$in){
    $r=chatlaunch_get($uid);$link=$r['links'][$id]??null;
    if(!is_array($link)||($link['kind']??'')!=='project'||($link['id']??'')!==$id)throw new InvalidArgumentException('Choose an original saved ChatGPT project, not a conversation.');
    if((string)$link['version']!==(string)($in['version']??''))throw new RuntimeException('This shortcut changed. Reload before linking.');
    $v=chatlaunch_url($link['url']);if($v['identity']!==$link['identity']||$v['kind']!=='project')throw new RuntimeException('Saved native project identity needs review.');
    $prior=$link['local_project']??'';$history=$link['local_project_history']??[];
    if(!is_array($history)||count($history)>=50)throw new RuntimeException('Project association history limit reached. Retain the existing records.');
    if($op==='unlink'){
     if($prior==='')throw new InvalidArgumentException('No local project is linked.');
     $history[]=['project'=>execproj_id($prior),'action'=>'unlinked','at'=>time()];
     unset($link['local_project']);
    }else{
     if($prior!=='')throw new InvalidArgumentException('This native shortcut already has a local working plan. Open it or explicitly unlink it first.');
     if(!empty($link['archived']))throw new InvalidArgumentException('Restore the archived shortcut before linking a working plan.');
     $entity=portfolio_record_context($link);if($entity==='unassigned')throw new InvalidArgumentException('Classify the native project under one organisation first.');
     if($op==='create'){
      $p=execproj_create_locked($uid,['request_id'=>execproj_id($in['request_id']??null),'title'=>$link['title'],'entity'=>$entity,'timezone'=>followup_timezone($uid),'objective'=>'','confirm'=>'1']);
     }else $p=execproj_owned($uid,execproj_id($in['local_project']??null));
     if(portfolio_record_context($p)!==$entity)throw new InvalidArgumentException('Choose a local plan with the same organisation context.');
     foreach($r['links']as$otherId=>$other)if($otherId!==$id&&($other['local_project']??'')===$p['id'])throw new InvalidArgumentException('This local plan is already linked to another native project. Review the original association.');
     $link['local_project']=$p['id'];$history[]=['project'=>$p['id'],'action'=>'linked','at'=>time()];
    }
    $link['local_project_history']=$history;$link['version']++;$link['updated']=time();$r['links'][$id]=$link;$r['version']++;
    comm_put(chatlaunch_key($uid),$r);
    return $link;
   });
  });
 });
}
function chatlaunch_native_for_project(int $uid,array $p):?array {
 if((int)($p['user']??0)!==$uid)return null;
 $found=null;foreach(chatlaunch_get($uid)['links']as$l){
  if(($l['local_project']??'')!==$p['id'])continue;
  if($found!==null||($l['kind']??'')!=='project'||portfolio_record_context($l)!==portfolio_record_context($p))throw new RuntimeException('Native project association needs review.');
  $v=chatlaunch_url($l['url']);if($v['identity']!==$l['identity']||$v['kind']!=='project')throw new RuntimeException('Native project identity needs review.');
  $found=['id'=>$l['id'],'title'=>$l['title'],'url'=>$v['url'],'archived'=>(bool)$l['archived']];
 }
 return $found;
}

/** An explicit minimal, one-entity aggregate handoff. Do not return source text,
 * titles, participant names, project addresses, IDs, tokens or payment details.
 * Tags select local records; they are not remote organisational grants. */
function chatlaunch_context(int $uid,string $entity,int $now):array {
 if($uid<1||$entity==='all'||$entity==='unassigned')throw new InvalidArgumentException('Choose one specific organisation or personal context.');
 $entity=portfolio_context($entity);
 $p=portfolio_summary($uid,$entity,$now);$f=followup_snapshot($uid,$now,$entity);
 $incomplete=!empty($p['errors'])||!empty($f['errors']);
 $projectCounts=null;try{$projects=array_filter(execproj_rows($uid),static fn($r)=>portfolio_match($r,$entity));$projectCounts=['active'=>count(array_filter($projects,static fn($r)=>$r['state']==='active')),'on_hold'=>count(array_filter($projects,static fn($r)=>$r['state']==='on_hold'))];}catch(Throwable){$incomplete=true;}
 $counts=[];foreach(['open','overdue','today','soon','undated','source_changed']as$key)$counts[$key]=$incomplete?null:($f['counts'][$key]??null);
 $links=['portfolio'=>'https://www.waithakandegwa.com/write/portfolio?entity='.$entity,'commitments'=>'https://www.waithakandegwa.com/write/followups?entity='.$entity,'projects'=>'https://www.waithakandegwa.com/write/projects?entity='.$entity];
 return ['context'=>portfolio_entities()[$entity],'entity'=>$entity,'observed_at'=>gmdate('c',$now),'coverage'=>$incomplete?'incomplete':'saved local records only','commitments'=>$counts,'activity'=>$p['totals'],'projects'=>$projectCounts,'urgent_flags'=>$incomplete?null:$f['critical'],'links'=>$links,'notice'=>'Saved local records only. Missing counts are unknown, not zero. Not a live provider check or complete institutional record. Verify source evidence before actions; no write or AI call was performed.'];
}
function chatlaunch_context_text(array $r):string {
 $out="Waithaka Ndegwa — selected executive context\n".$r['context']."\nObserved: ".$r['observed_at']."\nCoverage: ".$r['coverage']."\n\n";
 foreach(['commitments'=>'Commitments','activity'=>'Activities and meeting reviews','projects'=>'Projects']as$key=>$label){
  $out.=$label.":\n";if(!is_array($r[$key]))$out.="  unavailable\n";else foreach($r[$key]as$k=>$v)$out.='  '.str_replace('_',' ',$k).': '.($v===null?'unknown':(string)$v)."\n";
 }
 $out.='Urgent flags: '.($r['urgent_flags']===null?'unknown':$r['urgent_flags'])."\n\n";
 foreach($r['links']as$key=>$link)$out.=ucfirst($key).': '.$link."\n";
 return $out."\n".$r['notice']."\nReview the context and recommend next actions; do not claim a task is completed or send correspondence automatically.";
}
function chatlaunch_bridge_policy(int $uid):array {return comm_get('chatgpt.bridge.policy.'.$uid,['owner'=>$uid,'enabled'=>false,'entity'=>'personal']);}
function chatlaunch_bridge_set(int $uid,array $in):void {
 if($uid<1||($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm the selected read-only connection policy.');
 $entity=portfolio_context($in['bridge_entity']??null);if($entity==='unassigned')throw new InvalidArgumentException('Choose a specific organisation or personal context.');
 comm_put('chatgpt.bridge.policy.'.$uid,['owner'=>$uid,'entity'=>$entity,'enabled'=>($in['enabled']??'')==='1','commitments'=>($in['enabled']??'')==='1'&&($in['commitments']??'')==='1','projects'=>($in['enabled']??'')==='1'&&($in['projects']??'')==='1','updated'=>time(),'revision'=>bin2hex(random_bytes(16))]);
}
function chatlaunch_dispatch(string $path):bool {
 if($path!=='/write/chatgpt')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];$error='';$handoff=null;
 try{$selected=portfolio_select($_GET['entity']??null);$q=chatlaunch_label($_GET['q']??'','Search',100);}catch(InvalidArgumentException){$selected='all';$q='';}
 $archived=($_GET['archived']??'')==='1';
 if(is_post()){verify_csrf();try{
  if(!journeys_rate_limit('chatgpt-launchpad',(string)$uid,60,3600))throw new RuntimeException('Directory operation limit reached.');
  $action=$_POST['action']??'';
  if($action==='import'){$r=chatlaunch_import($uid,$_POST);flash('success',$r['created'].' shortcut(s) saved; '.$r['duplicates'].' already retained. Original ChatGPT records are unchanged.');}
  elseif($action==='edit'){chatlaunch_edit($uid,$_POST);flash('success','Local shortcut updated. Original ChatGPT project or conversation is unchanged.');}
  elseif($action==='project_link'){$l=chatlaunch_project_link($uid,$_POST);flash('success','Local project association saved. Native ChatGPT records are unchanged.');if(!empty($l['local_project']))redirect(url(($uid===(int)(comm_config()['owner']??0)?'/write/project-workspace':'/write/projects').'?id='.$l['local_project']));}
  elseif($action==='bridge'){chatlaunch_bridge_set($uid,$_POST);flash('success','Local read-only connection policy saved. This does not install or connect a ChatGPT plugin.');}
  elseif($action==='context'){
   if(($_POST['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm preparing the selected minimal context.');
   $handoff=chatlaunch_context_text(chatlaunch_context($uid,portfolio_context($_POST['context_entity']??null),time()));
  }else throw new InvalidArgumentException('Choose a directory action.');
  if($action!=='context')redirect(url('/write/chatgpt'.($archived?'?archived=1':'')));
 }catch(InvalidArgumentException|RuntimeException $e){$error=$e->getMessage();}catch(Throwable){$error='The local action could not be completed. No ChatGPT account was changed.';}}
 $rows=[];try{$rows=chatlaunch_list($uid,$selected,$q,$archived);}catch(Throwable){$error='Saved directory could not be read. Review retained records; an empty list is not proof that no shortcuts exist.';}
 $projectPlans=null;try{$projectPlans=array_column(execproj_rows($uid),null,'id');}catch(Throwable){/* Unknown inventory is not an empty set. */}
 render_write('chatgpt_launchpad',['writeTitle'=>'ChatGPT workspace','shortcuts'=>$rows,'projectPlans'=>$projectPlans,'selected'=>$selected,'q'=>$q,'archived'=>$archived,'handoff'=>$handoff,'bridgePolicy'=>chatlaunch_bridge_policy($uid),'canExecutiveAi'=>$uid>0&&$uid===(int)(comm_config()['owner']??0),'error'=>$error]);return true;
}
