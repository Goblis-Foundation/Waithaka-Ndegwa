<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require dirname(__DIR__).'/app/newsletter.php';
require dirname(__DIR__).'/app/newsletter_routes.php';

$checks=0;
function inbox_test(bool $condition,string $reason):void{
    if(!$condition)throw new RuntimeException($reason);
    $GLOBALS['checks']++;
}
function inbox_reject(callable $attempt):void{
    $before=$GLOBALS['records'];
    try{$attempt();}catch(NewsletterValidationException|NewsletterConflictException){
        inbox_test($before===$GLOBALS['records']&&!db()->inTransaction(),'Rejected checks changed the record or left a transaction open.');
        return;
    }
    throw new RuntimeException('Invalid check accepted.');
}
final class InboxFixture {
    public array $row=[];
    private bool $active=false;
    private bool $matched=false;
    function beginTransaction():void{$this->active=true;}
    function inTransaction():bool{return $this->active;}
    function commit():void{$this->active=false;}
    function rollBack():void{$this->active=false;}
    function prepare(string $sql):self{
        inbox_test($this->active&&str_starts_with($sql,'SELECT ')&&str_contains($sql,'FOR UPDATE'),'Only a locked delivery lookup is allowed.');
        return $this;
    }
    function execute(array $params):void{$this->matched=$params===[$this->row['campaign_id'],$this->row['id']];}
    function fetch():array|false{return $this->matched?$this->row:false;}
}
function db():InboxFixture{return $GLOBALS['fixture'];}
function comm_config():array{return ['owner'=>$GLOBALS['owner']];}
function comm_lock(string $key,callable $work):mixed{
    $GLOBALS['held']=$key;
    try{return $work();}finally{$GLOBALS['held']=null;}
}
function comm_get(string $key):array{return $GLOBALS['records'][$key]??[];}
function comm_put(string $key,array $record):void{
    inbox_test($key===$GLOBALS['held']&&db()->inTransaction(),'An observation requires both locks.');
    $GLOBALS['records'][$key]=$record;
}
function url(string $path):string{return $path;}
function asset(string $path):string{return '/assets/'.$path;}
function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
function flashes():array{return [];}
function csrf_field():string{return '<input name="csrf" value="fixture">';}
function app_config(string $key,mixed $default=null):mixed{return $default;}
function inbox_report(bool $inboxOwner,array $campaign,array $deliveries,array $inboxHistory):string{
    $counts=$events=[];$pageNumber=1;
    ob_start();require dirname(__DIR__).'/views/write/newsletter_report.php';return (string)ob_get_clean();
}

$owner=1;$fixture=new InboxFixture();$records=[];
$campaign=['id'=>2,'scheduled_revision_id'=>3,'approved_revision_id'=>3,'title'=>'Fixture edition','status'=>'completed','audience_size'=>1];
$row=['id'=>4,'campaign_id'=>2,'revision_id'=>3,'subscriber_id'=>5,'email'=>'fixture-recipient','email_hash'=>newsletter_email_hash('fixture-recipient'),
    'accepted_at'=>'2026-01-10 18:00:00','feedback_at'=>null,'status'=>'accepted']+$campaign;
$fixture->row=$row;
$input=['delivery_id'=>'4','revision_id'=>'3','version'=>'0','checked_mailbox'=>'1','outcome'=>'missing'];
foreach([0,2]as$actor)inbox_reject(fn()=>newsletter_inbox_save(2,$actor,$input));
foreach(['revision_id'=>'9','delivery_id'=>'6','checked_mailbox'=>'0','outcome'=>'delivered','version'=>'00']as$key=>$value){
    inbox_reject(fn()=>newsletter_inbox_save(2,1,[$key=>$value]+$input));
}
inbox_reject(fn()=>newsletter_inbox_save(7,1,$input));
inbox_reject(fn()=>newsletter_inbox_save(2,1,['outcome'=>[]]+$input));
foreach(['pending','queued','ambiguous','bounced','complained','failed','suppressed','cancelled']as$status){
    $fixture->row=['status'=>$status]+$row;
    inbox_reject(fn()=>newsletter_inbox_save(2,1,$input));
}
foreach(['scheduled_revision_id'=>null,'approved_revision_id'=>8,'accepted_at'=>null,'email'=>'changed','subscriber_id'=>null]as$key=>$value){
    $fixture->row=[$key=>$value]+$row;
    inbox_reject(fn()=>newsletter_inbox_save(2,1,$input));
}
$fixture->row=$row;
newsletter_inbox_save(2,1,$input);
inbox_reject(fn()=>newsletter_inbox_save(2,1,$input));
$fixture->row=['status'=>'delivered']+$row;
newsletter_inbox_save(2,1,['version'=>'1','outcome'=>'inbox']+$input);
$history=newsletter_inbox_history(2,1);
inbox_test(array_column($history,'outcome')===['missing','inbox']&&$fixture->row['status']==='delivered','Separate observations retain provider feedback.');
inbox_test(!str_contains(json_encode($records),'fixture-recipient')&&array_keys($history[0])===['delivery','revision','outcome','recorded_at'],'Only minimal evidence is stored.');
inbox_test(!newsletter_inbox_history(2,2)&&!newsletter_inbox_history(9,1),'Checks stay within one owner and edition.');
$owner=2;
inbox_test(!newsletter_inbox_history(2,1)&&!newsletter_inbox_history(2,2),'Owner changes isolate private history.');
$owner=1;
$html=inbox_report(true,$campaign,[$row],$history);
inbox_test(str_contains($html,'Found in inbox · recorded')&&str_contains($html,'name="csrf"')&&str_contains($html,'name="version" value="2"'),'Owner can record and review a check.');
$html=inbox_report(false,$campaign,[$row],$history);
inbox_test(!str_contains($html,'inbox-check')&&!str_contains($html,'Owner mailbox checks'),'Other writers see no private observations or form.');
$html=inbox_report(true,$campaign,[['status'=>'bounced']+$row],$history);
inbox_test(!str_contains($html,'inbox-check')&&str_contains($html,'Bounced')&&str_contains($html,'Owner mailbox checks'),'Later negative feedback closes entry and preserves history.');
echo "PASS: $checks newsletter campaign observation checks. No mail sent.\n";
