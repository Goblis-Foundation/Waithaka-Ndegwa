<?php
require_once __DIR__.'/../app/article_banner_policy.php';
$deskContext=function_exists('desk_post_record')?desk_post_record((int)($p['id']??0)):null;
$deskPaid=!empty($deskContext['public']['fields']['sponsored']);
$readingList=!empty($thoughtListPresentation);
$cardUrl=$deskContext?url(desk_path($deskContext)):url('/my-thoughts/'.$p['slug']);
$cardImage=$deskContext?(eb_record_image($deskContext,$p)??['url'=>'','alt'=>'','caption'=>'']):abp_post_image($p);
?>
<article class="post-card<?=$readingList?' post-card-reading'.(!empty($cardImage['url'])?' has-photo':''):''?>" data-reveal data-thought-item data-title="<?=e(mb_strtolower($p['title'].' '.$p['standfirst'].' '.$p['category_name'].' '.excerpt($p['content_html'],220)))?>" data-published="<?=e((string)strtotime($p['published_at']))?>">
  <?php if(!$readingList&&!empty($cardImage['url'])):?><div class="post-card-media" data-article-card-banner><img <?=abp_image_attrs($cardImage,'(max-width: 650px) 100vw, (max-width: 1050px) 50vw, 380px')?> alt="<?=e($cardImage['alt'])?>"<?=!empty($cardImage['illustration'])?' data-editorial-illustration':''?> loading="lazy" decoding="async"></div><?php endif;?>
  <?php if($readingList&&!empty($cardImage['url'])):?><figure class="post-card-visual"><div class="post-card-media" data-article-card-banner><img <?=abp_image_attrs($cardImage,'(max-width: 620px) 100vw, (max-width: 820px) 50vw, 40vw')?> alt="<?=e($cardImage['alt'])?>" loading="lazy" decoding="async"></div><?php if(!empty($cardImage['real_photo'])):?><figcaption><?=ep_credit($cardImage)?></figcaption><?php endif;?></figure><?php endif;?>
  <div class="post-card-body"><?php if(!$readingList):?><?=ep_credit($cardImage)?><?php endif;?><div class="meta-line"><?php if($deskPaid):?><strong>Sponsored feature</strong><?php endif;?><?php if($p['category_name']):?><a href="<?=url('/topic/'.$p['category_slug'])?>"><?=e($p['category_name'])?></a><?php endif;?><span><?=reading_time($p['content_html'])?> min read</span></div><h3><a href="<?=e($cardUrl)?>"><?=e($p['title'])?></a></h3><p><?=e($p['standfirst']?:excerpt($p['content_html'],155))?></p><div class="post-card-footer"><time datetime="<?=e(date('c',strtotime($p['published_at'])))?>"><?=e(format_date($p['published_at']))?></time><span aria-hidden="true">Read →</span></div></div>
</article>
