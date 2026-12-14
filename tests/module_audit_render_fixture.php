<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||count($argv)!==2)exit(2);
set_error_handler(static function(int $severity,string $message,string $file,int $line):never{throw new ErrorException($message,0,$severity,$file,$line);});
$out=realpath($argv[1]);if(!$out||!str_starts_with($out,sys_get_temp_dir().'/')&&!str_starts_with($out,(string)getenv('RUNNER_TEMP').'/'))throw new RuntimeException('Use a disposable fixture directory.');
$CONFIG=['app_env'=>'testing','base_url'=>'http://127.0.0.1:8125','timezone'=>'Africa/Nairobi','app_key'=>'isolated-fixture-only'];$APP_INSTALLED=false;$_SESSION=[];$_GET=[];$_SERVER['REQUEST_URI']='/write/login';
foreach(['functions','reader','planner','workspace_reports','impact','reconciliation_register','google_actions','youtube_actions','writer_auth','writer_auth_providers','experience_workflows','activation_centre']as$m)require_once dirname(__DIR__).'/app/'.$m.'.php';
// Replace only persistence in this isolated renderer. All templates and CSS are production files.
function comm_get(string $key,array $default=[]):array{return $default;}
function comm_records(string $key,int $limit=2000):array{return [];}
function publishing_callback_url(string $service):string{return 'https://example.invalid/write/connections/callback/'.$service;}
function publishing_client(string $provider):array{return ['client_id'=>'synthetic-client','client_secret'=>'synthetic-secret'];}
function publishing_connection(string $service):?array{return null;}
function comm_config():array{return ['owner'=>7];}
function comm_zone(mixed $zone):DateTimeZone{return new DateTimeZone($zone);}
function comm_date(mixed $date):string{return $date;}
function ma_render(string $view,array $data=[]):string{extract($data,EXTR_SKIP);ob_start();include dirname(__DIR__).'/views/write/'.$view.'.php';return (string)ob_get_clean();}
function ma_page(string $view,array $data=[],bool $workspace=true):string{$content=ma_render($view,$data);$page=ma_render('layout',['content'=>$content,'writeTitle'=>'Isolated module fixture','writerShellUser'=>$workspace?['id'=>7,'name'=>'Synthetic owner','email'=>'fixture@example.invalid']:null]);return $workspace?str_replace('class="workspace-guest"','class="workspace-auth"',$page):$page;}
file_put_contents($out.'/module-login.html',ma_page('login',[],false));
$_SESSION['flash']=[['type'=>'error','message'=>'Email or password is incorrect.']];
file_put_contents($out.'/module-login-error.html',ma_page('login',['loginEmail'=>'fixture@example.invalid','trustDevice'=>false],false));
$_SERVER['REQUEST_URI']='/write/program';
file_put_contents($out.'/module-program.html',ma_page('program',['uid'=>1,'prefs'=>['timezone'=>'Africa/Nairobi'],'date'=>'2026-10-28','calendar'=>[],'rows'=>[],'mail'=>[],'error'=>'','edit'=>null,'stage'=>null]));
$_SERVER['REQUEST_URI']='/write/desk';
foreach([false,true]as$billing)file_put_contents($out.'/module-desk-'.(int)$billing.'.html',ma_page('desk_index',['billing'=>$billing,'items'=>[],'orders'=>[]]));
$_SERVER['REQUEST_URI']='/write/impact';file_put_contents($out.'/module-impact.html',ma_page('impact'));
$_SERVER['REQUEST_URI']='/write/reconciliation';file_put_contents($out.'/module-register.html',ma_page('reconciliation',['items'=>reconciliation_items()]));
$_SERVER['REQUEST_URI']='/write/newsletter/sender';file_put_contents($out.'/module-newsletter-sender.html',ma_page('newsletter_sender',['sender'=>['name'=>'Synthetic sender','from'=>'newsletter@example.invalid','reply_to'=>'','postal_address'=>''],'senderPostalValue'=>'','senderPostalVersion'=>0,'error'=>null]));
$_SERVER['REQUEST_URI']='/write/activation';file_put_contents($out.'/module-activation.html',ma_page('activation',['activationRows'=>activation_assess([]),'activationConnections'=>activation_connection_rows(['threads'=>'connected','signal'=>'assisted','google_health'=>'pending_confirmation','samsung_health'=>'imported']),'activationObservedAt'=>'2026-10-30T12:00:00+00:00','activationWorker'=>false,'activationWorkAreas'=>count(reconciliation_items()),'activationStreamInventory'=>reconciliation_stream_inventory(reconciliation_items(),reconciliation_issue_links(),array_column(activation_assess([]),'issue'))]));
$_SERVER['REQUEST_URI']='/write/google/actions';
$base=['part'=>'','record'=>null,'records'=>[],'values'=>[],'uid'=>7,'error'=>''];
file_put_contents($out.'/module-google-actions.html',ma_page('google_actions',$base));
file_put_contents($out.'/module-google-new.html',ma_page('google_actions',array_replace($base,['part'=>'new','values'=>['kind'=>'sheet']])));
$record=['id'=>str_repeat('a',32),'state'=>'reviewed','kind'=>'sheet','title'=>'Selected table','text'=>"Name\tValue\nReviewed source\t=literal text",'account_name'=>'Synthetic fixture account','destination'=>'My Drive','due'=>'','version'=>2,'audit'=>[['state'=>'draft','at'=>1793193600]]];
file_put_contents($out.'/module-google-review.html',ma_page('google_actions',array_replace($base,['part'=>$record['id'],'record'=>$record])));
file_put_contents($out.'/module-google-sync.html',ma_page('google_calendar_sync',['config'=>['enabled'=>true,'push'=>false],'rows'=>[['account'=>'Verified owner · owner@example.invalid','calendar'=>'Owner calendar','observed'=>1793188800,'attempted'=>1793188800,'retry_at'=>0,'mode'=>'full','count'=>2,'error'=>'','push_error'=>'','expires'=>0],['account'=>'Second account · second@example.invalid','calendar'=>'Calendar awaiting review','observed'=>0,'attempted'=>1793188800,'retry_at'=>1793190600,'mode'=>'Not checked','count'=>0,'error'=>'Google rejected access renewal (HTTP 400). Review this account’s Google authorization and application settings. Any previous snapshot remains stale.','push_error'=>'','expires'=>0]],'error'=>'']));
$_SERVER['REQUEST_URI']='/write/google/meet';
$meetBase=['record'=>null,'discovery'=>null,'selection'=>null,'error'=>'','connected'=>null,'records'=>[]];
file_put_contents($out.'/module-google-meet.html',ma_page('google_meet',$meetBase));
$meetArtifact=['name'=>'conferenceRecords/synthetic-meeting/transcripts/synthetic-transcript','kind'=>'transcript','state'=>'FILE_GENERATED','start'=>'2026-10-29T10:00:00Z','end'=>'2026-10-29T11:00:00Z','url'=>'https://docs.google.com/document/d/synthetic-doc/edit'];
$meetSelection=['account'=>'Synthetic account · owner@example.invalid','conference'=>'conferenceRecords/synthetic-meeting','fingerprint'=>str_repeat('f',64),'artifacts'=>[$meetArtifact]];
file_put_contents($out.'/module-google-meet-select.html',ma_page('google_meet',array_replace($meetBase,['selection'=>$meetSelection])));
$meetRecord=['id'=>str_repeat('c',64),'owner'=>7,'account'=>'Synthetic account · owner@example.invalid','imported_at'=>1793268000,'artifact'=>$meetArtifact,'entries'=>[['speaker'=>1,'text'=>'<script>Literal untrusted transcript content</script> '.str_repeat('longunbrokenword',30),'start'=>'2026-10-29T10:00:00Z','end'=>'2026-10-29T10:00:10Z']]];
file_put_contents($out.'/module-google-meet-saved.html',ma_page('google_meet',array_replace($meetBase,['record'=>$meetRecord,'records'=>[$meetRecord]])));
$_SERVER['REQUEST_URI']='/write/verify';
file_put_contents($out.'/module-verify.html',ma_page('verify_login',['challenge'=>['uid'=>7,'email'=>'fixture@example.invalid','method'=>'email','delivery'=>'accepted','link_identity'=>[]],'error'=>''],false));
$_SERVER['REQUEST_URI']='/write/security/sign-in';
file_put_contents($out.'/module-auth-settings.html',ma_page('sign_in_security',['user'=>['id'=>7,'email'=>'fixture@example.invalid'],'uid'=>7,'error'=>'','factors'=>[],'setup'=>[],'phoneSetup'=>[],'codes'=>[],'identities'=>[]]));
$_SERVER['REQUEST_URI']='/write/control-centre';file_put_contents($out.'/module-directory.html',ma_page('control_centre',['counts'=>['Draft articles'=>3,'Open conversations'=>2,'Awaiting review'=>null,'Published articles'=>12]]));
echo "Rendered seventeen isolated module fixtures with no database or provider access.\n";

// Production YouTube templates with synthetic channel/content only. No provider calls.
$ytaBase=['uid'=>7,'part'=>'','record'=>null,'records'=>[],'values'=>[],'assets'=>[],'error'=>''];
file_put_contents($out.'/module-youtube.html',ma_page('youtube_actions',$ytaBase));
foreach(array_keys(yta_types())as$kind){
 $values=['kind'=>$kind,'privacy'=>'private','draft'=>'1'];
 $assets=[['id'=>9,'title'=>'Synthetic thumbnail','mime'=>'image/png','bytes'=>100]];
 file_put_contents($out.'/module-youtube-'.$kind.'.html',ma_page('youtube_actions',array_replace($ytaBase,['part'=>'new','values'=>$values,'assets'=>$assets])));
}
$ytaRecord=['id'=>str_repeat('b',32),'owner'=>7,'kind'=>'moderate','title'=>'Review comment','account'=>'fixture@example.invalid','channel'=>'UC'.str_repeat('a',22),'state'=>'reviewed','version'=>2,'created_at'=>time(),'source'=>['comment'=>['id'=>'Ug.fixture','text'=>'<script>Literal untrusted comment</script>','moderation'=>'heldForReview']],'payload'=>['comment'=>'Ug.fixture','moderation'=>'rejected'],'audit'=>[['at'=>time(),'state'=>'draft'],['at'=>time(),'state'=>'reviewed']]];
file_put_contents($out.'/module-youtube-review.html',ma_page('youtube_actions',array_replace($ytaBase,['part'=>$ytaRecord['id'],'record'=>$ytaRecord])));
$ytaRecord['kind']='caption';$ytaRecord['source']=['video'=>['id'=>'video_12345','title'=>'Synthetic video','privacy'=>'private']];$ytaRecord['payload']=['video'=>'video_12345','name'=>'English','language'=>'en-KE','draft'=>true,'text'=>"1\n00:00:01,000 --> 00:00:03,000\nLiteral <caption> text."];$ytaRecord['state']='unknown';$ytaRecord['remote_id']='known-caption';$ytaRecord['outcome']='Processing is not yet verified. Recheck this known track; do not upload another.';
file_put_contents($out.'/module-youtube-pending.html',ma_page('youtube_actions',array_replace($ytaBase,['part'=>$ytaRecord['id'],'record'=>$ytaRecord])));

foreach([false,true]as$confirmed){
 $v=['instagram_share_to_feed'=>$confirmed,'instagram_settings_confirmed'=>$confirmed];
 $content='<link rel="stylesheet" href="/assets/css/publishing.css"><main class="write-main pub-main"><h1>Instagram Reel settings</h1><form>'.ma_render('partials_instagram_reel_settings',compact('v')).'</form></main>';
 $html=ma_render('layout',['content'=>$content,'writeTitle'=>'Synthetic Reel fixture','writerShellUser'=>['id'=>7,'name'=>'Synthetic owner','email'=>'fixture@example.invalid']]);
 file_put_contents($out.'/module-instagram-reel-'.($confirmed?'confirmed':'new').'.html',str_replace('class="workspace-guest"','class="workspace-auth"',$html));
}

// Real six-channel composer template; only account/persistence data is synthetic.
foreach(['publishing_studio','publishing_automation','social_options']as$m)require_once dirname(__DIR__).'/app/'.$m.'.php';
$channels=[];$draft=['title'=>'A considered idea','source_post_id'=>null,'source_url'=>'https://www.waithakandegwa.com/my-thoughts/example','notes'=>'Private fixture notes','variants'=>[]];
foreach(array_keys(publishing_networks())as$slug){
 $channels[]=['id'=>count($channels)+1,'slug'=>$slug,'name'=>$slug==='x'?'X':ucfirst($slug),'delivery_method'=>'manual','account_type'=>$slug==='facebook'?'professional_profile':'professional','profile_url'=>'https://example.invalid/profile'];
 $draft['variants'][$slug]=['enabled'=>false,'text'=>'<img src=x onerror=alert(1)> Literal preview','media_asset_id'=>0,'media_url'=>'','media_type'=>'image','alt_text'=>'','title'=>'Fixture title','format'=>$slug==='youtube'?'video':'post','privacy'=>'private','platform_options'=>[],'made_for_kids'=>false,'ai_generated'=>false,'notify_subscribers'=>false,'instagram_settings_confirmed'=>false,'instagram_share_to_feed'=>false,'video_settings_confirmed'=>false,'audience'=>'public'];
}
$_SERVER['REQUEST_URI']='/write/publishing/new';
file_put_contents($out.'/module-publishing-studio.html',ma_page('publishing_editor',['package'=>null,'draft'=>$draft,'channels'=>$channels,'jobs'=>[],'revision'=>null,'events'=>[]]));

$_SERVER['REQUEST_URI']='/write/publishing';
file_put_contents($out.'/module-publishing-overview.html',ma_page('publishing',['packages'=>[],'channels'=>$channels,'jobs'=>[],
 'deliveryCounts'=>['attention'=>0,'processing'=>0,'scheduled'=>0,'published'=>0,'cancelled'=>0],
 'deliveryFilters'=>['delivery'=>'processing','channel'=>'x','page'=>1],'deliveryTotal'=>0,'deliveryPages'=>1]));

$content='<link rel="stylesheet" href="/assets/css/publishing.css"><main class="write-main pub-main"><h1>Community destinations</h1><div class="pub-grid">';
foreach(['telegram','discord','signal']as$service){
 $connection=['display_name'=>'Synthetic destination','credentials_encrypted'=>'NEVER_RENDER_SECRET'];$status='pending_confirmation';$metadata=$service==='signal'?['owner_declared'=>true]:[];$resources=[['id'=>'fixture-destination','name'=>'Synthetic exact destination']];$definition=['name'=>ucfirst($service),'description'=>'Isolated setup fixture. No provider request.'];
 $content.=ma_render('integration_community',compact('service','connection','status','metadata','resources','definition'));
}
$content.='</div></main>';$html=ma_render('layout',['content'=>$content,'writeTitle'=>'Community setup fixture','writerShellUser'=>['id'=>7,'name'=>'Synthetic owner','email'=>'fixture@example.invalid']]);file_put_contents($out.'/module-community-settings.html',str_replace('class="workspace-guest"','class="workspace-auth"',$html));

require_once dirname(__DIR__).'/app/workspace_home.php';
$_SERVER['REQUEST_URI']='/write';
$fixturePosts=[];
foreach(range(1,20)as$i)$fixturePosts[]=['id'=>$i,'title'=>'Synthetic article '.$i,'standfirst'=>'Private draft summary','status'=>$i===2?'scheduled':($i===3?'published':'draft'),'_is_public'=>$i===3,'published_at'=>$i===2?'2099-01-01 10:00:00':'2026-01-01 10:00:00','slug'=>'synthetic-'.$i,'updated_at'=>'2026-10-30 10:00:00','category_name'=>'Enterprise','is_selected'=>$i===3,'_has_draft'=>$i===3];
$dashBase=['can_communicate'=>true,'is_owner'=>true,'open'=>2,'overdue'=>1,'devices'=>0,'activities'=>[['title'=>'Synthetic earlier activity','start'=>1793347200,'end'=>1793350800,'source'=>'program','status'=>'planned','phase'=>'earlier'],['title'=>'Synthetic next activity','start'=>1793350800,'end'=>1793354400,'source'=>'program','status'=>'planned','phase'=>'upcoming']],'active_total'=>2,'agenda_counts'=>['earlier'=>1,'now'=>0,'upcoming'=>1],'completed'=>[['title'=>'Synthetic completed activity','status'=>'completed']],'completed_total'=>1,'reminder_sequence'=>'paired','reminder_enabled'=>false,'timezone'=>'Africa/Nairobi','calendar_observed'=>null,'observed_at'=>1793350800,'commitments_open'=>2,'commitments_due'=>1,'projects_active'=>1,'documents_review'=>2,'commitment_queue'=>[['id'=>str_repeat('a',32),'title'=>'Synthetic urgent commitment','entity'=>'personal','due'=>'2026-10-30','timezone'=>'Africa/Nairobi','deadline'=>'overdue']],'followup_critical'=>1,'native_projects'=>[['id'=>str_repeat('a',32),'title'=>'Synthetic linked native project','url'=>'https://chatgpt.com/g/g-p-'.str_repeat('a',32).'/project','entity'=>'personal','pinned'=>true,'workspace'=>'Synthetic workspace','link_state'=>'linked','local_project'=>str_repeat('b',32)],['id'=>str_repeat('c',32),'title'=>'Synthetic unlinked native project','url'=>'https://chatgpt.com/g/g-p-'.str_repeat('c',32).'/project','entity'=>'personal','pinned'=>false,'workspace'=>'Synthetic workspace','link_state'=>'unlinked','local_project'=>null]],'local_projects'=>[['id'=>str_repeat('b',32),'title'=>'Synthetic local project','entity'=>'personal','state'=>'active','due'=>'2026-12-30','updated'=>1]]];
foreach(['populated','empty','unknown','collaborator']as$variant){
 $dashboard=$dashBase;$posts=$variant==='empty'?[]:$fixturePosts;
 if($variant==='empty'){$dashboard['activities']=[];$dashboard['commitment_queue']=[];$dashboard['commitments_open']=0;$dashboard['commitments_due']=0;$dashboard['native_projects']=[];$dashboard['local_projects']=[];}
 if($variant==='unknown')foreach(['activities','devices','open','overdue','commitments_open','commitments_due','projects_active','documents_review','commitment_queue','followup_critical','native_projects','local_projects']as$key)$dashboard[$key]=null;
 if($variant==='collaborator'){$dashboard['can_communicate']=false;$dashboard['is_owner']=false;$dashboard['native_projects']=[];$dashboard['local_projects']=[];}
 file_put_contents($out.'/module-dashboard-'.$variant.'.html',ma_page('dashboard',['posts'=>$posts,'counts'=>['draft'=>18,'published'=>1,'scheduled'=>1,'selected'=>1,'total'=>20],'workspace'=>['scheduled'=>0,'connected'=>0,'attention'=>0],'dashboard'=>$dashboard,'libraryPage'=>1,'libraryQuery'=>'']));
}

$_SERVER['REQUEST_URI']='/write/articles';
file_put_contents($out.'/module-articles.html',ma_page('articles',['posts'=>$fixturePosts,'counts'=>['draft'=>18,'published'=>1,'scheduled'=>1,'selected'=>1,'total'=>20],'workspace'=>['scheduled'=>0,'connected'=>0,'attention'=>0],'libraryPage'=>1,'libraryQuery'=>'']));

require_once dirname(__DIR__).'/app/activity_routes.php';
$_SERVER['REQUEST_URI']='/write/activity';
foreach(['week','year','empty']as$variant){
 $source=$variant==='year'?'google_health':'health_connect';$fixtureYear=$variant==='year'?'2025':'2026';$range=fitness_range(['period'=>$variant==='year'?'year':'week','anchor'=>$fixtureYear.'-01-07']);$rows=[];
 foreach([7,8]as$i)$rows[]=fitness_row(['id'=>'fixture-'.$i,'title'=>'Synthetic walk '.$i,'type'=>'Walking','start_time'=>$fixtureYear.'-01-0'.$i.'T03:00:00Z','end_time'=>$fixtureYear.'-01-0'.$i.'T04:00:00Z','duration_seconds'=>3000,'distance_m'=>5000,'steps'=>6000,'origin'=>'com.sec.android.app.shealth'],$source);
 $report=$variant==='empty'?null:fitness_report($rows,$range,$source);$targets=['owner'=>7,'version'=>0,'periods'=>[]];$targetValues=['activities'=>4,'active_minutes'=>150,'distance_km'=>20,'steps'=>24000];$stage=[];
 if($variant==='empty')$stage=['owner'=>7,'source'=>'health_connect','rows'=>$rows,'revision'=>'fixture-preview','mode'=>'merge'];
 file_put_contents($out.'/module-activity-'.$variant.'.html',ma_page('activity',compact('source','range','report','targets','targetValues','stage')+['grants'=>['google_health'=>['identity'=>'fixture-health','status'=>'pending_confirmation'],'strava'=>['identity'=>'7','status'=>'connected']],'configured'=>['google_health'=>true,'strava'=>true],'canConfigure'=>true,'error'=>'','notice'=>'','complete'=>true,'observed'=>time(),'metric'=>'activities','local'=>['health_connect'=>['count'=>2,'observed'=>time()],'samsung_health'=>null,'google_fit'=>null]]));
}

// Renamed Google identity controls use a real template and synthetic account only.
foreach(['providers/http','studio','google_workspace']as$m)require_once dirname(__DIR__).'/app/'.$m.'.php';
$_SERVER['REQUEST_URI']='/write/google';
file_put_contents($out.'/module-google-workspace.html',ma_page('google_workspace',['accounts'=>[['id'=>8,'display_name'=>'Synthetic owner · fixture@old.example.invalid','status'=>'connected','verified_at'=>'2026-10-30 12:00:00','credentials_encrypted'=>'synthetic-fixture-only','calendars_json'=>json_encode([['id'=>'synthetic-calendar','name'=>'Synthetic calendar','timezone'=>'Africa/Nairobi','access'=>'owner']]),'selected_json'=>json_encode(['synthetic-calendar'])]],'health'=>[],'result'=>null,'agenda'=>null,'searchReview'=>null,'draft'=>null,'error'=>'','input'=>'','mode'=>'outline']));

// Search-review schedule fixtures contain public editorial URLs and aggregate sample metrics only.
require_once dirname(__DIR__).'/app/search_review_schedule.php';
$_SERVER['REQUEST_URI']='/write/google/search-reviews';
$srsBase=['target'=>['account'=>'Synthetic Search Console owner','property'=>'sc-domain:example.invalid','fingerprint'=>str_repeat('a',64)],'schedule'=>srs_defaults(),'reports'=>[],'connectionMatches'=>false,'error'=>'','notice'=>''];
file_put_contents($out.'/module-search-reviews-empty.html',ma_page('search_reviews',$srsBase));
$srsReport=['current'=>['start'=>'2026-10-01','end'=>'2026-10-28'],'previous'=>['start'=>'2026-09-03','end'=>'2026-09-30'],'observed_at'=>'2026-11-01T00:00:00Z','current_sample'=>20,'previous_sample'=>15,'note'=>'Top-row samples only; missing data is unavailable, never zero.','rows'=>[['page'=>'https://www.waithakandegwa.com/my-thoughts/'.str_repeat('long-title-',15),'signal'=>'Clicks declined','clicks'=>15,'prior_clicks'=>40,'reason'=>'Review search intent and indexing. No cause is assumed.']]];
file_put_contents($out.'/module-search-reviews-saved.html',ma_page('search_reviews',array_replace($srsBase,['schedule'=>array_replace(srs_defaults(),['enabled'=>true,'state'=>'completed','next_at'=>1794168000]),'reports'=>[$srsReport],'connectionMatches'=>true])));

$_SERVER['REQUEST_URI']='/write/new';
file_put_contents($out.'/module-article-editor.html',ma_page('editor',['post'=>['title'=>'Synthetic editor article','article_groups_json'=>'["personal-experiences"]','content_html'=>'<p>Original synthetic body.</p>'],'categories'=>[['id'=>1,'name'=>'Innovation','slug'=>'innovation']]]));
// Match a saved Portal draft, including the real form's repeated action-named buttons.
$_SERVER['REQUEST_URI']='/portal/edit/42';
file_put_contents($out.'/module-article-editor-saved.html',ma_page('editor',['post'=>['id'=>42,'category_id'=>1,'_draft_version'=>3,'title'=>'Synthetic saved article','content_html'=>'<p>Original synthetic draft.</p>'],'categories'=>[['id'=>1,'name'=>'Innovation','slug'=>'innovation']]]));


// Travel inputs rendered with synthetic availability only; no real booking or calendar.
require_once dirname(__DIR__).'/app/booking_blocks.php';
$blockFixture=['timezone'=>'Africa/Nairobi','buffer'=>15,'travel_blocks'=>booking_blocks_parse([['start'=>'2099-11-05T09:00','end'=>'2099-11-05T12:00','timezone'=>'Africa/Nairobi']])];
$blockBookings=[['id'=>str_repeat('a',32),'type'=>'intro','status'=>'confirmed','start'=>strtotime('2099-11-05T05:55:00Z'),'end'=>strtotime('2099-11-05T06:05:00Z'),'email'=>'PRIVATE_FIXTURE_EMAIL','agenda'=>'PRIVATE_FIXTURE_AGENDA']];
$blockContent='<main class="write-main comm-main"><h1>Booking availability</h1><section class="comm-panel"><form method="post">'.ma_render('booking_blocks',['cfg'=>$blockFixture,'error'=>'','bookings'=>$blockBookings]).'<button>Save availability</button></form></section></main>';
file_put_contents($out.'/module-booking-blocks.html',ma_render('layout',['content'=>$blockContent,'writeTitle'=>'Booking availability','writerShellUser'=>['id'=>7,'name'=>'Synthetic owner','email'=>'fixture@example.invalid']]));
