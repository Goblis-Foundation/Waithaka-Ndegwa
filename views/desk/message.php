<link rel="stylesheet" href="<?=e(asset('css/publishing-desk.css'))?>">
<section class="desk desk-public">
  <div class="desk-empty">
    <h1><?=e($heading)?></h1>
    <p><?=e($message)?></p>
    <?php if(in_array($directory??null,['opportunities','partner-stories'],true)):?>
    <div class="desk-actions">
      <?php if(($directory??'')==='opportunities'):?>
        <a class="desk-button primary" href="<?=e(url('/opportunities'))?>">Browse current opportunities</a>
        <a class="desk-button" href="<?=e(url('/opportunities/countries'))?>">Browse by country</a>
      <?php elseif(($directory??'')==='partner-stories'):?>
        <a class="desk-button primary" href="<?=e(url('/partner-stories'))?>">Browse partner stories</a>
      <?php endif;?>
      <a class="desk-button" href="<?=e(url('/contact'))?>">Contact the editor</a>
    </div>
    <?php else:?>
    <a class="desk-button" href="<?=url('/contact')?>">Contact the editor</a>
    <?php endif;?>
  </div>
</section>
