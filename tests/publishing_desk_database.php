<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(getenv('WK_TEST_ALLOW_WRITES')!=='1')throw new RuntimeException('Explicit disposable database permission is required.');
require __DIR__.'/prepare.php';
$name='waithaka_test_desk_'.bin2hex(random_bytes(6)).'_test';
$dbSettings=wk_test_database_settings();wk_test_prepare($name,false);
$CONFIG=['app_env'=>'testing','base_url'=>'https://publishing-desk.example.com','timezone'=>'Africa/Nairobi','app_key'=>'test-only-'.str_repeat('z',48),'db'=>$dbSettings+['name'=>$name,'charset'=>'utf8mb4']];$APP_INSTALLED=true;
date_default_timezone_set('Africa/Nairobi');
require dirname(__DIR__).'/vendor/autoload.php';
foreach(['impact','writer_account','studio','media_centre','analytics','operations','media_storage','media_library','mail_feedback','integrations','journeys','journey_routes','newsletter','newsletter_routes','media_library_routes','publishing','publishing_routes','readiness','readiness_routes','editorial','editorial_routes','reader','reader_routes','founder_stories','founder_story_routes','discovery','discovery_routes','campaigns','campaign_routes','google_workspace','meetings','communication','communication_notifications','app_security','communication_mail','trusted_devices','planner','publishing_automation','workspace_reports','contact_experience','enterprises','microsoft_workspace','microsoft_actions','opportunities','opportunity_routes']as$module)require_once dirname(__DIR__).'/app/'.$module.'.php';
require_once dirname(__DIR__).'/app/publishing_desk.php';
require_once dirname(__DIR__).'/app/monthly_roundup.php';
set_error_handler(static function(int $severity,string $message,string $file,int $line):bool{if(error_reporting()&$severity)throw new ErrorException($message,0,$severity,$file,$line);return false;});
$checks=0;
function desk_test(bool $ok,string $message):void{global $checks;$checks++;if(!$ok)throw new RuntimeException($message);}
function desk_reject(callable $call,string $message):void{try{$call();}catch(InvalidArgumentException){desk_test(true,$message);return;}throw new RuntimeException('Expected rejection: '.$message);}
function desk_test_post(int $post,int $uid):void{$p=writer_post_by_id($post);$in=desk_post_input($p);$in['category_id']=(int)db()->query('SELECT id FROM categories ORDER BY id LIMIT 1')->fetchColumn();writer_save_post($in,$uid,false);}
function desk_action(string $id,string $action,array $extra,int $uid):array{$r=desk_get($id);return desk_update($id,['version'=>$r['version'],'action'=>$action]+$extra,$uid);}
function desk_test_view(string $file,array $data):string{extract($data,EXTR_SKIP);ob_start();try{include dirname(__DIR__).'/views/'.$file.'.php';return (string)ob_get_contents();}finally{ob_end_clean();}}
$pdo=db();$pdo->prepare('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)')->execute(['Desk fixture editor','desk-fixture@example.com',password_hash(bin2hex(random_bytes(12)),PASSWORD_DEFAULT)]);$uid=(int)$pdo->lastInsertId();
$cfg=comm_config();$cfg['owner']=$uid;comm_put('config',$cfg);
$base=['title'=>'Fixture social enterprise grant','organisation'=>'Fixture provider','summary'=>'A source-verified fixture for tests only.','description'=>'Applicants should follow the official provider instructions.','eligibility'=>'Registered social enterprises','countries'=>'Kenya','source_url'=>'https://example.org/official','apply_url'=>'https://example.org/apply','verified_on'=>date('Y-m-d'),'timezone'=>'Africa/Nairobi','type'=>'grant','verification_notes'=>'PRIVATE-EDITORIAL-NOTE','claims_evidence'=>'PRIVATE-EVIDENCE'];
$organic=desk_new($base,'opportunity',$uid);desk_test($organic['public']===null,'Creating a record is private.');desk_test_post((int)$organic['post_id'],$uid);
desk_reject(fn()=>desk_action($organic['id'],'publish',[],$uid),'No publication before approval.');
$organic=desk_action($organic['id'],'approve',['approval_ack'=>'1'],$uid);$organic=desk_action($organic['id'],'publish',[],$uid);
desk_test($organic['state']==='published'&&$organic['public_visible'],'Owner-approved organic opportunity publishes.');desk_test(!str_contains(json_encode($organic['public']),'PRIVATE-'),'Private evidence absent from public snapshot.');desk_test(str_starts_with(desk_path($organic),'/opportunities/'),'Canonical opportunity URL.');
desk_test(!roundup_desk_record_visible($organic),'Entity-only opportunity cannot be relinked through public monthly roundups.');
$publishedDigest=$organic['public']['digest'];$p=writer_post_by_id((int)$organic['post_id']);$in=desk_post_input($p);$in['content_html'].='<p>A private draft change.</p>';writer_save_post($in,$uid,false);
desk_test(desk_get($organic['id'])['public']['digest']===$publishedDigest,'Private edits leave public snapshot unchanged.');desk_reject(fn()=>desk_assert_publish(desk_get($organic['id'])),'Private edit invalidates exact approval.');
$organic=desk_action($organic['id'],'approve',['approval_ack'=>'1'],$uid);$organic=desk_action($organic['id'],'publish',[],$uid);$organic=desk_action($organic['id'],'close',['note'=>'Fixture closure'],$uid);desk_test(desk_closed($organic),'Closed archive has no active call to action.');
$organic=desk_action($organic['id'],'withdraw',['note'=>'Fixture withdrawal'],$uid);desk_test(!$organic['public_visible']&&$pdo->query('SELECT status FROM posts WHERE id='.(int)$organic['post_id'])->fetchColumn()==='draft','Withdrawal removes public/native publication.');
// Search integration uses a separate private disposable schema and native approvals.
$searchNeedle='WN-search-only-scholarship-'.bin2hex(random_bytes(4));$privateNeedle='WN-private-draft-'.bin2hex(random_bytes(4));
$searchFields=array_replace($base,['title'=>$searchNeedle,'summary'=>'Scholarship for individual Kenyan graduates.','description'=>'Open to individual graduates.','eligibility'=>'Individual Kenyan graduates may apply directly.','type'=>'scholarship','deadline_mode'=>'rolling']);
$searchRecord=desk_new($searchFields,'opportunity',$uid,null,true);desk_test_post((int)$searchRecord['post_id'],$uid);
desk_test(discovery_search($searchNeedle,1,'opportunity')['pagination']['total']===0,'Private individual draft is not searchable.');
desk_reject(fn()=>desk_action($searchRecord['id'],'approve',['approval_ack'=>'1'],$uid),'Individual eligibility requires its own approval.');
$searchRecord=desk_action($searchRecord['id'],'approve',['approval_ack'=>'1','person_eligible_ack'=>'1'],$uid);
$searchRecord=desk_action($searchRecord['id'],'publish',[],$uid);
desk_test(roundup_desk_record_visible($searchRecord),'Approved individual opportunity remains eligible for monthly roundups.');
$results=discovery_search($searchNeedle,1,'opportunity');
desk_test($results['pagination']['total']===1&&$results['counts']['all']===1&&$results['results'][0]['url']===url(desk_path($searchRecord)),'Approved individual opportunity is searchable at its canonical URL.');
desk_test(discovery_search($searchNeedle,1,'post')['pagination']['total']===0,'Opportunity is not mixed into My Thoughts.');
$draftPost=writer_post_by_id((int)$searchRecord['post_id']);$draftInput=desk_post_input($draftPost);$draftInput['content_html'].='<p>'.$privateNeedle.'</p>';writer_save_post($draftInput,$uid,false);
desk_test(discovery_search($privateNeedle)['pagination']['total']===0&&discovery_search($searchNeedle)['pagination']['total']===1,'Draft text stays private while approved snapshot remains searchable.');
desk_test(discovery_search('PRIVATE-EDITORIAL-NOTE',1,'opportunity')['pagination']['total']===0,'Private source notes never enter opportunity search.');
$bad=$searchRecord;$bad['public']['person_eligibility_approval']=str_repeat('0',64);
desk_test(discovery_opportunity_document($bad)===null,'Mismatched public scope proof cannot enter search.');
$bad=$searchRecord;$bad['public']['fields']['deadline']=time()-10;
desk_test(discovery_opportunity_document($bad)===null,'Expired individual listing cannot enter current search.');
$bad=$searchRecord;$bad['public']['fields']['sponsored']=true;
desk_test(discovery_opportunity_document($bad)===null,'Sponsored snapshot cannot enter organic opportunity search.');
$searchRecord=desk_action($searchRecord['id'],'withdraw',['note'=>'Search fixture withdrawal'],$uid);
desk_test(discovery_search($searchNeedle)['pagination']['total']===0,'Withdrawal removes search results immediately.');
// All payment and account data below are synthetic. No external provider is called.
$commercial=array_replace(desk_config(),['seller'=>'Fixture supplier','billing_email'=>'accounts@example.com','invoice_address'=>'Fixture address','bank_reference'=>'FIXTURE-ACCOUNT','bank_instructions'=>'Fixture instruction, not a real receiving account','billing_enabled'=>true,'providers'=>['bank'],'daily_cap'=>1]);comm_put('desk.config',$commercial);
foreach(['linkedin'=>'https://www.linkedin.com/in/fixture-editor','x'=>'https://x.com/fixture-editor']as$slug=>$profile)$pdo->prepare("UPDATE publishing_channels SET profile_url=?,delivery_method='manual' WHERE slug=?")->execute([$profile,$slug]);
$client=['name'=>'Fixture client','email'=>'client@example.com','business'=>'Fixture business'];
$sponsored=desk_new(array_replace($base,['title'=>'Fixture paid service feature','organisation'=>'Fixture business','purchase_url'=>'https://example.org/buy','sponsor_name'=>'Fixture business','offer'=>'A clearly described service.']),'sponsored',$uid,$client);desk_test_post((int)$sponsored['post_id'],$uid);
$_SESSION=[];$_SERVER['REQUEST_URI']='/write/desk/'.$sponsored['id'];
desk_reject(fn()=>desk_private($sponsored['id']),'Private workspace requires mailbox-bound session.');$_SESSION['desk_client'][$sponsored['id']]=['email'=>'wrong@example.com','until'=>time()+100];desk_reject(fn()=>desk_private($sponsored['id']),'Wrong mailbox rejected.');$_SESSION['desk_client'][$sponsored['id']]=['email'=>$client['email'],'until'=>time()+100];desk_test(desk_private($sponsored['id'])['id']===$sponsored['id'],'Correct client session opens only its record.');
$tmp=tempnam(sys_get_temp_dir(),'wn-desk-fixture-');$image=imagecreatetruecolor(1200,630);imagefill($image,0,0,imagecolorallocate($image,235,243,245));imagejpeg($image,$tmp,90);imagedestroy($image);
try{$asset=media_library_import($tmp,'fixture-banner.jpg',['title'=>'Fixture reviewed banner','visibility'=>'public','public_ack'=>1],$uid);}finally{unlink($tmp);}
$a=media_library_asset($asset);$sponsored=desk_get($sponsored['id']);$sponsored['creatives']['landscape']=['asset'=>$asset,'sha256'=>$a['sha256'],'url'=>$a['public_url'],'alt'=>'Synthetic editorial test illustration.','width'=>1200,'height'=>630,'ai_generated'=>false];$sponsored=desk_store($sponsored,'fixture_creative',(string)$uid);
desk_reject(fn()=>commercial_assert_suitable($sponsored,writer_post_by_id((int)$sponsored['post_id'])),'New commercial content needs an explicit suitability decision.');
commercial_review_save($sponsored['id'],['version'=>$sponsored['version'],'material_hash'=>commercial_material_hash($sponsored,writer_post_by_id((int)$sponsored['post_id'])),'advertising_category'=>'enterprise','decision'=>'approved','review_note'=>'Synthetic fixture evidence and rights reviewed.','editorial_ack'=>'1'],$uid);$sponsored=desk_get($sponsored['id']);
$first=(new DateTimeImmutable('+5 days'))->setTime(9,0)->format('Y-m-d\TH:i');
$o=desk_quote($sponsored['id'],['version'=>$sponsored['version'],'package'=>'weekly','channel_one'=>'linkedin','channel_two'=>'x','campaign_start'=>$first,'visibility_days'=>'365'],$uid);desk_test($o['quote']['posts']===8&&count($o['times'])===4,'Exact four two-account rounds.');desk_test($o['quote']['original_schedule']===$o['times'],'Accepted contract includes its original dates.');desk_test(($o['quote']['payer']['name']??'')===$sponsored['client']['business'],'Accepted quote freezes the billed organisation.');
$before=(int)$pdo->query('SELECT COUNT(*) FROM contributions')->fetchColumn();
desk_reject(fn()=>desk_checkout($o['id'],'bank',$client['email']),'No payment before terms.');
$sponsored=desk_get($sponsored['id']);desk_reject(fn()=>desk_client_action($sponsored['id'],['version'=>$sponsored['version'],'action'=>'accept_quote','order'=>$o['id'],'terms_ack'=>'1','quote_hash'=>$o['quote']['hash']],'other@example.com'),'Another client cannot accept quote.');
desk_client_action($sponsored['id'],['version'=>$sponsored['version'],'action'=>'accept_quote','order'=>$o['id'],'terms_ack'=>'1','quote_hash'=>$o['quote']['hash']],$client['email']);
$url=desk_checkout($o['id'],'bank',$client['email']);desk_test(str_contains($url,'/client/workspace/'),'Bank checkout remains private.');
desk_reject(fn()=>desk_bank_verify($o['id'],['bank_ack'=>'1','transaction'=>'FIXTURE-TX','currency'=>'KES','amount'=>'1.00'],$uid),'Bank mismatch cannot become paid.');
desk_bank_verify($o['id'],['bank_ack'=>'1','transaction'=>'FIXTURE-TX','currency'=>'KES','amount'=>'18000.00'],$uid);$o=desk_order($o['id']);desk_test($o['state']==='paid','Exact bank statement proof confirms fixture order.');
$paidAt=$o['paid_at'];$receiptCount=(int)$pdo->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn();desk_settle($o,$o['proof']);desk_test(desk_order($o['id'])['paid_at']===$paidAt&&(int)$pdo->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===$receiptCount,'Reconciliation is idempotent.');
$sponsored=desk_get($sponsored['id']);desk_reject(fn()=>desk_action($sponsored['id'],'approve',['approval_ack'=>'1'],$uid),'Owner cannot bypass client review.');
$sponsored=desk_action($sponsored['id'],'invite',[],$uid);$post=writer_post_by_id((int)$sponsored['post_id']);$digest=desk_digest($sponsored,$post);
desk_client_action($sponsored['id'],['version'=>$sponsored['version'],'action'=>'approve','approval_ack'=>'1','digest'=>$digest],$client['email']);$sponsored=desk_action($sponsored['id'],'approve',['approval_ack'=>'1'],$uid);$sponsored=desk_action($sponsored['id'],'publish',[],$uid);
desk_test($sponsored['fields']['sponsored']&&$sponsored['state']==='published','Payment plus both approvals permit publication.');desk_test((int)$pdo->query('SELECT COUNT(*) FROM contributions')->fetchColumn()===$before,'No commercial order becomes a contribution.');
$record=$sponsored;$record['fields']=$record['public']['fields'];$post=$record['public']['article'];$html=desk_test_view('desk/article',['record'=>$record,'post'=>$post,'preview'=>false]);desk_test(str_contains($html,'Sponsored feature')&&str_contains($html,'rel="sponsored noopener noreferrer"')&&!str_contains($html,'Support My Thoughts')&&!str_contains($html,'/contribute'),'Paid disclosure without contribution requests.');
desk_prepare_campaign($sponsored['id'],$o['id'],$uid);$o=desk_order($o['id']);desk_test(count($o['campaign'])===4,'Four drafts, one website article.');
$packages=(int)$pdo->query('SELECT COUNT(*) FROM publishing_packages')->fetchColumn();desk_prepare_campaign($sponsored['id'],$o['id'],$uid);desk_test((int)$pdo->query('SELECT COUNT(*) FROM publishing_packages')->fetchColumn()===$packages,'Preparation idempotent.');
desk_reject(fn()=>desk_schedule_campaign($o['id'],$uid),'Every social revision needs approval.');
foreach($o['campaign']as$round){$pkg=publishing_package((int)$round['package']);$draft=publishing_decode($pkg['draft_json']);foreach(['linkedin','x']as$slug)desk_test(str_starts_with($draft['variants'][$slug]['text'],'Sponsored feature · Fixture business'),'Every channel starts with disclosure.');publishing_approve((int)$pkg['id'],(int)$pkg['draft_version'],$uid);}
desk_test(desk_schedule_campaign($o['id'],$uid)===8,'Eight approved jobs scheduled.');desk_test(desk_schedule_campaign($o['id'],$uid)===0,'Scheduling replay cannot create duplicate jobs.');desk_delivery_guard();desk_test((int)$pdo->query("SELECT COUNT(*) FROM publishing_jobs WHERE status='scheduled'")->fetchColumn()===8,'Valid paid jobs pass the delivery guard.');
desk_order_adjust($o['id'],['action'=>'pause','note'=>'Fixture pause'],$uid);desk_reject(fn()=>desk_assert_publish(desk_get($sponsored['id']),desk_order($o['id'])),'Paused paid order cannot release.');desk_test((int)$pdo->query("SELECT COUNT(*) FROM publishing_jobs WHERE status='cancelled'")->fetchColumn()===8,'Pause cancels local unsent jobs.');desk_order_adjust($o['id'],['action'=>'resume'],$uid);
$next=(new DateTimeImmutable('+35 days'))->setTime(9,0)->format('Y-m-d\TH:i');desk_propose_schedule($o['id'],['new_start'=>$next,'note'=>'Client-approved fixture replacement'],$uid);$o=desk_order($o['id']);desk_test($o['paused']&&count($o['schedule_proposal']['indices'])===4,'Replacement dates require agreement.');
desk_reject(fn()=>desk_accept_schedule($o['id'],'wrong@example.com',$o['schedule_proposal']['hash']),'Only contracted client accepts replacement.');desk_accept_schedule($o['id'],$client['email'],$o['schedule_proposal']['hash']);$o=desk_order($o['id']);desk_test(!$o['paused']&&!$o['campaign']&&$o['quote']['posts']===8&&$o['paid_at']===$paidAt,'Rescheduling does not charge again or change deliverables.');
desk_reject(fn()=>desk_replaceable_round([['status'=>'published'],['status'=>'failed']]),'Partial rounds cannot be duplicated.');desk_reject(fn()=>desk_replaceable_round([['status'=>'ambiguous']]),'Uncertain outcomes block replacements.');
$sponsored=desk_get($sponsored['id']);$post=writer_post_by_id((int)$sponsored['post_id']);$orders=array_map('desk_order',$sponsored['orders']);$report=desk_campaign_report($sponsored);
foreach(['desk/client'=>['r'=>$sponsored,'post'=>$post,'orders'=>$orders,'report'=>$report,'error'=>''],'write/desk_edit'=>['record'=>$sponsored,'kind'=>'sponsored','values'=>desk_edit_fields($sponsored['fields']),'post'=>$post,'orders'=>$orders,'report'=>$report,'error'=>''],'write/desk_settings'=>['cfg'=>desk_config(),'error'=>''],'write/desk_index'=>['items'=>[$sponsored],'orders'=>$orders,'billing'=>false]]as$view=>$data)desk_test(strlen(desk_test_view($view,$data))>100,'Template renders without warnings: '.$view);
desk_client_action($sponsored['id'],['version'=>$sponsored['version'],'action'=>'cancel','note'=>'Fixture cancellation'],$client['email']);desk_test(desk_order($o['id'])['paused'],'Client cancellation pauses future delivery.');$_sitemap=desk_sitemap();desk_test(count($_sitemap)>=4,'Sitemap contains restored Opportunities plus public sponsored/core routes.');desk_test((bool)array_filter($_sitemap,static fn($e)=>(string)parse_url($e['loc']??'',PHP_URL_PATH)==='/opportunities'),'Publishing sitemap contains the restored Opportunities root.');
$notices=comm_records('desk.mail',4000);desk_test(count($notices)>=3,'Access and receipt notices are registered for scoped delivery.');
require_once dirname(__DIR__).'/app/ubunifu_personal_opportunities_release.php';
$transfer=ubunifu_personal_release_catalog();
desk_test(count($transfer['classifications'])===73&&count($transfer['entries'])===10,'Entire audited source inventory accounted for and exact ten reviewed targets.');
$transferBeforeMail=(int)$pdo->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn();
$transferBeforeJobs=(int)$pdo->query('SELECT COUNT(*) FROM publishing_jobs')->fetchColumn();
$transferReport=ubunifu_personal_release_import($uid);
desk_test(count($transferReport)===13,'Ten reviewed entries and three pre-existing destination checks accounted for.');
$transferStates=array_column($transferReport,'state','slug');
foreach($transfer['entries']as$e){
    if(gmdate('Y-m-d')>$transfer['review_through']||ubunifu_personal_expired($e))continue;
    desk_test(($transferStates[$e['slug']]??'')==='published','New reviewed fixture published: '.$e['slug']);
    $r=ubunifu_personal_existing($e,desk_all());
    desk_test($r!==null&&opportunity_person_public_approval($r)&&$r['public']['fields']['deadline_date']===$e['deadline_date'],'Native exact individual approval and date-only deadline retained: '.$e['slug']);
    desk_test(post_by_slug($r['slug'])===null,'Transfer remains outside My Thoughts.');
}
$transferCount=(int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
ubunifu_personal_release_import($uid);
desk_test((int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn()===$transferCount,'Repeated releases cannot create duplicate listings.');
desk_test((int)$pdo->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===$transferBeforeMail&&(int)$pdo->query('SELECT COUNT(*) FROM publishing_jobs')->fetchColumn()===$transferBeforeJobs,'Website-only transfer creates no mail or social publishing jobs.');
restore_error_handler();echo 'Publishing desk database: '.$checks.' assertions passed in fresh disposable schema '.$name.".\n";
