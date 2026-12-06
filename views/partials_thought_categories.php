<?php
// Topic selection inside a group preserves its server-side search. Other groups
// remain independent discovery destinations rather than silently combined filters.
$sidebarGroup=$group??null;$sidebarFilters=$filters??[];
$sidebarTopic=$sidebarGroup!==null?($filters['topic']??''):($activeCategory['slug']??'');
$sidebarTopicLink=static function(string $slug)use($sidebarGroup,$sidebarFilters):string{
    if($sidebarGroup===null)return url($slug===''?'/my-thoughts':'/topic/'.$slug);
    $query=[];if(($sidebarFilters['q']??'')!=='')$query['q']=$sidebarFilters['q'];if($slug!=='')$query['topic']=$slug;
    return url(article_groups()[$sidebarGroup]['path'].($query?'?'.http_build_query($query):''));
};
?>
<aside class="catalogue-sidebar" aria-label="Browse My Thoughts">
<details class="catalogue-category-panel" open><summary>Categories</summary>
<nav class="catalogue-category-links" aria-label="Article categories"><a href="<?=e($sidebarTopicLink(''))?>" <?=$sidebarTopic===''?'aria-current="page"':''?>><?=$sidebarGroup===null?'All thoughts':'All topics in this group'?></a><?php foreach($categories as$c):?><a href="<?=e($sidebarTopicLink((string)$c['slug']))?>" <?=$sidebarTopic===$c['slug']?'aria-current="page"':''?>><?=e($c['name'])?></a><?php endforeach;?></nav>
<nav class="catalogue-category-links catalogue-secondary-links" aria-label="Article groups"><h3>Reading paths</h3><?php if($sidebarGroup!==null):?><a href="<?=url('/my-thoughts')?>">All My Thoughts</a><?php endif;?><?php foreach(article_groups()as$sideKey=>$sideDefinition):?><a href="<?=e(url($sideDefinition['path']))?>" <?=$sidebarGroup===$sideKey?'aria-current="page"':''?>><?=e($sideDefinition['label'])?></a><?php endforeach;?></nav>
</details></aside>
