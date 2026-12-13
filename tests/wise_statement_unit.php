<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/wise_api.php';
// Offline validation: no provider request or production configuration.
function docbox_text(string $bytes):string {if(strlen($bytes)>200000||!mb_check_encoding($bytes,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$bytes))throw new InvalidArgumentException('Invalid test text');return str_replace(["\r\n","\r"],"\n",$bytes);}
function ws_check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function ws_reject(callable $f,string $label):void{try{$f();}catch(InvalidArgumentException|RuntimeException){return;}throw new RuntimeException($label);}
$c=['user'=>7,'environment'=>'production','profile'=>'12345','probe'=>['identity'=>'verified','type'=>'PERSONAL','profile'=>'12345','balances'=>[['id'=>'64','currency'=>'EUR']]]];
$i=['balance'=>'64','statement_from'=>'2026-11-01','statement_through'=>'2026-11-30','statement_read_confirm'=>'1','statement_storage_confirm'=>'1'];
$p=wise_statement_plan(7,$c,$i,'2026-12-13');
ws_check($p['path']==='/profiles/12345/balance-statements/64/statement.csv?currency=EUR&intervalStart=2026-11-01T00%3A00%3A00.000Z&intervalEnd=2026-11-30T23%3A59%3A59.999Z&type=COMPACT&statementLocale=en','Exact fixed CSV path');
foreach([['statement_storage_confirm','0'],['statement_read_confirm','0'],['balance','999'],['statement_from','2026-10-01'],['statement_through','2026-12-13'],['statement_from','2026-11-31']]as[$k,$v])ws_reject(fn()=>wise_statement_plan(7,$c,array_replace($i,[$k=>$v]),'2026-12-13'),'Rejected scope '.$k);
ws_reject(fn()=>wise_statement_plan(8,$c,$i,'2026-12-13'),'Wrong owner');$business=$c;$business['probe']['type']='BUSINESS';ws_reject(fn()=>wise_statement_plan(7,$business,$i,'2026-12-13'),'Do not substitute business account for personal account');ws_reject(fn()=>wise_statement_plan(7,array_replace($c,['environment'=>'sandbox']),$i,'2026-12-13'),'Sandbox cannot enter live record');
$raw="Date,Amount,Description\r\n2026-11-01,12.50,Fixture\r\n";
ws_check(wise_statement_response(['status'=>200,'type'=>'text/csv; charset=utf-8','bytes'=>$raw])===$raw,'Exact original bytes retained');
foreach([['status'=>403,'type'=>'text/csv','bytes'=>$raw],['status'=>200,'type'=>'application/json','bytes'=>'{}'],['status'=>200,'type'=>'text/csv','bytes'=>'<html>,error</html>'],['status'=>200,'type'=>'text/csv','bytes'=>'onecolumn']]as$b)ws_reject(fn()=>wise_statement_response($b),'Invalid response refused');
echo "Wise read-only statement contract passed.\n";
