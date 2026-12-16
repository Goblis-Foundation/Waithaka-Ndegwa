<?php
require_once __DIR__.'/../app/professional_profile.php';
// The focus areas and editorial categories differ. Search the published writing
// across topics rather than assuming that each card has a matching topic slug.
$focusQueries = [
    'social-entrepreneurship' => 'social enterprise',
    'agribusiness' => 'agribusiness',
    'infrastructure' => 'infrastructure',
    'innovation' => 'innovation',
    'sustainability' => 'energy',
    'travel' => 'travel',
];
?>
<section class="section surface professional-focus" id="focus-areas" aria-labelledby="focus-areas-title">
  <div class="container">
    <div class="section-heading">
      <div><span class="eyebrow">My work and passions</span><h2 id="focus-areas-title">Areas of focus</h2></div>
      <p>How do farmers reach new markets? What makes an enterprise last? These are some of the questions I explore in my work and writing.</p>
    </div>
    <div class="experience-grid">
      <?php foreach(professional_focus_areas() as $focusKey=>$area):
        $query = http_build_query(['q'=>$focusQueries[$focusKey]??$area['label'], 'type'=>'post'], '', '&', PHP_QUERY_RFC3986);
      ?>
        <article class="experience-card">
          <h3><?=e($area['label'])?></h3>
          <p><?=e($area['description'])?></p>
          <a class="text-link" href="<?=e(url('/search?'.$query))?>" aria-label="<?=e('Find articles on '.$area['label'])?>">Find articles <span aria-hidden="true">→</span></a>
        </article>
      <?php endforeach;?>
    </div>
    <p><a class="text-link" href="<?=url('/my-thoughts')?>">Browse My Thoughts →</a></p>
  </div>
</section>
