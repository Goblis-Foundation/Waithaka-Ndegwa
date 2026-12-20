<?php
$senderSteps=[
 'missing'=>'Connect the exact Google account shown here and confirm the returned identity.',
 'disconnected'=>'Disconnected. Reconnect this same account to keep its permanent link.',
 'revoked'=>'Permission unavailable. Reconnect the original Google account.',
 'incomplete'=>'Missing send-only permission or credentials. Reconnect and check the permission requested by Google.',
 'expired'=>'Access expired or expiring. Reconnect this account before continuing.',
 'renewal'=>'Sender assigned. The portal will try to renew Google access when you verify the sender or authorise delivery. Reconnect if renewal fails.',
 'review'=>'The saved identity is ambiguous or invalid. Review the original account records before continuing. The link cannot be reassigned.',
 'pending'=>'Google returned this identity. Review its public label and confirm the delivery policy.',
 'confirmed'=>'Sender confirmed locally.',
 'choose'=>'Choose the exact confirmed account for this organisation. This permanently reserves the link.',
 'unassigned'=>'No eligible sender is available. Connect a separate Google account or confirm its pending identity below. Return here to assign it.',
];
?>
<main class="write-main">
 <div class="writer-head"><div><span class="writer-kicker">One booking · one sender</span><h1>Booking email identities</h1>
 <p>Existing bookings keep their original sender. Changing the sender leaves the calendar destination unchanged.</p></div>
 <a class="wbtn" href="<?=url('/write/communication?tab=availability')?>">Availability</a></div>
 <?php foreach(flashes()as$f):?><p class="notice" role="status"><?=e($f['message'])?></p><?php endforeach;?>
 <?php if($error):?><p class="notice error" role="alert"><?=e($error)?></p><?php endif;?>
 <?php if(!$bookingOwner):?>
 <p class="notice">Open Availability to check the booking owner. Sign in as that owner to manage identities and links.</p>
 <?php else:?>
 <?php
 require_once __DIR__.'/../../app/booking_calendar_grants.php';
 $calendarRoutes=[
  'destination'=>['Google destination','/write/connections#google_booking','Review the owned calendar'],
  'conflicts'=>['Google conflict check','/write/google#calendars','Review selected calendars'],
  'choose'=>['Google conflict check','/write/communication?tab=availability','Select required accounts'],
  'outlook'=>['Outlook conflict check','/write/meetings#microsoft','Review Microsoft account'],
  'workspace'=>['Microsoft 365 conflict check','/write/microsoft#','Review Microsoft 365 account'],
 ];
 $calendarSteps=[
  'choose'=>'Select at least one Google account for conflict checks.',
  'missing'=>'No matching connection for the booking owner. Check the account and reconnect if needed.',
  'pending'=>'Review the identity and confirm the selection.',
  'scope'=>'The saved permissions do not cover this calendar check. Reconnect the same account.',
  'selection'=>'Review the selection against the calendars or identity returned by the provider.',
  'reconnect'=>'Access is missing, expired or revoked. Reconnect this account.',
  'renewal'=>'Access needs renewal. The next live check will try to renew it.',
  'saved'=>'Selection and permissions present in the saved account.',
  'unavailable'=>'Could not inspect this connection. Review the account and try again.',
 ];
 $calendarGrants=booking_calendar_grants();
 $calendarReview=count(array_filter($calendarGrants,static fn($g)=>!in_array($g['state'],['saved','renewal'],true)));
 $calendarRenewal=count(array_filter($calendarGrants,static fn($g)=>$g['state']==='renewal'));
 ?>
 <section class="program-card" aria-labelledby="booking-calendars">
  <h2 id="booking-calendars">Shared booking calendars</h2>
  <p>Goblis Group and Labl Group can each be assigned to isaac@goblisgroup.com. Confirm each link separately. All links share one calendar destination and the same conflict checks. These permissions are separate from sending email.</p>
  <details>
  <summary>Review saved permissions · <?=$calendarReview?> requiring attention · <?=$calendarRenewal?> awaiting renewal</summary>
  <p>These checks use saved information only. Live availability still depends on each provider.</p>
  <ul>
   <?php foreach($calendarGrants as$grant):[$role,$grantPath,$action]=$calendarRoutes[$grant['kind']];$grantPath.=$grant['slot']??'';?>
   <li><strong><?=e($role)?></strong><?php if($grant['name']!==''):?> · <?=e($grant['name'])?><?php endif;?>
    <p><?=e($calendarSteps[$grant['state']])?> <a href="<?=e(url($grantPath))?>"><?=e($action)?></a></p>
   </li>
   <?php endforeach;?>
  </ul>
  </details>
 </section>
 <h2>Organisation signature links</h2>
 <p>These checks use saved permissions. Opening this page never contacts Google or sends email. Ubunifu Institute and Goblis Foundation booking emails are held for Isaac to handle personally.</p>
 <?php if(!$bookingEnabled):?><p class="notice">Public booking is paused for all links. <a href="<?=url('/write/communication?tab=availability')?>">Review availability and enable booking</a> before sharing them.</p><?php endif;?>
 <?php foreach($links as$slug=>$link):$state=$link['state'];$public=url('/book/'.$slug);?>
 <section class="program-card">
  <h3><?=e($link['label'])?></h3>
  <code><?=e($public)?></code>
  <?php if($link['email']):?><p><strong><?=e($link['email'])?></strong></p><?php endif;?>
  <p><?=e($senderSteps[$state])?></p>
  <?php if($state==='choose'):?>
  <form method="post"><?=csrf_field()?>
   <input type="hidden" name="action" value="booking_link"><input type="hidden" name="booking_slug" value="<?=e($slug)?>">
   <label>Sender for <?=e($link['label'])?><select name="selection" required>
    <option value="" selected disabled>Choose an account</option>
    <?php foreach($link['options']as$value=>$address):?><option value="<?=e($value)?>"><?=e($address)?></option><?php endforeach;?>
   </select></label>
   <label><input type="checkbox" name="permanent" value="1" required>I understand this link cannot be assigned to another account.</label>
   <button class="wbtn">Assign <?=e($link['label'])?> link</button>
  </form>
  <?php elseif($state==='pending'):?><a class="wbtn" href="#sender-<?=e($link['id'])?>">Review this identity</a>
  <?php elseif($state==='confirmed'):?>
   <?php if($bookingEnabled):?><a class="wbtn" href="<?=e($public)?>" target="_blank" rel="noopener noreferrer">Check public availability</a><?php endif;?>
  <?php elseif($state==='review'):?><a class="wbtn" href="#mailboxes">Review accounts</a>
  <?php else:?><a class="wbtn" href="#connect">Connect Google account</a>
  <?php endif;?>
 </section>
 <?php endforeach;?>
 <p><a href="<?=url('/book')?>" target="_blank" rel="noopener noreferrer">Personal booking</a> uses the configured website sender.</p>
 <section class="program-card" id="connect"><h2>Connect a sending mailbox</h2>
  <p>Connect each Google account separately. Review the exact address Google returns here before confirming. Calendar access is separate. Send-only access does not read the inbox.</p>
  <form method="post" action="<?=url('/write/connections/google_booking_mail/start')?>"><?=csrf_field()?><button class="wbtn primary">Connect Google sending account</button></form>
  <details><summary>Google Cloud redirect setup</summary><p>Add this authorized redirect URI to the existing Google Cloud web client.</p><code><?=e(publishing_callback_url('google_booking_mail'))?></code></details>
 </section>
 <h2 id="mailboxes">Saved accounts</h2>
 <?php if(!$mailboxes):?><p>No sending accounts connected.</p><?php endif;?>
 <?php foreach($mailboxes as$m):$manual=booking_mailbox_manual_delivery(['host_mailbox'=>$m]);?>
 <section class="program-card" id="sender-<?=e($m['id'])?>">
  <h3><?=e($m['email'])?></h3><p><?=e($senderSteps[$m['state']])?></p>
  <?php if(in_array($m['state'],['pending','confirmed'],true)):?>
  <form method="post"><?=csrf_field()?><input type="hidden" name="selection" value="<?=e($m['selection'])?>"><input type="hidden" name="action" value="confirm">
   <label>Public booking label<input name="label" maxlength="120" value="<?=e($m['label'])?>" required></label>
   <label><input type="checkbox" name="sending_consent" value="1" required><?=$manual?'Confirm the booking identity only. Isaac handles each email personally.':'Allow booking receipts, confirmations, declines, changes and reminders from this exact mailbox.'?></label>
   <button class="wbtn">Confirm this sender</button>
  </form>
  <?php elseif($m['state']!=='review'):?><a href="#connect">Reconnect this account</a><?php endif;?>
  <?php if($m['state']==='confirmed'):?>
   <p>Mailbox-specific booking link</p><a href="<?=url('/book?host='.$m['id'])?>" target="_blank" rel="noopener noreferrer"><?=e(url('/book?host='.$m['id']))?></a>
   <?php if($m['slug']!==''):?><p>Reserved link <code><?=e(url('/book/'.$m['slug']))?></code></p>
   <?php elseif(!$manual):?>
   <details><summary>Other permanent organisation link</summary>
    <form method="post"><?=csrf_field()?><input type="hidden" name="selection" value="<?=e($m['selection'])?>"><input type="hidden" name="action" value="booking_link">
     <label>Permanent organisation link name<input name="booking_slug" minlength="2" maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*" required></label>
     <label><input type="checkbox" name="permanent" value="1" required>I understand this link cannot be assigned to another account.</label>
     <button class="wbtn">Assign permanent link</button>
    </form>
   </details>
   <?php endif;?>
  <?php endif;?>
  <?php if(in_array($m['state'],['confirmed','renewal'],true)):?>
  <form method="post"><?=csrf_field()?><input type="hidden" name="selection" value="<?=e($m['selection'])?>">
   <p>Check the Google account and renew existing access if needed. This does not send email or test delivery.</p>
   <button class="wbtn" name="action" value="check_sender">Verify <?=e($m['email'])?></button>
  </form>
  <?php endif;?>
  <?php if($m['state']!=='disconnected'):?><form method="post"><?=csrf_field()?><input type="hidden" name="selection" value="<?=e($m['selection'])?>"><input type="hidden" name="action" value="disconnect"><button class="wbtn">Disconnect local sending access</button></form><?php endif;?>
 </section>
 <?php endforeach;?>
 <?php endif;?>
</main><link rel="stylesheet" href="<?=asset('css/program.css')?>">
