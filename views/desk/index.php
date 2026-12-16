<?php
require_once __DIR__.'/../../app/editorial_banners.php';
// The opportunity directory is a compact search journey, not an editorial story.
if($kind==='opportunity'){$seo['image']=wn_social_default_url();$seo['image_alt']='Waithaka Ndegwa';}
?>
<link rel="stylesheet" href="<?=e(asset('css/publishing-desk.css'))?>">
<link rel="stylesheet" href="<?=e(asset('css/curated-opportunities.css'))?>">
<link rel="stylesheet" href="<?=e(asset('css/editorial-banners.css'))?>">
<?php if($kind==='opportunity'):?><link rel="stylesheet" href="<?=e(asset('css/opportunity-quality.css'))?>"><?php endif;?>
<section class="desk desk-public<?=$kind==='opportunity'?' opportunity-compact-directory':''?>"><header class="desk-hero<?=$kind==='opportunity'?' opportunity-directory-hero':''?>"><div><p class="desk-kicker"><?=$kind==='opportunity'?(isset($countryPage)?e($countryPage['region'].' / '.$countryPage['name']):'Study, research and work'):'Commercial stories, clearly labelled'?></p><h1><?=$kind==='opportunity'?(isset($countryPage)?'Opportunities for '.e($countryPage['demonym']).' applicants.':'Find opportunities for individuals.'):'Meet the people and businesses behind the offer.'?></h1><p><?=$kind==='opportunity'?(isset($countryPage)?'Browse scholarships, fellowships, research grants and training for applicants from '.e($countryPage['name']).'.':'Browse scholarships, fellowships, research grants, training and competitions open to applicants from African countries.'):'Sponsored features explain products and services, with the paying client clearly identified and an approved enquiry or purchase link.'?></p></div><?php if($kind!=='opportunity'):?><div><img class="desk-monogram" src="<?=asset('images/wn-approved-monogram.svg')?>" alt="Waithaka Ndegwa monogram"></div><?php endif;?></header>
<?php if($kind==='sponsored'):?><nav class="desk-tabs" aria-label="Partner story actions"><a href="<?=url('/partner-stories')?>" aria-current="page">Partner stories</a><a href="<?=url('/promote')?>">Promote your business</a></nav><?php endif;?>
<?php if($kind==='opportunity'):?>
<p class="desk-note opportunity-directory-note">For individual applicants. Organisation-only grants are excluded. Check eligibility and dates with the provider before applying.</p>
<?php $readerPath='';include __DIR__.'/../partials_reader_tools.php';?>
<div class="catalogue-layout opportunity-catalogue-layout">
<aside class="catalogue-sidebar" aria-label="Browse opportunities">
<details class="catalogue-category-panel" open><summary>Browse opportunity categories</summary>
<?php
$groupPath=isset($countryPage)?'/opportunities/country/'.$countryPage['slug']:'/opportunities';
$groupQuery=array_intersect_key($filters,array_flip(isset($countryPage)?['q','sector','status']:['q','country','sector','status','browse']));
$groupQuery=array_filter($groupQuery,static fn($v)=>$v!=='');
$groupLink=static function(string $type)use($groupPath,$groupQuery):string{$query=$groupQuery;if($type!=='')$query['type']=$type;return url($groupPath.($query?'?'.http_build_query($query):''));};
?>
<nav class="catalogue-category-links" aria-label="Opportunity categories"><a href="<?=e($groupLink(''))?>" <?=($filters['type']??'')===''?'aria-current="page"':''?>>All categories</a><?php foreach(opportunity_public_categories()as$key=>$label):?><a href="<?=e($groupLink($key))?>" <?=($filters['type']??'')===$key?'aria-current="page"':''?>><?=e($label)?></a><?php endforeach;?></nav>
<nav class="catalogue-category-links catalogue-secondary-links" aria-label="Employment and official referrals"><h2>Employment and official referrals</h2><a href="<?=e(url('/opportunities/jobs'))?>">Jobs &amp; volunteering</a><a href="https://www.ubunifuinstitute.com/">Visit Ubunifu Institute</a><a href="https://www.goblisfoundation.org/join-jikimu/">Jikimu supported learning</a></nav>
<nav class="catalogue-category-links catalogue-secondary-links" aria-label="Opportunity discovery"><h2>Browse &amp; submit</h2><a href="<?=url('/opportunities/countries')?>">Browse African countries</a><?php if(!isset($countryPage)):?><a href="<?=url('/opportunities?browse=all')?>">All current opportunities</a><a href="<?=url('/opportunities?status=upcoming')?>">Upcoming calls</a><a href="<?=url('/opportunities/country/kenya')?>">For Kenyan applicants</a><?php endif;?><a href="<?=url('/opportunities/suggest')?>">Submit an opportunity</a><a href="<?=url('/opportunities/submit')?>">Submit an employment role</a></nav>
</details></aside><div class="catalogue-results">
<?php if(isset($countryPage)):?><p class="desk-note opportunity-directory-note">These listings include direct or broader eligibility for <?=e($countryPage['name'])?>. Confirm nationality, residence and any other requirements with the organiser. <a href="<?=url('/opportunities')?>">All African opportunities</a>.</p><?php endif;?>
<?php endif;?>
<?php
$filterResetPath=$kind==='sponsored'?'/partner-stories':(isset($countryPage)?'/opportunities/country/'.$countryPage['slug']:'/opportunities');
$filterResetUrl=url($filterResetPath.(($filters['browse']??'')==='all'&&!isset($countryPage)?'?browse=all':''));
$filterLabels=['q'=>'Search','type'=>'Category','country'=>'Eligible country','sector'=>'Sector','status'=>'Status'];
// The country path is fixed. Reset only refinements the reader can clear.
if(isset($countryPage))unset($filterLabels['country']);
$activeFilterLabels=[];
foreach($filterLabels as$key=>$label)if(is_string($filters[$key]??null)&&$filters[$key]!==''){
 $value=$filters[$key];
 if($key==='type')$value=$value==='jobs'?'Jobs & volunteering':opportunity_public_category_label($value);
 if($key==='status')$value=['upcoming'=>'Upcoming','soon'=>'Closing within 7 days','rolling'=>'Rolling','all'=>'All statuses','closed'=>'Recently closed','archived'=>'Archived'][$value]??$value;
 $activeFilterLabels[]=$label.': '.$value;
}
// Employment roles have a separate search and no directory eligibility filters.
// Do not show the unfiltered list as matching a country, sector, term or status.
$showJobs = $kind==='opportunity' && !empty($jobs) && !isset($countryPage)
    && in_array($filters['type']??'', ['', 'jobs'], true)
    && array_diff_key($groupQuery, ['browse'=>true])===[];
?>
<div class="public-filter-context" data-public-filter-context><h2><?=$kind==='sponsored'?'Find partner stories':'Search and filter opportunities'?></h2><p><?=isset($countryPage)?'Browsing opportunities for '.e($countryPage['name']).'. ':''?><?=$activeFilterLabels?'Filters applied: '.e(implode(' · ',$activeFilterLabels)):'No additional filters applied.'?></p><?php if($activeFilterLabels):?><a class="text-link" data-filter-reset href="<?=e($filterResetUrl)?>">Clear filters and start again →</a><?php endif;?></div>
<form method="get" class="desk-filter <?=$kind==='sponsored'?'desk-filter-sponsored':'desk-filter-opportunities'?>"><?php if(($filters['browse']??'')==='all'):?><input type="hidden" name="browse" value="all"><?php endif;?><label><span>Search</span><input name="q" value="<?=e($filters['q'])?>" placeholder="Search by title or provider"></label>
<?php if($kind==='opportunity'):?><input type="hidden" name="type" value="<?=e($filters['type'])?>"><?php if(!isset($countryPage)):?><label><span>Eligible country</span><input name="country" value="<?=e($filters['country'])?>" placeholder="For example, Kenya"></label><?php endif;?><label><span>Sector</span><input name="sector" value="<?=e($filters['sector'])?>" placeholder="For example, agriculture"></label><?php endif;?>
<label><span>Status</span><select name="status"><?php foreach(($kind==='sponsored'?[''=>'Current features','all'=>'All features','closed'=>'No longer active']:[''=>'Current / check availability','upcoming'=>'Upcoming / not yet open','soon'=>'Closing within 7 days','rolling'=>'Rolling applications','all'=>'Current, upcoming and recently closed','closed'=>'Recently closed','archived'=>'Archived (90+ days)'])as$key=>$label):?><option value="<?=e($key)?>" <?=$filters['status']===$key?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label><button class="desk-button primary" type="submit"><?=$kind==='sponsored'?'Find partner stories':'Find opportunities'?></button></form>
<?php if($kind==='opportunity'&&$items):?><div class="opportunity-selected-heading"><h2><?=!empty($landing)?'Current opportunities':'Opportunities'?></h2><p>Showing <?=(($pageNumber-1)*$pageSize)+1?>–<?=min($total,$pageNumber*$pageSize)?> of <?=$total?> listings</p></div><?php endif;?>
<?php if(!$items&&!$showJobs):?><div class="desk-empty"><h2><?=$kind==='sponsored'?'No partner stories match this view.':'No published opportunities match this view.'?></h2><p><?=$kind==='sponsored'?'Try another filter, or check back as reviewed sponsored features are published.':'Try a different filter or browse another country.'?><?php if($kind==='opportunity'):?> <a href="<?=e(url('/opportunities/jobs'))?>">Search jobs and volunteering separately.</a><?php endif;?></p><?php if($activeFilterLabels):?><a class="desk-button" href="<?=e($filterResetUrl)?>">Clear filters</a><?php elseif($kind==='opportunity'):?><a class="desk-button" href="<?=e(url('/opportunities/countries'))?>">Browse by country</a><?php endif;?></div><?php endif;?>
<div class="desk-list<?=$kind==='opportunity'?' opportunity-directory-list':''?>"><?php foreach($items as$r):$f=$r['public']['fields'];$publicRecord=ol_public_record($r);$closed=desk_closed($publicRecord);$cardArt=eb_record_image($r);?>
<?php if($kind==='opportunity'):$dates=ol_display_dates($publicRecord);?>
<article class="desk-card desk-feature-card opportunity-compact-card<?=$cardArt?' has-thumbnail':''?>">
<?php if($cardArt):?><div class="opportunity-card-thumb" style="display:block;width:100%;max-width:112px;min-width:0;overflow:hidden"><img class="editorial-card-art" style="display:block;width:100%;max-width:100%;height:auto;aspect-ratio:1200/630;object-fit:cover" <?=eb_image_attrs($cardArt,'(max-width: 420px) 80px, 112px')?> alt="<?=e($cardArt['alt'])?>" loading="lazy" decoding="async"></div><?php endif;?>
<div class="opportunity-card-copy"><div class="desk-row"><span class="desk-tag"><?=e($f['sponsored']?'Sponsored feature':opportunity_public_category_label($f['type']??null))?></span><span class="opportunity-card-status"><?=e(ol_status($publicRecord))?></span></div>
<h2><a href="<?=e(url(desk_path($r)))?>"><?=e($f['title'])?></a></h2>
<p class="desk-note opportunity-card-provider"><?=e($f['organisation'])?></p>
<dl class="opportunity-card-dates"><div><dt>Opening date</dt><dd><?=e($dates['opening'])?></dd></div><div><dt>Closing date</dt><dd><?=e($dates['closing'])?></dd></div></dl>
<a class="desk-text-link" href="<?=e(url(desk_path($r)))?>">Read details →</a></div>
</article>
<?php else:?><article class="desk-card desk-feature-card"><?php if($cardArt):?><img class="editorial-card-art" <?=eb_image_attrs($cardArt,'(max-width: 700px) 100vw, 50vw')?> alt="<?=e($cardArt['alt'])?>" loading="lazy" decoding="async"><?php endif;?><div><div class="desk-row"><span class="desk-tag"><?=e($f['sponsored']?'Sponsored feature':(desk_types()[$f['type']]??'Opportunity'))?></span><span><?=e($kind==='opportunity'?ol_status(ol_public_record($r)):($closed?'Closed':'Open'))?></span></div><h2><a href="<?=e(url(desk_path($r)))?>"><?=e($f['title'])?></a></h2><p><?=e($f['summary'])?></p><p class="desk-note"><?=e($f['organisation'])?><?=!empty($f['countries'])?' · '.e($f['countries']):''?></p><?php if($kind==='opportunity'):?><p class="desk-deadline"><?php if(!empty($f['deadline_label'])):?><?=e($f['deadline_label'])?><?php elseif($f['deadline']):?>Closes <?=e((new DateTimeImmutable('@'.$f['deadline']))->setTimezone(new DateTimeZone($f['timezone']))->format('j M Y, H:i T'))?><?php elseif(!empty($f['deadline_date'])):?><?=e($f['deadline_date'])?>; exact cutoff not specified<?php else:?><?=$f['deadline_mode']==='rolling'?'Rolling applications':'Deadline not specified'?><?php endif;?></p><?php endif;?><a class="desk-text-link" href="<?=e(url(desk_path($r)))?>">Read the details →</a></div></article>
<?php endif;?>
<?php endforeach;?></div>
<?php if($total>$pageSize):$directoryPages=(int)ceil($total/$pageSize);$directoryQuery=array_filter($filters,static fn($v)=>$v!=='');if(isset($countryPage))unset($directoryQuery['country']);$directoryPath=isset($countryPage)?'/opportunities/country/'.$countryPage['slug']:($kind==='opportunity'?'/opportunities':'/partner-stories');$directoryLink=static fn(int $n):string=>url(archive_page_path($directoryPath,$n,$directoryQuery));?>
<nav class="desk-pagination" aria-label="Pages"><span>Page <?=$pageNumber?> of <?=$directoryPages?></span><?php if($pageNumber>1):?><a rel="prev" href="<?=e($directoryLink($pageNumber-1))?>">← Previous</a><?php endif;?><?php if($pageNumber<$directoryPages):?><a rel="next" href="<?=e($directoryLink($pageNumber+1))?>">Next →</a><?php endif;?></nav><?php endif;?>
<?php if($showJobs):?><section class="desk-card"><h2>Jobs and volunteering</h2><p>These roles have a separate search for job titles, organisations and locations.</p><div class="desk-list"><?php foreach(array_slice($jobs,0,18)as$j):?><article><h3><a href="<?=url('/opportunities/'.$j['id'])?>"><?=e($j['title'])?></a></h3><p><?=e($j['organisation'])?></p></article><?php endforeach;?></div><a href="<?=url('/opportunities/jobs')?>">Browse every approved role →</a> · <a href="<?=url('/opportunities/submit')?>">Submit an employment opportunity →</a></section><?php endif;?>
<?php if($kind==='opportunity'):?></div></div><?php endif;?>


</section>
