<?php
declare(strict_types=1);
$destinations=['programmes'=>UBIP_ORIGIN.'/courses','cohorts'=>UBIP_ORIGIN.'/bootcamp#bc-cohorts','partners'=>UBIP_ORIGIN.'/partners'];
$descriptions=['programmes'=>'Explore the Institute’s publicly documented learning and enterprise pathways.','cohorts'=>'Discover source-published enterprise immersion cohorts, including completed cohorts. These dates do not imply an open application or an admission.','partners'=>'These are Ubunifu Institute’s published institutional partnerships, not a claim of personal partnership with Waithaka Ndegwa.'];
?>
<link rel="stylesheet" href="<?=e(asset('css/publishing-desk.css'))?>">
<link rel="stylesheet" href="<?=e(asset('css/curated-opportunities.css'))?>">
<section class="desk desk-public opportunity-compact-directory" data-ubunifu-public-catalogue>
<header class="desk-hero opportunity-directory-hero"><div><p class="desk-kicker">Discover · Ubunifu Institute</p><h1>Ubunifu Institute programmes and pathways.</h1><p>Find the Institute's enterprise learning, published cohorts and institutional collaborations. These source-owned resources are separate from individual opportunity listings. Jikimu supported access begins with Goblis Foundation.</p></div></header>
<nav class="desk-tabs" aria-label="Discover"><a href="<?=e(url('/opportunities'))?>">Opportunities</a><a href="<?=e(url('/events'))?>">Ubunifu events</a><a href="<?=e(url('/ubunifu'))?>" aria-current="page">Ubunifu programmes, cohorts &amp; partners</a><a href="<?=e(url('/opportunities/jobs'))?>">Jobs &amp; volunteering</a></nav>
<section aria-labelledby="wa-access-public" class="desk-card"><h2 id="wa-access-public">Waithaka Ndegwa Access</h2><p>Have an innovative idea or an enterprise you want to develop? Submit your idea for private review and possible referral to the Foundation Course through an approved sponsorship or direct waiver. This is separate from Jikimu and does not establish admission.</p><a class="button button-primary" href="<?=e(url('/ubunifu/access'))?>">Request Foundation Course access</a></section>
<section aria-labelledby="jikimu-public-access" id="jikimu-access" class="jikimu-access" data-jikimu-access-handoff>
<h2 id="jikimu-public-access">Jikimu Access · Goblis Foundation</h2>
<div class="desk-card jikimu-intro">
<div class="desk-row"><span class="desk-tag">Supported learning</span></div>
<h3>Build the skills to turn an idea into a sustainable enterprise.</h3>
<p>Jikimu connects eligible people with the Ubunifu Foundation Course. Start with a problem you want to solve, explore whether an enterprise can address it, and develop a practical approach to testing your idea, understanding customers and managing costs.</p>
<p>Jikimu’s access policy has no fixed numerical quota. Approved learners do not pay for their supported Foundation Course. Goblis Foundation reviews eligibility and verifies actual eligible learning expenditure; Ubunifu Institute manages admission, learning, assessment and progression. Confirm current participation arrangements with the Foundation.</p>
<?php $jikimuStatus=$jikimuStatus??['state'=>'unavailable','checked_at'=>null];$jikimuCopy=['accepting'=>'Ubunifu’s public source confirms that the Jikimu campaign is accepting approved access. Individual eligibility and admission still need review.','not_accepting'=>'Ubunifu’s public source confirms the revised access policy, but the campaign is not currently accepting access. Contact Goblis Foundation for the next step.','legacy'=>'The source still reports a fixed quota. The revised access arrangements are being reconciled; confirm availability with Goblis Foundation before proceeding.','unavailable'=>'Current access availability has not been verified. Please confirm arrangements with Goblis Foundation.'];?>
<div class="jikimu-source-state" data-jikimu-state="<?=e(isset($jikimuCopy[$jikimuStatus['state']])?$jikimuStatus['state']:'unavailable')?>"><strong>Current source status</strong><p><?=e($jikimuCopy[$jikimuStatus['state']]??$jikimuCopy['unavailable'])?></p><?php if(!empty($jikimuStatus['checked_at'])):?><small>Ubunifu public status last checked <?=e((new DateTimeImmutable('@'.$jikimuStatus['checked_at']))->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('j M Y, H:i'))?> EAT.</small><?php endif;?></div>
<h3>How to take part</h3>
<ol class="jikimu-steps"><li><strong>Start with Goblis Foundation.</strong><span>Describe your idea, circumstances and learning needs through its participation pathway.</span></li><li><strong>Complete eligibility and admission review.</strong><span>Follow the authorised referral and secure account activation instructions. If you already have an Ubunifu account, do not register a second time.</span></li><li><strong>Learn and put your ideas into practice.</strong><span>Complete the agreed learning activities and assessment. Further incubation, funding or market support is subject to separate decisions.</span></li></ol>
<div class="jikimu-actions"><a class="button button-primary" href="https://www.goblisfoundation.org/join-jikimu/">Explore the Jikimu participation pathway</a><a class="desk-text-link" href="https://www.goblisfoundation.org/jikimu/">Read about Jikimu →</a></div>
<p class="desk-note">This website provides information and the official handoff. It does not receive Jikimu applications, issue invitations, or approve access or funding.</p>
</div>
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
<div class="desk-row"><span class="desk-tag"><?=e(['programmes'=>'Programme or pathway','cohorts'=>'Enterprise cohort','partners'=>'Institutional partner'][$kind])?></span><?php if($kind==='cohorts'):?><span class="opportunity-card-status"><?=e(['published'=>'Published','registration_closed'=>'Registration closed','completed'=>'Completed'][$item['status']])?></span><?php endif;?></div>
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
