<?php
require_once __DIR__.'/../../app/editorial_banners.php';
$f=$record['fields'];$sponsored=!empty($f['sponsored']);$closed=desk_closed($record);$destination=$record['kind']==='opportunity'?$f['apply_url']:$f['purchase_url'];
require_once __DIR__.'/../../app/opportunity_round_notes.php';
$roundNote=opportunity_round_note($record,$closed,$preview);
if($roundNote){
    $post['standfirst']=$roundNote['summary'];
    foreach($schema??[] as $i=>$item)if(($item['@type']??'')==='Article')$schema[$i]['description']=$roundNote['summary'];
}
$curated=in_array($record['curated_release']??'',['africa-opportunities-20261104','rolling-opportunities-20261105'],true);
$showSupport=$record['kind']==='opportunity'&&!$sponsored&&!$preview;
$body=sanitize_html((string)$post['content_html']);
if(!$preview)$body=ol_public_body($body,$record);
$lifecycleStatus=ol_status($record);$lifecycleSeed=ol_seed($record);$upcoming=ol_upcoming($record);
if($sponsored){$dom=new DOMDocument();$old=libxml_use_internal_errors(true);try{$dom->loadHTML('<?xml encoding="UTF-8"><div id="desk-body">'.$body.'</div>',LIBXML_HTML_NOIMPLIED|LIBXML_HTML_NODEFDTD|LIBXML_NONET);foreach($dom->getElementsByTagName('a')as$a)$a->setAttribute('rel','sponsored noopener noreferrer');$node=$dom->getElementById('desk-body');$body='';if($node)foreach($node->childNodes as$child)$body.=$dom->saveHTML($child);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}}
$banner=eb_record_image($record,$post,$preview);
$seo=array_merge($seo??[],['type'=>'article','description'=>($sponsored?'Sponsored feature. ':'').($post['standfirst']?:excerpt($body,220))]);
if($banner){$seo['image']=$banner['url'];$seo['image_alt']=$banner['alt'];foreach($schema??[]as$i=>$item)if(($item['@type']??'')==='Article')$schema[$i]['image']=$banner['url'];}
elseif($record['kind']==='opportunity'&&!$sponsored){$seo['image']=wn_social_default_url();$seo['image_alt']='Waithaka Ndegwa';foreach($schema??[]as$i=>$item)if(($item['@type']??'')==='Article')unset($schema[$i]['image']);}
elseif(($record['kind']!=='opportunity'||$sponsored)&&!empty($post['featured_image'])){$seo['image']=featured_image_url($post['featured_image']);$seo['image_alt']=$post['featured_image_alt']?:$post['title'];}
?>
<link rel="stylesheet" href="<?=e(asset('css/publishing-desk.css'))?>">
<link rel="stylesheet" href="<?=e(asset('css/editorial-banners.css'))?>">
<?php if($curated):?><link rel="stylesheet" href="<?=e(asset('css/curated-opportunities.css'))?>"><?php endif;?>
<?php if($showSupport):?><link rel="stylesheet" href="<?=e(asset('css/opportunity-quality.css'))?>"><?php endif;?>
<article class="desk desk-public desk-article<?=$curated?' curated-opportunity':''?>"<?=$record['kind']==='opportunity'&&!$sponsored&&!$banner?' data-photo-review-required':''?>>
<?php if($preview):?><p class="desk-alert">Private preview. This draft is not a publication approval.</p><?php endif;?>
<header><p class="desk-kicker"><?=e($sponsored?'Sponsored feature — paid promotional content for '.$f['sponsor_name']:opportunity_public_category_label($f['type']??null))?></p><h1><?=e($post['title'])?></h1><p class="desk-standfirst"><?=e($post['standfirst'])?></p><?php if($curated&&!empty($f['support_label'])):?><p class="curated-support"><?=e($f['support_label'])?></p><?php endif;?><p class="desk-note">Waithaka Ndegwa<?=!empty($record['published_at'])?' · '.e(date('j M Y',$record['published_at'])):''?></p></header>
<?php if($closed):?><aside class="desk-alert" data-opportunity-status="<?=ol_archived($record)?'archived':'closed'?>"><strong><?=ol_archived($record)?'Archived opportunity.':'This opportunity or offer is closed.'?></strong> <?=in_array(ol_boundary($record)['precision'],['date','reported_date'],true)&&(ol_boundary($record)['at']??PHP_INT_MAX)<=time()?'The published closing date has passed; the organiser did not supply a verified exact cutoff. ':''?>This page is retained for reference. Check the official provider for any later round.</aside><?php elseif($upcoming):?><aside class="desk-alert" data-opportunity-status="upcoming"><strong>Applications are not yet open.</strong> Opens <?=e(ol_next_window_opening($record)??ol_display_dates($record)['opening'])?>. Check the official source to prepare.</aside><?php elseif($record['kind']==='opportunity'):?><p class="desk-note" data-opportunity-status="current"><?=e($lifecycleStatus)?></p><?php endif;?>
<?php if($roundNote):?>
<aside class="desk-card" aria-label="Intake dates checked on 16 December 2026">
  <h2>Intake dates checked on 16 December 2026</h2>
  <p><?=e($roundNote['detail'])?></p>
  <div class="desk-actions">
    <?php foreach($roundNote['sources'] as $label=>$source):?>
      <a href="<?=e($source)?>" target="_blank" rel="noopener noreferrer"><?=e($label)?> ↗</a>
    <?php endforeach;?>
  </div>
</aside>
<?php endif;?>
<?php if(!$preview&&!empty($lifecycleSeed['revisions'])):$revision=end($lifecycleSeed['revisions']);?><aside class="desk-alert"><strong>Deadline revised:</strong> <?=e($revision['deadline'])?>. Confirmed <?=e(date('j M Y',$revision['at']))?>. <a href="<?=e($revision['source'])?>" target="_blank" rel="noopener noreferrer">Official update</a><p><?=e($revision['note'])?></p></aside><?php endif;?>
<?php if($curated&&!empty($f['review_notice'])):?><aside class="curated-notice"><strong>Confirm before applying.</strong> <?=e($f['review_notice'])?></aside><?php endif;?>
<?php if($banner):?><figure class="editorial-banner"<?=!empty($banner['illustration'])?' data-editorial-banner':''?>><img <?=eb_image_attrs($banner,'(max-width: 900px) 100vw, 900px')?> alt="<?=e($banner['alt'])?>" fetchpriority="high" decoding="async"><?php if(!empty($banner['caption'])):?><figcaption><?=e($banner['caption'])?></figcaption><?php endif;?></figure><?php elseif($record['kind']!=='opportunity'||$sponsored):?><?php if(!empty($post['featured_image'])):?><figure><img <?=responsive_image_attrs(featured_image_url($post['featured_image']),'(max-width: 900px) 100vw, 900px')?> alt="<?=e($post['featured_image_alt']?:$post['title'])?>"></figure><?php endif;?><?php endif;?>
<?php if($record['kind']==='opportunity'):?><dl class="desk-facts"><div><dt>Provider</dt><dd><?=e($f['organisation'])?></dd></div><div><dt>Eligibility</dt><dd><?=e($f['countries']?:'Not specified')?></dd></div><div><dt>Funding / support</dt><dd><?php if(!empty($f['support_label'])):?><?=e($f['support_label'])?><?php else:?><?php if(isset($f['amount_min'])):?><?=e($f['currency'].' '.desk_decimal($f['amount_min']).(isset($f['amount_max'])?' – '.desk_decimal($f['amount_max']):''))?><?php else:?>Funding amount not specified<?php endif;?><?=!empty($f['instrument'])?' · '.e($f['instrument']):''?><?php endif;?></dd></div><?php $dates=ol_display_dates($record);?><div><dt>Opening date</dt><dd><?=e($dates['opening'])?></dd></div><div><dt>Closing date</dt><dd><?=e($roundNote['closing']??$dates['closing'])?></dd></div><?php if(!empty($f['event_start'])):?><div><dt>Event starts</dt><dd><?=e((new DateTimeImmutable('@'.$f['event_start']))->setTimezone(new DateTimeZone($f['timezone']))->format('j M Y, H:i T'))?></dd></div><?php endif;?></dl><?php endif;?>
<?php if($showSupport): require_once __DIR__.'/../../app/reader_tools.php';
  $readerPath=desk_path($record);$readerTitle=$post['title'];$readerDeadline=reader_opportunity_deadline($record);
  include __DIR__.'/../partials_reader_tools.php';endif;?>
<?php if($roundNote):?><h2>Original guide from November 2026</h2><p class="desk-note">The application dates and availability in this guide reflect the original publication. Use the updated dates above.</p><?php endif;?>
<div class="article-body desk-prose"><?=$body?></div>
<footer class="desk-card desk-cta<?=$showSupport?' desk-cta-with-support':''?>"><h2><?=$record['kind']==='opportunity'?'Check the details with the official provider.':'Speak directly with the provider.'?></h2><p><?=$record['kind']==='opportunity'?'The provider determines eligibility, selection and any changes to this opportunity. Publishing a listing is not a funding or admission guarantee.':'The named client is responsible for its offering, customer orders and fulfilment. This is a paid feature, not an independent product endorsement.'?></p>
<?php if(!$closed&&!$upcoming&&$destination):?><a class="desk-button primary" href="<?=e($destination)?>" target="_blank" rel="<?=$sponsored?'sponsored ':''?>noopener noreferrer"><?=e($f['cta_label']?:($record['kind']==='opportunity'?'Apply / register with the official provider':'Enquire with the provider'))?> ↗</a><?php endif;?>
<?php if($f['source_url']):?><p><a href="<?=e($f['source_url'])?>" target="_blank" rel="<?=$sponsored?'sponsored ':''?>noopener noreferrer">Official source ↗</a><?=!empty($f['verified_on'])?' · Source checked '.e($f['verified_on']):''?></p><?php endif;?><p class="desk-note">www.waithakandegwa.com · @iwaithakaw</p></footer>
<?php if($showSupport)require __DIR__.'/partials_opportunity_support.php';?>
<div class="desk-actions"><?php if(!$preview&&$record['kind']==='opportunity'&&!empty($nextOpportunity)):?><a class="desk-button" rel="next" href="<?=e(url(desk_path($nextOpportunity)))?>">Next opportunity → <?=e($nextOpportunity['public']['fields']['title'])?></a><?php else:?><a href="<?=url('/opportunities')?>">Opportunities</a><?php endif;?><a href="<?=url('/partner-stories')?>">Partner stories</a><a href="https://www.linkedin.com/sharing/share-offsite/?url=<?=rawurlencode(url(desk_path($record)))?>" rel="noopener noreferrer" target="_blank">Share on LinkedIn</a></div>
</article>
