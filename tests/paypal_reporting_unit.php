<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/paypal_reporting.php';
function pr_check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function pr_reject(callable $f,string $label):void{try{$f();}catch(InvalidArgumentException|RuntimeException){return;}throw new RuntimeException($label);}
$p=['entity'=>'personal','currency'=>'USD','month'=>'2026-11'];
$i=['paypal_account'=>'FIXTUREACCOUNT','paypal_from'=>'2026-11-01','paypal_through'=>'2026-11-30','paypal_read_confirm'=>'1','paypal_storage_confirm'=>'1'];
$plan=wn_paypal_report_plan($p,$i,'2026-12-13');
pr_check(str_starts_with(wn_paypal_report_path($plan,1),'/v1/reporting/transactions?start_date=')&&str_ends_with(wn_paypal_report_path($plan,1),'&page_size=100&page=1'),'Scoped fixed path');
pr_reject(fn()=>wn_paypal_report_plan(array_replace($p,['entity'=>'goblis-foundation']),$i,'2026-12-13'),'Wrong entity rejected');
pr_reject(fn()=>wn_paypal_report_plan($p,array_replace($i,['paypal_storage_confirm'=>'0']),'2026-12-13'),'Consent required');
pr_reject(fn()=>wn_paypal_report_plan($p,array_replace($i,['paypal_through'=>'2026-11-31']),'2026-12-13'),'Invalid date rejected');
$row=['transaction_info'=>['transaction_id'=>'FIXTURE001','transaction_event_code'=>'T0006','transaction_status'=>'S','transaction_initiation_date'=>'2026-11-02T10:00:00Z','transaction_updated_date'=>'2026-11-02T10:00:01Z','transaction_amount'=>['currency_code'=>'USD','value'=>'100.25'],'fee_amount'=>['currency_code'=>'USD','value'=>'-3.20']],'payer_info'=>['email_address'=>'fixture@example.invalid']];
$res=['account_number'=>'FIXTUREACCOUNT','page'=>1,'total_pages'=>1,'total_items'=>1,'start_date'=>$plan['start'],'end_date'=>$plan['end'],'last_refreshed_datetime'=>'2026-12-01T12:00:00Z','transaction_details'=>[$row]];
$out=wn_paypal_report_collect($plan,fn($path)=>$res);
pr_check($out['count']===1&&$out['rows'][0]['gross']===10025&&$out['rows'][0]['fee']===-320&&!str_contains(json_encode($out),'fixture@example.invalid'),'Signed amounts and no payer information retained');
pr_reject(fn()=>wn_paypal_report_collect($plan,fn($path)=>array_replace($res,['account_number'=>'OTHER'])),'Wrong account rejected');
pr_reject(fn()=>wn_paypal_report_collect($plan,fn($path)=>array_replace($res,['total_items'=>2])),'Partial page rejected');
pr_reject(fn()=>wn_paypal_report_collect($plan,fn($path)=>array_replace($res,['total_items'=>301,'total_pages'=>4])),'Over-capacity rejected');
pr_reject(fn()=>wn_paypal_report_collect($plan,fn($path)=>array_replace($res,['total_items'=>2,'transaction_details'=>[$row,$row]])),'Indistinguishable repeated row rejected');
$empty=array_replace($res,['total_items'=>0,'total_pages'=>0,'transaction_details'=>[]]);pr_check(wn_paypal_report_collect($plan,fn($path)=>$empty)['count']===0,'Verified empty report distinct from error');
$many=[];for($n=0;$n<100;$n++){$entry=$row;$entry['transaction_info']['transaction_id']='FIXTURE'.$n;$many[]=$entry;}$last=$row;$last['transaction_info']['transaction_id']='FIXTURELAST';
$p1=array_replace($res,['total_items'=>101,'total_pages'=>2,'transaction_details'=>$many]);$p2=array_replace($p1,['page'=>2,'transaction_details'=>[$last]]);
pr_check(wn_paypal_report_collect($plan,fn($path)=>str_ends_with($path,'page=1')?$p1:$p2)['count']===101,'Complete bounded pagination');
pr_reject(fn()=>wn_paypal_report_collect($plan,fn($path)=>str_ends_with($path,'page=1')?$p1:array_replace($p2,['last_refreshed_datetime'=>'2026-12-01T13:00:00Z'])),'Changing snapshot rejected');
echo "PayPal reporting contract passed.\n";
