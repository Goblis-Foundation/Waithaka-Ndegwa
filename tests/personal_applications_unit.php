<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/personal_applications.php';
$store=[];
function comm_get(string $key,array $default=[]):array{return $GLOBALS['store'][$key]??$default;}
function comm_put(string $key,array $v):void{$GLOBALS['store'][$key]=$v;}
function comm_lock(string $key,callable $fn):mixed{return $fn();}
function ok(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function reject(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected rejection');}
$in=['title'=>'Fixture scholarship','provider'=>'Fixture university','round'=>'2027','official_source'=>'https://example.invalid/scholarships','submitted_on'=>'2026-12-01','reference'=>'FIXTURE-1','submission_evidence'=>'Fixture receipt reference','personal_ack'=>'1','requested_amount'=>'1000','requested_currency'=>'USD'];
reject(fn()=>wpa_submission($in,9,1));
reject(fn()=>wpa_submission(array_replace($in,['personal_ack'=>'0']),1,1));
reject(fn()=>wpa_submission(array_replace($in,['submission_evidence'=>'']),1,1));
reject(fn()=>wpa_submission(array_replace($in,['official_source'=>'https://example.invalid/?token=secret']),1,1));
$r=wpa_submission($in,1,1);
ok($r['capacity']==='individual'&&$r['status']==='submitted'&&$r['received']['amount']===''&&count($store)===1,'Actual personal submission does not imply an award or receipt');
reject(fn()=>wpa_submission($in,1,1));
$update=['id'=>$r['id'],'version'=>'1','status'=>'shortlisted','outcome_date'=>'2026-12-02','outcome_evidence'=>'Fixture selection receipt'];
reject(fn()=>wpa_outcome($update,9,1));
reject(fn()=>wpa_outcome(array_replace($update,['outcome_evidence'=>'']),1,1));
reject(fn()=>wpa_outcome(array_replace($update,['award_amount'=>'1000','award_currency'=>'USD']),1,1));
$s=wpa_outcome($update,1,1);
ok($s['status']==='shortlisted'&&$s['version']===2&&$s['award']['amount']==='','Shortlist is not award');
reject(fn()=>wpa_outcome($update,1,1));
$a=wpa_outcome(array_replace($update,['version'=>'2','status'=>'awarded','award_amount'=>'1000','award_currency'=>'USD','outcome_evidence'=>'Fixture award notice']),1,1);
ok($a['received']['amount']===''&&$a['status']==='awarded','Award is not actual receipt');
$receipt=array_replace($update,['version'=>'3','status'=>'awarded','award_amount'=>'1000','award_currency'=>'USD','received_amount'=>'500','received_currency'=>'USD','receipt_date'=>'2026-12-03','receipt_evidence'=>'Fixture settlement reference']);
reject(fn()=>wpa_outcome(array_replace($receipt,['receipt_evidence'=>'']),1,1));
$p=wpa_outcome($receipt,1,1);
ok($p['received']['amount']==='500'&&count($p['history'])===4,'Receipt is a distinct evidenced record, prior versions retained');
reject(fn()=>wpa_outcome(array_replace($update,['version'=>'4','status'=>'awarded','award_amount'=>'1000','award_currency'=>'USD']),1,1));
$noRef=array_replace($in,['title'=>'Fixture acknowledgement without a reference','reference'=>'','submission_evidence'=>'Provider acknowledgement confirms submission; no reference number supplied.']);
reject(fn()=>wpa_submission(array_replace($noRef,['submission_evidence'=>'']),1,1));
$nr=wpa_submission($noRef,1,1);
ok($nr['reference']===''&&$nr['status']==='submitted'&&$nr['submission_evidence']===$noRef['submission_evidence']&&$nr['award']['amount']===''&&$nr['received']['amount']==='','Acknowledgement without reference is a valid evidenced submission, not an award or receipt');
reject(fn()=>wpa_submission(array_replace($noRef,['reference'=>'LATER-REFERENCE']),1,1));
$omitted=$noRef;unset($omitted['reference']);$omitted['title']='Fixture omitted reference';
ok(wpa_submission($omitted,1,1)['reference']==='','Omitted reference is stored as unknown rather than invented');
echo "PASS: owner-only actual personal applications, optional reference with required evidence, duplicate guard, exact evidence states and independent receipt history.\n";
