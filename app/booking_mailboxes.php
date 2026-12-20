<?php
declare(strict_types=1);
require_once __DIR__.'/owner_identity_aliases.php';
/** Separate send-only OAuth grants; calendar read access never becomes mail access. */
function booking_mailbox_id(mixed $id): string {if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Choose a booking mailbox.');return $id;}
/** Inspect only the saved grant. Provider renewal remains in the delivery path. */
function booking_sender_state(array $m,int $uid): string {
 $email=$m['email']??null;
 $subject=$m['subject']??null;
 if($uid<1||($m['user']??null)!==$uid||!is_string($email)||!filter_var($email,FILTER_VALIDATE_EMAIL)||owner_identity_is_alias($email))return 'review';
 if(($m['status']??'')==='disconnected')return 'disconnected';
 $c=$m['credentials']??[];
 if(!in_array($m['status']??null,['connected','pending_confirmation'],true)||!empty($m['revoked_at'])||!empty($m['revoked'])||!empty($c['revoked_at'])||!empty($c['revoked'])||!empty($c['error']))return 'revoked';
 if(!is_string($subject)||trim($subject)===''||($m['id']??null)!==substr(hash('sha256',$uid.'|'.$subject.'|'.strtolower($email)),0,32))return 'review';
 if(!is_array($m['scopes']??null)||!in_array('https://www.googleapis.com/auth/gmail.send',$m['scopes'],true)
    ||!is_string($c['access_token']??null)||trim($c['access_token'])===''||!is_int($c['expires_at']??null)||$c['expires_at']<=0)return 'incomplete';
 if(($c['refresh_token_expires_at']??PHP_INT_MAX)<=time())return 'expired';
 if($c['expires_at']<=time()+120){
  if(!is_string($c['refresh_token']??null)||trim($c['refresh_token'])==='')return 'expired';
  return $m['status']==='connected'?'renewal':'expired';
 }
 return $m['status']==='connected'?'confirmed':'pending';
}
function booking_mailbox_owned(int $uid,mixed $id,bool $ready=true): array {
 $id=booking_mailbox_id($id);$m=comm_get('booking-mailbox.'.$uid.'.'.$id);
 if(($m['user']??null)!==$uid||($m['id']??null)!==$id||($ready&&!in_array(booking_sender_state($m,$uid),['confirmed','renewal'],true)))throw new RuntimeException('Confirm or reconnect this booking mailbox.');
 return $m;
}
function booking_mailboxes(int $uid): array {return array_values(array_filter(comm_records('booking-mailbox.'.$uid,30),static fn($m)=>($m['user']??null)===$uid&&!owner_identity_is_alias((string)($m['email']??''))));}
function booking_mailbox_observed(array $credentials,array $scopes,array $observed,int $uid): void {
 $email=strtolower((string)($observed['metadata']['email']??''));owner_identity_require_primary($email);if(!filter_var($email,FILTER_VALIDATE_EMAIL)||empty($observed['metadata']['email_verified'])||!in_array('https://www.googleapis.com/auth/gmail.send',$scopes,true))throw new RuntimeException('Google did not verify this sender and its send-only permission.');
 if(isset($credentials['refresh_token_expires_in']))$credentials['refresh_token_expires_at']=time()+(int)$credentials['refresh_token_expires_in'];
 $id=substr(hash('sha256',$uid.'|'.$observed['id'].'|'.$email),0,32);comm_lock('booking-mailbox.'.$uid,function()use($id,$uid,$email,$credentials,$scopes,$observed){$old=comm_get('booking-mailbox.'.$uid.'.'.$id);if(!$old&&count(booking_mailboxes($uid))>=30)throw new RuntimeException('Booking mailbox limit reached.');
 comm_put('booking-mailbox.'.$uid.'.'.$id,['id'=>$id,'user'=>$uid,'email'=>$email,'subject'=>$observed['id'],'label'=>$old['label']??'Waithaka Ndegwa','shared_group_link'=>$old['shared_group_link']??false,'booking_slug'=>$old['booking_slug']??'','status'=>'pending_confirmation','credentials'=>$credentials,'scopes'=>$scopes,'updated'=>time(),'revision'=>($old['revision']??0)+1]);});
}
/** Canonical names requested by the owner. Never infer a group mailbox from a domain. */
function booking_public_requested_links():array {
 return ['ubunifu-institute'=>['label'=>'Ubunifu Institute','email'=>'isaac@ubunifuinstitute.com'],'goblis-foundation'=>['label'=>'Goblis Foundation','email'=>'isaac@goblisfoundation.org'],'goblis-group'=>['label'=>'Goblis Group','email'=>null],'labl-group'=>['label'=>'Labl Group','email'=>null]];
}
function booking_public_identity_matches(array $mailbox,string $slug):bool {
 $exact=booking_public_requested_links()[$slug]['email']??null;
 return $exact===null?!booking_protected_sender($mailbox['email']??null):hash_equals($exact,strtolower((string)($mailbox['email']??'')));
}
/** Stable public alias is distinct from an OAuth grant and never reassignable. */
function booking_public_slug(mixed $value): string {
 if(!is_string($value)||strlen($value)<2||strlen($value)>60||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$value))throw new InvalidArgumentException('Use 2–60 lowercase letters, numbers and single hyphens for the booking link.');
 if(in_array($value,['manage','for'],true))throw new InvalidArgumentException('This booking path is reserved.');
 return $value;
}
function booking_public_alias_owner(array $records,int $uid,string $slug): ?array {
 $slug=booking_public_slug($slug);$matches=[];
 foreach($records as$r)if(is_array($r)&&(int)($r['user']??0)===$uid&&(
    ($r['booking_slug']??'')===$slug||
    (($r['shared_group_link']??false)===true&&($r['email']??'')==='isaac@goblisgroup.com'
     &&in_array($r['booking_slug']??'',['goblis-group','labl-group'],true)
     &&in_array($slug,['goblis-group','labl-group'],true))))$matches[]=$r;
 // Explicit binding wins only if it still matches the reserved exact identity.
 // For the two known addresses allow a unique existing verified record without
 // creating a sender grant or rewriting a mailbox. Include disconnected and
 // pending records in the uniqueness check so a new subject cannot take over.
 $exact=booking_public_requested_links()[$slug]['email']??null;
 if($exact!==null){
  $byEmail=array_values(array_filter($records,static fn($r)=>is_array($r)&&(int)($r['user']??0)===$uid&&hash_equals($exact,strtolower((string)($r['email']??'')))));
  if(count($byEmail)>1||count($matches)>1||($matches&&(!$byEmail||($matches[0]['id']??null)!==($byEmail[0]['id']??null))))throw new RuntimeException('Booking link needs owner review.');
  return $byEmail[0]??null;
 }
 if(count($matches)>1)throw new RuntimeException('Booking link needs owner review.');
 return $matches[0]??null;
}
function booking_public_alias_resolve(array $cfg,string $slug,?array $records=null): array {
 $uid=(int)($cfg['owner']??0);if($uid<1)throw new RuntimeException('Organisation booking is unavailable.');
 $r=booking_public_alias_owner($records??comm_records('booking-mailbox.'.$uid,30),$uid,$slug);
 if(!$r||!in_array(booking_sender_state($r,$uid),['confirmed','renewal'],true)||!booking_public_identity_matches($r,$slug))throw new RuntimeException('Organisation booking is unavailable.');
 return ['id'=>booking_mailbox_id($r['id']??null),'label'=>booking_public_requested_links()[$slug]['label']??(string)$r['label']];
}
function booking_public_alias_assignment(array $records,array $mailbox,int $uid,mixed $slug): array {
 $slug=booking_public_slug($slug);$id=booking_mailbox_id($mailbox['id']??null);
 if(booking_sender_state($mailbox,$uid)!=='confirmed')throw new RuntimeException('Connect and confirm this exact booking identity first.');
 if(!booking_public_identity_matches($mailbox,$slug))throw new RuntimeException('This reserved organisation link requires its exact verified sender.');
 $secondary=!empty($mailbox['booking_slug'])&&$mailbox['booking_slug']!==$slug;
 if($secondary&&!(($mailbox['email']??'')==='isaac@goblisgroup.com'&&in_array($mailbox['booking_slug'],['goblis-group','labl-group'],true)&&in_array($slug,['goblis-group','labl-group'],true)))throw new RuntimeException('This permanent booking link is already assigned; keep existing signature links valid.');
 $used=booking_public_alias_owner($records,$uid,$slug);
 if($used&&($used['id']??null)!==$id)throw new RuntimeException('This booking link belongs to another identity and cannot be reused.');
 if($secondary)$mailbox['shared_group_link']=true;
 else $mailbox['booking_slug']=$slug;
 return $mailbox;
}
function booking_public_alias_check_host(array $identity,mixed $host): void {
 if(!is_string($host)||!hash_equals(booking_mailbox_id($identity['id']??null),$host))throw new InvalidArgumentException('The booking identity changed. Reopen the original organisation link.');
}
function booking_mailbox_snapshot(array $cfg,mixed $id): array {
 if($id===null||$id==='')return ['id'=>'','email'=>(string)app_config('mail.from'),'label'=>'Waithaka Ndegwa'];
 $m=booking_mailbox_owned((int)$cfg['owner'],$id);return ['id'=>$m['id'],'email'=>$m['email'],'label'=>$m['label']];
}
function booking_mailbox_token(int $uid,string $id,string $expectedEmail): string {
 return comm_lock('booking-mailbox.'.$uid,function()use($uid,$id,$expectedEmail){$m=booking_mailbox_owned($uid,$id);if(!hash_equals($expectedEmail,$m['email']))throw new RuntimeException('Booking sender identity changed. Review before sending.');$c=$m['credentials'];
 if(empty($c['access_token']))throw new RuntimeException('Reconnect this booking mailbox.');
 if((int)($c['expires_at']??0)<=time()+120){if(empty($c['refresh_token']))throw new RuntimeException('Reconnect this booking mailbox.');$r=publishing_http('POST','https://oauth2.googleapis.com/token',[],publishing_client('google')+['grant_type'=>'refresh_token','refresh_token'=>$c['refresh_token']],true)['data'];if(empty($r['access_token']))throw new RuntimeException('Booking mailbox refresh was unavailable.');$c=array_merge($c,$r);$c['expires_at']=time()+(int)($r['expires_in']??3600);$m['credentials']=$c;comm_put('booking-mailbox.'.$uid.'.'.$id,$m);}return $c['access_token'];});
}
function booking_mailbox_mime(array $payload,string $from,string $key): string {
 if(!filter_var($from,FILTER_VALIDATE_EMAIL)||!filter_var($payload['to'],FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$from.$payload['to'].$payload['subject']))throw new InvalidArgumentException('Invalid booking email identity.');
 $mail=new \PHPMailer\PHPMailer\PHPMailer(true);$mail->CharSet='UTF-8';$mail->setFrom($from,'Waithaka Ndegwa');$mail->addReplyTo($from,'Waithaka Ndegwa');$mail->addAddress($payload['to']);$mail->MessageID='<'.$key.'@'.substr(strrchr($from,'@'),1).'>';$mail->isHTML(true);$mail->Subject=$payload['subject'];$mail->Body=$payload['html'];$mail->AltBody=email_design_text($payload['html']);if(!$mail->preSend())throw new RuntimeException('Booking email could not be prepared.');return $mail->getSentMIMEMessage();
}
/** These two institutional mailboxes require individual owner action, not standing send consent. */
function booking_protected_sender(mixed $address): bool {
 return is_string($address)&&in_array(strtolower(trim($address)),['isaac@ubunifuinstitute.com','isaac@goblisfoundation.org'],true);
}
function booking_mailbox_manual_delivery(array $b): bool {
 $sender=$b['host_mailbox']['email']??app_config('mail.from');
 return booking_protected_sender($sender)||strtolower(trim((string)$sender))==='isaac@goblisgroup.com';
}
/** Calendar-generated invitations must not circumvent the protected sender rule. */
function booking_calendar_private(array $b,array $connection): bool {
 if(booking_mailbox_manual_delivery($b)||!empty($b['calendar_private'])||booking_protected_sender($connection['selected_resource']??null))return true;
 $metadata=json_decode((string)($connection['metadata_json']??'{}'),true);
 if(is_array($metadata)&&booking_protected_sender($metadata['email']??null))return true;
 $name=explode(' · ',(string)($connection['display_name']??''));
 return booking_protected_sender(end($name));
}
function booking_mailbox_deliver(array $b,array $cfg,array $payload,string $key): string {
 if(booking_mailbox_manual_delivery($b))throw new RuntimeException('Institutional booking email is held for Isaac to handle personally.');
 $identity=$b['host_mailbox']??['id'=>'','email'=>(string)app_config('mail.from')];
 if(($identity['id']??'')===''){if(!hash_equals((string)($identity['email']??''),(string)app_config('mail.from')))throw new RuntimeException('Original booking sender changed. Review instead of switching accounts.');return email_deliver($payload,$key);}
 $token=booking_mailbox_token((int)$cfg['owner'],$identity['id'],$identity['email']);$raw=booking_mailbox_mime($payload,$identity['email'],$key);
 $r=publishing_http('POST','https://gmail.googleapis.com/gmail/v1/users/me/messages/send',['Authorization: Bearer '.$token],['raw'=>comm_b64($raw)],false,true)['data'];if(empty($r['id']))throw new RuntimeException('Mail delivery is unconfirmed. Check the original mailbox before retrying.');return (string)$r['id'];
}
/** Never put a token, provider subject or raw exception in the owner view. */
function booking_sender_summary(array $m,int $uid): array {
 $id=booking_mailbox_id($m['id']??null);
 return ['id'=>$id,'selection'=>$id.'.'.(int)($m['revision']??0),'email'=>(string)($m['email']??''),
  'label'=>(string)($m['label']??''),'slug'=>(string)($m['booking_slug']??''),'state'=>booking_sender_state($m,$uid)];
}
function booking_sender_links(array $records,int $uid): array {
 $links=[];
 foreach(booking_public_requested_links()as$slug=>$spec){
  $link=$spec+['state'=>'missing','options'=>[],'id'=>''];
  try {
   $match=booking_public_alias_owner($records,$uid,$slug);
   if($match){
    if(!booking_public_identity_matches($match,$slug))throw new RuntimeException('Review the original sender.');
    $summary=booking_sender_summary($match,$uid);
    $link['state']=$summary['state'];$link['id']=$summary['id'];$link['email']=$summary['email'];
   }elseif($spec['email']===null){
    foreach($records as$m){
     if(!is_array($m)||booking_sender_state($m,$uid)!=='confirmed')continue;
     // Dry-run the same permanent binding rules the locked save uses.
     try{booking_public_alias_assignment($records,$m,$uid,$slug);}catch(RuntimeException){continue;}
     $summary=booking_sender_summary($m,$uid);
     $link['options'][$summary['selection']]=$summary['email'];
    }
    $link['state']=$link['options']?'choose':'unassigned';
   }
  }catch(InvalidArgumentException|RuntimeException){$link['state']='review';}
  $links[$slug]=$link;
 }
 return $links;
}
function booking_sender_update(array $m,int $uid,array $input,array $records): array {
 $summary=booking_sender_summary($m,$uid);
 if(($m['user']??null)!==$uid||($input['selection']??null)!==$summary['selection'])throw new InvalidArgumentException('This mailbox changed. Review the current account before continuing.');
 switch($input['action']??''){
  case 'confirm':
   if(!in_array($summary['state'],['pending','confirmed'],true))throw new InvalidArgumentException('Reconnect this exact account before confirming it.');
   if(($input['sending_consent']??'')!=='1')throw new InvalidArgumentException('Confirm the booking identity and delivery policy.');
   $m['label']=reader_text($input['label']??'','Public booking label',120,true);
   $m['status']='connected';break;
  case 'booking_link':
   if(($input['permanent']??'')!=='1')throw new InvalidArgumentException('Confirm the permanent link and sender.');
   $m=booking_public_alias_assignment($records,$m,$uid,$input['booking_slug']??null);break;
  case 'disconnect':
   $m['status']='disconnected';$m['credentials']=[];break;
  default:throw new InvalidArgumentException('Choose a mailbox action.');
 }
 $m['updated']=time();$m['revision']=(int)($m['revision']??0)+1;
 return $m;
}
function booking_sender_matches_google(array $m,array $who):bool {
 return ($who['email_verified']??false)===true&&is_string($who['email']??null)
    &&is_string($who['sub']??null)&&$who['sub']!==''
    &&hash_equals($m['subject'],$who['sub'])&&hash_equals(strtolower($m['email']),strtolower($who['email']));
}
function booking_sender_check(int $uid,string $id,string $selection):void {
 if($uid<1||(int)(comm_config()['owner']??0)!==$uid)throw new InvalidArgumentException('Only the booking owner can check senders.');
 $m=booking_mailbox_owned($uid,$id);
 if(booking_sender_summary($m,$uid)['selection']!==$selection)throw new InvalidArgumentException('Reload this mailbox before checking.');
 if(!journeys_rate_limit('booking-sender-check',$uid.'.'.$id,3,600))throw new InvalidArgumentException('Wait ten minutes before checking this sender again.');
 try{
  $token=booking_mailbox_token($uid,$id,$m['email']);
  $who=publishing_http('GET','https://openidconnect.googleapis.com/v1/userinfo',['Authorization: Bearer '.$token],null,false,false,hrtime(true)+10_000_000_000)['data'];
  $current=booking_mailbox_owned($uid,$id);
  if(booking_sender_summary($current,$uid)['selection']!==$selection||!booking_sender_matches_google($current,$who))throw new RuntimeException();
 }catch(Throwable){throw new InvalidArgumentException('Google could not confirm this sender. Review the account before reconnecting. No mail was sent.');}
}
function booking_mailboxes_dispatch(string $path): bool {
 if($path!=='/write/booking-mailboxes')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);
 $uid=(int)current_user()['id'];$error='';
 if(is_post()){
  verify_csrf();
  try{
   $selection=$_POST['selection']??null;
   $id=booking_mailbox_id(is_string($selection)?explode('.',$selection,2)[0]:null);
   if(($_POST['action']??'')==='check_sender'){
    booking_sender_check($uid,$id,$selection);
    flash('success','Google verified the selected sender identity. Delivery was not tested. No mail was sent.');
    redirect(url($path));return true;
   }
   comm_lock('booking-mailbox.'.$uid,function()use($uid,$id){
    if($uid<1||(int)(comm_config()['owner']??0)!==$uid)throw new InvalidArgumentException('Open Availability with the configured booking owner.');
    $m=booking_mailbox_owned($uid,$id,false);
    $records=($_POST['action']??'')==='booking_link'?comm_records('booking-mailbox.'.$uid,30):[];
    comm_put('booking-mailbox.'.$uid.'.'.$id,booking_sender_update($m,$uid,$_POST,$records));
   });
   flash('success','Booking mailbox updated. Existing bookings retain their original sender identity.');redirect(url($path));
  }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'Mailbox could not be updated.';}
 }
 $cfg=comm_config();$owner=$uid>0&&(int)($cfg['owner']??0)===$uid;
 $records=$owner?comm_records('booking-mailbox.'.$uid,30):[];
 $boxes=[];
 foreach($records as$m){
  if(($m['user']??null)!==$uid||owner_identity_is_alias((string)($m['email']??'')))continue;
  try{$boxes[]=booking_sender_summary($m,$uid);}catch(InvalidArgumentException){$error='A mailbox record needs owner review.';}
 }
 render_write('booking_mailboxes',['writeTitle'=>'Booking email identities','mailboxes'=>$boxes,'error'=>$error,
  'bookingOwner'=>$owner,'bookingEnabled'=>!empty($cfg['enabled']),'links'=>$owner?booking_sender_links($records,$uid):[]]);
 return true;
}
