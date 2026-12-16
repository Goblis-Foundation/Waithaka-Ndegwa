<?php
if(empty($noticeOwner))return;
$noticeTime=static fn(int $stamp)=>$stamp>0
    ?(new DateTimeImmutable('@'.$stamp))->setTimezone(comm_zone($cfg['timezone']))->format('j M Y, H:i T')
    :'Time unavailable';
$noticeList=static fn(string $filter,int $page=1)=>url('/write/communication?tab=notices&show='.$filter.'&page='.$page);
$filter=$notices['filter'];
?>
<section class="comm-panel">
<h2>Institutional booking notices</h2>
<p>Open the booking to check the latest details. Handle any correspondence personally in the original mailbox. Recording a review here leaves your mailbox and calendar unchanged.</p>
<nav class="comm-tabs" aria-label="Filter booking notices">
<?php foreach(['open'=>'Needs review','handled'=>'Handled personally','older'=>'Earlier versions']as$key=>$label):?>
<a href="<?=e($noticeList($key))?>" <?=$filter===$key?'aria-current="page"':''?>><?=e($label)?> (<?=(int)$notices['counts'][$key]?>)</a>
<?php endforeach;?>
</nav>
<?php if($notices['unmatched']):?><p class="notice error" role="alert">Unmatched notices · <?=(int)$notices['unmatched']?>. Check the original booking and sender before taking action.</p><?php endif;?>
<?php if($filter==='older'):?><p>The booking changed after these notices were held. Check the current booking before taking any action.</p>
<?php elseif($filter==='handled'):?><p>These entries record your personal review. Delivery remains unverified.</p><?php endif;?>
<?php if(!$notices['rows']):?><p class="comm-empty"><?=$filter==='open'?'No matching current notices.':'No notices in this view.'?></p><?php endif;?>
<?php foreach($notices['rows']as$notice):?>
<article class="comm-row">
<h3><?=e($notice['title'])?> · <?=e($notice['sender'])?></h3>
<p><?php if($notice['audience']!==''):?><?=e($notice['audience'])?> · <?php endif;?>Held <?=e($noticeTime($notice['created']))?></p>
<p>Current meeting time · <?=e($noticeTime($notice['start']))?></p>
<a class="wbtn" href="<?=e(url('/write/booking-review?id='.$notice['booking']))?>">Review booking</a>
<?php if($filter==='open'):?>
<form method="post">
<?=csrf_field()?>
<input type="hidden" name="action" value="notice_handled">
<input type="hidden" name="notice" value="<?=e($notice['id'])?>">
<label><input type="checkbox" name="personal_review" value="1" required> I have personally handled this notice.</label>
<button class="wbtn">Record personal review</button>
</form>
<?php elseif($filter==='handled'):?><p>Recorded <?=e($noticeTime($notice['handled']))?></p><?php endif;?>
</article>
<?php endforeach;?>
<?php if($notices['pages']>1):?>
<nav class="comm-actions" aria-label="Booking notices pages">
<?php if($notices['page']>1):?><a class="wbtn" href="<?=e($noticeList($filter,$notices['page']-1))?>">Previous</a><?php endif;?>
<span>Page <?=(int)$notices['page']?> of <?=(int)$notices['pages']?></span>
<?php if($notices['page']<$notices['pages']):?><a class="wbtn" href="<?=e($noticeList($filter,$notices['page']+1))?>">Next</a><?php endif;?>
</nav>
<?php endif;?>
</section>
