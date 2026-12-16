<?php
declare(strict_types=1);

/** A private, owner-reported observation. Never a provider event or permission to send. */
function newsletter_inbox_owner(int $actor): bool {
    return $actor>0 && function_exists('comm_config') && (int)(comm_config()['owner']??0)===$actor;
}
function newsletter_inbox_outcomes(): array {
    return ['inbox'=>'Found in inbox','spam'=>'Found in spam','other'=>'Found in another folder','missing'=>'Not found during this check'];
}
function newsletter_inbox_eligible(array $campaign,array $row): bool {
    $revision=(int)($campaign['scheduled_revision_id']??0);
    return $revision>0 && (int)$campaign['approved_revision_id']===$revision
        && (int)$row['campaign_id']===(int)$campaign['id'] && (int)$row['revision_id']===$revision
        && !empty($row['subscriber_id']) && !empty($row['email']) && !empty($row['accepted_at'])
        && in_array($row['status'],['accepted','delivered'],true)
        && hash_equals($row['email_hash'],newsletter_email_hash($row['email']));
}
function newsletter_inbox_key(int $campaignId,int $actor): string {
    return 'newsletter.inbox.'.$actor.'.'.$campaignId;
}
function newsletter_inbox_history(int $campaignId,int $actor): array {
    if(!newsletter_inbox_owner($actor))return [];
    return comm_get(newsletter_inbox_key($campaignId,$actor));
}
function newsletter_inbox_save(int $campaignId,int $actor,array $input): void {
    if(!newsletter_inbox_owner($actor))throw new NewsletterValidationException('Only the owner can record a mailbox check.');
    $outcome=$input['outcome']??null;
    if(($input['checked_mailbox']??null)!=='1'||!is_string($outcome)||!isset(newsletter_inbox_outcomes()[$outcome])){
        throw new NewsletterValidationException('Select an outcome and confirm you checked a mailbox you control.');
    }
    $deliveryId=newsletter_id($input['delivery_id']??null);
    $revisionId=newsletter_id($input['revision_id']??null);
    $key=newsletter_inbox_key($campaignId,$actor);
    comm_lock($key,static function()use($campaignId,$actor,$input,$deliveryId,$revisionId,$outcome,$key){
        db()->beginTransaction();
        try{
            if(!newsletter_inbox_owner($actor))throw new NewsletterConflictException('The workspace owner changed. Reload this report.');
            $history=comm_get($key);
            if(($input['version']??null)!==(string)count($history)){
                throw new NewsletterConflictException('Another check was recorded. Review the current results first.');
            }
            // Lock and recheck the actual snapshot. Never trust a posted address or delivery state.
            $q=db()->prepare('SELECT d.id,d.campaign_id,d.revision_id,d.subscriber_id,d.email_hash,d.accepted_at,d.status,s.email,c.approved_revision_id,c.scheduled_revision_id
                FROM newsletter_deliveries d JOIN newsletter_campaigns c ON c.id=d.campaign_id
                JOIN newsletter_subscribers s ON s.id=d.subscriber_id WHERE d.campaign_id=? AND d.id=? FOR UPDATE');
            $q->execute([$campaignId,$deliveryId]);
            $row=$q->fetch();
            if(!$row||(int)$row['revision_id']!==$revisionId||!newsletter_inbox_eligible(['id'=>$campaignId]+$row,$row)){
                throw new NewsletterConflictException('This delivery is no longer eligible. Check its current status and recipient.');
            }
            $history[]=['delivery'=>$deliveryId,'revision'=>$revisionId,'outcome'=>$outcome,'recorded_at'=>gmdate('Y-m-d H:i:s')];
            comm_put($key,$history);
            db()->commit();
        }catch(Throwable $error){
            if(db()->inTransaction())db()->rollBack();
            throw $error;
        }
    });
}
