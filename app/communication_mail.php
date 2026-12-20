<?php
declare(strict_types=1);
require_once __DIR__.'/linked_mail.php';
require_once __DIR__.'/monthly_roundup.php';
require_once __DIR__.'/correspondence_log.php';
require_once __DIR__.'/client_contact.php';
/** Explicit mailbox reads and private drafts. Never an inbox sync daemon or a send endpoint. */
function comm_mail_connection(string $service,int $uid): array {$c=publishing_connection($service);if(!$c||$c['status']!=='connected'||(int)$c['connected_by']!==$uid||empty($c['selected_resource']))throw new RuntimeException('Connect and confirm this mailbox feature first.');return $c;}
function comm_mail_headers(array $payload): array {$out=[];foreach($payload['headers']??[]as$h){$n=strtolower((string)($h['name']??''));if(in_array($n,['from','to','subject','date'],true))$out[$n]=mb_substr((string)($h['value']??''),0,1000);}return $out;}
function comm_mail_text(array $payload,int $depth=0): string {if($depth>5)return '';if(($payload['mimeType']??'')==='text/plain'&&is_string($payload['body']['data']??null)){$text=base64_decode(strtr($payload['body']['data'],'-_','+/'),true);return $text===false?'':mb_substr(mb_convert_encoding($text,'UTF-8','UTF-8'),0,20000);}foreach($payload['parts']??[]as$p){$s=comm_mail_text($p,$depth+1);if($s!=='')return $s;}return '';}
function comm_mail_read(int $uid,string $id='',?callable $transport=null,string $slot='',string $filter=''): array {$c=comm_mail_connection($slot===''?'google_gmail_read':wn_inbox_key($uid,$slot),$uid);if($slot!==''&&wn_inbox_identity($c,$uid)!==$slot)throw new InvalidArgumentException('Check the linked inbox.');$http=$transport??'publishing_http';$headers=['Authorization: Bearer '.publishing_access_token($c)];$base='https://gmail.googleapis.com/gmail/v1/users/me/messages';
    if($id!==''){if(!preg_match('/^[a-zA-Z0-9_-]{1,200}$/D',$id))throw new InvalidArgumentException('Choose a valid message.');$r=$http('GET',$base.'/'.rawurlencode($id).'?format=full',$headers)['data'];return ['account'=>$c['display_name'],'messages'=>[['id'=>$r['id'],'headers'=>comm_mail_headers($r['payload']??[]),'text'=>comm_mail_text($r['payload']??[])]],'detail'=>true];}
    $r=$http('GET',$base.'?labelIds=INBOX&maxResults=10'.($filter!==''?'&q='.rawurlencode($filter):''),$headers)['data'];$messages=[];foreach($r['messages']??[]as$m){$mid=(string)($m['id']??'');if(!preg_match('/^[a-zA-Z0-9_-]{1,200}$/D',$mid))continue;$item=$http('GET',$base.'/'.rawurlencode($mid).'?format=metadata&metadataHeaders=From&metadataHeaders=Subject&metadataHeaders=Date',$headers)['data'];$messages[]=['id'=>$mid,'headers'=>comm_mail_headers($item['payload']??[])];}
    return ['slot'=>$slot,'account'=>$c['display_name'],'messages'=>$messages,'more'=>!empty($r['nextPageToken']),'detail'=>false];
}
/** Shared exact content for review and the eventual MIME alternatives. */
function comm_mail_html(string $to,string $subject,string $body,string $name='',string $from=''): string {
    if(!filter_var($to,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$to.$subject)||mb_strlen($subject)>180||trim($subject)===''||mb_strlen($body)>12000||trim($body)==='')throw new InvalidArgumentException('Enter a valid recipient, subject and message.');
    if($from!==''&&(!filter_var($from,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$from)))throw new InvalidArgumentException('Confirm the sender mailbox again.');
    return email_design($subject,'<p>'.nl2br(e($body)).'</p>',['name'=>$name,'kind'=>'personal']);
}
function comm_mail_mime(string $to,string $subject,string $body,string $name='',string $from=''): string {
    $html=comm_mail_html($to,$subject,$body,$name,$from);$boundary='wn-'.bin2hex(random_bytes(16));$encoded='=?UTF-8?B?'.base64_encode($subject).'?=';
    return ($from!==''?'From: '.$from."\r\n":'').'To: '.$to."\r\nSubject: ".$encoded."\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"".$boundary."\"\r\n\r\n--".$boundary."\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode(email_design_text($html)),76,"\r\n").'--'.$boundary."\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($html),76,"\r\n").'--'.$boundary."--\r\n";
}

/** Exact selected mailbox identity; never infer the sender from a display label. */
function comm_mail_draft_sender(array $c): string {
    $matches=[];foreach(publishing_decode($c['resources_json'])as$r)if(($r['id']??'')===$c['selected_resource'])$matches[]=(string)($r['name']??'');
    if(count($matches)!==1||!filter_var($matches[0],FILTER_VALIDATE_EMAIL))throw new RuntimeException('Confirm your sender mailbox again.');
    return $matches[0];
}
function comm_mail_protected_sender(string $from): bool {
    return in_array(strtolower($from),['isaac@ubunifuinstitute.com','isaac@goblisfoundation.org'],true);
}
function comm_mail_draft_fields(array $input,string $from): array {
    $to=reader_text($input['to']??'','Recipient',190,true);$subject=reader_text($input['subject']??'','Subject',180,true);$body=reader_text($input['body']??'','Message',12000,true);$name=reader_text($input['name']??'','Recipient first name',120,true);
    if(comm_mail_protected_sender($from)&&preg_match('/^(?:re|fw|fwd)\s*:/i',$subject))throw new InvalidArgumentException('For this mailbox, prepare only new outreach. Replies and forwards belong in Gmail.');
    return ['from'=>$from,'to'=>$to,'subject'=>$subject,'body'=>$body,'name'=>$name,'html'=>comm_mail_html($to,$subject,$body,$name,$from)];
}
/** Stateless, short-lived receipt of the exact review; never stores draft content. */
function comm_mail_review_token(int $uid,array $c,array $f,string $nonce,int $expires): string {
    $key=(string)app_config('app_key');if($key==='')throw new RuntimeException('Draft review is unavailable until application security is configured.');
    if(!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new InvalidArgumentException('Reload the draft review.');
    $bound=[$uid,(string)$c['selected_resource'],(string)$c['display_name'],(string)($c['id']??''),$nonce,$expires,$f['from'],$f['to'],$f['subject'],$f['name'],hash('sha256',$f['body']),hash('sha256',$f['html'])];
    return $expires.'.'.hash_hmac('sha256','mail-draft-review-v1|'.json_encode($bound,JSON_THROW_ON_ERROR),$key);
}
function comm_mail_review_confirm(int $uid,array $c,array $f,array $input,?int $now=null): void {
    $now??=time();$token=$input['review_token']??'';$nonce=$input['request_id']??'';
    if(($input['review_ack']??null)!=='1'||!is_string($token)||!is_string($nonce)||!preg_match('/^([0-9]{10})\.[a-f0-9]{64}$/D',$token,$m))throw new InvalidArgumentException('Review and explicitly confirm this exact draft before creating it.');
    $expires=(int)$m[1];
    if($expires<=$now||$expires>$now+600||!hash_equals(comm_mail_review_token($uid,$c,$f,$nonce,$expires),$token))throw new InvalidArgumentException('This draft review expired or the message or mailbox changed. Prepare a new review.');
    if(comm_mail_protected_sender($f['from'])&&($input['new_outreach_ack']??null)!=='1')throw new InvalidArgumentException('Confirm this is new outreach, not a reply, forward or acknowledgement.');
}
function comm_mail_prepare_review(int $uid,array $input): array {
    $c=comm_mail_connection('google_gmail_draft',$uid);$f=comm_mail_draft_fields($input,comm_mail_draft_sender($c));$nonce=bin2hex(random_bytes(16));$expires=time()+600;
    return $f+['account'=>$c['display_name'],'request_id'=>$nonce,'review_token'=>comm_mail_review_token($uid,$c,$f,$nonce,$expires),'expires'=>$expires,'plain'=>email_design_text($f['html']),'protected'=>comm_mail_protected_sender($f['from'])];
}
function comm_mail_draft(int $uid,array $input): array {
    $c=comm_mail_connection('google_gmail_draft',$uid);$f=comm_mail_draft_fields($input,comm_mail_draft_sender($c));comm_mail_review_confirm($uid,$c,$f,$input);
    $to=$f['to'];$subject=$f['subject'];$mime=comm_mail_mime($to,$subject,$f['body'],$f['name'],$f['from']);$nonce=$input['request_id'];$id=hash_hmac('sha256','mail-draft|'.$uid.'|'.$nonce,(string)app_config('app_key'));
    return comm_lock('draft.'.$id,function()use($id,$uid,$c,$mime,$to,$subject){$prior=comm_get('draft.'.$id);if($prior)return $prior;$job=['id'=>$id,'user'=>$uid,'status'=>'creating','at'=>time(),'account'=>$c['display_name'],'recipient'=>$to,'subject'=>$subject];comm_put('draft.'.$id,$job);try{$r=publishing_http('POST','https://gmail.googleapis.com/gmail/v1/users/me/drafts',['Authorization: Bearer '.publishing_access_token($c)],['message'=>['raw'=>comm_b64($mime)]],false,true)['data'];if(!is_string($r['id']??null)||!preg_match('/^[a-zA-Z0-9_-]{1,200}$/D',$r['id']))throw new RuntimeException('Draft acknowledgement unavailable.');$job['provider_draft_id']=$r['id'];$job['status']='created';}catch(Throwable){$job['status']='review';}comm_put('draft.'.$id,$job);return $job;});
}
function comm_mail_status(string $service,int $uid): array {
    if(!in_array($service,['google_gmail_read','google_gmail_draft'],true))throw new InvalidArgumentException('Choose a mailbox feature.');
    $c=publishing_connection($service);if(!$c||(int)$c['connected_by']!==$uid)return ['ready'=>false,'label'=>'Not connected','account'=>''];
    $ready=$c['status']==='connected'&&!empty($c['selected_resource']);return ['ready'=>$ready,'label'=>$ready?'Authorized':'Confirm or reconnect','account'=>(string)$c['display_name']];
}
function communication_mail_dispatch(string $path): bool {
    if(roundup_dispatch($path)||correspondence_dispatch($path)||client_contact_dispatch($path))return true;
    if($path!=='/write/communication/mail')return false;require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];$error='';$report=null;$draft=null;$review=null;$combined=null;$brief=null;$localReview=[];
    if(is_post()){verify_csrf();try{if(!journeys_rate_limit('mailbox-read',(string)$uid,30,3600))throw new RuntimeException('Please wait before requesting more mailbox actions.');$action=$_POST['action']??'';$slot=is_string($_POST['slot']??null)?$_POST['slot']:'';
    if(in_array($action,['link_read','unlink_read'],true))wn_inbox_change($uid,$slot,$action==='unlink_read');
    elseif(in_array($action,['watch_pause','watch_resume'],true))wn_watch_toggle($uid,$action==='watch_pause');
    elseif($action==='meeting_local'){
        $source=$_POST['local_excerpt']??null;
        if(!is_string($source)||trim($source)===''||mb_strlen($source)>1800)throw new InvalidArgumentException('Enter up to 1,800 characters of meeting details.');
        $localReview=wn_meeting_local_review($source);
        if(!$localReview)$localReview=['No clear meeting time found. Include a full date, 24-hour time and zone.'];
    }
    elseif($action==='meeting_brief'){
        $excerpt=wn_meeting_excerpt($_POST['excerpt']??null,$_POST['approve']??null);
        if((int)(comm_config()['owner']??0)!==$uid||$uid<1)throw new InvalidArgumentException('Only the booking owner can use this review.');
        if(!journeys_rate_limit('mail-meeting-ai',(string)$uid,3,86400))throw new InvalidArgumentException('Daily meeting AI limit reached. Use the local review.');
        $localReview=wn_meeting_local_review($excerpt);
        if(!$localReview)$localReview=['No clear dated time with UTC, GMT, CET, CEST or EAT. Verify the date and time zone manually.'];
        $brief=wn_meeting_brief($excerpt);
    }
    elseif($action==='meeting_review')$combined=wn_meeting_review($uid);
    elseif($action==='linked_list'){
        [$source,$filter]=wn_inbox_route(wn_inbox_state($uid)['saved'],$slot);
        $report=comm_mail_read($uid,'',null,$source,$filter);
        $report['identity']=$slot;
    }
    elseif($action==='read_linked'&&$slot!==''&&is_string($_POST['message_id']??null)&&$_POST['message_id']!=='')$report=comm_mail_read($uid,(string)($_POST['message_id']??''),null,$slot);
    elseif($action==='read')$report=comm_mail_read($uid,is_string($_POST['message_id']??null)?$_POST['message_id']:'');elseif($action==='preview_draft')$review=comm_mail_prepare_review($uid,$_POST);elseif($action==='draft')$draft=comm_mail_draft($uid,$_POST);else throw new InvalidArgumentException('Choose a supported mailbox action.');}catch(Throwable $e){$error=$e instanceof GeminiRequestException||$e instanceof PublishingRemoteException||$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'Mailbox action failed. Review its connection and Gmail API access.';}}
    render_write('mailbox',['watch'=>comm_get('meeting-watch.'.$uid),'localReview'=>$localReview,'bookingChoices'=>wn_booking_choices($uid),'brief'=>$brief,'combined'=>$combined,'inboxes'=>wn_inbox_state($uid),'writeTitle'=>'Email conversations','error'=>$error,'report'=>$report,'draft'=>$draft,'review'=>$review,'readStatus'=>comm_mail_status('google_gmail_read',$uid),'draftStatus'=>comm_mail_status('google_gmail_draft',$uid)]);return true;
}
