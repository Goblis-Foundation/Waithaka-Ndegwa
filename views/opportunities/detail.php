<link rel="stylesheet" href="<?=asset('css/opportunities.css')?>"><section class="section"><div class="container opp-shell"><a href="<?=url('/opportunities')?>">← All opportunities</a><?php include __DIR__.'/listing.php';
if(empty($preview)){
    require_once __DIR__.'/../../app/reader_tools.php';
    $readerPath='/opportunities/'.$item['id'];$readerTitle=$item['title'];$readerDeadline=reader_job_deadline($item);
    include __DIR__.'/../partials_reader_tools.php';
}?></div></section>
<?php if(!$preview&&($jobSchema=opportunity_schema($item))):?><script type="application/ld+json"><?=json_encode($jobSchema,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?></script><?php endif;?>
