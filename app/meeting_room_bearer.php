<?php
declare(strict_types=1);

/** Shared bounded participant-bearer receipts. Keep the existing Webex
 * ledger and state names; Teams uses its own independent namespace. */
function meeting_room_bearer_key(string $provider,int $uid):string{
 if(!in_array($provider,['webex','teams'],true)||$uid<1)throw new InvalidArgumentException('Choose a participant provider.');
 return 'meeting.'.$provider.'.room.'.$uid;
}
function meeting_room_bearer_issue(string $provider,int $uid,string $id,string $destination,int $now,callable $mint):array{
 $key=meeting_room_bearer_key($provider,$uid);
 return comm_lock($key,function()use($key,$provider,$uid,$id,$destination,$now,$mint){
  $rows=comm_get($key,[]);
  if(!is_array($rows)||count($rows)>=100)throw new RuntimeException('Review retained participant issuance receipts before another request.');
  if(isset($rows[$id]))throw new InvalidArgumentException('This request was already attempted. No automatic replay.');
  foreach($rows as$row)if(in_array($row['state'],['attempting','unconfirmed'],true)||($row['expires']??0)>$now)throw new RuntimeException('A participant credential is unresolved or still valid. Review the original provider.');
  $rate=$provider==='webex'?'meeting-webex-guest-day':'meeting-teams-guest-day';
  if(!journeys_rate_limit($rate,(string)$uid,3,86400))throw new RuntimeException('Participant credential issuance limit reached.');
  $row=['at'=>$now,'destination_digest'=>hash('sha256',$destination),'state'=>'attempting'];$rows[$id]=$row;comm_put($key,$rows);
  try{
   $out=$mint();
   $row['state']='guest issued';$row['expires']=$out['expires'];$row['guest_digest']=$out['guestDigest'];$rows[$id]=$row;comm_put($key,$rows);
   return ['request_id'=>$id,'provider'=>$provider,'destination'=>$destination,'guestToken'=>$out['guestToken'],'expires'=>$out['expires']];
  }catch(Throwable){
   $row['state']='unconfirmed';$rows[$id]=$row;comm_put($key,$rows);
   throw new RuntimeException('Participant issuance was not confirmed. No automatic retry was made; use the native provider and review the retained receipt.');
  }
 });
}
function meeting_room_bearer_reconcile(string $provider,int $uid,array $in,int $now):void{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Owner access required.');
 $id=$in['id']??null;$reference=$in['evidence']??null;
 if(($in['confirm']??null)!=='1'||!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)||!is_string($reference)||!mb_check_encoding($reference,'UTF-8')||mb_strlen(trim($reference))<5||mb_strlen($reference)>160||preg_match('/[\x00-\x1f\x7f]/',$reference))throw new InvalidArgumentException('Confirm the unresolved receipt and a non-sensitive verification reference.');
 $key=meeting_room_bearer_key($provider,$uid);
 comm_lock($key,function()use($key,$id,$reference,$now){
  $rows=comm_get($key,[]);$r=$rows[$id]??null;
  if(!$r||!in_array($r['state'],['attempting','unconfirmed'],true)||($r['at']??PHP_INT_MAX)>$now-86400)throw new InvalidArgumentException('Review an unresolved request at least 24 hours old; elapsed time alone does not establish expiry.');
  $r['state']='owner reconciled';$r['reconciled']=$now;$r['evidence']=trim($reference);$rows[$id]=$r;comm_put($key,$rows);
 });
}
