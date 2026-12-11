<?php
declare(strict_types=1);

/** Local stdio MCP adapter for an explicitly approved trusted runtime.
 * Never mount as an HTTP route; no cookie, browser token or ChatGPT credential.
 * The runtime pins user and entity independently of model-supplied parameters.
 * Re-read the user's revocable policy on every invocation. */
function chatlaunch_mcp_snapshot(int $uid,string $entity):array {
 if($uid<1||$entity==='all'||$entity==='unassigned')throw new RuntimeException('No approved identity or context.');
 $policy=chatlaunch_bridge_policy($uid);
 if(($policy['owner']??null)!==$uid||($policy['enabled']??false)!==true||($policy['entity']??'')!==$entity)throw new RuntimeException('The selected local connection policy is disabled or changed.');
 $q=db()->prepare('SELECT id FROM users WHERE id=?');$q->execute([$uid]);if((int)$q->fetchColumn()!==$uid)throw new RuntimeException('Approved local identity unavailable.');
 $result=chatlaunch_context($uid,$entity,time());
 // A policy revocation during the read must prevent release of the result.
 if(chatlaunch_bridge_policy($uid)!==$policy)throw new RuntimeException('Connection policy changed during the read.');
 return $result;
}
function chatlaunch_mcp_tools():array {
 return [['name'=>'executive_saved_status','description'=>'Read minimal aggregate counts of saved Waithaka Ndegwa executive commitments, activity and project status for the single context already approved in the private workspace. Counts are not live provider checks. No titles, addresses, documents, correspondence, financial details, or write access.','inputSchema'=>['type'=>'object','properties'=>new stdClass(),'additionalProperties'=>false],'annotations'=>['readOnlyHint'=>true,'destructiveHint'=>false,'openWorldHint'=>false,'idempotentHint'=>true]]];
}
function chatlaunch_mcp_request(array $request,bool &$initialized,callable $read):?array {
 $id=$request['id']??null;$hasId=array_key_exists('id',$request);
 $error=static fn($code,$message)=>['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>$code,'message'=>$message]];
 if(($request['jsonrpc']??'')!=='2.0'||!is_string($request['method']??null)||($hasId&&!is_int($id)&&!is_string($id)&&$id!==null))return $error(-32600,'Invalid request.');
 if(!$hasId)return null; // Never execute a notification as a tool call.
 $method=$request['method'];$params=$request['params']??[];if(!is_array($params))return $error(-32602,'Invalid parameters.');
 if($method==='initialize'){
  $initialized=true;$versions=['2025-11-25','2025-06-18','2026-07-28'];
  $result=['protocolVersion'=>in_array($params['protocolVersion']??'',$versions,true)?$params['protocolVersion']:'2025-11-25','capabilities'=>['tools'=>new stdClass()],'serverInfo'=>['name'=>'waithaka-executive-saved-status','version'=>'1.0.0']];
 }elseif($method==='ping')$result=new stdClass();
 elseif(!$initialized)return $error(-32002,'Initialize first.');
 elseif($method==='tools/list')$result=['tools'=>chatlaunch_mcp_tools()];
 elseif($method==='tools/call'){
  $args=$params['arguments']??[];if(($params['name']??'')!=='executive_saved_status'||$args!==[])return $error(-32602,'This read-only tool takes no arguments. Context is selected in the private workspace.');
  try{$data=$read();$result=['content'=>[['type'=>'text','text'=>json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]],'structuredContent'=>$data,'isError'=>false];}
  catch(Throwable){$result=['content'=>[['type'=>'text','text'=>'Saved status unavailable. Review the private connection policy and authorised runtime.']],'isError'=>true];}
 }else return $error(-32601,'Method not found.');
 return ['jsonrpc'=>'2.0','id'=>$id,'result'=>$result];
}
