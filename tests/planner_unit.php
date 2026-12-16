<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/functions.php';
require dirname(__DIR__).'/app/reader.php';
require dirname(__DIR__).'/app/communication.php';
require dirname(__DIR__).'/app/planner.php';
require dirname(__DIR__).'/app/trusted_devices.php';
$CONFIG=['base_url'=>'https://www.waithakandegwa.com','app_key'=>'fixture-only'];
function pc(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function pr(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected rejected input.');}
$input=['title'=>'Project visit','start'=>'2026-11-02T09:00','end'=>'2026-11-02T10:00','location'=>'Nairobi','kind'=>'project','latitude'=>'-1.2','longitude'=>'36.8'];
$r=planner_fields($input,'Africa/Nairobi');pc($r['end']-$r['start']===3600,'Timezone interval');pc(str_contains(planner_maps($r),'query=-1.2%2C36.8'),'Coordinate Maps target');pc(str_contains(planner_maps($r,true),'destination='),'Directions target');
pr(fn()=>planner_time('2026-02-30T09:00+03:00','Africa/Nairobi'));pr(fn()=>planner_time('2026-03-08T02:30','America/New_York'));pr(fn()=>planner_time('2026-11-01T01:30','America/New_York'));
pc(planner_time('2026-11-01T01:30-04:00','America/New_York')!==planner_time('2026-11-01T01:30-05:00','America/New_York'),'Explicit DST offsets respected');
pr(fn()=>planner_fields($input+['recipients'=>"bad\r\nBcc:someone@example.invalid"],'Africa/Nairobi'));
pr(fn()=>planner_fields(array_replace($input,['end'=>'2026-11-02T08:00']),'Africa/Nairobi'));
pr(fn()=>planner_fields(array_replace($input,['latitude'=>'91']),'Africa/Nairobi'));
$parsed=planner_parse("title,start,end,recipients\nReview,2026-11-02T09:00,2026-11-02T10:00,unreviewed@example.invalid\n",'csv','Africa/Nairobi');pc(count($parsed['rows'])===1&&$parsed['rows'][0]['recipients']===[],'Import cannot smuggle notice recipients');
$many="title,start,end\n".str_repeat("Review,2026-11-02T09:00,2026-11-02T10:00\n",101);pr(fn()=>planner_parse($many,'csv','Africa/Nairobi'));
$ics="BEGIN:VCALENDAR\nBEGIN:VEVENT\nDTSTART;VALUE=DATE:20261102\nDTEND;VALUE=DATE:20261103\nSUMMARY:Planning day\nEND:VEVENT\nEND:VCALENDAR";
pc(planner_parse($ics,'ics','Africa/Nairobi')['rows'][0]['end']-planner_parse($ics,'ics','Africa/Nairobi')['rows'][0]['start']===86400,'All-day exclusive end');
pr(fn()=>planner_parse(str_replace('SUMMARY:','RRULE:FREQ=DAILY'."\nSUMMARY:",$ics),'ics','UTC'));
pr(fn()=>planner_parse(str_replace('20261102','20261340',$ics),'ics','UTC'));
pc(!planner_calendar_write_allowed(['https://www.googleapis.com/auth/calendar.readonly']),'Read-only cannot mutate calendar');pc(planner_calendar_write_allowed(['https://www.googleapis.com/auth/calendar.events']),'Event-edit grant accepted');
$a=$r+['status'=>'planned'];$b=array_replace($a,['start'=>$r['end'],'end'=>$r['end']+3600]);pc(planner_conflicts([$a,$b])===[],'Adjacent events do not overlap');$b['start']--;pc(count(planner_conflicts([$a,$b]))===1,'Actual conflict exposed');
pc(app_trust_choice('1')&&!app_trust_choice('0')&&!app_trust_choice(null)&&!app_trust_choice([]),'Only explicit private-device choice enables trust');
$token=str_repeat('a',64);$trust=['user'=>1,'hash'=>hash('sha256',$token),'epoch'=>'epoch','expires'=>2000,'revoked'=>false];pc(app_trust_valid($trust,$token,'epoch',1000),'Valid remembered credential');pc(!app_trust_valid($trust,$token,'new-epoch',1000),'Password change invalidates trust');pc(!app_trust_valid($trust,'other','epoch',1000),'Wrong token rejected');pc(!app_trust_valid($trust,$token,'epoch',2000),'Expired device rejected');pc(!app_trust_valid(array_replace($trust,['revoked'=>true]),$token,'epoch',1000),'Revoked device rejected');
echo "PASS: program parsing, DST, maps, review boundaries, calendar scopes and trusted-device policy.\n";

$schema=planner_openai_schema();pc($schema['additionalProperties']===false&&$schema['properties']['rows']['maxItems']===100,'Strict structured extraction stays bounded');pc(count($schema['properties']['rows']['items']['required'])===5,'Every extracted field is declared in the strict schema');

pc(planner_reminder_times(['start'=>10000,'reminder'=>15],'staggered')===[9100,9700,10000],'Staggered plan has lead, five-minute and start-time alerts');
pc(planner_reminder_times(['start'=>10000,'reminder'=>0],'staggered')===[],'Disabled entries never gain reminders');
pc(planner_reminder_times(['start'=>10000,'reminder'=>5],'staggered')===[9700,10000],'Five-minute lead is not duplicated');
pc(planner_reminder_latest([9100,9700,10000],9800)===9700,'Late worker selects only latest due stage');
pc(planner_reminder_times(['start'=>10000,'reminder'=>15,'snooze_until'=>9500],'staggered')===[9500,9700,10000],'Snooze suppresses previous stages but keeps future stages');
$move=planner_remote_times(['start'=>['dateTime'=>'2026-11-02T09:00:00+03:00']],['new_start'=>'2026-11-03T11:00','new_end'=>'2026-11-03T12:00'],'Africa/Nairobi');
pc($move['start']['dateTime']==='2026-11-03T08:00:00+00:00'&&$move['end']['dateTime']==='2026-11-03T09:00:00+00:00','Date and time can change together with explicit timezone');
$allDay=planner_remote_times(['start'=>['date'=>'2026-11-02']],['new_start_date'=>'2026-11-04','new_last_date'=>'2026-11-05'],'Africa/Nairobi');
pc($allDay===['start'=>['date'=>'2026-11-04'],'end'=>['date'=>'2026-11-06']],'Inclusive all-day last date becomes Google exclusive end date');
pr(fn()=>planner_remote_times(['start'=>['dateTime'=>'x']],['new_start'=>'2026-11-03T12:00','new_end'=>'2026-11-03T11:00'],'Africa/Nairobi'));
echo "PASS: staged reminder timing, no catch-up burst, snooze and timed/all-day rescheduling.\n";

pc(planner_reminder_times(['start'=>10000,'reminder'=>20],'paired')===[8800,9400],'Exactly two default leads: 20 and 10 minutes');
pc(planner_reminder_times(['start'=>10000,'reminder'=>0],'paired')===[],'Opt-out remains silent');
pc(planner_reminder_latest([8800,9400],9500)===9400,'Only latest paired stage after reconnect');
$p=planner_pair_preference_migration(['timezone'=>'Europe/London','sync'=>true,'booking_reminder'=>0,'reminder_sequence'=>'single','other'=>'retained']);pc($p['timezone']==='Europe/London'&&$p['sync']&&$p['booking_reminder']===0&&$p['reminder_sequence']==='paired'&&$p['other']==='retained','Owner migration preserves timezone, sync, opt-out and other values');pc(planner_pair_preference_migration(array_replace($p,['reminder_sequence'=>'single']))['reminder_sequence']==='single','Subsequent explicit changes are not overwritten');
$empty=['error'=>UPLOAD_ERR_NO_FILE];$upload=['error'=>UPLOAD_ERR_OK];pc(planner_import_source(['program'=>$empty,'program_camera'=>$upload],'')==='program_camera','Camera capture selected');pc(planner_import_source(['program'=>$upload,'program_camera'=>$empty],'')==='program','File upload selected');pc(planner_import_source([], '2026-12-11 | 09:00 | 10:00 | Review')==='text','Text selected');pr(fn()=>planner_import_source(['program'=>$upload,'program_camera'=>$upload],''));pr(fn()=>planner_import_source(['program_camera'=>$upload],'text'));pr(fn()=>planner_import_source([],''));pc(planner_import_source(['program_camera'=>['error'=>UPLOAD_ERR_INI_SIZE]],'')==='program_camera','Failed capture cannot silently fall back to text');
echo "PASS: paired reminders, one-time owner preference migration and mutually exclusive document/camera/text intake.\n";


// Disposable synthetic Office fixtures: no AI calls or provider actions.
function planner_office_fixture(array $parts,callable $check):void {
 $path=tempnam(sys_get_temp_dir(),'wk-office-');if($path===false)throw new RuntimeException('Cannot create Office fixture.');
 try{$z=new ZipArchive();if($z->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Cannot create Office archive.');foreach($parts as$name=>$xml)if(!$z->addFromString($name,$xml))throw new RuntimeException('Cannot create Office fixture part.');$z->close();$check($path);}finally{unlink($path);}
}
$main='http://schemas.openxmlformats.org/spreadsheetml/2006/main';$rels='http://schemas.openxmlformats.org/officeDocument/2006/relationships';$package='http://schemas.openxmlformats.org/package/2006/relationships';
$xlsx=[
 'xl/workbook.xml'=>'<workbook xmlns="'.$main.'" xmlns:r="'.$rels.'"><workbookPr date1904="1"/><sheets><sheet name="Programme" sheetId="1" r:id="rId2"/><sheet name="Second" sheetId="2" state="hidden" r:id="rId1"/></sheets></workbook>',
 'xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="'.$package.'"><Relationship Id="rId2" Type="'.$rels.'/worksheet" Target="/xl/worksheets/sheet2.xml"/><Relationship Id="rId1" Type="'.$rels.'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
 'xl/sharedStrings.xml'=>'<sst xmlns="'.$main.'"><si><r><t>Review </t></r><r><t>programme</t></r></si></sst>',
 'xl/styles.xml'=>'<styleSheet xmlns="'.$main.'"><numFmts><numFmt numFmtId="164" formatCode="yyyy-mm-dd hh:mm"/></numFmts><cellXfs><xf numFmtId="0"/><xf numFmtId="164"/></cellXfs></styleSheet>',
 'xl/worksheets/sheet2.xml'=>'<worksheet xmlns="'.$main.'"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>title</t></is></c><c r="C1" t="inlineStr"><is><t>start</t></is></c><c r="D1" t="inlineStr"><is><t>end</t></is></c><c r="E1" t="inlineStr"><is><t>project</t></is></c></row><row r="2"><c r="A2" t="s"><v>0</v></c><c r="C2" t="d"><v>2026-12-12T09:00:00</v></c><c r="D2" t="d"><v>2026-12-12T10:00:00</v></c><c r="E2" t="inlineStr"><is><t>Programme X</t></is></c></row><row r="3"><c r="A3" t="inlineStr"><is><t>Ambiguous serial</t></is></c><c r="C3" s="1"><v>45000.5</v></c><c r="D3" s="1"><v>45000.6</v></c></row><row r="4"><c r="A4" t="str"><f>UNTRUSTED()</f><v>Cached title</v></c><c r="C4" t="d"><v>2026-12-12T11:00:00</v></c><c r="D4" t="d"><v>2026-12-12T12:00:00</v></c></row></sheetData></worksheet>',
 'xl/worksheets/sheet1.xml'=>'<worksheet xmlns="'.$main.'"><sheetData/></worksheet>'
];
planner_office_fixture($xlsx,function($path){
 $doc=planner_office_extract($path,'xlsx');
 pc(array_keys($doc['sources'])===['W1:R1','W1:R2','W1:R3','W1:R4'],'Worksheet order is determined by relationships; cell references are preserved');
 pc(count($doc['sheets'])===2&&$doc['sheets'][1]['name']==='Second','Hidden worksheets remain in extraction');
 pc(str_contains($doc['text'],'Workbook date system: 1904')&&str_contains($doc['text'],'45000.5')&&str_contains($doc['text'],'yyyy-mm-dd hh:mm')&&str_contains($doc['text'],'UNTRUSTED()'),'Numeric formats and cached formulas are retained without evaluation');
 $result=planner_office_local_rows($doc,'Africa/Nairobi');pc(count($result['rows'])===1&&$result['rows'][0]['title']==='Review programme'&&$result['rows'][0]['source_ref']==='W1:R2'&&$result['rows'][0]['project']==='Programme X','Literal date columns import locally with provenance');
 pc($result['rows'][0]['recipients']===[]&&count($result['warnings'])>=3,'Formulas and ambiguous serial dates do not become local actions');
 pr(fn()=>planner_office_extract($path,'pptx'));
});
$bad=$xlsx;$bad['xl/_rels/workbook.xml.rels']=str_replace('Target="/xl/worksheets/sheet2.xml"','Target="https://example.invalid/sheet.xml" TargetMode="External"',$bad['xl/_rels/workbook.xml.rels']);
planner_office_fixture($bad,fn($path)=>pr(fn()=>planner_office_extract($path,'xlsx')));
$bad=$xlsx;$bad['xl/vbaProject.bin']='synthetic macro';planner_office_fixture($bad,fn($path)=>pr(fn()=>planner_office_extract($path,'xlsx')));
$bad=$xlsx;$bad['xl/workbook.xml']='<!DOCTYPE workbook [<!ENTITY source "refused">]>'.$bad['xl/workbook.xml'];planner_office_fixture($bad,fn($path)=>pr(fn()=>planner_office_extract($path,'xlsx')));
$p='http://schemas.openxmlformats.org/presentationml/2006/main';$a='http://schemas.openxmlformats.org/drawingml/2006/main';
$pptx=[
 'ppt/presentation.xml'=>'<p:presentation xmlns:p="'.$p.'" xmlns:r="'.$rels.'"><p:sldIdLst><p:sldId id="256" r:id="rId2"/><p:sldId id="257" r:id="rId1"/></p:sldIdLst></p:presentation>',
 'ppt/_rels/presentation.xml.rels'=>'<Relationships xmlns="'.$package.'"><Relationship Id="rId2" Type="'.$rels.'/slide" Target="slides/slide2.xml"/><Relationship Id="rId1" Type="'.$rels.'/slide" Target="slides/slide1.xml"/></Relationships>',
 'ppt/slides/slide2.xml'=>'<p:sld xmlns:p="'.$p.'" xmlns:a="'.$a.'"><p:cSld><p:spTree><p:sp><p:txBody><a:p><a:r><a:t>First in presentation</a:t></a:r></a:p></p:txBody></p:sp><p:graphicFrame><a:graphic><a:graphicData><a:tbl><a:tr><a:tc><a:txBody><a:p><a:r><a:t>Table cell</a:t></a:r></a:p></a:txBody></a:tc></a:tr></a:tbl></a:graphicData></a:graphic></p:graphicFrame></p:spTree></p:cSld></p:sld>',
 'ppt/slides/slide1.xml'=>'<p:sld xmlns:p="'.$p.'" xmlns:a="'.$a.'"><p:cSld><p:spTree><p:sp><p:txBody><a:p><a:r><a:t>Second in presentation</a:t></a:r></a:p></p:txBody></p:sp></p:spTree></p:cSld></p:sld>'
];
planner_office_fixture($pptx,function($path){
 $doc=planner_office_extract($path,'pptx');pc(array_keys($doc['sources'])===['S1:P1','S1:P2','S2:P1']&&str_contains($doc['sources']['S1:P1'],'First in presentation')&&str_contains($doc['sources']['S1:P2'],'Table cell'),'PowerPoint preserves actual slide order and table-cell paragraphs');
});
$schema=planner_openai_schema(true);pc(in_array('source_ref',$schema['properties']['rows']['items']['required'],true),'Office AI structured response must contain a source reference');
echo "PASS: bounded Office extraction, literal worksheet import, source references, archive safety and no external actions.\n";


$coverage=planner_coverage_intervals([[30,50],[5,25],[20,35],[50,60],[80,120],[0,5],[100,150]],10,100);
pc($coverage===['blocks'=>[[10,60],[80,100]],'total'=>2],'Calendar coverage clips to local day, merges overlap/adjacency and excludes outside intervals');
$intervals=[];for($i=0;$i<15;$i++)$intervals[]=[$i*10,$i*10+5];
$coverage=planner_coverage_intervals($intervals,0,200);pc($coverage['total']===15&&count($coverage['blocks'])===12,'Calendar coverage retains exact block count with bounded display');
pc(planner_coverage_intervals([[0,10],[100,110]],10,100)===['blocks'=>[],'total'=>0],'Exclusive day boundaries do not create phantom busy blocks');
$rejected=false;try{planner_coverage_intervals([[20,10]],0,100);}catch(RuntimeException){$rejected=true;}pc($rejected,'Invalid intervals cannot be shown as empty availability');
echo "PASS: read-only calendar coverage clipping, coalescing, display bounds and invalid interval handling.\n";

$reviewNow=strtotime('2026-12-16T21:00:00Z'); // Midnight in Nairobi, still 16 December in New York.
$draft=['id'=>str_repeat('a',32),'owner'=>41,'state'=>'draft','title'=>'Review plan','entity'=>'personal','timezone'=>'Africa/Nairobi',
 'items'=>[['due'=>'2026-12-20'],['due'=>'2026-12-16','evidence'=>'private fixture'],['due'=>'2026-12-17'],['due'=>''],['due'=>'2026-12-21']],
 'ai_attempts'=>[['state'=>'attempting','at'=>$reviewNow-119],['state'=>'completed','result'=>['audit'=>'private fixture']]]];
$ny=array_replace($draft,['id'=>str_repeat('b',32),'timezone'=>'America/New_York','items'=>[['due'=>'2026-12-16']]]);
$unknown=array_replace($draft,['id'=>str_repeat('c',32),'items'=>[],'ai_attempts'=>[['state'=>'attempting','at'=>$reviewNow-120],['state'=>'unconfirmed']]]);
$empty=array_replace($draft,['id'=>str_repeat('d',32),'items'=>[]]);
$undated=array_replace($draft,['id'=>str_repeat('e',32),'items'=>[['due'=>'']]]);
$reviewPlans=[$empty,$unknown,$undated,$ny,$draft,array_replace($draft,['owner'=>42]),array_replace($draft,['state'=>'cancelled']),array_replace($draft,['state'=>'committed'])];
$reviewBefore=$reviewPlans;
$queue=actionplan_review_queue(41,$reviewPlans,$reviewNow);
pc(array_column($queue['rows'],'id')===[$draft['id'],$ny['id'],$unknown['id'],$undated['id'],$empty['id']],'Only owned drafts, with overdue, today, uncertain receipts and undated proposals before empty drafts');
pc($queue['overdue']===1&&$queue['today']===2&&$queue['undated']===2,'Count individual actions by their saved timezone, excluding empty drafts');
pc($queue['rows'][0]['counts']===['overdue'=>1,'today'=>1,'soon'=>1,'later'=>1,'undated'=>1],'Preserve mixed deadline categories in one plan');
pc($queue['rows'][0]['due_sort']===$reviewNow&&$queue['rows'][1]['due_sort']===strtotime('2026-12-17T05:00:00Z'),'Order by end of the earliest proposed day in its own timezone');
pc($queue['uncertain']===2&&$queue['rows'][2]['uncertain']===2&&$queue['rows'][0]['uncertain']===0,'Flag interrupted and unconfirmed receipts without treating current or completed attempts as failures');
pc($reviewBefore===$reviewPlans&&!str_contains(json_encode($queue,JSON_THROW_ON_ERROR),'private fixture'),'Projection leaves plans intact and excludes evidence and AI results');
pc(actionplan_review_queue(0,$reviewPlans,$reviewNow)['rows']===[],'No anonymous draft review');
pr(static fn()=>actionplan_review_queue(41,[array_replace($draft,['id'=>'?action=commit'])],$reviewNow));
pr(static fn()=>actionplan_review_summary(array_replace($draft,['items'=>[['due'=>'2026-02-31']]]),$reviewNow));
echo "PASS: private draft deadlines, local boundaries, uncertain AI receipts and read-only projection.\n";
$renderDrafts=static function(array $actionRows,int $now):string{
 $actionPlan=$actionSource=null;$actionError='';$actionPreferences=['paused'=>true,'version'=>1];
 $actionReview=actionplan_review_queue(41,$actionRows,$now);
 ob_start();
 try{require dirname(__DIR__).'/views/write/action_inbox.php';return (string)ob_get_contents();}
 finally{ob_end_clean();}
};
$preview=$renderDrafts([$draft,$ny,$unknown,$empty,$undated,array_replace($empty,['id'=>str_repeat('f',32)]),array_replace($empty,['id'=>str_repeat('1',32),'title'=>'<b>Fixture</b>'])],$reviewNow);
pc(str_contains($preview,'Drafts awaiting review (7)')&&str_contains($preview,'Show 1 more draft'),'Long lists retain every plan behind an expandable summary');
pc(str_contains($preview,'?id='.$unknown['id'].'#ai-receipts')&&!str_contains($preview,'?id='.$draft['id'].'#ai-receipts'),'Direct receipt links target only plans with uncertain outcomes');
pc(str_contains($preview,'&lt;b&gt;Fixture&lt;/b&gt;')&&!str_contains($preview,'<b>Fixture</b>')&&!str_contains($preview,'private fixture'),'Render escaped titles and withhold draft evidence and provider responses');
pc(!str_contains($preview,'value="commit"')&&!str_contains($preview,'value="ai-infer"')&&!str_contains($renderDrafts([],$reviewNow),'Drafts awaiting review'),'No approval or provider form on queue and no empty summary');
echo "PASS: draft review rendering, disclosure limits, context links and empty state.\n";
