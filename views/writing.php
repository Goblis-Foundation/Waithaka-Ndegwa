<?php require_once __DIR__.'/../app/article_banner_policy.php'; ?>
<?php
$thoughts=array_values($posts??[]);$archiveThoughts=$thoughts;$thoughtListPresentation=true;$totalThoughts=$pagination['total']??count($thoughts);$archivePage=$pagination['page']??1;$pageTitle=$heading??'My Thoughts';$pageIntro=$intro??'Personal reflections on building enterprises, learning from failure, and the people and places that widen my perspective. Explore social entrepreneurship, agribusiness, infrastructure, innovation, travel and culture.';
?>
<section class="archive-hero archive-hero-refined">
  <div class="container archive-hero-grid refined catalogue-archive-intro">
    <div data-reveal><span class="eyebrow"><?=e($headingEyebrow??'My Thoughts')?></span><h1><?=e($pageTitle)?></h1><p><?=e($pageIntro)?></p><div class="archive-stats"><span><strong><?=$totalThoughts?></strong> published</span><span><strong>Long-form</strong> by design</span><span><strong>Personal views</strong> open to evidence</span></div></div>

  </div>
</section>

<section class="section archive-list-section surface"><div class="container catalogue-layout thought-catalogue-layout">
<?php include __DIR__.'/partials_thought_categories.php'; ?>
<div class="catalogue-results">
<div class="archive-tools archive-catalogue-tools"><div class="archive-tools-inner refined" data-reveal><label class="archive-filter"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"></circle><path d="m16 16 4 4"></path></svg><input type="search" placeholder="Filter what you can see on this page" data-thought-filter autocomplete="off"><kbd>/</kbd></label><select data-thought-sort aria-label="Sort My Thoughts"><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="title">Title A–Z</option></select><a href="<?=url('/search')?>">Search words, tags & topics →</a></div></div>
<?php if($thoughts):?><div class="archive-label archive-label-rich" data-reveal><div><span class="eyebrow"><?=empty($activeCategory)?'Latest thoughts':'Topic archive'?></span><h2><?=empty($activeCategory)?'Explore the articles':e($pageTitle)?></h2></div><small data-thought-count><?=count($thoughts)?> <?=(count($thoughts)===1?'thought':'thoughts')?> on this page</small></div>
<div class="post-grid thought-reading-list" data-thought-list><?php foreach($archiveThoughts as $p) include __DIR__.'/partials_post_card.php';?></div>
<div class="empty-state compact" data-thought-empty hidden><h2>No thoughts matched that phrase.</h2><p>Try a broader term or use full archive search for tags and article text.</p><a class="button button-secondary" href="<?=url('/search')?>">Open full search</a></div><?php include __DIR__.'/partials_archive_pagination.php';?>
<?php else:?><div class="empty-state"><h2>No published thoughts in this section yet.</h2><p>The first long-form post will appear once it is published.</p></div><?php endif;?>
</div></div></section>

<section class="section thought-workflow"><div class="container"><div class="section-heading narrow-heading" data-reveal><div><span class="eyebrow">From experience to a published view</span><h2>The point is not to react faster. It is to understand better.</h2></div><p>A thought can begin anywhere. The discipline is in what happens before it becomes a conclusion.</p></div><ol class="thought-path" aria-label="How a thought develops"><li data-reveal><span>01</span><div><strong>Experience</strong><h3>Notice what does not quite add up.</h3><p>A project, journey, conversation, success or contradiction creates the first question.</p></div></li><li data-reveal><span>02</span><div><strong>Context</strong><h3>Follow the system around it.</h3><p>Look at people, history, incentives, markets, institutions, land and infrastructure — not only the visible event.</p></div></li><li data-reveal><span>03</span><div><strong>Evidence</strong><h3>Pressure-test the first answer.</h3><p>Compare what experience suggests with data, trade-offs and credible competing explanations.</p></div></li><li data-reveal><span>04</span><div><strong>View</strong><h3>Publish clearly, then remain revisable.</h3><p>State the conclusion I can defend now and leave the door open for stronger evidence later.</p></div></li></ol></div></section>
