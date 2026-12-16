<fieldset class="booking-time-blocks"><legend>Travel and partial-day time off</legend>
<p>Block time for a trip, appointment or other commitment. Each block keeps its own timezone, even if your host timezone changes. The meeting buffer above also applies around these blocks.</p>
<p>These blocks affect new requests, approvals and rescheduling. Existing bookings are not moved or cancelled; review the saved-block conflicts below. No location, travel estimate or calendar event is created.</p>
<input type="hidden" name="travel_blocks_present" value="1">
<input type="hidden" name="travel_blocks_revision" value="<?=e(!empty($error)&&is_string($_POST['travel_blocks_revision']??null)?$_POST['travel_blocks_revision']:booking_blocks_revision($cfg))?>">
<?php
$blockRows=[];
foreach($cfg['travel_blocks']??[]as$block){$blockZone=comm_zone($block['timezone']);$blockRows[]=['start'=>(new DateTimeImmutable('@'.$block['start']))->setTimezone($blockZone)->format('Y-m-d\TH:i'),'end'=>(new DateTimeImmutable('@'.$block['end']))->setTimezone($blockZone)->format('Y-m-d\TH:i'),'timezone'=>$blockZone->getName()];}
if(!empty($error)&&($_POST['travel_blocks_present']??'')==='1'&&is_array($_POST['travel_blocks']??null)){
    $blockRows=[];foreach(array_slice($_POST['travel_blocks'],0,20)as$block)if(is_array($block))$blockRows[]=['start'=>is_string($block['start']??null)?$block['start']:'','end'=>is_string($block['end']??null)?$block['end']:'','timezone'=>is_string($block['timezone']??null)?$block['timezone']:$cfg['timezone']];
}
if(count($blockRows)<20)$blockRows[]=['start'=>'','end'=>'','timezone'=>$cfg['timezone']];
foreach($blockRows as$blockIndex=>$block):$linked=isset($cfg['travel_blocks'][$blockIndex]['leg_ref']);?>
<fieldset><legend>Time block <?=$blockIndex+1?></legend><div class="comm-fields">
<label>Starts<input type="datetime-local" <?=$linked?'readonly ':''?>name="travel_blocks[<?=$blockIndex?>][start]" value="<?=e($block['start'])?>"></label>
<label>Ends<input type="datetime-local" <?=$linked?'readonly ':''?>name="travel_blocks[<?=$blockIndex?>][end]" value="<?=e($block['end'])?>"></label>
</div><label>Block timezone<input <?=$linked?'readonly ':''?>name="travel_blocks[<?=$blockIndex?>][timezone]" list="booking-block-timezones" value="<?=e($block['timezone'])?>" maxlength="100" autocomplete="off"></label>
<?php if($linked):?>
<p>Linked journey. Review changes in <a href="<?=url('/write/travel')?>">Travel</a>. You can detach this interval to edit it here after saving.</p>
<label><input type="checkbox" name="travel_blocks[<?=$blockIndex?>][detach]" value="1"> Keep these times and detach the journey link.</label>
<?php endif;?></fieldset>
<?php endforeach;?>
<datalist id="booking-block-timezones"><?php foreach(DateTimeZone::listIdentifiers()as$blockZone):?><option value="<?=e($blockZone)?>"></option><?php endforeach;?></datalist>
<p>Save availability to add a block and reveal another blank row, up to 20 blocks. Clear both dates to remove a manual block. Each block can span up to 90 days.</p>
</fieldset>

<section aria-labelledby="saved-block-conflicts">
<h3 id="saved-block-conflicts">Saved-block reservation review</h3>
<p>This private check uses saved travel blocks, the saved meeting buffer and existing website reservations. Unsaved edits and external calendar events are not checked here. Saving a block does not move, cancel or notify anyone.</p>
<?php try{$conflicts=isset($bookings)&&is_array($bookings)?booking_block_conflicts($cfg,$bookings,time()):null;}catch(RuntimeException){$conflicts=null;}?>
<?php if($conflicts===null):?><p role="status">Reservation review is unavailable. Check the saved booking records separately.</p>
<?php elseif(!$conflicts):?><p role="status">No conflicts found in the saved website reservation records.</p>
<?php else:?><p role="status"><?=count($conflicts)?> existing <?=count($conflicts)===1?'reservation needs':'reservations need'?> review.</p>
<?php foreach($conflicts as$conflict):?><article class="comm-row"><strong><?=e($cfg['types'][$conflict['type']]['name']??'Website meeting')?></strong><p><?=e((new DateTimeImmutable('@'.$conflict['start']))->setTimezone(comm_zone($cfg['timezone']))->format('D j M Y, H:i T'))?> – <?=e((new DateTimeImmutable('@'.$conflict['end']))->setTimezone(comm_zone($cfg['timezone']))->format('D j M Y, H:i T'))?> · <?=e($conflict['status'])?></p><p>Conflicting saved blocks: <?=e(implode(', ',$conflict['blocks']))?></p><a class="wbtn" href="<?=e(url('/write/booking-review?id='.$conflict['id']))?>">Review booking →</a></article><?php endforeach;?>
<?php endif;?>
</section>
