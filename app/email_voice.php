<?php
declare(strict_types=1);

/** Recipient-focused copy for recorded events; no delivery or record mutation. */
function email_voice_booking_intro(string $event,bool $ownerNotice=false): string {
    if($ownerNotice)return match($event){
        'owner_review'=>'The booking briefing is ready for your review. Read the details before deciding whether to accept.',
        'owner_attention'=>'A booking document needs your attention. You can review it securely in your Portal.',
        default=>'A guest has updated a booking. Please review the details below before taking any further action.',
    };
    return match($event){
        'requested'=>'Thank you for making time to connect. My website has received your meeting request, and I appreciate your interest in a conversation.',
        'confirmed'=>'Thank you for arranging a time to talk. Our meeting is confirmed, and I look forward to our conversation.',
        'rescheduled'=>'There has been a change to our meeting time. Please check the updated details below. Thank you for your flexibility.',
        'reminder'=>'A quick reminder about our upcoming meeting. I look forward to speaking with you.',
        'declined'=>'Thank you for reaching out. I am sorry that I will not be able to meet at the requested time.',
        'late'=>'I am sorry for the delay and appreciate your patience. Please see the expected delay below.',
        default=>'I am sorry that our meeting has been cancelled. Thank you for your understanding.',
    };
}
function email_voice_program_intro(string $event): string {
    return match($event){
        'late'=>'I am sorry for the delay. Thank you for your patience while we get ready.',
        'rescheduled'=>'I wanted to let you know that the programme date or time has changed. Please check the revised details below.',
        default=>'I am sorry that this programme has been cancelled. I appreciate your interest and understanding.',
    };
}
function email_voice_contact_receipt(string $name,string $reference): string {
    return email_design('Thank you for getting in touch.','<p>I appreciate you taking the time to write to me. Your message has reached my website and is saved for review.</p><p style="padding:16px;background:#f3f1eb;border-left:3px solid #be955f"><strong>Your reference</strong><br>'.e($reference).'</p><p>If a response is needed, I will follow up using the contact details you provided. Please keep this reference if you write to me about the same enquiry.</p>',['name'=>$name,'preheader'=>'Your enquiry has been received.']);
}
function email_voice_subscription_confirmation(string $name,string $confirm,string $cancel,bool $preview=false): string {
    return email_design('One small step to stay connected','<p>Thank you for your interest in My Thoughts. I look forward to sharing new writing, Startup Journeys and practical reflections with you.</p><p>Please confirm your email so that I can stay in touch through my newsletter.</p>'.email_design_button('Confirm my subscription',$confirm).'<p>This link expires in 24 hours. You will receive newsletter editions only after you confirm.</p><p>If you did not ask to subscribe, you can ignore this email or <a href="'.e($cancel).'">cancel the request</a>.</p>'.($preview?'<p>This is a preview with no private subscriber token.</p>':''),['name'=>$name,'preheader'=>'Confirm your email to join My Thoughts.','footer'=>'<p>This email confirms a subscription request. <a href="'.e($cancel).'">Cancel this request</a> if it was not yours.</p>']);
}
function email_voice_guidance(): string {
    return 'When asked to draft a personal email for Waithaka Ndegwa, write in his first-person voice: warm, professional, natural and specific to the recipient. Open with the real reason for writing, give enough relevant context, use short paragraphs and a clear next step, and close with Warm regards. Avoid generic flattery, bureaucratic language, repetitive thanks and invented relationships, personal review or promises. Retain exact facts, dates, obligations, source links and any applicable consent or security information. Clearly distinguish a draft, an automatic website notice and a personally approved message. Never send or change a mailbox.';
}
