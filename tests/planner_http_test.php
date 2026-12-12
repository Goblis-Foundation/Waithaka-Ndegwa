<?php
declare(strict_types=1);

/** Real private/public forms on the runner's guarded local server. No external calls. */
function rh_env(string $primary, string $fallback): string|false { $v = getenv($primary); return $v !== false ? $v : getenv($fallback); }
$base = rtrim((string)rh_env('TEST_BASE_URL', 'WK_TEST_BASE_URL'), '/'); $parts = parse_url($base);
$host = rh_env('DB_HOST', 'WK_TEST_DB_HOST'); $port = rh_env('DB_PORT', 'WK_TEST_DB_PORT'); $name = rh_env('DB_DATABASE', 'WK_TEST_DB_NAME'); $user = rh_env('DB_USERNAME', 'WK_TEST_DB_USER'); $pass = rh_env('DB_PASSWORD', 'WK_TEST_DB_PASS');
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || getenv('WK_TEST_ALLOW_WRITES') !== '1' || !is_string($name) || !preg_match('/^waithaka_test_[a-z0-9_]+_test$/D', $name) || !in_array($host, ['127.0.0.1', '::1'], true) || !is_string($port) || !ctype_digit($port) || (int)$port < 1 || (int)$port > 65535 || !is_string($user) || $user === '' || !is_string($pass) || ($parts['scheme'] ?? '') !== 'http' || ($parts['host'] ?? '') !== '127.0.0.1' || !isset($parts['port']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || !in_array($parts['path'] ?? '', ['', '/'], true)) { fwrite(STDERR, "Use explicit isolated testing DB_* credentials and TEST_BASE_URL=http://127.0.0.1:<port>.\n"); exit(2); }
$CONFIG = ['app_env' => 'testing', 'app_key' => getenv('APP_KEY') ?: 'local-test-key-not-for-production-use', 'base_url' => $base, 'timezone' => 'Africa/Nairobi', 'mail' => ['transport' => 'disabled'], 'db' => ['host' => $host, 'port' => (int)$port, 'name' => $name, 'user' => $user, 'pass' => $pass, 'charset' => 'utf8mb4']];
$APP_INSTALLED = true; date_default_timezone_set('Africa/Nairobi');
foreach (['functions', 'journeys', 'operations', 'newsletter', 'reader','founder_stories'] as $module) require_once __DIR__.'/../app/'.$module.'.php';

require_once dirname(__DIR__).'/app/communication.php';
require_once dirname(__DIR__).'/app/portfolio.php';
require_once dirname(__DIR__).'/app/executive_projects.php';
require_once dirname(__DIR__).'/app/executive_ai.php';
require_once dirname(__DIR__).'/app/article_studio.php';
require_once dirname(__DIR__).'/app/field_operations.php';
require_once dirname(__DIR__).'/app/speeches.php';
require_once dirname(__DIR__).'/app/letters.php';
require_once dirname(__DIR__).'/app/knowledge.php';
require_once dirname(__DIR__).'/app/custom_jobs.php';
$jar=tempnam(sys_get_temp_dir(),'wk-program-http-');if($jar===false)throw new RuntimeException('Cannot allocate fixture jar.');$sessionIds=[];$actor=0;$checks=0;
function ph_check(bool $ok,string $why):void{global $checks;if(!$ok)throw new RuntimeException($why);$checks++;}
function ph_request(string $path,?array $fields=null):array{
 global $base,$jar,$sessionIds;if(!preg_match('~^/write(?:/|\?|$)~',$path)||preg_match('/[\r\n]/',$path))throw new RuntimeException('Only loopback Writer routes allowed.');
 $headers=[];$ch=curl_init($base.$path);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_HTTP,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>15,CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar,CURLOPT_HEADERFUNCTION=>static function($c,string $line)use(&$headers,&$sessionIds):int{$pair=explode(':',$line,2);if(count($pair)===2){$key=strtolower(trim($pair[0]));$headers[$key]=trim($pair[1]);if($key==='set-cookie'&&preg_match('/^PHPSESSID=([A-Za-z0-9,-]+)/',trim($pair[1]),$m))$sessionIds[$m[1]]=true;}return strlen($line);}]);
 if($fields!==null)curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($fields)]);
 $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);if($body===false)throw new RuntimeException('Loopback request failed.');return compact('body','status','headers');
}
function ph_form(string $body,string $action):array{
 $doc=new DOMDocument();@$doc->loadHTML($body,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($doc);$query=$action==='login'?'//form[@action="'.htmlspecialchars(url('/write/login'),ENT_QUOTES).'"]':'//form[.//input[@name="action" and @value="'.$action.'"]]';$form=$xp->query($query)->item(0);if(!$form)throw new RuntimeException('Fixture form not found: '.$action);$out=[];foreach($xp->query('.//input[@type="hidden"]',$form)as$input)$out[$input->getAttribute('name')]=$input->getAttribute('value');return $out;
}
function ph_expire_sessions():void{global $sessionIds;foreach(array_keys($sessionIds)as$id)db()->prepare('DELETE FROM app_sessions WHERE id=?')->execute([$id]);}
try{
 $email='program-http-'.bin2hex(random_bytes(8)).'@example.invalid';$password=bin2hex(random_bytes(20));db()->prepare('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)')->execute(['Program HTTP fixture',$email,password_hash($password,PASSWORD_DEFAULT)]);$actor=(int)db()->lastInsertId();
 ph_check(ph_request('/write/ai')['status']===302,'Anonymous AI Operations Centre is private');
 foreach(['/write/travel','/write/travel/output','/write/live-studio','/write/live-studio/output','/write/speeches','/write/speeches/output','/write/speeches/rehearse','/write/jobs','/write/jobs/output','/write/letters','/write/letters/output','/write/knowledge','/write/relationships']as$path)ph_check(ph_request($path)['status']===302,'Anonymous field operations remain private');
 ph_check(ph_request('/write/program')['status']===302,'Anonymous program is private');ph_check(ph_request('/write/chatgpt')['status']===302,'Anonymous ChatGPT directory is private');ph_check(ph_request('/write/continuity')['status']===302,'Anonymous continuity centre is private');ph_check(ph_request('/write/portfolio')['status']===302,'Anonymous portfolio is private');ph_check(ph_request('/write/program/calendar?id='.str_repeat('9',32))['status']===302,'Anonymous calendar export is private');ph_check(ph_request('/write/documents')['status']===302,'Anonymous document inbox is private');ph_check(ph_request('/write/meetings/workbench')['status']===302,'Anonymous meeting workbench is private');ph_check(ph_request('/write/meetings/artifacts')['status']===302,'Anonymous artifact workspace is private');ph_check(ph_request('/write/followups')['status']===302,'Anonymous commitment register is private');ph_check(ph_request('/write/projects')['status']===302,'Anonymous projects are private');ph_check(ph_request('/write/payment-review?id=1')['status']===302,'Anonymous payment review is private');ph_check(ph_request('/write/program/recurring')['status']===302,'Anonymous recurring register is private');ph_check(ph_request('/write/program/suggest?commitment='.str_repeat('9',32))['status']===302,'Anonymous work slot suggestions are private');
 $login=ph_request('/write/login');ph_check(ph_request('/write/login',ph_form($login['body'],'login')+['email'=>$email,'password'=>$password,'trust_device'=>'1'])['status']===302,'Remembered fixture sign-in');
 $page=ph_request('/write/program?date=2026-11-02');ph_check($page['status']===200&&(str_contains($page['body'],'Daily &amp; weekly program')||str_contains($page['body'],'Daily & weekly program')),'Daily program renders');ph_check(str_contains($page['headers']['cache-control']??'','no-store'),'Private program not cacheable');
 $save=ph_form($page['body'],'save');$save=array_replace($save,['title'=>'REVIEWED PRIVATE PROGRAM','start'=>'2026-11-02T09:00','end'=>'2026-11-02T09:30','timezone'=>'Africa/Nairobi','kind'=>'project','location'=>'Nairobi','reminder'=>'15']);
 ph_check(ph_request('/write/program?date=2026-11-02',$save)['status']===302,'Actual program form saves');$page=ph_request('/write/program/2026-11-02');ph_check($page['status']===200&&str_contains($page['body'],'REVIEWED PRIVATE PROGRAM'),'Dated program shows saved item');ph_check(str_contains($page['body'],'/write/program/2026-11-02'),'Printed reference keeps day');
 $programLines=[];$edited=[];for($i=1;$i<=100;$i++){$programLines[]='2026-11-02 | 10:00 | 10:30 | IMPORT FIXTURE '.$i.' | Fixture location';$edited[$i]=['title'=>'REVIEWED IMPORT '.$i,'start'=>'2026-11-02T10:00','end'=>'2026-11-02T10:30','location'=>'Fixture location','project'=>'Synthetic','notes'=>'Acceptance fixture only'];}
 $importFields=ph_form($page['body'],'save');$importFields['action']='import';$importFields['program_text']=implode("\n",$programLines);$import=ph_request('/write/program?date=2026-11-02',$importFields);
 ph_check($import['status']===200&&str_contains($import['body'],'Review before adding'),'Full bounded program preview renders');
 $confirm=ph_form($import['body'],'import_confirm');unset($confirm['program_complete']);$confirm['selected']=range(1,100);$confirm['rows']=$edited;
 $truncated=ph_request('/write/program?date=2026-11-02',$confirm);ph_check($truncated['status']===200&&str_contains($truncated['body'],'preview was truncated'),'Truncated submission is rejected');
 ph_check(count(comm_records('planner.item.'.$actor,5000))===1,'Truncated form creates no program items');
 $confirm['program_complete']='1';ph_check(ph_request('/write/program?date=2026-11-02',$confirm)['status']===302,'One hundred edited rows fit the real form parser');
 ph_check(count(comm_records('planner.item.'.$actor,5000))===101,'Every selected reviewed entry is saved');
 $page=ph_request('/write/program?date=2026-11-02');

 $notes=ph_request('/write/notes');ph_check($notes['status']===200&&str_contains($notes['body'],'Notes &amp; reports')||($notes['status']===200&&str_contains($notes['body'],'Notes & reports')),'Notes workspace renders');
 $noteForm=ph_form($notes['body'],'save');ph_check(ph_request('/write/notes',['action'=>'save','title'=>'No CSRF'])['status']===419,'Notes reject missing CSRF');
 $saved=ph_request('/write/notes',array_replace($noteForm,['title'=>'SYNTHETIC MEETING NOTE','date'=>'2026-11-02','notes'=>'Fixture discussion only','report'=>'Fixture draft report']));ph_check($saved['status']===302,'Private notes form saves');
 $notePath=parse_url($saved['headers']['location'],PHP_URL_PATH).'?'.parse_url($saved['headers']['location'],PHP_URL_QUERY);$notes=ph_request($notePath);ph_check(str_contains($notes['body'],'SYNTHETIC MEETING NOTE')&&str_contains($notes['body'],'draft'),'Saved notes and unreviewed report render');
 $generate=ph_form($notes['body'],'generate');$denied=ph_request($notePath,$generate+['provider'=>'openai']);ph_check($denied['status']===200&&str_contains($denied['body'],'Allow the selected notes'),'No AI call without explicit consent');
 $edit=ph_form($notes['body'],'save');$reviewed=ph_request($notePath,array_replace($edit,['title'=>'SYNTHETIC MEETING NOTE','date'=>'2026-11-02','notes'=>'Fixture discussion only','report'=>'Reviewed fixture report','approve_report'=>'1']));ph_check($reviewed['status']===302,'Report can be reviewed explicitly');
 parse_str((string)parse_url($notePath,PHP_URL_QUERY),$noteQuery);$report=ph_request('/write/notes/report/'.$noteQuery['id']);ph_check($report['status']===200&&str_contains($report['body'],'Reviewed fixture report')&&str_contains($report['body'],'data-document-qr'),'Report has a protected printed reference');
 $savedNote=comm_get('notes.'.$actor.'.'.$noteQuery['id']);ph_check((int)($savedNote['user']??0)===$actor&&($savedNote['id']??null)===$noteQuery['id'],'Report export uses the exact owned fixture');$noteOutput='/write/notes/report/'.$noteQuery['id'].'?version='.$savedNote['version'];$brandedNote=ph_request($noteOutput.'&format=txt');ph_check($brandedNote['status']===200&&str_contains($brandedNote['body'],'Waithaka Ndegwa')&&str_contains($brandedNote['body'],'Reviewed fixture report'),'Ordinary note reports use the shared document brand');
 ph_check(ph_request('/write/notes/report/'.$noteQuery['id'].'?version=0&format=docx')['status']===409,'Stale note export is rejected');
 $notes=ph_request($notePath);$mail=ph_form($notes['body'],'email');$denied=ph_request($notePath,$mail+['to'=>'fixture@example.invalid','name'=>'Fixture']);ph_check($denied['status']===200&&str_contains($denied['body'],'Confirm this recipient'),'Report email needs an explicit send action');
 // Meeting workbench: real protected route, explicit consent, review-gated export.
 $workPath='/write/notes/meeting?id='.$noteQuery['id'];$work=ph_request($workPath);
 ph_check($work['status']===200&&str_contains($work['body'],'Meeting intelligence')&&str_contains($work['body'],'Draft minutes, actions &amp; slides with AI'),'Saved note opens meeting workbench');
 $source=comm_get('notes.'.$actor.'.'.$noteQuery['id']);$digest=hash('sha256',json_encode([$source['id'],$source['title'],$source['date'],$source['notes']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
 $startWork=['csrf'=>$mail['csrf'],'id'=>$source['id'],'revision'=>'0','source_digest'=>$digest];
 $denied=ph_request($workPath,$startWork+['action'=>'generate','provider'=>'openai']);
 ph_check($denied['status']===200&&str_contains($denied['body'],'Consent to sending'),'Meeting AI requires explicit consent');
 ph_check(ph_request($workPath,$startWork+['action'=>'manual'])['status']===302,'Manual meeting draft opens without provider access');
 $work=ph_request($workPath);$edit=ph_form($work['body'],'save');
 $output='/write/notes/meeting/output?id='.$source['id'];
 ph_check(ph_request($output.'&revision=1&format=docx')['status']===409,'Draft export blocked');
 $edit=array_replace($edit,['summary'=>'Reviewed fixture summary','discussion'=>'Fixture discussion','decisions'=>'','questions'=>'','actions'=>[['id'=>'','title'=>'Review document','classification'=>'proposed','owner'=>'','due'=>'','evidence'=>'']],'slides'=>[['title'=>'Fixture presentation','points'=>"Review source\nDiscuss next steps"]],'approve'=>'1','form_complete'=>'1']);
 ph_check(ph_request($workPath,$edit)['status']===302,'Actual workbench form saves reviewed revision');
 $out=ph_request($output.'&revision=2&format=docx');
 ph_check($out['status']===200&&str_starts_with($out['body'],'PK')&&str_contains($out['headers']['content-type']??'','wordprocessingml')&&str_contains($out['headers']['cache-control']??'','no-store'),'Private native DOCX output');
 $out=ph_request($output.'&revision=2&format=presentation');ph_check($out['status']===200&&str_contains($out['body'],'Fixture presentation')&&str_contains($out['body'],'slide-1'),'Private presentation renders');
 ph_check(ph_request($output.'&revision=1&format=docx')['status']===409,'Stale output revision denied');
 $voiceContext=ph_request('/write/voice?meeting='.$source['id']);ph_check($voiceContext['status']===200&&str_contains($voiceContext['body'],'Discussion for')&&str_contains($voiceContext['body'],'Return to meeting'),'Voice capture retains meeting context');
 $work=ph_request($workPath);$copy=ph_form($work['body'],'report_copy');
 ph_check(ph_request($workPath,$copy+['confirm_report_copy'=>'1'])['status']===302,'Reviewed minutes can enter existing report sharing review without sending');
 $source=comm_get('notes.'.$actor.'.'.$source['id']);ph_check($source['report_state']==='draft'&&str_contains($source['report'],'Reviewed fixture summary'),'Report handoff remains a local unapproved draft');


 // Durable document intake through actual owner-only routes; no real provider call.
 $inbox=ph_request('/write/documents?entity=goblis-foundation');ph_check($inbox['status']===200&&str_contains($inbox['body'],'Private document inbox')&&str_contains($inbox['headers']['cache-control']??'','no-store'),'Private document inbox renders');
 $upload=ph_form($inbox['body'],'upload');$docText='2026-11-03 | 13:00 | 14:00 | HTTP RETAINED SOURCE FIXTURE | Nairobi';
 $upload=array_replace($upload,['title'=>'HTTP retained source','entity'=>'goblis-foundation','source_text'=>$docText]);
 $denied=ph_request('/write/documents',$upload);ph_check($denied['status']===200&&str_contains($denied['body'],'authorised to retain'),'Retaining a source requires explicit consent');
 $upload['storage_consent']='1';$savedDoc=ph_request('/write/documents',$upload);ph_check($savedDoc['status']===302,'Pasted source retained through real form');
 $docPath=parse_url($savedDoc['headers']['location'],PHP_URL_PATH).'?'.parse_url($savedDoc['headers']['location'],PHP_URL_QUERY);parse_str((string)parse_url($docPath,PHP_URL_QUERY),$docQuery);
 $docId=$docQuery['id'];$docPage=ph_request($docPath);
 ph_check(str_contains($docPage['body'],'HTTP retained source')&&str_contains($docPage['body'],'Goblis Foundation'),'Retained source entity and title visible');
 $download=ph_request('/write/documents/download?id='.$docId);ph_check($download['status']===200&&$download['body']===$docText&&str_contains($download['headers']['content-disposition']??'','attachment')&&str_contains($download['headers']['cache-control']??'','no-store'),'Original is byte-verified private attachment');
 $sourceView=ph_request('/write/documents/source?id='.$docId);ph_check($sourceView['status']===200&&str_contains($sourceView['body'],'L1 |')&&str_contains($sourceView['body'],'HTTP RETAINED SOURCE FIXTURE'),'Native source extraction includes evidence references');
 $generateDoc=ph_form($docPage['body'],'generate');$denied=ph_request($docPath,$generateDoc+['provider'=>'openai']);ph_check($denied['status']===200&&str_contains($denied['body'],'Confirm sending'),'Document AI call requires explicit provider consent');
 $saveDoc=ph_form($docPage['body'],'save');ph_check(ph_request($docPath,$saveDoc+['report'=>'Reviewed HTTP source interpretation','approve'=>'1'])['status']===302,'Document interpretation explicitly reviewed');
 $docPage=ph_request($docPath);$handoff=ph_form($docPage['body'],'note');$handoffResponse=ph_request($docPath,$handoff+['confirm'=>'1']);ph_check($handoffResponse['status']===302&&str_contains($handoffResponse['headers']['location'],'/write/notes?id='),'Reviewed interpretation hands off to private note');
 $docProjectForm=ph_form($docPage['body'],'project')+['title'=>'HTTP source-linked project','objective'=>'Review the source and define milestones','due'=>'2026-12-31','entity'=>'ubunifu-institute'];
 $projectDenied=ph_request($docPath,$docProjectForm);ph_check(str_contains($projectDenied['body'],'Confirm creating or reopening'),'Source project needs explicit confirmation.');
 $projectSaved=ph_request($docPath,$docProjectForm+['confirm'=>'1']);ph_check($projectSaved['status']===302&&str_contains($projectSaved['headers']['location'],'/write/projects?id='),'Reviewed document opens a private project.');
 $documentProjectUrl=parse_url($projectSaved['headers']['location'],PHP_URL_PATH).'?'.parse_url($projectSaved['headers']['location'],PHP_URL_QUERY);parse_str((string)parse_url($documentProjectUrl,PHP_URL_QUERY),$documentProjectQuery);
 $documentProject=execproj_owned($actor,$documentProjectQuery['id']);ph_check($documentProject['entity']==='goblis-foundation'&&$documentProject['document_source']['id']===$docId&&$documentProject['document_source']['revision']===(int)$docProjectForm['version']&&$documentProject['document_source']['report_sha256']===hash('sha256','Reviewed HTTP source interpretation'),'Project retains exact reviewed source and organisation; submitted alternate entity ignored.');
 $projectReadback=ph_request($documentProjectUrl);ph_check(str_contains($projectReadback['body'],'Open original private document')&&str_contains($projectReadback['body'],'Original reviewed revision')&&!str_contains($projectReadback['body'],'Reviewed HTTP source interpretation'),'Project links source without copying the private interpretation.');
 $projectReplay=ph_request($docPath,array_replace($docProjectForm,['confirm'=>'1','title'=>'Do not overwrite this project']));ph_check($projectReplay['headers']['location']===$projectSaved['headers']['location']&&execproj_owned($actor,$documentProjectQuery['id'])===$documentProject,'Repeated handoff opens the same project without overwriting it.');
 $docPage=ph_request($docPath);ph_check(str_contains($docPage['body'],'Open linked project'),'Document shows the retained source-linked project.');
 $docRevision=ph_form($docPage['body'],'save');ph_check(ph_request($docPath,$docRevision+['report'=>'Updated source interpretation','approve'=>'1'])['status']===302,'Source review can advance independently.');
 $projectReadback=ph_request($documentProjectUrl);ph_check(str_contains($projectReadback['body'],'Source changed; review the current document')&&execproj_owned($actor,$documentProjectQuery['id'])===$documentProject,'Changed source is visibly historical without rewriting the project.');
 $staleDocumentProject=ph_request($docPath,$docProjectForm+['confirm'=>'1']);ph_check(str_contains($staleDocumentProject['body'],'document changed or was archived'),'Stale document version cannot mutate or create a project.');
 $docPage=ph_request($docPath);
 $programDoc=ph_form($docPage['body'],'program');$prepare=ph_request($docPath,$programDoc+['provider'=>'openai']);ph_check($prepare['status']===302,'Retained original prepares local programme');
 $previewPath=parse_url($prepare['headers']['location'],PHP_URL_PATH).'?'.parse_url($prepare['headers']['location'],PHP_URL_QUERY);$previewPage=ph_request($previewPath);ph_check($previewPage['status']===200&&str_contains($previewPage['body'],'HTTP RETAINED SOURCE FIXTURE')&&str_contains($previewPage['body'],'Open source document'),'Existing editable review opens from durable source');
 $reviewDoc=ph_form($previewPage['body'],'import_confirm');$reviewDoc['selected']=[1];$reviewDoc['rows']=[1=>['title'=>'HTTP REVIEWED RETAINED ACTIVITY','start'=>'2026-11-03T13:00','end'=>'2026-11-03T14:00','location'=>'Nairobi','project'=>'','notes'=>'']];
 ph_check(ph_request($previewPath,$reviewDoc)['status']===302,'Selected reviewed retained activity imports through actual form');
 $receipt=comm_get('document.program.receipt.'.$actor.'.'.$docId);ph_check(($receipt['imported']??0)===1,'Durable local import receipt created');
 $docPage=ph_request($docPath);$again=ph_request($docPath,ph_form($docPage['body'],'program')+['provider'=>'openai']);ph_check($again['status']===200&&str_contains($again['body'],'import receipt'),'Duplicate programme handoff refused');

 $portfolio=ph_request('/write/portfolio?entity=unassigned');ph_check($portfolio['status']===200&&str_contains($portfolio['body'],'Executive portfolio')&&str_contains($portfolio['body'],'SYNTHETIC MEETING NOTE')&&str_contains($portfolio['headers']['cache-control']??'','no-store'),'Private executive portfolio shows unclassified saved records');
 $portfolio=ph_request('/write/portfolio?entity=ubunifu-institute');ph_check($portfolio['status']===200&&!str_contains($portfolio['body'],'SYNTHETIC MEETING NOTE')&&str_contains($portfolio['body'],'/write/notes?entity=ubunifu-institute'),'Entity filter excludes unclassified records and preselects new notes');
 $tagged=ph_request('/write/notes?entity=ubunifu-institute');ph_check(str_contains($tagged['body'],'value="ubunifu-institute" selected'),'New note form preselects explicitly chosen context');
 // Calendar proposal route is private and does not create an event on load.
 $fixtureRows=comm_records('planner.item.'.$actor,5000);$calendarItem=$fixtureRows[0];
 $calendarPage=ph_request('/write/program/calendar?id='.$calendarItem['id']);
 ph_check($calendarPage['status']===200&&str_contains($calendarPage['body'],'Private calendar export')&&str_contains($calendarPage['headers']['cache-control']??'','no-store'),'Private calendar review opens from owned local activity');
 ph_check(ph_request('/write/program/calendar?id='.str_repeat('9',32))['status']===404,'Nonexistent calendar item is not exposed');
 ph_check(ph_request('/write/program/calendar?id='.$calendarItem['id'],['action'=>'execute'])['status']===419,'Calendar mutation requires CSRF');
 ph_check(comm_records('planner.export.'.$actor,5000)===[],'Opening and invalid submitting makes no calendar operation');

 // A provider-labelled meeting can be prepared entirely locally, with no provider or AI request.
 ph_check(ph_request('/write/meetings/artifacts')['status']===403,'Non-owner cannot read or manage provider artifacts');
 foreach(['/write/travel','/write/travel/output','/write/live-studio','/write/live-studio/output','/write/speeches','/write/speeches/output','/write/speeches/rehearse','/write/jobs','/write/jobs/output','/write/letters','/write/letters/output','/write/knowledge','/write/relationships']as$path)ph_check(ph_request($path)['status']===403,'Collaborator cannot read private travel and production records');
 $bridge=ph_request('/write/meetings/workbench?provider=zoom');ph_check($bridge['status']===200&&str_contains($bridge['body'],'Connected meeting workbench')&&str_contains($bridge['headers']['cache-control']??'','no-store'),'Private provider meeting workbench renders');
 $capture=ph_form($bridge['body'],'capture-manual');$capture+=['provider'=>'zoom','entity'=>'labl-group','title'=>'HTTP meeting provider fixture','date'=>'2026-12-11','notes'=>'Synthetic discussion for local capture only.'];
 $denied=ph_request('/write/meetings/workbench',$capture);ph_check($denied['status']===200&&str_contains($denied['body'],'Confirm retaining'),'Explicit retention consent required');
 $capture['confirm']='1';$prepared=ph_request('/write/meetings/workbench',$capture);ph_check($prepared['status']===302&&str_contains($prepared['headers']['location'],'/write/notes?id='),'Meeting capture opens existing private notes');
 $notePath=parse_url($prepared['headers']['location'],PHP_URL_PATH).'?'.parse_url($prepared['headers']['location'],PHP_URL_QUERY);$notePage=ph_request($notePath);ph_check($notePage['status']===200&&str_contains($notePage['body'],'Meeting source: Zoom')&&str_contains($notePage['body'],'user-provided material'),'Provider and evidence classification remain visible');
 ph_check(ph_request('/write/meetings/workbench',$capture)['headers']['location']===$prepared['headers']['location'],'Repeated form opens same notes');
 ph_check(ph_request('/write/meetings/workbench?copy='.str_repeat('a',64))['status']===404,'Unavailable transcript copy cannot be read');

 // Commitment register is private and no automatic invitation or mail occurs.
 $follow=ph_request('/write/followups?entity=ubunifu-institute');ph_check($follow['status']===200&&str_contains($follow['body'],'Commitments &amp; deadlines')&&str_contains($follow['headers']['cache-control']??'','no-store'),'Private commitment register renders');
 $create=ph_form($follow['body'],'create');$create=array_replace($create,['title'=>'HTTP commitment fixture','responsible'=>'Fixture owner','entity'=>'ubunifu-institute','due'=>'2026-12-15']);
 $denied=ph_request('/write/followups?entity=ubunifu-institute',$create);ph_check($denied['status']===200&&str_contains($denied['body'],'Confirm adding'),'Explicit local commitment confirmation');
 $create['confirm']='1';ph_check(ph_request('/write/followups?entity=ubunifu-institute',$create)['status']===302,'Save a local commitment through authenticated form');
 $follow=ph_request('/write/followups?entity=ubunifu-institute');ph_check(str_contains($follow['body'],'HTTP commitment fixture'),'New commitment visible in selected organisation');
 $other=ph_request('/write/followups?entity=goblis-foundation');ph_check(!str_contains($other['body'],'HTTP commitment fixture'),'Organisation filter excludes other commitments');
 $records=comm_records('followup.commitment.'.$actor,5000);$manual=array_values(array_filter($records,static fn($r)=>$r['title']==='HTTP commitment fixture'))[0];
 $decision=array_replace($create,['action'=>'change','id'=>$manual['id'],'version'=>$manual['version'],'state'=>'completed','reason'=>'Fixture evidence reviewed','confirm'=>'1']);ph_check(ph_request('/write/followups',$decision)['status']===302,'Explicit completion through private route');
 $resolved=comm_get('followup.commitment.'.$actor.'.'.$manual['id']);ph_check($resolved['state']==='completed'&&$resolved['due']==='2026-12-15','Completion preserves original deadline');

 // Actual private project form, source-linked milestone and dependency visibility.
 $focus=ph_request('/write/followups?id='.$manual['id']);ph_check($focus['status']===200&&str_contains($focus['body'],'Showing the exact linked commitment')&&str_contains($focus['body'],'HTTP commitment fixture'),'Exact commitment link resolves the retained source');
 $projects=ph_request('/write/projects?commitment='.$manual['id']);ph_check($projects['status']===200&&str_contains($projects['body'],'Projects &amp; milestones')&&str_contains($projects['body'],'HTTP commitment fixture')&&str_contains($projects['headers']['cache-control']??'','no-store'),'Private project register receives selected source');
 $createProject=array_replace(ph_form($projects['body'],'create_project'),['title'=>'HTTP project fixture','entity'=>'ubunifu-institute','responsible'=>'Fixture lead','objective'=>'Private test project','due'=>'2026-12-16']);
 $projectResponse=ph_request('/write/projects?commitment='.$manual['id'],$createProject);ph_check($projectResponse['status']===200&&str_contains($projectResponse['body'],'Confirm this private project action'),'Explicit project creation required');
 $createProject['confirm']='1';$projectResponse=ph_request('/write/projects?commitment='.$manual['id'],$createProject);ph_check($projectResponse['status']===302,'Create project from selected commitment context');
 $projectPath=parse_url($projectResponse['headers']['location'],PHP_URL_PATH).'?'.parse_url($projectResponse['headers']['location'],PHP_URL_QUERY);$projectPage=ph_request($projectPath);
 ph_check($projectPage['status']===200&&str_contains($projectPage['body'],'HTTP project fixture')&&str_contains($projectPage['body'],'Add a milestone'),'Project details and milestone form render');
 $first=array_replace(ph_form($projectPage['body'],'create_milestone'),['title'=>'HTTP prerequisite','due'=>'2026-12-12','responsible'=>'','commitment'=>$manual['id'],'activity'=>'','confirm'=>'1']);
 ph_check(ph_request('/write/projects?id='.$first['project'],$first)['status']===302,'Selected source linked by an explicit milestone write');
 $projectRecord=comm_get('executive.project.'.$actor.'.'.$first['project']);$firstId=array_key_first($projectRecord['milestones']);$projectPage=ph_request('/write/projects?id='.$first['project']);
 $second=array_replace(ph_form($projectPage['body'],'create_milestone'),['title'=>'HTTP blocked milestone','due'=>'2026-12-13','dependencies'=>[$firstId],'confirm'=>'1']);
 ph_check(ph_request('/write/projects?id='.$first['project'],$second)['status']===302,'Milestone prerequisite stored');
 $projectPage=ph_request('/write/projects?id='.$first['project']);ph_check(str_contains($projectPage['body'],'Unresolved prerequisites: HTTP prerequisite')&&str_contains($projectPage['body'],'Work is blocked.'),'Blocked dependency visible through actual interface');
 $overview=ph_request('/write/followups?entity=ubunifu-institute');ph_check(str_contains($overview['body'],'HTTP blocked milestone'),'Project milestone exception feeds commitment register');
 ph_check(ph_request('/write/projects?id='.str_repeat('9',32))['status']===404,'Unknown private project cannot be read');

 // Payment review is a minimal, owner-only, read-only local evidence page.
 ph_check(ph_request('/write/ai')['status']===403,'Collaborator cannot access owner AI Operations Centre');
 ph_check(ph_request('/write/article-studio?id=1')['status']===403&&ph_request('/write/article-photos?id=1')['status']===403,'Collaborator cannot access owner article production or photo placement');
 ph_check(ph_request('/write/payment-review?id=1')['status']===403,'Collaborator cannot inspect owner payment evidence');
 $coverageCollaborator=ph_request('/write/program');ph_check($coverageCollaborator['status']===200&&!str_contains($coverageCollaborator['body'],'aria-label="Selected calendar coverage"'),'Collaborator cannot inspect owner calendar coverage');
 $savedOwnerConfig=comm_config();$paymentFixtureId=0;
 try{
  comm_put('config',array_replace($savedOwnerConfig,['owner'=>$actor]));
  // Private multimodal journey and local handoff, never an external booking.
  $travel=ph_request('/write/travel');ph_check($travel['status']===200&&str_contains($travel['headers']['cache-control']??'','no-store'),'Owner can plan private travel');
  $tripForm=ph_form($travel['body'],'create')+['title'=>'HTTP multimodal fixture','entity'=>'personal','brief'=>'Synthetic private itinerary'];
  ph_check(ph_request('/write/travel',$tripForm)['status']===200&&field_rows($actor,'trip')===[],'Travel plan requires confirmation');
  $tripForm['confirm']='1';$createdTrip=ph_request('/write/travel',$tripForm);ph_check($createdTrip['status']===302,'Owner creates private trip');
  $trips=field_rows($actor,'trip');ph_check(count($trips)===1&&$trips[0]['entity']==='personal','Travel source retains owner and context');
  $tripId=$trips[0]['id'];$tripPath='/write/travel?id='.$tripId;
  ph_check(ph_request('/write/travel',$tripForm)['headers']['location']===$createdTrip['headers']['location']&&count(field_rows($actor,'trip'))===1,'Exact trip replay does not duplicate');
  $tripPage=ph_request($tripPath);$legForm=ph_form($tripPage['body'],'leg')+['mode'=>'air','origin'=>'Nairobi','destination'=>'London','departure'=>'2027-01-20T10:00','arrival'=>'2027-01-20T16:00','from_zone'=>'Africa/Nairobi','to_zone'=>'Europe/London','operator'=>'Fixture airline','service'=>'TEST001','state'=>'planned','evidence'=>'','confirm'=>'1'];
  $badLeg=array_replace($legForm,['state'=>'operator_confirmed']);ph_check(ph_request($tripPath,$badLeg)['status']===200&&field_owned($actor,'trip',$tripId)['legs']===[],'A confirmed label requires operator evidence');
  ph_check(ph_request($tripPath,$legForm)['status']===302,'Air leg with independent timezones saves');
  $trip=field_owned($actor,'trip',$tripId);$leg=array_values($trip['legs'])[0];ph_check($leg['end']-$leg['start']===9*3600&&$leg['state']==='planned','Cross-zone elapsed duration uses UTC instants without inferring confirmation');
  ph_check(ph_request($tripPath,$legForm)['status']===302&&field_owned($actor,'trip',$tripId)===$trip,'Exact leg replay does not overwrite or duplicate');
  $staleLeg=array_replace($legForm,['request_id'=>bin2hex(random_bytes(16))]);ph_check(ph_request($tripPath,$staleLeg)['status']===200&&field_owned($actor,'trip',$tripId)===$trip,'Stale form cannot append an unreviewed leg');
  $tripPage=ph_request($tripPath);$railForm=array_replace(ph_form($tripPage['body'],'leg'),['mode'=>'rail','origin'=>'London','destination'=>'Southampton','departure'=>'2027-01-20T18:00','arrival'=>'2027-01-20T20:00','from_zone'=>'Europe/London','to_zone'=>'Europe/London','state'=>'planned','confirm'=>'1']);
  ph_check(ph_request($tripPath,$railForm)['status']===302,'Rail leg saves');
  $tripPage=ph_request($tripPath);$waterForm=array_replace(ph_form($tripPage['body'],'leg'),['mode'=>'ferry','origin'=>'Southampton','destination'=>'Port fixture','departure'=>'2027-01-21T08:00','arrival'=>'2027-01-21T10:00','from_zone'=>'Europe/London','to_zone'=>'Europe/London','state'=>'planned','confirm'=>'1']);
  ph_check(ph_request($tripPath,$waterForm)['status']===302,'Water leg saves');
  $tripPage=ph_request($tripPath);$trip=field_owned($actor,'trip',$tripId);ph_check(count($trip['legs'])===3&&str_contains($tripPage['body'],'Gap from previous leg: 2h')&&str_contains($tripPage['body'],'Open route in Google Maps'),'One itinerary retains air, land and water legs and planned connection intervals');
  $handoff=ph_form($tripPage['body'],'calendar')+['confirm'=>'1'];$mailBefore=(int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn();
  ph_check(ph_request($tripPath,$handoff)['status']===302,'Explicit local programme handoff succeeds');
  $handoffRecord=field_calendar_read($actor,$trip,$leg);$storedActivity=comm_get('planner.item.'.$actor.'.'.$handoffRecord['id']);
  ph_check($handoffRecord['same']&&$storedActivity['recipients']===[]&&$storedActivity['kind']==='travel','Programme retains reviewed exact interval without recipients');
  ph_check(ph_request($tripPath,$handoff)['status']===302&&comm_get('planner.item.'.$actor.'.'.$handoffRecord['id'])===$storedActivity&&(int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===$mailBefore,'Handoff replay leaves programme unchanged and queues no mail');
  // Correct a retained leg without overwriting the already-created programme.
  $tripPage=ph_request($tripPath);
  $revision=array_replace($legForm,ph_form($tripPage['body'],'revise-leg'),['arrival'=>'2027-01-20T17:00','reason'=>'Operator changed arrival','confirm'=>'1','state'=>'operator_confirmed','evidence'=>'Synthetic operator evidence']);
  ph_check(ph_request($tripPath,$revision)['status']===302,'Explicit itinerary revision saves');
  $revisedTrip=field_owned($actor,'trip',$tripId);$revisedLeg=$revisedTrip['legs'][$leg['id']];
  ph_check($revisedLeg['end']===$leg['end']+3600&&$revisedTrip['history'][0]['before']['end']===$leg['end']&&!field_calendar_read($actor,$revisedTrip,$revisedLeg)['same']&&comm_get('planner.item.'.$actor.'.'.$handoffRecord['id'])===$storedActivity,'Changed leg retains old evidence and leaves existing programme unchanged');
  ph_check(ph_request($tripPath,$revision)['status']===200&&field_owned($actor,'trip',$tripId)===$revisedTrip,'Stale revision cannot overwrite current itinerary');
  ph_check(ph_request($tripPath,$legForm)['status']===302&&field_owned($actor,'trip',$tripId)===$revisedTrip,'Original creation replay cannot undo a revision');
  $tripPage=ph_request($tripPath);$estimate=ph_form($tripPage['body'],'expense')+['description'=>'Synthetic ground transport','date'=>'2027-01-20','category'=>'transport','amount'=>'120.50','currency'=>'KES','state'=>'estimate','confirm'=>'1'];
  ph_check(ph_request($tripPath,$estimate)['status']===302,'Original-currency expense estimate saves');
  $estimateTrip=field_owned($actor,'trip',$tripId);ph_check(ph_request($tripPath,$estimate)['status']===302&&field_owned($actor,'trip',$tripId)===$estimateTrip,'Exact expense replay is idempotent');
  $tripPage=ph_request($tripPath);$expense=ph_form($tripPage['body'],'expense')+['description'=>'Synthetic ticket expense','date'=>'2027-01-20','category'=>'transport','amount'=>'10.25','currency'=>'USD','state'=>'recorded','evidence'=>'Synthetic receipt reference','confirm'=>'1'];
  ph_check(ph_request($tripPath,$expense)['status']===302,'Owner-recorded expense with evidence saves');
  $expenseTrip=field_owned($actor,'trip',$tripId);$totals=field_expense_totals($expenseTrip);
  ph_check($totals===['KES'=>['estimate'=>12050,'recorded'=>0],'USD'=>['estimate'=>0,'recorded'=>1025]],'Expense totals use exact decimal arithmetic and never combine currencies');
  $tripPage=ph_request($tripPath);$void=ph_form($tripPage['body'],'void-expense')+['reason'=>'Duplicate estimate','confirm'=>'1'];ph_check(ph_request($tripPath,$void)['status']===302,'Incorrect expense can be voided privately');
  $expenseTrip=field_owned($actor,'trip',$tripId);ph_check(count($expenseTrip['expenses'])===2&&field_expense_totals($expenseTrip)===['USD'=>['estimate'=>0,'recorded'=>1025]],'Voided expense remains retained but excluded from totals');
  $tripPage=ph_request($tripPath);$cancel=ph_form($tripPage['body'],'cancel-leg')+['reason'=>'Private itinerary no longer includes this leg','confirm'=>'1'];
  ph_check(ph_request($tripPath,$cancel)['status']===302,'Leg can be marked cancelled locally');
  $cancelledTrip=field_owned($actor,'trip',$tripId);ph_check(count($cancelledTrip['legs'])===3&&!empty($cancelledTrip['legs'][$leg['id']]['cancelled'])&&field_map($cancelledTrip['legs'][$leg['id']])===''&&comm_get('planner.item.'.$actor.'.'.$handoffRecord['id'])===$storedActivity,'Cancelled leg remains retained without changing its programme');
  $tripOutput=ph_request('/write/travel/output?id='.$tripId.'&version='.$cancelledTrip['version'].'&format=txt');ph_check($tripOutput['status']===200&&str_contains($tripOutput['body'],'Waithaka Ndegwa')&&str_contains($tripOutput['body'],'Cancelled locally')&&str_contains($tripOutput['body'],'USD 10.25')&&str_contains($tripOutput['body'],'Voided; excluded from totals'),'Branded travel document retains local status, cancellation and expense evidence');
  ph_check(ph_request('/write/travel/output?id='.$tripId.'&version=1&format=docx')['status']===409,'Stale itinerary export is rejected');
  $studio=ph_request('/write/live-studio');ph_check($studio['status']===200&&str_contains($studio['body'],'data-field-capture')&&str_contains($studio['body'],'capture="environment"'),'Owner studio provides private local capture');
  $session=ph_form($studio['body'],'create')+['title'=>'HTTP field interview','entity'=>'goblis-foundation','trip'=>$tripId,'format'=>'interview','channel'=>'youtube','brief'=>'Synthetic private brief','questions'=>'What changed?','confirm'=>'1'];
  ph_check(ph_request('/write/live-studio',$session)['status']===200&&field_rows($actor,'session')===[],'Cross-organisation trip link is denied');
  $session['entity']='personal';$sessionResponse=ph_request('/write/live-studio',$session);ph_check($sessionResponse['status']===302,'Private interview plan saves with same-entity trip');
  $sessions=field_rows($actor,'session');$sessionPage=ph_request('/write/live-studio?id='.$sessions[0]['id']);ph_check(count($sessions)===1&&$sessions[0]['trip']===$tripId&&str_contains($sessionPage['body'],'Not a live broadcast')&&str_contains($sessionPage['body'],'What changed?'),'Brief retains selected source, questions and explicit non-broadcast status');
  $sessionPath='/write/live-studio?id='.$sessions[0]['id'];
  $briefRevision=ph_form($sessionPage['body'],'revise')+['title'=>'HTTP field interview','brief'=>'Updated private brief','format'=>'interview','channel'=>'youtube','questions'=>'What changed? What did you learn?','consent_note'=>'Synthetic consent note','checks'=>['permission'=>'1'],'reason'=>'Review interview preparation','confirm'=>'1','entity'=>'goblis-foundation'];
  ph_check(ph_request($sessionPath,$briefRevision)['status']===302,'Reviewed interview brief can be revised');
  $revisedSession=field_owned($actor,'session',$sessions[0]['id']);ph_check($revisedSession['entity']==='personal'&&$revisedSession['trip']===$tripId&&$revisedSession['checks']['permission']===true&&$revisedSession['history'][0]['before']['questions']==='What changed?','Revision retains original context, source and prior question');
  $sessionPage=ph_request($sessionPath);$schedule=ph_form($sessionPage['body'],'schedule')+['start'=>'2027-01-21T15:00','end'=>'2027-01-21T16:00','timezone'=>'Europe/London','reason'=>'Confirmed private rehearsal time','confirm'=>'1'];
  ph_check(ph_request($sessionPath,$schedule)['status']===302,'Private production schedule saves');
  $sessionPage=ph_request($sessionPath);$sessionHandoff=ph_form($sessionPage['body'],'session-calendar')+['confirm'=>'1'];
  ph_check(ph_request($sessionPath,$sessionHandoff)['status']===302,'Reviewed production schedule can be added to programme');
  $plannedSession=field_owned($actor,'session',$sessions[0]['id']);$productionActivity=field_session_calendar_read($actor,$plannedSession);$activityBefore=comm_get('planner.item.'.$actor.'.'.$productionActivity['id']);
  ph_check($productionActivity['same']&&$activityBefore['recipients']===[]&&$activityBefore['timezone']==='Europe/London','Production handoff retains reviewed time and has no recipients');
  ph_check(ph_request($sessionPath,$sessionHandoff)['status']===302&&comm_get('planner.item.'.$actor.'.'.$productionActivity['id'])===$activityBefore,'Repeat handoff does not create another activity');
  $sessionPage=ph_request($sessionPath);$moveSchedule=ph_form($sessionPage['body'],'schedule')+['start'=>'2027-01-21T17:00','end'=>'2027-01-21T18:00','timezone'=>'Europe/London','reason'=>'Review revised time','confirm'=>'1'];
  ph_check(ph_request($sessionPath,$moveSchedule)['status']===302,'Production rescheduling is retained');
  $movedSession=field_owned($actor,'session',$sessions[0]['id']);ph_check(!field_session_calendar_read($actor,$movedSession)['same']&&comm_get('planner.item.'.$actor.'.'.$productionActivity['id'])===$activityBefore&&(int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===$mailBefore,'Revised production time flags existing programme difference without external action or queued mail');
  $productionExport=ph_request('/write/live-studio/output?id='.$movedSession['id'].'&version='.$movedSession['version'].'&format=print');ph_check($productionExport['status']===200&&str_contains($productionExport['body'],'Waithaka Ndegwa')&&str_contains($productionExport['body'],'not a confirmed event or broadcast'),'Branded private production plan does not imply a public event');
  ph_check(ph_request('/write/travel?id='.str_repeat('f',32))['status']===404,'Unknown private trip not exposed');
  $sp=ph_request('/write/speeches');ph_check($sp['status']===200&&str_contains($sp['body'],'Speeches Centre')&&str_contains($sp['headers']['cache-control']??'','no-store'),'Owner has private speech library');
  $createSpeech=ph_form($sp['body'],'create')+['title'=>'Synthetic speech fixture','entity'=>'personal','occasion'=>'Fixture conference','audience'=>'Fixture audience','language'=>'English','minutes'=>'5','ideas'=>'A private idea to develop.'];
  ph_check(ph_request('/write/speeches',$createSpeech)['status']===200&&speech_rows($actor)===[],'Speech creation requires explicit confirmation');
  $createSpeech['confirm']='1';ph_check(ph_request('/write/speeches',$createSpeech)['status']===302,'Save original ideas privately');
  $speech=speech_rows($actor)[0];$sid=$speech['id'];$spPath='/write/speeches?id='.$sid;
  ph_check(ph_request('/write/speeches',$createSpeech)['status']===302&&count(speech_rows($actor))===1,'Speech create replay retains one record');
  $sp=ph_request($spPath);$infer=ph_form($sp['body'],'infer')+['mode'=>'draft','provider'=>'openai','selected'=>'Synthetic selected text','confirm'=>'1'];
  $beforeSpeechAI=comm_get('speech.ai.receipts.'.$actor);
  ph_check(ph_request($spPath,$infer)['status']===200&&comm_get('speech.ai.receipts.'.$actor)===$beforeSpeechAI,'No AI attempt without selected-text consent');
  $invalidProvider=$infer+['ai_consent'=>'1'];$invalidProvider['provider']='anthropic';ph_check(ph_request($spPath,$invalidProvider)['status']===200&&comm_get('speech.ai.receipts.'.$actor)===$beforeSpeechAI,'Only OpenAI drafts and Claude independently audits');
  $forged=$infer+['ai_consent'=>'1'];$forged['request_token']='invalid';ph_check(ph_request($spPath,$forged)['status']===200&&comm_get('speech.ai.receipts.'.$actor)===$beforeSpeechAI,'Invalid AI token does not reach provider');
  $disabled=$infer+['ai_consent'=>'1'];ph_check(ph_request($spPath,$disabled)['status']===200&&comm_get('speech.ai.receipts.'.$actor)===$beforeSpeechAI,'Disabled runtime does not reserve or send billable request');
  $saveSpeech=ph_form($sp['body'],'save')+['body'=>"A synthetic <fixture> statement.\n\nA quoted phrase for rights review.\n\n[VERIFY]",'confirm'=>'1'];ph_check(ph_request($spPath,$saveSpeech)['status']===302,'Manual manuscript saved without inference');
  $speech=speech_owned($actor,$sid);$sp=ph_request($spPath);$approve=ph_form($sp['body'],'approve')+['fact_review'=>'1','rights_review'=>'1','confirm'=>'1'];
  ph_check(ph_request($spPath,$approve)['status']===200&&!speech_reviewed(speech_owned($actor,$sid)),'Visible unresolved verification marker blocks reviewed status');
  $saveSpeech=ph_form($sp['body'],'save')+['body'=>"A synthetic <fixture> statement.\n\nA quoted phrase for rights review.",'confirm'=>'1'];ph_check(ph_request($spPath,$saveSpeech)['status']===302,'Corrected manuscript retained');
  $sp=ph_request($spPath);$fact=ph_form($sp['body'],'evidence')+['passage'=>'A synthetic <fixture> statement.','state'=>'unresolved','source'=>'','notes'=>'Fixture primary-source check','confirm'=>'1'];
  ph_check(ph_request($spPath,$fact)['status']===302,'Exact factual passage retained as unresolved');
  $sp=ph_request($spPath);$approve=ph_form($sp['body'],'approve')+['fact_review'=>'1','rights_review'=>'1','confirm'=>'1'];ph_check(ph_request($spPath,$approve)['status']===200&&!speech_reviewed(speech_owned($actor,$sid)),'Unresolved claim blocks approval');
  $update=ph_form($sp['body'],'evidence-review')+['state'=>'supported','source'=>'SYNTHETIC PRIVATE SOURCE REFERENCE','notes'=>'Owner checked fixture source','confirm'=>'1'];ph_check(ph_request($spPath,$update)['status']===302,'Evidence outcome requires explicit source reference');
  $sp=ph_request($spPath);$rights=ph_form($sp['body'],'evidence')+['passage'=>'A quoted phrase for rights review.','state'=>'permission','source'=>'Synthetic written licence','notes'=>'Fixture permissions','confirm'=>'1'];$rights['kind']='rights';
  ph_check(ph_request($spPath,$rights)['status']===302,'Rights review retained separately');
  $sp=ph_request($spPath);$approve=ph_form($sp['body'],'approve')+['fact_review'=>'1','rights_review'=>'1','confirm'=>'1'];
  ph_check(ph_request($spPath,$approve)['status']===302&&speech_reviewed(speech_owned($actor,$sid)),'Owner can approve exact manuscript and evidence digest');
  $speech=speech_owned($actor,$sid);$rehearsePath='/write/speeches/rehearse?id='.$sid.'&version='.$speech['version'];
  $rehearse=ph_request($rehearsePath);ph_check($rehearse['status']===200&&str_contains($rehearse['body'],'data-prompt-scroll')&&str_contains($rehearse['body'],'&lt;fixture&gt;')&&!str_contains($rehearse['body'],'SYNTHETIC PRIVATE SOURCE REFERENCE'),'Teleprompter exposes only exact escaped manuscript');
  $result=ph_form($rehearse['body'],'rehearsal')+['seconds'=>'60','outcome'=>'complete','notes'=>'Synthetic rehearsal','confirm'=>'1'];ph_check(ph_request($spPath,$result)['status']===302,'Owner can retain a reviewed rehearsal measurement');
  $speech=speech_owned($actor,$sid);ph_check(speech_reviewed($speech)&&count($speech['rehearsals'])===1&&array_values($speech['rehearsals'])[0]['words']===speech_words($speech['body']),'Rehearsal does not change manuscript approval');
  ph_check(ph_request($spPath,$result)['status']===302&&speech_owned($actor,$sid)===$speech&&ph_request($rehearsePath)['status']===409,'Rehearsal replay is idempotent and stale view denied');
  $outPath='/write/speeches/output?id='.$sid.'&version='.$speech['version'];$cues=ph_request($outPath.'&format=cue-print');
  ph_check($cues['status']===200&&str_contains($cues['body'],'Cue 1 / 2')&&str_contains($cues['body'],'Cue 2 / 2')&&str_contains($cues['body'],'&lt;fixture&gt;')&&!str_contains($cues['body'],'SYNTHETIC PRIVATE SOURCE REFERENCE'),'Branded cue cards preserve exact manuscript paragraphs without private notes');
  $print=ph_request($outPath.'&format=print');ph_check($print['status']===200&&str_contains($print['body'],'Waithaka Ndegwa')&&str_contains($print['body'],'Owner-reviewed manuscript')&&str_contains($print['body'],'&lt;fixture&gt;')&&!str_contains($print['body'],'SYNTHETIC PRIVATE SOURCE REFERENCE'),'Branded print output escapes text and omits private review appendix by default');
  $appendix=ph_request($outPath.'&format=txt&appendix=1');ph_check($appendix['status']===200&&str_contains($appendix['body'],'SYNTHETIC PRIVATE SOURCE REFERENCE')&&str_contains($appendix['body'],'Private review appendix'),'Private evidence appendix is explicit');
  $word=ph_request($outPath.'&format=docx');ph_check($word['status']===200&&str_starts_with($word['body'],'PK'),'Word output is a native Office package');
  $tmpSpeech=tempnam(sys_get_temp_dir(),'speech-docx-');file_put_contents($tmpSpeech,$word['body']);
  try{$z=new ZipArchive();ph_check($z->open($tmpSpeech)===true,'Speech package opens');$header=$z->getFromName('word/header1.xml');$footer=$z->getFromName('word/footer1.xml');$xml=$z->getFromName('word/document.xml');ph_check(is_string($header)&&str_contains($header,'Owner-reviewed manuscript')&&is_string($footer)&&str_contains($footer,'Waithaka Ndegwa')&&str_contains($footer,'www.waithakandegwa.com')&&is_string($xml)&&str_contains($xml,'&lt;fixture&gt;')&&!str_contains($xml,'SYNTHETIC PRIVATE SOURCE REFERENCE'),'Speech Word export has branded header/footer and excludes private notes');$z->close();}finally{unlink($tmpSpeech);}
  $sp=ph_request($spPath);$newSpeech=ph_form($sp['body'],'save')+['body'=>'Revised manuscript needs renewed review.','confirm'=>'1'];ph_check(ph_request($spPath,$newSpeech)['status']===302,'New speech revision saves');
  $newSpeechRecord=speech_owned($actor,$sid);ph_check(!speech_reviewed($newSpeechRecord)&&$newSpeechRecord['evidence']===[]&&count($newSpeechRecord['history'])===2&&$newSpeechRecord['history'][1]['approval']!==null&&ph_request($outPath.'&format=docx')['status']===409,'Revisions preserve approved history, reset review and reject stale download');
  $draftOutput=ph_request('/write/speeches/output?id='.$sid.'&version='.$newSpeechRecord['version'].'&format=txt');ph_check($draftOutput['status']===200&&str_contains($draftOutput['body'],'DRAFT')&&str_contains($draftOutput['body'],'Waithaka Ndegwa'),'Unreviewed manuscript remains conspicuously draft-branded');
  ph_check(count($newSpeechRecord['rehearsals'])===1&&array_values($newSpeechRecord['rehearsals'])[0]['draft_revision']!==$newSpeechRecord['draft_revision'],'Prior rehearsal remains linked to its historical manuscript');
  // Private letters: stable recipient folders, monthly numbering and opt-in signature exports.
  $letterBase='/write/letters';$lp=ph_request($letterBase);
  ph_check($lp['status']===200&&str_contains($lp['body'],'Recipient folders')&&str_contains($lp['headers']['cache-control']??'','no-store'),'Owner-only private correspondence renders');
  $newLetter=ph_form($lp['body'],'create')+['recipient_type'=>'organisation','recipient_name'=>'Synthetic Organisation','recipient_distinction'=>'','title'=>'Fixture formal request','category'=>'request','ideas'=>'PRIVATE FIXTURE IDEA','confirm'=>'1'];
  $made=ph_request($letterBase,$newLetter);ph_check($made['status']===302,'New recipient folder and letter created');
  $letterPath=parse_url($made['headers']['location'],PHP_URL_PATH).'?'.parse_url($made['headers']['location'],PHP_URL_QUERY);parse_str((string)parse_url($letterPath,PHP_URL_QUERY),$lq);
  $fid=$lq['id'];$lid=$lq['letter'];$folder=letter_owned($actor,$fid);$first=letter_entry($folder,$lid);
  ph_check($folder['title']==='Synthetic Organisation'&&$first['recipient']==='Synthetic Organisation'&&$first['sequence']===1&&count(letter_folders($actor))===1,'Folder named after recipient, not subject');
  ph_check(ph_request($letterBase,$newLetter)['headers']['location']===$made['headers']['location'],'Repeated form opens exact original letter');
  $next=array_replace($newLetter,['request_id'=>bin2hex(random_bytes(16)),'recipient_name'=>'  synthetic   organisation  ','title'=>'Fixture second subject']);
  $second=ph_request($letterBase,$next);ph_check($second['status']===302,'Exact normalized recipient reuses folder');
  $folder=letter_owned($actor,$fid);ph_check(count(letter_folders($actor))===1&&count($folder['letters'])===2&&array_values($folder['letters'])[1]['sequence']===2,'Separate subject gets next reference in same folder');
  $other=ph_request($letterBase,array_replace($newLetter,['request_id'=>bin2hex(random_bytes(16)),'recipient_type'=>'person','recipient_name'=>'Synthetic Person','title'=>'Fixture other recipient']));
  ph_check($other['status']===302&&count(letter_folders($actor))===2,'Different person receives separate recipient folder');
  $namesake=ph_request($letterBase,array_replace($newLetter,['request_id'=>bin2hex(random_bytes(16)),'recipient_distinction'=>'Separate jurisdiction','title'=>'Fixture namesake']));
  ph_check($namesake['status']===302&&count(letter_folders($actor))===3,'Explicit namesake distinction prevents unrelated correspondence merging');
  $alloc=letter_reference([['letters'=>[['ref_month'=>'2026-12','sequence'=>5]]]],'2027-01');
  ph_check($alloc['reference']==='IWN/01/01/27'&&letter_reference([['letters'=>[['ref_month'=>'2026-12','sequence'=>5]]]],'2026-12')['reference']==='IWN/06/12/26','Monthly reference resets and advances independently of recipient');
  $incoming=docbox_store($actor,['request_id'=>bin2hex(random_bytes(16)),'entity'=>'personal','title'=>'Synthetic incoming original','storage_consent'=>'1'],'Synthetic incoming original text','fixture-incoming.txt');
  $source=letter_source($actor,'document',$incoming['id']);$withSource=array_replace($newLetter,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Fixture response','category'=>'reply','source_kind'=>'document','source_id'=>$incoming['id'],'source_confirm'=>'1']);
  $response=ph_request($letterBase,$withSource);ph_check($response['status']===302,'Incoming source joins recipient folder');
  $originalFolder=letter_owned($actor,$fid);$again=ph_request($letterBase,array_replace($withSource,['request_id'=>bin2hex(random_bytes(16))]));
  ph_check($again['headers']['location']===$response['headers']['location']&&letter_owned($actor,$fid)===$originalFolder,'Same original opens its existing letter without duplication');
  $blocked=ph_request($letterBase,array_replace($withSource,['request_id'=>bin2hex(random_bytes(16)),'recipient_name'=>'Unrelated Synthetic Recipient']));
  ph_check($blocked['status']===200&&str_contains($blocked['body'],'already in another recipient folder')&&count(letter_folders($actor))===3,'Original cannot be silently moved or duplicated under a different recipient');
  $lp=ph_request($letterPath);
  $edit=ph_form($lp['body'],'save')+['sender'=>'Fixture Sender','address'=>'Fixture postal address','email'=>'fixture@example.invalid','phone'=>'','date'=>letter_today(),'category'=>'request','subject'=>'Fixture formal request','ideas'=>'PRIVATE FIXTURE IDEA','recipient'=>'Synthetic Organisation','attention'=>'Managing Director','recipient_address'=>'Fixture recipient address','body'=>"Please consider this fixture request.\n\nThank you for your review. <fixture>",'salutation'=>'Dear Sir/Madam,','closing'=>'Yours faithfully,','cc'=>'','enclosures'=>'','confirm'=>'1'];
  ph_check(ph_request($letterPath,array_replace($edit,['recipient'=>'Another Person']))['status']===200&&letter_entry(letter_owned($actor,$fid),$lid)['body']==='','Changing recipient cannot misfile a letter');
  ph_check(ph_request($letterPath,$edit)['status']===302,'Letter body and attention line saved within recipient folder');
  $folder=letter_owned($actor,$fid);$entry=letter_entry($folder,$lid);$out='/write/letters/output?id='.$fid.'&letter='.$lid.'&version='.$folder['version'];
  $unsigned=ph_request($out.'&format=txt');
  ph_check($unsigned['status']===200&&str_contains($unsigned['body'],'DRAFT')&&str_contains($unsigned['body'],"Managing Director\nSynthetic Organisation")&&!str_contains($unsigned['body'],'PRIVATE FIXTURE IDEA')&&str_contains($unsigned['headers']['content-disposition']??'','Fixture formal request'),'Readable export excludes private notes and has descriptive filename');
  $lp=ph_request($letterPath);$approve=ph_form($lp['body'],'approve')+['facts'=>'1','authority'=>'1','presentation'=>'1','confirm'=>'1'];
  ph_check(ph_request($letterPath,array_replace($approve,['facts'=>'0']))['status']===200&&!letter_reviewed(letter_entry(letter_owned($actor,$fid),$lid)),'Explicit factual review required');
  ph_check(ph_request($letterPath,$approve)['status']===302,'Exact current letter approved');
  $folder=letter_owned($actor,$fid);$entry=letter_entry($folder,$lid);$out='/write/letters/output?id='.$fid.'&letter='.$lid.'&version='.$folder['version'];
  ph_check(letter_reviewed($entry)&&str_contains($entry['approval']['readable_copy'],'Fixture formal request'),'Readable approved copy retained');
  $fixtureImage=imagecreatetruecolor(60,20);imagefill($fixtureImage,0,0,imagecolorallocate($fixtureImage,255,255,255));imageline($fixtureImage,3,14,57,7,imagecolorallocate($fixtureImage,0,0,120));ob_start();imagepng($fixtureImage);$fixturePng=(string)ob_get_clean();imagedestroy($fixtureImage);
  $signature=letter_signature_save($actor,['request_id'=>bin2hex(random_bytes(16)),'label'=>'Synthetic test artwork','signature_authority'=>'1','confirm'=>'1'],$fixturePng);
  $lp=ph_request($letterPath);
  $signedForm=['csrf'=>ph_form($lp['body'],'approve')['csrf'],'version'=>(string)$folder['version'],'approval_digest'=>$entry['approval']['digest'],'signed_export'=>'1','signature'=>$signature['id'].':'.$signature['sha256'],'confirm'=>'1'];
  ph_check(ph_request($out.'&format=docx',array_replace($signedForm,['confirm'=>'0']))['status']===409,'Explicit per-export signature choice required');
  $plainWord=ph_request($out.'&format=docx');$signedWord=ph_request($out.'&format=docx',$signedForm);
  ph_check($plainWord['status']===200&&$signedWord['status']===200&&str_contains($plainWord['headers']['content-disposition'],'Unsigned')&&str_contains($signedWord['headers']['content-disposition'],'Signed'),'Separate signed and unsigned native Word exports');
  foreach([[$plainWord,false],[$signedWord,true]]as[$export,$hasSignature]){
   $tmpLetter=tempnam(sys_get_temp_dir(),'letter-docx-');file_put_contents($tmpLetter,$export['body']);
   try{$z=new ZipArchive();ph_check($z->open($tmpLetter)===true,'Letter Word package opens');$xml=$z->getFromName('word/document.xml');ph_check(is_string($xml)&&str_contains($xml,'&lt;fixture&gt;')&&!str_contains($xml,'PRIVATE FIXTURE IDEA')&&$z->getFromName('word/media/brand.png')!==false&&($z->getFromName('word/media/signature.png')!==false)===$hasSignature,'Branded literal Word text, signature present only when explicitly selected');$z->close();}finally{unlink($tmpLetter);}
  }
  $lp=ph_request($letterPath);$edit=array_replace($edit,ph_form($lp['body'],'save'),['body'=>'Fixture changed body.']);
  ph_check(ph_request($letterPath,$edit)['status']===302&&ph_request($out.'&format=docx',$signedForm)['status']===409,'Edited draft invalidates signed export of prior revision');
  $entry=letter_entry(letter_owned($actor,$fid),$lid);
  ph_check(!letter_reviewed($entry)&&count($entry['history'])>=2&&str_contains($entry['history'][1]['approval']['readable_copy'],'Fixture formal request'),'Previous approved readable copy retained after editing');
  letter_signature_disable($actor,['signature_id'=>$signature['id'],'signature_hash'=>$signature['sha256'],'confirm'=>'1']);
  ph_check(!isset(comm_get(letter_signature_key($actor,$signature['id']))['png']),'Disabled signature image removed from active vault');
  // Cross-module knowledge search and explicitly reviewed recipient association.
  $knowledge='/write/knowledge';$relations='/write/relationships';$kp=ph_request($knowledge);
  ph_check($kp['status']===200&&str_contains($kp['headers']['cache-control']??'','no-store')&&str_contains($kp['body'],'Knowledge &amp; search'),'Owner-only private knowledge route renders');
  $search=ph_form($kp['body'],'search')+['query'=>'Fixture formal request','entity'=>'personal','kind'=>'letter','from'=>'','to'=>''];
  $hit=ph_request($knowledge,$search);
  ph_check($hit['status']===200&&str_contains($hit['body'],'Fixture formal request')&&str_contains($hit['body'],'Open original')&&!str_contains($hit['body'],'PRIVATE FIXTURE IDEA')&&!str_contains($hit['body'],'Fixture changed body.'),'Search uses original metadata, not private bodies or drafting notes');
  $filtered=ph_request($knowledge,array_replace($search,['entity'=>'ubunifu-institute']));
  ph_check($filtered['status']===200&&str_contains($filtered['body'],'No matching records in the available sources.'),'Organisation filter excludes personal letters');
  $row=knowledge_owned($actor,'letter',$fid.'.'.$lid);
  ph_check($row['path']==='/write/letters?id='.$fid.'&letter='.$lid&&!isset($row['body'],$row['contact'],$row['ideas'])&&$row['entity']==='personal','Allowlisted metadata and fixed original route');
  $rp=ph_request($relations.'?recipient_folder='.$fid);
  ph_check($rp['status']===200&&str_contains($rp['body'],'Synthetic Organisation'),'Recipient folder prefill remains private');
  $relationInput=ph_form($rp['body'],'create')+['entity'=>'personal','recipient_type'=>'organisation','recipient_name'=>'Synthetic Organisation','recipient_distinction'=>'','email'=>'relationship-fixture@example.invalid','phone'=>'','role'=>'Fixture role','evidence'=>'Fixture review','confirm'=>'1'];
  $madeRelation=ph_request($relations,$relationInput);ph_check($madeRelation['status']===302,'Private relationship created');
  $rel=relation_rows($actor)[0];$rid=$rel['id'];$relationPath=$relations.'?id='.$rid;
  ph_check(count(relation_correspondence($actor,$rel))===1&&relation_correspondence($actor,$rel)[0]['id']===$fid,'Exact recipient match excludes explicitly distinct namesakes');
  $sameRelation=ph_request($relations,array_replace($relationInput,['recipient_name'=>'  synthetic organisation  ','email'=>'different@example.invalid']));
  ph_check($sameRelation['status']===302&&count(relation_rows($actor))===1&&relation_owned($actor,$rid)['contact']['email']==='relationship-fixture@example.invalid','Reopen exact normalized relationship without overwriting existing details');
  $kp=ph_request($knowledge.'?relationship='.$rid);$contextSearch=ph_form($kp['body'],'search')+['query'=>'Fixture formal request','kind'=>'letter','from'=>'','to'=>''];
  $contextSearch['entity']='personal';$contextResult=ph_request($knowledge.'?relationship='.$rid,$contextSearch);
  ph_check($contextResult['status']===200&&str_contains($contextResult['body'],'Link / renew review'),'Search exposes explicit reviewed association in same context');
  $linkForm=ph_form($contextResult['body'],'link')+['confirm'=>'1'];
  ph_check(ph_request($relationPath,array_replace($linkForm,['source_digest'=>str_repeat('0',64)]))['status']===200&&relation_owned($actor,$rid)['links']===[],'Forged source digest cannot link');
  ph_check(ph_request($relationPath,$linkForm)['status']===302,'Reviewed source is linked');
  $rel=relation_owned($actor,$rid);$timeline=relation_timeline($actor,$rel);
  ph_check(count($timeline)===1&&$timeline[0]['status']==='reviewed link'&&$timeline[0]['source']['id']===$fid.'.'.$lid,'Relationship resolves original reviewed letter');
  $mailboxBeforeSearch=(int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn();
  $sourceOther=knowledge_owned($actor,'folder',array_values(array_filter(letter_folders($actor),static fn($x)=>$x['id']!==$fid))[0]['id']);
  $badLink=array_replace($linkForm,['version'=>(string)$rel['version'],'source_kind'=>'folder','source_id'=>$sourceOther['id'],'source_digest'=>$sourceOther['digest']]);
  ph_check(ph_request($relationPath,$badLink)['status']===200&&count(relation_owned($actor,$rid)['links'])===1,'Another recipient folder cannot be associated');
  $cross=relation_create($actor,array_replace($relationInput,['entity'=>'ubunifu-institute']));
  $crossLink=array_replace($linkForm,['version'=>(string)$cross['version']]);
  ph_check(ph_request($relations.'?id='.$cross['id'],$crossLink)['status']===200&&relation_owned($actor,$cross['id'])['links']===[],'Personal source cannot be linked into another organisation context');
  $lp=ph_request($letterPath);$edit=array_replace($edit,ph_form($lp['body'],'save'),['body'=>'Fixture revised after relationship link.']);
  ph_check(ph_request($letterPath,$edit)['status']===302,'Original letter can still be edited in its authoritative module');
  $rel=relation_owned($actor,$rid);ph_check(relation_timeline($actor,$rel)[0]['status']==='source changed — review again','Source revision invalidates earlier link review');
  $rp=ph_request($relationPath);$unlink=ph_form($rp['body'],'unlink')+['confirm'=>'1'];
  ph_check(ph_request($relationPath,$unlink)['status']===302&&relation_timeline($actor,relation_owned($actor,$rid))===[]&&letter_entry(letter_owned($actor,$fid),$lid)['body']==='Fixture revised after relationship link.','Removing association preserves original letter');
  ph_check((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===$mailboxBeforeSearch,'Search and relationships do not send or queue mail');
  // Synthetic custom-job journey: independent seller, exact accepted scope, local payment evidence and restricted identifiers.
  $commercial='/write/jobs';$today=cj_today();$jp=ph_request($commercial);ph_check($jp['status']===200&&str_contains($jp['body'],'Jobs, quotations')&&str_contains($jp['headers']['cache-control']??'','no-store'),'Private owner commercial centre renders');
  $bank=ph_form($jp['body'],'profile')+['entity'=>'personal','currency'=>'KES','seller'=>'Synthetic Supplier','email'=>'supplier@example.invalid','address'=>'Fixture billing address','tax_registration'=>'registered','pin'=>'A000000000Z','holder'=>'Synthetic Supplier','account'=>'000000000001','bank_name'=>'Fixture Bank','branch'=>'Fixture Branch','swift'=>'TESTKE00','verification'=>'Synthetic independently checked evidence','active'=>'1','supplier_review'=>'1','confirm'=>'1'];
  ph_check(ph_request($commercial,$bank)['status']===200&&cj_profile($actor,'personal','KES')===[],'Bank profile requires independent bank review');
  $bank['bank_review']='1';ph_check(ph_request($commercial,array_replace($bank,['holder'=>'Wrong Supplier']))['status']===200&&cj_profile($actor,'personal','KES')===[],'Third-party receiving account rejected');
  ph_check(ph_request($commercial,$bank)['status']===302,'Reviewed supplier and currency profile saves');
  $profile=cj_profile_required($actor,'personal','KES');ph_check($profile['version']===1&&$profile['bank']['account']==='000000000001','Profile retains the exact reviewed account');
  $ratesPage=ph_request($commercial.'?kind=rate');$rate=ph_form($ratesPage['body'],'rate-create')+['title'=>'Synthetic rate card','entity'=>'personal','currency'=>'KES','valid_from'=>$today,'valid_until'=>$today,'items'=>[['description'=>'Synthetic professional day','unit'=>'day','rate'=>'1000.00']],'terms'=>'Reviewed assignment rates','confirm'=>'1'];
  ph_check(ph_request($commercial.'?kind=rate',$rate)['status']===302,'Custom rate card saves');
  $cards=cj_rows($actor,'rate');ph_check(count($cards)===1&&$cards[0]['items'][0]['rate']===100000,'Rate card stores exact integer amount');
  ph_check(ph_request($commercial.'?kind=rate',$rate)['status']===302&&count(cj_rows($actor,'rate'))===1,'Rate card replay does not duplicate');
  $card=$cards[0];$rateOut=ph_request('/write/jobs/output?kind=rate&id='.$card['id'].'&version=1&type=rate&format=txt');ph_check($rateOut['status']===200&&str_contains($rateOut['body'],'Waithaka Ndegwa')&&str_contains($rateOut['body'],'KES 1,000.00'),'Rate card export is branded and accurate');
  $jp=ph_request($commercial.'?rate='.$card['id']);$jobForm=ph_form($jp['body'],'job-create')+['title'=>'Synthetic consulting job','entity'=>'personal','currency'=>'KES','client_name'=>'Synthetic Client','client_address'=>'Fixture client Kenya','scope'=>'Two consulting days','terms'=>'Bank transfer within reviewed term','tax'=>'standard_exclusive','tax_basis'=>'Synthetic standard VAT basis','valid_until'=>$today,'items'=>[['description'=>'Professional day','unit'=>'day','rate'=>'1000.00','quantity'=>'2','discount'=>'10']],'confirm'=>'1'];
  ph_check(ph_request($commercial,array_replace($jobForm,['tax'=>'not_registered']))['status']===200&&cj_rows($actor,'job')===[],'Tax treatment must agree with supplier registration');
  ph_check(ph_request($commercial,$jobForm)['status']===302,'Draft custom quotation created');
  $job=cj_rows($actor,'job')[0];$jid=$job['id'];$jpath=$commercial.'?kind=job&id='.$jid;
  ph_check($job['quote']['totals']===['base'=>200000,'discount'=>20000,'net'=>180000,'vat'=>28800,'gross'=>208800]&&$job['quote']['rate_source']['id']===$card['id'],'Exact quantities, discounts and VAT are calculated from saved line items');
  $jp=ph_request($jpath);$ready=ph_form($jp['body'],'ready')+['confirm'=>'1'];
  ph_check(ph_request($jpath,array_replace($ready,['quote_hash'=>str_repeat('0',64)]))['status']===200&&cj_owned($actor,'job',$jid)['quote_state']==='draft','Changed quotation digest blocks review');
  ph_check(ph_request($jpath,$ready)['status']===302,'Exact quotation marked ready');
  $jp=ph_request($jpath);$accept=ph_form($jp['body'],'accept')+['accepted_date'=>$today,'evidence'=>'Synthetic acceptance evidence','confirm'=>'1'];
  ph_check(ph_request($jpath,$accept)['status']===302&&cj_owned($actor,'job',$jid)['quote_state']==='accepted','Client acceptance retained for exact quotation');
  $job=cj_owned($actor,'job',$jid);$jp=ph_request($jpath);
  $identity=ph_form($jp['body'],'identity')+['identity_type'=>'ke_id','number'=>'00001234','purpose'=>'Synthetic domestic contracting purpose','retain_until'=>$today,'necessity_confirm'=>'1','confirm'=>'1'];
  ph_check(ph_request($jpath,$identity)['status']===302,'Kenyan national ID stored separately with purpose and retention review');
  $jp=ph_request($jpath);$passport=array_replace(ph_form($jp['body'],'identity'),['role'=>'client','identity_version'=>'0','identity_type'=>'passport','number'=>'TEST0000001','country'=>'United Kingdom','purpose'=>'Synthetic international contracting purpose','retain_until'=>$today,'necessity_confirm'=>'1','confirm'=>'1']);
  ph_check(ph_request($jpath,$passport)['status']===302&&cj_identity($actor,$jid,'client')['country']==='United Kingdom','International passport and issuing country retained independently');
  $job=cj_owned($actor,'job',$jid);$baseOut='/write/jobs/output?kind=job&id='.$jid.'&version='.$job['version'];
  $qdoc=ph_request($baseOut.'&type=quote&format=txt');ph_check($qdoc['status']===200&&str_contains($qdoc['body'],'KES 2,088.00')&&!str_contains($qdoc['body'],'TEST0000001')&&!str_contains($qdoc['body'],'00001234')&&!str_contains($qdoc['body'],'000000000001'),'Ordinary quotation omits full personal identifiers and bank details');
  $jp=ph_request($jpath);$restricted=ph_form($jp['body'],'identity-export')+['identity_document'=>'quote','confirm'=>'1'];$restrictedPath='/write/jobs/identity-output?kind=job&id='.$jid;
  ph_check(ph_request($restrictedPath,$restricted)['status']===409,'Full identity disclosure requires its own confirmation');
  $restricted['disclosure_confirm']='1';$restricted['role']='client';$restricted['identity_version']='1';$file=ph_request($restrictedPath,$restricted);
  ph_check($file['status']===200&&str_starts_with($file['body'],'PK'),'Explicit restricted Word identity annex generated');
  $tmp=tempnam(sys_get_temp_dir(),'identity-docx-');file_put_contents($tmp,$file['body']);try{$z=new ZipArchive();ph_check($z->open($tmp)===true,'Restricted identity package opens');$xml=$z->getFromName('word/document.xml');ph_check(is_string($xml)&&str_contains($xml,'TEST0000001')&&str_contains($xml,'United Kingdom')&&!str_contains($xml,'00001234'),'Restricted document includes only selected identity');$z->close();}finally{unlink($tmp);}
  $jp=ph_request($jpath);$pf=ph_form($jp['body'],'proforma')+['issue_date'=>$today,'due_date'=>$today,'account_confirm'=>'1','confirm'=>'1'];
  ph_check(ph_request($jpath,array_replace($pf,['bank_hash'=>str_repeat('0',64)]))['status']===200&&cj_owned($actor,'job',$jid)['proforma']===null,'Stale bank fingerprint cannot issue payment directions');
  ph_check(ph_request($jpath,$pf)['status']===302,'Accepted quote becomes pro forma with reviewed receiving account');
  $job=cj_owned($actor,'job',$jid);$payPath='/write/jobs/output?kind=job&id='.$jid.'&version='.$job['version'].'&type=proforma&format=txt';$doc=ph_request($payPath);
  ph_check($doc['status']===200&&str_contains($doc['body'],'000000000001')&&str_contains($doc['body'],'not a tax invoice')&&!str_contains($doc['body'],'TEST0000001'),'Pro forma includes reviewed account but no private passport');
  $jp=ph_request($jpath);$payment=ph_form($jp['body'],'payments')+['amount'=>'500','date'=>$today,'payer'=>'Synthetic Client','reference'=>'SYNTH-BANK-001','evidence'=>'Synthetic bank statement credit','withheld'=>'0','confirm'=>'1'];
  ph_check(ph_request($jpath,$payment)['status']===200&&cj_owned($actor,'job',$jid)['payments']===[],'Receipt not issued without independent reconciliation confirmation');
  $payment['evidence_checked']='1';ph_check(ph_request($jpath,$payment)['status']===302,'Verified instalment recorded');
  $job=cj_owned($actor,'job',$jid);$receipt=array_values($job['payments'])[0];$receiptRef=$receipt['receipt'];
  ph_check(cj_financials($job)['balance']===158800&&$receipt['balance_after']===158800&&$receipt['amount']===50000,'Receipt records actual partial payment and point-in-time balance');
  ph_check(ph_request($jpath,$payment)['status']===302&&count(cj_owned($actor,'job',$jid)['payments'])===1,'Exact payment replay does not duplicate receipt');
  $receiptPath='/write/jobs/output?kind=job&id='.$jid.'&version='.$job['version'].'&type=receipt&transaction='.$receipt['id'].'&format=txt';
  $receiptDoc=ph_request($receiptPath);ph_check($receiptDoc['status']===200&&str_contains($receiptDoc['body'],$receiptRef)&&str_contains($receiptDoc['body'],'KES 500.00')&&str_contains($receiptDoc['body'],'KES 1,588.00')&&!str_contains($receiptDoc['body'],'TEST0000001')&&!str_contains($receiptDoc['body'],'000000000001'),'Branded partial payment receipt preserves amount and omits identity and account number');
  $jp=ph_request($jpath);$duplicate=array_replace($payment,ph_form($jp['body'],'payments'));ph_check(ph_request($jpath,$duplicate)['status']===200&&count(cj_owned($actor,'job',$jid)['payments'])===1,'Duplicate bank transaction reference held even with a fresh form');
  $jp=ph_request($jpath);$invoice=ph_form($jp['body'],'invoice')+['issue_date'=>$today,'due_date'=>$today,'source'=>'etims','external_reference'=>'SYNTH-ETIMS-001','evidence'=>'Synthetic official invoice matched to accepted total','official_confirm'=>'1','account_confirm'=>'1','confirm'=>'1'];
  ph_check(ph_request($jpath,array_replace($invoice,['source'=>'buyer_initiated']))['status']===200&&cj_owned($actor,'job',$jid)['invoice']===null,'Buyer-initiated source denied for VAT-registered supplier');
  ph_check(ph_request($jpath,$invoice)['status']===302,'Actual official invoice reference linked without tax submission');
  $jp=ph_request($jpath);$changeBank=array_replace($bank,ph_form($jp['body'],'profile'),['account'=>'000000000002','verification'=>'Synthetic revised independent bank evidence']);ph_check(ph_request($commercial,$changeBank)['status']===302,'Reviewed account change saved separately');
  $job=cj_owned($actor,'job',$jid);$invPath='/write/jobs/output?kind=job&id='.$jid.'&version='.$job['version'].'&type=invoice&format=txt';$held=ph_request($invPath);
  ph_check($held['status']===200&&str_contains($held['body'],'Payment instructions on hold')&&!str_contains($held['body'],'000000000001')&&!str_contains($held['body'],'000000000002'),'Changed bank account holds instructions without silently substituting account');
  $jp=ph_request($jpath);$replacement=ph_form($jp['body'],'bank-reissue')+['reason'=>'Synthetic withdrawal and independently reviewed correction','account_confirm'=>'1','client_notice_confirm'=>'1','confirm'=>'1'];
  ph_check(ph_request($jpath,$replacement)['status']===302,'Explicit replacement instructions preserve old receipt and official invoice');
  $job=cj_owned($actor,'job',$jid);ph_check($job['invoice']['bank']['account']==='000000000002'&&$job['invoice']['external_reference']==='SYNTH-ETIMS-001'&&count($job['invoice']['bank_history'])===1&&$job['payments'][$receipt['id']]['receipt']===$receiptRef,'Replacement keeps old bank history, official invoice and receipt identity');
  $jp=ph_request($jpath);$finalPayment=ph_form($jp['body'],'payments')+['amount'=>'1388','date'=>$today,'payer'=>'Synthetic Client','reference'=>'SYNTH-BANK-002','evidence'=>'Synthetic second bank statement credit','withheld'=>'200','certificate'=>'SYNTH-WHT-001','confirm'=>'1','evidence_checked'=>'1'];
  ph_check(ph_request($jpath,$finalPayment)['status']===200,'Withholding cannot reduce balance without checked certificate');
  $finalPayment['certificate_checked']='1';ph_check(ph_request($jpath,$finalPayment)['status']===302,'Second verified payment and withholding certificate reconcile balance');
  $job=cj_owned($actor,'job',$jid);ph_check(cj_financials($job)['balance']===0&&cj_financials($job)['received']===188800&&cj_financials($job)['withheld']===20000&&count($job['payments'])===2,'Cash and withholding tracked separately, one receipt per payment');
  $jp=ph_request($jpath);$credit=ph_form($jp['body'],'credits')+['amount'=>'100','date'=>$today,'reference'=>'SYNTH-CREDIT-001','evidence'=>'Synthetic official credit note','confirm'=>'1','evidence_checked'=>'1'];ph_check(ph_request($jpath,$credit)['status']===302&&cj_financials(cj_owned($actor,'job',$jid))['balance']===-10000,'Credit note evidence creates visible credit balance without refunding funds');
  $jp=ph_request($jpath);$refund=ph_form($jp['body'],'refunds')+['amount'=>'100','date'=>$today,'reference'=>'SYNTH-REFUND-001','evidence'=>'Synthetic bank refund evidence','confirm'=>'1','evidence_checked'=>'1'];ph_check(ph_request($jpath,$refund)['status']===302&&cj_financials(cj_owned($actor,'job',$jid))['balance']===0,'Verified refund evidence reconciles credit');
  $jp=ph_request($jpath);$complete=ph_form($jp['body'],'complete')+['evidence'=>'Synthetic completed delivery evidence','confirm'=>'1'];ph_check(ph_request($jpath,$complete)['status']===302&&cj_owned($actor,'job',$jid)['completed']!==null,'Job closes only after official invoice, delivery and exact settlement');
  $jp=ph_request($jpath);$remove=array_replace(ph_form($jp['body'],'identity-remove'),['role'=>'client','identity_version'=>'1','confirm'=>'1']);ph_check(ph_request($jpath,$remove)['status']===302&&!isset(cj_identity($actor,$jid,'client')['number']),'Remove the active full identifier without deleting commercial record');
  // A draft party revision must never reassign a retained personal identifier.
  $draft=cj_job_create($actor,array_replace($jobForm,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Synthetic party binding draft']));
  $draftId=$draft['id'];$draftPath=$commercial.'?kind=job&id='.$draftId;
  $dp=ph_request($draftPath);$draftIdentity=array_replace(ph_form($dp['body'],'identity'),['role'=>'client','identity_version'=>'0','identity_type'=>'passport','number'=>'FIXTURE123','country'=>'United Kingdom','purpose'=>'Synthetic party-binding test','retain_until'=>$today,'necessity_confirm'=>'1','confirm'=>'1']);
  ph_check(ph_request($draftPath,$draftIdentity)['status']===302,'Draft identity is bound to the reviewed party');
  $dp=ph_request($draftPath);$revision=array_replace($jobForm,ph_form($dp['body'],'quote-revise'),['action'=>'quote-revise','reason'=>'Synthetic revision','scope'=>'Revised scope, same party','confirm'=>'1']);
  ph_check(ph_request($draftPath,$revision)['status']===302,'Scope-only revision preserves the exact identity party');
  $draft=cj_owned($actor,'job',$draftId);$bound=cj_identity($actor,$draftId,'client');
  ph_check(cj_identity_matches($draft,'client',$bound)&&$draft['quote']['scope']==='Revised scope, same party','Identity stays bound after unrelated revision');
  $dp=ph_request($draftPath);$changed=array_replace($jobForm,ph_form($dp['body'],'quote-revise'),['action'=>'quote-revise','reason'=>'Synthetic changed client','client_name'=>'Different Synthetic Client','confirm'=>'1']);
  $blocked=ph_request($draftPath,$changed);
  ph_check($blocked['status']===200&&str_contains($blocked['body'],'Remove the restricted identifier')&&cj_owned($actor,'job',$draftId)['quote']['client']['name']==='Synthetic Client','Changed contracting party fails closed without changing quote');
  $dp=ph_request($draftPath);$discard=array_replace(ph_form($dp['body'],'identity-remove'),['role'=>'client','identity_version'=>'1','confirm'=>'1']);
  ph_check(ph_request($draftPath,$discard)['status']===302,'Owner may remove the obsolete identifier before changing the party');
  $dp=ph_request($draftPath);$changed=array_replace($changed,ph_form($dp['body'],'quote-revise'));
  ph_check(ph_request($draftPath,$changed)['status']===302&&cj_owned($actor,'job',$draftId)['quote']['client']['name']==='Different Synthetic Client'&&!isset(cj_identity($actor,$draftId,'client')['number']),'Reviewed party change does not carry the previous personal identifier');
  ph_check(!cj_identity_matches(cj_owned($actor,'job',$draftId),'client',$bound),'A stale identifier cannot match the new party');

  // Official KRA services remain assisted; readiness is source-bound and never a provider connection.
  $kp=ph_request($commercial);ph_check($kp['status']===200&&str_contains($kp['body'],'https://ecitizen.kra.go.ke/alternative-login')&&str_contains($kp['body'],'no direct connection is active'),'Official KRA sign-in and explicit activation boundary render privately');
  $currentKraProfile=cj_profile_required($actor,'personal','KES');
  $kraForm=ph_form($kp['body'],'kra-review')+['stage'=>'sandbox_requested','review_date'=>$today,'evidence'=>'SYNTHETIC-ONBOARDING-REFERENCE','confirm'=>'1'];
  ph_check(ph_request($commercial,$kraForm)['status']===200&&cj_kra_read($actor,$currentKraProfile)===[],'KRA readiness needs specific official evidence confirmation');
  $kraForm['source_confirm']='1';
  ph_check(ph_request($commercial,array_replace($kraForm,['seller_hash'=>str_repeat('0',64)]))['status']===200&&cj_kra_read($actor,$currentKraProfile)===[],'KRA readiness rejects another taxpayer snapshot');
  ph_check(ph_request($commercial,$kraForm)['status']===302,'Local KRA evidence saved');
  $kr=cj_kra_read($actor,$currentKraProfile);ph_check($kr['stage']==='sandbox_requested'&&cj_kra_current($currentKraProfile,$kr)&&!isset($kr['connected']),'Evidence does not establish active API connection');
  ph_check(!cj_kra_current(array_replace($currentKraProfile,['seller_hash'=>str_repeat('0',64)]),$kr),'Changed taxpayer cannot inherit onboarding evidence');
  ph_check(ph_request($commercial,$kraForm)['status']===200&&cj_kra_read($actor,$currentKraProfile)['version']===1,'Stale KRA form does not overwrite evidence');
  $draft=cj_owned($actor,'job',$draftId);$dp=ph_request($draftPath);
  $draftOut='/write/jobs/output?kind=job&id='.$draftId.'&version='.$draft['version'].'&type=kra-worksheet&format=txt';
  ph_check(ph_request($draftOut)['status']===409,'Unaccepted quote cannot produce tax worksheet');
  $dr=ph_form($dp['body'],'ready')+['confirm'=>'1'];ph_check(ph_request($draftPath,$dr)['status']===302,'Prepare the reviewed quote for fiscal handoff');
  $dp=ph_request($draftPath);$da=ph_form($dp['body'],'accept')+['accepted_date'=>$today,'evidence'=>'Synthetic acceptance for worksheet','confirm'=>'1'];ph_check(ph_request($draftPath,$da)['status']===302,'Accept exact worksheet source quote');
  $draft=cj_owned($actor,'job',$draftId);$draftOut='/write/jobs/output?kind=job&id='.$draftId.'&version='.$draft['version'].'&type=kra-worksheet&format=txt';
  ph_check(ph_request($draftOut)['status']===409,'Accepted quote alone cannot create an unreviewed fiscal worksheet');
  $dp=ph_request($draftPath);$prepareFiscal=ph_form($dp['body'],'kra-prepare')+['evidence'=>'Synthetic fiscal review reference','confirm'=>'1','tax_review'=>'1'];
  ph_check(ph_request($draftPath,$prepareFiscal)['status']===200&&!isset(cj_owned($actor,'job',$draftId)['fiscal_intent']),'Fiscal preparation requires an independent existing-invoice check');
  $prepareFiscal['absence_confirm']='1';
  ph_check(ph_request($draftPath,array_replace($prepareFiscal,['fiscal_digest'=>str_repeat('0',64)]))['status']===200,'Altered fiscal digest rejected');
  ph_check(ph_request($draftPath,$prepareFiscal)['status']===302,'Owner creates one local fiscal preparation');
  $draft=cj_owned($actor,'job',$draftId);$fiscal=$draft['fiscal_intent'];$draftOut='/write/jobs/output?kind=job&id='.$draftId.'&version='.$draft['version'].'&type=kra-worksheet&format=txt';
  ph_check($fiscal['state']==='prepared'&&count($fiscal['history'])===1&&!isset($fiscal['provider_receipt']),'Local intent is not a fiscal issuance receipt');
  $dp=ph_request($draftPath);$repeated=array_replace($prepareFiscal,['version'=>(string)$draft['version']]);
  ph_check(ph_request($draftPath,$repeated)['status']===200&&cj_owned($actor,'job',$draftId)['fiscal_intent']===$fiscal,'Fresh replay cannot duplicate a retained intent');
  $taxOut=ph_request($draftOut);ph_check($taxOut['status']===200&&str_contains($taxOut['body'],'NOT A TAX INVOICE')&&str_contains($taxOut['body'],'Different Synthetic Client')&&str_contains($taxOut['body'],'KES 2,088.00')&&!str_contains($taxOut['body'],'FIXTURE123')&&!str_contains($taxOut['body'],'000000000002'),'Worksheet includes exact accepted amounts and omits personal identity and bank account');
  $dp=ph_request($draftPath);$startFiscal=ph_form($dp['body'],'kra-start')+['evidence'=>'Synthetic manual handoff','confirm'=>'1'];
  ph_check(ph_request($draftPath,$startFiscal)['status']===302,'Awaiting official evidence is retained');
  $draft=cj_owned($actor,'job',$draftId);$draftOut='/write/jobs/output?kind=job&id='.$draftId.'&version='.$draft['version'].'&type=kra-worksheet&format=txt';
  ph_check(ph_request($draftOut)['status']===409,'No new worksheet while awaiting official evidence');
  $dp=ph_request($draftPath);$holdFiscal=ph_form($dp['body'],'kra-hold')+['evidence'=>'Synthetic uncertain outcome','confirm'=>'1'];
  ph_check(ph_request($draftPath,$holdFiscal)['status']===302,'Uncertain result is durably held');
  $dp=ph_request($draftPath);$reopenFiscal=ph_form($dp['body'],'kra-reopen')+['evidence'=>'Synthetic official absence check','confirm'=>'1','tax_review'=>'1'];
  ph_check(ph_request($draftPath,$reopenFiscal)['status']===200&&cj_owned($actor,'job',$draftId)['fiscal_intent']['state']==='held','No reopening without independent absence check');
  $reopenFiscal['absence_confirm']='1';ph_check(ph_request($draftPath,$reopenFiscal)['status']===302,'Owner can reopen after specific official absence review');
  $draft=cj_owned($actor,'job',$draftId);ph_check($draft['fiscal_intent']['digest']===$fiscal['digest']&&count($draft['fiscal_intent']['history'])===4,'Reopening preserves one original preparation and complete event history');
  $dp=ph_request($draftPath);$fiscalInvoice=ph_form($dp['body'],'invoice')+['source'=>'etims','external_reference'=>'SYNTH-ETIMS-FISCAL-002','evidence'=>'Synthetic actual statutory invoice evidence','issue_date'=>$today,'due_date'=>$today,'official_confirm'=>'1','account_confirm'=>'1','confirm'=>'1'];
  ph_check(ph_request($draftPath,$fiscalInvoice)['status']===200&&cj_owned($actor,'job',$draftId)['invoice']===null,'Existing official invoice linkage needs specific fiscal reconciliation');
  $fiscalInvoice['fiscal_reconcile_confirm']='1';
  ph_check(ph_request($draftPath,array_replace($fiscalInvoice,['external_reference'=>'SYNTH-ETIMS-001']))['status']===200&&cj_owned($actor,'job',$draftId)['invoice']===null,'An already linked official reference cannot be reused');
  ph_check(ph_request($draftPath,$fiscalInvoice)['status']===302,'Existing independently reviewed statutory invoice can be linked');
  $draft=cj_owned($actor,'job',$draftId);ph_check($draft['fiscal_intent']['state']==='linked'&&$draft['invoice']['fiscal_intent_digest']===$fiscal['digest']&&count($draft['fiscal_intent']['history'])===5,'Fiscal preparation and original official reference close together');
  ph_check(ph_request('/write/jobs/output?kind=job&id='.$draftId.'&version='.$draft['version'].'&type=kra-worksheet&format=txt')['status']===409,'Linked statutory invoice blocks further worksheet issuance');
  $job=cj_owned($actor,'job',$jid);ph_check(ph_request('/write/jobs/output?kind=job&id='.$jid.'&version='.$job['version'].'&type=kra-worksheet&format=txt')['status']===409,'Already invoiced job cannot prepare another fiscal invoice worksheet');
  ph_check((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===$mailBefore,'Commercial workflow neither sends nor queues mail');


  $aiPage=ph_request('/write/ai');ph_check($aiPage['status']===200&&str_contains($aiPage['headers']['cache-control']??'','no-store')&&str_contains($aiPage['body'],'AI Operations Centre'),'Owner AI centre is private and available');
  foreach(['OpenAI','Anthropic Claude','Google Gemini','Microsoft Foundry','Amazon Bedrock']as$aiName)ph_check(str_contains($aiPage['body'],$aiName),'AI catalogue retains provider '.$aiName);
  $aiForm=array_replace(ph_form($aiPage['body'],'infer'),['provider'=>'anthropic','entity'=>'ubunifu-institute','task'=>'summary','source'=>'Synthetic text; no provider call allowed.']);
  $aiCsrf=array_replace($aiForm,['csrf'=>'invalid','consent'=>'1']);ph_check(ph_request('/write/ai',$aiCsrf)['status']===419,'AI inference POST requires CSRF');
  $beforeAi=comm_get('executive.ai.receipts.'.$actor);
  $aiDenied=ph_request('/write/ai',$aiForm);ph_check($aiDenied['status']===200&&str_contains($aiDenied['body'],'Confirm sharing this exact selected text')&&comm_get('executive.ai.receipts.'.$actor)===$beforeAi,'No attempt without selected-source consent');
  $aiDisabled=ph_request('/write/ai',array_replace($aiForm,['consent'=>'1']));ph_check($aiDisabled['status']===200&&str_contains($aiDisabled['body'],'not enabled for executive requests')&&comm_get('executive.ai.receipts.'.$actor)===$beforeAi,'Disabled runtime cannot attempt billable inference');
  $aiWrong=ph_request('/write/ai',array_replace($aiForm,['entity'=>'all','consent'=>'1']));ph_check($aiWrong['status']===200&&str_contains($aiWrong['body'],'Choose a valid organisation context')&&comm_get('executive.ai.receipts.'.$actor)===$beforeAi,'AI cannot infer from unspecified cross-entity context');
  $articleFixtureTitle='Synthetic article production fixture';
  db()->prepare("INSERT INTO posts(user_id,title,slug,standfirst,content_html,source_notes,status) VALUES(?,?,?,?,?,?,'draft')")->execute([$actor,$articleFixtureTitle,'article-production-'.bin2hex(random_bytes(6)),'Original summary','<p>Original supplied idea.</p><h2>Evidence</h2><p>Original section.</p>','PRIVATE-SOURCE-NOTES-FIXTURE']);$articleFixtureId=(int)db()->lastInsertId();
  try{
   $articleUrl='/write/article-studio?id='.$articleFixtureId;$articlePage=ph_request($articleUrl);
   ph_check($articlePage['status']===200&&str_contains($articlePage['headers']['cache-control']??'','no-store')&&str_contains($articlePage['body'],'Original supplied idea.')&&!str_contains($articlePage['body'],'PRIVATE-SOURCE-NOTES-FIXTURE'),'Article studio previews only selected public-body content without private source notes.');
   $articleAudit=ph_request($articleUrl.'&mode=audit');ph_check(str_contains($articleAudit['body'],'value="anthropic" selected')&&str_contains($articleAudit['body'],'value="audit" selected'),'Claude is the independent editorial audit default.');
   $articleForm=array_replace(ph_form($articlePage['body'],'infer'),['profile'=>'analysis','mode'=>'draft','provider'=>'openai','selected'=>'Synthetic idea for review']);
   ph_check(ph_request($articleUrl,array_replace($articleForm,['csrf'=>'invalid','ai_consent'=>'1']))['status']===419,'Article AI actions require CSRF.');
   $noConsent=ph_request($articleUrl,$articleForm);ph_check(str_contains($noConsent['body'],'Confirm the exact selected text')&&str_contains($noConsent['body'],'Synthetic idea for review'),'No AI request without consent; selected text retained.');
   $wrongLead=ph_request($articleUrl,array_replace($articleForm,['provider'=>'anthropic','ai_consent'=>'1']));ph_check(str_contains($wrongLead['body'],'OpenAI leads drafting'),'Independent provider cannot replace OpenAI as lead drafting provider.');
   $wrongAudit=ph_request($articleUrl,array_replace($articleForm,['mode'=>'audit','provider'=>'openai','ai_consent'=>'1']));ph_check(str_contains($wrongAudit['body'],'Independent Claude audit requires Anthropic'),'OpenAI cannot present its own review as independent Claude audit.');
   foreach([['draft','openai'],['audit','anthropic'],['review','gemini'],['research','foundry']]as[$task,$provider]){
    $articleDisabled=ph_request($articleUrl,array_replace($articleForm,['mode'=>$task,'provider'=>$provider,'ai_consent'=>'1']));ph_check($articleDisabled['status']===200&&str_contains($articleDisabled['body'],'not enabled for executive requests')&&str_contains($articleDisabled['body'],'Synthetic idea for review'),'Every article AI route honors disabled executive provider configuration and retains selected source.');
   }
   $articleReceiptKey=article_studio_attempt_key($actor);$beforeArticleReceipts=comm_get($articleReceiptKey);
   try{
    ph_check(preg_match('/^[a-f0-9]{32}\.[0-9]{10}\.[a-f0-9]{64}$/D',$articleForm['request_token']??'')===1,'Article AI form has a revision-bound request token.');
    $badToken=ph_request($articleUrl,array_replace($articleForm,['request_token'=>'forged','ai_consent'=>'1']));ph_check(str_contains($badToken['body'],'Reload the article AI request form')&&comm_get($articleReceiptKey)===$beforeArticleReceipts,'Forged request does not reserve or invoke a provider.');
    $localToken=article_studio_request_issue($actor,$articleFixtureId,(int)$articleForm['version']);$localRequest=article_studio_request_validate($actor,$articleFixtureId,(int)$articleForm['version'],$localToken);
    $wrongRevision=false;try{article_studio_request_validate($actor,$articleFixtureId,(int)$articleForm['version']+1,$localToken);}catch(InvalidArgumentException){$wrongRevision=true;}ph_check($wrongRevision,'Request token is pinned to the exact article revision.');
    article_studio_attempt_begin($actor,$localRequest,$articleFixtureId,(int)$articleForm['version'],'openai','draft','analysis');
    $claimed=comm_get($articleReceiptKey)[$localRequest['id']];ph_check($claimed['state']==='attempting'&&!array_intersect(['source','response','key'],array_keys($claimed)),'Receipt reserves one attempt before inference and stores metadata only.');
    $duplicate=false;try{article_studio_attempt_begin($actor,$localRequest,$articleFixtureId,(int)$articleForm['version'],'openai','draft','analysis');}catch(ExecutiveAiException){$duplicate=true;}ph_check($duplicate,'Atomic receipt reservation refuses duplicate attempts.');
    article_studio_attempt_finish($actor,$localRequest['id'],'unconfirmed');ph_check(comm_get($articleReceiptKey)[$localRequest['id']]['state']==='unconfirmed','Failed or interrupted attempt outcome remains retained.');
    $httpNonce=explode('.',$articleForm['request_token'])[0];$seed=comm_get($articleReceiptKey);$seed[$httpNonce]=array_replace($claimed,['state'=>'completed suggestion']);comm_put($articleReceiptKey,$seed);
    $replay=ph_request($articleUrl,array_replace($articleForm,['ai_consent'=>'1']));ph_check(str_contains($replay['body'],'already attempted')&&str_contains($replay['body'],'Recent AI attempts')&&comm_get($articleReceiptKey)===$seed,'Replayed form stops before configuration or inference and displays private receipt history.');
   }finally{comm_put($articleReceiptKey,$beforeArticleReceipts);}
   $photoPage=ph_request('/write/article-photos?id='.$articleFixtureId);ph_check($photoPage['status']===200&&str_contains($photoPage['body'],'After section: Evidence')&&substr_count($photoPage['body'],'name="photo_files[]"')===6,'Photo placement offers six uploads and actual saved sections.');
   $apply=array_replace($articleForm,['action'=>'apply','title'=>'Reviewed synthetic headline','standfirst'=>'Reviewed summary','body'=>"Original thought.\n\n# Evidence\n\nReviewed supporting observation.",'verification'=>'Verify the observation.','selected_source'=>'Synthetic selected source','confirm'=>'1']);
   $beforeArticle=writer_post_by_id($articleFixtureId);
   $deniedApply=ph_request($articleUrl,array_replace($apply,['confirm'=>'0']));ph_check(str_contains($deniedApply['body'],'Confirm replacing')&&writer_post_by_id($articleFixtureId)===$beforeArticle,'Applying a suggestion requires confirmation and leaves previous draft unchanged.');
   $savedArticle=ph_request($articleUrl,$apply);$afterArticle=writer_post_by_id($articleFixtureId);
   ph_check($savedArticle['status']===302&&$afterArticle['title']==='Reviewed synthetic headline'&&str_contains($afterArticle['content_html'],'<h2>Evidence</h2>')&&str_contains($afterArticle['source_notes'],'Original supplied idea.')&&str_contains($afterArticle['source_notes'],'PRIVATE-SOURCE-NOTES-FIXTURE')&&str_contains($afterArticle['source_notes'],'Synthetic selected source')&&!$afterArticle['_is_public'],'Reviewed suggestion becomes private working copy with previous source retained.');
   $staleApply=ph_request($articleUrl,$apply);ph_check(str_contains($staleApply['body'],'older working revision')&&writer_post_by_id($articleFixtureId)===$afterArticle,'Stale result retains its editable text and cannot overwrite newer work.');
   $articleEditor=ph_request('/write/edit/'.$articleFixtureId);ph_check(str_contains($articleEditor['body'],'Place multiple photos')&&str_contains($articleEditor['body'],'prepare socials'),'Editor links the complete article-production and distribution handoff.');
  }finally{db()->prepare('DELETE FROM posts WHERE id=?')->execute([$articleFixtureId]);}
  $aiProject=execproj_create($actor,['request_id'=>bin2hex(random_bytes(16)),'title'=>'Synthetic AI project preview','entity'=>'ubunifu-institute','objective'=>'Review retained project evidence','responsible'=>'PRIVATE-AI-RESPONSIBILITY-FIXTURE','timezone'=>'Africa/Nairobi','confirm'=>'1']);
  try{
   $aiProjectPage=ph_request('/write/projects?id='.$aiProject['id']);ph_check($aiProjectPage['status']===200&&str_contains($aiProjectPage['body'],'/write/ai?project='.$aiProject['id']),'Owner project provides exact review route');
   $aiPreviewPage=ph_request('/write/ai?project='.$aiProject['id']);ph_check($aiPreviewPage['status']===200&&str_contains($aiPreviewPage['body'],'Review retained project evidence')&&!str_contains($aiPreviewPage['body'],'PRIVATE-AI-RESPONSIBILITY-FIXTURE')&&comm_get('executive.ai.receipts.'.$actor)===$beforeAi,'Local preview has no provider attempt and excludes responsibility labels');
   $codingPage=ph_request('/write/ai?project='.$aiProject['id'].'&mode=coding');
   ph_check($codingPage['status']===200&&str_contains($codingPage['body'],'value="openai" selected')&&str_contains($codingPage['body'],'value="technical" selected')&&str_contains($codingPage['body'],'does not run Codex or Claude Code')&&comm_get('executive.ai.receipts.'.$actor)===$beforeAi,'Lead coding defaults to OpenAI with no provider call');
   $auditPage=ph_request('/write/ai?project='.$aiProject['id'].'&mode=audit');
   ph_check($auditPage['status']===200&&str_contains($auditPage['body'],'value="anthropic" selected')&&str_contains($auditPage['body'],'value="audit" selected')&&comm_get('executive.ai.receipts.'.$actor)===$beforeAi,'Independent audit defaults to Claude with no provider call');
   $aiProjectForm=array_replace(ph_form($aiPreviewPage['body'],'infer'),['provider'=>'anthropic','task'=>'plan','source'=>'Selected synthetic project excerpt']);
   ph_check($aiProjectForm['project_id']===$aiProject['id']&&$aiProjectForm['project_version']===(string)$aiProject['version']&&$aiProjectForm['entity']==='ubunifu-institute','Preview pins the exact revision and entity in the request form');
   $aiContextMismatch=ph_request('/write/ai',array_replace($aiProjectForm,['entity'=>'goblis-foundation','consent'=>'1']));ph_check(str_contains($aiContextMismatch['body'],'Keep the exact selected project organisation')&&comm_get('executive.ai.receipts.'.$actor)===$beforeAi,'Mismatched project context cannot start a provider request');
   $aiStale=ph_request('/write/ai',array_replace($aiProjectForm,['project_version'=>'0','consent'=>'1']));ph_check(str_contains($aiStale['body'],'The project revision changed')&&str_contains($aiStale['body'],'Selected synthetic project excerpt')&&comm_get('executive.ai.receipts.'.$actor)===$beforeAi,'Stale revision blocks provider request and retains selected text');
   $aiNoConsent=ph_request('/write/ai',$aiProjectForm);ph_check(str_contains($aiNoConsent['body'],'Confirm sharing this exact selected text')&&comm_get('executive.ai.receipts.'.$actor)===$beforeAi,'Project selection does not confer sharing consent');
   ph_check(execproj_owned($actor,$aiProject['id'])===$aiProject,'Project preview never changes the source record');
   $fixtureAuditId=bin2hex(random_bytes(16));$fixtureAuditText='Independent audit fixture: missing deployment verification.';
   $fixtureAuditKey='executive.ai.project.reviews.'.$actor.'.'.$aiProject['id'];$fixtureAuditDigest=hash('sha256',$fixtureAuditText);
   comm_put($fixtureAuditKey,[$fixtureAuditId=>['request_id'=>$fixtureAuditId,'project'=>$aiProject['id'],'entity'=>'ubunifu-institute','provider'=>'anthropic','task'=>'audit','project_version'=>$aiProject['version'],'response'=>$fixtureAuditText,'digest'=>$fixtureAuditDigest,'attempted_at'=>time(),'saved_at'=>time()]]);
   try{
    $auditReviewPath='/write/projects?id='.$aiProject['id'];$auditReviewPage=ph_request($auditReviewPath);
    ph_check($auditReviewPage['status']===200&&str_contains($auditReviewPage['body'],'Accept a finding as a remediation milestone'),'Retained Claude audit offers explicit remediation review');
    $remForm=array_replace(ph_form($auditReviewPage['body'],'create_audit_remediation'),['title'=>'Verify deployment evidence','audit_excerpt'=>'missing deployment verification.','audit_severity'=>'high','due'=>'2027-01-15']);
    $remDenied=ph_request($auditReviewPath,$remForm);ph_check($remDenied['status']===200&&execproj_owned($actor,$aiProject['id'])===$aiProject,'Remediation cannot be created without explicit confirmation');
    $remInvalid=ph_request($auditReviewPath,array_replace($remForm,['confirm'=>'1','audit_excerpt'=>'Fabricated source excerpt']));ph_check($remInvalid['status']===200&&execproj_owned($actor,$aiProject['id'])===$aiProject,'Unmatched audit excerpt cannot create remediation');
    $remAccepted=ph_request($auditReviewPath,array_replace($remForm,['confirm'=>'1']));$remProject=execproj_owned($actor,$aiProject['id']);
    ph_check($remAccepted['status']===302&&count($remProject['milestones'])===1&&reset($remProject['milestones'])['audit_source']['review']===$fixtureAuditId,'Exact confirmed audit finding becomes a private milestone');
    $remReadback=ph_request($auditReviewPath);ph_check($remReadback['status']===200&&str_contains($remReadback['body'],'Accepted Claude audit finding')&&str_contains($remReadback['body'],'Verify deployment evidence')&&comm_get('executive.ai.receipts.'.$actor)===$beforeAi,'Remediation retains evidence without an AI call');
   }finally{db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.$fixtureAuditKey]);}

  }finally{db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.execproj_key($actor,$aiProject['id'])]);}
  $coverageOwner=ph_request('/write/program');ph_check($coverageOwner['status']===200&&str_contains($coverageOwner['body'],'aria-label="Selected calendar coverage"')&&str_contains($coverageOwner['body'],'These observations are not live availability guarantees'),'Owner program shows read-only selected coverage');
  $coverageDashboard=ph_request('/write');ph_check($coverageDashboard['status']===200&&str_contains($coverageDashboard['body'],'aria-label="Selected calendar coverage"'),'Owner daily dashboard includes selected calendar coverage');
  db()->prepare("INSERT INTO contributions(reference,method,amount,currency,status,provider_payload) VALUES(?,?,?,?,?,?)")->execute(['CON-HTTP-FOLLOWUP-'.bin2hex(random_bytes(8)),'paypal','25.00','USD','completed','{"private":"DO-NOT-DISPLAY-FIXTURE"}']);$paymentFixtureId=(int)db()->lastInsertId();
  db()->prepare("INSERT INTO payment_reconciliation(contribution_id,state,provider_environment,verification_level,detail) VALUES(?,'review','live','none','PRIVATE-PROVIDER-ERROR-FIXTURE')")->execute([$paymentFixtureId]);
  $paymentPath='/write/payment-review?id='.$paymentFixtureId;$paymentPage=ph_request($paymentPath);
  ph_check($paymentPage['status']===200&&str_contains($paymentPage['body'],'Payment reconciliation record')&&str_contains($paymentPage['body'],'USD 25.00')&&str_contains($paymentPage['headers']['cache-control']??'','no-store'),'Exact owner payment evidence rendered privately');
  ph_check(!str_contains($paymentPage['body'],'DO-NOT-DISPLAY-FIXTURE')&&!str_contains($paymentPage['body'],'PRIVATE-PROVIDER-ERROR-FIXTURE'),'No raw provider payload or error displayed');
  ph_check(ph_request($paymentPath,['action'=>'settle'])['status']===405,'Read-only payment route rejects mutation');
  ph_check(ph_request('/write/payment-review?id=999999999')['status']===404,'Unknown contribution unavailable');
  $paymentQueue=ph_request('/write/followups?entity=personal');ph_check($paymentQueue['status']===200&&str_contains($paymentQueue['body'],'Contribution #'.$paymentFixtureId),'Payment review linked from existing commitment centre');
  $verify=db()->prepare('SELECT state FROM payment_reconciliation WHERE contribution_id=?');$verify->execute([$paymentFixtureId]);ph_check($verify->fetchColumn()==='review','No read path changed payment evidence');
 }finally{if($paymentFixtureId)db()->prepare('DELETE FROM contributions WHERE id=?')->execute([$paymentFixtureId]);comm_put('config',$savedOwnerConfig);}

 // Real recurrence approval and commitment-slot review forms. Relative dates remain future.
 $today=(new DateTimeImmutable('today',new DateTimeZone('Africa/Nairobi')))->modify('+2 days')->format('Y-m-d');
 $recPage=ph_request('/write/program/recurring');ph_check($recPage['status']===200&&str_contains($recPage['body'],'Recurring activities')&&str_contains($recPage['headers']['cache-control']??'','no-store'),'Private recurring activity register renders');
 $createRec=array_replace(ph_form($recPage['body'],'create'),['title'=>'HTTP recurrence fixture','entity'=>'ubunifu-institute','timezone'=>'Africa/Nairobi','first'=>$today,'last'=>$today,'start_time'=>'08:00','end_time'=>'08:30','days'=>[(new DateTimeImmutable($today))->format('N')],'kind'=>'focus','priority'=>'high','notes'=>'']);
 ph_check(ph_request('/write/program/recurring',$createRec)['status']===200,'Recurring approval requires explicit confirmation');
 $createRec['confirm']='1';$rr=ph_request('/write/program/recurring',$createRec);ph_check($rr['status']===302,'Approve finite private recurring series');
 $recPath=parse_url($rr['headers']['location'],PHP_URL_PATH).'?'.parse_url($rr['headers']['location'],PHP_URL_QUERY);
 $recPage=ph_request($recPath);ph_check(str_contains($recPage['body'],'HTTP recurrence fixture')&&str_contains($recPage['body'],'Occurrence register'),'Exact recurring series renders');
 $generate=array_replace(ph_form($recPage['body'],'generate'),['confirm'=>'1']);ph_check(ph_request($recPath,$generate)['status']===302,'Explicit local recurrence generation');
 $recPage=ph_request($recPath);ph_check(str_contains($recPage['body'],'Open original activity'),'Generated activity linked to original occurrence');
 $sourcePage=ph_request('/write/followups?entity=ubunifu-institute');$sourceForm=array_replace(ph_form($sourcePage['body'],'create'),['title'=>'HTTP scheduling fixture','responsible'=>'','entity'=>'ubunifu-institute','due'=>$today,'confirm'=>'1']);
 ph_check(ph_request('/write/followups?entity=ubunifu-institute',$sourceForm)['status']===302,'Create exact source commitment for work slot');
 $slotCommit=array_values(array_filter(comm_records('followup.commitment.'.$actor,5000),static fn($r)=>$r['title']==='HTTP scheduling fixture'))[0];
 $slotPath='/write/program/suggest?commitment='.$slotCommit['id'];$slotPage=ph_request($slotPath);
 ph_check($slotPage['status']===200&&str_contains($slotPage['body'],'HTTP scheduling fixture'),'Exact commitment work-slot page renders');
 $previewFields=array_replace(ph_form($slotPage['body'],'preview'),['first'=>$today,'duration'=>'30','day_start'=>'10:00','day_end'=>'12:00']);$slotPage=ph_request($slotPath,$previewFields);
 ph_check($slotPage['status']===200&&str_contains($slotPage['body'],'Review suggested times')&&str_contains($slotPage['body'],'Save reviewed work slot'),'Bounded reviewed time choices rendered');
 $slotSave=array_replace(ph_form($slotPage['body'],'save'),['slot'=>'0','confirm'=>'1']);
 ph_check(ph_request($slotPath,$slotSave)['status']===302,'Exact reviewed local slot saved');
 $slotPage=ph_request($slotPath);ph_check(str_contains($slotPage['body'],'An activity is already linked'),'Existing linked activity avoids duplicate scheduling');
 ph_check(comm_get('followup.commitment.'.$actor.'.'.$slotCommit['id'])['state']==='open','Scheduling does not mark source complete');
 ph_check(ph_request('/write/program/recurring?id='.str_repeat('9',32))['status']===404,'Unknown private series is unavailable');

 // Original native ChatGPT shortcuts, selected context and local revocation policy.
 $chatPage=ph_request('/write/chatgpt');ph_check($chatPage['status']===200&&str_contains($chatPage['body'],'ChatGPT workspace')&&str_contains($chatPage['headers']['cache-control']??'','no-store'),'Private native ChatGPT workspace renders');
 $native='https://chatgpt.com/g/g-p-'.str_repeat('b',32).'-fixture/project';
 $import=array_replace(ph_form($chatPage['body'],'import'),['links'=>'HTTP original project | '.$native,'entity'=>'ubunifu-institute','workspace'=>'Synthetic workspace']);
 $denied=ph_request('/write/chatgpt',$import);ph_check($denied['status']===200&&str_contains($denied['body'],'Confirm saving'),'Explicit local shortcut retention required');
 $import['confirm']='1';$unsafe=array_replace($import,['links'=>$import['links']."\nhttps://chatgpt.com/share/00000000-0000-4000-8000-000000000002"]);
 ph_check(ph_request('/write/chatgpt',$unsafe)['status']===200&&!comm_get('chatgpt.launchpad.'.$actor),'Invalid mixed batch is atomic');
 ph_check(ph_request('/write/chatgpt',$import)['status']===302,'Save private native address');
 $chatPage=ph_request('/write/chatgpt?entity=ubunifu-institute');ph_check(str_contains($chatPage['body'],'HTTP original project')&&str_contains($chatPage['body'],'href="'.$native.'" target="_blank" rel="noopener noreferrer"'),'Original native address opens directly and safely');
 ph_check(!str_contains(ph_request('/write/chatgpt?entity=goblis-foundation')['body'],'HTTP original project'),'Organisation filter does not display another context');
 $linkForm=array_replace(ph_form($chatPage['body'],'project_link'),['operation'=>'create','request_id'=>bin2hex(random_bytes(16))]);
 $linkBefore=comm_get('chatgpt.launchpad.'.$actor);$linkDenied=ph_request('/write/chatgpt',$linkForm);
 ph_check($linkDenied['status']===200&&comm_get('chatgpt.launchpad.'.$actor)===$linkBefore,'Native association requires explicit confirmation');
 $linkForm['confirm']='1';$linkCreated=ph_request('/write/chatgpt',$linkForm);$linkedShortcut=comm_get('chatgpt.launchpad.'.$actor)['links'][$linkForm['id']];$workingPlan=execproj_owned($actor,$linkedShortcut['local_project']);
 ph_check($linkCreated['status']===302&&$workingPlan['title']==='HTTP original project'&&$workingPlan['entity']==='ubunifu-institute','Create linked working plan from saved native shortcut');
 $workingPage=ph_request('/write/projects?id='.$workingPlan['id']);
 ph_check($workingPage['status']===200&&str_contains($workingPage['body'],'Open original ChatGPT project')&&str_contains($workingPage['body'],$native),'Working plan retains original native project link');
 $workingHome=ph_request('/write');ph_check(str_contains($workingHome['body'],'Local working plan')&&str_contains($workingHome['body'],'/write/projects?id='.$workingPlan['id']),'Dashboard opens linked native project in its local working plan');
 $linkReplay=ph_request('/write/chatgpt',$linkForm);ph_check($linkReplay['status']===200&&comm_get('chatgpt.launchpad.'.$actor)['links'][$linkForm['id']]===$linkedShortcut,'Stale create form cannot duplicate linked plan');
 $linkedPage=ph_request('/write/chatgpt');$unlinkForm=array_replace(ph_form($linkedPage['body'],'project_link'),['operation'=>'unlink','confirm'=>'1']);
 ph_check(ph_request('/write/chatgpt',$unlinkForm)['status']===302&&empty(comm_get('chatgpt.launchpad.'.$actor)['links'][$linkForm['id']]['local_project'])&&execproj_owned($actor,$workingPlan['id'])===$workingPlan,'Unlink preserves both original records');
 db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.execproj_key($actor,$workingPlan['id'])]);
 $chatPage=ph_request('/write/chatgpt?entity=ubunifu-institute');

 $context=array_replace(ph_form($chatPage['body'],'context'),['context_entity'=>'ubunifu-institute','confirm'=>'1']);$contextPage=ph_request('/write/chatgpt',$context);
 ph_check($contextPage['status']===200&&str_contains($contextPage['body'],'Copy reviewed context')&&str_contains($contextPage['body'],'Saved local records only'),'Explicit local context preview is available');
 $edit=array_replace(ph_form($chatPage['body'],'edit'),['title'=>'HTTP original project','workspace'=>'Synthetic workspace','entity'=>'ubunifu-institute','archived'=>'1','confirm'=>'1']);
 ph_check(ph_request('/write/chatgpt',$edit)['status']===302,'Archive only the local shortcut');
 ph_check(!str_contains(ph_request('/write/chatgpt')['body'],'HTTP original project')&&str_contains(ph_request('/write/chatgpt?archived=1')['body'],'HTTP original project'),'Archived local shortcut retained separately');
 $bridge=array_replace(ph_form($chatPage['body'],'bridge'),['bridge_entity'=>'ubunifu-institute','enabled'=>'1','confirm'=>'1']);
 ph_check(ph_request('/write/chatgpt',$bridge)['status']===302&&comm_get('chatgpt.bridge.policy.'.$actor)['enabled'],'Explicit local bridge policy saved without establishing an external connection');
 $bridge['commitments']='1';ph_check(ph_request('/write/chatgpt',$bridge)['status']===302&&comm_get('chatgpt.bridge.policy.'.$actor)['commitments'],'Explicit separate commitment-detail policy saved');
 ph_check(empty(comm_get('chatgpt.bridge.policy.'.$actor)['projects']),'Project detail permission defaults off');
 $bridge['projects']='1';ph_check(ph_request('/write/chatgpt',$bridge)['status']===302&&comm_get('chatgpt.bridge.policy.'.$actor)['projects'],'Explicit separate project-detail permission saved');
 $policyPage=ph_request('/write/chatgpt');ph_check(str_contains($policyPage['body'],'Project details: Allowed for selected context'),'Owner sees current separate project permission');
 unset($bridge['enabled']);ph_check(ph_request('/write/chatgpt',$bridge)['status']===302&&!comm_get('chatgpt.bridge.policy.'.$actor)['enabled']&&empty(comm_get('chatgpt.bridge.policy.'.$actor)['commitments'])&&empty(comm_get('chatgpt.bridge.policy.'.$actor)['projects']),'Revoking bridge disables all local permissions');

 // Independent access export and reviewed recovery into the existing private register.
 $continuity=ph_request('/write/continuity');ph_check($continuity['status']===200&&str_contains($continuity['body'],'Independent workspace &amp; recovery')&&str_contains($continuity['headers']['cache-control']??'','no-store'),'Authenticated continuity centre renders privately');
 $exp=array_replace(ph_form($continuity['body'],'export'),['format'=>'html','confirm'=>'1']);
 $offline=ph_request('/write/continuity',$exp);ph_check($offline['status']===200&&str_contains($offline['headers']['content-disposition']??'','attachment;')&&str_contains($offline['body'],'works without the Waithaka Ndegwa website')&&str_contains($offline['body'],'href="https://chatgpt.com/"')&&!str_contains($offline['body'],$native),'Public-only standalone download contains no native private shortcut');
 $privateExp=array_replace($exp,['private_links'=>'1','deadlines'=>'1','entity'=>'ubunifu-institute']);
 ph_check(str_contains(ph_request('/write/continuity',$privateExp)['body'],'Confirm that the optional private data'),'Private file export requires explicit consent');
 $privateExp['private_consent']='1';$privateFile=ph_request('/write/continuity',$privateExp);ph_check(str_contains($privateFile['headers']['content-disposition']??'','attachment;')&&str_contains($privateFile['body'],'Open commitments')&&!str_contains($privateFile['body'],$native)&&!str_contains($privateFile['body'],'<script>'),'Optional snapshot excludes locally archived shortcut and runs without scripts');
 $bm=ph_request('/write/continuity',array_replace($exp,['format'=>'bookmarks']));ph_check(str_starts_with($bm['body'],'<!DOCTYPE NETSCAPE-Bookmark-file-1>'),'Browser bookmark file available');
 $recovery=array_replace(ph_form($continuity['body'],'preview'),['reference'=>'WN-HTTP-RECOVERY-01','native_source'=>'https://chatgpt.com/c/00000000-0000-4000-8000-000000000099','title'=>'HTTP recovery commitment fixture','responsible'=>'','entity'=>'ubunifu-institute','due'=>'2026-12-10','timezone'=>'Africa/Nairobi','evidence'=>'Synthetic reviewed evidence; action remains open.']);
 $preview=ph_request('/write/continuity',$recovery);ph_check($preview['status']===200&&str_contains($preview['body'],'Review the exact recovery item')&&str_contains($preview['body'],'HTTP recovery commitment fixture'),'Exact recovery item staged for review');
 $decision=array_replace(ph_form($preview['body'],'commit'),['disposition'=>'new']);
 ph_check(str_contains(ph_request('/write/continuity',$decision)['body'],'Confirm that you reviewed'),'No recovery record without confirmation');
 $decision['confirm']='1';$saved=ph_request('/write/continuity',$decision);ph_check($saved['status']===302,'Reviewed local recovery saved');
 $receiptPath=parse_url($saved['headers']['location'],PHP_URL_PATH).'?'.parse_url($saved['headers']['location'],PHP_URL_QUERY);
 $receiptPage=ph_request($receiptPath);ph_check($receiptPage['status']===200&&str_contains($receiptPage['body'],'Retained recovery receipt')&&str_contains($receiptPage['body'],'Open linked commitment'),'Original recovery receipt links to retained obligation');
 $again=ph_request('/write/continuity',$decision);ph_check($again['status']===302&&$again['headers']['location']===$saved['headers']['location'],'Duplicate reviewed submission reopens same receipt');
 $conflicting=ph_request('/write/continuity',array_replace($recovery,['evidence'=>'Different evidence']));ph_check(str_contains($conflicting['body'],'already records different evidence'),'Conflicting stable reference rejected');
 $rows=comm_records('continuity.receipt.'.$actor,2000);ph_check(count($rows)===1&&$rows[0]['disposition']==='new','One receipt retained');
 $commitId=$rows[0]['commitment'];$commitment=comm_get('followup.commitment.'.$actor.'.'.$commitId);ph_check($commitment['state']==='open'&&$commitment['due']==='2026-12-10','Original deadline preserved in open obligation');
 $follow=ph_request('/write/followups?id='.$commitId);ph_check($follow['status']===200&&str_contains($follow['body'],'Recovery source:')&&str_contains($follow['body'],'HTTP recovery commitment fixture'),'Existing deadline register exposes recovery source');
 ph_check(ph_request('/write/continuity?receipt='.str_repeat('9',32))['status']===404,'Unknown private recovery receipt unavailable');

 $jarText=file_get_contents($jar);ph_check(str_contains($jarText,'wn_trust'),'Persistent trust cookie issued');
 $trustCookie=null;foreach(explode("\n",$jarText)as$line){$parts=explode("\t",$line);if(count($parts)===7&&$parts[5]==='wn_trust')$trustCookie=$parts;}ph_check($trustCookie!==null&&$trustCookie[1]==='FALSE'&&(int)$trustCookie[4]>time()+170*86400,'Trust cookie has host-only persistent expiry');
 $before=ph_form($page['body'],'save');ph_expire_sessions();$restored=ph_request('/write/program?date=2026-11-02');ph_check($restored['status']===200&&str_contains($restored['body'],'REVIEWED PRIVATE PROGRAM'),'Ordinary session expiry does not require another login');$after=ph_form($restored['body'],'save');ph_check($before['csrf']===$after['csrf'],'Restoration preserves valid device CSRF forms');
 $trustRows=array_values(array_filter(comm_records('trusted',2000),static fn($r)=>(int)$r['user']===$actor&&empty($r['revoked'])));$currentTrust=$trustRows[0]['id'];$revoke=ph_form($restored['body'],'save');
 ph_check(ph_request('/write/security',['csrf'=>$revoke['csrf'],'action'=>'revoke_session','id'=>$currentTrust])['status']===302,'Device can be revoked through actual security form');ph_check(ph_request('/write/program')['status']===302,'Revoked active device cannot use the portal');
 $login=ph_request('/write/login');ph_request('/write/login',ph_form($login['body'],'login')+['email'=>$email,'password'=>$password,'trust_device'=>'1']);$restored=ph_request('/write/program');
 $csrf=ph_form($restored['body'],'save');ph_check(ph_request('/write/logout',['csrf'=>$csrf['csrf']])['status']===302,'Explicit sign-out');ph_check(ph_request('/write/program')['status']===302,'Sign-out cannot auto-restore');
 $login=ph_request('/write/login');ph_request('/write/login',ph_form($login['body'],'login')+['email'=>$email,'password'=>$password]);ph_expire_sessions();ph_check(ph_request('/write/program')['status']===302,'Shared-device opt-out is respected');
 echo 'Program and trusted-device HTTP checks: '.$checks.' passed.'.PHP_EOL;
}finally{
 ph_expire_sessions();
 if($actor){foreach(['letter.ai.receipts.','letter.profile.','speech.ai.receipts.','chatgpt.launchpad.','chatgpt.bridge.policy.','continuity.preview.']as$prefix)db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.$prefix.$actor]);db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.planner.commitment.preview.'.$actor]);foreach(comm_records('document.inbox.'.$actor,200)as$d){if(($d['driver']??'')==='local'&&preg_match('~^release-proofs/executive-documents/[0-9]{4}/[0-9]{2}/[a-f0-9]{32}-[a-f0-9]{64}\\.bin$~D',(string)($d['storage_key']??''))){$p=dirname(__DIR__).'/storage/'.$d['storage_key'];if(is_file($p))unlink($p);}}foreach(['relationship.record.','letter.folder.','letter.signature.','customjob.profile.','customjob.rate.','customjob.job.','customjob.identity.','speech.record.','field.trip.','field.session.','document.inbox.','document.program.receipt.','planner.import.','followup.commitment.','followup.briefing.','executive.project.','planner.series.','continuity.receipt.']as$prefix)db()->prepare('DELETE FROM settings WHERE setting_key LIKE ?')->execute(['communication.'.$prefix.$actor.'.%']);foreach(['trusted','session']as$prefix)foreach(comm_records($prefix,2000)as$r)if((int)($r['user']??0)===$actor)db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.'.$prefix.'.'.$r['id']]);db()->prepare('DELETE FROM settings WHERE setting_key LIKE ?')->execute(['communication.planner.item.'.$actor.'.%']);db()->prepare('DELETE FROM settings WHERE setting_key LIKE ?')->execute(['communication.notes.'.$actor.'.%']);db()->prepare('DELETE FROM settings WHERE setting_key LIKE ?')->execute(['communication.meeting.workbench.'.$actor.'.%']);db()->prepare('DELETE FROM users WHERE id=?')->execute([$actor]);}
 if(is_file($jar))unlink($jar);
}

