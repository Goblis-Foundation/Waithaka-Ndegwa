<?php
// Shared optional exact-revision guidance controls. Render only in an owner form.
$studioGuidance=$studioGuidance??null;
if(is_array($studioGuidance)&&orgguide_has_text($studioGuidance)):
?>
<details><summary><?=e(orgguide_entities()[$studioGuidance['entity']])?> · standing and <?=e(orgguide_tasks()[$studioGuidance['task']])?> guidance</summary>
<?php foreach($studioGuidance['parts']as$part):if($part['text']==='')continue;?><label><?=e(orgguide_tasks()[$part['task']].' · revision '.$part['version'])?><textarea rows="5" readonly><?=e($part['text'])?></textarea></label><?php endforeach;?>
<p>Review these exact retained instructions. <a href="<?=url('/write/instructions?entity='.$studioGuidance['entity'].'&task='.$studioGuidance['task'])?>">Manage instructions</a>.</p></details>
<input type="hidden" name="organisation_guidance_digest" value="<?=e($studioGuidance['digest'])?>">
<label><input type="checkbox" name="include_organisation_guidance" value="1">Include this exact organisation guidance with the selected source.</label>
<p>Guidance is optional and never authorises sending, publishing, payment or other external actions. Changed revisions require a new review.</p>
<?php endif;unset($studioGuidance);?>
