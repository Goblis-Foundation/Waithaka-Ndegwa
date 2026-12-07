<?php
declare(strict_types=1);
?>
<link rel="stylesheet" href="<?=e(asset('css/publishing-desk.css'))?>">
<link rel="stylesheet" href="<?=e(asset('css/curated-opportunities.css'))?>">
<section class="desk desk-public opportunity-compact-directory" data-ubunifu-events>
<header class="desk-hero opportunity-directory-hero"><div><p class="desk-kicker">Events · Ubunifu Institute</p><h1>Find an event to take part in.</h1><p>Explore current public learning sessions, enterprise gatherings and programme events from Ubunifu Institute. Event details and registration are managed by the Institute.</p></div></header>
<nav class="desk-tabs" aria-label="Discover"><a href="<?=e(url('/opportunities'))?>">Opportunities</a><a href="<?=e(url('/events'))?>" aria-current="page">Ubunifu events</a><a href="<?=e(url('/ubunifu'))?>">Ubunifu programmes, cohorts &amp; partners</a><a href="<?=e(url('/opportunities/jobs'))?>">Jobs &amp; volunteering</a></nav>
<?php if($snapshot['state']!=='available'):?>
<div class="desk-empty"><h2>Event information is temporarily unavailable.</h2><p>The Institute's current event feed could not be confirmed. Please check its official event catalogue for the latest information.</p><a class="desk-text-link" href="https://www.ubunifuinstitute.com/events">View events at Ubunifu Institute →</a></div>
<?php elseif(!$events):?>
<div class="desk-empty"><h2>No current published events.</h2><p>New public events will appear here automatically when Ubunifu publishes them.</p><a class="desk-text-link" href="https://www.ubunifuinstitute.com/events">Explore the Institute's events page →</a></div>
<?php else:?>
<p class="desk-note">Source: Ubunifu Institute · Last checked <?=e((new DateTimeImmutable('@'.$snapshot['checked_at']))->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('j M Y, H:i'))?> EAT. Confirm access and registration on the source page.</p>
<div class="desk-list opportunity-directory-list">
<?php foreach($events as$r):$zone=new DateTimeZone($r['timezone']);$day=DateTimeImmutable::createFromFormat('!Y-m-d',$r['date'],$zone);$start=$r['starts_at']===null?null:ubie_instant($r['starts_at'],$r['timezone']);$end=$r['ends_at']===null?null:ubie_instant($r['ends_at'],$r['timezone']);$access=['free'=>'Free','paid'=>'Paid','mixed'=>'Mixed access','included'=>'Programme access','sponsored'=>'Sponsored access'][$r['access']]??'Check access conditions';?>
<article class="desk-card desk-feature-card opportunity-compact-card" data-ubunifu-event-card><div class="opportunity-card-copy"><div class="desk-row"><span class="desk-tag">Ubunifu Institute</span><span class="opportunity-card-status"><?=e($r['status']==='registration_closed'?'Registration closed':'Published event')?></span></div>
<h2><a href="<?=e($r['url'])?>"><?=e($r['title'])?></a></h2>
<dl class="opportunity-card-dates"><div><dt>Event date</dt><dd><?=e($day->format('j M Y'))?><?php if($start):?> · <?=e($start->format('H:i T'))?><?php else:?> · Time not specified<?php endif;?></dd></div><?php if($end):?><div><dt>Ends</dt><dd><?=e($end->format('j M Y, H:i T'))?></dd></div><?php endif;?></dl>
<p class="desk-note"><?=e(implode(' · ',array_unique(array_filter([$r['venue'],$r['county'],$access]))))?></p><a class="desk-text-link" href="<?=e($r['url'])?>">View event and access terms →</a></div></article>
<?php endforeach;?></div>
<?php if($total>$pageSize):?><nav class="desk-pagination" aria-label="Event pages"><?php for($i=1;$i<=(int)ceil($total/$pageSize);$i++):?><a href="<?=e(url('/events').($i===1?'':'?page='.$i))?>" <?=$i===$pageNumber?'aria-current="page"':''?>><?=$i?></a><?php endfor;?></nav><?php endif;?>
<?php endif;?>
</section>
