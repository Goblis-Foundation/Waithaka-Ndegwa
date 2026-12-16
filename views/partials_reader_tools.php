<?php
// Public titles and canonical local paths only. Never render a private preview into a save control.
require_once __DIR__.'/../app/reader_tools.php';
if(!empty($privatePage)||!empty($preview))return;
$readerPath=$readerPath??'';
$readerArticle=str_starts_with($readerPath,'/my-thoughts/');
?>
<div class="reader-tools" data-reader-tools>
<?php if($readerPath!==''):?>
  <div class="reader-actions">
    <button type="button" data-reader-save="<?=e($readerPath)?>" data-reader-title="<?=e($readerTitle)?>" hidden>Save on this device</button>
    <?php if(!empty($readerDeadline)):?>
    <a href="<?=e(url($readerPath.'?download=deadline'))?>" download="opportunity-deadline.ics">Download deadline (.ics)</a>
    <?php endif;?>
    <?php if($readerArticle):?><a href="<?=e(reader_feedback_url($readerPath,'reader_question'))?>">Respond to this article</a><?php endif;?>
    <a href="<?=e(reader_feedback_url($readerPath))?>"><?=preg_match('~^/opportunities/[a-f0-9]{32}$~D',$readerPath)?'Report a concern':'Suggest a correction'?></a>
  </div>
  <?php if(!empty($readerDeadline)):?><p class="reader-hint"><?=isset($readerDeadline['date'])?'Calendar date only. Confirm the closing time with the provider. ':''?>This calendar file won’t update if the deadline changes.</p><?php endif;?>
<?php endif;?>
  <details id="saved-reading" data-reader-list hidden
    <?php if(isset($readerStatuses)):?>data-reader-directory="<?=e(json_encode($readerStatuses,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE))?>"<?php endif;?>>
    <summary>Saved on this device (<span data-reader-count>0</span>)</summary>
    <p class="reader-hint">Anyone using this browser can see these links.
      <?php if(isset($readerStatuses)):?>Dates reflect the directory when loaded. Confirm details with the provider before applying.
      <?php else:?><a href="<?=e(url('/opportunities'))?>#saved-reading">Review saved deadlines</a><?php endif;?>
    </p>
    <ul></ul>
  </details>
  <span role="status" data-reader-status></span>
</div>
<script src="<?=e(asset('js/reader-tools.js'))?>" defer></script>
