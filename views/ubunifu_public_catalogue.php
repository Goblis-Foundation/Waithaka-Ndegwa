<?php
declare(strict_types=1);
$destinations=['programmes'=>UBIP_ORIGIN.'/courses','cohorts'=>UBIP_ORIGIN.'/bootcamp#bc-cohorts','partners'=>UBIP_ORIGIN.'/partners'];
$descriptions=['programmes'=>'Explore the Institute’s publicly documented learning and enterprise pathways.','cohorts'=>'Discover source-published Launch Boot Camp cohorts, including completed cohorts. These dates do not imply an open application or an admission.','partners'=>'These are Ubunifu Institute’s published institutional partnerships, not a claim of personal partnership with Waithaka Ndegwa.'];
?>
<link rel="stylesheet" href="<?=e(asset('css/publishing-desk.css'))?>">
<link rel="stylesheet" href="<?=e(asset('css/curated-opportunities.css'))?>">
<section class="desk desk-public opportunity-compact-directory" data-ubunifu-public-catalogue>
<header class="desk-hero opportunity-directory-hero"><div><p class="desk-kicker">Discover · Ubunifu Institute</p><h1>Explore programmes, cohorts and partnerships.</h1><p>Public information is synchronized from Ubunifu Institute. Participation, programme enquiries and institutional partnerships remain managed by the Institute.</p></div></header>
<nav class="desk-tabs" aria-label="Discover"><a href="<?=e(url('/opportunities'))?>">Opportunities</a><a href="<?=e(url('/events'))?>">Ubunifu events</a><a href="<?=e(url('/ubunifu'))?>" aria-current="page">Ubunifu programmes, cohorts &amp; partners</a><a href="<?=e(url('/opportunities/jobs'))?>">Jobs &amp; volunteering</a></nav>
<section aria-labelledby="jikimu-public-access" data-jikimu-access-handoff>
<h2 id="jikimu-public-access">Jikimu Access · Goblis Foundation</h2>
<div class="desk-list opportunity-directory-list"><article class="desk-card desk-feature-card opportunity-compact-card"><div class="opportunity-card-copy">
<div class="desk-row"><span class="desk-tag">Goblis Foundation</span></div>
<h3>Supported Foundation Course access</h3>
<p>The revised Jikimu policy has no fixed numerical quota. Approved learners do not pay for their supported Foundation Course. Goblis Foundation reviews eligibility and Ubunifu Institute determines admission and delivery. Confirm current participation arrangements with the Foundation.</p>
<a class="desk-text-link" href="https://www.goblisfoundation.org/join-jikimu/">Explore the Jikimu participation pathway →</a>
</div></article></div>
</section>
<?php foreach(['programmes','cohorts','partners'] as $kind):$state=$collections[$kind];$items=$state['items'];?>
<section aria-labelledby="ubip-<?=e($kind)?>" data-ubip-section="<?=e($kind)?>">
<h2 id="ubip-<?=e($kind)?>"><?=e(UBIP_NAMES[$kind])?></h2><p><?=e($descriptions[$kind])?></p>
<?php if($state['state']!=='available'):?>
<div class="desk-empty"><p>Source information is temporarily unavailable. Confirm current details with Ubunifu Institute.</p><a href="<?=e($destinations[$kind])?>">View official information →</a></div>
<?php elseif(!$items):?><div class="desk-empty"><p>No published <?=e($kind)?> returned by the source.</p><a href="<?=e($destinations[$kind])?>">View official information →</a></div>
<?php else:?>
<p class="desk-note">Source: Ubunifu Institute · Last checked <?=e((new DateTimeImmutable('@'.$state['checked_at']))->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('j M Y, H:i'))?> EAT.</p>
<div class="desk-list opportunity-directory-list">
<?php foreach(array_slice($items,0,$kind==='cohorts'?6:count($items)) as $item):?>
<article class="desk-card desk-feature-card opportunity-compact-card" data-ubip-card><div class="opportunity-card-copy">
<div class="desk-row"><span class="desk-tag">Ubunifu Institute</span><?php if($kind==='cohorts'):?><span class="opportunity-card-status"><?=e(['published'=>'Published','registration_closed'=>'Registration closed','completed'=>'Completed'][$item['status']])?></span><?php endif;?></div>
<h3><a href="<?=e($item['url'])?>"><?=e($item['title']??$item['name'])?></a></h3>
<?php if($kind==='cohorts'):?><dl class="opportunity-card-dates"><div><dt>Starts</dt><dd><?=e($item['start_date'])?></dd></div><div><dt>Ends</dt><dd><?=e($item['end_date'])?></dd></div></dl>
<p class="desk-note"><?=e(implode(' · ',array_filter([$item['location'],$item['sector'],$item['cohort_type']],static fn($v)=>$v!=='')))?></p>
<?php if($item['published_capacity']!==null):?><p>Published capacity: <?=e((string)$item['published_capacity'])?> (not actual attendance).</p><?php endif;?>
<?php elseif($kind==='partners'):?><p class="desk-note"><?=e($item['category'])?></p><p><?=e($item['public_role'])?></p><?php endif;?>
<a class="desk-text-link" href="<?=e($item['url'])?>">View at Ubunifu Institute →</a></div></article>
<?php endforeach;?></div>
<?php if($kind==='cohorts'&&count($items)>6):?><p>Showing the six most recent published cohorts of <?=e((string)count($items))?> returned by Ubunifu Institute. <a href="<?=e($destinations[$kind])?>">Explore all cohorts at the Institute →</a></p><?php endif;?>
<?php endif;?></section>
<?php endforeach;?>
</section>
