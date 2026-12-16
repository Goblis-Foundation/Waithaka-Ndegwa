<?php
$isTrip=$fieldKind==='trip';$r=$fieldRecord;$base=$isTrip?'/write/travel':'/write/live-studio';
$recordUrl=$base.($r?'?id='.$r['id']:'');
$zone=followup_timezone($fieldUid);
$checkLabels=['permission'=>'Filming location and participant permissions reviewed','connectivity'=>'Connectivity and network budget checked','power'=>'Power, battery and storage prepared','audio'=>'Microphone and camera tested','backup'=>'Local recording or another backup arranged','review'=>'Audience, privacy and publication review arranged'];
$select=static function(string $name,array $options,string $selected=''):void{?><select name="<?=e($name)?>" required><?php foreach($options as$key=>$label):?><option value="<?=e((string)$key)?>" <?=$key===$selected?'selected':''?>><?=e($label)?></option><?php endforeach;?></select><?php };
$recordForm=static function(string $action,array $r):void{echo csrf_field();?><input type="hidden" name="action" value="<?=e($action)?>"><input type="hidden" name="version" value="<?=(int)$r['version']?>"><?php };
$local=static fn(int $ts,string $tz)=>(new DateTimeImmutable('@'.$ts))->setTimezone(comm_zone($tz))->format('Y-m-d\TH:i');
$legFields=static function(array $leg)use($select,$local,$zone):void{?>
<label>Mode<?php $select('mode',field_types(),$leg['mode']??'road');?></label>
<div class="field-leg-times"><div><label>Departure place<input name="origin" maxlength="200" value="<?=e($leg['origin']??'')?>" required></label><label>Departure local date/time<input type="datetime-local" name="departure" value="<?=e(isset($leg['start'])?$local($leg['start'],$leg['from_zone']):'')?>" required></label><label>Departure timezone<input name="from_zone" value="<?=e($leg['from_zone']??$zone)?>" list="field-zones" required></label></div><div><label>Arrival place<input name="destination" maxlength="200" value="<?=e($leg['destination']??'')?>" required></label><label>Arrival local date/time<input type="datetime-local" name="arrival" value="<?=e(isset($leg['end'])?$local($leg['end'],$leg['to_zone']):'')?>" required></label><label>Arrival timezone<input name="to_zone" value="<?=e($leg['to_zone']??$zone)?>" list="field-zones" required></label></div></div>
<label>Operator<input name="operator" maxlength="180" value="<?=e($leg['operator']??'')?>"></label><label>Flight, route or service number (not booking reference)<input name="service" maxlength="80" value="<?=e($leg['service']??'')?>"></label><label>Verification<?php $select('state',['planned'=>'Planned · not verified','operator_confirmed'=>'Owner checked with operator'],$leg['state']??'planned');?></label><label>Operator evidence or connection notes<textarea name="evidence" maxlength="1500" rows="3"><?=e($leg['evidence']??'')?></textarea></label>
<?php };
?>
<link rel="stylesheet" href="<?=asset('css/program.css')?>">
<link rel="stylesheet" href="<?=asset('css/field-operations.css')?>">
<main class="write-main comm-main field-operations">
<header class="program-head"><div><span class="writer-kicker">Travel and field operations</span><h1><?=$isTrip?'Travel &amp; journeys':'Live &amp; field studio'?></h1><p><?=$isTrip?'Plan connected journeys across air, water and land. Keep operator evidence, dates and handoffs private.':'Prepare interviews, travel reports, events and livestreams. Keep preparation separate from recording and broadcast.'?></p></div><div class="program-actions"><a class="wbtn" href="<?=url('/write/travel')?>">Travel &amp; journeys</a><a class="wbtn" href="<?=url('/write/live-studio')?>">Live &amp; field studio</a><a class="wbtn" href="<?=url('/write/program')?>">Programme &amp; reminders</a></div></header>
<?php foreach(flashes()as$f):?><p role="status" class="notice"><?=e($f['message'])?></p><?php endforeach;?>
<?php if($fieldError!==''):?><p role="alert" class="notice error"><?=e($fieldError)?></p><?php endif;?>
<div class="field-grid">
<section class="program-card"><h2><?=$isTrip?'Saved journeys':'Production briefs'?></h2><p class="program-meta">Owner-only encrypted records. Archived records remain available.</p>
<?php if(!$fieldRows):?><p>No saved records yet.</p><?php endif;?>
<?php
$blockCfg=null;
$blockCounts=[];
if($isTrip&&$fieldRows){
    try{
        $blockCfg=comm_config();
        if(array_column($blockCfg['travel_blocks']??[],'leg_ref')){
            booking_blocks_busy($blockCfg);
            foreach($fieldRows as $row){
                foreach($row['legs'] as $candidate){
                    $match=field_linked_block($fieldUid,$row,$candidate['id'],$blockCfg);
                    if(!$match)continue;
                    $key=$row['id'];
                    $blockCounts[$key]??=['all'=>0,'review'=>0];
                    $blockCounts[$key]['all']++;
                    if($match['state']!=='current')$blockCounts[$key]['review']++;
                }
            }
        }
    }catch(Throwable){
        $blockCfg=null;
        $blockCounts=[];
        ?><p role="status">Linked booking blocks could not be checked. Review Availability before changing any times.</p><?php
    }
}
?>
<?php foreach($fieldRows as$row):?><div class="field-list-row"><a href="<?=url($base.'?id='.$row['id'])?>" <?=($r['id']??'')===$row['id']?'aria-current="page"':''?>><?=e($row['title'])?></a><small><?=e(portfolio_label($row))?> · <?=$row['archived']?'Archived':($isTrip?count($row['legs']).' legs':'Private plan')?></small>
<?php if($counts=$blockCounts[$row['id']]??null):?>
<small><?=$counts['all']?> linked booking <?=$counts['all']===1?'block':'blocks'?>
<?php if($counts['review']):?> · <strong><?=$counts['review']?> to review</strong><?php endif;?></small>
<?php endif;?></div><?php endforeach;?>
<a class="wbtn" href="<?=url($base)?>">New <?=$isTrip?'journey':'production brief'?></a></section>
<section class="program-card program-editor"><h2><?=$isTrip?'Plan a journey':'Plan a production'?></h2>
<form method="post" action="<?=url($base)?>"><?=csrf_field()?><input type="hidden" name="action" value="create"><input type="hidden" name="request_id" value="<?=bin2hex(random_bytes(16))?>">
<label>Title<input name="title" maxlength="200" required></label><label>Organisation context<?php $select('entity',portfolio_entities(),'personal');?></label>
<label><?=$isTrip?'Purpose, accommodation and preparation notes':'Purpose, audience and production brief'?><textarea name="brief" rows="4" maxlength="4000" placeholder="<?=$isTrip?'Keep passport numbers, ticket QR codes and payment details in secure original records.':'Describe the subject, audience and intended outcome. Do not include stream keys.'?>"></textarea></label>
<?php if(!$isTrip):?><label>Format<?php $select('format',field_formats(),'interview');?></label><label>Intended destination<?php $select('channel',field_channels(),'local');?></label><label>Related journey (optional)<select name="trip"><option value="">None</option><?php foreach($fieldTrips as$t)if(!$t['archived']):?><option value="<?=e($t['id'])?>"><?=e($t['title'].' · '.portfolio_label($t))?></option><?php endif;?></select></label>
<label>Interview questions or running order<textarea name="questions" maxlength="4000" rows="4"></textarea></label>
<label>Consent / filming permission evidence<textarea name="consent_note" maxlength="1500" rows="3" placeholder="Record the permissions reviewed. Do not store identity documents here."></textarea></label>
<fieldset><legend>Preparation checklist (self-reported)</legend><?php foreach($checkLabels as$key=>$label):?><label class="field-check"><input type="checkbox" name="checks[<?=e($key)?>]" value="1"> <?=e($label)?></label><?php endforeach;?></fieldset><?php endif;?>
<label class="field-check"><input type="checkbox" name="confirm" value="1" required> Save this private plan. No booking, message, location tracking or broadcast will begin.</label><button class="wbtn primary">Save private <?=$isTrip?'journey':'brief'?></button></form></section></div>
<?php if($r):?>
<section class="program-card"><header><h2><?=e($r['title'])?></h2><p class="program-meta"><?=e(portfolio_label($r))?> · <?=$r['archived']?'Archived':'Active private record'?> · Revision <?=(int)$r['version']?></p></header><p><?=nl2br(e($r['brief']))?></p>
<div class="program-actions"><?php $out=$base.'/output?id='.$r['id'].'&version='.$r['version'];?><a class="wbtn" href="<?=url($out.'&format=docx')?>">Download branded Word <?=$isTrip?'itinerary':'brief'?></a><a class="wbtn" href="<?=url($out.'&format=pdf')?>">Download PDF <?=$isTrip?'itinerary':'brief'?></a><a class="wbtn" href="<?=url($out.'&format=print')?>" target="_blank" rel="noopener noreferrer">Print / save as PDF</a><a class="wbtn" href="<?=url($out.'&format=txt')?>">Download text</a></div><p class="program-meta">These private documents contain your saved planning and evidence details. They do not confirm bookings, payment or broadcast.</p>
<?php if($isTrip):?>
<datalist id="field-zones"><?php foreach(DateTimeZone::listIdentifiers()as$z):?><option value="<?=e($z)?>"><?php endforeach;?></datalist>
<?php
$blockNow=time();
$blockReviews=[];
$linkedReviews=[];
if($r['legs']&&$blockCfg){
    try{
        $reservations=comm_records('booking');
        foreach($r['legs'] as $candidate){
            $key=$candidate['id'];
            $link=field_link_review($fieldUid,$r,$key,$blockCfg,$reservations,$blockNow);
            if($link){
                $linkedReviews[$key]=$link;
                if($link['replacement'])$blockReviews[$key]=$link['replacement'];
            }elseif(!$r['archived']&&empty($candidate['cancelled'])&&$candidate['start']>$blockNow){
                $blockReviews[$key]=field_leg_block_review($fieldUid,$r,$key,$blockCfg,$reservations,$blockNow);
            }
        }
    }catch(Throwable){
        $blockReviews=[];
        $linkedReviews=[];
        ?><p role="status">Booking review unavailable. Check your saved blocks before making changes.</p><?php
    }
    unset($blockCfg,$reservations);
}
?>
<?php if($r['legs']):?><p class="program-meta">Linked blocks stay in place until you confirm a change. Review manual blocks and earlier one-time copies separately in <a href="<?=url('/write/communication?tab=availability')?>">Availability</a>.</p><?php endif;?>
<div class="field-legs"><?php $previous=null;foreach($r['legs']as$leg):$calendar=[];$calendarError=false;try{$calendar=field_calendar_read($fieldUid,$r,$leg);}catch(Throwable){$calendarError=true;}$cancelled=!empty($leg['cancelled']);$gap=$previous===null||$cancelled?null:$leg['start']-$previous['end'];?>
<article class="field-leg"><div class="field-leg-top"><span><?=e(field_types()[$leg['mode']])?></span><span><?=e($cancelled?'Cancelled locally · operator cancellation not verified':($leg['state']==='operator_confirmed'?'Owner checked with operator':'Planned · not verified'))?></span></div><h3><?=e($leg['origin'])?> → <?=e($leg['destination'])?></h3><div class="field-leg-times"><div><small>Departure</small><strong><?=e(field_time($leg['start'],$leg['from_zone']))?></strong><span><?=e($leg['from_zone'])?></span></div><div><small>Arrival</small><strong><?=e(field_time($leg['end'],$leg['to_zone']))?></strong><span><?=e($leg['to_zone'])?></span></div></div>
<p>Scheduled duration: <?=intdiv($leg['end']-$leg['start'],3600)?>h <?=intdiv(($leg['end']-$leg['start'])%3600,60)?>m. <?=$gap===null?'':($gap<0?'Overlaps an earlier leg. Review timing.':'Gap from previous leg: '.intdiv($gap,3600).'h '.intdiv($gap%3600,60).'m; transfer feasibility not verified.')?></p>
<?php if($leg['operator']!==''||$leg['service']!==''):?><p><?=e(trim($leg['operator'].' '.$leg['service']))?></p><?php endif;?><p><?=nl2br(e($leg['evidence']))?></p>
<div class="program-actions"><?php if($map=field_map($leg)):?><a class="wbtn" href="<?=e($map)?>" target="_blank" rel="noopener noreferrer">Open route in Google Maps</a><?php endif;?>
<?php if($calendarError):?><p>Existing programme handoff needs review.</p><?php elseif($calendar):?><a class="wbtn" href="<?=url('/write/program?date='.(new DateTimeImmutable('@'.($calendar['start']??$leg['start'])))->setTimezone(comm_zone($zone))->format('Y-m-d'))?>">Review programme day</a><span><?=e($calendar['same']?'Local programme item retained':'Local programme differs; review it independently')?> · <?=e($calendar['status'])?></span><?php elseif(!$r['archived']&&!$cancelled&&$leg['end']-$leg['start']<=7*86400):?><form method="post" action="<?=url($recordUrl)?>"><?php $recordForm('calendar',$r);?><input type="hidden" name="leg" value="<?=e($leg['id'])?>"><label class="field-check"><input type="checkbox" name="confirm" value="1" required> Add this exact interval to my private programme.</label><button class="wbtn">Add to programme</button></form><?php endif;?></div>
<?php
$link=$linkedReviews[$leg['id']]??null;
if($link):
    $linkLabel=match($link['state']){
        'archived'=>'Journey archived. The booking block remains in place.',
        'cancelled'=>'Leg cancelled. The booking block remains in place.',
        'moved'=>'Journey times changed. The original block still applies.',
        'revised'=>'Leg details changed. The times still match.',
        default=>'Linked booking block matches this leg.'
    };
?>
<p><strong><?=e($linkLabel)?></strong> Saved interval <?=e(field_time($link['start'],'UTC'))?> – <?=e(field_time($link['end'],'UTC'))?>.</p>
<?php if($link['overlaps']):?><p><?=$link['overlaps']?> existing website reservation overlaps. <a href="<?=url('/write/communication?tab=bookings')?>">Review reservations</a></p><?php endif;?>
<details class="field-edit"><summary>Remove this linked booking block</summary>
<form method="post" action="<?=url($recordUrl)?>">
<?php $recordForm('remove-block',$r);?>
<input type="hidden" name="leg" value="<?=e($leg['id'])?>">
<input type="hidden" name="review" value="<?=e($link['remove'])?>">
<label class="field-check"><input type="checkbox" name="confirm" value="1" required> Remove this block only. This time may reopen to new requests. Existing meetings stay unchanged.</label>
<button class="wbtn">Remove linked block</button></form></details>
<?php endif;?>
<?php if($link?$link['replacement']:(!$r['archived']&&!$cancelled&&$leg['start']>$blockNow)):
    $review=$blockReviews[$leg['id']]??null;
    $labels=['open'=>'No saved block','partial'=>'Partly blocked','covered'=>'Already blocked','full'=>'20 blocks saved'];
?>
<?php if(!$review):?><p role="status">Booking review unavailable. Check saved availability before blocking this leg.</p>
<?php else:?><details class="field-edit">
<summary><?=$link?'Review replacement':'Website bookings'?> · <?=e($labels[$review['state']])?> · <?=count($review['conflicts'])?> <?=count($review['conflicts'])===1?'overlap':'overlaps'?></summary>
<p><?=e(field_time($leg['start'],'UTC'))?> – <?=e(field_time($leg['end'],'UTC'))?>. The booking buffer is <?=(int)$review['buffer']?> minutes on either side. This review excludes external calendars.</p>
<?php if($review['conflicts']):?>
<?php if(count($review['conflicts'])>5):?><p>Showing the first five overlaps. Review all affected reservations before confirming.</p><?php endif;?>
<ul><?php foreach(array_slice($review['conflicts'],0,5) as [$starts,$ends,$status]):?>
<li><?=e(field_time($starts,'UTC'))?> – <?=e(field_time($ends,'UTC'))?> · <?=e($status)?></li>
<?php endforeach;?></ul>
<a href="<?=url('/write/communication?tab=bookings')?>">Review all website reservations</a>
<?php endif;?>
<?php if(in_array($review['state'],['open','partial'],true)):?>
<form method="post" action="<?=url($recordUrl)?>">
<?php $recordForm($link?'replace-block':'block-leg',$r);?>
<input type="hidden" name="leg" value="<?=e($leg['id'])?>">
<input type="hidden" name="review" value="<?=e($review['review'])?>">
<?php if($review['conflicts']):?><label class="field-check"><input type="checkbox" name="acknowledge" value="1" required> I reviewed the overlaps. Existing reservations will stay in place.</label><?php endif;?>
<?php if($link):?>
<label class="field-check"><input type="checkbox" name="confirm" value="1" required> Replace only the linked block with this interval. Time outside the revised interval may reopen to requests.</label>
<button class="wbtn">Update linked block</button>
<?php else:?>
<label class="field-check"><input type="checkbox" name="track" value="1" checked> Link this block to the leg for change reminders here. Clear for a one-time copy.</label>
<label class="field-check"><input type="checkbox" name="confirm" value="1" required> Add this full interval as a separate UTC block. Keep existing blocks and meetings unchanged.</label>
<button class="wbtn">Block this time for bookings</button>
<?php endif;?>
</form>
<?php elseif($link&&$review['state']==='covered'):?><p>Other blocks already cover the new interval. Review them before removing the old block.</p>
<?php elseif($review['state']==='full'):?><p>Review the 20 saved blocks in Availability before adding another.</p><?php endif;?>
</details><?php endif;?>
<?php endif;?>
<?php if(!$r['archived']&&!$cancelled):?><details class="field-edit"><summary>Revise itinerary leg</summary><form method="post" action="<?=url($recordUrl)?>"><?php $recordForm('revise-leg',$r);?><input type="hidden" name="leg" value="<?=e($leg['id'])?>"><?php $legFields($leg);?><label>Reason for revision<input name="reason" maxlength="500" required></label><label class="field-check"><input type="checkbox" name="confirm" value="1" required> Save the correction and preserve the previous details. Existing programme items and reservations remain unchanged.</label><button class="wbtn">Save leg revision</button></form></details>
<details class="field-edit"><summary>Cancel this leg locally</summary><form method="post" action="<?=url($recordUrl)?>"><?php $recordForm('cancel-leg',$r);?><input type="hidden" name="leg" value="<?=e($leg['id'])?>"><label>Reason for cancellation<input name="reason" maxlength="500" required></label><label class="field-check"><input type="checkbox" name="confirm" value="1" required> Mark this leg cancelled in the private itinerary only. This does not cancel a ticket or programme item.</label><button class="wbtn">Mark cancelled</button></form></details><?php endif;?>
</article>
<?php if(!$cancelled)$previous=$previous===null||$leg['end']>$previous['end']?$leg:$previous;endforeach;?></div>
<?php if(!$r['legs']):?><p>Add the first leg below.</p><?php endif;?>
<?php if(!$r['archived']):?><section class="program-editor"><h3>Add a transport or stay leg</h3><form method="post" action="<?=url($recordUrl)?>"><?php $recordForm('leg',$r);?><input type="hidden" name="request_id" value="<?=bin2hex(random_bytes(16))?>">
<?php $legFields([]);?>
<label class="field-check"><input type="checkbox" name="confirm" value="1" required> Save this interval as entered, without changing a reservation.</label><button class="wbtn primary">Add leg</button></form></section><?php endif;?>
<section class="field-expenses"><h3>Travel budget &amp; expenses</h3><p class="program-meta">Totals retain the original currency. Estimates and owner-recorded costs are separate; neither represents verified settlement. No conversion or financial transaction occurs.</p>
<?php if($totals=field_expense_totals($r)):?><div class="field-table-scroll"><table><thead><tr><th scope="col">Currency</th><th scope="col">Estimated</th><th scope="col">Recorded</th></tr></thead><tbody><?php foreach($totals as$c=>$tot):?><tr><th scope="row"><?=e($c)?></th><td><?=e(field_money($tot['estimate'],$c))?></td><td><?=e(field_money($tot['recorded'],$c))?></td></tr><?php endforeach;?></tbody></table></div><?php else:?><p>No active expense entries.</p><?php endif;?>
<?php foreach($r['expenses']??[]as$expense):?><article class="field-leg"><h4><?=e($expense['description'])?> · <?=e(field_money($expense['minor'],$expense['currency']))?></h4><p><?=e($expense['date'].' · '.field_expense_categories()[$expense['category']].' · '.(!empty($expense['void'])?'Voided':($expense['state']==='estimate'?'Estimate':'Owner-recorded cost')))?></p><p><?=nl2br(e($expense['evidence']))?></p>
<?php if(!$r['archived']&&empty($expense['void'])):?><details class="field-edit"><summary>Void an incorrect entry</summary><form method="post" action="<?=url($recordUrl)?>"><?php $recordForm('void-expense',$r);?><input type="hidden" name="expense" value="<?=e($expense['id'])?>"><label>Correction reason<input name="reason" maxlength="500" required></label><label class="field-check"><input type="checkbox" name="confirm" value="1" required> Exclude this entry from totals while retaining it in the record.</label><button class="wbtn">Void entry</button></form></details><?php endif;?></article><?php endforeach;?>
<?php if(!$r['archived']):?><details class="field-edit"><summary>Add an estimate or recorded expense</summary><form method="post" action="<?=url($recordUrl)?>"><?php $recordForm('expense',$r);?><input type="hidden" name="request_id" value="<?=bin2hex(random_bytes(16))?>"><label>Description<input name="description" maxlength="240" required></label><label>Expense date<input type="date" name="date" required></label><label>Category<?php $select('category',field_expense_categories(),'transport');?></label><div class="field-leg-times"><div><label>Amount<input name="amount" inputmode="decimal" maxlength="11" required></label></div><div><label>Currency<?php $select('currency',field_currencies(),'KES');?></label></div></div><label>State<?php $select('state',['estimate'=>'Estimate','recorded'=>'Owner-recorded cost'],'estimate');?></label><label>Evidence reference (required for recorded cost)<textarea name="evidence" maxlength="500" rows="2"></textarea></label><label class="field-check"><input type="checkbox" name="confirm" value="1" required> Record these details privately; no payment will be made.</label><button class="wbtn">Add expense</button></form></details><?php endif;?></section>
<?php else:?>
<p><strong><?=e(field_formats()[$r['format']])?></strong> · <?=e(field_channels()[$r['channel']])?> · Not a live broadcast</p>
<?php if($r['trip']!==''):?><p><a href="<?=url('/write/travel?id='.$r['trip'])?>">Open related private journey</a></p><?php endif;?>
<h3>Preparation</h3><ul><?php foreach($checkLabels as$key=>$label):?><li><?=!empty($r['checks'][$key])?'Reviewed: ':'Outstanding: '?><?=e($label)?></li><?php endforeach;?></ul><h3>Consent and filming notes</h3><p><?=nl2br(e($r['consent_note']))?></p><h3>Interview questions / running order</h3><p><?=nl2br(e($r['questions']))?></p><p>Saved checkboxes are owner observations, not verification by a participant, streaming provider or venue.</p>
<?php $schedule=$r['schedule']??null;$sessionCalendar=[];$sessionError=false;try{$sessionCalendar=field_session_calendar_read($fieldUid,$r);}catch(Throwable){$sessionError=true;}?>
<section class="field-expenses"><h3>Production schedule</h3><?php if($schedule):?><p><?=e(field_time($schedule['start'],$schedule['timezone']).' → '.field_time($schedule['end'],$schedule['timezone']))?></p><p>Private schedule only; no live event or invitation has been created.</p><?php else:?><p>Not scheduled.</p><?php endif;?>
<?php if($sessionError):?><p>Programme link needs review.</p><?php elseif($sessionCalendar):?><p><?=e($sessionCalendar['same']?'Local programme item retained':'Local programme differs; review it independently')?> · <?=e($sessionCalendar['status'])?></p><a class="wbtn" href="<?=url('/write/program?date='.(new DateTimeImmutable('@'.($sessionCalendar['start']??$schedule['start'])))->setTimezone(comm_zone($zone))->format('Y-m-d'))?>">Review programme</a><?php elseif($schedule&&!$r['archived']):?><form method="post" action="<?=url($recordUrl)?>"><?php $recordForm('session-calendar',$r);?><label class="field-check"><input type="checkbox" name="confirm" value="1" required> Add this exact production schedule to my private programme. No broadcast or invitation is created.</label><button class="wbtn">Add production to programme</button></form><?php endif;?>
<?php if(!$r['archived']):?><details class="field-edit"><summary><?=$schedule?'Revise production schedule':'Schedule private production'?></summary><form method="post" action="<?=url($recordUrl)?>"><?php $recordForm('schedule',$r);?><div class="field-leg-times"><div><label>Start local time<input type="datetime-local" name="start" value="<?=e($schedule?$local($schedule['start'],$schedule['timezone']):'')?>" required></label></div><div><label>End local time<input type="datetime-local" name="end" value="<?=e($schedule?$local($schedule['end'],$schedule['timezone']):'')?>" required></label></div></div><label>Timezone<input name="timezone" value="<?=e($schedule['timezone']??$zone)?>" required></label><label>Schedule reason<input name="reason" maxlength="500" required></label><label class="field-check"><input type="checkbox" name="confirm" value="1" required> Save this schedule privately. Existing programme items remain unchanged.</label><button class="wbtn">Save schedule</button></form></details><?php endif;?></section>
<?php endif;?>
<?php if(!$r['archived']):?><details class="field-edit"><summary>Revise private <?=$isTrip?'journey':'production brief'?></summary><form method="post" action="<?=url($recordUrl)?>"><?php $recordForm('revise',$r);?><label>Title<input name="title" value="<?=e($r['title'])?>" maxlength="200" required></label><label>Brief / notes<textarea name="brief" maxlength="4000" rows="4"><?=e($r['brief'])?></textarea></label>
<?php if(!$isTrip):?><label>Format<?php $select('format',field_formats(),$r['format']);?></label><label>Intended destination<?php $select('channel',field_channels(),$r['channel']);?></label><label>Interview questions or running order<textarea name="questions" maxlength="4000" rows="4"><?=e($r['questions'])?></textarea></label><label>Consent / filming permission evidence<textarea name="consent_note" maxlength="1500" rows="3"><?=e($r['consent_note'])?></textarea></label><fieldset><legend>Preparation checklist (self-reported)</legend><?php foreach($checkLabels as$key=>$label):?><label class="field-check"><input type="checkbox" name="checks[<?=e($key)?>]" value="1" <?=!empty($r['checks'][$key])?'checked':''?>> <?=e($label)?></label><?php endforeach;?></fieldset><?php endif;?>
<label>Revision reason<input name="reason" maxlength="500" required></label><label class="field-check"><input type="checkbox" name="confirm" value="1" required> Save revised details; keep prior information and original organisation context.</label><button class="wbtn">Save revision</button></form></details><?php endif;?>
<?php if(!empty($r['history'])):?><details class="field-edit"><summary>Retained revision history (<?=count($r['history'])?>)</summary><?php foreach(array_reverse($r['history'])as$event):?><article class="field-leg"><h4><?=e(ucfirst(str_replace('_',' ',$event['action'])))?> · previous revision <?=(int)$event['version']?></h4><p><?=e(field_time($event['at'],$zone))?> · <?=e($event['reason'])?></p><pre class="field-history"><?=e(json_encode($event['before'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))?></pre></article><?php endforeach;?></details><?php endif;?>
<form method="post" action="<?=url($recordUrl)?>"><?php $recordForm('archive',$r);?><label class="field-check"><input type="checkbox" name="confirm" value="1" required> <?=$r['archived']?'Reopen':'Archive'?> this record without deleting it.</label><button class="wbtn"><?=$r['archived']?'Reopen record':'Archive record'?></button></form></section><?php endif;?>
<?php if($isTrip):?><section class="program-card"><h2>Travel reference tools</h2><p>Open an authoritative source to check current travel conditions. The Portal does not yet have a live status or pricing feed. Opening a map sends the entered places to Google; no GPS position is captured by this page.</p><div class="program-actions"><a class="wbtn" href="https://www.iata.org/en/services/compliance/timatic/travel-documentation" target="_blank" rel="noopener noreferrer">IATA travel requirements</a><a class="wbtn" href="https://www.flightaware.com/" target="_blank" rel="noopener noreferrer">FlightAware status lookup</a><a class="wbtn" href="https://wwmiws.wmo.int/" target="_blank" rel="noopener noreferrer">Marine warnings</a><a class="wbtn" href="<?=url('/write/documents')?>">Review tickets and documents</a><a class="wbtn" href="<?=url('/write/communication')?>">Review booking availability</a></div></section>
<?php else:?><section class="program-card" data-field-capture><h2>Local camera capture &amp; playback</h2><p>Choose a video or use the device's native camera if supported. The selected file stays on this device; it is not uploaded, streamed or retained in the Portal. For longer footage, use the device camera app and retain the original safely. Never film while driving, in restricted areas or without required permission.</p><label class="field-check"><input type="checkbox" data-field-permission> I have permission to capture and review this video.</label><label>Choose or capture video<input type="file" accept="video/*" capture="environment" data-field-video disabled></label><video data-field-preview controls playsinline preload="metadata" hidden></video><div class="program-actions"><a class="wbtn" data-field-download download hidden>Save local copy</a><button type="button" class="wbtn" data-field-clear disabled>Clear preview</button></div><p role="status" data-field-status>No video selected.</p><noscript><p>Local preview requires JavaScript. Use your camera app without uploading the recording.</p></noscript></section>
<section class="program-card"><h2>Broadcast destinations &amp; reviewed handoffs</h2><p>No broadcast destination is activated by this workspace. Verify account eligibility, channel ownership, network conditions and event visibility before using the original service. Do not paste stream keys or credentials into a brief.</p><div class="program-actions"><a class="wbtn" href="https://studio.youtube.com/" target="_blank" rel="noopener noreferrer">Open YouTube Studio</a><a class="wbtn" href="https://www.linkedin.com/help/linkedin/answer/a554240" target="_blank" rel="noopener noreferrer">LinkedIn Live requirements</a><a class="wbtn" href="https://obsproject.com/" target="_blank" rel="noopener noreferrer">OBS Studio</a><a class="wbtn" href="<?=url('/write/meetings/workbench')?>">Interview &amp; meeting workbench</a><a class="wbtn" href="<?=url('/write/notes')?>">Prepare notes / transcript</a><a class="wbtn" href="<?=url('/write/studio')?>">Develop reviewed article</a><a class="wbtn" href="<?=url('/write/connections')?>">Review provider access</a></div><p>Amazon IVS, multistreaming, remote guests, live chat, captions, server recording and replay publication require separate implementation and account acceptance.</p></section>
<script src="<?=asset('js/field-capture.js')?>" defer></script><?php endif;?>
</main>
