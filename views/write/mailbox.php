<link rel="stylesheet" href="<?=asset('css/communication.css')?>"><main class="write-main comm-main"><header class="comm-heading"><div><span class="writer-kicker">Explicit private mailbox access</span><h1>Email conversations</h1><p>Read your inbox when needed and prepare branded drafts for review in Gmail.</p></div><a class="wbtn" href="<?=url('/write/communication?tab=inbox')?>">Communication Centre</a></header><?php if($error):?><p class="notice error" role="alert"><?=e($error)?></p><?php endif;?><?php if($draft):?><p class="notice" role="status"><?=$draft['status']==='created'?'A private draft was created in '.e($draft['account']).'. Review and send it in Gmail.':'Draft creation is unconfirmed. Check Gmail before trying again.'?> No email has been sent by this action.</p><?php endif;?>
<section class="comm-panel">
<h2>Meetings across accounts</h2>
<?php if(!empty($localReview)&&empty($brief)):?>
<section role="status"><h3>Local review<?=!empty($error)?' · Gemini review incomplete':''?></h3>
<?php foreach($localReview as $line):?><p><?=e($line)?></p><?php endforeach;?>
<p>No automatic retry. No calendar or email changes.</p></section>
<?php endif;?>
<?php if(!empty($brief)):?><section role="status"><h3>Gemini scheduling review</h3><pre class="mail-plain"><?=e($brief)?></pre><p>Verify against the original invitation and calendars. No event or message was created.</p></section><?php endif;?>
<?php $choices=$bookingChoices??[];if($choices):?>
<?php $paused=!empty($watch['paused']);$checked=(int)($watch['checked']??0);?>
<section class="comm-panel"><h3>Possible meeting emails in the past 24 hours</h3>
<p>Checks every 30 minutes. Waithaka mail is included in Goblis Group. Only counts and check status are saved. No AI requests or automatic replies.</p>
<?php if($paused):?><p>Checks paused.</p>
<?php elseif(!$checked):?><p>Waiting for the first worker check.</p>
<?php else:?><p>Last checked <?=e(gmdate('j M Y H:i',$checked+10800))?> EAT<?=time()-$checked>3600?' · Delayed. Use the manual check below.':''?></p>
<ul><?php foreach(['group','foundation','gmail','ubunifu'] as $watchSlot):
if(!isset($inboxes['saved'][$watchSlot]))continue;
$n=$watch['counts'][$watchSlot]??null;?>
<li><?=e(wn_inboxes()[$watchSlot])?> · <?=is_int($n)?($n>50?'50+':(string)$n):'Check unavailable'?></li>
<?php endforeach;?></ul><?php endif;?>
<form method="post"><?=csrf_field()?><button class="wbtn" name="action" value="<?=$paused?'watch_resume':'watch_pause'?>"><?=$paused?'Resume':'Pause'?> meeting checks</button></form></section>
<details <?=!empty($report['detail'])?'open':''?>><summary>Booking links and optional Gemini review</summary>
<p>Only enabled bookings with a confirmed sender have a shareable link.</p>
<?php foreach($choices as $slug=>$choice):?>
<p><?=e($choice['label'])?> · <?php if($choice['ready']):?><a target="_blank" rel="noopener noreferrer" href="<?=url('/book/'.$slug)?>"><?=e(url('/book/'.$slug))?></a><?php else:?><a href="<?=url('/write/booking-mailboxes')?>">Review booking settings · <?=e($choice['state'])?></a><?php endif;?></p>
<?php endforeach;?>
<form method="post" autocomplete="off"><?=csrf_field()?>
<label>Check times locally with no AI charge. Use a full date and 24-hour time with UTC, GMT, EAT, CET or CEST.
<textarea name="local_excerpt" rows="3" maxlength="1800" required></textarea></label>
<button class="wbtn" name="action" value="meeting_local">Check Nairobi times locally</button>
</form>
<form method="post" autocomplete="off"><?=csrf_field()?>
<label>Paste only the scheduling details for Gemini. Remove names, private details, access codes and links.
<textarea name="excerpt" rows="4" maxlength="1800" required></textarea></label>
<p>Local checks use no AI. Up to three optional reviews per day. Duplicate requests are blocked for ten minutes. API charges may apply.</p>
<label><input type="checkbox" name="approve" value="once" required> Send this excerpt to Google Gemini once for scheduling analysis.</label>
<?php if(isset($meetingBudget)):?><p role="status"><?= (int)$meetingBudget['remaining']?> of 3 Gemini meeting reviews left. Resets <?=e($meetingBudget['reset'])?>. Refresh after reset. Local time checks remain available.</p><?php endif;?>
<button class="wbtn" name="action" value="meeting_brief" <?=($meetingBudget['remaining']??1)===0?'disabled':''?>>Review with Gemini</button>
</form></details>
<?php endif;?>
<p>Connect and confirm one Gmail read account below, then link it here before connecting the next one. Each inbox stays separate. Unlinking removes its saved access here. Drafts use a separate connection.</p>
<?php foreach(wn_inboxes() as $slot=>$address):?>
<form method="post" class="comm-row"><?=csrf_field()?>
<input type="hidden" name="slot" value="<?=e($slot)?>">
<strong><?=e($address)?></strong>
<?php if(isset($inboxes['saved'][$slot])):?> · Linked
<button class="wbtn primary" name="action" value="linked_list">Read latest 10</button>
<button class="wbtn" name="action" value="unlink_read">Unlink inbox</button>
<?php elseif($inboxes['current']===$slot):?>
<button class="wbtn" name="action" value="link_read">Link confirmed inbox</button>
<?php elseif($slot==='personal'&&isset($inboxes['saved']['group'])):?> · Receives through isaac@goblisgroup.com
<button class="wbtn primary" name="action" value="linked_list">Read latest 10 for this address</button>
<p>Meeting emails for this address appear separately. Calendar events use the connected Goblis Group calendar.</p>
<?php else:?> · Awaiting connection<?php endif;?>
</form>
<?php endforeach;?>
<p><a href="<?=url('/write/google#calendars')?>">Connect and select calendars</a> · <a href="<?=url('/write/meetings/workbench')?>">Meeting workbench</a></p>
<form method="post"><?=csrf_field()?><button class="wbtn primary" name="action" value="meeting_review">Check linked inboxes and calendars</button></form>
<?php if($combined!==null):?>
<div class="comm-columns"><section><h3>Possible meetings</h3>
<p>Up to three recent matches per address from the past 30 days. Times shown in Nairobi.</p>
<?php foreach($combined['failed'] as $address):?><p role="alert"><?=e($address)?> · Incomplete. Check access.</p><?php endforeach;?>
<?php if(!$combined['messages']):?><p>No matching messages returned.</p><?php endif;?>
<?php foreach($combined['messages'] as $item):?>
<form method="post" class="comm-row"><?=csrf_field()?>
<input type="hidden" name="slot" value="<?=e($item['slot'])?>">
<input type="hidden" name="message_id" value="<?=e($item['id'])?>">
<strong><?=e($item['headers']['subject']??'Meeting')?></strong>
<p><?=e(wn_inboxes()[$item['identity']])?> · <?=e(gmdate('j M H:i',intdiv($item['ts'],1000)+10800))?></p>
<button class="wbtn" name="action" value="read_linked">Read message</button></form>
<?php endforeach;?></section>
<section><h3>Selected calendars</h3>
<p><?=e($combined['agenda']['range'])?> · UTC date range, times in Nairobi</p>
<?php if($combined['agenda']['errors']||$combined['agenda']['truncated']):?><p role="alert">Calendar results are incomplete. Check availability before scheduling.</p><?php endif;?>
<?php if(!$combined['agenda']['events']):?><p>No events returned. Check calendar selections.</p><?php endif;?>
<?php $overlaps=wn_overlap_flags($combined['agenda']['events']);foreach($combined['agenda']['events'] as $eventIndex=>$event):?>
<article class="comm-row"><strong><?=e($event['title'])?></strong>
<p><?=e($event['all_day']?$event['start']:(new DateTimeImmutable($event['start']))->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('D j M H:i'))?> · <?=e($event['account'])?></p>
<?php if(isset($overlaps[$eventIndex])):?><p><strong>Times overlap</strong> · Check whether this is the same invitation on two calendars.</p><?php endif;?>
<?php if(!empty($event['join'])):?><a class="wbtn" target="_blank" rel="noopener noreferrer" href="<?=e($event['join'])?>">Join meeting</a> <?php endif;?>
<?php if($event['url']):?><a target="_blank" rel="noopener noreferrer" href="<?=e($event['url'])?>">Open calendar event</a><?php endif;?>
</article><?php endforeach;?></section></div>
<?php endif;?></section>
<div class="comm-columns"><section class="comm-panel"><h2>Inbox</h2><details><summary>Find meetings in Gmail</summary>
<p>Choose your account and verify the address in Gmail. Where Gemini is included, use it in the original thread to check proposed times and availability. Review the event before saving.</p>
<?php foreach(wn_inboxes() as $meetingKey=>$meetingAccount):
$alias=$meetingKey==='personal'&&!isset($inboxes['saved']['personal']);
$gmailOwner=$alias?wn_inboxes()['group']:$meetingAccount;?>
<p><a target="_blank" rel="noopener noreferrer" href="https://mail.google.com/mail/?authuser=<?=rawurlencode($gmailOwner)?>#search/<?=rawurlencode(($alias?wn_alias_query($meetingAccount).' ':'').'in:inbox newer_than:30d {meeting invitation availability reschedule cancelled "meet.google.com" webex "teams.microsoft.com" zoom mkutano}')?>"><?=e($meetingAccount)?></a></p>
<?php endforeach;?></details><p role="status"><?php if(!$readStatus['ready']&&$inboxes['saved']):?>Use the linked inbox buttons above. Connect another Gmail account below.<?php else:?><?=e($readStatus['label'])?><?=$readStatus['account']!==''?' · '.e($readStatus['account']):''?><?php endif;?></p><p>Calendar connections do not grant mailbox access. Connect email separately and confirm the returned account.</p><form method="post" action="<?=url('/write/connections/google_gmail_read/start')?>"><?=csrf_field()?><button class="wbtn">Connect Gmail read access</button></form><p><a href="<?=url('/write/connections#google_gmail_read')?>">Confirm or review mailbox →</a></p><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="read"><button class="wbtn primary" <?=$readStatus['ready']?'':'disabled'?>>Read 10 recent inbox messages</button></form><?php if($report):?><p>Account: <?=e($report['account'])?><?php if(!empty($report['identity'])&&$report['identity']!==$report['slot']):?> · Filtered for <?=e(wn_inboxes()[$report['identity']])?><?php endif;?></p><?php if(!$report['messages']):?><p>No messages returned for this inbox read.</p><?php endif;?><?php foreach($report['messages']as$m):?><article class="comm-row"><h3><?=e($m['headers']['subject']??'(No subject)')?></h3><p><?=e($m['headers']['from']??'')?> · <?=e($m['headers']['date']??'')?></p><?php
// Inspect only the subject and text already returned by the explicit read.
$mailSignal=($m['headers']['subject']??'')."\n".($m['text']??'');
$mailSignal=preg_split('/^(?:>|On .{1,250} wrote:|-----Original Message-----)/mi',$mailSignal,2)[0];
$mailProviders=[];
foreach([
 'Google Meet'=>'~\bGoogle Meet\b|meet\.google\.com/~i',
 'Webex'=>'~\bWebex\b~i',
 'Microsoft Teams'=>'~\bMicrosoft Teams\b|\bTeams (?:meeting|call)\b|teams\.(?:microsoft|live)\.com/~i',
 'Zoom'=>'~\bZoom\b~i'
] as $meetingName=>$meetingPattern) if(preg_match($meetingPattern,$mailSignal)) $mailProviders[]=$meetingName;
$mailChange=preg_match('/\b(cancel(?:led|ed|lation)?|postponed?|reschedul\w*|declined|updated invitation)\b/i',$mailSignal);
if($mailProviders || preg_match('/\b(meetings?|invitation|appointment|availability|conference call|minute call|send me an invite|call options|book a call|schedule a call|can we meet|time slots?|kikao|mkutano)\b/i',$mailSignal)):
preg_match_all('/\b(?:[01]?\d|2[0-3])(?::[0-5]\d(?:\s?[ap]m)?|\s?[ap]m)(?:\s+(?:EAT|UTC|GMT|CET|CEST|EST|EDT|PST|PDT))?\b/i',$mailSignal,$mailTimes);
?>
<aside class="notice">
<strong><?= $mailChange?'Check for a change or cancellation':'Possible meeting' ?></strong>
<?php if($mailProviders):?> · <?=e(implode(', ',$mailProviders))?><?php endif;?>
<?php if($mailTimes[0]):?><p>Times mentioned · <?=e(implode(' · ',array_slice(array_unique($mailTimes[0]),0,4)))?></p><?php endif;?>
<?php if(!empty($report['detail'])):?>
<?php foreach(wn_meeting_local_review($mailSignal) as $line):?><p><?=e($line)?></p><?php endforeach;?>
<?php if(!empty($choices)):?>
<details><summary>Review scheduling details with Gemini</summary>
<p>Check the suggested details against the message. Add missing dates or zones and remove private information. Only the text below goes to Gemini when you confirm.</p>
<form method="post" autocomplete="off"><?=csrf_field()?>
<label>Scheduling details<textarea name="excerpt" rows="5" maxlength="1800" required><?=e(wn_meeting_summary($mailSignal,$mailProviders))?></textarea></label>
<label><input type="checkbox" name="approve" value="once" required> Send this excerpt to Gemini once. API charges may apply.</label>
<?php if(isset($meetingBudget)):?><p role="status"><?= (int)$meetingBudget['remaining']?> of 3 Gemini meeting reviews left. Resets <?=e($meetingBudget['reset'])?>. Refresh after reset. Local time checks remain available.</p><?php endif;?>
<button class="wbtn" name="action" value="meeting_brief" <?=($meetingBudget['remaining']??1)===0?'disabled':''?>>Review these details with Gemini</button>
</form></details>
<?php endif;?>
<p>Check the latest message, time zone and calendar for an existing event before scheduling.</p>
<a class="wbtn" target="_blank" rel="noopener noreferrer" href="<?=url('/write/meetings/workbench')?>">Meeting workbench</a>
<?php else:?><p>Read the message to check details.</p><?php endif;?>
</aside>
<?php endif;?>
<?php if(!empty($report['detail'])):?><pre class="mail-plain"><?=e($m['text']?:'This message has no supported plain-text body. Open it in Gmail.')?></pre><?php else:?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="<?=empty($report['slot'])?'read':'read_linked'?>"><input type="hidden" name="slot" value="<?=e($report['slot']??'')?>"><input type="hidden" name="message_id" value="<?=e($m['id'])?>"><button class="wbtn">Read message text</button></form><?php endif;?></article><?php endforeach;?><?php if(!empty($report['more'])):?><p>More messages exist. This is a bounded inbox view.</p><?php endif;?><?php endif;?><p class="comm-muted">Inbox reads do not store message bodies or send them to AI. Only excerpts you submit for review go to Gemini. HTML, tracking images and attachments are not displayed.</p></section>
<section class="comm-panel"><h2>Prepare an email</h2><p role="status"><?=e($draftStatus['label'])?><?=$draftStatus['account']!==''?' · '.e($draftStatus['account']):''?></p><p>Draft access is separate. Google’s compose permission can also send mail, but this website creates drafts only.</p><form method="post" action="<?=url('/write/connections/google_gmail_draft/start')?>"><?=csrf_field()?><button class="wbtn">Connect Gmail draft access</button></form><p><a href="<?=url('/write/connections#google_gmail_draft')?>">Confirm draft destination →</a></p><?php if(!empty($review)):?><section aria-label="Exact Gmail draft review"><h3>Review this exact draft</h3><p>No mailbox change has been made. Confirm the sender, recipient, subject and generated content below. This review expires in ten minutes; editing or switching the mailbox requires a new preview.</p><dl><dt>From</dt><dd><?=e($review['from'])?></dd><dt>To</dt><dd><?=e($review['to'])?></dd><dt>Subject</dt><dd><?=e($review['subject'])?></dd></dl><p>Plain-text equivalent of the branded message (including its salutation and footer):</p><pre class="mail-plain"><?=e($review['plain'])?></pre><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="draft"><?php foreach(['name','to','subject','body','request_id','review_token']as$key):?><input type="hidden" name="<?=e($key)?>" value="<?=e($review[$key])?>"><?php endforeach;?><label><input type="checkbox" name="review_ack" value="1" required> I confirm creation of this exact draft in the sender mailbox shown above.</label><?php if($review['protected']):?><label><input type="checkbox" name="new_outreach_ack" value="1" required> This is new outreach in a fresh thread, not a reply, forward or acknowledgement.</label><?php endif;?><button class="wbtn primary" <?=$draftStatus['ready']?'':'disabled'?>>Confirm and create this Gmail draft</button></form><p>To make changes, prepare a new review below. Nothing is sent by this action.</p></section><?php endif;?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="preview_draft"><label>Recipient first name<input name="name" maxlength="120" value="<?=e(is_string($_POST['name']??null)?$_POST['name']:'')?>" required></label><label>Recipient email<input type="email" name="to" value="<?=e(is_string($_POST['to']??null)?$_POST['to']:'')?>" maxlength="190" autocomplete="off" required></label><label>Subject<input name="subject" value="<?=e(is_string($_POST['subject']??null)?$_POST['subject']:'')?>" maxlength="180" required></label><label>Message<textarea name="body" rows="10" maxlength="12000" required><?=e(is_string($_POST['body']??null)?$_POST['body']:'')?></textarea></label><p>Write naturally in your own voice, with a specific reason for getting in touch. The draft keeps your message and adds your branded header, personal salutation, Warm regards and seven social links. Prepare a private preview first; this does not write to Gmail. Replies, forwards and acknowledgements remain your responsibility in Gmail; do not use this form to bypass account-specific approval.</p><button class="wbtn primary" <?=$draftStatus['ready']?'':'disabled'?>>Review draft before creating</button></form><p><a href="https://mail.google.com/" target="_blank" rel="noopener noreferrer">Open Gmail ↗</a> · <a href="<?=url('/write/studio')?>">AI drafting tools</a></p><p class="comm-muted"><a href="https://console.cloud.google.com/apis/library/gmail.googleapis.com?project=waithaka-ndegwa-website-512516" target="_blank" rel="noopener noreferrer">Gmail API setup</a> · <a href="<?=url('/write/connections#credentials')?>">Callback addresses</a>. Enable the Gmail API for this website’s Google Cloud project. Google verification or organisation policy may limit these mailbox permissions.</p></section></div></main>
