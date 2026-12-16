<link rel="stylesheet" href="<?=e(asset('css/publishing-desk.css'))?>">
<main class="write-main desk desk-workspace">
<h1>Personal applications and outcomes</h1>
<p>Keep a private record of applications you have submitted personally. This register uses your entries only. It cannot send applications or messages, check mailboxes, publish data or move money.</p>
<?php foreach(flashes()as$f):?><p role="status"><?=e($f['message'])?></p><?php endforeach;?>
<?php if($applicationError!==''):?><p class="desk-alert" role="alert"><?=e($applicationError)?></p><?php endif;?>
<?php $reviewFilter=$applicationRegister['filter']??'all'; ?>
<?php if(isset($applicationRegister)):?>
<section class="desk-card" aria-labelledby="review-heading">
<h2 id="review-heading">Review schedule</h2>
<p>Dates follow Nairobi time. Today is <?=e($applicationRegister['today'])?>. Schedule reviews without changing an application decision.</p>
<nav aria-label="Filter applications">
<?php foreach(WPA_REVIEW_FILTERS as$key=>$label):?>
<a class="wbtn" href="<?=e(url('/write/applications?review='.$key))?>" <?=$reviewFilter===$key?'aria-current="page"':''?>><?=e($label)?> (<?=$applicationRegister['counts'][$key]?>)</a>
<?php endforeach;?>
</nav>
<p>Applications can appear in more than one group. Receipt checks compare the current recorded amounts in the same currency. Verify actual payments and instalments against the provider’s records.</p>
<p role="status"><strong><?=e(WPA_REVIEW_FILTERS[$reviewFilter])?></strong> · <?=$applicationTotal?> of <?=$applicationRegister['counts']['all']?> records in this private register.</p>
<?php if($applicationTotal===0):?><p>No saved applications match this view.</p><?php endif;?>
</section>
<?php else:?><p><a class="wbtn" href="<?=e(url('/write/applications'))?>">All applications</a></p><?php endif;?>
<details class="desk-card"><summary>Record an actual personal submission</summary>
<form method="post" action="<?=e(url('/write/applications'))?>"><?=csrf_field()?><input type="hidden" name="action" value="record_submission">
<div class="desk-grid"><?php foreach(['title'=>['Opportunity','text',200],'provider'=>['Provider','text',180],'round'=>['Round or cycle','text',120],'official_source'=>['Public official HTTPS source','url',1000],'submitted_on'=>['Actual submission date','date',10],'reference'=>['Submission reference (if supplied)','text',160]]as$key=>[$label,$type,$max]):?><label><?=e($label)?><input name="<?=e($key)?>" type="<?=e($type)?>" maxlength="<?=$max?>" <?=$key==='reference'?'':'required'?>></label><?php endforeach;?></div>
<p><label>Submission receipt or evidence reference (required even if there is no reference number)<textarea name="submission_evidence" maxlength="1000" required rows="3"></textarea></label></p>
<div class="desk-grid"><label>Requested amount (if known)<input name="requested_amount" inputmode="decimal" maxlength="22"></label><label>Currency<input name="requested_currency" maxlength="3" placeholder="USD"></label><label>Next review date<input name="next_review" type="date"></label></div>
<p><label>Next action<textarea name="next_action" rows="3" maxlength="1000"></textarea></label></p><p>Store references or a brief evidence description only. Do not enter identity documents, portal credentials, bank details, signed links or authentication tokens.</p>
<label><input type="checkbox" name="personal_ack" value="1" required> I confirm that I actually submitted this application in my individual capacity and have submission evidence.</label>
<p><button class="wbtn primary" type="submit">Save submission evidence</button></p></form></details>
<?php foreach($applicationRows as$r):?><article class="desk-card"><h2><?=e($r['title'])?></h2><p><?=e($r['provider'])?> · <?=e($r['round'])?> · <?=e(WPA_STATES[$r['status']]??'Review required')?></p>
<dl><dt>Official source</dt><dd><a href="<?=e($r['official_source'])?>" target="_blank" rel="noopener noreferrer"><?=e($r['official_source'])?></a></dd><dt>Submitted</dt><dd><?=e($r['submitted_on'])?> · <?=e($r['reference']===''?'No reference number supplied':$r['reference'])?></dd><dt>Submission evidence</dt><dd><?=nl2br(e($r['submission_evidence']))?></dd><dt>Requested amount</dt><dd><?=e($r['requested']['amount']===''?'Not recorded':$r['requested']['currency'].' '.$r['requested']['amount'])?></dd><dt>Award</dt><dd><?=e($r['award']['amount']===''?'No amount recorded':$r['award']['currency'].' '.$r['award']['amount'])?></dd><dt>Actual receipt recorded separately</dt><dd><?=e($r['received']['amount']===''?'No receipt recorded':$r['received']['currency'].' '.$r['received']['amount'].' · '.$r['receipt_date'])?></dd><dt>Next action / review</dt><dd><?=e($r['next_action'])?> <?=e($r['next_review'])?></dd></dl>
<?php if(isset($applicationRegister)):?><p><a href="<?=e(url('/write/applications?id='.$r['id']))?>">Open <?=e($r['title'])?></a></p><?php endif;?>
<?php [,$receiptLabel]=wpa_receipt_review($r);if($receiptLabel!==''):?>
<p><strong><?=e($receiptLabel)?></strong></p>
<?php endif;?>
<details><summary>Plan the next review</summary>
<p>This changes only your private review date and next action. Leave the date blank to clear the scheduled review.</p>
<form method="post" action="<?=e(url('/write/applications'))?>">
<?=csrf_field()?>
<input type="hidden" name="action" value="plan_review">
<input type="hidden" name="id" value="<?=e($r['id'])?>">
<input type="hidden" name="version" value="<?=e((string)$r['version'])?>">
<p><label>Next review in Nairobi<input type="date" name="next_review" value="<?=e($r['next_review'])?>" min="<?=e($r['submitted_on'])?>"></label></p>
<p><label>Next action<textarea name="next_action" maxlength="1000" rows="3"><?=e($r['next_action'])?></textarea></label></p>
<button class="wbtn" type="submit">Save review plan</button>
</form>
</details>
<details><summary>Update from provider or receipt evidence</summary><form method="post" action="<?=e(url('/write/applications'))?>"><?=csrf_field()?><input type="hidden" name="action" value="record_outcome"><input type="hidden" name="id" value="<?=e($r['id'])?>"><input type="hidden" name="version" value="<?=e((string)$r['version'])?>">
<div class="desk-grid"><label>Status<select name="status" required><?php foreach(WPA_STATES as$key=>$label):?><option value="<?=e($key)?>" <?=$r['status']===$key?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label><label>Outcome evidence date<input name="outcome_date" type="date" value="<?=e($r['outcome_date'])?>" required></label></div>
<p><label>Outcome evidence reference<textarea name="outcome_evidence" maxlength="1000" required rows="3"><?=e($r['outcome_evidence'])?></textarea></label></p><p><label>Conditions or decision details<textarea name="conditions" maxlength="2000" rows="3"><?=e($r['conditions'])?></textarea></label></p>
<div class="desk-grid"><?php foreach(['award'=>'Award','received'=>'Actual received']as$key=>$label):?><label><?=e($label)?> amount<input name="<?=e($key)?>_amount" value="<?=e($r[$key]['amount'])?>" inputmode="decimal" maxlength="22"></label><label><?=e($label)?> currency<input name="<?=e($key)?>_currency" value="<?=e($r[$key]['currency'])?>" maxlength="3"></label><?php endforeach;?><label>Actual receipt date<input type="date" name="receipt_date" value="<?=e($r['receipt_date'])?>"></label><label>Next review date<input type="date" name="next_review" value="<?=e($r['next_review'])?>"></label></div>
<p><label>Actual receipt evidence<textarea name="receipt_evidence" maxlength="1000" rows="3"><?=e($r['receipt_evidence'])?></textarea></label></p><p><label>Next action<textarea name="next_action" maxlength="1000" rows="3"><?=e($r['next_action'])?></textarea></label></p><button class="wbtn primary" type="submit">Save evidenced outcome</button></form></details>
<details><summary>Record history (<?=count($r['history'])?>)</summary>
<?php foreach($r['history']as$h):?>
<p><?=e(gmdate('j M Y H:i',$h['at']))?> UTC ·
<?php if(($h['kind']??null)==='review_plan'):?>
Review plan · <?=e($h['next_review']?:'No review date')?> · <?=nl2br(e($h['next_action']))?>
<?php else:?><?=e(WPA_STATES[$h['status']]??'Review')?> · <?=nl2br(e($h['evidence']))?><?php endif;?></p>
<?php endforeach;?>
</details></article><?php endforeach;?>
<?php if($applicationPages>1):$pagePath='/write/applications?review='.$reviewFilter.'&page=';?>
<nav aria-label="Application pages">
<?php if($applicationPage>1):?><a class="wbtn" href="<?=e(url($pagePath.($applicationPage-1)))?>">Previous</a><?php endif;?>
Page <?=$applicationPage?> of <?=$applicationPages?>
<?php if($applicationPage<$applicationPages):?><a class="wbtn" href="<?=e(url($pagePath.($applicationPage+1)))?>">Next</a><?php endif;?>
</nav><?php endif;?>
</main>
