<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/ubunifu_events.php';
require dirname(__DIR__).'/app/ubunifu_public_catalogue.php';
$store=[];$calls=[];
function comm_lock(string $key,callable $work):mixed{return $work();}
function comm_get(string $key,array $default=[]):array{return $GLOBALS['store'][$key]??$default;}
function comm_put(string $key,array $value):void{$GLOBALS['store'][$key]=$value;}
function chk(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$now=strtotime('2026-12-06T12:00:00Z');
$c=['id'=>'bootcamp:12','title'=>'Public cohort fixture','programme'=>'launch-bootcamp','status'=>'completed','start_date'=>'2026-11-10','end_date'=>'2026-11-30','location'=>'Kilifi','cohort_type'=>'Physical','sector'=>'Agriculture','published_capacity'=>12,'url'=>UBIP_ORIGIN.'/bootcamp#bc-cohorts'];
$p=['id'=>'partner:goblis-foundation','slug'=>'goblis-foundation','name'=>'Goblis Foundation','category'=>'Public partner','public_role'=>'Public role only','website'=>'https://www.goblisfoundation.org/','url'=>UBIP_ORIGIN.'/partners'];
$g=['id'=>'foundation-course','title'=>'Foundation Course','url'=>UBIP_ORIGIN.'/courses/foundation'];
$rows=['cohorts'=>[$c],'partners'=>[$p],'programmes'=>[$g]];
$feed=static fn(string $kind,array $items,int $time)=>['schema'=>'ubunifu-public-'.$kind.'/v1','source'=>'ubunifu','complete'=>true,'generated_at'=>$time,'count'=>count($items),$kind=>$items];
chk(ubip_public_state('cohorts',[],$now)['state']==='unavailable','Missing feed is not confirmed empty');
$first=ubip_sync(static function($kind)use($rows,$feed,$now){$GLOBALS['calls'][]=$kind;return $feed($kind,$rows[$kind],$now);},$now);
chk($first===['checked'=>3,'failed'=>0,'prepared'=>3]&&count($calls)===3,'Three independent validated collections');
chk(ubip_public_state('cohorts',null,$now)['items'][0]['published_capacity']===12,'Capacity remains source capacity, not attendance');
chk(ubip_public_state('partners',null,$now)['items'][0]['name']==='Goblis Foundation','Approved partner preserved');
chk(ubip_sync(static function(){throw new LogicException('Must not fetch');},$now+30)['checked']===0,'Fifteen-minute bound');
$old=$store[ubip_storage('partners')]['accepted'];
$r=ubip_sync(static function($kind)use($feed,$now,$g){if($kind==='partners')throw new RuntimeException('Outage');return $feed($kind,$kind==='programmes'?[$g]:[],$now+900);},$now+900);
chk($r['checked']===3&&$r['failed']===1&&$r['prepared']===1,'A failed partner feed does not stop other collections');
chk(ubip_public_state('cohorts',null,$now+900)===['state'=>'available','checked_at'=>$now+900,'items'=>[]],'Authoritative empty replacement removes withdrawn cohorts');
chk(ubip_public_state('partners',null,$now+900)['state']==='unavailable'&&$store[ubip_storage('partners')]['accepted']===$old,'Outage hides last accepted evidence');
chk(ubip_public_state('programmes',null,$now+900)['items']===[$g],'Other collection stays current');
chk(ubip_public_state('programmes',null,$now+2701)['state']==='unavailable','Expired catalogue is hidden');
foreach([
 ['cohorts',$feed('cohorts',[array_replace($c,['participants'=>['PRIVATE']])],$now)],
 ['cohorts',$feed('cohorts',[array_replace($c,['end_date'=>'2026-11-01'])],$now)],
 ['cohorts',$feed('cohorts',[array_replace($c,['status'=>'draft'])],$now)],
 ['cohorts',$feed('cohorts',[array_replace($c,['published_capacity'=>-1])],$now)],
 ['cohorts',$feed('cohorts',[$c,$c],$now)],
 ['cohorts',array_replace($feed('cohorts',[$c],$now),['count'=>2])],
 ['partners',$feed('partners',[array_replace($p,['contact_email'=>'private@example.invalid'])],$now)],
 ['partners',$feed('partners',[array_replace($p,['name'=>'Another organisation'])],$now)],
 ['partners',$feed('partners',[array_replace($p,['website'=>'https://user:secret@example.invalid/'])],$now)],
 ['partners',$feed('partners',[array_replace($p,['public_role'=>'<script>'])],$now)],
 ['programmes',$feed('programmes',[array_replace($g,['url'=>'https://example.invalid/'])],$now)],
 ['programmes',array_replace($feed('programmes',[$g],$now),['complete'=>false])],
 ['programmes',$feed('programmes',[$g],$now-601)]
] as [$kind,$data]){
    $rejected=false;try{ubip_validate($kind,$data,$now);}catch(Throwable){$rejected=true;}
    chk($rejected,'Reject unsafe, private, stale, inconsistent or duplicate public data: '.$kind);
}

// Accept only the canonical public campaign and retain status, never source counts.
$cap=['campaign_code'=>'JIKIMU-FOUNDATION-1000','title'=>'Jikimu access','total'=>null,'reserved'=>1500,'activated'=>1200,'remaining'=>null,'waitlisted'=>25,'status'=>'active','reservation_hours'=>168,'capacity_mode'=>'open','accepting'=>true];
$payload=['ok'=>true,'resource'=>'jikimu_foundation_access','access_provider'=>'Goblis Foundation · Jikimu','delivery_provider'=>'Ubunifu Institute','capacity'=>$cap];
chk(ubij_validate($payload)==='accepting','Explicit open source accepts counts above historical cap');
$legacy=$payload;unset($legacy['capacity']['capacity_mode'],$legacy['capacity']['accepting']);$legacy['capacity']['total']=1000;$legacy['capacity']['remaining']=0;
chk(ubij_validate($legacy)==='legacy','Historical capacity is not a positive open-access status');
$credit=$payload;unset($credit['capacity']['capacity_mode'],$credit['capacity']['accepting']);$credit['capacity']['unlimited']=true;
chk(ubij_validate($credit)==='accepting','Explicit reviewed successor credit contract can report open access');
$pendingCredit=$credit;$pendingCredit['capacity']['unlimited']=false;$pendingCredit['capacity']['total']=0;$pendingCredit['capacity']['remaining']=0;
chk(ubij_validate($pendingCredit)==='not_accepting','Zero alone is not an approved unlimited allocation');
foreach(['unlimited'=>'true','status'=>'paused','remaining'=>0] as $key=>$value){$bad=$credit;$bad['capacity'][$key]=$value;$rejected=false;try{ubij_validate($bad);}catch(Throwable){$rejected=true;}chk($rejected,'Reject inconsistent successor credit response');}
foreach(['accepting'=>false,'status'=>'paused','capacity_mode'=>'unavailable'] as $key=>$value){
    $modified=$payload;$modified['capacity'][$key]=$value;
    chk(ubij_validate($modified)===($key==='capacity_mode'?'unavailable':'not_accepting'),'Non-accepting source is not promoted');
}
foreach(['campaign_code'=>'OTHER','remaining'=>999999,'total'=>0,'activated'=>1600,'reserved'=>true,'learner_email'=>'PRIVATE_FIXTURE@example.invalid'] as $key=>$value){
    $modified=$payload;$modified['capacity'][$key]=$value;$rejected=false;
    try{ubij_validate($modified);}catch(Throwable){$rejected=true;}chk($rejected,'Reject invalid Jikimu scope, synthetic limits or unexpected fields');
}
$store[UBIJ_STORAGE]=[];$j=ubij_sync(static fn()=>$payload,$now);
chk($j===['checked'=>1,'failed'=>0,'attention'=>0]&&$store[UBIJ_STORAGE]===['state'=>'accepting','checked_at'=>$now],'Retain only fixed state and observation time');
chk(ubij_public_state(null,$now)['state']==='accepting','Fresh positive readback');
chk(ubij_sync(static function(){throw new LogicException('must not fetch');},$now+60)['checked']===0,'Bound refresh to fifteen minutes');
$j=ubij_sync(static fn()=>$legacy,$now+900);
chk($j['attention']===1&&ubij_public_state(null,$now+900)['state']==='legacy','Legacy state requires attention');
chk(ubij_public_state(null,$now+2701)['state']==='unavailable','Stale status must not assert open access');
ubij_sync(static function(){throw new RuntimeException('PRIVATE_FIXTURE');},$now+1800);
chk($store[UBIJ_STORAGE]===['state'=>'unavailable','checked_at'=>$now+1800],'Transport failure discards prior positive state');

// Jikimu is a source-owned handoff, not another mirrored collection or personal allocation.
function e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function asset($v):string{return '/assets/'.$v;}
function url($v):string{return $v;}
$collections=['programmes'=>['state'=>'available','items'=>[$g],'checked_at'=>$now],'cohorts'=>['state'=>'available','items'=>[],'checked_at'=>$now],'partners'=>['state'=>'unavailable','items'=>[],'checked_at'=>$now]];
ob_start();require dirname(__DIR__).'/views/ubunifu_public_catalogue.php';$html=ob_get_clean();
chk(substr_count($html,'data-ubip-section=')===3,'Existing catalogue source boundaries remain independent');
chk(str_contains($html,'Programme or pathway')&&str_contains($html,'separate from individual opportunity listings'),'Ubunifu programme category is separate from individual opportunities');
chk(substr_count($html,'data-jikimu-access-handoff')===1,'One separate public Jikimu handoff');
chk(str_contains($html,'https://www.goblisfoundation.org/join-jikimu/')&&str_contains($html,'no fixed numerical quota')&&!str_contains($html,'1,000'),'Public access uses canonical Foundation pathway with no fixed quota');
chk(!str_contains($html,'/uims/foundation-access.php'),'Public visitor cannot be directed to the protected issuer workspace');
chk(str_contains($html,'id="jikimu-access"')&&str_contains($html,'How to take part')&&str_contains($html,'do not register a second time')&&str_contains($html,'data-jikimu-state="unavailable"'),'Discoverable pathway remains honest without source status');
$jikimuStatus=['state'=>'accepting','checked_at'=>$now];ob_start();require dirname(__DIR__).'/views/ubunifu_public_catalogue.php';$positive=ob_get_clean();
chk(str_contains($positive,'data-jikimu-state="accepting"')&&str_contains($positive,'Individual eligibility and admission still need review.')&&!str_contains($positive,'1,500'),'Source status never publishes progress counts or automatic eligibility');
$jikimuStatus=['state'=>'legacy','checked_at'=>$now];ob_start();require dirname(__DIR__).'/views/ubunifu_public_catalogue.php';$pending=ob_get_clean();
chk(str_contains($pending,'data-jikimu-state="legacy"')&&str_contains($pending,'still reports a fixed quota')&&!str_contains($pending,'1,000'),'Reconciliation is visible without advertising a numeric quota');
ob_start();require dirname(__DIR__).'/views/write/foundation_access.php';$private=ob_get_clean();
chk(str_contains($private,'New Waithaka Ndegwa access uses an existing approved sponsorship allocation')&&str_contains($private,'Do not register the same learner twice')&&str_contains($private,'https://www.goblisfoundation.org/join-jikimu/'),'Separate personal and Jikimu authorities with single registration');
chk(str_contains($private,'/uims/foundation-access.php')&&str_contains($private,'email-bound')&&str_contains($private,'seven days'),'Existing private issuer and secure pass rules remain intact');
chk(!str_contains($private,'1,000')&&str_contains($private,'actual eligible learning expenditure'),'No fixed Jikimu cap or pre-purchased places in Writer handoff');
chk(str_contains($private,'no invoice or sales order is addressed to Waithaka Ndegwa')&&str_contains($private,'direct waiver does not consume sponsored places')&&!str_contains($private,'remains payable later')&&str_contains($private,'exact number of approved places'),'Sponsor and waiver-only Waithaka route, no billing, exact approvals for other institutions');
chk(str_contains($html,'/ubunifu/access')&&!str_contains($html,'/write/foundation-access'),'Discoverable private request form without issuer workspace exposure');
$input=['name'=>'Test applicant','email'=>'applicant@example.invalid','location'=>'Kenya','title'=>'Test enterprise','problem'=>'Test problem','solution'=>'Test innovation','evidence'=>'','learning'=>'Test learning','privacy_ack'=>'1'];
$record=wfa_submit($input,'fixture-secret');chk($record['state']==='submitted'&&$record['version']===1,'Request enters review, never activates access');
chk(wfa_submit($input,'fixture-secret')===$record,'Exact repeat preserves single request');
foreach([['privacy_ack'=>'0'],['email'=>'invalid'],['website'=>'spam'],['solution'=>['unsafe']]]as$bad){$rejected=false;try{wfa_submit(array_replace($input,$bad),'fixture-secret');}catch(InvalidArgumentException){$rejected=true;}chk($rejected,'Invalid request rejected');}
$decision=['id'=>$record['id'],'version'=>'1','decision'=>'approved_for_referral','notes'=>'Distinctive proposal; verify funding source.','funding'=>'sponsored'];
foreach([[array_replace($decision,['funding'=>'']),1,1],[$decision,2,1],[array_replace($decision,['notes'=>'']),1,1]]as[$bad,$actor,$owner]){$rejected=false;try{wfa_review($bad,$actor,$owner);}catch(InvalidArgumentException){$rejected=true;}chk($rejected,'Owner, notes and funding route required');}
$approved=wfa_review($decision,1,1);chk($approved['state']==='approved_for_referral'&&$approved['funding']==='sponsored'&&count($approved['review_history'])===1,'Approval records local referral only');
$rejected=false;try{wfa_review($decision,1,1);}catch(InvalidArgumentException){$rejected=true;}chk($rejected,'Stale review rejected');
$waived=wfa_review(array_replace($decision,['version'=>'2','funding'=>'waiver','notes'=>'Direct waiver subject to source approval.']),1,1);chk($waived['funding']==='waiver'&&count($waived['review_history'])===2&&wfa_submit($input,'fixture-secret')===$waived,'Waiver review preserves prior decision and exact replay does not erase it');
echo "PASS: independent bounded public catalogue, privacy, source attribution, withdrawals, source failure and stale-state safeguards.\n";
