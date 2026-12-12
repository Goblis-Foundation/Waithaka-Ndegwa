<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(getenv('WAITHAKA_EXECUTIVE_MCP')!=='1'){fwrite(STDERR,"Executive MCP is disabled. Enable only for a specifically approved private runtime.\n");exit(1);}
$uid=filter_var(getenv('WAITHAKA_EXECUTIVE_MCP_USER_ID'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$entity=getenv('WAITHAKA_EXECUTIVE_MCP_ENTITY');
if($uid===false||!is_string($entity)||$entity===''||$entity==='all'||$entity==='unassigned'){fwrite(STDERR,"Configure an exact approved Writer identity and entity.\n");exit(1);}
require dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/chatgpt_launchpad.php';
require_once dirname(__DIR__).'/app/chatgpt_mcp.php';
try{portfolio_context($entity);}catch(Throwable){fwrite(STDERR,"Invalid approved context.\n");exit(1);}
$initialized=false;$read=static fn()=>chatlaunch_mcp_snapshot($uid,$entity);
$commitments=static fn()=>chatlaunch_mcp_commitments($uid,$entity);
$projects=static fn()=>chatlaunch_mcp_projects($uid,$entity);
while(($line=fgets(STDIN,65537))!==false){
 if(!str_ends_with($line,"\n")&&!feof(STDIN)){while(($rest=fgets(STDIN,65537))!==false&&!str_ends_with($rest,"\n")){}$response=['jsonrpc'=>'2.0','id'=>null,'error'=>['code'=>-32600,'message'=>'Request too large.']];}
 else try{$r=json_decode($line,true,32,JSON_THROW_ON_ERROR);$response=is_array($r)&&!array_is_list($r)?chatlaunch_mcp_request($r,$initialized,$read,$commitments,$projects):['jsonrpc'=>'2.0','id'=>null,'error'=>['code'=>-32600,'message'=>'Invalid request.']];}
 catch(Throwable){$response=['jsonrpc'=>'2.0','id'=>null,'error'=>['code'=>-32700,'message'=>'Parse error.']];}
 if($response!==null){fwrite(STDOUT,json_encode($response,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE)."\n");fflush(STDOUT);}
}
