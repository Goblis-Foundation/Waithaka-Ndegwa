<?php if($coverageRows):?>
<section class="program-card" aria-label="Selected calendar coverage">
<h3>Selected calendar coverage</h3>
<p class="muted">Saved busy periods for this date, shown separately from your activity list. These observations are not live availability guarantees or additional appointments.</p>
<?php foreach($coverageRows as$coverage):?>
<div class="program-meta"><strong><?=e($coverage['name'])?></strong> · <?=e(['observed'=>'Current selected observation','disabled'=>'Automatic observation not enabled','review'=>'Coverage needs review','outside'=>'Outside the automatic planning window'][$coverage['state']]??'Coverage unknown')?> · <a href="<?=url($coverage['href'])?>">Review source</a></div>
<?php if($coverage['state']==='observed'):?>
<?php if(!$coverage['blocks']):?><p class="muted">No busy periods observed; confirm availability with the original calendars.</p><?php else:?>
<p><?=intval($coverage['total'])?> observed busy <?=($coverage['total']===1?'period':'periods')?>:
<?php foreach($coverage['blocks']as$i=>[$from,$to]):?><?=$i?', ':''?><?=e((new DateTimeImmutable('@'.$from))->setTimezone($coverageZone)->format('H:i'))?>–<?=e((new DateTimeImmutable('@'.$to))->setTimezone($coverageZone)->format('j M H:i'))?><?php endforeach;?><?=($coverage['total']>count($coverage['blocks'])?' · Review source for additional periods':'')?></p>
<?php endif;?><?php elseif($coverage['state']==='review'):?><p class="program-warning">Selected coverage is stale, incomplete or unavailable. Do not treat it as an empty calendar.</p><?php endif;?>
<?php endforeach;?>
</section>
<?php endif;?>
