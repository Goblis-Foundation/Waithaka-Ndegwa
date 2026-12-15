<?php
declare(strict_types=1);

/** Durable outbox: enqueueing is not a claim that an email has been delivered. */
function email_safe_headers(array $headers): array {
    $safe=[];
    foreach($headers as$name=>$value){
        if(!is_string($name)||!is_string($value)||!in_array($name,['List-Unsubscribe','List-Unsubscribe-Post','Reply-To'],true)||strlen($value)>2000||preg_match('/[\r\n\x00]/',$value))throw new InvalidArgumentException('Invalid email header.');
        if($name==='Reply-To'){
            if(!filter_var($value,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Invalid reply address.');
        }elseif($name==='List-Unsubscribe'){
            if(!preg_match('~\A<(https?://[^<>\s]+)>\z~',$value,$match)||!filter_var($match[1],FILTER_VALIDATE_URL))throw new InvalidArgumentException('Invalid unsubscribe URL.');
            $parts=parse_url($match[1]);
            if(isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])||(($parts['scheme']??'')!=='https'&&app_config('app_env')!=='testing'))throw new InvalidArgumentException('Unsubscribe URLs require HTTPS.');
        }elseif($value!=='List-Unsubscribe=One-Click')throw new InvalidArgumentException('Invalid one-click header.');
        $safe[$name]=$value;
    }
    if(isset($safe['List-Unsubscribe-Post'])&&!isset($safe['List-Unsubscribe']))throw new InvalidArgumentException('A one-click header needs its unsubscribe URL.');
    return $safe;
}
function enqueue_email(string $to,string $subject,string $html,string $dedupeKey,array $headers=[]): int {
    if (!filter_var($to,FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/',$to.$subject) || $dedupeKey==='') throw new InvalidArgumentException('Invalid email request.');
    if (mb_strlen($subject)>250 || strlen($html)>500000) throw new InvalidArgumentException('Email is too large.');
    if(!str_contains($html,'<body data-email-design="waithaka-v1"'))$html=email_design($subject,$html);
    $payload=encrypt_secret(json_encode(['to'=>$to,'subject'=>$subject,'html'=>$html,'dedupe_key'=>$dedupeKey,'headers'=>email_safe_headers($headers)],JSON_THROW_ON_ERROR));
    $q=db()->prepare('INSERT INTO email_outbox(dedupe_key,payload) VALUES(?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
    $q->execute([hash('sha256',$dedupeKey),$payload]);return (int)db()->lastInsertId();
}
function email_transport_ready(): bool {
    $type=app_config('mail.transport','disabled');
    $from=app_config('mail.from','');
    if (!filter_var($from,FILTER_VALIDATE_EMAIL)) return false;
    return ($type==='ses' && class_exists(\Aws\SesV2\SesV2Client::class) && app_config('mail.ses_region',app_config('aws_region')))
        || ($type==='smtp' && class_exists(\PHPMailer\PHPMailer\PHPMailer::class) && app_config('mail.smtp_host'));
}
function email_ses_arguments(array $payload,string $deliveryKey): array {
    $from=(string)app_config('mail.from'); $name=(string)app_config('mail.from_name','Waithaka Ndegwa');
    if(!filter_var($from,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$name.$from))throw new InvalidArgumentException('Invalid configured email sender.');
    $text=email_design_text($payload['html']);
    $formatter=new \PHPMailer\PHPMailer\PHPMailer(true);$formatter->CharSet='UTF-8';
    $args=['FromEmailAddress'=>$formatter->addrFormat([$from,$name]),'Destination'=>['ToAddresses'=>[$payload['to']]],'Content'=>['Simple'=>[
        'Subject'=>['Data'=>$payload['subject'],'Charset'=>'UTF-8'], 'Body'=>['Html'=>['Data'=>$payload['html'],'Charset'=>'UTF-8'],'Text'=>['Data'=>$text,'Charset'=>'UTF-8']]]],
        'EmailTags'=>[['Name'=>'delivery-key','Value'=>$deliveryKey]]];
    foreach(email_safe_headers($payload['headers']??[])as$header=>$value){if($header==='Reply-To')$args['ReplyToAddresses']=[$value];else $args['Content']['Simple']['Headers'][]=['Name'=>$header,'Value'=>$value];}
    if (app_config('mail.ses_configuration_set')) $args['ConfigurationSetName']=app_config('mail.ses_configuration_set');
    if (!isset($args['ReplyToAddresses'])&&filter_var(app_config('mail.reply_to',''),FILTER_VALIDATE_EMAIL)) $args['ReplyToAddresses']=[app_config('mail.reply_to')];
    return $args;
}
function email_deliver(array $payload,string $deliveryKey): string {
    $from=(string)app_config('mail.from'); $name=(string)app_config('mail.from_name','Waithaka Ndegwa');
    $text=email_design_text($payload['html']);
    if (app_config('mail.transport')==='ses') {
        $client=new \Aws\SesV2\SesV2Client(['version'=>'2019-09-27','region'=>app_config('mail.ses_region',app_config('aws_region')),'retries'=>0,'http'=>['connect_timeout'=>5,'timeout'=>25]]);
        $args=email_ses_arguments($payload,$deliveryKey);
        return (string)$client->sendEmail($args)['MessageId'];
    }
    if (app_config('mail.transport')!=='smtp') throw new RuntimeException('Email delivery is disabled.');
    $mail=new \PHPMailer\PHPMailer\PHPMailer(true); $mail->isSMTP();
    $mail->Host=(string)app_config('mail.smtp_host'); $mail->Port=(int)app_config('mail.smtp_port',587);
    $security=(string)app_config('mail.smtp_encryption','tls');
    if (!in_array($security,['tls','ssl'],true)) throw new RuntimeException('SMTP requires TLS.');
    $mail->SMTPSecure=$security; $mail->SMTPAuth=(string)app_config('mail.smtp_username','')!=='';
    $helo=trim((string)app_config('mail.smtp_helo',''));
    if($helo!==''){if(!preg_match('/\A(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/i',$helo))throw new RuntimeException('SMTP HELO is invalid.');$mail->Helo=$helo;}
    $mail->Username=(string)app_config('mail.smtp_username',''); $mail->Password=(string)app_config('mail.smtp_password','');
    $mail->Timeout=25; $mail->CharSet='UTF-8';$mail->setFrom($from,$name);$mail->addAddress($payload['to']);
    $reply=email_safe_headers($payload['headers']??[])['Reply-To']??app_config('mail.reply_to','');
    if (filter_var($reply,FILTER_VALIDATE_EMAIL)) $mail->addReplyTo($reply);
    $mail->MessageID='<'.$deliveryKey.'@'.substr(strrchr($from,'@'),1).'>';
    foreach(email_safe_headers($payload['headers']??[])as$header=>$value)if($header!=='Reply-To')$mail->addCustomHeader($header,$value);
    $mail->isHTML(true);$mail->Subject=$payload['subject'];$mail->Body=$payload['html'];$mail->AltBody=$text;
    $mail->send();return $mail->getLastMessageID();
}
/** Repair dependent records from durable provider acknowledgements without resending. */
function email_reconcile_delivery_state(?array $onlyIds=null): void {
    $scope='';if($onlyIds!==null){$ids=array_values(array_filter(array_map('intval',$onlyIds),static fn($id)=>$id>0));if(!$ids)return;$scope=' AND e.id IN ('.implode(',',$ids).')';}
    // The hash column is ASCII; source identifiers have a different Unicode collation.
    db()->exec("UPDATE contact_messages c JOIN email_outbox e ON BINARY e.dedupe_key=BINARY SHA2(CONCAT('contact:',c.reference),256) SET c.email_sent=1 WHERE c.email_sent=0 AND e.status='sent'".$scope);
    db()->exec("UPDATE publishing_jobs j JOIN email_outbox e ON BINARY e.dedupe_key=BINARY SHA2(CONCAT('publishing:',j.job_key),256) SET j.status='reminder_sent',j.last_error=NULL WHERE j.status='reminder_queued' AND e.status='sent'".$scope);
    db()->exec("UPDATE publishing_jobs j JOIN email_outbox e ON BINARY e.dedupe_key=BINARY SHA2(CONCAT('publishing:',j.job_key),256) SET j.status='assisted',j.last_error='Reminder delivery is unconfirmed. Complete the task in the platform and record its URL.' WHERE j.status='reminder_queued' AND e.status='ambiguous'".$scope);
    if($onlyIds===null&&function_exists('newsletter_email_reconcile'))newsletter_email_reconcile();
}
function email_acknowledgement_dependents(int $id,string $providerId,array $payload): void {
    if (str_starts_with($payload['dedupe_key'],'contact:')) db()->prepare('UPDATE contact_messages SET email_sent=1 WHERE reference=?')->execute([substr($payload['dedupe_key'],8)]);
    if (str_starts_with($payload['dedupe_key'],'publishing:')) db()->prepare("UPDATE publishing_jobs SET status='reminder_sent',last_error=NULL WHERE job_key=? AND status='reminder_queued'")->execute([substr($payload['dedupe_key'],11)]);
    if(function_exists('newsletter_email_acknowledged'))newsletter_email_acknowledged($payload['dedupe_key'],$id,$providerId);
}
function email_record_acknowledgement(int $id,string $providerId,array $payload): void {
    db()->beginTransaction();
    try {
        db()->prepare("UPDATE email_outbox SET status='sent',sent_at=NOW(),provider_id=?,error_code=NULL WHERE id=?")->execute([mb_substr($providerId,0,255),$id]);
        email_acknowledgement_dependents($id,$providerId,$payload);
        db()->commit();
    } catch(Throwable $e) { if(db()->inTransaction())db()->rollBack();throw $e; }
}
function email_work(int $limit=10,?callable $testTransport=null,?array $onlyOutboxIds=null): array {
    if ($testTransport && app_config('app_env')!=='testing') throw new RuntimeException('Test transport is disabled.');
    $scope='';if($onlyOutboxIds!==null){$onlyOutboxIds=array_values(array_unique(array_filter(array_map('intval',$onlyOutboxIds),static fn($id)=>$id>0)));if(!$onlyOutboxIds)return ['enabled'=>false,'sent'=>0,'ambiguous'=>0,'bookkeeping_pending'=>0,'suppressed'=>0,'deferred'=>0];$scope=' AND id IN ('.implode(',',$onlyOutboxIds).')';}
    // A crashed worker may have sent already; never automatically resend uncertain email.
    db()->exec("UPDATE email_outbox SET status='ambiguous',error_code='worker_interrupted' WHERE status='sending' AND claimed_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE)".$scope);
    email_reconcile_delivery_state($onlyOutboxIds);
    $enabled=(bool)$testTransport || email_transport_ready();
    $stats=['enabled'=>$enabled,'sent'=>0,'ambiguous'=>0,'bookkeeping_pending'=>0,'suppressed'=>0,'deferred'=>0];
    if (!$enabled) return $stats;
    for ($i=0;$i<max(1,min(100,$limit));$i++) {
        db()->beginTransaction();
        try {
            $row=db()->query("SELECT * FROM email_outbox WHERE status='pending' AND available_at<=NOW()".$scope." ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED")->fetch();
            if (!$row) { db()->commit();break; }
            db()->prepare("UPDATE email_outbox SET status='sending',claimed_at=NOW(),attempts=attempts+1 WHERE id=?")->execute([$row['id']]);db()->commit();
        } catch(Throwable $e) { if(db()->inTransaction())db()->rollBack();throw $e; }
        $payload=null;$publishLock=false;$providerId=null;$recipientLock=false;$newsletterGate=null;$readerGate=null;$confirmationSubscriber=null;
        try {
            $payload=json_decode(decrypt_secret($row['payload']),true,512,JSON_THROW_ON_ERROR);
            if(function_exists('email_recipient_lock')){
                $recipientLock=email_recipient_lock((string)$payload['to']);
                if(!$recipientLock){
                    db()->prepare("UPDATE email_outbox SET status='pending',claimed_at=NULL,attempts=GREATEST(attempts-1,0),available_at=DATE_ADD(NOW(),INTERVAL 1 MINUTE) WHERE id=?")->execute([$row['id']]);$stats['deferred']++;continue;
                }
                if(email_address_suppressed((string)$payload['to'])){
                    db()->prepare("UPDATE email_outbox SET status='suppressed',error_code='recipient_suppressed' WHERE id=?")->execute([$row['id']]);$stats['suppressed']++;continue;
                }
            }
            if((str_starts_with($payload['dedupe_key'],'contact:')||str_starts_with($payload['dedupe_key'],'contact-receipt:'))&&(!function_exists('contact_guard_outbox_allowed')||!contact_guard_outbox_allowed($payload['dedupe_key'],$payload))){
                db()->prepare("UPDATE email_outbox SET status='pending',claimed_at=NULL,attempts=GREATEST(attempts-1,0),available_at=DATE_ADD(NOW(),INTERVAL 1 HOUR),error_code='contact_owner_review' WHERE id=?")->execute([$row['id']]);$stats['deferred']++;continue;
            }
            if(str_starts_with($payload['dedupe_key'],'opportunity:')&&function_exists('opportunity_email_gate')&&!opportunity_email_gate($payload['dedupe_key'],$payload,(int)$row['id'])){
                db()->prepare("UPDATE email_outbox SET status='suppressed',error_code='opportunity_link_obsolete' WHERE id=?")->execute([$row['id']]);$stats['suppressed']++;continue;
            }
            if(str_starts_with($payload['dedupe_key'],'newsletter-lifecycle:')){
                $identity=newsletter_lifecycle_identity($payload['dedupe_key']);
                if($identity){newsletter_subscriber_lock($identity['id'],5);$confirmationSubscriber=$identity['id'];}
                if(!$identity||!newsletter_lifecycle_deliverable($payload['dedupe_key'],(string)$payload['to'])){
                    db()->prepare("UPDATE email_outbox SET status='suppressed',error_code='subscription_notice_obsolete' WHERE id=?")->execute([$row['id']]);$stats['suppressed']++;continue;
                }
            }
            if(str_starts_with($payload['dedupe_key'],'newsletter-campaign:') && function_exists('newsletter_email_gate')){
                $newsletterGate=newsletter_email_gate($payload['dedupe_key'],$payload,(int)$row['id']);
                if($newsletterGate['action']==='defer'){
                    db()->prepare("UPDATE email_outbox SET status='pending',claimed_at=NULL,attempts=GREATEST(attempts-1,0),available_at=DATE_ADD(NOW(),INTERVAL 1 MINUTE),error_code=? WHERE id=?")->execute([$newsletterGate['reason'],$row['id']]);$stats['deferred']++;continue;
                }
                if($newsletterGate['action']!=='send'){
                    db()->prepare("UPDATE email_outbox SET status='suppressed',error_code=? WHERE id=?")->execute([$newsletterGate['reason'],$row['id']]);$stats['suppressed']++;continue;
                }
            }
            if(str_starts_with($payload['dedupe_key'],'reader-link:') && function_exists('reader_email_gate')){
                $readerGate=reader_email_gate($payload['dedupe_key'],$payload,(int)$row['id']);
                if($readerGate['action']==='defer'){
                    db()->prepare("UPDATE email_outbox SET status='pending',claimed_at=NULL,attempts=GREATEST(attempts-1,0),available_at=DATE_ADD(NOW(),INTERVAL 1 MINUTE),error_code=? WHERE id=?")->execute([$readerGate['reason'],$row['id']]);$stats['deferred']++;continue;
                }
                if($readerGate['action']!=='send'){
                    db()->prepare("UPDATE email_outbox SET status='suppressed',error_code=? WHERE id=?")->execute([$readerGate['reason'],$row['id']]);$stats['suppressed']++;continue;
                }
            }
            if(str_starts_with($payload['dedupe_key'],'newsletter-confirm:') && function_exists('newsletter_subscriber_lock')){
                $q=db()->prepare("SELECT subscriber_id FROM newsletter_tokens WHERE purpose='confirm' AND token_hash=?");$q->execute([substr($payload['dedupe_key'],19)]);$confirmationId=(int)$q->fetchColumn();
                if($confirmationId){newsletter_subscriber_lock($confirmationId,5);$confirmationSubscriber=$confirmationId;}
            }
            if (str_starts_with($payload['dedupe_key'],'newsletter-confirm:') && function_exists('newsletter_confirmation_deliverable') && !newsletter_confirmation_deliverable($payload['dedupe_key'],(string)$payload['to'])) {
                db()->prepare("UPDATE email_outbox SET status='suppressed',error_code='confirmation_obsolete' WHERE id=?")->execute([$row['id']]);
                continue;
            }
            if (str_starts_with($payload['dedupe_key'],'publishing:')) {
                $publishLock=(int)db()->query("SELECT GET_LOCK('waithaka_publishing_worker',0)")->fetchColumn()===1;
                if (!$publishLock) {
                    db()->prepare("UPDATE email_outbox SET status='pending',claimed_at=NULL,attempts=GREATEST(attempts-1,0),available_at=DATE_ADD(NOW(),INTERVAL 1 MINUTE) WHERE id=?")->execute([$row['id']]);
                    continue;
                }
                $q=db()->prepare('SELECT j.status,r.snapshot_json FROM publishing_jobs j JOIN publishing_revisions r ON r.id=j.revision_id WHERE j.job_key=?');$q->execute([substr($payload['dedupe_key'],11)]);$job=$q->fetch();
                if (!$job || $job['status']!=='reminder_queued') {
                    db()->prepare("UPDATE email_outbox SET status='suppressed',error_code='publishing_task_obsolete' WHERE id=?")->execute([$row['id']]);continue;
                }
                $snapshot=json_decode($job['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
                if (!empty($snapshot['source_post_id'])) {
                    $q=db()->prepare("SELECT 1 FROM posts p WHERE p.id=? AND ".published_where());$q->execute([(int)$snapshot['source_post_id']]);
                    if (!$q->fetchColumn()) {
                        db()->prepare("UPDATE email_outbox SET status='suppressed',error_code='source_not_public' WHERE id=?")->execute([$row['id']]);
                        db()->prepare("UPDATE publishing_jobs SET status='failed',last_error='Source article is no longer public. Review before sharing.' WHERE job_key=?")->execute([substr($payload['dedupe_key'],11)]);continue;
                    }
                }
            }
            // Preserve the approved bytes and source decisions. Do not release
            // a stored retired wrapper or silently regenerate the message.
            if(email_design_retired_wrapper((string)$payload['html'])){
                db()->prepare("UPDATE email_outbox SET status='pending',claimed_at=NULL,attempts=GREATEST(attempts-1,0),available_at=DATE_ADD(NOW(),INTERVAL 1 DAY),error_code='retired_email_brand' WHERE id=?")->execute([$row['id']]);$stats['deferred']++;continue;
            }
            $providerId=$testTransport?$testTransport($payload,$row['dedupe_key']):email_deliver($payload,$row['dedupe_key']);
            if (!$providerId) throw new RuntimeException('No provider acknowledgement.');
            email_record_acknowledgement((int)$row['id'],(string)$providerId,$payload);
            $stats['sent']++;
        } catch(Throwable $e) {
            if ($providerId) {
                // A successful send must not become an uncertain send because local bookkeeping failed.
                // Reconciliation above repairs dependent records on the next worker invocation.
                try { db()->prepare("UPDATE email_outbox SET status='sent',sent_at=COALESCE(sent_at,NOW()),provider_id=?,error_code='bookkeeping_pending' WHERE id=?")->execute([mb_substr((string)$providerId,0,255),$row['id']]); }
                catch(Throwable $recordError) { error_log('Email outbox '.(int)$row['id'].' was acknowledged but its database record could not be saved. Reconcile provider records; do not resend.'); }
                $stats['sent']++;$stats['bookkeeping_pending']++;
                error_log('Email outbox '.(int)$row['id'].' acknowledgement received; dependent bookkeeping requires reconciliation.');
                continue;
            }
            db()->prepare("UPDATE email_outbox SET status='ambiguous',error_code='delivery_unconfirmed' WHERE id=?")->execute([$row['id']]);$stats['ambiguous']++;
            if (isset($payload['dedupe_key']) && str_starts_with($payload['dedupe_key'],'publishing:')) db()->prepare("UPDATE publishing_jobs SET status='assisted',last_error='Email reminder delivery is unconfirmed. Complete this task in the platform and record its URL.' WHERE job_key=? AND status='reminder_queued'")->execute([substr($payload['dedupe_key'],11)]);
            error_log('Email outbox '.(int)$row['id'].' delivery unconfirmed; inspect provider delivery logs before retrying.');
        } finally {
            if ($publishLock) db()->query("SELECT RELEASE_LOCK('waithaka_publishing_worker')");
            if($confirmationSubscriber)newsletter_subscriber_unlock($confirmationSubscriber);
            if($newsletterGate!==null)newsletter_email_unlock($newsletterGate);
            if($readerGate!==null)reader_email_unlock($readerGate);
            if($recipientLock)email_recipient_unlock((string)$payload['to']);
        }
    }
    if(function_exists('newsletter_email_reconcile'))newsletter_email_reconcile();
    return $stats;
}
function publishing_send_reminder(array $job,array $snapshot): bool {
    $to='';$recipientName='Waithaka';
    if (!empty($job['created_by'])) {$q=db()->prepare('SELECT email,name FROM users WHERE id=? AND is_active=1');$q->execute([(int)$job['created_by']]);$owner=$q->fetch();if($owner){$to=(string)$owner['email'];$recipientName=(string)$owner['name'];}}
    if (!$to) $to=(string)setting('contact.recipient','');
    if (!filter_var($to,FILTER_VALIDATE_EMAIL)) return false;
    $dest=json_decode((string)($job['destination_json']??'{}'),true)?:[];$slug=(string)($dest['slug']??'');
    $variant=$snapshot['variants'][$slug]??[];
    $html='<p>A publishing task is ready for '.e($dest['name']??$slug).'.</p><h2>'.e($snapshot['title']??'Weekly update').'</h2><p>'.nl2br(e($variant['text']??'')).'</p><p><a href="'.e(url('/write/publishing')).'">Review the approved copy in Writer</a></p><p>This reminder does not mean that the social post has been published. Complete the platform steps and record its URL in Writer.</p>';
    $html=email_design('Your publishing task is ready.',$html,['name'=>$recipientName,'kind'=>'internal']);
    $id=enqueue_email($to,'Publishing task ready · '.mb_substr($snapshot['title']??'Weekly update',0,150),$html,'publishing:'.$job['job_key']);
    $q=db()->prepare('SELECT status FROM email_outbox WHERE id=?');$q->execute([$id]);
    // A deduplicated sent/ambiguous/suppressed row is not a new queued reminder.
    return in_array($q->fetchColumn(),['pending','sending'],true);
}
function app_extension_route(string $path): bool {
    foreach(['founder_story_dispatch','reader_dispatch','editorial_dispatch','discovery_dispatch','campaign_dispatch','newsletter_dispatch','media_library_dispatch','readiness_dispatch','mail_feedback_dispatch'] as $handler)if(function_exists($handler)&&$handler($path))return true;
    if (function_exists('journeys_dispatch') && journeys_dispatch($path)) return true;
    return function_exists('publishing_dispatch') && publishing_dispatch($path);
}
function app_sitemap_entries(): array {
    $entries=[];
    foreach(['journeys_sitemap_entries','editorial_sitemap_entries','social_ops_sitemap_entries']as$handler)if(function_exists($handler))$entries=array_merge($entries,$handler());
    return $entries;
}


