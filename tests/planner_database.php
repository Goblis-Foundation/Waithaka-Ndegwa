<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('APP_ENV')!=='testing')exit(2);
require __DIR__.'/prepare.php';$settings=wk_test_database_settings();$database=(string)(getenv('DB_DATABASE')?:getenv('WK_TEST_DB_NAME'));wk_test_assert_database_name($database);
$CONFIG=['app_env'=>'testing','base_url'=>'https://www.waithakandegwa.com','app_key'=>'local-planner-fixture-not-production','db'=>$settings+['name'=>$database]];
$APP_INSTALLED=true;
foreach(['functions','reader','operations','publishing','communication','communication_notifications','app_security','trusted_devices','planner','workspace_reports']as$m)require dirname(__DIR__).'/app/'.$m.'.php';
function pd(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function px(callable $fn):void{try{$fn();}catch(InvalidArgumentException|RuntimeException){return;}throw new LogicException('Expected rejected operation.');}
db()->prepare('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)')->execute(['Program fixture','program@example.invalid',password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT)]);$uid=(int)db()->lastInsertId();
set_setting('publishing.google.client_id','fixture-client');set_setting('publishing.google.client_secret','fixture-secret',true);
parse_str((string)parse_url(publishing_oauth_start('google_calendar',$uid),PHP_URL_QUERY),$readGrant);
parse_str((string)parse_url(publishing_oauth_start('google_calendar',$uid,true),PHP_URL_QUERY),$editGrant);
pd(!str_contains($readGrant['scope'],'calendar.events.owned')&&str_contains($editGrant['scope'],'calendar.events.owned'),'Calendar edit permission is requested only by explicit opt-in');
pd($readGrant['redirect_uri']===$editGrant['redirect_uri'],'Calendar editing reuses registered callback');
$_SESSION=['user_id'=>$uid];app_trust_issue($uid);$cookie=$_COOKIE[app_trust_cookie_name()];$trusted=$_SESSION['trusted_id'];$raw=db()->prepare('SELECT setting_value FROM settings WHERE setting_key=?');$raw->execute(['communication.trusted.'.$trusted]);$encoded=$raw->fetchColumn();pd(!str_contains($encoded,explode('.',$cookie)[1]),'Bearer token not stored in clear text');
$_SESSION=[];pd(app_trust_restore()&&$_SESSION['user_id']===$uid,'Expired ordinary session restored from valid remembered device');
$_SESSION=[];comm_put('session.'.$trusted,['revoked'=>true]);pd(!app_trust_restore(),'Device session revocation prevents restoration');
$_COOKIE[app_trust_cookie_name()]=$cookie;comm_put('session.'.$trusted,['revoked'=>false]);set_setting('auth.password_epoch.'.$uid,'changed');pd(!app_trust_restore(),'Password epoch prevents restoration');
$_SESSION=['user_id'=>$uid];app_trust_issue($uid);app_trust_forget();pd(!app_trust_restore(),'Explicit sign-out does not automatically sign in');
$in=['title'=>'Private program fixture','start'=>'2026-11-02T09:00','end'=>'2026-11-02T10:00','request_id'=>str_repeat('a',32),'notes'=>'Private detail','recipients'=>'fixture@example.invalid'];
$r=planner_save($uid,$in);pd(planner_save($uid,$in)['id']===$r['id'],'Double submit idempotent');pd(count(planner_rows($uid))===1,'No duplicate item');
px(fn()=>planner_owned($uid+1,$r['id']));px(fn()=>planner_save($uid,array_replace($in,['id'=>$r['id'],'version'=>0])));
planner_change($uid,['action'=>'late','id'=>$r['id'],'version'=>1,'reason'=>'Traffic delay','late_minutes'=>10,'notify'=>'1']);
$r=planner_owned($uid,$r['id']);pd($r['late_reason']==='Traffic delay','Late reason retained');pd(count(comm_records('planner.mail',5000))===1,'Only explicit notice queued');

$originalNotice=comm_records('planner.mail',5000)[0];
pd($originalNotice['state']==='manual_review'&&isset($originalNotice['sender_fingerprint']),'Unknown or disabled sender retained for personal notice review');
planner_notice($r,'late','Traffic delay',10);
pd(comm_get('planner.mail.'.$originalNotice['id'])===$originalNotice,'Repeated notice request preserves original delivery receipt');
$savedMailConfig=$CONFIG['mail']??null;
try{
 $CONFIG['mail']=['transport'=>'smtp','from'=>'site@example.invalid','smtp_username'=>'site@example.invalid','smtp_host'=>'smtp.example.invalid'];
 $configured=planner_notice_sender();pd($configured['hold']===''&&planner_notice_hold(['sender_fingerprint'=>$configured['fingerprint']])==='','Exact previously configured noninstitutional sender remains eligible');
 pd(planner_notice_hold([])!=='','Historical jobs without bound sender require personal review');
 $CONFIG['mail']['from']='other@example.invalid';
 pd(str_contains(planner_notice_hold(['sender_fingerprint'=>$configured['fingerprint']]),'changed'),'Changed sender cannot automatically release original queued notice');
 foreach(['isaac@ubunifuinstitute.com','isaac@goblisfoundation.org','isaac@afritracelink.com']as$protectedSender){
  $CONFIG['mail']['from']=$protectedSender;pd(str_contains(planner_notice_sender()['hold'],'Institutional mailbox'),'Protected sender and confirmed alias held');
 }
 $CONFIG['mail']['from']='site@example.invalid';$CONFIG['mail']['smtp_username']='isaac@goblisfoundation.org';
 pd(str_contains(planner_notice_sender()['hold'],'Institutional mailbox'),'Protected SMTP login cannot be used through alternate From address');
}finally{if($savedMailConfig===null)unset($CONFIG['mail']);else $CONFIG['mail']=$savedMailConfig;}
$noticeExceptions=planner_notice_exceptions($uid,time(),'all',[$r['id']=>$r]);
pd(count($noticeExceptions)===1&&$noticeExceptions[0]['critical']&&str_contains($noticeExceptions[0]['url'],'#notice-delivery'),'Held notice links to exact owner source review');
pd(planner_notice_exceptions($uid+1,time(),'all',[])===[],'Notice evidence is private to originating writer');

px(fn()=>planner_change($uid,['action'=>'cancel','id'=>$r['id'],'version'=>$r['version'],'reason'=>'']));
planner_change($uid,['action'=>'cancel','id'=>$r['id'],'version'=>$r['version'],'reason'=>'Rescheduled project visit']);$r=planner_owned($uid,$r['id']);pd($r['status']==='cancelled','Cancelled item retained with audit');
$parsed=planner_parse("2026-11-03 | 09:00 | 09:30 | Imported program | Nairobi",'text','Africa/Nairobi');$stage=str_repeat('b',32);comm_put('planner.import.'.$uid.'.'.$stage,$parsed+['digest'=>str_repeat('c',64),'expires'=>time()+3600]);
pd(planner_import_commit($uid,$stage,[1],[1=>['title'=>'Reviewed title']])===1,'Selected reviewed import committed');px(fn()=>planner_import_commit($uid,$stage,[1]));
pd(count(planner_rows($uid))===2&&planner_rows($uid+1)===[],'Owner namespace isolation');
$raw=db()->query("SELECT setting_value FROM settings WHERE setting_key LIKE 'communication.planner.item.%'")->fetchAll(PDO::FETCH_COLUMN);pd(!str_contains(implode('',$raw),'Private detail'),'Programs encrypted at rest');
planner_work();pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'No legacy mail queue activity or delivery without worker opt-in');
$at=(new DateTimeImmutable('2026-11-02T09:50:00+03:00'))->getTimestamp();
comm_put('config',array_replace(comm_config(),['owner'=>$uid,'worker'=>true]));
comm_put('preferences.'.$uid,['timezone'=>'Africa/Nairobi','enabled'=>true,'categories'=>['planner'],'quiet_start'=>'00:00','quiet_end'=>'00:00']);
comm_save_subscription($uid,json_encode(['endpoint'=>'https://fcm.googleapis.com/fcm/send/planner-fixture']));
planner_save($uid,['title'=>'Due reminder','start'=>'2026-11-02T10:05','end'=>'2026-11-02T10:30','request_id'=>str_repeat('d',32),'reminder'=>15]);
$pushes=0;$fake=function(array $device)use(&$pushes):int{$pushes++;return 201;};planner_work($at,$fake);planner_work($at+30,$fake);pd($pushes===1,'Due reminder sent once across worker passes');
comm_put('preferences.'.$uid,['timezone'=>'Africa/Nairobi','enabled'=>true,'categories'=>['planner'],'quiet_start'=>'00:00','quiet_end'=>'23:59']);
planner_save($uid,['title'=>'Quiet reminder','start'=>'2026-11-02T10:05','end'=>'2026-11-02T10:30','request_id'=>str_repeat('e',32),'reminder'=>15]);
planner_work($at,$fake);pd($pushes===1,'Quiet hours prevent device push');
planner_save($uid,['title'=>'Missed reminder','start'=>'2026-11-02T09:51','end'=>'2026-11-02T10:30','request_id'=>str_repeat('f',32),'reminder'=>15]);
planner_work($at,$fake);pd($pushes===1,'Late worker does not flood missed reminders');
echo "PASS: persistent trust, revocation, password changes, encrypted planning, ownership, optimistic updates, review/import and explicit scoped notices.\n";


$note=workspace_note_save($uid,['request_id'=>str_repeat('8',32),'title'=>'Private notes fixture','date'=>'2026-11-02','notes'=>'Synthetic meeting only','report'=>'Reviewed fixture report','approve_report'=>'1']);
pd($note['report_state']==='reviewed','Explicit report review retained');px(fn()=>workspace_note_owned($uid+1,$note['id']));
$changed=workspace_note_save($uid,['id'=>$note['id'],'request_id'=>str_repeat('9',32),'version'=>1,'title'=>$note['title'],'date'=>$note['date'],'notes'=>$note['notes'],'report'=>'Changed report']);pd($changed['report_state']==='draft','Any saved edit needs fresh approval');
px(fn()=>workspace_note_email($uid,['id'=>$note['id'],'version'=>1]));px(fn()=>workspace_note_email($uid,['id'=>$note['id'],'version'=>2]));
planner_routine_save($uid,['routine'=>'1,2,3,4,5,6,7 | 22:00 | 06:00 | Sleep | personal','timezone'=>'Africa/Nairobi','version'=>0]);px(fn()=>planner_routine_save($uid,['routine'=>'1 | 09:00 | 10:00 | Work | focus','version'=>0]));
pd(planner_routine_apply($uid,['week'=>'2026-11-04'])===7,'Routine applied atomically to week');px(fn()=>planner_routine_apply($uid,['week'=>'2026-11-02']));pd(count(array_filter(planner_rows($uid),static fn($r)=>$r['project']==='Weekly routine'))===7,'Repeated apply adds no duplicates');
$booking=['id'=>str_repeat('7',32),'status'=>'requested','version'=>1,'brief_status'=>'pending','brief_report'=>'','start'=>1793523600,'end'=>1793525400];comm_put('booking.'.$booking['id'],$booking);px(fn()=>comm_change_booking($booking['id'],'approve'));pd(comm_get('booking.'.$booking['id'])['status']==='requested','Missing briefing prevents confirmation before provider access');
echo "PASS: private note ownership, report invalidation, routine duplicate prevention and fail-closed booking acceptance.\n";

comm_put('preferences.'.$uid,['timezone'=>'Africa/Nairobi','enabled'=>true,'categories'=>['planner'],'quiet_start'=>'00:00','quiet_end'=>'00:00']);
$cascade=planner_save($uid,['title'=>'Staggered fixture','start'=>'2026-11-05T10:00','end'=>'2026-11-05T11:00','request_id'=>str_repeat('9',32),'reminder'=>15,'reminder_sequence'=>'staggered']);
$start=$cascade['start'];$before=$pushes;planner_work($start-900,$fake);planner_work($start-880,$fake);planner_work($start-300,$fake);planner_work($start,$fake);planner_work($start+20,$fake);
pd($pushes===$before+3,'Lead, five-minute and start reminders each occur once');
$late=planner_save($uid,['title'=>'Reconnect fixture','start'=>'2026-11-06T10:00','end'=>'2026-11-06T11:00','request_id'=>str_repeat('6',32),'reminder'=>15,'reminder_sequence'=>'staggered']);$before=$pushes;planner_work($late['start']+120,$fake);pd($pushes===$before+1,'A late reconnect emits one current stage, not a burst of missed stages');
$cancel=planner_save($uid,['title'=>'Cancelled reminder fixture','start'=>'2026-11-07T10:00','end'=>'2026-11-07T11:00','request_id'=>str_repeat('5',32),'reminder'=>15,'reminder_sequence'=>'staggered']);planner_change($uid,['action'=>'cancel','id'=>$cancel['id'],'version'=>1,'reason'=>'Fixture cancellation']);$before=$pushes;planner_work($cancel['start']-300,$fake);pd($pushes===$before,'Cancellation suppresses future stages');
echo "PASS: staged reminder delivery, exact-once stages, late reconnect collapse and cancellation suppression.\n";

$pair=planner_save($uid,['title'=>'Paired reminder fixture','start'=>'2026-11-08T10:00','end'=>'2026-11-08T11:00','request_id'=>str_repeat('4',32),'reminder'=>20,'reminder_sequence'=>'paired']);$before=$pushes;$s=$pair['start'];planner_work($s-1200,$fake);planner_work($s-1180,$fake);planner_work($s-600,$fake);planner_work($s-580,$fake);planner_work($s,$fake);pd($pushes===$before+2,'Twenty and ten minute reminder stages each accepted once, no start-time alert');
echo "PASS: paired reminder persistent delivery.\n";


// Meeting intelligence: structured source-bound draft, manual review, safe outputs and local action handoff.
$mn=workspace_note_save($uid,['request_id'=>str_repeat('2',32),'title'=>'Meeting <fixture> & notes','date'=>'2026-12-11','notes'=>"Isaac agreed to review the document by 2026-12-15.\nDiscuss a possible new project.",'report'=>'']);
$draft=['summary'=>'Document review and a possible new project.','discussion'=>'Discussed possibilities.','decisions'=>'Review the document.','questions'=>'What project scope?','actions'=>[['title'=>'Review document','classification'=>'agreed','owner'=>'Isaac','due'=>'2026-12-15','evidence'=>'Isaac agreed to review the document by 2026-12-15.'],['title'=>'=HYPERLINK("https://example.invalid")','classification'=>'proposed','owner'=>'','due'=>'','evidence'=>'']],'slides'=>[['title'=>'Meeting <fixture>','points'=>['Review the document','Proposed new project']]]];
$clean=meeting_validate($draft,$mn,[],false,true);
pd(count($clean['actions'])===2&&count($clean['slides'])===1,'Structured meeting draft preserves decisions and proposals');
$bad=$draft;$bad['actions'][0]['evidence']='Invented quotation';px(fn()=>meeting_validate($bad,$mn,[],false,true));
$bad=$draft;$bad['actions'][0]['due']='2026-02-30';px(fn()=>meeting_validate($bad,$mn,[],false,true));
$bad=$draft;$bad['actions'][0]['evidence']='';px(fn()=>meeting_validate($bad,$mn,[],false,true));
$mr=meeting_store($uid,$mn,[],$clean,'draft','manual');px(fn()=>meeting_reviewed($mr,$mn,1));
$form=$clean+['id'=>$mn['id'],'revision'=>'1','source_digest'=>meeting_source_digest($mn),'form_complete'=>'1','approve'=>'1'];
$form['slides'][0]['points']="Review the document\nProposed new project";
$mr=meeting_save($uid,$form);
pd($mr['state']==='reviewed'&&$mr['revision']===2&&$mr['actions'][0]['id']===$clean['actions'][0]['id'],'Exact revision reviewed without changing action identity');
px(fn()=>meeting_save($uid,$form));px(fn()=>meeting_reviewed($mr,$mn,1));meeting_reviewed($mr,$mn,2);
$csv=meeting_csv($mr);pd(str_contains($csv,"'=HYPERLINK")&&str_contains($csv,'2026-12-15'),'Action CSV neutralizes formulas');
$html=meeting_deck_html($mn,$mr);pd(str_contains($html,'Meeting &lt;fixture&gt;')&&!str_contains($html,'<fixture>')&&str_contains($html,'slide-1'),'Private deck escapes source text and renders slide anchors');
$report=meeting_print_html($mn,$mr);pd(str_contains($report,'Executive summary')&&str_contains($report,'Meeting &lt;fixture&gt;'),'Printable report escapes source');
$docx=meeting_docx($mn,$mr);$temp=tempnam(sys_get_temp_dir(),'meeting-docx-');file_put_contents($temp,$docx);
try{$zip=new ZipArchive();pd($zip->open($temp)===true,'Word output is an actual ZIP package');$xml=$zip->getFromName('word/document.xml');pd(is_string($xml)&&str_contains($xml,'Meeting &lt;fixture&gt;')&&$zip->locateName('[Content_Types].xml')!==false,'Native Word document contains escaped reviewed content and package metadata');$dom=new DOMDocument();pd($dom->loadXML($xml,LIBXML_NONET),'Word XML well formed');$header=$zip->getFromName('word/header1.xml');$footer=$zip->getFromName('word/footer1.xml');pd(is_string($header)&&$dom->loadXML($header,LIBXML_NONET)&&str_contains($header,'Meeting report')&&is_string($footer)&&$dom->loadXML($footer,LIBXML_NONET)&&str_contains($footer,'Waithaka Ndegwa'),'Shared branded meeting Word header/footer are valid');$zip->close();}finally{unlink($temp);}
$start=(new DateTimeImmutable('tomorrow 09:00',comm_zone('Africa/Nairobi')))->format('Y-m-d\TH:i');$end=(new DateTimeImmutable('tomorrow 09:30',comm_zone('Africa/Nairobi')))->format('Y-m-d\TH:i');
$pi=['id'=>$mn['id'],'revision'=>'2','action_id'=>$mr['actions'][0]['id'],'timezone'=>'Africa/Nairobi','start'=>$start,'end'=>$end,'confirm_plan'=>'1'];$count=count(planner_rows($uid));$plan=meeting_plan($uid,$pi);
pd($plan['title']==='Review document'&&$plan['recipients']===[]&&count(planner_rows($uid))===$count+1,'Reviewed action becomes one private local program item');
pd(meeting_plan($uid,$pi)['id']===$plan['id']&&count(planner_rows($uid))===$count+1,'Repeated action handoff does not duplicate or overwrite');
$pi2=$pi;$pi2['action_id']=$mr['actions'][1]['id'];px(fn()=>meeting_plan($uid,$pi2));
$voice=['id'=>str_repeat('3',32),'user'=>$uid,'version'=>2,'title'=>'Discussion clip'];
$updated=workspace_note_append_voice($uid,$mn['id'],$mn['version'],$voice,'A further discussion was captured.');
pd(str_contains($updated['notes'],'A further discussion was captured.')&&isset($updated['voice_sources'][$voice['id']])&&!meeting_current($mr,$updated),'Attaching voice invalidates earlier meeting review');
pd(workspace_note_append_voice($uid,$mn['id'],$mn['version'],$voice,'A further discussion was captured.')['version']===$updated['version'],'Duplicate clip does not append again');
px(fn()=>meeting_reviewed($mr,$updated,2));px(fn()=>meeting_plan($uid,$pi));
$saved=workspace_note_save($uid,['id'=>$updated['id'],'request_id'=>str_repeat('5',32),'version'=>$updated['version'],'title'=>$updated['title'],'date'=>$updated['date'],'notes'=>$updated['notes'],'report'=>'']);
pd(isset($saved['voice_sources'][$voice['id']]),'Regular note edits retain attached recording provenance');
pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Meeting drafts, exports and local plans do not create email outbox entries');
echo "PASS: source-bound meeting review, safe DOCX/CSV/HTML exports, private action planning, transcript deduplication and stale-review protection.\n";

// Personal organisation classification is explicit and grants no external access.
px(fn()=>portfolio_context('all'));px(fn()=>portfolio_context(['ubunifu-institute']));px(fn()=>portfolio_context('unknown-entity'));
pd(portfolio_record_context([])==='unassigned','Legacy records stay unclassified');
$tagged=workspace_note_save($uid,['request_id'=>str_repeat('1',32),'title'=>'Portfolio fixture','date'=>'2026-12-11','notes'=>'Private portfolio source.','report'=>'','entity'=>'ubunifu-institute']);
$untaggedDigest=meeting_source_digest(array_replace($tagged,['entity'=>'unassigned']));
pd($untaggedDigest===hash('sha256',json_encode([$tagged['id'],$tagged['title'],$tagged['date'],$tagged['notes']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)),'Unclassified legacy meeting digests remain compatible');
pd(meeting_source_digest($tagged)!==$untaggedDigest,'Changing entity invalidates meeting source review');
$t=workspace_note_save($uid,['id'=>$tagged['id'],'request_id'=>str_repeat('1',32),'version'=>$tagged['version'],'title'=>$tagged['title'],'date'=>$tagged['date'],'notes'=>$tagged['notes'],'report'=>'']);pd($t['entity']==='ubunifu-institute','Existing context survives a legacy note update');
$program=planner_save($uid,['title'=>'Foundation portfolio fixture','start'=>'2026-10-01T09:00','end'=>'2026-10-01T10:00','request_id'=>str_repeat('0',32),'entity'=>'goblis-foundation']);
$view=portfolio_summary($uid,'goblis-foundation',time());pd($view['totals']['open']===1&&$view['totals']['overdue']===1&&$view['totals']['notes']===0&&$view['activities'][0]['id']===$program['id'],'Portfolio filters explicitly tagged open and past-end activities');
$view=portfolio_summary($uid,'ubunifu-institute',time());pd($view['totals']['notes']===1&&$view['notes'][0]['id']===$tagged['id']&&$view['totals']['open']===0,'Per-entity notes and activities are not conflated');
$foreign=portfolio_summary($uid+1,'all',time());pd($foreign['totals']['notes']===0&&$foreign['totals']['open']===0&&$foreign['booking']===[],'Another writer cannot see owner records or booking identities');
$stage=bin2hex(random_bytes(16));$parsed=planner_parse('2026-12-11 | 10:00 | 11:00 | Labelled program fixture','text','Africa/Nairobi');comm_put('planner.import.'.$uid.'.'.$stage,$parsed+['id'=>$stage,'digest'=>hash('sha256','portfolio-import-fixture'),'expires'=>time()+3600,'entity'=>'labl-group']);pd(planner_import_commit($uid,$stage,[1],[1=>['entity'=>'goblis-group']])===1,'Selected program import saved');$v=portfolio_summary($uid,'labl-group',time());pd($v['totals']['open']===1&&$v['activities'][0]['title']==='Labelled program fixture','Import uses frozen user-selected context and ignores injected edits');

 
// Retained originals use only disposable local fixture storage; no external model or provider.
require_once dirname(__DIR__).'/app/journeys.php';require_once dirname(__DIR__).'/app/studio.php';
$CONFIG['media']['driver']='local';$docFixture=[];
try{
 $source="2026-12-12 | 09:00 | 09:30 | Retained document activity | Nairobi\n2026-12-12 | 10:00 | 11:00 | Retained second activity | Kilifi";
 $input=['request_id'=>bin2hex(random_bytes(16)),'title'=>'Retained fixture','entity'=>'goblis-foundation','storage_consent'=>'1'];
 px(fn()=>docbox_store($uid,array_replace($input,['storage_consent'=>'0']),$source,'fixture.txt'));
 px(fn()=>docbox_format("not a PDF",'forged.pdf'));
 px(fn()=>docbox_format("a\x00b",'binary.txt'));
 $d=docbox_store($uid,$input,$source,'fixture.txt');$docFixture[]=$d;
 pd($d['state']==='stored'&&$d['report']===''&&docbox_bytes($d)===$source&&$d['sha256']===hash('sha256',$source),'Original is verified before saved, with no AI call');
 pd(docbox_records($uid+1)===[],'Retained sources are owner isolated');px(fn()=>docbox_owned($uid+1,$d['id']));
 pd(docbox_store($uid,array_replace($input,['request_id'=>bin2hex(random_bytes(16))]),$source,'another.txt')['id']===$d['id'],'Same entity and original deduplicate without overwriting');
 px(fn()=>docbox_store($uid,$input,'different source','fixture.txt'));
 $other=docbox_store($uid,array_replace($input,['request_id'=>bin2hex(random_bytes(16)),'entity'=>'ubunifu-institute']),$source,'fixture.txt');$docFixture[]=$other;
 pd($other['id']!==$d['id']&&$other['entity']==='ubunifu-institute','Different entity classification does not silently reuse another source record');
 $extracted=docbox_source(docbox_bytes($d),$d);pd(array_keys($extracted['sources'])===['L1','L2']&&str_contains($extracted['text'],'Retained document activity'),'Local source reference labels preserve evidence');
 $docx=docbox_office(meeting_docx($mn,$mr),'docx');pd(!empty($docx['sources']),'Native reviewed Word output is also readable in the retained inbox');
 $aiCalls=0;$fakeDocAi=static function($record,$source,$bytes,$provider)use(&$aiCalls){$aiCalls++;pd($provider==='openai'&&!$source['visual']&&isset($source['sources']['L1']),'Only selected provider and bounded source');return 'Draft analysis from L1.';};
 px(fn()=>docbox_generate($uid,$d['id'],['version'=>1,'provider'=>'openai'],$fakeDocAi));pd($aiCalls===0,'No interpretation before explicit consent');
 $draft=docbox_generate($uid,$d['id'],['version'=>1,'provider'=>'openai','ai_consent'=>'1'],$fakeDocAi);
 pd($aiCalls===1&&$draft['state']==='draft'&&$draft['version']===2,'AI results saved as revisioned draft only');
 px(fn()=>docbox_note_handoff($uid,$d['id'],['version'=>2,'confirm'=>'1']));
 $reviewed=docbox_save_review($uid,$d['id'],['version'=>2,'report'=>'Reviewed document interpretation from L1 and L2.','approve'=>'1']);
 px(fn()=>docbox_save_review($uid,$d['id'],['version'=>2,'report'=>'stale','approve'=>'1']));
 $note=docbox_note_handoff($uid,$d['id'],['version'=>$reviewed['version'],'confirm'=>'1']);
 pd($note['entity']==='goblis-foundation'&&str_contains($note['notes'],$d['id'])&&str_contains($note['notes'],$d['sha256']),'Reviewed interpretation enters local notes with original reference and entity');
 pd(docbox_note_handoff($uid,$d['id'],['version'=>$reviewed['version'],'confirm'=>'1'])['id']===$note['id'],'Notes handoff is idempotent');
 $preview=docbox_prepare_program($uid,$d['id'],['version'=>$reviewed['version'],'provider'=>'openai']);
 $stageRow=comm_get('planner.import.'.$uid.'.'.$preview);
 pd($stageRow['entity']==='goblis-foundation'&&$stageRow['source_document']===$d['id']&&count($stageRow['rows'])===2&&!$stageRow['ai'],'Local program preview uses immutable retained source with no AI');
 pd(docbox_prepare_program($uid,$d['id'],['version'=>$reviewed['version'],'provider'=>'openai'])===$preview,'Reopening the active preview does not reinterpret or duplicate');
 docbox_archive($uid,$d['id'],['version'=>$reviewed['version'],'confirm'=>'1']);
 $archived=docbox_owned($uid,$d['id']);pd($archived['archived']&&docbox_bytes($archived)===$source,'Archive retains original bytes');px(fn()=>planner_import_commit($uid,$preview,[1]));px(fn()=>docbox_prepare_program($uid,$d['id'],['version'=>$archived['version']]));
 docbox_archive($uid,$d['id'],['version'=>$archived['version'],'confirm'=>'1']);$restored=docbox_owned($uid,$d['id']);
 $preview=docbox_prepare_program($uid,$d['id'],['version'=>$restored['version'],'provider'=>'openai']);pd(planner_import_commit($uid,$preview,[1],[1=>['title'=>'Reviewed retained source activity','entity'=>'labl-group']])===1,'Only explicitly selected reviewed entries import');
 $receipt=comm_get('document.program.receipt.'.$uid.'.'.$d['id']);pd($receipt['imported']===1&&$receipt['selected']===1,'Durable receipt records actual local import');
 $items=array_values(array_filter(planner_rows($uid),static fn($r)=>($r['history'][0]['source_document']??null)===$d['id']));pd(count($items)===1&&$items[0]['entity']==='goblis-foundation'&&$items[0]['title']==='Reviewed retained source activity'&&$items[0]['recipients']===[],'Imported item retains source and entity without external recipients');
 px(fn()=>docbox_prepare_program($uid,$d['id'],['version'=>$restored['version'],'provider'=>'openai']));
 db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.planner.import.'.$uid.'.'.$preview]);px(fn()=>docbox_prepare_program($uid,$d['id'],['version'=>$restored['version'],'provider'=>'openai']));
 pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Retaining, reviewing and planning documents creates no external email');
 echo "PASS: private original integrity, entity isolation, consent, version review, archive and durable duplicate-import protection.\n";
}finally{
 foreach($docFixture as$d){$path=dirname(__DIR__).'/storage/'.docbox_storage_key($d);if(is_file($path))unlink($path);}
}

echo "PASS: organisation classification, legacy compatibility, owner isolation and frozen import context.\n";


// Reviewed private calendar export: real isolated DB state, entirely synthetic provider.
require_once dirname(__DIR__).'/app/google_workspace.php';
$calendarId='calendar-fixture@example.invalid';$subject='program-calendar-subject';
$calendarScopes=['https://www.googleapis.com/auth/calendar.readonly','https://www.googleapis.com/auth/calendar.events.owned'];
google_calendar_observed(['access_token'=>'fixture-only','expires_at'=>time()+3600],$calendarScopes,['id'=>$subject,'name'=>'Fixture calendar account','metadata'=>['email'=>$calendarId],'resources'=>[['id'=>$calendarId,'name'=>'Fixture calendar','access'=>'owner','timezone'=>'Africa/Nairobi'],['id'=>'shared@example.invalid','name'=>'Shared calendar','access'=>'writer','timezone'=>'Africa/Nairobi']]],$uid);
$a=google_calendar_accounts($uid)[0];$aid=(int)$a['id'];
db()->prepare("UPDATE google_calendar_accounts SET status='connected',selected_json=? WHERE id=? AND user_id=?")->execute([publishing_json([$calendarId,'shared@example.invalid']),$aid,$uid]);
$choices=planner_export_choices($uid);
pd(count($choices)===1&&reset($choices)['calendar_id']===$calendarId,'Only selected owned calendars with an existing write grant are eligible');
pd(planner_export_choices($uid+1)===[],'Calendar destinations are owner-scoped');
$key=array_key_first($choices);$start=(new DateTimeImmutable('+7 days 09:00',comm_zone('Africa/Nairobi')))->format('Y-m-d\TH:i');$end=(new DateTimeImmutable('+7 days 10:00',comm_zone('Africa/Nairobi')))->format('Y-m-d\TH:i');
$input=['title'=>'Private fixture activity','start'=>$start,'end'=>$end,'timezone'=>'Africa/Nairobi','request_id'=>bin2hex(random_bytes(16)),'notes'=>'Private text never exported','recipients'=>'fixture@example.invalid','location'=>'Private location','entity'=>'ubunifu-institute'];
$item=planner_save($uid,$input);
px(fn()=>planner_export_prepare($uid+1,$item['id'],['destination'=>$key,'version'=>1,'revision'=>0]));
px(fn()=>planner_export_prepare($uid,$item['id'],['destination'=>'invented-destination','version'=>1,'revision'=>0]));
$proposal=planner_export_prepare($uid,$item['id'],['destination'=>$key,'version'=>1,'revision'=>0]);
$payload=planner_export_payload($proposal);
pd($proposal['state']==='draft'&&$payload['visibility']==='private'&&$payload['transparency']==='opaque'&&$payload['reminders']===['useDefault'=>false]&&!isset($payload['attendees'])&&!isset($payload['description'])&&!isset($payload['location'])&&!isset($payload['conferenceData']),'Private proposal contains title/times only, not recipients, notes, location, guests or Google reminders');
pd(preg_match('/^[a-v0-9]{5,1024}$/D',$payload['id'])===1,'Stable provider-compatible event identifier');
$provider=['calls'=>0,'writes'=>0,'events'=>[],'busy'=>false,'wrong_subject'=>false,'ambiguous'=>false,'missing_calendar'=>false];
$token=static function(array $a)use($aid){pd((int)$a['id']===$aid,'Provider credential tied to selected fixture account');return 'fixture-only';};
$http=static function(string $method,string $url,array $headers=[],?array $body=null,bool $form=false,bool $mutation=false)use(&$provider,$subject,$calendarId){
 $provider['calls']++;pd(in_array('Authorization: Bearer fixture-only',$headers,true),'Fixture requests use only fixture token');
 if($method==='GET'&&$url==='https://openidconnect.googleapis.com/v1/userinfo')return ['data'=>['sub'=>$provider['wrong_subject']?'different-subject':$subject,'email_verified'=>true,'email'=>$calendarId]];
 if($method==='GET'&&$url==='https://www.googleapis.com/calendar/v3/users/me/calendarList/'.rawurlencode($calendarId))return ['data'=>['id'=>$calendarId,'accessRole'=>'owner']];
 if($method==='POST'&&$url==='https://www.googleapis.com/calendar/v3/freeBusy'){
  $out=[];foreach($body['items']as$requested){$id=$requested['id'];if($provider['missing_calendar']&&$id==='shared@example.invalid')continue;$out[$id]=['busy'=>$provider['busy']?[['start'=>$body['timeMin'],'end'=>$body['timeMax']]]:[]];}
  return ['data'=>['calendars'=>$out]];
 }
 $base=planner_export_base($calendarId);
 if($method==='GET'&&str_starts_with($url,$base.'/')){
  $id=substr($url,strlen($base)+1);if(!isset($provider['events'][$id]))throw new PublishingRemoteException('Fixture event not found',404);
  return ['data'=>$provider['events'][$id]];
 }
 if($method==='POST'&&$url===$base.'?sendUpdates=none'){
  pd($mutation===true&&!isset($body['attendees'])&&!isset($body['description'])&&!isset($body['location'])&&$body['reminders']===['useDefault'=>false],'Only explicit private event creation with notifications disabled');
  $provider['writes']++;$provider['events'][$body['id']]=$body+['status'=>'confirmed','organizer'=>['self'=>true],'etag'=>'"fixture-etag"'];
  if($provider['ambiguous'])throw new PublishingRemoteException('Synthetic interrupted write',0,true);
  return ['data'=>$provider['events'][$body['id']]];
 }
 throw new LogicException('Unexpected fixture provider operation');
};
$approval=['revision'=>$proposal['revision'],'digest'=>$proposal['digest'],'confirm'=>'1'];
$invalidBooking=$booking;unset($invalidBooking['start']);comm_put('booking.'.$booking['id'],$invalidBooking);px(fn()=>planner_export_local_conflicts($uid,$proposal,comm_config()));comm_put('booking.'.$booking['id'],$booking);
px(fn()=>planner_export_execute($uid,$item['id'],array_replace($approval,['confirm'=>'0']),$http,$token));
pd($provider['calls']===0,'Unapproved proposal makes no provider request');
$provider['wrong_subject']=true;px(fn()=>planner_export_execute($uid,$item['id'],$approval,$http,$token));$provider['wrong_subject']=false;
pd($provider['writes']===0&&planner_export_read($uid,$item['id'])['state']==='draft','Wrong account blocks before mutation');
$provider['missing_calendar']=true;px(fn()=>planner_export_execute($uid,$item['id'],$approval,$http,$token));$provider['missing_calendar']=false;
$provider['busy']=true;px(fn()=>planner_export_execute($uid,$item['id'],$approval,$http,$token));$provider['busy']=false;
pd($provider['writes']===0,'Missing or busy selected calendar blocks creation');
$overlap=planner_save($uid,array_replace($input,['title'=>'Conflicting fixture','request_id'=>bin2hex(random_bytes(16))]));
px(fn()=>planner_export_execute($uid,$item['id'],$approval,$http,$token));pd($provider['writes']===0,'Local overlapping activity prevents provider mutation');
planner_change($uid,['id'=>$overlap['id'],'version'=>$overlap['version'],'action'=>'cancel','reason'=>'Synthetic conflict resolved']);
$provider['ambiguous']=true;px(fn()=>planner_export_execute($uid,$item['id'],$approval,$http,$token));$provider['ambiguous']=false;
$pending=planner_export_read($uid,$item['id']);pd($pending['state']==='unconfirmed'&&$provider['writes']===1,'Interrupted write retained as unconfirmed');
px(fn()=>planner_export_prepare($uid,$item['id'],['destination'=>$key,'version'=>1,'revision'=>$pending['revision']]));
px(fn()=>planner_export_execute($uid,$item['id'],array_replace($approval,['revision'=>$pending['revision']]),$http,$token));
pd($provider['writes']===1,'Unconfirmed creation cannot be retried or replaced');
// Same Google subject/calendar may be reconnected for readback without authorizing a new mutation.
db()->prepare('UPDATE google_calendar_accounts SET verified_at=DATE_ADD(verified_at,INTERVAL 1 SECOND) WHERE id=? AND user_id=?')->execute([$aid,$uid]);
$verified=planner_export_reconcile($uid,$item['id'],['revision'=>$pending['revision']],$http,$token);$key=array_key_first(planner_export_choices($uid));
pd($verified['state']==='verified'&&$provider['writes']===1,'Read-only reconciliation verifies original event without replay');
$links=planner_export_links($uid,planner_rows($uid));$remote=['calendar_id'=>$calendarId,'event_id'=>$verified['event_id'],'source'=>'google','title'=>$item['title'],'start'=>$item['start'],'end'=>$item['end'],'etag'=>$verified['etag']];
pd(planner_export_duplicate($links,$remote),'Matching verified copy suppressed in combined agenda');
pd(!planner_export_duplicate($links,array_replace($remote,['etag'=>'changed']))&&planner_export_duplicate($links,array_replace($remote,['etag'=>'changed']),true),'Unmatched provider revision remains visible but identical-time reminder stays local');
pd(!planner_export_duplicate($links,array_replace($remote,['start'=>$remote['start']+60]),true),'Changed remote time is not hidden');
$otherInput=array_replace($input,['title'=>'Second calendar fixture','start'=>(new DateTimeImmutable('+8 days 09:00',comm_zone('Africa/Nairobi')))->format('Y-m-d\TH:i'),'end'=>(new DateTimeImmutable('+8 days 10:00',comm_zone('Africa/Nairobi')))->format('Y-m-d\TH:i'),'request_id'=>bin2hex(random_bytes(16))]);
$second=planner_save($uid,$otherInput);$draft2=planner_export_prepare($uid,$second['id'],['destination'=>$key,'version'=>1,'revision'=>0]);
planner_save($uid,array_replace($otherInput,['id'=>$second['id'],'version'=>1,'title'=>'Changed after review']));
px(fn()=>planner_export_execute($uid,$second['id'],['revision'=>$draft2['revision'],'digest'=>$draft2['digest'],'confirm'=>'1'],$http,$token));
pd($provider['writes']===1,'Changed source version invalidates proposal');
pd(planner_export_protected_notice(['display_name'=>'Isaac · isaac@goblisfoundation.org'],'some-calendar')&&planner_export_protected_notice(['display_name'=>'Other'],'isaac@ubunifuinstitute.com'),'Protected institutional guest updates require personal handling');
pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Calendar export fixtures create no email');
echo "PASS: private Google Calendar proposal, verified identity, conflicts, no blind retry, original-event reconciliation and reminder deduplication.\n";


// Unified meeting workbench links provider observations to owner-private notes.
require_once dirname(__DIR__).'/app/meetings.php';require_once dirname(__DIR__).'/app/google_meet.php';
$previousSnapshot=comm_get('planner.calendar.'.$uid);$now=time();$meetingFixtures=[];
foreach(['google'=>'https://meet.google.com/abc-defg-hij','zoom'=>'https://zoom.us/j/123?pwd=fixture-participant','webex'=>'https://fixture.webex.com/meet/fixture','microsoft'=>'https://teams.microsoft.com/l/meetup-join/fixture']as$p=>$join){
 $meetingFixtures[]=['id'=>substr(hash('sha256',$p),0,32),'source'=>$p,'title'=>'Fixture '.$p,'start'=>$now+3600,'end'=>$now+8100,'join'=>$join,'source_account'=>'fixture-account','provider_reference'=>hash('sha256',$p),'end_estimated'=>false,'all_day'=>false];
}
$meetingFixtures[]=['id'=>str_repeat('f',32),'source'=>'google','title'=>'Ordinary calendar appointment','start'=>$now+3600,'end'=>$now+7200,'join'=>'','all_day'=>false];
comm_put('planner.calendar.'.$uid,['events'=>$meetingFixtures,'observed'=>$now,'errors'=>[],'truncated'=>false]);
$agenda=meeting_bridge_snapshot($uid);pd(count($agenda['rows'])===4&&count(meeting_bridge_snapshot($uid+1)['rows'])===0,'Only own four platform observations, not ordinary Google appointments');
foreach($agenda['rows']as$selected=>$row){
 $params=['kind'=>'schedule','selection'=>$selected,'entity'=>'ubunifu-institute','confirm'=>'1'];
 px(fn()=>meeting_bridge_note($uid,array_replace($params,['confirm'=>'0'])));
 px(fn()=>meeting_bridge_note($uid+1,$params));
 $n=meeting_bridge_note($uid,$params);pd($n['entity']==='ubunifu-institute'&&$n['meeting_source']['provider']===$row['provider']&&$n['meeting_source']['kind']==='schedule','Selected platform and organisation retained');
 pd(str_contains($n['notes'],'does not establish attendance')&&!str_contains($n['notes'],'fixture-participant')&&!str_contains($n['notes'],'https://'),'Join credentials and URLs are not copied into source notes');
 pd(meeting_bridge_note($uid,$params)['id']===$n['id'],'Duplicate schedule handoff reopens existing note');
 $edited=workspace_note_save($uid,['id'=>$n['id'],'request_id'=>bin2hex(random_bytes(16)),'version'=>$n['version'],'title'=>$n['title'],'date'=>$n['date'],'notes'=>'Actual discussion recorded after meeting.','report'=>'','meeting_source'=>['provider'=>'spoof']]);
 pd($edited['meeting_source']===$n['meeting_source'],'Ordinary form edits cannot replace server provenance');
}
$oldSelection=array_key_first($agenda['rows']);comm_put('planner.calendar.'.$uid,['events'=>$meetingFixtures,'observed'=>$now+1]);px(fn()=>meeting_bridge_note($uid,['kind'=>'schedule','selection'=>$oldSelection,'confirm'=>'1']));
$manual=['kind'=>'manual','provider'=>'webex','entity'=>'labl-group','title'=>'User-supplied discussion','date'=>'2026-12-11','notes'=>'Discussed future activities.','request_id'=>bin2hex(random_bytes(16)),'confirm'=>'1'];
$manualNote=meeting_bridge_note($uid,$manual);pd($manualNote['meeting_source']['kind']==='manual'&&$manualNote['meeting_source']['provider']==='webex'&&$manualNote['entity']==='labl-group','Manual provider material is clearly classified, not falsely labelled API transcript');
px(fn()=>meeting_bridge_note($uid,array_replace($manual,['provider'=>'arbitrary'])));
$addonInput=array_replace($manual,['kind'=>'meet_addon','provider'=>'google','entity'=>'goblis-foundation','title'=>'Synthetic Meet add-on handoff','notes'=>'Reviewed user-pasted agenda and notes.','request_id'=>bin2hex(random_bytes(16))]);
px(fn()=>meeting_bridge_note($uid,array_replace($addonInput,['confirm'=>'0'])));
px(fn()=>meeting_bridge_note($uid,array_replace($addonInput,['entity'=>'unassigned'])));
px(fn()=>meeting_bridge_note($uid,array_replace($addonInput,['provider'=>'webex'])));
$addonNote=meeting_bridge_note($uid,$addonInput);
pd($addonNote['entity']==='goblis-foundation'&&$addonNote['meeting_source']['kind']==='manual'&&$addonNote['meeting_source']['provider']==='google'&&$addonNote['meeting_source']['origin']==='user-reported Meet add-on handoff'&&hash_equals($addonNote['meeting_source']['digest'],hash('sha256',$addonNote['notes'])),'Google Meet add-on handoff records exact local organisation and user-reported source, not provider-fetched evidence');
pd(str_contains($addonNote['notes'],'not provider-fetched evidence')&&str_contains($addonNote['notes'],$addonInput['notes'])&&meeting_bridge_note($uid,$addonInput)['id']===$addonNote['id'],'Reviewed source retained without inferred attendance or duplicate note');
px(fn()=>workspace_note_owned($uid+1,$addonNote['id']));

$copyId=hash('sha256','bridge-transcript|'.$uid);$copy=['id'=>$copyId,'owner'=>$uid,'imported_at'=>$now,'artifact'=>['start'=>'2026-12-11T09:00:00Z'],'entries'=>[
 ['speaker'=>1,'start'=>'2026-12-11T09:00:00Z','text'=>'Speaker first statement.'],
 ['speaker'=>2,'start'=>'2026-12-11T09:00:01Z','text'=>'Second <literal> statement.'],
 ['speaker'=>1,'start'=>'2026-12-11T09:00:02Z','text'=>str_repeat('x',18000)],
]];
comm_put('meet.copy.'.$copyId,$copy);
$input=['kind'=>'google_transcript','copy'=>$copyId,'title'=>'Reviewed transcript range','first'=>1,'last'=>2,'entity'=>'goblis-foundation','confirm'=>'1'];
px(fn()=>meeting_bridge_note($uid+1,$input));px(fn()=>meeting_bridge_note($uid,array_replace($input,['last'=>3])));px(fn()=>meeting_bridge_note($uid,array_replace($input,['first'=>0])));
$note=meeting_bridge_note($uid,$input);pd($note['meeting_source']['first']===1&&$note['meeting_source']['last']===2&&$note['meeting_source']['total']===3&&str_contains($note['notes'],'Second <literal> statement.')&&!str_contains($note['notes'],str_repeat('x',50)),'Exact selected transcript range with provenance, no silent truncation');
pd(meeting_bridge_note($uid,$input)['id']===$note['id'],'Same transcript range reopens note');
comm_put('meet.copy.'.$copyId,[]);pd(workspace_note_owned($uid,$note['id'])['meeting_source']['reference']===$copyId,'Separately retained note provenance remains after removing original copy');
comm_put('planner.calendar.'.$uid,$previousSnapshot);
pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Meeting handoff performs no email or provider mutation');
echo "PASS: unified meeting source ownership, exact observation and transcript handoff, immutable provenance and duplicate protection.\n";


// Selected provider artifacts: isolated account fixtures and private original retention.
$CONFIG['media']['driver']='local';$artifactDocs=[];
try{
 foreach(mart_services()as$service=>$def){
  $client=$def['provider']==='microsoft'?'00000000-0000-4000-8000-000000000123':'fixture-'.$def['provider'].'-app';
  set_setting('publishing.'.$service.'.client_id',$client);set_setting('publishing.'.$service.'.client_secret','fixture-artifact-secret',true);
  pd(publishing_client_namespace($service)===$service,'Separate artifact app credentials never replace calendar credentials');
  parse_str((string)parse_url(publishing_oauth_start($service,$uid),PHP_URL_QUERY),$query);
  pd($query['client_id']===$client&&$query['scope']===implode(' ',$def['scopes'])&&str_ends_with($query['redirect_uri'],'/callback/'.$service),'Exact separate callback and read scope request');
  $account='artifact-fixture-'.$def['provider'];
  publishing_save_observed_connection($service,['access_token'=>'fixture-artifact-token','expires_at'=>time()+3600],$def['scopes'],['id'=>$account,'name'=>'Artifact fixture account','resources'=>[['id'=>$account,'name'=>'Fixture','type'=>'personal_meeting_account']]],$uid);
  publishing_confirm_connection($service,$account,$uid);
  px(fn()=>mart_ready($service,$uid+1));
 }
 $calls=0;$rawCalls=0;$wrongIdentity=false;$tokenFn=static fn($c)=>'fixture-artifact-token';
 $join='https://teams.microsoft.com/l/meetup-join/fixture';
 $http=static function($method,$url,$headers)use(&$calls,&$wrongIdentity,$join){
  $calls++;pd($method==='GET'&&$headers===['Authorization: Bearer fixture-artifact-token'],'All artifact API reads are authenticated GETs');
  if($url==='https://api.zoom.us/v2/users/me')return ['data'=>['id'=>'artifact-fixture-zoom']];
  if($url==='https://webexapis.com/v1/people/me')return ['data'=>['id'=>$wrongIdentity?'wrong-account':'artifact-fixture-webex']];
  if($url==='https://graph.microsoft.com/v1.0/me?$select=id')return ['data'=>['id'=>'artifact-fixture-microsoft']];
  if(str_starts_with($url,'https://api.zoom.us/v2/users/me/recordings?'))return ['data'=>['meetings'=>[['topic'=>'Fixture recording','start_time'=>'2026-12-11T09:00:00Z','password'=>'secret-fixture','recording_files'=>[['file_type'=>'TRANSCRIPT','status'=>'completed','download_url'=>'https://evil.invalid/secret']]]],'next_page_token'=>'next']];
  if(str_starts_with($url,'https://webexapis.com/v1/meetingTranscripts?')){parse_str(parse_url($url,PHP_URL_QUERY),$q);pd($q['meetingId']==='meeting_I_123','Webex query uses selected meeting instance');return ['data'=>['items'=>[['id'=>'transcript_M_456','meetingId'=>'meeting_I_123','startTime'=>'2026-12-11T09:00:00Z','vttDownloadLink'=>'https://evil.invalid/never-follow']]]];}
  if(str_starts_with($url,'https://graph.microsoft.com/v1.0/me/onlineMeetings?')){parse_str(parse_url($url,PHP_URL_QUERY),$q);pd($q['$filter']==="JoinWebUrl eq '".$join."'",'Teams exact URL passed only as encoded filter');return ['data'=>['value'=>[['id'=>'teams-meeting','joinWebUrl'=>$join,'subject'=>'Teams fixture']]]];}
  if($url==='https://graph.microsoft.com/v1.0/me/onlineMeetings/teams-meeting/transcripts')return ['data'=>['value'=>[['id'=>'teams-transcript','meetingId'=>'teams-meeting','createdDateTime'=>'2026-12-11T09:00:00Z','transcriptContentUrl'=>'https://evil.invalid/never-follow']]]];
  throw new LogicException('Unexpected provider artifact URL');
 };
 $raw="WEBVTT\n\n00:00:00.000 --> 00:00:01.000\n<v Speaker>Fixture discussion & literal <source></v>\n";
 $content=static function($service,$meeting,$id,$format,$headers)use(&$rawCalls,$raw){
  $rawCalls++;pd($format==='vtt'&&$headers===['Authorization: Bearer fixture-artifact-token'],'Only selected transcript format is downloaded');
  pd(($service==='meetings_webex_transcripts'&&$meeting==='meeting_I_123'&&$id==='transcript_M_456')||($service==='meetings_microsoft_transcripts'&&$meeting==='teams-meeting'&&$id==='teams-transcript'),'Exact selected resource identity reaches bounded transport');
  return ['type'=>'text/vtt; charset=utf-8','bytes'=>$raw];
 };
 $zoom=mart_discover('meetings_zoom_recordings',$uid,[],$http,$tokenFn);
 pd($zoom['limited']&&$zoom['rows'][0]['files'][0]['type']==='TRANSCRIPT'&&!str_contains(json_encode($zoom),'secret')&&!str_contains(json_encode($zoom),'download_url'),'Zoom inventory strips recording credentials and foreign URLs');
 pd($rawCalls===0,'Listing never downloads artifact content');
 $before=$calls;px(fn()=>mart_discover('meetings_webex_transcripts',$uid,['meeting'=>'../other'],$http,$tokenFn));pd($calls===$before,'Invalid meeting resource is refused before provider calls');
 $wrongIdentity=true;px(fn()=>mart_discover('meetings_webex_transcripts',$uid,['meeting'=>'meeting_I_123'],$http,$tokenFn));$wrongIdentity=false;
 $webex=mart_discover('meetings_webex_transcripts',$uid,['meeting'=>'meeting_I_123'],$http,$tokenFn);
 $input=['selection'=>array_key_first($webex['rows']),'revision'=>$webex['revision'],'format'=>'vtt','entity'=>'ubunifu-institute','confirm'=>'1'];
 $before=$calls;px(fn()=>mart_import('meetings_webex_transcripts',$uid,array_replace($input,['confirm'=>'0']),$http,$tokenFn,$content));px(fn()=>mart_import('meetings_webex_transcripts',$uid+1,$input,$http,$tokenFn,$content));pd($calls===$before&&$rawCalls===0,'No consent or wrong owner blocks before provider read');
 $d=mart_import('meetings_webex_transcripts',$uid,$input,$http,$tokenFn,$content);$artifactDocs[]=$d;
 pd(docbox_bytes($d)===$raw&&$d['provider_source']['provider']==='webex'&&$d['entity']==='ubunifu-institute'&&$d['state']==='stored','Direct transcript original retained exactly with provider context, without AI');
 $before=$calls;pd(mart_import('meetings_webex_transcripts',$uid,$input,$http,$tokenFn,$content)['id']===$d['id']&&$rawCalls===1&&$calls===$before,'Duplicate import reopens verified local original without provider calls');
 $teams=mart_discover('meetings_microsoft_transcripts',$uid,['join'=>$join],$http,$tokenFn);
 $ti=['selection'=>array_key_first($teams['rows']),'revision'=>$teams['revision'],'format'=>'vtt','entity'=>'ubunifu-institute','confirm'=>'1'];
 $d2=mart_import('meetings_microsoft_transcripts',$uid,$ti,$http,$tokenFn,$content);$artifactDocs[]=$d2;
 pd($d2['id']!==$d['id']&&$d2['provider_source']['provider']==='microsoft'&&docbox_bytes($d2)===$raw,'Identical bytes from different providers retain independent source provenance');
 $manual=docbox_store($uid,['storage_consent'=>'1','request_id'=>bin2hex(random_bytes(16)),'entity'=>'ubunifu-institute','title'=>'Fixture manual transcript'],$raw,'manual.txt');$artifactDocs[]=$manual;
 pd($manual['id']!==$d['id']&&$manual['id']!==$d2['id']&&!isset($manual['provider_source']),'Manual source never impersonates provider provenance');
 $handoff=['version'=>$d['version'],'confirm'=>'1','meeting_date'=>'2026-12-11','first_line'=>'1','last_line'=>''];
 px(fn()=>docbox_transcript_handoff($uid,$d['id'],array_replace($handoff,['confirm'=>'0'])));
 px(fn()=>docbox_transcript_handoff($uid+1,$d['id'],$handoff));
 px(fn()=>docbox_transcript_handoff($uid,$d['id'],array_replace($handoff,['version'=>0])));
 px(fn()=>docbox_transcript_handoff($uid,$d['id'],array_replace($handoff,['last_line'=>'999999'])));
 px(fn()=>docbox_transcript_handoff($uid,$manual['id'],array_replace($handoff,['version'=>$manual['version']])));
 $before=$calls;$artifactNote=docbox_transcript_handoff($uid,$d['id'],$handoff);
 $artifactSource=$artifactNote['meeting_source'];
 pd($artifactSource['kind']==='provider_transcript'&&$artifactSource['document_id']===$d['id']&&$artifactSource['document_sha256']===$d['sha256']&&$artifactNote['entity']==='ubunifu-institute'&&str_contains($artifactNote['notes'],docbox_text($raw)),'Original Webex transcript lines become private source-linked meeting notes without an intermediate AI summary');
 pd($artifactSource['excerpt_sha256']===hash('sha256',docbox_text($raw))&&$artifactNote['date']==='2026-12-11','Selected transcript digest and explicit meeting date retained');
 pd(docbox_transcript_handoff($uid,$d['id'],$handoff)['id']===$artifactNote['id'],'Repeated original transcript range reopens same private note');
 $teamsNote=docbox_transcript_handoff($uid,$d2['id'],array_replace($handoff,['version'=>$d2['version']]));
 pd($teamsNote['id']!==$artifactNote['id']&&$teamsNote['meeting_source']['provider']==='microsoft'&&$calls===$before,'Teams and Webex notes retain distinct identity; no provider fetch during local handoff');
 pd(docbox_bytes($d)===$raw&&docbox_owned($uid,$d['id'])['state']==='stored','Original bytes and interpretation state unchanged');

 px(fn()=>mart_import('meetings_webex_transcripts',$uid,array_replace($input,['revision'=>'changed']),$http,$tokenFn,$content));
 px(fn()=>mart_content_validate(['type'=>'text/html','bytes'=>$raw],'vtt'));
 px(fn()=>mart_content_validate(['type'=>'text/vtt','bytes'=>'not a transcript'],'vtt'));
 px(fn()=>mart_content_validate(['type'=>'text/vtt','bytes'=>str_repeat('a',200001)],'vtt'));
 pd(mart_content_validate(['type'=>'application/vnd.microsoft.graph.transcript+text','bytes'=>'00:00:01.000 Synthetic unattributed discussion'],'unattributed')==='00:00:01.000 Synthetic unattributed discussion','Explicit unattributed Teams format supported');
 $fresh=comm_get(mart_stage_key('meetings_webex_transcripts',$uid));$fresh['expires']=time()-1;comm_put(mart_stage_key('meetings_webex_transcripts',$uid),$fresh);px(fn()=>mart_import('meetings_webex_transcripts',$uid,$input,$http,$tokenFn,$content));

 // Owner-authorised, finite metadata-only watch; synthetic provider transport.
 $watchOwner=comm_config();$watchFlag=getenv('WAITHAKA_MEETING_ARTIFACT_WATCH_ENABLED');$watchClock=time();
 try{
  comm_put('config',array_replace($watchOwner,['owner'=>$uid]));
  $googleSubject='fixture-meet-watch';$googleScopes=['openid','profile','email','https://www.googleapis.com/auth/meetings.space.readonly'];
  publishing_save_observed_connection('google_meet',['access_token'=>'fixture-artifact-token','expires_at'=>time()+3600],$googleScopes,['id'=>$googleSubject,'name'=>'Fixture Meet account','resources'=>[['id'=>$googleSubject,'name'=>'Fixture','type'=>'personal_meeting_account']]],$uid);
  publishing_confirm_connection('google_meet',$googleSubject,$uid);
  $watchTransport=static function($method,$url,$headers)use($http,&$calls,$googleSubject){
   if($url==='https://openidconnect.googleapis.com/v1/userinfo'){$calls++;pd($method==='GET'&&$headers===['Authorization: Bearer fixture-artifact-token'],'Google identity is an authenticated GET');return ['data'=>['sub'=>$googleSubject]];}
   if(str_starts_with($url,'https://meet.googleapis.com/v2/')){
    $calls++;pd($method==='GET'&&$headers===['Authorization: Bearer fixture-artifact-token'],'Google watches only read bounded artifact metadata');
    if($url==='https://meet.googleapis.com/v2/conferenceRecords/conf-watch/recordings?pageSize=30')return ['data'=>['recordings'=>[['name'=>'conferenceRecords/conf-watch/recordings/r-watch','state'=>'FILE_GENERATED','startTime'=>'2026-12-11T09:00:00Z','endTime'=>'2026-12-11T09:01:00Z','driveDestination'=>['file'=>'fixture-private-file']]],'nextPageToken'=>'bounded']];
    if($url==='https://meet.googleapis.com/v2/conferenceRecords/conf-watch/transcripts?pageSize=30')return ['data'=>['transcripts'=>[['name'=>'conferenceRecords/conf-watch/transcripts/t-watch','state'=>'FILE_GENERATED','startTime'=>'2026-12-11T09:00:00Z','endTime'=>'2026-12-11T09:01:00Z','docsDestination'=>['document'=>'fixture-private-doc']]]]];
    throw new LogicException('Watch must never retrieve transcript entries or media.');
   }
   return $http($method,$url,$headers);
  };

  // Google Meet Pub/Sub notices: local RSA fixture and bounded metadata review.
  $meetEventEnv=[];foreach(['OWNER','EMAIL','SUBJECT','SUBSCRIPTION','SOURCE','SPACE','ENABLED']as$k)$meetEventEnv[$k]=getenv('WAITHAKA_MEET_EVENT_'.$k);
  try{
   foreach(['OWNER'=>(string)$uid,'EMAIL'=>'fixture-push@fixture-project.iam.gserviceaccount.com','SUBJECT'=>'111111111111111111111','SUBSCRIPTION'=>'projects/fixture-project/subscriptions/meet-push','SOURCE'=>'//workspaceevents.googleapis.com/subscriptions/fixture-meet','SPACE'=>'spaces/fixtureSpace','ENABLED'=>'1']as$k=>$v)putenv('WAITHAKA_MEET_EVENT_'.$k.'='.$v);
   $cfg=meet_notice_config();$clock=time();$conf='conferenceRecords/conf-notice';$name=$conf.'/transcripts/t-notice';
   $rsa=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);$public=openssl_pkey_get_details($rsa)['key'];
   $p=['iss'=>'https://accounts.google.com','aud'=>$cfg['audience'],'email'=>$cfg['email'],'email_verified'=>true,'sub'=>$cfg['subject'],'iat'=>$clock-100,'exp'=>$clock+3500];
   $encoded=meeting_room_b64(json_encode(['alg'=>'RS256','kid'=>'fixture-key'])).'.'.meeting_room_b64(json_encode($p));openssl_sign($encoded,$signature,$rsa,OPENSSL_ALGO_SHA256);$bearer='Bearer '.$encoded.'.'.meeting_room_b64($signature);
   $cert=static fn($kid,$t)=>$kid==='fixture-key'?$public:null;
   $auth=['action'=>'meet-authorize','conference'=>$conf,'entity'=>'ubunifu-institute','confirm'=>'1'];
   $startCalls=$calls;$oldWatches=mart_watch_rows($uid);$oldRetention=mart_retention_rows($uid);
   px(fn()=>meet_notice_change($uid,array_replace($auth,['confirm'=>'0']),$clock));px(fn()=>meet_notice_change($uid,array_replace($auth,['entity'=>'unassigned']),$clock));px(fn()=>meet_notice_change($uid+1,$auth,$clock));
   $r=meet_notice_change($uid,$auth,$clock);px(fn()=>meet_notice_change($uid,$auth,$clock));
   $event=['subscription'=>$cfg['subscription'],'message'=>['attributes'=>['ce-type'=>'google.workspace.meet.transcript.v2.fileGenerated','ce-source'=>$cfg['source'],'ce-subject'=>'//meet.googleapis.com/'.$cfg['space'],'ce-id'=>'fixture-event','ce-time'=>gmdate('Y-m-d\TH:i:s\Z',$clock),'ce-specversion'=>'1.0','ce-datacontenttype'=>'application/json'],'data'=>base64_encode(json_encode(['transcript'=>['name'=>$name]]))]];
   $deliver=static fn($d,$t)=>meet_notice_receive(json_encode($d,JSON_THROW_ON_ERROR),$bearer,$t,$cert);
   pd(meet_notice_receive(json_encode($event),'Bearer invalid',$clock,$cert)===401,'Unauthenticated push cannot create a receipt');
   $other=$event;$other['message']['attributes']['ce-source']='//workspaceevents.googleapis.com/subscriptions/other';$deliver($other,$clock);
   $other=$event;$other['message']['attributes']['ce-time']=gmdate('Y-m-d\TH:i:s\Z',$clock-1);$deliver($other,$clock);
   putenv('WAITHAKA_MEET_EVENT_SPACE=spaces/otherSpace');
   try{$other=$event;$other['message']['attributes']['ce-subject']='//meet.googleapis.com/spaces/otherSpace';$deliver($other,$clock);}finally{putenv('WAITHAKA_MEET_EVENT_SPACE=spaces/fixtureSpace');}
   pd(meet_notice_rows($uid)[$r['id']]['state']==='authorized','Changed space, subscription or preconsent event cannot create receipt');
   $paused=meet_notice_change($uid,array_replace($auth,['conference'=>'conferenceRecords/pausedNotice']),$clock);
   meet_notice_change($uid,['action'=>'meet-pause','id'=>$paused['id'],'version'=>(string)$paused['version'],'confirm'=>'1'],$clock);
   $other=$event;$other['message']['data']=base64_encode(json_encode(['transcript'=>['name'=>'conferenceRecords/pausedNotice/transcripts/t']]));$deliver($other,$clock);
   pd(meet_notice_rows($uid)[$paused['id']]['receipt']===null,'Paused occurrence receives no notice');
   $expired=meet_notice_change($uid,array_replace($auth,['conference'=>'conferenceRecords/expiredNotice']),$clock-7*86400);
   $other=$event;$other['message']['data']=base64_encode(json_encode(['transcript'=>['name'=>'conferenceRecords/expiredNotice/transcripts/t']]));$deliver($other,$clock);
   pd(meet_notice_rows($uid)[$expired['id']]['receipt']===null,'Expired occurrence receives no notice');
   pd($deliver($event,$clock)===204,'Authenticated exact Google event accepted');
   $receipt=meet_notice_rows($uid)[$r['id']];$deliver($event,$clock+1);
   pd($receipt['state']==='received'&&$receipt['receipt']['transcript']===$name&&$receipt['entity']==='ubunifu-institute'&&meet_notice_rows($uid)[$r['id']]===$receipt,'Deduplicated exact receipt retains organisation and transcript name only');
   pd(!str_contains(json_encode(meet_notice_rows($uid)),$bearer)&&$calls===$startCalls&&mart_watch_rows($uid)===$oldWatches&&mart_retention_rows($uid)===$oldRetention,'Notice intake neither retains credential nor changes provider reads, polling or content retention');
   $wrongSpace=false;$read=static function($method,$url,$headers)use(&$calls,&$wrongSpace,$conf,$name,$watchTransport){
    if($url==='https://meet.googleapis.com/v2/'.$conf){$calls++;pd($method==='GET','Conference metadata GET only');return ['data'=>['name'=>$conf,'space'=>$wrongSpace?'spaces/otherSpace':'spaces/fixtureSpace']];}
    if($url==='https://meet.googleapis.com/v2/'.$name){$calls++;pd($method==='GET','Exact notified transcript metadata GET only');return ['data'=>['name'=>$name,'state'=>'FILE_GENERATED','startTime'=>'2026-12-11T09:00:00Z','endTime'=>'2026-12-11T09:01:00Z']];}
    return $watchTransport($method,$url,$headers);
   };
   $review=['id'=>$r['id'],'version'=>(string)$receipt['version'],'confirm'=>'1'];
   px(fn()=>meet_notice_review($uid,array_replace($review,['confirm'=>'0']),$read,$tokenFn));px(fn()=>meet_notice_review($uid,$review));px(fn()=>meet_notice_review($uid+1,$review,$read,$tokenFn));
   pd($calls===$startCalls,'No read without separate review consent');
   $wrongSpace=true;px(fn()=>meet_notice_review($uid,$review,$read,$tokenFn));$wrongSpace=false;
   $selected=meet_notice_review($uid,$review,$read,$tokenFn);
   pd($selected['conference']===$conf&&$selected['event_entity']==='ubunifu-institute'&&count($selected['artifacts'])===1&&$selected['artifacts'][0]['name']===$name&&$calls===$startCalls+5,'Fresh review verifies identity, conference space and exact notified transcript, not entries');
  }finally{
   foreach($meetEventEnv as$k=>$v)putenv($v===false?'WAITHAKA_MEET_EVENT_'.$k:'WAITHAKA_MEET_EVENT_'.$k.'='.$v);
   db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.meet_notice_key($uid)]);
  }


  // Webex exact-instance signed event: synthetic registration and scoped list only.
  $webexEventEnv=[];foreach(['SECRET','OWNER','REGISTRATION','ORG','APP','CREATOR','INSTANCE','ENABLED','ALLOW_LEGACY']as$k)$webexEventEnv[$k]=getenv('WAITHAKA_WEBEX_EVENT_'.$k);
  try{
   $webexInstance=str_repeat('a',32).'_I_123456789';$eventSecret='synthetic-webex-event-signing-secret';$eventClock=time();
   foreach(['SECRET'=>$eventSecret,'OWNER'=>(string)$uid,'REGISTRATION'=>'fixture-registration','ORG'=>'fixture-org','APP'=>'fixture-app','CREATOR'=>'artifact-fixture-webex','INSTANCE'=>$webexInstance,'ENABLED'=>'1','ALLOW_LEGACY'=>'0']as$k=>$v)putenv('WAITHAKA_WEBEX_EVENT_'.$k.'='.$v);
   $auth=['action'=>'webex-authorize','instance'=>$webexInstance,'entity'=>'goblis-foundation','confirm'=>'1'];
   $beforeCalls=$calls;$beforeRaw=$rawCalls;$beforeWatches=mart_watch_rows($uid);$beforeRetention=mart_retention_rows($uid);
   px(fn()=>webex_notice_change($uid,array_replace($auth,['confirm'=>'0']),$eventClock));
   px(fn()=>webex_notice_change($uid,array_replace($auth,['entity'=>'unassigned']),$eventClock));
   px(fn()=>webex_notice_change($uid,array_replace($auth,['instance'=>str_repeat('b',32).'_I_123456789']),$eventClock));
   px(fn()=>webex_notice_change($uid+1,$auth,$eventClock));
   $r=webex_notice_change($uid,$auth,$eventClock);px(fn()=>webex_notice_change($uid,array_replace($auth,['entity'=>'personal']),$eventClock));
   $event=['id'=>'fixture-registration','orgId'=>'fixture-org','appId'=>'fixture-app','createdBy'=>'artifact-fixture-webex','ownedBy'=>'creator','status'=>'active','targetUrl'=>'https://www.waithakandegwa.com/hooks/webex-meetings','resource'=>'meetingTranscripts','event'=>'created','data'=>['meetingId'=>$webexInstance,'id'=>'notified-transcript','hostUserId'=>'artifact-fixture-webex','hostEmail'=>'fixture@example.invalid','vttDownloadLink'=>'https://evil.invalid/never-follow','title'=>'private fixture title']];
   $deliver=static function($data,$now,$secret) {
    $raw=json_encode($data,JSON_THROW_ON_ERROR);
    return webex_notice_receive($raw,'SHA-256='.hash_hmac('sha256',$raw,$secret).', SHA-512='.hash_hmac('sha512',$raw,$secret),null,$now);
   };
   pd($deliver($event,$eventClock,'invalid-secret')===401,'Wrong signature is denied');
   foreach(['id'=>'other-registration','orgId'=>'other-org','appId'=>'other-app','createdBy'=>'other-creator','ownedBy'=>'org','resource'=>'recordings']as$k=>$v)$deliver(array_replace($event,[$k=>$v]),$eventClock,$eventSecret);
   $other=$event;$other['data']['meetingId']=str_repeat('b',32).'_I_123456789';$deliver($other,$eventClock,$eventSecret);
   $other=$event;$other['data']['hostUserId']='wrong-host';$deliver($other,$eventClock,$eventSecret);
   set_setting('publishing.meetings_webex_transcripts.client_secret','rotated-webex-fixture-secret',true);
   try{$deliver($event,$eventClock,$eventSecret);}finally{set_setting('publishing.meetings_webex_transcripts.client_secret','fixture-artifact-secret',true);}
   putenv('WAITHAKA_WEBEX_EVENT_SECRET=rotated-webex-signing-secret-12345678');
   try{$deliver($event,$eventClock,'rotated-webex-signing-secret-12345678');}finally{putenv('WAITHAKA_WEBEX_EVENT_SECRET='.$eventSecret);}
   pd(webex_notice_rows($uid)[$r['id']]['state']==='authorized','Wrong identity, instance, grant or secret cannot create receipt');
   // Separate registration configurations for paused and expired occurrences.
   foreach(['paused','expired']as$state){
    $instance=str_repeat($state==='paused'?'c':'d',32).'_I_123456789';
    putenv('WAITHAKA_WEBEX_EVENT_INSTANCE='.$instance);putenv('WAITHAKA_WEBEX_EVENT_REGISTRATION=fixture-'.$state);
    $otherRow=webex_notice_change($uid,array_replace($auth,['instance'=>$instance]),$state==='expired'?$eventClock-7*86400:$eventClock);
    if($state==='paused')webex_notice_change($uid,['action'=>'webex-pause','id'=>$otherRow['id'],'version'=>(string)$otherRow['version'],'confirm'=>'1'],$eventClock);
    $other=$event;$other['id']='fixture-'.$state;$other['data']['meetingId']=$instance;$deliver($other,$eventClock,$eventSecret);
    pd(webex_notice_rows($uid)[$otherRow['id']]['receipt']===null,'Paused or expired occurrence cannot create receipt');
   }
   putenv('WAITHAKA_WEBEX_EVENT_INSTANCE='.$webexInstance);putenv('WAITHAKA_WEBEX_EVENT_REGISTRATION=fixture-registration');
   pd($deliver($event,$eventClock,$eventSecret)===204,'Exact signed event acknowledged');
   $receipt=webex_notice_rows($uid)[$r['id']];$deliver($event,$eventClock+1,$eventSecret);
   pd($receipt['state']==='received'&&$receipt['receipt']['transcript']==='notified-transcript'&&$receipt['entity']==='goblis-foundation'&&webex_notice_rows($uid)[$r['id']]===$receipt,'Receipt is exact and duplicate-safe');
   $saved=json_encode(webex_notice_rows($uid));
   pd(!str_contains($saved,$eventSecret)&&!str_contains($saved,'fixture@example.invalid')&&!str_contains($saved,'evil.invalid')&&!str_contains($saved,'private fixture title'),'No raw webhook secrets, participant or download data retained');
   pd($calls===$beforeCalls&&$rawCalls===$beforeRaw&&mart_watch_rows($uid)===$beforeWatches&&mart_retention_rows($uid)===$beforeRetention,'Intake does not modify artifact watches, content retention or provider resources');
   $missing=false;$read=static function($method,$url,$headers)use($http,$webexInstance,&$calls,&$missing){
    if(str_starts_with($url,'https://webexapis.com/v1/meetingTranscripts?')){
     $calls++;parse_str(parse_url($url,PHP_URL_QUERY),$q);
     pd($method==='GET'&&$q['meetingId']===$webexInstance&&$headers===['Authorization: Bearer fixture-artifact-token'],'Fresh exact occurrence metadata only');
     $rows=[['id'=>'unrelated-transcript','meetingId'=>$webexInstance,'startTime'=>'2026-12-11T09:00:00Z']];
     if(!$missing)$rows[]=['id'=>'notified-transcript','meetingId'=>$webexInstance,'startTime'=>'2026-12-11T09:01:00Z','vttDownloadLink'=>'https://evil.invalid/never-follow'];
     return ['data'=>['items'=>$rows]];
    }
    return $http($method,$url,$headers);
   };
   $review=['id'=>$r['id'],'version'=>(string)$receipt['version'],'confirm'=>'1'];
   px(fn()=>webex_notice_review($uid,array_replace($review,['confirm'=>'0']),$read,$tokenFn));px(fn()=>webex_notice_review($uid,$review));px(fn()=>webex_notice_review($uid+1,$review,$read,$tokenFn));
   pd($calls===$beforeCalls,'No metadata read before separate owner consent');
   $previousStage=comm_get(mart_stage_key('meetings_webex_transcripts',$uid),[]);
   $missing=true;px(fn()=>webex_notice_review($uid,$review,$read,$tokenFn));$missing=false;
   pd(comm_get(mart_stage_key('meetings_webex_transcripts',$uid),[])===$previousStage,'Missing notified transcript does not replace existing preview');
   $result=webex_notice_review($uid,$review,$read,$tokenFn);
   pd($result['meeting']===$webexInstance&&$result['watch_entity']==='goblis-foundation'&&count($result['rows'])===1&&reset($result['rows'])['id']==='notified-transcript'&&$calls===$beforeCalls+4&&$rawCalls===$beforeRaw,'Exact notified transcript and explicit organisation re-enter existing retention workflow; no content read');
   pd(comm_get(mart_stage_key('meetings_webex_transcripts',$uid))===$result,'Only reviewed exact transcript staged');
   comm_put(mart_stage_key('meetings_webex_transcripts',$uid),$previousStage);
  }finally{
   foreach($webexEventEnv as$k=>$v)putenv($v===false?'WAITHAKA_WEBEX_EVENT_'.$k:'WAITHAKA_WEBEX_EVENT_'.$k.'='.$v);
   db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.webex_notice_key($uid)]);
  }

  $watchIds=[];$watchBase=['action'=>'watch-create','entity'=>'ubunifu-institute','label'=>'Synthetic artifact watch','confirm'=>'1'];
  $webWatch=$watchBase+['watch_provider'=>'webex','target'=>'meeting_I_123'];
  $before=$calls;$beforeRaw=$rawCalls;
  px(fn()=>mart_watch_change($uid,array_replace($webWatch,['confirm'=>'0']),$watchClock));
  px(fn()=>mart_watch_change($uid+1,$webWatch,$watchClock));
  px(fn()=>mart_watch_change($uid,array_replace($webWatch,['target'=>'../unsafe']),$watchClock));
  pd(mart_watch_rows($uid)===[]&&$calls===$before,'Watch authorization requires owner, exact safe target and confirmation');
  foreach(['webex'=>'meeting_I_123','microsoft'=>$join,'zoom'=>'','google'=>'conferenceRecords/conf-watch']as$p=>$target){
   $w=mart_watch_change($uid,$watchBase+['watch_provider'=>$p,'target'=>$target],$watchClock);$watchIds[$p]=$w['id'];
   pd($w['expires']===$watchClock+7*86400&&$w['state']==='enabled'&&$w['last']===null,'Finite opt-in watch retains unknown availability');
  }
  px(fn()=>mart_watch_change($uid,$webWatch,$watchClock));
  pd($calls===$before,'Local watch setup and duplicate rejection perform no external reads');
  putenv('WAITHAKA_MEETING_ARTIFACT_WATCH_ENABLED');pd(mart_watch_work($uid,$watchClock,$watchTransport,$tokenFn)['enabled']===false&&$calls===$before,'Disabled runtime cannot poll even with an authorized watch');
  putenv('WAITHAKA_MEETING_ARTIFACT_WATCH_ENABLED=1');
  pd(mart_watch_work($uid,$watchClock)['enabled']===false&&$calls===$before,'Test worker without synthetic transport cannot call a provider');
  $stageBefore=comm_get(mart_stage_key('meetings_webex_transcripts',$uid));
  pd(mart_watch_work($uid,$watchClock,$watchTransport,$tokenFn)['checked']===1,'One due watch per worker invocation');
  pd(count(array_filter(mart_watch_rows($uid),static fn($w)=>$w['last']!==null))===1,'Only one watch observed by first invocation');
  for($i=0;$i<3;$i++)pd(mart_watch_work($uid,$watchClock,$watchTransport,$tokenFn)['checked']===1,'Remaining due watches use existing provider readers');
  $watches=mart_watch_rows($uid);pd(count($watches)===4&&count(array_filter($watches,static fn($w)=>$w['attempts']===1&&$w['last']!==null&&$w['next']===$watchClock+21600))===4,'All four exact watches retain metadata and schedule the next eligible six-hour read');
  pd($watches[$watchIds['google']]['last']['limited']&&count($watches[$watchIds['google']]['last']['items'])===2&&$watches[$watchIds['zoom']]['last']['limited'],'Provider first-page limitations remain visible');
  $watchJson=json_encode($watches);pd(!str_contains($watchJson,'fixture-private-file')&&!str_contains($watchJson,'fixture-private-doc')&&!str_contains($watchJson,'evil.invalid')&&!str_contains($watchJson,'fixture-artifact-token')&&!str_contains($watchJson,'Fixture discussion'),'No download links, tokens, recording or transcript contents retained');
  pd(comm_get(mart_stage_key('meetings_webex_transcripts',$uid))===$stageBefore&&$rawCalls===$beforeRaw,'Automatic reads never replace a manual selection or download content');
  $before=$calls;pd(mart_watch_work($uid,$watchClock+60,$watchTransport,$tokenFn)['checked']===0&&$calls===$before,'Cadence prevents premature duplicate polling');
  foreach(['microsoft','zoom','google']as$p){
   $w=$watches[$watchIds[$p]];
   mart_watch_change($uid,['action'=>'watch-pause','id'=>$w['id'],'version'=>(string)$w['version'],'confirm'=>'1'],$watchClock);
   px(fn()=>mart_watch_change($uid,['action'=>'watch-pause','id'=>$w['id'],'version'=>(string)$w['version'],'confirm'=>'1'],$watchClock));
  }
  $oldWeb=$watches[$watchIds['webex']];$wrongIdentity=true;
  pd(mart_watch_work($uid,$watchClock+21600,$watchTransport,$tokenFn)['attention']===1,'Identity mismatch stops the authorized watch');$wrongIdentity=false;
  $failedWeb=mart_watch_rows($uid)[$oldWeb['id']];pd($failedWeb['state']==='attention'&&$failedWeb['last']===$oldWeb['last']&&$failedWeb['next']===null,'Failed poll preserves last successful observation without automatic retry');
  $before=$calls;pd(mart_watch_work($uid,$watchClock+43200,$watchTransport,$tokenFn)['checked']===0&&$calls===$before,'Paused and unsuccessful watches do not silently restart');
  $renewed=mart_watch_change($uid,['action'=>'watch-renew','id'=>$oldWeb['id'],'version'=>(string)$failedWeb['version'],'confirm'=>'1'],$watchClock+43200);
  pd($renewed['attempts']===0&&$renewed['last']===$oldWeb['last'],'Explicit renewal retains prior observation');
  set_setting('publishing.meetings_webex_transcripts.client_secret','changed-fixture-secret',true);
  try{$before=$calls;pd(mart_watch_work($uid,$watchClock+43200,$watchTransport,$tokenFn)['attention']===1&&$calls===$before,'Changed separate OAuth application blocks polling before provider contact');}
  finally{set_setting('publishing.meetings_webex_transcripts.client_secret','fixture-artifact-secret',true);}
  $changedWeb=mart_watch_rows($uid)[$oldWeb['id']];
  $renewed=mart_watch_change($uid,['action'=>'watch-renew','id'=>$oldWeb['id'],'version'=>(string)$changedWeb['version'],'confirm'=>'1'],$watchClock+43200);
  $before=$calls;mart_watch_work($uid,$renewed['expires'],$watchTransport,$tokenFn);
  pd(mart_watch_rows($uid)[$oldWeb['id']]['state']==='expired'&&$calls===$before,'Expired consent cannot trigger a provider read');

  // Deferred retention binds a single selected source, independent of later discovery.
  $retentionFlag=getenv('WAITHAKA_MEETING_TRANSCRIPT_RETENTION_ENABLED');$now=time();$meetCopyId=null;
  try{
   $webPreview=mart_discover('meetings_webex_transcripts',$uid,['meeting'=>'meeting_I_123'],$http,$tokenFn);
   $webRetention=['action'=>'retention-queue','service'=>'meetings_webex_transcripts','selection'=>array_key_first($webPreview['rows']),'revision'=>$webPreview['revision'],'format'=>'vtt','entity'=>'personal','confirm'=>'1'];
   $before=$calls;$beforeRaw=$rawCalls;
   px(fn()=>mart_retention_change($uid,array_replace($webRetention,['confirm'=>'0']),$now));
   px(fn()=>mart_retention_change($uid+1,$webRetention,$now));
   px(fn()=>mart_retention_change($uid,array_replace($webRetention,['revision'=>'changed']),$now));
   px(fn()=>mart_retention_change($uid,array_replace($webRetention,['service'=>'meetings_zoom_recordings']),$now));
   pd(mart_retention_rows($uid)===[]&&$calls===$before&&$rawCalls===$beforeRaw,'No unauthorized source retention or provider read');
   $webJob=mart_retention_change($uid,$webRetention,$now);
   px(fn()=>mart_retention_change($uid,$webRetention,$now));
   pd($webJob['state']==='pending'&&$webJob['expires']===$now+86400&&count($webJob['stage']['rows'])===1&&$calls===$before,'Exact selected row is independently authorized once, without a read');
   $teamPreview=mart_discover('meetings_microsoft_transcripts',$uid,['join'=>$join],$http,$tokenFn);
   $teamRetention=['action'=>'retention-queue','service'=>'meetings_microsoft_transcripts','selection'=>array_key_first($teamPreview['rows']),'revision'=>$teamPreview['revision'],'format'=>'vtt','entity'=>'personal','confirm'=>'1'];
   $cancelJob=mart_retention_change($uid,$teamRetention,$now);
   mart_retention_change($uid,['action'=>'retention-cancel','id'=>$cancelJob['id'],'version'=>(string)$cancelJob['version'],'confirm'=>'1'],$now);
   px(fn()=>mart_retention_change($uid,['action'=>'retention-cancel','id'=>$cancelJob['id'],'version'=>(string)$cancelJob['version'],'confirm'=>'1'],$now));
   $teamJob=mart_retention_change($uid,array_replace($teamRetention,['entity'=>'goblis-foundation']),$now);
   $googleBinding=mart_watch_binding('google',$uid);
   $googleJob=mart_retention_change($uid,['action'=>'retention-queue','service'=>'google_meet','transcript'=>'conferenceRecords/conf-retention/transcripts/t-retention','fingerprint'=>$googleBinding['fingerprint'],'entity'=>'goblis-foundation','confirm'=>'1'],$now);
   $replacement=mart_discover('meetings_webex_transcripts',$uid,['meeting'=>'meeting_I_123'],$http,$tokenFn);
   $replacementStage=comm_get(mart_stage_key('meetings_webex_transcripts',$uid));
   pd($replacement['revision']!==$webPreview['revision'],'Manual discovery selection replaced independently');
   $retentionHttp=static function($method,$url,$headers)use($watchTransport,&$calls){
    $base='https://meet.googleapis.com/v2/conferenceRecords/conf-retention/transcripts/t-retention';
    if($url===$base){$calls++;pd($method==='GET','Exact Google transcript read');return ['data'=>['name'=>'conferenceRecords/conf-retention/transcripts/t-retention','state'=>'FILE_GENERATED','startTime'=>'2026-12-11T09:00:00Z','endTime'=>'2026-12-11T09:01:00Z']];}
    if(str_starts_with($url,$base.'/entries?')){$calls++;pd($method==='GET','Exact Google transcript entries read');return ['data'=>['transcriptEntries'=>[['name'=>'conferenceRecords/conf-retention/transcripts/t-retention/entries/e1','participant'=>'conferenceRecords/conf-retention/participants/p1','text'=>'Synthetic retained Google discussion','startTime'=>'2026-12-11T09:00:00Z','endTime'=>'2026-12-11T09:00:01Z']]]];}
    return $watchTransport($method,$url,$headers);
   };
   putenv('WAITHAKA_MEETING_TRANSCRIPT_RETENTION_ENABLED');$before=$calls;
   pd(mart_retention_work($uid,$now,$retentionHttp,$tokenFn,$content)['enabled']===false&&$calls===$before,'Disabled deferred retention makes no external calls');
   putenv('WAITHAKA_MEETING_TRANSCRIPT_RETENTION_ENABLED=1');
   pd(mart_retention_work($uid,$now)['enabled']===false&&$calls===$before,'Test worker cannot run real provider retention');
   for($i=0;$i<3;$i++)pd(mart_retention_work($uid,$now,$retentionHttp,$tokenFn,$content)['prepared']===1,'One authorized transcript retained per invocation');
   $retained=mart_retention_rows($uid);
   foreach([$webJob,$teamJob]as$j){$row=$retained[$j['id']];$source=docbox_owned($uid,$row['result']['id']);$artifactDocs[]=$source;pd($row['state']==='retained'&&$source['entity']===$j['entity']&&docbox_bytes($source)===$raw&&$source['state']==='stored','Selected original stored in its exact organisation without AI');}
   $meetCopyId=$retained[$googleJob['id']]['result']['id'];$savedMeet=gmeet_owned($meetCopyId,$uid);
   pd($savedMeet['entity']==='goblis-foundation'&&$savedMeet['entries'][0]['text']==='Synthetic retained Google discussion','Google copy retains exact selected transcript and organisation');
   $wrongOrg=['kind'=>'google_transcript','copy'=>$meetCopyId,'title'=>'Synthetic retained meeting','first'=>1,'last'=>1,'entity'=>'personal','confirm'=>'1'];
   px(fn()=>meeting_bridge_note($uid,$wrongOrg));
   pd($retained[$cancelJob['id']]['state']==='cancelled'&&$rawCalls===$beforeRaw+2&&comm_get(mart_stage_key('meetings_webex_transcripts',$uid))===$replacementStage,'Cancelled request never runs and deferred retention does not replace a manual preview');
   $before=$calls;pd(mart_retention_work($uid,$now,$retentionHttp,$tokenFn,$content)['checked']===0&&$calls===$before,'Completed and cancelled requests are never replayed');
   pd(!str_contains(json_encode($retained),'Synthetic retained Google discussion')&&!str_contains(json_encode($retained),'Fixture discussion')&&!str_contains(json_encode($retained),'fixture-artifact-token'),'Queue receipts contain no transcript text or credentials');
   $changedJob=mart_retention_change($uid,array_replace($webRetention,['revision'=>$replacement['revision'],'entity'=>'goblis-foundation']),time());
   set_setting('publishing.meetings_webex_transcripts.client_secret','changed-retention-secret',true);
   try{$before=$calls;pd(mart_retention_work($uid,time(),$retentionHttp,$tokenFn,$content)['attention']===1&&$calls===$before&&mart_retention_rows($uid)[$changedJob['id']]['state']==='unconfirmed','Changed grant blocks deferred retention and never retries');}
   finally{set_setting('publishing.meetings_webex_transcripts.client_secret','fixture-artifact-secret',true);}
  }finally{
   putenv($retentionFlag===false?'WAITHAKA_MEETING_TRANSCRIPT_RETENTION_ENABLED':'WAITHAKA_MEETING_TRANSCRIPT_RETENTION_ENABLED='.$retentionFlag);
   if($meetCopyId!==null)gmeet_remove($meetCopyId,$uid);
   db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.mart_retention_key($uid)]);
  }

 }finally{
  $wrongIdentity=false;comm_put('config',$watchOwner);putenv($watchFlag===false?'WAITHAKA_MEETING_ARTIFACT_WATCH_ENABLED':'WAITHAKA_MEETING_ARTIFACT_WATCH_ENABLED='.$watchFlag);
  db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.mart_watch_key($uid)]);
  db()->prepare('DELETE FROM publishing_connections WHERE service=?')->execute(['google_meet']);
 }

 // Separate Zoom transcript scope, exact hosted occurrence and fresh direct URL.
 $zoomOwner=comm_config();$zoomRetFlag=getenv('WAITHAKA_MEETING_TRANSCRIPT_RETENTION_ENABLED');$zoomReadCount=0;$zoomDownloadCount=0;$zoomMode='ready';
 try{
  comm_put('config',array_replace($zoomOwner,['owner'=>$uid]));putenv('WAITHAKA_MEETING_TRANSCRIPT_RETENTION_ENABLED=1');
  $uuid=base64_encode(str_repeat("\xff",16));$zoomUrl='https://us02web.zoom.us/rec/meeting/transcript/download/fixture-safe';
  $zoomHttp=static function($method,$url,$headers)use($http,$uuid,$zoomUrl,&$zoomReadCount,&$zoomMode){
   if($url===mart_zoom_transcript_endpoint($uuid)){
    $zoomReadCount++;pd($method==='GET'&&$headers===['Authorization: Bearer fixture-artifact-token'],'Exact hosted Zoom metadata read only');
    return ['data'=>['meeting_id'=>$zoomMode==='wrong-instance'?base64_encode(str_repeat('a',16)):$uuid,'host_id'=>$zoomMode==='wrong-host'?'other-account':'artifact-fixture-zoom','meeting_topic'=>'Synthetic Zoom transcript','transcript_created_time'=>'2026-12-11T09:00:00Z','can_download'=>$zoomMode!=='not-ready','download_url'=>$zoomMode==='foreign-url'?'https://evil.invalid/rec/meeting/transcript/download/secret':$zoomUrl]];
   }
   return $http($method,$url,$headers);
  };
  $zoomContent=static function($service,$meeting,$id,$format,$headers,$url)use($uuid,$zoomUrl,$raw,&$zoomDownloadCount){
   $zoomDownloadCount++;pd($service==='meetings_zoom_transcripts'&&$meeting===$uuid&&$id===$uuid&&$format==='vtt'&&$url===$zoomUrl&&$headers===['Authorization: Bearer fixture-artifact-token'],'Fresh exact Zoom direct download URL and separately scoped credential');
   return ['type'=>'text/vtt','bytes'=>$raw];
  };
  $before=$calls;
  px(fn()=>mart_discover('meetings_zoom_transcripts',$uid,['meeting'=>'12345678901'],$zoomHttp,$tokenFn));pd($calls===$before&&$zoomReadCount===0,'Numeric recurring meeting number rejected before network');
  foreach(['wrong-instance','wrong-host','not-ready','foreign-url']as$mode){$zoomMode=$mode;px(fn()=>mart_discover('meetings_zoom_transcripts',$uid,['meeting'=>$uuid],$zoomHttp,$tokenFn));}
  $zoomMode='ready';
  $preview=mart_discover('meetings_zoom_transcripts',$uid,['meeting'=>$uuid],$zoomHttp,$tokenFn);$previewKey=array_key_first($preview['rows']);
  pd($preview['rows'][$previewKey]['id']===$uuid&&$zoomDownloadCount===0&&!str_contains(json_encode($preview),$zoomUrl),'Discovery retains exact source metadata, not a reusable download URL or content');
  $in=['selection'=>$previewKey,'revision'=>$preview['revision'],'entity'=>'personal','format'=>'vtt','confirm'=>'1'];
  px(fn()=>mart_import('meetings_zoom_transcripts',$uid,array_replace($in,['confirm'=>'0']),$zoomHttp,$tokenFn,$zoomContent));
  $zoomMode='foreign-url';px(fn()=>mart_import('meetings_zoom_transcripts',$uid,$in,$zoomHttp,$tokenFn,$zoomContent));pd($zoomDownloadCount===0,'Recheck direct URL before forwarding token or retaining content');
  $zoomMode='ready';$zoomDoc=mart_import('meetings_zoom_transcripts',$uid,$in,$zoomHttp,$tokenFn,$zoomContent);$artifactDocs[]=$zoomDoc;
  pd($zoomDownloadCount===1&&$zoomDoc['entity']==='personal'&&docbox_bytes($zoomDoc)===$raw&&docbox_meeting_transcript($zoomDoc),'Retained original Zoom transcript enters same source-linked meeting workflow');
  pd(mart_import('meetings_zoom_transcripts',$uid,$in,$zoomHttp,$tokenFn,$zoomContent)['id']===$zoomDoc['id']&&$zoomDownloadCount===1,'Repeated exact immediate retention reuses existing original');
  $job=mart_retention_change($uid,array_replace($in,['action'=>'retention-queue','service'=>'meetings_zoom_transcripts','entity'=>'labl-group']),time());
  pd(!str_contains(json_encode($job),$zoomUrl)&&$job['service']==='meetings_zoom_transcripts'&&$zoomDownloadCount===1,'Deferred retention keeps only the selected source and separate grant');
  // Rotation of the unrelated inventory credential must not change transcript consent.
  set_setting('publishing.meetings_zoom_recordings.client_secret','changed-inventory-secret',true);
  try{pd(mart_retention_work($uid,time(),$zoomHttp,$tokenFn,$zoomContent)['prepared']===1,'Deferred Zoom transcript uses its own grant, not the recording inventory grant');}
  finally{set_setting('publishing.meetings_zoom_recordings.client_secret','fixture-artifact-secret',true);}
  $result=mart_retention_rows($uid)[$job['id']];$deferred=docbox_owned($uid,$result['result']['id']);$artifactDocs[]=$deferred;
  pd($result['state']==='retained'&&$deferred['entity']==='labl-group'&&$zoomDownloadCount===2&&docbox_bytes($deferred)===$raw&&!str_contains(json_encode($result),$zoomUrl),'Deferred Zoom original stored once in authorized context without download address');
  // Selected signed notification, kept separately from the artifact and retention records.
  $noticeEnv=[];foreach(['WAITHAKA_ZOOM_EVENT_ENABLED','WAITHAKA_ZOOM_EVENT_SECRET','WAITHAKA_ZOOM_EVENT_ACCOUNT_ID','WAITHAKA_ZOOM_EVENT_OWNER_ID']as$k)$noticeEnv[$k]=getenv($k);
  try{
   $secret='synthetic-notice-signing-secret';$noticeTime=time();$account='fixture-zoom-account';
   foreach(['WAITHAKA_ZOOM_EVENT_ENABLED'=>'1','WAITHAKA_ZOOM_EVENT_SECRET'=>$secret,'WAITHAKA_ZOOM_EVENT_ACCOUNT_ID'=>$account,'WAITHAKA_ZOOM_EVENT_OWNER_ID'=>(string)$uid]as$k=>$v)putenv($k.'='.$v);
   $auth=['action'=>'authorize','uuid'=>$uuid,'entity'=>'goblis-foundation','confirm'=>'1'];
   $callsBefore=$calls;$readsBefore=$zoomReadCount;$downloadsBefore=$zoomDownloadCount;$watchBefore=mart_watch_rows($uid);$retentionBefore=mart_retention_rows($uid);
   px(fn()=>zoom_notice_change($uid,array_replace($auth,['confirm'=>'0']),$noticeTime));px(fn()=>zoom_notice_change($uid,array_replace($auth,['entity'=>'unassigned']),$noticeTime));px(fn()=>zoom_notice_change($uid,array_replace($auth,['uuid'=>'12345678901']),$noticeTime));px(fn()=>zoom_notice_change($uid+1,$auth,$noticeTime));
   $r=zoom_notice_change($uid,$auth,$noticeTime);px(fn()=>zoom_notice_change($uid,array_replace($auth,['entity'=>'personal']),$noticeTime));
   $event=['event'=>'recording.transcript_completed','event_ts'=>$noticeTime*1000,'download_token'=>'synthetic-notice-download-token','payload'=>['account_id'=>$account,'object'=>['uuid'=>$uuid,'host_id'=>'artifact-fixture-zoom','topic'=>'Sensitive meeting title','download_url'=>$zoomUrl,'participant_email'=>'fixture@example.invalid']]];
   $deliver=static function(array $d,int $t,?string $signing=null)use($secret){$raw=json_encode($d,JSON_THROW_ON_ERROR);$stamp=(string)$t;return zoom_notice_receive($raw,$stamp,'v0='.hash_hmac('sha256','v0:'.$stamp.':'.$raw,$signing??$secret),$t);};
   $challenge=$deliver(['event'=>'endpoint.url_validation','payload'=>['plainToken'=>'fixture-challenge']],$noticeTime);
   pd($challenge===['status'=>200,'body'=>['plainToken'=>'fixture-challenge','encryptedToken'=>hash_hmac('sha256','fixture-challenge',$secret)]],'Signed endpoint validation does not create a notice');
   pd($deliver($event,$noticeTime,'incorrect-signing-secret')['status']===401,'Incorrect signature rejected');
   $other=$event;$other['payload']['account_id']='other-account';$deliver($other,$noticeTime);
   $other=$event;$other['payload']['object']['host_id']='other-host';$deliver($other,$noticeTime);
   $other=$event;$other['payload']['object']['uuid']=base64_encode(str_repeat('z',16));$deliver($other,$noticeTime);
   $deliver(array_replace($event,['event'=>'recording.completed']),$noticeTime);$deliver(array_replace($event,['event_ts'=>($noticeTime-1)*1000]),$noticeTime);
   set_setting('publishing.meetings_zoom_transcripts.client_secret','rotated-artifact-secret',true);
   try{$deliver($event,$noticeTime);}finally{set_setting('publishing.meetings_zoom_transcripts.client_secret','fixture-artifact-secret',true);}
   putenv('WAITHAKA_ZOOM_EVENT_SECRET=rotated-notice-signing-secret');
   try{$deliver($event,$noticeTime,'rotated-notice-signing-secret');}finally{putenv('WAITHAKA_ZOOM_EVENT_SECRET='.$secret);}
   pd(zoom_notice_rows($uid)[$r['id']]['state']==='authorized','Wrong account, host, occurrence, event kind, preconsent timestamp and changed grants/secrets retain nothing');
   $paused=zoom_notice_change($uid,array_replace($auth,['uuid'=>base64_encode(str_repeat('b',16))]),$noticeTime);
   zoom_notice_change($uid,['action'=>'pause','id'=>$paused['id'],'version'=>(string)$paused['version'],'confirm'=>'1'],$noticeTime);
   $other=$event;$other['payload']['object']['uuid']=$paused['uuid'];$deliver($other,$noticeTime);pd(zoom_notice_rows($uid)[$paused['id']]['state']==='paused','Paused occurrence receives nothing');
   $expired=zoom_notice_change($uid,array_replace($auth,['uuid'=>base64_encode(str_repeat('c',16))]),$noticeTime-7*86400);
   $other=$event;$other['payload']['object']['uuid']=$expired['uuid'];$deliver($other,$noticeTime);pd(zoom_notice_rows($uid)[$expired['id']]['receipt']===null,'Expired local authorization receives nothing');
   pd($deliver($event,$noticeTime)['status']===204,'Exact signed notification acknowledged');
   $receipt=zoom_notice_rows($uid)[$r['id']];$deliver($event,$noticeTime+1);
   pd($receipt['state']==='received'&&$receipt['entity']==='goblis-foundation'&&$receipt['receipt']['event_ts']===$noticeTime*1000&&zoom_notice_rows($uid)[$r['id']]===$receipt,'Duplicate delivery does not create or alter receipt');
   pd(!str_contains(json_encode(zoom_notice_rows($uid)),'synthetic-notice-download-token')&&!str_contains(json_encode(zoom_notice_rows($uid)),$zoomUrl)&&!str_contains(json_encode(zoom_notice_rows($uid)),'Sensitive meeting title')&&!str_contains(json_encode(zoom_notice_rows($uid)),'fixture@example.invalid')&&!str_contains(json_encode(zoom_notice_rows($uid)),$secret),'No raw event contents, signing key, download address or participant details retained');
   pd($calls===$callsBefore&&$zoomReadCount===$readsBefore&&$zoomDownloadCount===$downloadsBefore&&mart_watch_rows($uid)===$watchBefore&&mart_retention_rows($uid)===$retentionBefore,'Event intake never contacts providers, modifies polling or authorizes retention');
   $review=['id'=>$receipt['id'],'version'=>(string)$receipt['version'],'confirm'=>'1'];
   px(fn()=>zoom_notice_review($uid,array_replace($review,['confirm'=>'0']),$zoomHttp,$tokenFn));px(fn()=>zoom_notice_review($uid,$review));px(fn()=>zoom_notice_review($uid+1,$review,$zoomHttp,$tokenFn));
   pd($zoomReadCount===$readsBefore,'No artifact read before separate review consent');
   $report=zoom_notice_review($uid,$review,$zoomHttp,$tokenFn);
   pd($report['meeting']===$uuid&&$report['watch_entity']==='goblis-foundation'&&$zoomReadCount===$readsBefore+1&&$zoomDownloadCount===$downloadsBefore,'Explicit review uses current exact metadata and existing organisation context; no content downloaded');
  }finally{
   foreach($noticeEnv as$k=>$v)putenv($v===false?$k:$k.'='.$v);
   db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.zoom_notice_key($uid)]);
  }

 }finally{
  comm_put('config',$zoomOwner);putenv($zoomRetFlag===false?'WAITHAKA_MEETING_TRANSCRIPT_RETENTION_ENABLED':'WAITHAKA_MEETING_TRANSCRIPT_RETENTION_ENABLED='.$zoomRetFlag);
  db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.mart_retention_key($uid)]);
 }
 pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Artifact reads and retention do not create correspondence');
 echo "PASS: separated OAuth app setup, bounded Zoom inventory, exact Webex/Teams retrieval, source provenance and owner/consent/expiry boundaries.\n";
}finally{foreach($artifactDocs as$d){$path=dirname(__DIR__).'/storage/'.docbox_storage_key($d);if(is_file($path))unlink($path);}}


// Durable meeting commitments, historical reconciliation and daily briefing.
// All source/provider/notification data in this test is synthetic.
$fnote=workspace_note_save($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Follow-through fixture','date'=>'2026-12-11','notes'=>'Agreed: deliver the report. Discuss a possible collaboration.','report'=>'','entity'=>'goblis-foundation']);
$fcontent=meeting_blank();$fcontent['summary']='Reviewed obligation fixture';$fcontent['actions']=[
 ['title'=>'Deliver the report','owner'=>'Fixture owner','classification'=>'agreed','due'=>'2026-12-12','evidence'=>'Agreed: deliver the report.'],
 ['title'=>'Possible collaboration','owner'=>'','classification'=>'proposed','due'=>'','evidence'=>'']
];
$fcontent=meeting_validate($fcontent,$fnote,[],false,true);
$faction=$fcontent['actions'][0];$fid=followup_meeting_id($fnote['id'],$faction);
$draft=meeting_store($uid,$fnote,[],$fcontent,'draft','manual');
pd(!comm_get(followup_key($uid,$fid)),'An unreviewed action does not create an obligation');
$review=meeting_store($uid,$fnote,$draft,$fcontent,'reviewed','manual');
$commitment=followup_owned($uid,$fid);
pd($commitment['state']==='open'&&$commitment['entity']==='goblis-foundation'&&$commitment['due']==='2026-12-12'&&$commitment['source']['revision']===$review['revision'],'Agreed action retained with original deadline, entity and review identity');
pd(!comm_get(followup_key($uid,followup_meeting_id($fnote['id'],$fcontent['actions'][1]))),'Proposals are not automatically obligations');
px(fn()=>followup_owned($uid+1,$fid));px(fn()=>followup_change($uid+1,['id'=>$fid,'version'=>1,'state'=>'completed','reason'=>'not owner','confirm'=>'1']));
$again=meeting_store($uid,$fnote,$review,$fcontent,'reviewed','manual');
pd(followup_owned($uid,$fid)===$commitment,'Unchanged reviewed actions do not duplicate or reset the retained commitment');
$next=$fcontent;$next['actions'][0]['due']='2026-12-15';$next=meeting_validate($next,$fnote,$again,false,true);
$nextReview=meeting_store($uid,$fnote,$again,$next,'reviewed','manual');$newId=followup_meeting_id($fnote['id'],$next['actions'][0]);
pd($newId!==$fid&&followup_owned($uid,$newId)['due']==='2026-12-15'&&followup_owned($uid,$fid)['state']==='open','Changed deadline creates a separate reviewed version; original obligation remains open');
$when=(new DateTimeImmutable('2026-12-13T08:00:00+03:00'))->getTimestamp();
$fv=followup_snapshot($uid,$when,'goblis-foundation');$byId=array_column($fv['rows'],null,'id');
pd($byId[$fid]['deadline']==='overdue'&&$byId[$fid]['source_state']==='action changed or removed'&&$byId[$newId]['deadline']==='soon','Changed action remains overdue and visibly linked to the revised source');
pd(count(array_filter($fv['exceptions'],static fn($x)=>$x['kind']==='proposed action'&&$x['title']==='Possible collaboration'))===1,'Reviewed proposal remains a decision exception');
px(fn()=>followup_change($uid,['id'=>$fid,'version'=>1,'state'=>'superseded','reason'=>'','confirm'=>'1']));
$closed=followup_change($uid,['id'=>$fid,'version'=>1,'state'=>'superseded','reason'=>'Verified revised deadline against the source','confirm'=>'1']);
pd($closed['state']==='superseded'&&$closed['version']===2&&count($closed['history'])===2,'Explicit disposition preserves the prior obligation and decision reason');
px(fn()=>followup_change($uid,['id'=>$fid,'version'=>1,'state'=>'completed','reason'=>'stale','confirm'=>'1']));
$reopened=followup_change($uid,['id'=>$fid,'version'=>2,'state'=>'open','reason'=>'Further verification required','confirm'=>'1']);
pd($reopened['state']==='open'&&$reopened['due']==='2026-12-12','Reopen does not rewrite the original deadline');
$before=followup_owned($uid,$newId);$fnew=workspace_note_save($uid,['id'=>$fnote['id'],'request_id'=>bin2hex(random_bytes(16)),'version'=>$fnote['version'],'title'=>$fnote['title'],'date'=>$fnote['date'],'notes'=>'Source changed after review.','report'=>'','entity'=>'goblis-foundation']);
$rows=array_column(followup_snapshot($uid,$when,'goblis-foundation')['rows'],null,'id');pd($rows[$newId]['state']==='open'&&$rows[$newId]['source_state']==='source changed','Editing a note cannot silently complete or delete reviewed obligations');
$legacy=workspace_note_save($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Legacy reviewed fixture','date'=>'2026-12-11','notes'=>'Agreed: complete legacy work.','report'=>'']);
$legacyContent=meeting_blank();$legacyContent['summary']='Legacy summary';$legacyContent['actions']=[['title'=>'Complete legacy work','owner'=>'','classification'=>'agreed','due'=>'','evidence'=>'Agreed: complete legacy work.']];$legacyContent=meeting_validate($legacyContent,$legacy,[],false,true);
$legacyRecord=$legacyContent+['owner'=>$uid,'note_id'=>$legacy['id'],'source_digest'=>meeting_source_digest($legacy),'source_version'=>$legacy['version'],'revision'=>1,'state'=>'reviewed','reviewed_at'=>time(),'origin'=>'manual','updated'=>time()];
comm_put(meeting_key($uid,$legacy['id']),$legacyRecord);$legacyId=followup_meeting_id($legacy['id'],$legacyContent['actions'][0]);
pd(!comm_get(followup_key($uid,$legacyId)),'Historical fixture predates durable capture');
$view=followup_snapshot($uid,$when);pd(count(array_filter($view['exceptions'],static fn($x)=>$x['kind']==='uncaptured commitment'&&$x['title']==='Complete legacy work'))===1,'Legacy reviewed obligation visible before backfill');
meeting_store($uid,$legacy,$legacyRecord,meeting_blank(),'draft','manual');
pd(followup_owned($uid,$legacyId)['state']==='open','Replacing a legacy reviewed record captures its previous obligation atomically first');
followup_reconcile($uid);pd(followup_reconcile($uid)===0,'Reconciliation replays safely');
$manualInput=['request_id'=>bin2hex(random_bytes(16)),'title'=>'Manual deadline fixture','responsible'=>'Fixture owner','entity'=>'labl-group','timezone'=>'Africa/Nairobi','due'=>'2026-12-13','confirm'=>'1'];
px(fn()=>followup_manual($uid,array_replace($manualInput,['confirm'=>'0'])));
$manual=followup_manual($uid,$manualInput);pd(followup_manual($uid,$manualInput)['id']===$manual['id'],'Repeated manual submission is idempotent');
px(fn()=>followup_manual($uid,array_replace($manualInput,['due'=>'2026-12-14'])));
pd(followup_deadline($manual,(new DateTimeImmutable('2026-12-13T23:59:59+03:00'))->getTimestamp())==='today'&&followup_deadline($manual,(new DateTimeImmutable('2026-12-14T00:00:00+03:00'))->getTimestamp())==='overdue','Date-only deadline stays due through the whole captured local date');
pd(followup_snapshot($uid+1,$when)['counts']['open']===0,'Other writers cannot view retained commitments');
$priorPrefs=comm_get('preferences.'.$uid);$priorFollowup=followup_preferences($uid);
followup_set_preferences($uid,['enabled'=>'1','hour'=>'07:00']);
comm_put('preferences.'.$uid,['timezone'=>'Africa/Nairobi','enabled'=>true,'categories'=>['planner'],'quiet_start'=>'00:00','quiet_end'=>'23:59']);
$fakeBriefs=0;$fakeBrief=static function(array $device)use(&$fakeBriefs):int{$fakeBriefs++;return 201;};
$future=(new DateTimeImmutable('+5 days 08:00',comm_zone('Africa/Nairobi')))->getTimestamp();
followup_worker($uid,$future,$fakeBrief);pd($fakeBriefs===0,'Quiet hours prevent daily briefing');
comm_put('preferences.'.$uid,['timezone'=>'Africa/Nairobi','enabled'=>true,'categories'=>['planner'],'quiet_start'=>'00:00','quiet_end'=>'00:00']);
$expectedDevices=count(array_filter(comm_user_devices($uid),static fn($d)=>!empty($d['enabled'])));
followup_worker($uid,$future+901,$fakeBrief);$day=(new DateTimeImmutable('@'.$future))->setTimezone(comm_zone('Africa/Nairobi'))->format('Y-m-d');
$receipt=comm_get(followup_daily_key($uid,$day));pd($expectedDevices>0&&$fakeBriefs===$expectedDevices&&$receipt['state']==='provider accepted','Daily briefing uses registered devices and stores receipt without claiming delivery');
followup_worker($uid,$future+1802,$fakeBrief);pd($fakeBriefs===$expectedDevices,'Daily briefing never blindly repeats an accepted or uncertain attempt');
comm_put('preferences.'.$uid,$priorPrefs);comm_put('followup.preferences.'.$uid,$priorFollowup);
pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Commitments, reconciliation and briefing create no email');
echo "PASS: reviewed commitment retention, versioned source changes, historical recovery, owner isolation, date-only deadlines, explicit dispositions and deduplicated private briefings.\n";


// Source-owned deadline adapters are read-only and do not treat an application as a grant.
$sourceNow=(new DateTimeImmutable('2026-12-13T08:00:00+03:00'))->getTimestamp();
$e=['id'=>123,'status'=>'waiting','next_action_at'=>'2026-12-13 04:00:00','next_action'=>'Inspect evidence'];
$x=followup_enquiry_exception($e,$sourceNow);
pd($x['critical']&&str_contains($x['reason'],'due or overdue')&&$x['url']==='/write/readers/enquiries/123','Exact UTC enquiry deadline and authoritative source link');
pd(followup_enquiry_exception(array_replace($e,['status'=>'closed']),$sourceNow)===null,'Closed enquiries do not remain an open exception');
pd(!followup_enquiry_exception(array_replace($e,['next_action_at'=>'2026-12-20 08:00:00']),$sourceNow)['critical'],'Future enquiry remains visible without an urgent flag');
pd(str_contains(followup_enquiry_exception(array_replace($e,['next_action_at'=>null]),$sourceNow)['reason'],'No next-action date'),'Undated enquiry is not silently omitted');
pd(followup_utc_timestamp('2026-02-30 12:00:00')===null,'Invalid dates are not normalised into invented deadlines');
$app=['id'=>str_repeat('e',64),'owner'=>$uid,'capacity'=>'individual','status'=>'submitted','title'=>'Application fixture','next_review'=>'2026-12-12','next_action'=>'Check status'];
$a=followup_application_exception($app,$uid,$sourceNow);
pd($a['critical']&&$a['entity']==='personal'&&$a['url']==='/write/applications?id='.$app['id']&&str_contains($a['reason'],'Review overdue'),'Personal application review retains source identity and local deadline');
pd(followup_application_exception($app,$uid+1,$sourceNow)===null&&followup_application_exception(array_replace($app,['capacity'=>'institution']),$uid,$sourceNow)===null,'No cross-owner or institutional grant inference');
pd(followup_application_exception(array_replace($app,['status'=>'awarded','next_review'=>'','next_action'=>'']),$uid,$sourceNow)===null,'Award does not imply a new financial obligation');
pd(followup_application_exception(array_replace($app,['status'=>'declined','next_review'=>'2026-12-13']),$uid,$sourceNow)['critical'],'Explicit recorded review is retained even after an outcome');
$delivery=['id'=>456,'status'=>'ambiguous','available_at'=>'2026-12-13 04:00:00','claimed_at'=>null];
$m=followup_mail_exception($delivery,$sourceNow);pd($m['critical']&&str_contains($m['reason'],'do not automatically resend')&&$m['url']==='/write/correspondence?view=outgoing&q=456','Uncertain correspondence is a read-only exception with exact log link');
pd(followup_mail_exception(array_replace($delivery,['status'=>'sent']),$sourceNow)===null,'Accepted email is not treated as pending');
pd(followup_mail_exception(array_replace($delivery,['status'=>'pending','available_at'=>'2026-12-13 04:59:00']),$sourceNow)===null,'Normal recent pending work does not trigger a stale alert');
comm_put('personal.application.'.$app['id'],$app);
try{
 $x=followup_extra_sources($uid,'personal',$sourceNow);pd(count(array_filter($x['rows'],static fn($r)=>$r['url']==='/write/applications?id='.str_repeat('e',64)))===1,'Read-only owner source adapter includes retained personal review');
 pd(followup_extra_sources($uid+1,'all',$sourceNow)['rows']===[],'Collaborator cannot see owner source exceptions');
 pd(count(array_filter(followup_snapshot($uid,$sourceNow,'personal')['exceptions'],static fn($r)=>$r['url']==='/write/applications?id='.str_repeat('e',64)))===1,'Consolidated follow-through register includes source-linked personal application');
 pd(comm_get('personal.application.'.$app['id'])===$app,'Scan does not mutate source application');
}finally{db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.personal.application.'.$app['id']]);}
pd((followup_owned($uid,$fid)['source']['evidence']??null)==='Agreed: deliver the report.','Original reviewed evidence survives a later source edit');
pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Source adapters perform no mail writes');
echo "PASS: exact source links, enquiry and application deadlines, read-only correspondence reconciliation and owner isolation.\n";


// Projects and dependencies use isolated local records; no assignment messages.
$projectInput=['request_id'=>bin2hex(random_bytes(16)),'title'=>'Dependency fixture project','entity'=>'labl-group','responsible'=>'Fixture lead','objective'=>'Complete retained milestones','due'=>'2026-12-16','timezone'=>'Africa/Nairobi','confirm'=>'1'];
px(fn()=>execproj_create($uid,array_replace($projectInput,['confirm'=>'0'])));
$p=execproj_create($uid,$projectInput);$pid=$p['id'];
pd(execproj_create($uid,$projectInput)===$p&&$p['version']===1,'Project creation is idempotent');
px(fn()=>execproj_create($uid,array_replace($projectInput,['title'=>'Different request'])));
px(fn()=>execproj_owned($uid+1,$pid));
$commit=followup_manual($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Project-linked commitment fixture','entity'=>'labl-group','due'=>'2026-12-12','confirm'=>'1']);
$activity=planner_save($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Project-linked activity fixture','start'=>'2026-12-12T09:00','end'=>'2026-12-12T10:00','entity'=>'labl-group','timezone'=>'Africa/Nairobi']);
$base=['version'=>$p['version'],'request_id'=>bin2hex(random_bytes(16)),'title'=>'First prerequisite','responsible'=>'Fixture lead','due'=>'2026-12-12','dependencies'=>[],'commitment'=>$commit['id'],'activity'=>$activity['id'],'confirm'=>'1'];
$otherCommit=followup_manual($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Other entity commitment','entity'=>'goblis-foundation','confirm'=>'1']);
px(fn()=>execproj_milestone_create($uid,$pid,array_replace($base,['commitment'=>$otherCommit['id']])));
px(fn()=>execproj_milestone_create($uid,$pid,array_replace($base,['dependencies'=>[str_repeat('8',32)]])));
$p=execproj_milestone_create($uid,$pid,$base);$a=array_key_first($p['milestones']);pd($p['milestones'][$a]['commitment']['id']===$commit['id']&&$p['milestones'][$a]['activity']['id']===$activity['id'],'Exact owner and entity-matched sources linked');
pd(execproj_milestone_create($uid,$pid,$base)===$p,'Repeated milestone form does not duplicate a record');
px(fn()=>execproj_milestone_create($uid,$pid,array_replace($base,['title'=>'Changed repeated request'])));
$bInput=array_replace($base,['version'=>$p['version'],'request_id'=>bin2hex(random_bytes(16)),'title'=>'Dependent milestone','dependencies'=>[$a],'commitment'=>'','activity'=>'','due'=>'2026-12-13']);
$p=execproj_milestone_create($uid,$pid,$bInput);$b=array_key_last($p['milestones']);
$cInput=array_replace($bInput,['version'=>$p['version'],'request_id'=>bin2hex(random_bytes(16)),'title'=>'Final milestone','dependencies'=>[$b],'due'=>'2026-12-15']);
$p=execproj_milestone_create($uid,$pid,$cInput);$c=array_key_last($p['milestones']);
pd(execproj_blockers($p['milestones'][$b],$p['milestones'])===[$a],'Open prerequisite blocks dependent milestone');
$aiPreview=executive_ai_project_preview($uid,$pid);
pd($aiPreview['id']===$pid&&$aiPreview['version']===$p['version']&&$aiPreview['entity']==='labl-group','AI review pins the exact private project revision and organisation');
pd(str_contains($aiPreview['source'],'First prerequisite')&&str_contains($aiPreview['source'],'Dependent milestone')&&str_contains($aiPreview['source'],'prerequisites: M1')&&str_contains($aiPreview['source'],'dependency chain: Unresolved'),'Project projection includes milestone dependency evidence');
foreach(['Fixture lead','Project-linked commitment fixture','Project-linked activity fixture',$commit['id'],$activity['id']]as$private)pd(!str_contains($aiPreview['source'],$private),'Project preview excludes linked records, private IDs and responsibility fields');
executive_ai_project_assert($aiPreview,(string)$p['version'],'labl-group');
px(fn()=>executive_ai_project_assert($aiPreview,(string)($p['version']-1),'labl-group'));
px(fn()=>executive_ai_project_assert($aiPreview,(string)$p['version'],'goblis-foundation'));
px(fn()=>executive_ai_project_preview($uid+1,$pid));
pd(execproj_owned($uid,$pid)===$p,'Local AI preview leaves authoritative project unchanged');
$aiRequest=bin2hex(random_bytes(16));$aiReceiptKey='executive.ai.receipts.'.$uid;$aiReceiptsBefore=comm_get($aiReceiptKey,[]);
$aiOutput="Synthetic OpenAI implementation plan\nVerify source and tests.";
$aiReceipt=['at'=>time(),'provider'=>'openai','entity'=>'labl-group','task'=>'technical','state'=>'completed suggestion','project'=>$pid,'project_version'=>$p['version'],'output_digest'=>hash('sha256',$aiOutput)];
comm_put($aiReceiptKey,$aiReceiptsBefore+[$aiRequest=>$aiReceipt]);
$aiSave=['project'=>$pid,'request_id'=>$aiRequest,'response'=>$aiOutput,'confirm'=>'1'];
px(fn()=>executive_ai_review_save($uid,array_replace($aiSave,['confirm'=>'0'])));
px(fn()=>executive_ai_review_save($uid,array_replace($aiSave,['response'=>'Altered suggestion'])));
px(fn()=>executive_ai_review_save($uid+1,$aiSave));
$aiSaved=executive_ai_review_save($uid,$aiSave);
pd($aiSaved['response']===$aiOutput&&$aiSaved['provider']==='openai'&&$aiSaved['project_version']===$p['version'],'Exact confirmed OpenAI suggestion retained with provenance');
pd(executive_ai_review_save($uid,$aiSave)===$aiSaved&&executive_ai_reviews($uid,$pid)===[$aiSaved],'Saving same result does not duplicate private review');
$auditSource=executive_ai_audit_source($uid,$aiPreview,$aiRequest);
pd($auditSource['response']===$aiOutput&&$auditSource['digest']===$aiSaved['digest']&&str_contains(executive_ai_audit_text($aiPreview,$auditSource),$aiOutput),'Linked Claude audit previews the saved OpenAI output locally');
px(fn()=>executive_ai_audit_source($uid+1,$aiPreview,$aiRequest));
px(fn()=>executive_ai_audit_source($uid,array_replace($aiPreview,['entity'=>'goblis-foundation']),$aiRequest));
$auditRequest=bin2hex(random_bytes(16));$auditOutput='Synthetic independent audit: missing regression tests.';
$auditReceipt=array_replace($aiReceipt,['provider'=>'anthropic','task'=>'audit','output_digest'=>hash('sha256',$auditOutput),'audit_of'=>$aiRequest,'audit_digest'=>$aiSaved['digest']]);
$auditSave=['project'=>$pid,'request_id'=>$auditRequest,'response'=>$auditOutput,'confirm'=>'1'];
comm_put($aiReceiptKey,$aiReceiptsBefore+[$aiRequest=>$aiReceipt,$auditRequest=>array_replace($auditReceipt,['provider'=>'openai'])]);
px(fn()=>executive_ai_review_save($uid,$auditSave));
comm_put($aiReceiptKey,$aiReceiptsBefore+[$aiRequest=>$aiReceipt,$auditRequest=>array_replace($auditReceipt,['audit_digest'=>str_repeat('f',64)])]);
px(fn()=>executive_ai_review_save($uid,$auditSave));
comm_put($aiReceiptKey,$aiReceiptsBefore+[$aiRequest=>$aiReceipt,$auditRequest=>$auditReceipt]);
$auditSaved=executive_ai_review_save($uid,$auditSave);
pd($auditSaved['provider']==='anthropic'&&$auditSaved['task']==='audit'&&$auditSaved['audit_of']===$aiRequest&&$auditSaved['audit_digest']===$aiSaved['digest']&&executive_ai_reviews($uid,$pid)===[$auditSaved,$aiSaved],'OpenAI work and independent Claude audit retain distinct provenance');
px(fn()=>executive_ai_audit_source($uid,$aiPreview,$auditRequest));
pd(execproj_owned($uid,$pid)===$p,'Saved AI suggestions never change the project or milestones');
comm_put($aiReceiptKey,$aiReceiptsBefore);


$transition=static fn($p,$mid,$state)=>['version'=>$p['version'],'milestone'=>$mid,'state'=>$state,'reason'=>'Synthetic verified decision','confirm'=>'1'];
px(fn()=>execproj_milestone_state($uid,$pid,$transition($p,$b,'completed')));
px(fn()=>execproj_milestone_state($uid,$pid,$transition($p,$b,'in_progress')));
px(fn()=>execproj_project_state($uid,$pid,['version'=>$p['version'],'state'=>'completed','reason'=>'Not yet resolved','confirm'=>'1']));
$cycle=array_replace($base,['version'=>$p['version'],'milestone'=>$a,'dependencies'=>[$c],'reason'=>'Would create cycle']);
px(fn()=>execproj_milestone_edit($uid,$pid,$cycle));
px(fn()=>execproj_milestone_edit($uid,$pid,array_replace($cycle,['dependencies'=>[$a]])));
pd(execproj_owned($uid,$pid)===$p,'Rejected graph changes and premature completion leave the original aggregate unchanged');
$p=execproj_milestone_state($uid,$pid,$transition($p,$a,'cancelled'));
pd(execproj_blockers($p['milestones'][$b],$p['milestones'])===[$a],'Cancellation does not satisfy a dependency');
$p=execproj_milestone_state($uid,$pid,$transition($p,$a,'open'));
$p=execproj_milestone_state($uid,$pid,$transition($p,$a,'completed'));
$p=execproj_milestone_state($uid,$pid,$transition($p,$b,'completed'));
pd(execproj_blockers($p['milestones'][$c],$p['milestones'])===[],'Satisfied dependency chain enables final milestone');
$p=execproj_milestone_state($uid,$pid,$transition($p,$a,'open'));
pd($p['milestones'][$b]['state']==='completed'&&execproj_blockers($p['milestones'][$c],$p['milestones'])===[$b],'Reopened ancestor blocks transitive dependants without erasing prior completion evidence');
px(fn()=>execproj_milestone_state($uid,$pid,$transition($p,$c,'completed')));
$when=(new DateTimeImmutable('2026-12-13T08:00:00+03:00'))->getTimestamp();
$prview=followup_snapshot($uid,$when,'labl-group');$links=array_values(array_filter($prview['exceptions'],static fn($r)=>str_starts_with($r['url'],'/write/projects?id='.$pid.'#milestone-')));
pd(count($links)>=3&&count(array_filter($links,static fn($r)=>$r['critical']))>=2,'Deadline register includes overdue and unresolved dependency exceptions');
pd(count(array_filter(followup_snapshot($uid,$when,'goblis-foundation')['exceptions'],static fn($r)=>str_starts_with($r['url'],'/write/projects?id='.$pid)))===0,'Project exception respects organisation filter');
$commitBefore=followup_owned($uid,$commit['id']);$actBefore=planner_owned($uid,$activity['id']);
pd($commitBefore['state']==='open'&&$actBefore['status']==='planned','Milestone state never changes source commitment or scheduled activity');
$completed=followup_change($uid,['id'=>$commit['id'],'version'=>$commitBefore['version'],'state'=>'completed','reason'=>'Fixture independent source completion','confirm'=>'1']);
$changed=execproj_source_summary($p,$p['milestones'][$a],[$commit['id']=>$completed],[$activity['id']=>$actBefore]);
pd($changed['commitment']['changed']&&$changed['commitment']['status']==='completed'&&$p['milestones'][$a]['state']==='open','Source revision change is visible, not automatic fulfilment');
$p=execproj_milestone_state($uid,$pid,$transition($p,$a,'completed'));
$p=execproj_milestone_state($uid,$pid,$transition($p,$c,'completed'));
$version=$p['version'];$p=execproj_project_state($uid,$pid,['version'=>$version,'state'=>'completed','reason'=>'All required fixture milestones checked','confirm'=>'1']);
pd($p['state']==='completed'&&$p['version']===$version+1&&count($p['milestones'])===3,'Resolved project retains all milestone records and history');
px(fn()=>execproj_milestone_state($uid,$pid,$transition($p,$a,'open')));
px(fn()=>execproj_project_state($uid,$pid,['version'=>$version,'state'=>'active','reason'=>'Stale decision','confirm'=>'1']));
pd(execproj_rows($uid+1)===[],'Project records owner isolated');

$rem=execproj_create($uid,array_replace($projectInput,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Audit remediation fixture']));
$rid=$rem['id'];$remRequest=bin2hex(random_bytes(16));$remOutput="High: Regression tests are missing.\nCheck the release evidence.";
$remReceipt=array_replace($aiReceipt,['project'=>$rid,'project_version'=>$rem['version'],'provider'=>'anthropic','task'=>'audit','output_digest'=>hash('sha256',$remOutput)]);
comm_put($aiReceiptKey,$aiReceiptsBefore+[$remRequest=>$remReceipt]);
$remAudit=executive_ai_review_save($uid,['project'=>$rid,'request_id'=>$remRequest,'response'=>$remOutput,'confirm'=>'1']);
comm_put($aiReceiptKey,$aiReceiptsBefore);
$remIn=['version'=>$rem['version'],'audit_review'=>$remRequest,'audit_digest'=>$remAudit['digest'],'audit_excerpt'=>'Regression tests are missing.','audit_severity'=>'high','title'=>'Restore regression coverage','due'=>'2027-01-10','confirm'=>'1'];
px(fn()=>execproj_milestone_create($uid,$rid,array_replace($remIn,['confirm'=>'0']),true));
px(fn()=>execproj_milestone_create($uid,$rid,array_replace($remIn,['version'=>0]),true));
px(fn()=>execproj_milestone_create($uid,$rid,array_replace($remIn,['audit_excerpt'=>'Fabricated audit observation']),true));
px(fn()=>execproj_milestone_create($uid,$rid,array_replace($remIn,['audit_digest'=>str_repeat('0',64)]),true));
px(fn()=>execproj_milestone_create($uid,$rid,array_replace($remIn,['audit_review'=>$auditRequest]),true));
px(fn()=>execproj_milestone_create($uid+1,$rid,$remIn,true));
pd(execproj_owned($uid,$rid)===$rem,'Rejected audit remediation leaves project unchanged');
$remSaved=execproj_milestone_create($uid,$rid,$remIn,true);$remId=array_key_first($remSaved['milestones']);$remMilestone=$remSaved['milestones'][$remId];
pd($remMilestone['audit_source']['review']===$remRequest&&$remMilestone['audit_source']['excerpt']===$remIn['audit_excerpt']&&$remMilestone['audit_source']['severity']==='high'&&$remMilestone['state']==='open','Explicitly accepted Claude finding retains exact source as open corrective milestone');
pd(execproj_milestone_create($uid,$rid,$remIn,true)===$remSaved,'Repeated audit excerpt creates no duplicate milestone');
px(fn()=>execproj_milestone_create($uid,$rid,array_replace($remIn,['title'=>'Duplicate with changed title']),true));
$remExceptions=array_values(array_filter(execproj_exceptions($uid,$when,'labl-group',[],[]),static fn($r)=>$r['url']==='/write/projects?id='.$rid.'#milestone-'.$remId));
pd(count($remExceptions)===1&&$remExceptions[0]['critical']&&str_contains($remExceptions[0]['reason'],'high-severity Claude finding'),'Open high-severity finding remains visible even with a distant deadline');
px(fn()=>execproj_project_state($uid,$rid,['version'=>$remSaved['version'],'state'=>'completed','reason'=>'Premature closure','confirm'=>'1']));
$remDone=execproj_milestone_state($uid,$rid,$transition($remSaved,$remId,'completed'));
pd($remDone['milestones'][$remId]['audit_source']===$remMilestone['audit_source']&&$remDone['milestones'][$remId]['state']==='completed','Completion retains the immutable audit provenance');
pd(!array_filter(execproj_exceptions($uid,$when,'labl-group',[],[]),static fn($r)=>$r['url']==='/write/projects?id='.$rid.'#milestone-'.$remId),'Resolved remediation leaves open critical queue');
pd(executive_ai_reviews($uid,$rid)===[$remAudit],'Accepting a finding never edits the retained audit');
foreach([execproj_key($uid,$rid),executive_ai_review_key($uid,$rid)]as$fixtureKey)db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.$fixtureKey]);

pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Project and source links create no correspondence');
echo "PASS: durable private projects, exact source links, cycle detection, transitive prerequisites, cancellation and reopening, explicit closure and deadline exceptions.\n";


// Read-only delivery and finance evidence adapters, no provider or payment writes.
$opNow=(new DateTimeImmutable('2026-12-13T08:00:00+03:00'))->getTimestamp();
$delivery=['id'=>21,'package_id'=>41,'title'=>'Synthetic publication','channel_name'=>'LinkedIn','status'=>'scheduled','scheduled_at'=>'2026-12-13 04:00:00','next_check_at'=>null,'locked_at'=>null];
$op=followup_delivery_exception($delivery,$opNow);
pd($op['critical']&&str_contains($op['reason'],'past its slot')&&$op['url']==='/write/publishing/41','Past UTC publication slot is visible with its exact package');
pd(followup_delivery_exception(array_replace($delivery,['status'=>'published']),$opNow)===null,'Completed publication excluded');
pd(followup_delivery_exception(array_replace($delivery,['status'=>'cancelled']),$opNow)===null,'Cancelled publication excluded');
pd(followup_delivery_exception(array_replace($delivery,['scheduled_at'=>'2026-12-20 04:00:00']),$opNow)===null,'Distant ordinary future schedule does not flood deadline queue');
pd(str_contains(followup_delivery_exception(array_replace($delivery,['status'=>'ambiguous']),$opNow)['reason'],'never blindly publish again'),'Ambiguous provider outcome never triggers automatic republish');
pd(str_contains(followup_delivery_exception(array_replace($delivery,['status'=>'reminder_sent']),$opNow)['reason'],'not publication evidence'),'Assisted reminders are not publication receipts');
$processing=followup_delivery_exception(array_replace($delivery,['status'=>'delivered','next_check_at'=>'2026-12-13 05:02:00']),$opNow);
pd(!$processing['critical']&&str_contains($processing['reason'],'not evidence of completed publication'),'Fresh accepted processing retains verification boundary');
pd(followup_delivery_exception(array_replace($delivery,['status'=>'processing','next_check_at'=>'2026-12-13 04:20:00']),$opNow)['critical'],'Overdue provider verification flagged');
$edition=['id'=>33,'title'=>'Synthetic edition','status'=>'completed','scheduled_at'=>'2026-12-13 04:00:00','failed'=>0,'ambiguous'=>0,'remaining'=>0];
pd(followup_newsletter_exception($edition,$opNow)===null,'Completed campaign with no unresolved delivery records is not an alert');
$op=followup_newsletter_exception(array_replace($edition,['ambiguous'=>2]),$opNow);
pd($op['critical']&&$op['url']==='/write/newsletter/33/report'&&str_contains($op['reason'],'do not automatically resend'),'Uncertain recipient outcomes aggregated by existing edition');
pd(followup_newsletter_exception(array_replace($edition,['remaining'=>1]),$opNow)['critical'],'Inconsistent campaign completion visible');
$payment=['id'=>51,'method'=>'paypal','status'=>'completed','created_at'=>'2026-12-12 08:00:00','reconciliation_state'=>'verified','provider_environment'=>'live','verification_level'=>'amount_currency_status','next_attempt_at'=>null];
pd(followup_payment_exception($payment,$opNow)===null,'Fully verified live contribution does not appear as an exception');
pd(followup_payment_exception(array_replace($payment,['reconciliation_state'=>null]),$opNow)['critical'],'Local completion without ledger evidence remains unverified');
pd(!followup_payment_exception(array_replace($payment,['provider_environment'=>'sandbox']),$opNow)['critical'],'Sandbox payment never treated as live receipt or urgent collection');
pd(!followup_payment_exception(array_replace($payment,['reconciliation_state'=>'reversed']),$opNow)['critical'],'Recorded reversal retained without inventing an outstanding refund obligation');
pd(followup_payment_exception(array_replace($payment,['reconciliation_state'=>'review']),$opNow)['url']==='/write/payment-review?id=51','Review opens original local contribution record');
pd(!followup_payment_exception(array_replace($payment,['reconciliation_state'=>'retry','next_attempt_at'=>'2026-12-13 08:15:00']),$opNow)['critical'],'Payment retry due time uses legacy Nairobi database clock');
pd(followup_payment_exception(array_replace($payment,['reconciliation_state'=>'retry','next_attempt_at'=>'2026-12-13 07:30:00']),$opNow)['critical'],'Overdue payment verification remains visible');
pd(followup_payment_exception(array_replace($payment,['status'=>'initiated','reconciliation_state'=>'pending']),$opNow)===null,'Abandoned initiation does not imply a collection obligation');
$monthly=['id'=>'MONTHLY-'.str_repeat('A',24),'status'=>'ACTIVE','subscription'=>'I-FIXTURE','next_check'=>$opNow+1800,'failed_payments'=>0,'token'=>str_repeat('c',64)];
pd(followup_monthly_exception($monthly,$opNow)===null,'An ordinary active mandate is not a payment alert');
$op=followup_monthly_exception(array_replace($monthly,['status'=>'CREATION_UNCONFIRMED','subscription'=>'']),$opNow);
pd($op['critical']&&str_contains($op['reason'],'do not blindly create')&&!str_contains(json_encode($op),$monthly['token']),'Uncertain subscription creation retains a safe reference without capability token');
pd(followup_monthly_exception(array_replace($monthly,['failed_payments'=>2]),$opNow)['critical'],'Recorded recurring payment failure visible');
pd(followup_monthly_exception(array_replace($monthly,['status'=>'CANCELLED','failed_payments'=>2]),$opNow)===null,'Cancelled subscription historical failure is not a new payment obligation');
$opPaymentIds=[];$monthlyKey='giving.monthly.record.'.hash('sha256',$monthly['token']);$wiseKey='wise.event.'.hash('sha256','followup-fixture');
try{
 foreach(['review','verified']as$state){
  db()->prepare("INSERT INTO contributions(reference,method,amount,currency,status) VALUES(?,?,?,?,?)")->execute(['CON-FOLLOWUP-'.bin2hex(random_bytes(8)),'paypal','25.00','USD','completed']);$id=(int)db()->lastInsertId();$opPaymentIds[$state]=$id;
  db()->prepare("INSERT INTO payment_reconciliation(contribution_id,state,provider_environment,verification_level) VALUES(?,?,?,?)")->execute([$id,$state,'live',$state==='verified'?'amount_currency_status':'none']);
 }
 comm_put($monthlyKey,array_replace($monthly,['failed_payments'=>2]));
 comm_put($wiseKey,['test'=>false,'status'=>'awaiting reconciliation','received'=>$opNow-100,'reference'=>'PRIVATE-FIXTURE-REFERENCE']);
 $source=followup_operational_sources($uid,'personal',$opNow);
 pd($source['errors']===[],'All operational projections query the existing isolated schema');
 $urls=array_column($source['rows'],'url');
 pd(in_array('/write/payment-review?id='.$opPaymentIds['review'],$urls,true)&&!in_array('/write/payment-review?id='.$opPaymentIds['verified'],$urls,true),'Bounded ledger scan includes exceptions but not fully verified payments');
 pd(in_array('/write/monthly-support?id='.$monthly['id'],$urls,true)&&in_array('/write/wise',$urls,true),'Monthly and Wise source evidence feeds the same queue');
 pd(!str_contains(json_encode($source),$monthly['token'])&&!str_contains(json_encode($source),'PRIVATE-FIXTURE-REFERENCE'),'Operational scan excludes bearer tokens and raw payment references');
 pd(followup_operational_sources($uid+1,'all',$opNow)['rows']===[]&&followup_operational_sources($uid,'goblis-foundation',$opNow)['rows']===[],'Owner-only personal financial data does not enter other entities or collaborators');
 $overview=followup_snapshot($uid,$opNow,'personal');pd(in_array('/write/payment-review?id='.$opPaymentIds['review'],array_column($overview['exceptions'],'url'),true),'Existing follow-through worker sees operational exceptions');
 $q=db()->prepare('SELECT state FROM payment_reconciliation WHERE contribution_id=?');$q->execute([$opPaymentIds['review']]);pd($q->fetchColumn()==='review','Read-only scan cannot settle or retry payment');
 pd(comm_get($monthlyKey)['failed_payments']===2,'Read-only recurring scan preserves authoritative record');
}finally{
 foreach($opPaymentIds as$id)db()->prepare('DELETE FROM contributions WHERE id=?')->execute([$id]);
 foreach([$monthlyKey,$wiseKey]as$key)db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.$key]);
}
pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Publishing and financial exception scans create no correspondence');
echo "PASS: source-owned delivery deadlines, uncertain publication, newsletter aggregate outcomes, verified live payment boundaries, recurring and Wise evidence, private owner scope and read-only reconciliation.\n";


// Finite recurrence and reviewed deadline-aware local scheduling.
$recNow=(new DateTimeImmutable('2027-01-31T12:00:00+03:00'))->getTimestamp();
$seriesInput=['request_id'=>bin2hex(random_bytes(16)),'title'=>'Synthetic recurring focus','first'=>'2027-02-01','last'=>'2027-02-12','start_time'=>'09:00','end_time'=>'10:00','days'=>['1','3','5'],'kind'=>'focus','priority'=>'high','entity'=>'personal','timezone'=>'Africa/Nairobi','confirm'=>'1'];
$series=recurrence_create($uid,$seriesInput,$recNow);
pd(count(recurrence_dates($series))===6,'Finite local weekday series expands exact intended dates');
pd(recurrence_create($uid,$seriesInput,$recNow)['id']===$series['id'],'Repeated series approval is idempotent');
px(fn()=>recurrence_create($uid,array_replace($seriesInput,['title'=>'Changed input']),$recNow));
px(fn()=>recurrence_create($uid,array_replace($seriesInput,['confirm'=>'0']),$recNow));
px(fn()=>recurrence_owned($uid+1,$series['id']));
px(fn()=>recurrence_create($uid,array_replace($seriesInput,['request_id'=>bin2hex(random_bytes(16)),'last'=>'2027-06-01']),$recNow));
px(fn()=>recurrence_create($uid,array_replace($seriesInput,['request_id'=>bin2hex(random_bytes(16)),'days'=>['1','1']]),$recNow));
$busy=planner_save($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Synthetic conflicting local work','start'=>'2027-02-01T09:30','end'=>'2027-02-01T10:30','timezone'=>'Africa/Nairobi']);
$stats=recurrence_generate($uid,$recNow);$series=recurrence_owned($uid,$series['id']);
pd($stats['created']===5&&$series['occurrences']['2027-02-01']['state']==='blocked','Conflict retained while other approved slots generate');
$firstId=recurrence_item_id($uid,$series['id'],'2027-02-03');
$first=planner_owned($uid,$firstId);pd($first['series_source']['id']===$series['id']&&$first['recipients']===[]&&$first['reminder_sequence']==='paired','Generated activity retains source and private paired reminders');
pd(recurrence_generate($uid,$recNow)['created']===0,'Repeated generation never duplicates');
$exceptions=recurrence_exceptions($uid,$recNow,'personal',array_column(planner_rows($uid),null,'id'));
pd(count(array_filter($exceptions,static fn($x)=>$x['kind']==='recurring activity'&&str_contains($x['title'],'2027-02-01')))===1,'Blocked occurrence links into central exception register');
planner_change($uid,['action'=>'cancel','id'=>$busy['id'],'version'=>$busy['version'],'reason'=>'Synthetic conflict removed']);
pd(recurrence_generate($uid,$recNow)['created']===1,'Future blocked occurrence generates after local conflict clears');
$series=recurrence_owned($uid,$series['id']);pd($series['occurrences']['2027-02-01']['state']==='created'&&$series['occurrences']['2027-02-01']['previous_blocker']==='local activity','Prior blocking evidence retained');
$edit=['id'=>$firstId,'version'=>$first['version'],'title'=>'Edited recurring occurrence','start'=>'2027-02-03T10:00','end'=>'2027-02-03T11:00','timezone'=>'Africa/Nairobi','entity'=>'personal'];
px(fn()=>planner_save($uid,array_replace($edit,['recipients'=>'fixture@example.invalid'])));
$changed=planner_save($uid,$edit);pd($changed['series_source']===$first['series_source'],'Source provenance survives individual activity edit');
planner_change($uid,['action'=>'cancel','id'=>$firstId,'version'=>$changed['version'],'reason'=>'Synthetic cancellation']);
pd(recurrence_generate($uid,$recNow)['created']===0&&planner_owned($uid,$firstId)['status']==='cancelled','Cancelled generated activity is not recreated');
$paused=recurrence_create($uid,array_replace($seriesInput,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Synthetic paused series','first'=>'2027-02-15','last'=>'2027-02-15','days'=>['1']]),$recNow);
$paused=recurrence_change($uid,$paused['id'],['version'=>$paused['version'],'state'=>'paused','reason'=>'Synthetic pause','confirm'=>'1'],$recNow);
$past=(new DateTimeImmutable('2027-02-16T12:00:00+03:00'))->getTimestamp();recurrence_generate($uid,$past);
$paused=recurrence_owned($uid,$paused['id']);pd($paused['occurrences']['2027-02-15']['state']==='missed','Paused past occurrence remains reviewable rather than silently disappearing');
$paused=recurrence_resolve($uid,$paused['id'],['version'=>$paused['version'],'date'=>'2027-02-15','reason'=>'Synthetic deliberate omission','confirm'=>'1'],$past);
pd(isset($paused['occurrences']['2027-02-15']['resolution']),'Missed occurrence resolution retained explicitly');
px(fn()=>recurrence_interval(['start'=>'02:15','end'=>'03:45','zone'=>'America/New_York'],'2027-03-14'));
$commit=followup_manual($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Synthetic deadline-aware commitment','entity'=>'personal','responsible'=>'','due'=>'2027-02-02','timezone'=>'Africa/Nairobi','confirm'=>'1']);
$slotIn=['first'=>'2027-02-01','duration'=>'60','day_start'=>'09:00','day_end'=>'12:00'];
$preview=commitment_slot_preview($uid,$commit['id'],$slotIn,$recNow);pd(count($preview['slots'])>0,'Bounded work slot suggestions found');
foreach($preview['slots']as$s)pd((new DateTimeImmutable('@'.$s['end']))->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('Y-m-d')<='2027-02-02','Suggested end respects retained deadline');
$selected=$preview['slots'][0];$block=planner_save($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Synthetic new conflict','start'=>gmdate('Y-m-d\TH:i:s\Z',$selected['start']),'end'=>gmdate('Y-m-d\TH:i:s\Z',$selected['end']),'timezone'=>'Africa/Nairobi']);
$save=['revision'=>$preview['revision'],'slot'=>'0','confirm'=>'1'];
px(fn()=>commitment_slot_save($uid,$commit['id'],$save,$recNow));
planner_change($uid,['action'=>'cancel','id'=>$block['id'],'version'=>$block['version'],'reason'=>'Synthetic new conflict cleared']);
$preview=commitment_slot_preview($uid,$commit['id'],$slotIn,$recNow);$save['revision']=$preview['revision'];
px(fn()=>commitment_slot_save($uid,$commit['id'],array_replace($save,['confirm'=>'0']),$recNow));
$work=commitment_slot_save($uid,$commit['id'],$save,$recNow);
pd($work['commitment_source']['id']===$commit['id']&&$work['recipients']===[]&&followup_owned($uid,$commit['id'])['state']==='open','Reviewed private slot keeps source open and creates no recipients');
pd(commitment_slot_save($uid,$commit['id'],$save,$recNow)['id']===$work['id'],'Exact reviewed slot replay is idempotent');
px(fn()=>commitment_slot_preview($uid,$commit['id'],$slotIn,$recNow));
px(fn()=>commitment_slot_save($uid+1,$commit['id'],$save,$recNow));
$closed=followup_manual($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Past deadline fixture','entity'=>'personal','responsible'=>'','due'=>'2027-01-30','timezone'=>'Africa/Nairobi','confirm'=>'1']);
pd(commitment_slot_preview($uid,$closed['id'],$slotIn,$recNow)['slots']===[],'Expired commitment deadline is not silently moved');
pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Recurrence and deadline scheduling do not create correspondence');
echo "PASS: finite recurrence, conflict receipts, no duplicate or cancelled recreation, source provenance, missed review, DST boundaries, deadline-limited reviewed local slots.\n";


// Native ChatGPT links are encrypted local shortcuts; synthetic IDs only.
// No network, ChatGPT account, public share or mailbox operation.
require_once dirname(__DIR__).'/app/chatgpt_mcp.php';
$projectUrl='https://chatgpt.com/g/g-p-'.str_repeat('a',32).'-fixture/project';
$chatId='00000000-0000-4000-8000-000000000001';
$chatUrl='https://chatgpt.com/g/g-p-'.str_repeat('a',32).'-fixture/c/'.$chatId;
pd(chatlaunch_url($projectUrl)['kind']==='project'&&chatlaunch_url($chatUrl)['kind']==='conversation','Original native paths supported');
pd(chatlaunch_url($chatUrl)['identity']===chatlaunch_url('https://chatgpt.com/c/'.$chatId)['identity'],'Same conversation identity deduplicated across native paths');
foreach(['http://chatgpt.com/c/'.$chatId,'https://chatgpt.com.evil.invalid/c/'.$chatId,'https://chatgpt.com@evil.invalid/c/'.$chatId,'https://evil.invalid@chatgpt.com/c/'.$chatId,'https://chatgpt.com:443/c/'.$chatId,'https://chatgpt.com/share/'.$chatId,'https://chatgpt.com/g/g-p-'.str_repeat('a',32).'/invite','https://chatgpt.com/c/'.$chatId.'?token=fixture','https://chatgpt.com/c/'.$chatId.'#fragment','https://chatgpt.com/g/../c/'.$chatId,'https://chatgpt.com/%63/'.$chatId,'javascript:alert(1)']as$bad)px(fn()=>chatlaunch_url($bad));
$import=['links'=>"Synthetic project | ".$projectUrl."\nSynthetic discussion | ".$chatUrl,'entity'=>'ubunifu-institute','workspace'=>'Synthetic workspace','confirm'=>'1'];
px(fn()=>chatlaunch_import($uid,array_replace($import,['confirm'=>'0'])));
px(fn()=>chatlaunch_import($uid,array_replace($import,['links'=>$import['links']."\nhttps://evil.invalid/"])));
pd(chatlaunch_list($uid,'all','',false)===[],'Invalid batch never partially saved');
$x=chatlaunch_import($uid,$import);pd($x===['created'=>2,'duplicates'=>0],'Atomic native shortcut import');
pd(chatlaunch_import($uid,$import)===['created'=>0,'duplicates'=>2],'Duplicate import does not replace original labels');
$rows=chatlaunch_list($uid,'ubunifu-institute','Synthetic',false);pd(count($rows)===2&&chatlaunch_list($uid,'goblis-foundation','',false)===[]&&chatlaunch_list($uid+1,'all','',false)===[],'Private owner and organisation filter');
$l=$rows[0];$edit=['id'=>$l['id'],'version'=>$l['version'],'title'=>'Edited local label','workspace'=>'Synthetic account','entity'=>'ubunifu-institute','pinned'=>'1','confirm'=>'1'];
px(fn()=>chatlaunch_edit($uid+1,$edit));px(fn()=>chatlaunch_edit($uid,array_replace($edit,['version'=>999])));
$l2=chatlaunch_edit($uid,$edit);pd($l2['url']===$l['url']&&chatlaunch_list($uid,'all','',false)[0]['id']===$l['id'],'Pin and edit affect local metadata only');
$l3=chatlaunch_edit($uid,array_replace($edit,['version'=>$l2['version'],'archived'=>'1']));
pd(count(chatlaunch_list($uid,'all','',true))===1&&count(chatlaunch_list($uid,'all','',false))===1,'Local archive retains original native address without deleting project');
$directoryBefore=chatlaunch_get($uid);
$nativeLink=array_values(array_filter($directoryBefore['links'],static fn($r)=>$r['kind']==='project'))[0];
$conversationLink=array_values(array_filter($directoryBefore['links'],static fn($r)=>$r['kind']==='conversation'))[0];
if($nativeLink['archived'])$nativeLink=chatlaunch_edit($uid,['id'=>$nativeLink['id'],'version'=>$nativeLink['version'],'title'=>$nativeLink['title'],'workspace'=>$nativeLink['workspace'],'entity'=>$nativeLink['entity'],'confirm'=>'1']);
$linkIn=['id'=>$nativeLink['id'],'version'=>$nativeLink['version'],'operation'=>'create','request_id'=>bin2hex(random_bytes(16)),'confirm'=>'1'];
$projectCountBefore=count(execproj_rows($uid));
px(fn()=>chatlaunch_project_link($uid,array_replace($linkIn,['confirm'=>'0'])));
px(fn()=>chatlaunch_project_link($uid,array_replace($linkIn,['version'=>999])));
px(fn()=>chatlaunch_project_link($uid,array_replace($linkIn,['id'=>$conversationLink['id'],'version'=>$conversationLink['version']])));
px(fn()=>chatlaunch_project_link($uid+1,$linkIn));
pd(count(execproj_rows($uid))===$projectCountBefore,'Rejected native association never creates a plan');
$linked=chatlaunch_project_link($uid,$linkIn);$linkedPlan=execproj_owned($uid,$linked['local_project']);
pd($linked['url']===$nativeLink['url']&&$linkedPlan['title']===$nativeLink['title']&&$linkedPlan['entity']===$nativeLink['entity']&&count(execproj_rows($uid))===$projectCountBefore+1,'Atomic native shortcut and working plan association retains original URL');
pd(chatlaunch_native_for_project($uid,$linkedPlan)['url']===$nativeLink['url']&&chatlaunch_native_for_project($uid+1,$linkedPlan)===null,'Reverse native lookup is owner-scoped');
px(fn()=>chatlaunch_project_link($uid,$linkIn));
px(fn()=>chatlaunch_edit($uid,['id'=>$linked['id'],'version'=>$linked['version'],'title'=>$linked['title'],'workspace'=>$linked['workspace'],'entity'=>'goblis-foundation','confirm'=>'1']));
pd(count(execproj_rows($uid))===$projectCountBefore+1,'Stale association and context changes cannot create duplicate local plans');
$unlinked=chatlaunch_project_link($uid,['id'=>$linked['id'],'version'=>$linked['version'],'operation'=>'unlink','confirm'=>'1']);
pd(empty($unlinked['local_project'])&&execproj_owned($uid,$linkedPlan['id'])===$linkedPlan&&chatlaunch_native_for_project($uid,$linkedPlan)===null,'Unlinking retains both original records');
$relinked=chatlaunch_project_link($uid,['id'=>$unlinked['id'],'version'=>$unlinked['version'],'operation'=>'existing','local_project'=>$linkedPlan['id'],'confirm'=>'1']);
pd($relinked['local_project']===$linkedPlan['id']&&count($relinked['local_project_history'])===3&&count(execproj_rows($uid))===$projectCountBefore+1,'Rebind existing local plan without duplication and retain association history');
$otherNative='https://chatgpt.com/g/g-p-'.str_repeat('c',32).'-fixture/project';
chatlaunch_import($uid,['links'=>'Other native fixture | '.$otherNative,'entity'=>'ubunifu-institute','confirm'=>'1']);
$otherLink=array_values(array_filter(chatlaunch_get($uid)['links'],static fn($r)=>$r['url']===$otherNative))[0];
px(fn()=>chatlaunch_project_link($uid,['id'=>$otherLink['id'],'version'=>$otherLink['version'],'operation'=>'existing','local_project'=>$linkedPlan['id'],'confirm'=>'1']));
pd(empty(chatlaunch_get($uid)['links'][$otherLink['id']]['local_project']),'One local plan cannot silently bind to two native projects');
comm_put(chatlaunch_key($uid),$directoryBefore);
db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.execproj_key($uid,$linkedPlan['id'])]);

$q=db()->prepare('SELECT setting_value,is_secret FROM settings WHERE setting_key=?');$q->execute(['communication.chatgpt.launchpad.'.$uid]);$raw=$q->fetch();
pd((int)$raw['is_secret']===1&&!str_contains($raw['setting_value'],$projectUrl),'Native shortcut IDs stored encrypted at rest');
$ctx=chatlaunch_context($uid,'ubunifu-institute',time());$text=chatlaunch_context_text($ctx);
pd($ctx['entity']==='ubunifu-institute'&&str_contains($text,'Saved local records only')&&!str_contains($text,$projectUrl)&&!str_contains($text,$chatId)&&!str_contains($text,'Synthetic account'),'Selected aggregate handoff excludes native IDs and account labels');
px(fn()=>chatlaunch_context($uid,'all',time()));px(fn()=>chatlaunch_context($uid,'unassigned',time()));
px(fn()=>chatlaunch_mcp_snapshot($uid,'ubunifu-institute'));
chatlaunch_bridge_set($uid,['bridge_entity'=>'ubunifu-institute','enabled'=>'1','confirm'=>'1']);
pd(chatlaunch_mcp_snapshot($uid,'ubunifu-institute')['entity']==='ubunifu-institute','Approved local adapter returns selected aggregate');
px(fn()=>chatlaunch_mcp_snapshot($uid,'goblis-foundation'));px(fn()=>chatlaunch_mcp_snapshot($uid+1,'ubunifu-institute'));
$init=false;$calls=0;$read=static function()use(&$calls,$ctx){$calls++;return $ctx;};
$req=['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>['name'=>'executive_saved_status','arguments'=>[]]];
pd(isset(chatlaunch_mcp_request($req,$init,$read)['error'])&&$calls===0,'MCP requires initialization');
chatlaunch_mcp_request(['jsonrpc'=>'2.0','id'=>2,'method'=>'initialize','params'=>['protocolVersion'=>'2025-11-25']],$init,$read);
$tools=chatlaunch_mcp_request(['jsonrpc'=>'2.0','id'=>3,'method'=>'tools/list'],$init,$read);
pd(count($tools['result']['tools'])===1&&$tools['result']['tools'][0]['annotations']['readOnlyHint']===true,'Advertise only read-only aggregate tool');
$injected=$req;$injected['params']['arguments']=['user_id'=>$uid+1,'entity'=>'all'];
pd(isset(chatlaunch_mcp_request($injected,$init,$read)['error'])&&$calls===0,'Caller cannot select arbitrary identities or scopes');
pd(chatlaunch_mcp_request($req,$init,$read)['result']['structuredContent']===$ctx&&$calls===1,'MCP structured status result');
$notification=$req;unset($notification['id']);pd(chatlaunch_mcp_request($notification,$init,$read)===null&&$calls===1,'Notifications cannot execute reads');
// Separate commitment detail permission; only approved local records, not source text.
px(fn()=>chatlaunch_mcp_commitments($uid,'ubunifu-institute'));
$bridgeFixture=followup_manual($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'MCP retained obligation fixture','responsible'=>'PRIVATE-RESPONSIBLE-FIXTURE','entity'=>'tanlife-group','due'=>'2026-12-10','timezone'=>'Africa/Nairobi','confirm'=>'1']);
$bridgeClosed=followup_manual($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'MCP CLOSED FIXTURE','entity'=>'tanlife-group','confirm'=>'1']);
followup_change($uid,['id'=>$bridgeClosed['id'],'version'=>$bridgeClosed['version'],'state'=>'completed','reason'=>'PRIVATE-COMPLETION-FIXTURE','confirm'=>'1']);
$bridgeOther=followup_manual($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'MCP OTHER CONTEXT FIXTURE','entity'=>'afrisol-technologies','confirm'=>'1']);
chatlaunch_bridge_set($uid,['bridge_entity'=>'tanlife-group','enabled'=>'1','commitments'=>'1','confirm'=>'1']);
$queue=chatlaunch_mcp_commitments($uid,'tanlife-group');$encodedQueue=json_encode($queue,JSON_THROW_ON_ERROR);
pd(count($queue['items'])===1&&$queue['items'][0]['title']===$bridgeFixture['title']&&$queue['items'][0]['url']==='https://www.waithakandegwa.com/write/followups?id='.$bridgeFixture['id']&&$queue['items'][0]['deadline']==='2026-12-10','Exact retained open commitment with source link and original deadline');
foreach(['PRIVATE-RESPONSIBLE-FIXTURE','PRIVATE-COMPLETION-FIXTURE','MCP CLOSED FIXTURE','MCP OTHER CONTEXT FIXTURE']as$privateText)pd(!str_contains($encodedQueue,$privateText),'Private or out-of-context detail excluded');
px(fn()=>chatlaunch_mcp_commitments($uid,'afrisol-technologies'));px(fn()=>chatlaunch_mcp_commitments($uid+1,'tanlife-group'));
$detailCalls=0;$detail=static function()use(&$detailCalls,$queue){$detailCalls++;return $queue;};
$detailTools=chatlaunch_mcp_request(['jsonrpc'=>'2.0','id'=>4,'method'=>'tools/list'],$init,$read,$detail);
pd(count($detailTools['result']['tools'])===2&&$detailTools['result']['tools'][1]['annotations']['readOnlyHint']===true,'Upgraded runtime advertises only read tools');
$detailReq=['jsonrpc'=>'2.0','id'=>5,'method'=>'tools/call','params'=>['name'=>'executive_open_commitments','arguments'=>[]]];
$badDetail=$detailReq;$badDetail['params']['arguments']=['entity'=>'all'];pd(isset(chatlaunch_mcp_request($badDetail,$init,$read,$detail)['error'])&&$detailCalls===0,'Detail tool cannot expand context');
pd(chatlaunch_mcp_request($detailReq,$init,$read,$detail)['result']['structuredContent']===$queue&&$detailCalls===1,'Structured detail read uses only dedicated callback');
chatlaunch_bridge_set($uid,['bridge_entity'=>'tanlife-group','enabled'=>'1','confirm'=>'1']);px(fn()=>chatlaunch_mcp_commitments($uid,'tanlife-group'));pd(chatlaunch_mcp_snapshot($uid,'tanlife-group')['entity']==='tanlife-group','Revoking detail does not revoke aggregate permission');
chatlaunch_bridge_set($uid,['bridge_entity'=>'tanlife-group','commitments'=>'1','confirm'=>'1']);pd(empty(chatlaunch_bridge_policy($uid)['commitments']),'Disabled bridge cannot retain detail permission');
px(fn()=>chatlaunch_mcp_commitments($uid,'tanlife-group'));
// Project detail permission is independent and remains bound to one context.
$projectScope='tanlife-group';$mcpFixtures=[];
$project=execproj_create($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'MCP current project fixture','responsible'=>'PRIVATE-PROJECT-RESPONSIBLE','objective'=>'PRIVATE-PROJECT-OBJECTIVE','entity'=>$projectScope,'due'=>'2026-12-10','timezone'=>'Africa/Nairobi','confirm'=>'1']);$projectId=$project['id'];$mcpFixtures[]=$projectId;
$midBase=['request_id'=>bin2hex(random_bytes(16)),'title'=>'MCP prerequisite fixture','responsible'=>'PRIVATE-MILESTONE-RESPONSIBLE','due'=>'2026-12-10','confirm'=>'1','version'=>$project['version']];
$project=execproj_milestone_create($uid,$projectId,$midBase);$prerequisite=array_key_first($project['milestones']);
$project=execproj_milestone_create($uid,$projectId,array_replace($midBase,['request_id'=>bin2hex(random_bytes(16)),'version'=>$project['version'],'title'=>'MCP dependent milestone','dependencies'=>[$prerequisite],'due'=>'2026-12-11']));
$dependent=array_key_last($project['milestones']);
$reviewId=bin2hex(random_bytes(16));$reviewKey=executive_ai_review_key($uid,$projectId);$reviewText='PRIVATE-AUDIT-EXCERPT: regression tests missing.';
$reviewDigest=hash('sha256',$reviewText);
comm_put($reviewKey,[$reviewId=>['request_id'=>$reviewId,'project'=>$projectId,'entity'=>$projectScope,'provider'=>'anthropic','task'=>'audit','project_version'=>$project['version'],'response'=>$reviewText,'digest'=>$reviewDigest,'attempted_at'=>time(),'saved_at'=>time()]]);
$project=execproj_milestone_create($uid,$projectId,['version'=>$project['version'],'audit_review'=>$reviewId,'audit_digest'=>$reviewDigest,'audit_excerpt'=>$reviewText,'audit_severity'=>'high','title'=>'MCP urgent corrective milestone','due'=>'2027-01-10','confirm'=>'1'],true);
for($i=0;$i<4;$i++)$project=execproj_milestone_create($uid,$projectId,array_replace($midBase,['request_id'=>bin2hex(random_bytes(16)),'version'=>$project['version'],'title'=>'MCP additional milestone '.$i,'due'=>'2027-02-01']));
$completedId=array_key_last($project['milestones']);
$project=execproj_milestone_state($uid,$projectId,['version'=>$project['version'],'milestone'=>$completedId,'state'=>'completed','reason'=>'PRIVATE-COMPLETION-EVIDENCE','confirm'=>'1']);
for($i=0;$i<6;$i++){$fproj=execproj_create($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'MCP overflow project '.$i,'entity'=>$projectScope,'confirm'=>'1']);$mcpFixtures[]=$fproj['id'];}
$outsideProject=execproj_create($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'MCP PRIVATE OTHER ENTITY PROJECT','entity'=>'afrisol-technologies','confirm'=>'1']);$mcpFixtures[]=$outsideProject['id'];
$closedProject=execproj_create($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'MCP PRIVATE CLOSED PROJECT','entity'=>$projectScope,'confirm'=>'1']);$mcpFixtures[]=$closedProject['id'];
execproj_project_state($uid,$closedProject['id'],['version'=>$closedProject['version'],'state'=>'cancelled','reason'=>'Closed synthetic fixture','confirm'=>'1']);
chatlaunch_bridge_set($uid,['bridge_entity'=>$projectScope,'enabled'=>'1','commitments'=>'1','confirm'=>'1']);
px(fn()=>chatlaunch_mcp_projects($uid,$projectScope));
chatlaunch_bridge_set($uid,['bridge_entity'=>$projectScope,'enabled'=>'1','projects'=>'1','confirm'=>'1']);
$projectRead=chatlaunch_mcp_projects($uid,$projectScope);$projectItem=$projectRead['items'][0];$projectJson=json_encode($projectRead,JSON_THROW_ON_ERROR);
pd($projectRead['retained_current_projects']===7&&count($projectRead['items'])===6&&$projectRead['more_retained_projects'],'Bounded native project overview retains full current project count');
pd($projectItem['title']===$project['title']&&$projectItem['revision']===$project['version']&&$projectItem['url']==='https://www.waithakandegwa.com/write/projects?id='.$projectId&&$projectItem['open_milestones']===6&&$projectItem['completed_milestones']===1&&$projectItem['blocked_open_milestones']===1&&$projectItem['urgent_audit_milestones']===1,'Exact project status and counts with unresolved prerequisites');
pd(count($projectItem['milestones'])===4&&$projectItem['more_open_milestones']&&$projectItem['milestones'][0]['accepted_urgent_audit_finding']&&$projectItem['milestones'][0]['title']==='MCP urgent corrective milestone','Accepted urgent audit work is prioritized without exposing audit text');
$matching=array_values(array_filter($projectItem['milestones'],static fn($m)=>$m['url']==='https://www.waithakandegwa.com/write/projects?id='.$projectId.'#milestone-'.$dependent));
pd(count($matching)===1&&$matching[0]['unresolved_prerequisites']===1,'Exact dependent milestone includes unresolved prerequisite count and source link');
foreach(['PRIVATE-PROJECT-RESPONSIBLE','PRIVATE-PROJECT-OBJECTIVE','PRIVATE-MILESTONE-RESPONSIBLE','PRIVATE-AUDIT-EXCERPT','PRIVATE-COMPLETION-EVIDENCE','MCP PRIVATE OTHER ENTITY PROJECT','MCP PRIVATE CLOSED PROJECT']as$privateText)pd(!str_contains($projectJson,$privateText),'Project MCP excludes private fields and out-of-scope records');
px(fn()=>chatlaunch_mcp_projects($uid+1,$projectScope));px(fn()=>chatlaunch_mcp_projects($uid,'afrisol-technologies'));px(fn()=>chatlaunch_mcp_commitments($uid,$projectScope));
$projectCalls=0;$projectTool=static function()use(&$projectCalls,$projectRead){$projectCalls++;return $projectRead;};
$projectReq=['jsonrpc'=>'2.0','id'=>6,'method'=>'tools/call','params'=>['name'=>'executive_current_projects','arguments'=>[]]];
$projectTools=chatlaunch_mcp_request(['jsonrpc'=>'2.0','id'=>7,'method'=>'tools/list'],$init,$read,$detail,$projectTool);
pd(count($projectTools['result']['tools'])===3&&$projectTools['result']['tools'][2]['annotations']['readOnlyHint']===true,'Three independently scoped read-only tools advertised');
$badProject=$projectReq;$badProject['params']['arguments']=['project'=>$outsideProject['id']];pd(isset(chatlaunch_mcp_request($badProject,$init,$read,$detail,$projectTool)['error'])&&$projectCalls===0,'Caller cannot choose an arbitrary project or entity');
pd(chatlaunch_mcp_request($projectReq,$init,$read,$detail,$projectTool)['result']['structuredContent']===$projectRead&&$projectCalls===1,'Dedicated MCP project status callback returns approved projection');
chatlaunch_bridge_set($uid,['bridge_entity'=>$projectScope,'enabled'=>'1','commitments'=>'1','confirm'=>'1']);px(fn()=>chatlaunch_mcp_projects($uid,$projectScope));pd(chatlaunch_mcp_commitments($uid,$projectScope)['entity']===$projectScope,'Project permission can be revoked independently');
chatlaunch_bridge_set($uid,['bridge_entity'=>$projectScope,'projects'=>'1','commitments'=>'1','confirm'=>'1']);
pd(empty(chatlaunch_bridge_policy($uid)['projects'])&&empty(chatlaunch_bridge_policy($uid)['commitments']),'Disabling bridge clears all detail permissions');
px(fn()=>chatlaunch_mcp_projects($uid,$projectScope));
foreach($mcpFixtures as$fixtureId)db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.execproj_key($uid,$fixtureId)]);
db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.$reviewKey]);
// Keep unrelated acceptance fixture counts unchanged.
foreach([$bridgeFixture,$bridgeClosed,$bridgeOther]as$fixture)db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.followup_key($uid,$fixture['id'])]);
chatlaunch_bridge_set($uid,['bridge_entity'=>'ubunifu-institute','confirm'=>'1']);
px(fn()=>chatlaunch_mcp_snapshot($uid,'ubunifu-institute'));
pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Native ChatGPT workspace actions create no correspondence');
echo "PASS: original ChatGPT address validation, private encrypted bulk import, local metadata, selected handoff, fixed-context MCP and revocation.\n";


// Outage-independent HTML/bookmarks and reviewed recovery. No external calls.
$continuityNow=(new DateTimeImmutable('2026-12-11T12:00:00+03:00'))->getTimestamp();
$nativeFixture='https://chatgpt.com/g/g-p-'.str_repeat('d',32).'-continuity/project';
chatlaunch_import($uid,['links'=>'Continuity <script>fixture</script> | '.$nativeFixture,'entity'=>'personal','workspace'=>'Existing workspace','confirm'=>'1']);
$existing=followup_manual($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Continuity existing obligation fixture','entity'=>'personal','due'=>'2026-12-10','timezone'=>'Africa/Nairobi','confirm'=>'1']);
$other=followup_manual($uid,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Other context private fixture','entity'=>'goblis-foundation','confirm'=>'1']);
$public=continuity_export_data($uid,['confirm'=>'1'],$continuityNow);
pd(!$public['private_included']&&!$public['deadlines_included']&&$public['rows']===[]&&$public['private_links']===[],'Public-only kit contains no private data');
$publicHtml=continuity_html($public);$bookmarks=continuity_bookmarks($public);
pd(str_contains($publicHtml,'href="https://chatgpt.com/"')&&str_contains($publicHtml,'works without the Waithaka Ndegwa website')&&!str_contains($publicHtml,$nativeFixture)&&!str_contains($publicHtml,$existing['title']),'Offline page contains independent native addresses and no private source by default');
pd(str_starts_with($bookmarks,'<!DOCTYPE NETSCAPE-Bookmark-file-1>')&&str_contains($bookmarks,'HREF="https://chatgpt.com/"'),'Browser bookmark export uses portable format');
px(fn()=>continuity_export_data($uid,['private_links'=>'1','confirm'=>'1'],$continuityNow));
px(fn()=>continuity_export_data($uid,['confirm'=>'0'],$continuityNow));
$private=continuity_export_data($uid,['confirm'=>'1','private_links'=>'1','deadlines'=>'1','entity'=>'personal','private_consent'=>'1'],$continuityNow);
$privateHtml=continuity_html($private);
pd(str_contains($privateHtml,$nativeFixture)&&str_contains($privateHtml,'&lt;script&gt;fixture&lt;/script&gt;')&&!str_contains($privateHtml,'<script>')&&!str_contains($privateHtml,'<script src='),'Optional export safely escapes private titles and has no scripts');
pd(str_contains($privateHtml,$existing['title'])&&str_contains($privateHtml,$existing['id'])&&str_contains($privateHtml,'2026-12-10 · Africa/Nairobi · overdue')&&!str_contains($privateHtml,$other['title']),'Snapshot retains original deadline and exact local reference with organisation filter');
pd(!str_contains(continuity_bookmarks($private),$existing['title'])&&str_contains(continuity_bookmarks($private),$nativeFixture),'Bookmark format carries links, not commitment details');
$otherExport=continuity_export_data($uid+1,['confirm'=>'1','private_links'=>'1','deadlines'=>'1','entity'=>'personal','private_consent'=>'1'],$continuityNow);
pd($otherExport['rows']===[]&&$otherExport['private_links']===[],'Optional private export cannot see another writer');
$source='https://chatgpt.com/c/00000000-0000-4000-8000-000000000045';
$fields=['reference'=>'WN-RECOVERY-FIXTURE-01','native_source'=>$source,'title'=>$existing['title'],'responsible'=>'','entity'=>'personal','due'=>'2026-12-10','timezone'=>'Africa/Nairobi','evidence'=>'Reviewed source evidence. External outcome still requires verification.'];
px(fn()=>continuity_preview($uid,array_replace($fields,['native_source'=>'https://chatgpt.com/share/00000000-0000-4000-8000-000000000045']),$continuityNow));
$review=continuity_preview($uid,$fields,$continuityNow);$rev=$review['preview']['revision'];
pd($review['match_count']===1&&$review['matches'][0]['id']===$existing['id'],'Exact-title source candidate shown before decision');
$decision=['revision'=>$rev,'disposition'=>'new','confirm'=>'1'];
px(fn()=>continuity_commit($uid,$decision,$continuityNow)); // distinct must be explicit
px(fn()=>continuity_commit($uid,array_replace($decision,['disposition'=>'link','existing'=>$other['id']]),$continuityNow));
px(fn()=>continuity_commit($uid,array_replace($decision,['confirm'=>'0']),$continuityNow));
px(fn()=>continuity_commit($uid+1,$decision,$continuityNow));
$decision=['revision'=>$rev,'disposition'=>'link','existing'=>$existing['id'],'confirm'=>'1'];
$linked=continuity_commit($uid,$decision,$continuityNow);
pd($linked['commitment']===$existing['id']&&followup_owned($uid,$existing['id'])===$existing,'Link retains evidence without mutating original commitment');
pd(continuity_commit($uid,$decision,$continuityNow)===$linked,'Same reviewed decision is idempotent');
pd(continuity_preview($uid,$fields,$continuityNow)['receipt']===$linked,'Same stable reference reopens original receipt');
px(fn()=>continuity_preview($uid,array_replace($fields,['evidence'=>'Different evidence']),$continuityNow));
px(fn()=>continuity_commit($uid,array_replace($decision,['disposition'=>'evidence']),$continuityNow));
$f2=array_replace($fields,['reference'=>'WN-RECOVERY-FIXTURE-02','title'=>'Distinct recovery obligation fixture','due'=>'2026-12-09']);
$review=continuity_preview($uid,$f2,$continuityNow);$decision=['revision'=>$review['preview']['revision'],'disposition'=>'new','confirm'=>'1'];
px(fn()=>continuity_commit($uid,$decision,$continuityNow+901));
$new=continuity_commit($uid,$decision,$continuityNow);$r=followup_owned($uid,$new['commitment']);
pd($r['state']==='open'&&$r['due']==='2026-12-09'&&$r['recovery_source']['receipt']===$new['id']&&followup_deadline($r,$continuityNow)==='overdue','New reviewed item enters existing deadline register with source and original due date');
$closed=followup_change($uid,['id'=>$r['id'],'version'=>$r['version'],'state'=>'completed','reason'=>'Synthetic verified completion','confirm'=>'1']);
pd(continuity_commit($uid,$decision,$continuityNow)===$new&&followup_owned($uid,$r['id'])===$closed,'Replay never reopens a resolved commitment');
$view=followup_snapshot($uid,$continuityNow,'personal');pd(in_array($r['id'],array_column($view['rows'],'id'),true),'Recovered obligation participates in existing follow-through');
$f3=array_replace($fields,['reference'=>'WN-RECOVERY-FIXTURE-03','title'=>'Evidence-only outcome']);
$review=continuity_preview($uid,$f3,$continuityNow);$before=count(followup_rows($uid));$evidence=continuity_commit($uid,['revision'=>$review['preview']['revision'],'disposition'=>'evidence','confirm'=>'1'],$continuityNow);
pd($evidence['commitment']===null&&count(followup_rows($uid))===$before,'Evidence-only recovery does not invent a task');
pd(continuity_receipts($uid+1)===[],'Recovery receipts private to original writer');
$q=db()->prepare('SELECT setting_value,is_secret FROM settings WHERE setting_key=?');$q->execute(['communication.'.continuity_receipt_key($uid,$linked['id'])]);$stored=$q->fetch();
pd((int)$stored['is_secret']===1&&!str_contains($stored['setting_value'],$source),'Recovery evidence retained encrypted');
pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Continuity workflows never enqueue correspondence');
echo "PASS: independent offline exports, scoped deadline snapshots, encrypted recovery receipts, duplicate review, original source linking and no external replay.\n";


// Dedicated live voice lifecycle, entirely synthetic transport (never a paid call).
$livePriorConfig=comm_config();$liveFlag=getenv('WAITHAKA_OPENAI_LIVE_ENABLED');$liveKey=getenv('WAITHAKA_OPENAI_LIVE_API_KEY');$geminiFlag=getenv('WAITHAKA_GEMINI_LIVE_ENABLED');$geminiKey=getenv('WAITHAKA_GEMINI_LIVE_API_KEY');$cameraFlag=getenv('WAITHAKA_GEMINI_LIVE_CAMERA_ENABLED');$visionEnv=[];foreach(['WAITHAKA_OPENAI_LIVE_VISION_ENABLED','WAITHAKA_OPENAI_LIVE_VISION_API_KEY','WAITHAKA_OPENAI_LIVE_VISION_MODEL']as$key)$visionEnv[$key]=getenv($key);
try{
 comm_put('config',array_replace($livePriorConfig,['owner'=>$uid]));putenv('WAITHAKA_OPENAI_LIVE_ENABLED=1');putenv('WAITHAKA_OPENAI_LIVE_API_KEY=fixture-live-key');
 $liveSdp="v=0\r\nm=audio 9 UDP/TLS/RTP/SAVPF 111\r\nm=application 9 UDP/DTLS/SCTP webrtc-datachannel\r\n";
 putenv('WAITHAKA_OPENAI_LIVE_VISION_ENABLED=1');putenv('WAITHAKA_OPENAI_LIVE_VISION_API_KEY=fixture-vision-key');putenv('WAITHAKA_OPENAI_LIVE_VISION_MODEL=fixture-vision-model');
 $liveReq=['request_id'=>bin2hex(random_bytes(16)),'sdp'=>$liveSdp,'entity'=>'personal','consent'=>'1','vision_consent'=>'1'];
 $liveCalls=0;$liveTransport=static function($key,$id,$payload)use(&$liveCalls,$liveSdp){
  $liveCalls++;pd($key==='fixture-live-key','Dedicated credential remains server-side');
  if($id===null){pd($payload['session']['model']==='gpt-live-1.1'&&$payload['session']['store']===false&&$payload['transport']['sdp']===$liveSdp,'Fixed model and exactly selected synthetic SDP');return ['status'=>201,'data'=>['session'=>['id'=>'live_fixture'],'transport'=>['type'=>'webrtc','sdp'=>$liveSdp]]];}
  pd($id==='live_fixture'&&$payload===null,'Hangup targets exact retained provider session');return ['status'=>200,'data'=>[]];
 };
 px(fn()=>live_voice_start($uid,array_replace($liveReq,['consent'=>'0']),time(),$liveTransport));
 px(fn()=>live_voice_start($uid+1,$liveReq,time(),$liveTransport));
 pd($liveCalls===0,'Consent and owner checks precede provider transport');
 $liveResponse=live_voice_start($uid,$liveReq,time(),$liveTransport);
 $liveRecord=live_voice_current($uid)['current'];
 pd($liveResponse['id']===$liveReq['request_id']&&$liveRecord['state']==='answer received'&&$liveCalls===1,'Store provider answer receipt without claiming active speech');
 pd(!str_contains(json_encode($liveRecord),$liveSdp)&&!str_contains(json_encode($liveRecord),'fixture-live-key')&&!isset($liveRecord['sdp'],$liveRecord['audio'],$liveRecord['transcript']),'Ledger excludes media and raw credential');
 px(fn()=>live_voice_start($uid,array_replace($liveReq,['request_id'=>bin2hex(random_bytes(16))]),time(),$liveTransport));
 px(fn()=>live_voice_close($uid,bin2hex(random_bytes(16)),false,$liveTransport));
 px(fn()=>live_voice_close($uid+1,$liveReq['request_id'],false,$liveTransport));
 pd($liveCalls===1,'A second session and forged closure targets never reach provider');

 pd($liveResponse['vision_authorized']===true&&$liveRecord['vision_authorized']===true,'Explicit visual authorization bound to same OpenAI session');
 $snapshot='/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA4KCw0LCQ4NDA0QDw4RFiQXFhQUFiwgIRokNC43NjMuMjI6QVNGOj1OPjIySGJJTlZYXV5dOEVmbWVabFNbXVn/2wBDAQ8QEBYTFioXFypZOzI7WVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVlZWVn/wAARCAACAAIDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAb/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAgP/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCAAUB//9k=';
 $visionReq=['id'=>$liveReq['request_id'],'attempt'=>bin2hex(random_bytes(16)),'image'=>$snapshot,'question'=>'Synthetic visual question','confirm'=>'1'];
 $visionCalls=0;$visionTransport=static function($body)use(&$visionCalls,$snapshot){
  $visionCalls++;pd($body['model']==='fixture-vision-model'&&$body['store']===false&&!isset($body['tools'])&&$body['input'][0]['content'][0]['text']==='Synthetic visual question'&&$body['input'][0]['content'][1]['image_url']==='data:image/jpeg;base64,'.$snapshot,'Only approved image and question enter separate vision project');
  return ['status'=>200,'data'=>['status'=>'completed','output_text'=>'Synthetic visual finding','usage'=>['input_tokens'=>50,'output_tokens'=>10,'total_tokens'=>60]]];
 };
 px(fn()=>live_vision_analyze($uid,array_replace($visionReq,['confirm'=>'0']),$visionTransport));
 px(fn()=>live_vision_analyze($uid+1,$visionReq,$visionTransport));
 px(fn()=>live_vision_analyze($uid,array_replace($visionReq,['id'=>bin2hex(random_bytes(16))]),$visionTransport));
 putenv('WAITHAKA_OPENAI_LIVE_VISION_MODEL=changed-model');px(fn()=>live_vision_analyze($uid,$visionReq,$visionTransport));putenv('WAITHAKA_OPENAI_LIVE_VISION_MODEL=fixture-vision-model');
 pd($visionCalls===0,'Consent, identity, exact session and configuration binding precede inference');
 $finding=live_vision_analyze($uid,$visionReq,$visionTransport);
 pd($finding['finding']==='Synthetic visual finding'&&$visionCalls===1,'Return completed analysis for review only');
 px(fn()=>live_vision_analyze($uid,$visionReq,$visionTransport));pd($visionCalls===1,'Replay never repeats provider call');
 $failedVision=array_replace($visionReq,['attempt'=>bin2hex(random_bytes(16))]);
 px(fn()=>live_vision_analyze($uid,$failedVision,static fn()=>['status'=>429,'data'=>['error'=>['message'=>'private synthetic error']]]));
 $lastVision=array_replace($visionReq,['attempt'=>bin2hex(random_bytes(16))]);live_vision_analyze($uid,$lastVision,$visionTransport);
 px(fn()=>live_vision_analyze($uid,array_replace($visionReq,['attempt'=>bin2hex(random_bytes(16))]),$visionTransport));
 $visionLedger=live_voice_current($uid);$visionRows=$visionLedger['current']['vision_attempts'];
 pd(count($visionRows)===3&&$visionRows[$failedVision['attempt']]['state']==='unconfirmed'&&$visionCalls===2,'Three attempted requests include unconfirmed results; no automatic retry');
 $visionJson=json_encode($visionLedger);
 pd(!str_contains($visionJson,$snapshot)&&!str_contains($visionJson,'Synthetic visual question')&&!str_contains($visionJson,'Synthetic visual finding')&&!str_contains($visionJson,'fixture-vision-key')&&!str_contains($visionJson,'private synthetic error'),'Vision ledger retains no snapshot, question, finding, raw key or provider diagnostic');
 $closedLive=live_voice_close($uid,$liveReq['request_id'],false,$liveTransport);
 pd($closedLive['state']==='hangup accepted'&&$liveCalls===2,'Hangup response is retained, not final billing proof');
 pd(live_voice_close($uid,$liveReq['request_id'],false,$liveTransport)===$closedLive&&$liveCalls===2,'Repeated confirmed hangup is local and idempotent');
 px(fn()=>live_voice_start($uid,$liveReq,time(),$liveTransport));
 $liveFailed=array_replace($liveReq,['request_id'=>bin2hex(random_bytes(16))]);
 px(fn()=>live_voice_start($uid,$liveFailed,time()-301,static function(){throw new RuntimeException('Synthetic interrupted provider response');}));
 pd(live_voice_current($uid)['current']['state']==='unconfirmed','Interrupted start retains uncertainty, never automatically restarts');
 px(fn()=>live_voice_start($uid,array_replace($liveReq,['request_id'=>bin2hex(random_bytes(16))]),time(),$liveTransport));
 px(fn()=>live_voice_reconcile($uid,['id'=>$liveFailed['request_id'],'confirm'=>'0','evidence'=>'Synthetic console verification']));
 live_voice_reconcile($uid,['id'=>$liveFailed['request_id'],'confirm'=>'1','evidence'=>'Synthetic console verification']);
 pd(live_voice_current($uid)['current']['state']==='owner reconciled'&&count(live_voice_current($uid)['history'])===1,'Explicit expired-session reconciliation retains earlier session history');

 putenv('WAITHAKA_GEMINI_LIVE_ENABLED=1');putenv('WAITHAKA_GEMINI_LIVE_API_KEY=fixture-gemini-live-key');
 $gemReq=['provider'=>'gemini','request_id'=>bin2hex(random_bytes(16)),'entity'=>'personal','consent'=>'1','camera_consent'=>'1'];
 putenv('WAITHAKA_GEMINI_LIVE_CAMERA_ENABLED');
 $gemCalls=0;$gemToken='auth_tokens/'.str_repeat('f',32);
 $gemTransport=static function($key,$payload)use(&$gemCalls,$gemToken){$gemCalls++;pd($key==='fixture-gemini-live-key'&&$payload['uses']===1&&$payload['bidiGenerateContentSetup']['model']==='models/gemini-4-live'&&!isset($payload['fieldMask']),'Dedicated Gemini key, single use and full locked setup');return ['status'=>200,'data'=>['name'=>$gemToken,'expireTime'=>$payload['expireTime'],'newSessionExpireTime'=>$payload['newSessionExpireTime']]];};
 px(fn()=>live_voice_start($uid,array_replace($gemReq,['consent'=>'0']),time(),$gemTransport));
 px(fn()=>live_voice_start($uid,array_replace($gemReq,['sdp'=>$liveSdp]),time(),$gemTransport));
 pd($gemCalls===0,'Consent and transport validation precede Gemini token issuance');
 px(fn()=>live_voice_start($uid,$gemReq,time(),$gemTransport));
 pd($gemCalls===0,'Camera flag is required before token issuance');
 putenv('WAITHAKA_GEMINI_LIVE_CAMERA_ENABLED=1');
 $gemResponse=live_voice_start($uid,$gemReq,time(),$gemTransport);$gemRecord=live_voice_current($uid)['current'];
 pd($gemResponse['provider']==='gemini'&&$gemResponse['token']===$gemToken&&$gemRecord['provider']==='gemini'&&$gemRecord['state']==='token issued'&&$gemResponse['camera_authorized']===true&&$gemRecord['camera_authorized']===true&&$gemCalls===1,'Only the short-lived Gemini token is returned; no claim that audio has started');
 pd(!str_contains(json_encode(live_voice_current($uid)),$gemToken)&&!str_contains(json_encode($gemRecord),'fixture-gemini-live-key')&&!isset($gemRecord['token'],$gemRecord['provider_id']),'Shared ledger never stores Gemini bearer credential');
 px(fn()=>live_voice_start($uid,array_replace($liveReq,['request_id'=>bin2hex(random_bytes(16))]),time(),$liveTransport));
 px(fn()=>live_voice_start($uid,array_replace($gemReq,['request_id'=>bin2hex(random_bytes(16))]),time(),$gemTransport));
 $stopped=live_voice_close($uid,$gemReq['request_id'],false,static function(){throw new LogicException('Gemini browser stop must not request OpenAI hangup');});
 pd($stopped['state']==='browser stop requested'&&$liveCalls===2&&$gemCalls===1,'Gemini local stop cannot claim verified closure or cross-provider hangup');
 px(fn()=>live_voice_reconcile($uid,['id'=>$gemReq['request_id'],'confirm'=>'1','evidence'=>'Too early']));
 px(fn()=>live_voice_start($uid,array_replace($liveReq,['request_id'=>bin2hex(random_bytes(16))]),time(),$liveTransport));
 $gemLedger=live_voice_current($uid);$gemLedger['current']['expires']=time()-1;comm_put(live_voice_record_key($uid),$gemLedger);
 live_voice_reconcile($uid,['id'=>$gemReq['request_id'],'confirm'=>'1','evidence'=>'Synthetic expiry and account review']);
 pd(live_voice_current($uid)['current']['state']==='owner reconciled'&&count(live_voice_current($uid)['history'])===2,'Gemini expiry reconciliation retains both previous OpenAI sessions');
}finally{
 foreach(['WAITHAKA_OPENAI_LIVE_ENABLED'=>$liveFlag,'WAITHAKA_OPENAI_LIVE_API_KEY'=>$liveKey,'WAITHAKA_GEMINI_LIVE_ENABLED'=>$geminiFlag,'WAITHAKA_GEMINI_LIVE_API_KEY'=>$geminiKey,'WAITHAKA_GEMINI_LIVE_CAMERA_ENABLED'=>$cameraFlag]as$key=>$value)putenv($value===false?$key:$key.'='.$value);
 foreach($visionEnv as$key=>$value)putenv($value===false?$key:$key.'='.$value);
 comm_put('config',$livePriorConfig);db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.live_voice_record_key($uid)]);
}
echo "PASS: live voice consent, exact session ownership, safe synthetic handshake, single active session, hangup and manual recovery.\n";


// Dedicated Webex embedded guest issuance: synthetic transport only.
$webexRoomPrior=comm_config();$webexRoomEnv=[];foreach(['WAITHAKA_WEBEX_ROOM_ENABLED','WAITHAKA_WEBEX_ROOM_ORIGIN','WAITHAKA_WEBEX_ROOM_OWNER_ID','WAITHAKA_WEBEX_ROOM_SERVICE_TOKEN','WAITHAKA_WEBEX_ROOM_GUEST_SUBJECT','WAITHAKA_WEBEX_ROOM_GUEST_NAME','WAITHAKA_WEBEX_ROOM_MEETINGS','WAITHAKA_ZOOM_ROOM_ORIGIN']as$k)$webexRoomEnv[$k]=getenv($k);
try{
 comm_put('config',array_replace($webexRoomPrior,['owner'=>$uid]));
 $dest='https://fixture.webex.com/meet/fixture-owner';$guestToken='fixture-dedicated-guest-token';
 foreach(['WAITHAKA_WEBEX_ROOM_ENABLED'=>'1','WAITHAKA_WEBEX_ROOM_ORIGIN'=>'https://webex-room.example.net','WAITHAKA_ZOOM_ROOM_ORIGIN'=>'https://zoom-room.example.org','WAITHAKA_WEBEX_ROOM_OWNER_ID'=>(string)$uid,'WAITHAKA_WEBEX_ROOM_SERVICE_TOKEN'=>'fixture-service-token-secret','WAITHAKA_WEBEX_ROOM_GUEST_SUBJECT'=>'fixture-owner-guest','WAITHAKA_WEBEX_ROOM_GUEST_NAME'=>'Synthetic owner','WAITHAKA_WEBEX_ROOM_MEETINGS'=>$dest]as$k=>$v)putenv($k.'='.$v);
 $webexCalls=0;$transport=static function($token,$payload)use(&$webexCalls,$guestToken){
  $webexCalls++;pd($token==='fixture-service-token-secret'&&$payload===['subject'=>'fixture-owner-guest','displayName'=>'Synthetic owner'],'Only dedicated Service App and guest identity enter fixed provider call');
  return ['subject'=>'fixture-owner-guest','displayName'=>'Synthetic owner','id'=>'fixture-provider-guest-id','accessToken'=>$guestToken,'expiresIn'=>64799];
 };
 $req=['request_id'=>bin2hex(random_bytes(16)),'meeting_number'=>$dest,'confirm'=>'1'];
 px(fn()=>webex_room_issue($uid,array_replace($req,['confirm'=>'0']),time(),$transport));
 px(fn()=>webex_room_issue($uid+1,$req,time(),$transport));
 px(fn()=>webex_room_issue($uid,array_replace($req,['meeting_number'=>'https://fixture.webex.com/meet/not-approved']),time(),$transport));
 px(fn()=>webex_room_issue($uid,$req,time()));
 putenv('WAITHAKA_WEBEX_ROOM_OWNER_ID='.($uid+1));px(fn()=>webex_room_issue($uid,$req,time(),$transport));putenv('WAITHAKA_WEBEX_ROOM_OWNER_ID='.$uid);
 putenv('WAITHAKA_WEBEX_ROOM_ORIGIN=https://zoom-room.example.org');px(fn()=>webex_room_issue($uid,$req,time(),$transport));putenv('WAITHAKA_WEBEX_ROOM_ORIGIN=https://webex-room.example.net');
 pd($webexCalls===0&&comm_get('meeting.webex.room.'.$uid,[])===[],'Consent, owner binding, destination, origin isolation and test-mode checks precede issuance');
 $out=webex_room_issue($uid,$req,time(),$transport);$rows=comm_get('meeting.webex.room.'.$uid,[]);
 pd($out['guestToken']===$guestToken&&$out['destination']===$dest&&$rows[$req['request_id']]['state']==='guest issued'&&$webexCalls===1,'Guest-only response and issuance receipt');
 pd(!str_contains(json_encode($rows),$guestToken)&&!str_contains(json_encode($rows),'fixture-service-token-secret')&&!str_contains(json_encode($rows),$dest),'No credential or destination retained in guest receipt');
 px(fn()=>webex_room_issue($uid,$req,time(),$transport));
 $next=array_replace($req,['request_id'=>bin2hex(random_bytes(16))]);
 px(fn()=>webex_room_issue($uid,$next,time(),$transport));pd($webexCalls===1,'Replay and still-valid guest token block another issuance');
 $rows[$req['request_id']]['expires']=time()-1;comm_put('meeting.webex.room.'.$uid,$rows);
 px(fn()=>webex_room_issue($uid,$next,time(),static function(){throw new RuntimeException('Synthetic provider timeout');}));
 $rows=comm_get('meeting.webex.room.'.$uid,[]);
 pd($rows[$next['request_id']]['state']==='unconfirmed','Uncertain issuance retains uncertainty');
 px(fn()=>webex_room_issue($uid,array_replace($req,['request_id'=>bin2hex(random_bytes(16))]),time(),$transport));
 px(fn()=>webex_room_reconcile($uid,['id'=>$next['request_id'],'evidence'=>'Synthetic review','confirm'=>'1'],time()));
 $rows[$next['request_id']]['at']=time()-86401;comm_put('meeting.webex.room.'.$uid,$rows);
 px(fn()=>webex_room_reconcile($uid,['id'=>$next['request_id'],'evidence'=>'Synthetic review','confirm'=>'0'],time()));
 webex_room_reconcile($uid,['id'=>$next['request_id'],'evidence'=>'Synthetic provider verification','confirm'=>'1'],time());
 pd(comm_get('meeting.webex.room.'.$uid)[$next['request_id']]['state']==='owner reconciled'&&$webexCalls===1,'Review preserves the receipt without issuing or refreshing a token');
}finally{
 foreach($webexRoomEnv as$k=>$v)putenv($v===false?$k:$k.'='.$v);
 comm_put('config',$webexRoomPrior);db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.meeting.webex.room.'.$uid]);
}
echo "PASS: Webex guest owner binding, explicit consent, no token replay or concurrent issuance, and unresolved receipt recovery.\n";


// Dedicated Teams external participant token: synthetic Azure transport only.
$teamsRoomPrior=comm_config();$teamsRoomEnv=[];
foreach(['WAITHAKA_TEAMS_ROOM_ENABLED','WAITHAKA_TEAMS_ROOM_ORIGIN','WAITHAKA_TEAMS_ROOM_OWNER_ID','WAITHAKA_TEAMS_ROOM_RESOURCE','WAITHAKA_TEAMS_ROOM_ACCESS_KEY','WAITHAKA_TEAMS_ROOM_IDENTITY','WAITHAKA_TEAMS_ROOM_MEETINGS','WAITHAKA_ZOOM_ROOM_ORIGIN','WAITHAKA_WEBEX_ROOM_ORIGIN']as$k)$teamsRoomEnv[$k]=getenv($k);
try{
 comm_put('config',array_replace($teamsRoomPrior,['owner'=>$uid]));
 $dest='https://teams.microsoft.com/l/meetup-join/'.rawurlencode('19:meeting_fixture@thread.v2').'/0?context='.rawurlencode(json_encode(['Tid'=>'11111111-1111-1111-1111-111111111111','Oid'=>'22222222-2222-2222-2222-222222222222']));
 $identity='8:acs:11111111-1111-1111-1111-111111111111_22222222-2222-2222-2222-222222222222';$resourceKey=base64_encode(str_repeat('x',32));$teamsToken='fixture.teams.token';
 foreach(['WAITHAKA_TEAMS_ROOM_ENABLED'=>'1','WAITHAKA_TEAMS_ROOM_ORIGIN'=>'https://teams-room.example.net','WAITHAKA_ZOOM_ROOM_ORIGIN'=>'https://zoom-room.example.net','WAITHAKA_WEBEX_ROOM_ORIGIN'=>'https://webex-room.example.net','WAITHAKA_TEAMS_ROOM_OWNER_ID'=>(string)$uid,'WAITHAKA_TEAMS_ROOM_RESOURCE'=>'https://fixture.communication.azure.com','WAITHAKA_TEAMS_ROOM_ACCESS_KEY'=>$resourceKey,'WAITHAKA_TEAMS_ROOM_IDENTITY'=>$identity,'WAITHAKA_TEAMS_ROOM_MEETINGS'=>$dest]as$k=>$v)putenv($k.'='.$v);
 $teamsCalls=0;$transport=static function($r)use(&$teamsCalls,$teamsToken,$identity,$resourceKey){
  $teamsCalls++;
  pd($r['url']==='https://fixture.communication.azure.com/identities/'.rawurlencode($identity).'/:issueAccessToken?api-version=2023-10-01'&&json_decode($r['body'],true)===['scopes'=>['voip.join'],'expiresInMinutes'=>60]&&!str_contains(json_encode($r),$resourceKey),'Only exact identity, signed request and one-hour join-only scope enter dedicated resource');
  return ['token'=>$teamsToken,'expiresOn'=>gmdate('Y-m-d\TH:i:s\Z',time()+3600)];
 };
 $req=['request_id'=>bin2hex(random_bytes(16)),'meeting_number'=>$dest,'confirm'=>'1'];
 px(fn()=>teams_room_issue($uid,array_replace($req,['confirm'=>'0']),time(),$transport));
 px(fn()=>teams_room_issue($uid+1,$req,time(),$transport));
 px(fn()=>teams_room_issue($uid,array_replace($req,['meeting_number'=>str_replace('meeting_fixture','meeting_unapproved',$dest)]),time(),$transport));
 px(fn()=>teams_room_issue($uid,$req,time()));
 putenv('WAITHAKA_TEAMS_ROOM_ORIGIN=https://webex-room.example.net');px(fn()=>teams_room_issue($uid,$req,time(),$transport));putenv('WAITHAKA_TEAMS_ROOM_ORIGIN=https://teams-room.example.net');
 putenv('WAITHAKA_TEAMS_ROOM_OWNER_ID='.($uid+1));px(fn()=>teams_room_issue($uid,$req,time(),$transport));putenv('WAITHAKA_TEAMS_ROOM_OWNER_ID='.$uid);
 pd($teamsCalls===0&&comm_get('meeting.teams.room.'.$uid,[])===[],'Owner, scope, destination, separate origin and test-runtime guard precede provider issuance');
 $out=teams_room_issue($uid,$req,time(),$transport);$rows=comm_get('meeting.teams.room.'.$uid,[]);
 pd($out['provider']==='teams'&&$out['guestToken']===$teamsToken&&$out['destination']===$dest&&$rows[$req['request_id']]['state']==='guest issued'&&$teamsCalls===1,'Return only exact Teams credential and metadata receipt');
 pd(!str_contains(json_encode($rows),$teamsToken)&&!str_contains(json_encode($rows),$resourceKey)&&!str_contains(json_encode($rows),$dest)&&!str_contains(json_encode($rows),$identity),'Receipt contains no tokens, keys or raw identity and meeting destination');
 $next=array_replace($req,['request_id'=>bin2hex(random_bytes(16))]);px(fn()=>teams_room_issue($uid,$req,time(),$transport));px(fn()=>teams_room_issue($uid,$next,time(),$transport));
 pd($teamsCalls===1,'No replay or concurrent valid credential');
 $rows[$req['request_id']]['expires']=time()-1;comm_put('meeting.teams.room.'.$uid,$rows);
 px(fn()=>teams_room_issue($uid,$next,time(),static function(){throw new RuntimeException('Synthetic ACS interruption');}));
 $rows=comm_get('meeting.teams.room.'.$uid,[]);pd($rows[$next['request_id']]['state']==='unconfirmed','Unconfirmed provider response blocks implicit retries');
 px(fn()=>teams_room_issue($uid,array_replace($req,['request_id'=>bin2hex(random_bytes(16))]),time(),$transport));
 $rows[$next['request_id']]['at']=time()-86401;comm_put('meeting.teams.room.'.$uid,$rows);
 px(fn()=>meeting_room_bearer_reconcile('webex',$uid,['id'=>$next['request_id'],'confirm'=>'1','evidence'=>'Synthetic review'],time()));
 px(fn()=>meeting_room_bearer_reconcile('teams',$uid,['id'=>$next['request_id'],'confirm'=>'0','evidence'=>'Synthetic review'],time()));
 meeting_room_bearer_reconcile('teams',$uid,['id'=>$next['request_id'],'confirm'=>'1','evidence'=>'Synthetic original-resource verification'],time());
 pd(comm_get('meeting.teams.room.'.$uid)[$next['request_id']]['state']==='owner reconciled'&&$teamsCalls===1,'Separate provider reconciliation retains evidence without issuing a token');
}finally{
 foreach($teamsRoomEnv as$k=>$v)putenv($v===false?$k:$k.'='.$v);
 comm_put('config',$teamsRoomPrior);db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.meeting.teams.room.'.$uid]);
}
echo "PASS: Teams external identity token, consent, provider isolation, no replay and private reconciliation.\n";


// Dedicated Google Meet pre-meeting host policy: synthetic identity, reads and patches only.
$hostPrior=comm_config();$hostEnv=[];foreach(['WAITHAKA_MEET_HOST_ENABLED','WAITHAKA_MEET_HOST_SPACES']as$k)$hostEnv[$k]=getenv($k);
try{
 comm_put('config',array_replace($hostPrior,['owner'=>$uid]));
 putenv('WAITHAKA_MEET_HOST_ENABLED=1');putenv('WAITHAKA_MEET_HOST_SPACES=spaces/fixtureHostRoom,spaces/anotherHostRoom');
 set_setting('publishing.google_meet_host.client_id','fixture-host-app',true);set_setting('publishing.google_meet_host.client_secret','fixture-host-secret',true);
 $hostSubject='fixture-host-subject';$hostScope=['openid','profile','email',meet_host_scope()];
 pd(publishing_client_namespace('google_meet_host')==='google_meet_host'&&publishing_client_namespace('google_meet')==='google','Separate host app cannot reuse read-only artifact grant');
 parse_str((string)parse_url(publishing_oauth_start('google_meet_host',$uid),PHP_URL_QUERY),$hostQuery);
 pd($hostQuery['client_id']==='fixture-host-app'&&$hostQuery['scope']===implode(' ',$hostScope)&&str_ends_with($hostQuery['redirect_uri'],'/callback/google_meet_host'),'Dedicated host OAuth callback and exact requested settings scope');
 px(fn()=>meet_host_scopes(['openid']));px(fn()=>meet_host_scopes([...$hostScope,'https://www.googleapis.com/auth/gmail.modify']));
 publishing_save_observed_connection('google_meet_host',['access_token'=>'fixture-host-token','expires_at'=>time()+3600],$hostScope,['id'=>$hostSubject,'name'=>'Fixture host account','resources'=>[['id'=>$hostSubject,'name'=>'Fixture','type'=>'meet_account']]],$uid);
 publishing_confirm_connection('google_meet_host',$hostSubject,$uid);
 $space='spaces/fixtureHostRoom';$clock=time();$reads=0;$writes=0;$wrongSubject=false;$timeout=false;
 $remote=['name'=>$space,'meetingUri'=>'https://meet.google.com/fixture-secret-link','config'=>['accessType'=>'OPEN','moderation'=>'ON','moderationRestrictions'=>['chatRestriction'=>'NO_RESTRICTION','reactionRestriction'=>'NO_RESTRICTION','presentRestriction'=>'NO_RESTRICTION'],'artifactConfig'=>['recordingConfig'=>['autoRecordingGeneration'=>'OFF']]]];
 $hostToken=static function($c)use($hostSubject){pd($c['service']==='google_meet_host'&&$c['external_id']===$hostSubject,'Use only dedicated host grant');return 'fixture-host-token';};
 $hostTransport=static function($method,$url,$headers,$body=null)use(&$remote,&$reads,&$writes,&$wrongSubject,&$timeout,$hostSubject,$space){
  pd($headers===['Authorization: Bearer fixture-host-token'],'No unrelated grant or credentials enter host request');
  if($method==='GET'){
   $reads++;pd($body===null,'Read does not send a body');
   if($url==='https://openidconnect.googleapis.com/v1/userinfo')return ['status'=>200,'data'=>['sub'=>$wrongSubject?'other-account':$hostSubject]];
   pd($url==='https://meet.googleapis.com/v2/'.$space,'Only the exact approved space read');return ['status'=>200,'data'=>$remote];
  }
  $writes++;pd($method==='PATCH'&&($body['name']??null)===$space,'Exact space PATCH only');
  if($url==='https://meet.googleapis.com/v2/'.$space.'?updateMask=config.accessType'){
   pd($body===['name'=>$space,'config'=>['accessType'=>'RESTRICTED']],'Access update contains only the single approved field');$remote['config']['accessType']='RESTRICTED';
  }elseif($url==='https://meet.googleapis.com/v2/'.$space.'?updateMask=config.moderationRestrictions.chatRestriction'){
   pd($body===['name'=>$space,'config'=>['moderationRestrictions'=>['chatRestriction'=>'HOSTS_ONLY']]],'Chat restriction update leaves other settings untouched');$remote['config']['moderationRestrictions']['chatRestriction']='HOSTS_ONLY';
  }else throw new LogicException('Unexpected policy write');
  if($timeout)throw new RuntimeException('Synthetic response lost after PATCH');
  return ['status'=>200,'data'=>$remote];
 };
 px(fn()=>meet_host_read($uid,'spaces/abc-defg-hij',$clock,$hostTransport,$hostToken));
 px(fn()=>meet_host_read($uid,'spaces/unsafe',$clock,$hostTransport,$hostToken));
 px(fn()=>meet_host_read($uid+1,$space,$clock,$hostTransport,$hostToken));
 px(fn()=>meet_host_read($uid,$space,$clock));
 putenv('WAITHAKA_MEET_HOST_ENABLED');px(fn()=>meet_host_read($uid,$space,$clock,$hostTransport,$hostToken));putenv('WAITHAKA_MEET_HOST_ENABLED=1');
 pd($reads===0&&$writes===0,'Exact allowlist, owner and disabled runtime precede contact');
 $wrongSubject=true;px(fn()=>meet_host_read($uid,$space,$clock,$hostTransport,$hostToken));$wrongSubject=false;pd($reads===1&&$writes===0,'Wrong Google subject prevents space retrieval');
 $o=meet_host_read($uid,$space,$clock,$hostTransport,$hostToken);
 pd($o['snapshot']['values']['accessType']==='OPEN'&&!$o['snapshot']['active']&&!str_contains(json_encode($o),'fixture-secret-link'),'Read projects only supported fields, no join links');
 $input=['field'=>'accessType','revision'=>$o['revision'],'entity'=>'goblis-foundation','confirm'=>'1'];
 $before=$reads;px(fn()=>meet_host_prepare($uid,array_replace($input,['confirm'=>'0']),$clock));px(fn()=>meet_host_prepare($uid,array_replace($input,['entity'=>'unassigned']),$clock));px(fn()=>meet_host_prepare($uid,array_replace($input,['revision'=>'stale']),$clock));px(fn()=>meet_host_prepare($uid,$input,$clock+301));
 $r=meet_host_prepare($uid,$input,$clock);px(fn()=>meet_host_prepare($uid,$input,$clock));pd($reads===$before&&$writes===0&&$r['target']==='RESTRICTED','Exact proposal is local only; duplicate proposal and stale or unauthorized observation blocked');
 $form=['action'=>'apply','id'=>$r['id'],'version'=>(string)$r['version'],'digest'=>$r['digest'],'confirm'=>'1'];
 px(fn()=>meet_host_change($uid,array_replace($form,['confirm'=>'0']),$clock,$hostTransport,$hostToken));px(fn()=>meet_host_change($uid,array_replace($form,['digest'=>str_repeat('0',64)]),$clock,$hostTransport,$hostToken));px(fn()=>meet_host_change($uid,$form,$clock+601,$hostTransport,$hostToken));
 set_setting('publishing.google_meet_host.client_secret','rotated-fixture-secret',true);
 try{px(fn()=>meet_host_change($uid,$form,$clock,$hostTransport,$hostToken));pd($reads===$before&&$writes===0,'Credential rotation invalidates prepared change before contact');}finally{set_setting('publishing.google_meet_host.client_secret','fixture-host-secret',true);}
 $remote['activeConference']=['conferenceRecord'=>'conferenceRecords/fixture-active'];
 $stale=meet_host_change($uid,$form,$clock,$hostTransport,$hostToken);pd($stale['state']==='source changed'&&$writes===0,'Active conference discovered during preflight blocks PATCH');
 $o=meet_host_read($uid,$space,$clock,$hostTransport,$hostToken);px(fn()=>meet_host_prepare($uid,array_replace($input,['revision'=>$o['revision']]),$clock));
 unset($remote['activeConference']);$o=meet_host_read($uid,$space,$clock,$hostTransport,$hostToken);
 $r=meet_host_prepare($uid,array_replace($input,['revision'=>$o['revision']]),$clock);
 $form=['action'=>'apply','id'=>$r['id'],'version'=>(string)$r['version'],'digest'=>$r['digest'],'confirm'=>'1'];
 $verified=meet_host_change($uid,$form,$clock,$hostTransport,$hostToken);
 pd($verified['state']==='verified'&&$writes===1&&$remote['config']['accessType']==='RESTRICTED'&&$remote['config']['artifactConfig']['recordingConfig']['autoRecordingGeneration']==='OFF','Exact single field applied and independently read back; no recording or adjacent updates');
 px(fn()=>meet_host_change($uid,$form,$clock,$hostTransport,$hostToken));pd($writes===1,'Verified request never replays');
 $o=meet_host_read($uid,$space,$clock,$hostTransport,$hostToken);
 $r=meet_host_prepare($uid,array_replace($input,['revision'=>$o['revision'],'field'=>'chatRestriction']),$clock);
 $form=['action'=>'apply','id'=>$r['id'],'version'=>(string)$r['version'],'digest'=>$r['digest'],'confirm'=>'1'];
 $timeout=true;$uncertain=meet_host_change($uid,$form,$clock,$hostTransport,$hostToken);$timeout=false;
 pd($uncertain['state']==='unconfirmed'&&$writes===2,'Lost PATCH response preserves uncertainty');px(fn()=>meet_host_change($uid,$form,$clock,$hostTransport,$hostToken));
 $o=meet_host_read($uid,$space,$clock,$hostTransport,$hostToken);px(fn()=>meet_host_prepare($uid,array_replace($input,['revision'=>$o['revision'],'field'=>'presentRestriction']),$clock));
 $reconciled=meet_host_change($uid,array_replace($form,['action'=>'reconcile','version'=>(string)$uncertain['version']]),$clock,$hostTransport,$hostToken);
 pd($reconciled['state']==='observed desired'&&$writes===2,'Reconciliation is read-only and does not claim original request caused current state');
 $r=meet_host_prepare($uid,array_replace($input,['revision'=>$o['revision'],'field'=>'presentRestriction']),$clock);
 $cancelled=meet_host_change($uid,['action'=>'cancel','id'=>$r['id'],'version'=>(string)$r['version'],'digest'=>$r['digest'],'confirm'=>'1'],$clock);
 pd($cancelled['state']==='cancelled'&&$writes===2,'Unused local proposal cancelled without provider write');
 $remote['config']['moderation']='OFF';$o=meet_host_read($uid,$space,$clock,$hostTransport,$hostToken);px(fn()=>meet_host_prepare($uid,array_replace($input,['revision'=>$o['revision'],'field'=>'reactionRestriction']),$clock));
 $saved=json_encode(meet_host_rows($uid));pd(!str_contains($saved,'fixture-host-token')&&!str_contains($saved,'fixture-host-secret')&&!str_contains($saved,'fixture-secret-link'),'Host receipts exclude credentials and raw meeting URL');
}finally{
 foreach($hostEnv as$k=>$v)putenv($v===false?$k:$k.'='.$v);comm_put('config',$hostPrior);
 foreach(['communication.meeting.host.policy.'.$uid,'communication.meeting.host.observation.'.$uid,'publishing.google_meet_host.client_id','publishing.google_meet_host.client_secret']as$k)db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute([$k]);
 db()->prepare('DELETE FROM publishing_connections WHERE service=?')->execute(['google_meet_host']);
}
pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Host policy fixtures create no correspondence');
echo "PASS: separate Meet host grant, exact inactive space, restrictive patch, read-back, uncertain outcome and local-only cancellation.\n";


// Microsoft Graph basic event notifications: isolated synthetic subscription and delegated read grant.
$teamsEventPrior=comm_config();$teamsEventEnv=[];
foreach(['SECRET','OWNER','SUBSCRIPTION','TENANT','ORGANIZER','MEETING','JOIN','EXPIRY','ENABLED','VALIDATE_UNTIL']as$k)$teamsEventEnv[$k]=getenv('WAITHAKA_TEAMS_EVENT_'.$k);
try{
 comm_put('config',array_replace($teamsEventPrior,['owner'=>$uid]));
 $service='meetings_microsoft_transcripts';$eventClock=time();
 $tenant='22222222-2222-2222-2222-222222222222';$organizer='33333333-3333-3333-3333-333333333333';$subscription='11111111-1111-1111-1111-111111111111';
 $meeting='fixture-meeting-notice';$join='https://teams.microsoft.com/l/meetup-join/'.rawurlencode('19:meeting_fixture@thread.v2').'/0?context='.rawurlencode(json_encode(['Tid'=>$tenant,'Oid'=>$organizer]));
 $secret=str_repeat('a',64);$expiry=gmdate('Y-m-d\TH:i:s\Z',$eventClock+3600);
 foreach(['SECRET'=>$secret,'OWNER'=>(string)$uid,'SUBSCRIPTION'=>$subscription,'TENANT'=>$tenant,'ORGANIZER'=>$organizer,'MEETING'=>$meeting,'JOIN'=>$join,'EXPIRY'=>$expiry,'ENABLED'=>'1']as$k=>$v)putenv('WAITHAKA_TEAMS_EVENT_'.$k.'='.$v);
 set_setting('publishing.'.$service.'.client_id','00000000-0000-4000-8000-000000000321');
 set_setting('publishing.'.$service.'.client_secret','fixture-teams-event-app-secret',true);
 publishing_save_observed_connection($service,['access_token'=>'fixture-teams-notice-read-token','expires_at'=>time()+3600],mart_services()[$service]['scopes'],['id'=>$organizer,'name'=>'Fixture organizer','resources'=>[['id'=>$organizer,'name'=>'Fixture','type'=>'personal_meeting_account']]],$uid);
 publishing_confirm_connection($service,$organizer,$uid);
 $cfg=teams_notice_config();$auth=['action'=>'teams-authorize','meeting'=>$meeting,'subscription'=>$subscription,'entity'=>'goblis-foundation','confirm'=>'1'];
 px(fn()=>teams_notice_change($uid,array_replace($auth,['confirm'=>'0']),$eventClock));px(fn()=>teams_notice_change($uid,array_replace($auth,['entity'=>'unassigned']),$eventClock));px(fn()=>teams_notice_change($uid,array_replace($auth,['meeting'=>'other-meeting']),$eventClock));px(fn()=>teams_notice_change($uid+1,$auth,$eventClock));
 putenv('WAITHAKA_TEAMS_EVENT_TENANT=44444444-4444-4444-4444-444444444444');try{px(fn()=>teams_notice_change($uid,$auth,$eventClock));}finally{putenv('WAITHAKA_TEAMS_EVENT_TENANT='.$tenant);}
 $r=teams_notice_change($uid,$auth,$eventClock);
 px(fn()=>teams_notice_change($uid,$auth,$eventClock));
 $eventResource=teams_notice_resource($cfg,'fixture-transcript-notified');
 $event=['subscriptionId'=>$subscription,'tenantId'=>$tenant,'clientState'=>$secret,'subscriptionExpirationDateTime'=>$expiry,'changeType'=>'created','resource'=>$eventResource,'resourceData'=>['id'=>'fixture-transcript-notified','@odata.type'=>'#Microsoft.Graph.callTranscript','@odata.id'=>$eventResource]];
 $lifecycle=array_intersect_key($event,array_flip(['subscriptionId','tenantId','clientState','subscriptionExpirationDateTime']))+['lifecycleEvent'=>'reauthorizationRequired'];
 $deliver=static fn(array $batch,int $at)=>teams_notice_receive(json_encode(['value'=>$batch],JSON_THROW_ON_ERROR),$at);
 $watchesBefore=mart_watch_rows($uid);$retentionBefore=mart_retention_rows($uid);
 foreach(['subscriptionId'=>'44444444-4444-4444-4444-444444444444','tenantId'=>'44444444-4444-4444-4444-444444444444','clientState'=>'wrong-secret','resource'=>'users/other','subscriptionExpirationDateTime'=>gmdate('c',$eventClock+3500)]as$k=>$v)$deliver([array_replace($event,[$k=>$v])],$eventClock);
 set_setting('publishing.'.$service.'.client_secret','fixture-rotated-teams-app-secret',true);
 try{$deliver([$event],$eventClock);}finally{set_setting('publishing.'.$service.'.client_secret','fixture-teams-event-app-secret',true);}
 putenv('WAITHAKA_TEAMS_EVENT_SECRET='.str_repeat('b',64));
 try{$deliver([array_replace($event,['clientState'=>str_repeat('b',64)])],$eventClock);}finally{putenv('WAITHAKA_TEAMS_EVENT_SECRET='.$secret);}
 pd(teams_notice_rows($uid)[$r['id']]['state']==='authorized','Wrong subscription, tenant, secret, resource, expiry or changed grant retains nothing');
 pd($deliver([$event,array_replace($event,['encryptedContent'=>[]])],$eventClock)===400&&teams_notice_rows($uid)[$r['id']]['receipt']===null,'Invalid rich batch cannot partially persist valid first item');
 pd($deliver([$event],$eventClock+3600)===202&&teams_notice_rows($uid)[$r['id']]['receipt']===null,'Expired authorization receives nothing');
 pd($deliver([$lifecycle],$eventClock)===202&&teams_notice_rows($uid)[$r['id']]['lifecycle']['reauthorizationRequired']===$eventClock,'Reauthorization warning retained without changing subscription');
 pd($deliver([$event],$eventClock+1)===202,'Matching basic transcript notice accepted');
 $receipt=teams_notice_rows($uid)[$r['id']];$deliver([$event,$lifecycle],$eventClock+2);
 pd($receipt['state']==='received'&&$receipt['receipt']['transcript']==='fixture-transcript-notified'&&$receipt['entity']==='goblis-foundation'&&teams_notice_rows($uid)[$r['id']]===$receipt,'Duplicate delivery cannot alter receipt or lifecycle notice');
 $saved=json_encode(teams_notice_rows($uid));
 pd(!str_contains($saved,$secret)&&!str_contains($saved,$join)&&!str_contains($saved,'fixture-teams-notice-read-token')&&mart_watch_rows($uid)===$watchesBefore&&mart_retention_rows($uid)===$retentionBefore,'No secret, join link, provider token, watch change or retention authorization stored in receipt');
 $review=['id'=>$r['id'],'version'=>(string)$receipt['version'],'confirm'=>'1'];$calls=0;$mode='ready';
 $token=static fn($c)=>'fixture-teams-notice-read-token';
 $read=static function($method,$url,$headers)use(&$calls,&$mode,$organizer,$join,$meeting,$eventClock){
  $calls++;pd($method==='GET'&&$headers===['Authorization: Bearer fixture-teams-notice-read-token'],'Fresh metadata uses only original delegated grant');
  if($url==='https://graph.microsoft.com/v1.0/me?$select=id')return ['data'=>['id'=>$organizer]];
  if(str_starts_with($url,'https://graph.microsoft.com/v1.0/me/onlineMeetings?')){
   parse_str(parse_url($url,PHP_URL_QUERY),$q);pd($q['$filter']==="JoinWebUrl eq '".$join."'",'Exact configured participant link is a filter, not a fetched URL');
   return ['data'=>['value'=>[['id'=>$mode==='wrong-meeting'?'other-meeting':$meeting,'joinWebUrl'=>$join,'subject'=>'Synthetic Teams meeting']]]];
  }
  if($url==='https://graph.microsoft.com/v1.0/me/onlineMeetings/'.$meeting.'/transcripts'||$url==='https://graph.microsoft.com/v1.0/me/onlineMeetings/other-meeting/transcripts'){
   $mid=$mode==='wrong-meeting'?'other-meeting':$meeting;
   $rows=[['id'=>'unrelated-transcript','meetingId'=>$mid,'createdDateTime'=>gmdate('c',$eventClock)]];
   if($mode!=='missing')$rows[]=['id'=>'fixture-transcript-notified','meetingId'=>$mid,'createdDateTime'=>gmdate('c',$mode==='old'?$eventClock-100:$eventClock),'transcriptContentUrl'=>'https://evil.invalid/never-follow'];
   return ['data'=>['value'=>$rows]];
  }
  throw new LogicException('Unexpected Graph request.');
 };
 px(fn()=>teams_notice_review($uid,array_replace($review,['confirm'=>'0']),$read,$token));px(fn()=>teams_notice_review($uid,$review));px(fn()=>teams_notice_review($uid+1,$review,$read,$token));
 pd($calls===0,'No provider contact without separate review');
 $priorPreview=comm_get(mart_stage_key($service,$uid),[]);
 foreach(['missing','wrong-meeting','old']as$failure){$mode=$failure;px(fn()=>teams_notice_review($uid,$review,$read,$token));pd(comm_get(mart_stage_key($service,$uid),[])===$priorPreview,'Missing, wrong meeting or old transcript cannot replace prior preview');}
 $mode='ready';$result=teams_notice_review($uid,$review,$read,$token);
 pd($result['meeting']===$meeting&&$result['watch_entity']==='goblis-foundation'&&count($result['rows'])===1&&reset($result['rows'])['id']==='fixture-transcript-notified'&&$calls===12&&comm_get(mart_stage_key($service,$uid))===$result,'Only exact current transcript within consent window staged; no content read');
 // Local pause keeps original receipt reviewable but stops new lifecycle intake.
 $paused=teams_notice_change($uid,['action'=>'teams-pause','id'=>$r['id'],'version'=>(string)$receipt['version'],'confirm'=>'1'],$eventClock+3);
 $deliver([array_replace($lifecycle,['lifecycleEvent'=>'missed'])],$eventClock+4);
 pd($paused['state']==='paused'&&$paused['receipt']===$receipt['receipt']&&teams_notice_rows($uid)[$r['id']]===$paused,'Local pause preserves original receipt and stops further delivery');
 // A new distinct subscription requires separate local authorization.
 $newId='55555555-5555-5555-5555-555555555555';$newSecret=str_repeat('c',64);
 putenv('WAITHAKA_TEAMS_EVENT_SUBSCRIPTION='.$newId);putenv('WAITHAKA_TEAMS_EVENT_SECRET='.$newSecret);
 $new=teams_notice_change($uid,array_replace($auth,['subscription'=>$newId]),$eventClock+5);
 $newLife=array_replace($lifecycle,['subscriptionId'=>$newId,'clientState'=>$newSecret,'lifecycleEvent'=>'subscriptionRemoved']);
 $newEvent=array_replace($event,['subscriptionId'=>$newId,'clientState'=>$newSecret]);
 $deliver([$newEvent,$newLife],$eventClock+6);$removed=teams_notice_rows($uid)[$new['id']];
 pd(isset($removed['lifecycle']['subscriptionRemoved'])&&$removed['receipt']===null,'Removal in same batch stops new receipt');
 $deliver([$newEvent],$eventClock+7);pd(teams_notice_rows($uid)[$new['id']]===$removed,'Removed subscription cannot resume automatically');
}finally{
 foreach($teamsEventEnv as$k=>$v)putenv($v===false?'WAITHAKA_TEAMS_EVENT_'.$k:'WAITHAKA_TEAMS_EVENT_'.$k.'='.$v);
 comm_put('config',$teamsEventPrior);
 foreach(['communication.'.teams_notice_key($uid),'communication.'.mart_stage_key('meetings_microsoft_transcripts',$uid),'publishing.meetings_microsoft_transcripts.client_id','publishing.meetings_microsoft_transcripts.client_secret']as$k)db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute([$k]);
 db()->prepare('DELETE FROM publishing_connections WHERE service=?')->execute(['meetings_microsoft_transcripts']);
}
pd((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===0,'Teams event fixtures create no correspondence');
echo "PASS: finite Graph event consent, tenant and secret binding, lifecycle warnings, no replay, exact fresh metadata and manual recovery.\n";
