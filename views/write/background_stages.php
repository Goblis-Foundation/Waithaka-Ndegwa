<?php
$generalEnabled=!empty($readiness['worker']['enabled']);
$groups=background_stage_groups($generalEnabled);
$headings=[
    'independent'=>'Jobs with separate controls',
    'preparation'=>'Independent preparation and refreshes',
    'general'=>'General queue',
    'retired'=>'Retired local synchronisations'
];
$stageZone=new DateTimeZone('Africa/Nairobi');
?>
<section class="readiness-section" id="stages">
  <div class="readiness-section-heading">
    <h2>Background stage health</h2>
    <strong>General queue <?=$generalEnabled?'enabled':'paused'?></strong>
  </div>
  <p>Scheduled publication, approved messages, booking notifications and PayPal checks can run independently of the general queue. Each follows its own settings.</p>
  <p>Review failures and interrupted checks first. A missing or stale report means there is no recent evidence. A completed run may have found no work. Confirm delivery or payment with the provider before retrying.</p>
  <?php foreach($groups as $scope=>$group):
    $issues=$group['review']+$group['missing']+$group['stale'];
    $paused=$scope==='general'&&!$generalEnabled;
  ?>
    <details <?=$issues?'open':''?>>
      <summary><strong><?=e($headings[$scope])?></strong> (<?=count($group['stages'])?>)
        <?php if($group['review']):?> · <?=$group['review']?> to review<?php endif;?>
        <?php if($group['missing']):?> · <?=$group['missing']?> without reports<?php endif;?>
        <?php if($group['stale']):?> · <?=$group['stale']?> stale<?php endif;?>
        <?php if($paused):?> · paused<?php endif;?>
      </summary>
      <?php if($paused):?><p>Only the last known results appear here. No new checks are expected while this queue is paused.</p>
      <?php elseif($scope==='retired'):?><p>Ubunifu manages these listings. These markers do not confirm that the source feeds are available.</p><?php endif;?>
      <div class="readiness-table-wrap"><table>
        <thead><tr><th scope="col">Stage</th><th scope="col">Last result</th><th scope="col">Observed (EAT)</th><th scope="col">Reported totals</th><th scope="col">Duration</th></tr></thead>
        <tbody>
        <?php foreach($group['stages'] as $stage):?>
          <tr>
            <th scope="row"><?=e($stage['name'])?></th>
            <td><span class="<?=($stage['priority']!=='normal')?'readiness-state attention':''?>"><?=e(ucfirst(str_replace('_',' ',$stage['state'])))?></span></td>
            <td><?=$stage['at']?e((new DateTimeImmutable('@'.$stage['at']))->setTimezone($stageZone)->format('j M Y H:i')):'—'?>
            <?php if($stage['at']&&!$paused&&$scope!=='retired'):?><span class="readiness-small"><?=e($stage['freshness'])?></span><?php endif;?></td>
            <td><?php if(!$stage['counts']):?>—<?php endif;?>
            <?php foreach($stage['counts'] as $metric=>$n):?>
              <span class="readiness-small"><?=e(ucfirst(str_replace('_',' ',$metric)))?> <?=is_bool($n)?($n?'yes':'no'):e(number_format($n))?></span>
            <?php endforeach;?></td>
            <td><?=$stage['duration_ms']===null?'—':e(number_format($stage['duration_ms']/1000,3).' s')?></td>
          </tr>
        <?php endforeach;?>
        </tbody></table></div>
    </details>
  <?php endforeach;?>
  <p><a href="<?=url('/write/google/sync')?>">Manage private calendar refresh</a> · <a href="#email-attention">Review email outbox</a> · <a href="#publishing">Check publishing</a></p>
</section>
