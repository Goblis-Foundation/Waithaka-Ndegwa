<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../app/publishing_desk_routes.php';
function desk_expect(bool $ok):void{if(!$ok)throw new LogicException('Unexpected unavailable listing response');}
function ol_dispatch(string $path):bool{return false;}
function ux_dispatch(string $path):bool{return false;}
function commercial_dispatch(string $path):bool{return false;}
function is_post():bool{return false;}
function journeys_method(array $methods):void{desk_expect($methods===['GET','HEAD']);}
function private_response_headers():void{$GLOBALS['private_headers']=true;}
function desk_all():array{return $GLOBALS['listings'];}
function desk_path(array $item):string{return $item['path'];}
function opportunity_person_visible_record(array $item):bool{return false;}
function asset(string $path):string{return $path;}
function url(string $path):string{return $path;}
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function render(string $view,array $data):void{
    desk_expect($view==='desk/message'&&$data['seo']['robots']==='noindex,nofollow'&&$data['suppressAnalytics']);
    extract($data,EXTR_SKIP);
    require __DIR__.'/../views/desk/message.php';
}
function desk_missing_page(string $path,array $rows):string{
    $GLOBALS['listings']=$rows;
    $GLOBALS['private_headers']=false;
    http_response_code(200);
    ob_start();
    desk_expect(desk_dispatch($path));
    $html=ob_get_clean();
    desk_expect(http_response_code()===404&&$GLOBALS['private_headers']&&str_contains($html,'href="/contact"'));
    return $html;
}
$path='/opportunities/sample-call';
$row=['path'=>$path,'public'=>['title'=>'Hidden fixture'],'public_visible'=>true,'kind'=>'opportunity','state'=>'published'];
$missing=desk_missing_page($path,[]);
desk_expect(str_contains($missing,'href="/opportunities"')&&str_contains($missing,'href="/opportunities/countries"'));
foreach([['state'=>'withdrawn'],['public_visible'=>false],['public'=>null],[]]as$override){
    desk_expect(desk_missing_page($path,[$override+$row])===$missing);
}
$partner=desk_missing_page('/partner-stories/sample-story',[]);
desk_expect(str_contains($partner,'href="/partner-stories"')&&!str_contains($partner,'href="/opportunities"'));
ob_start();
desk_render('message',['heading'=>'Private workspace','message'=>'Request a new link.'],'Private','/client/test',true);
$private=ob_get_clean();
desk_expect(!str_contains($private,'Browse')&&str_contains($private,'href="/contact"'));
echo "PASS: unavailable listing routes and private client separation.\n";

require __DIR__.'/../app/opportunity_round_notes.php';
$base=['kind'=>'opportunity','public_visible'=>true,'state'=>'closed'];
$alu=$base+['slug'=>'mastercard-foundation-scholars-alu-open','fields'=>['verified_on'=>'2026-11-06',
    'deadline_mode'=>'unknown','deadline_label'=>"Admissions currently open; confirm ALU's current application deadline"]];
$graduate=$base+['slug'=>'mbzuai-graduate-scholarships-2027','fields'=>['verified_on'=>'2026-11-05',
    'deadline_mode'=>'fixed','deadline'=>strtotime('2026-12-15 16:00:00 Africa/Nairobi')]];
foreach([$alu,$graduate]as$entry){
    $note=opportunity_round_note($entry,true,false);
    desk_expect(count($note['sources'])===2);
    desk_expect(opportunity_round_note($entry,false,false)===null);
    desk_expect(opportunity_round_note($entry,true,true)===null);
    foreach([['slug'=>'another-round'],['state'=>'withdrawn'],['public_visible'=>false],['lifecycle'=>['revisions'=>[['at'=>1]]]],
        ['fields'=>['sponsored'=>true]+$entry['fields']],['fields'=>['verified_on'=>'2026-12-17']+$entry['fields']],
        ['fields'=>['deadline'=>1]+$entry['fields']]]as$change){
        desk_expect(opportunity_round_note($change+$entry,true,false)===null);
    }
}
echo "PASS: closed-round updates stay separate from revised, paid and unpublished records.\n";
