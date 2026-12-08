<link rel="stylesheet" href="<?=e(asset('css/publishing-desk.css'))?>">
<section class="desk desk-public">
<header class="desk-hero"><div><p class="desk-kicker">Ubunifu Foundation Course</p><h1>Request Waithaka Ndegwa access</h1><p>Tell me about the problem you want to solve and what makes your approach distinctive. I will review your idea before deciding whether to refer you for supported learning.</p></div></header>
<div class="desk-card"><p>Approved access is subject to an available, authorised sponsorship allocation or a direct waiver. Submitting this form does not guarantee approval, a place, funding or admission. There is no application fee for this request.</p>
<?php if($error!==''):?><p class="desk-alert" role="alert"><?=e($error)?></p><?php endif;?>
<?php if($receipt!==''):?><p role="status"><strong>Request recorded for private review.</strong> Reference: <?=e($receipt)?>. Save your reference. This is not an admission or a course invitation.</p><?php endif;?>
<form method="post" action="<?=e(url('/ubunifu/access'))?>"><?=csrf_field()?>
<div class="desk-grid">
<?php foreach(['name'=>['Full name','text',120],'email'=>['Email address','email',254],'location'=>['Country and region','text',120],'title'=>['Idea or enterprise title','text',160]]as$key=>[$label,$type,$max]):?>
<label><?=e($label)?><input name="<?=e($key)?>" type="<?=e($type)?>" maxlength="<?=$max?>" required value="<?=e(journeys_field($values,$key))?>"></label>
<?php endforeach;?>
</div>
<?php foreach(['problem'=>['What problem are you solving, and for whom?',2000,true],'solution'=>['Describe your solution and what is innovative or distinctive about it.',3000,true],'evidence'=>['What have you observed, tested or learned so far?',2000,false],'learning'=>['What would you like to learn through the Foundation Course?',1500,true]]as$key=>[$label,$max,$required]):?>
<p><label><?=e($label)?> <textarea name="<?=e($key)?>" maxlength="<?=$max?>" rows="5" <?=$required?'required':''?>><?=e(journeys_field($values,$key))?></textarea></label></p>
<?php endforeach;?>
<div hidden aria-hidden="true"><label>Leave blank<input name="website" tabindex="-1" autocomplete="off"></label></div>
<p>Share only what is necessary for review. Do not include identity documents, passwords, confidential intellectual property or sensitive information about other people. The request is private and is not automatically published, sent to AI, shared with Ubunifu, or used for marketing.</p>
<label><input name="privacy_ack" type="checkbox" value="1" required <?=journeys_field($values,'privacy_ack')==='1'?'checked':''?>> I consent to private review of this request under the <a href="<?=e(url('/privacy'))?>">Privacy Policy</a>.</label>
<p><button class="desk-button primary" type="submit">Submit for review</button></p></form>
<p><a href="<?=e(url('/ubunifu'))?>">Return to Ubunifu programmes and pathways</a></p></div></section>
