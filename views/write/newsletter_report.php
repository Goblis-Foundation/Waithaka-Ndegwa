<link rel="stylesheet" href="<?=asset('css/newsletter.css')?>">
<main class="write-main nl-main"><div class="writer-head"><div><span class="writer-kicker">Delivery evidence</span><h1><?=e($campaign['title'])?></h1><p><?=e(newsletter_status_label($campaign['status']))?> · <?=intval($campaign['audience_size'])?> recipients in the scheduled snapshot.</p></div><a class="wbtn" href="<?=url('/write/newsletter/'.$campaign['id'])?>">Edition controls</a></div>
<div class="nl-stats"><?php foreach($counts as$status=>$count):?><section class="nl-card"><span class="nl-number"><?=intval($count)?></span><h2><?=e(newsletter_status_label($status))?></h2></section><?php endforeach;?></div>
<p class="nl-help">“Accepted” records the provider’s acknowledgement. “Delivery confirmed”, bounce and complaint states require verified provider feedback. An unknown outcome is held for investigation and is never automatically retried. “Processing complete” means every recipient has a recorded outcome; it does not mean every message reached an inbox.</p>
<?php if(!empty($inboxOwner)):
    $eligible=[];$observations=[];$outcomes=newsletter_inbox_outcomes();
    foreach($deliveries as$row)if(newsletter_inbox_eligible($campaign,$row))$eligible[(int)$row['id']]=$row['email'];
    foreach(array_reverse($inboxHistory)as$check){
        if($check['revision']===(int)$campaign['scheduled_revision_id'])$observations[$check['delivery']][]=$check;
    }
?>
<section class="nl-section nl-card" id="controlled-check" aria-labelledby="controlled-check-title">
<h2 id="controlled-check-title">Check a mailbox you control</h2>
<?php foreach(flashes()as$f):?><p class="notice" role="status"><?=e($f['message'])?></p><?php endforeach;?>
<?php if(!empty($error)):?><p class="notice error" role="alert"><?=e($error)?></p><?php endif;?>
<p>Check the sender, date and subject of this exact edition in your mailbox. A separate test email cannot establish where this edition arrived. Your private observation appears beside the recipient below. It leaves provider feedback unchanged.</p>
<?php if($eligible):?>
<form data-no-form-assist method="post" action="<?=url('/write/newsletter/'.(int)$campaign['id'].'/inbox-check?page='.(int)$pageNumber)?>">
    <?=csrf_field()?>
    <input type="hidden" name="revision_id" value="<?=(int)$campaign['scheduled_revision_id']?>">
    <input type="hidden" name="version" value="<?=count($inboxHistory)?>">
    <div class="field"><label for="checked-recipient">Controlled recipient on this page</label>
        <select name="delivery_id" id="checked-recipient" required><option value="">Choose a mailbox you control</option>
        <?php foreach($eligible as$key=>$address):?><option value="<?=$key?>"><?=e($address)?></option><?php endforeach;?></select>
    </div>
    <div class="field"><label for="checked-outcome">Where did you find this edition?</label>
        <select name="outcome" id="checked-outcome" required><option value="">Choose an outcome</option>
        <?php foreach($outcomes as$key=>$label):?><option value="<?=e($key)?>"><?=e($label)?></option><?php endforeach;?></select>
    </div>
    <label class="nl-check"><input type="checkbox" name="checked_mailbox" value="1" required><span>I control this mailbox and personally checked it for this edition.</span></label>
    <button type="submit" class="wbtn">Record check without sending mail</button>
</form>
<?php else:?><p>No eligible recipient on this page. Checks require a provider acceptance time, an unchanged address and an accepted or delivered status.</p><?php endif;?>
</section>
<?php endif;?>
<section class="nl-section"><h2>Recipient records</h2><div class="nl-table-wrap"><table class="nl-table"><thead><tr><th>Subscriber</th><th>Status</th><th>Provider accepted</th><th>Feedback</th><th>Detail</th></tr></thead><tbody>
<?php if(!$deliveries):?><tr><td colspan="5">This edition has no recipient snapshot yet.</td></tr><?php endif;?>
<?php foreach($deliveries as$delivery):$recipientLabel=!empty($delivery['email'])&&hash_equals($delivery['email_hash'],newsletter_email_hash($delivery['email']))?$delivery['email']:'Address changed since scheduling';?><tr><td><?php if($delivery['subscriber_id']):?><a href="<?=url('/write/newsletter/subscribers/'.$delivery['subscriber_id'])?>"><?=e($recipientLabel)?></a><?php else:?>Removed subscriber<?php endif;?></td><td><?=e(newsletter_status_label($delivery['status']))?></td><td><?=e(newsletter_local_time($delivery['accepted_at']))?></td><td><?=e(newsletter_local_time($delivery['feedback_at']))?></td><td><?=e(str_replace('_',' ',$delivery['last_error']??''))?>
<?php if(!empty($inboxOwner)&&isset($observations[(int)$delivery['id']])):?>
<details><summary>Owner mailbox checks</summary><ul>
<?php foreach($observations[(int)$delivery['id']]as$check):?>
<li><?=e($outcomes[$check['outcome']])?> · recorded <?=e(newsletter_local_time($check['recorded_at']))?></li>
<?php endforeach;?></ul></details>
<?php endif;?></td></tr><?php endforeach;?></tbody></table></div>
<nav class="nl-pagination" aria-label="Recipient pages"><?php if($pageNumber>1):?><a href="<?=url('/write/newsletter/'.$campaign['id'].'/report?page='.($pageNumber-1))?>">← Previous</a><?php endif;?><span>Page <?=intval($pageNumber)?></span><?php if($pageNumber*50<(int)$campaign['audience_size']):?><a href="<?=url('/write/newsletter/'.$campaign['id'].'/report?page='.($pageNumber+1))?>">Next →</a><?php endif;?></nav></section>
<details class="nl-card nl-section"><summary>Edition history</summary><ol class="nl-history"><?php foreach($events as$event):?><li><strong><?=e(ucfirst(str_replace('_',' ',$event['event_type'])))?></strong><p><?=e($event['note'])?></p><small><?=e(newsletter_local_time($event['created_at']))?></small></li><?php endforeach;?></ol></details>
</main>
