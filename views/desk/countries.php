<?php
$all=$countries;$indexable=$indexed;$withListings=$available??[];
$regions=[];foreach($all as$slug=>$country)$regions[$country['region']][$slug]=$country;
ksort($regions);
?>
<link rel="stylesheet" href="<?=e(asset('css/publishing-desk.css'))?>">
<section class="desk desk-public">
<header class="desk-hero"><div><p class="desk-kicker">African opportunity discovery</p><h1>Browse opportunities by country.</h1><p>Choose an applicant country to see scholarships, fellowships, individual grants, research calls, training, competitions and founder programmes that current eligibility information indicates people from that country may apply for directly.</p></div></header>
<nav class="desk-tabs" aria-label="Discover"><a href="<?=url('/opportunities')?>">All opportunities</a><a href="<?=url('/opportunities/countries')?>" aria-current="page">African countries</a><a href="<?=url('/opportunities/jobs')?>">Jobs & volunteering</a></nav>
<div class="opportunity-discovery-note"><strong>Individual-applicant rule:</strong> organisation-only grants and institutional funding are excluded. Country pages enter the public sitemap only when they contain enough current person-eligible opportunities to make the page useful.</div>
<?php foreach($regions as$region=>$rows):?>
<section class="country-region"><h2><?=e($region)?></h2><div class="country-grid">
<?php foreach($rows as$slug=>$country):$has=isset($withListings[$slug]);$live=isset($indexable[$slug]);?>
<a class="country-card<?=$has?' has-opportunities':''?>" href="<?=url('/opportunities/country/'.$slug)?>"><strong><?=e($country['name'])?></strong><span><?=$has?($live?'Current opportunities · search-index ready':'Current opportunities · growing country coverage'):'No current verified listings'?></span></a>
<?php endforeach;?>
</div></section>
<?php endforeach;?>
<?php require __DIR__.'/partials_opportunity_support.php';?>
</section>
