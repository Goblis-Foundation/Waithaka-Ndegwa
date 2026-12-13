<?php
declare(strict_types=1);
require_once __DIR__.'/custom_jobs.php';
require_once __DIR__.'/document_inbox.php';
require_once __DIR__.'/paypal_reporting.php';
require_once __DIR__.'/financial_exports.php';
require_once __DIR__.'/financial_overview.php';
require_once __DIR__.'/financial_timing.php';
require_once __DIR__.'/financial_bookkeeping.php';
require_once __DIR__.'/financial_ledger.php';
require_once __DIR__.'/financial_open_items.php';
require_once __DIR__.'/financial_control_accounts.php';
require_once __DIR__.'/financial_ledger_history.php';
require_once __DIR__.'/financial_statement_review.php';

/** Private management planning and owner-reviewed cash observations. No
 * connection to bank accounts, statutory accounting, tax or payment writes. */
function finplan_owner(int $uid):void{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Private financial planning is unavailable.');
}
function finplan_categories():array{return ['commercial'=>'Commercial / professional work','support'=>'Voluntary support / grants','operations'=>'Operations','travel'=>'Travel and field activity','people'=>'People and professional services','assets'=>'Assets and equipment','transfer'=>'Internal transfers','other'=>'Other reviewed cash flows'];}
function finplan_month(mixed $v):string{
 if(!is_string($v)||!preg_match('/^20[0-9]{2}-(?:0[1-9]|1[0-2])$/D',$v))throw new InvalidArgumentException('Choose a valid reporting month.');return $v;
}
function finplan_entity(mixed $v):string{
 $e=portfolio_context($v);if($e==='unassigned')throw new InvalidArgumentException('Choose an exact organisation context.');return $e;
}
function finplan_id(int $uid,string $entity,string $currency,string $month):string{return substr(hash('sha256','financial-period|'.$uid.'|'.$entity.'|'.$currency.'|'.$month),0,32);}
function finplan_key(int $uid,string $id):string{return 'finance.period.'.$uid.'.'.field_nonce($id);}
function finplan_check(int $uid,array $r):array{
 if(($r['owner']??null)!==$uid||$r['id']!==finplan_id($uid,finplan_entity($r['entity']),cj_currency($r['currency']),finplan_month($r['month'])))throw new RuntimeException('Financial period context requires reconciliation.');return $r;
}
function finplan_owned(int $uid,string $id):array{
 finplan_owner($uid);$r=comm_get(finplan_key($uid,$id));if(!$r||($r['id']??null)!==$id)throw new InvalidArgumentException('Private financial period unavailable.');return finplan_check($uid,$r);
}
function finplan_rows(int $uid):array{
 finplan_owner($uid);$out=[];foreach(comm_records('finance.period.'.$uid,120)as$r)$out[]=finplan_check($uid,$r);
 usort($out,static fn($a,$b)=>[$b['month'],$a['entity'],$a['currency']]<=>[$a['month'],$b['entity'],$b['currency']]);return $out;
}
function finplan_amount(mixed $v,string $label,bool $signed=false,bool $zero=true):int{
 if(!is_string($v))throw new InvalidArgumentException('Enter '.$label.' as a decimal.');
 $negative=$signed&&str_starts_with($v,'-');$n=cj_decimal($negative?substr($v,1):$v,$label,10,$zero);
 return $negative?-$n:$n;
}
function finplan_decimal(int $n):string{return ($n<0?'-':'').cj_amount(abs($n));}
function finplan_money(int $n,string $currency):string{return ($n<0?'−':'').cj_money(abs($n),$currency);}
function finplan_budget(array $in):array{
 $budget=[];
 foreach(['in','out']as$direction){
  $input=$in['budget_'.$direction]??[];if(!is_array($input)||array_diff_key($input,finplan_categories()))throw new InvalidArgumentException('Choose supported budget categories.');
  foreach(finplan_categories()as$key=>$label){$raw=$input[$key]??'';$budget[$direction][$key]=$raw===''?0:finplan_amount($raw,'planned '.$label);}
 }
 return $budget;
}
function finplan_fields(array $in):array{
 $opening=$in['opening']??'';$balance=$opening===''?null:finplan_amount($opening,'opening cash balance',true);
 $basis=reader_text($in['opening_basis']??'','Opening balance evidence',500);
 if($balance!==null&&($basis===''||($in['opening_review']??null)!=='1'))throw new InvalidArgumentException('Review and confirm the opening balance and its evidence, or leave it unknown.');
 if($balance===null&&$basis!=='')throw new InvalidArgumentException('Clear the opening evidence or retain a reviewed balance.');
 return ['budget'=>finplan_budget($in),'opening'=>$balance,'opening_basis'=>$basis,'note'=>reader_text($in['note']??'','Planning assumptions',1500)];
}
function finplan_create(int $uid,array $in):array{
 finplan_owner($uid);field_confirm($in);$entity=finplan_entity($in['entity']??null);$currency=cj_currency($in['currency']??null);$month=finplan_month($in['month']??null);
 $id=finplan_id($uid,$entity,$currency,$month);
 return comm_lock('finance.period.'.$uid,function()use($uid,$entity,$currency,$month,$id){
  $prior=comm_get(finplan_key($uid,$id));if($prior)return finplan_owned($uid,$id);
  if(count(finplan_rows($uid))>=120)throw new RuntimeException('Financial period capacity reached; preserve retained records.');
  $r=['id'=>$id,'owner'=>$uid,'entity'=>$entity,'currency'=>$currency,'month'=>$month,'budget'=>finplan_budget([]),'opening'=>null,'opening_basis'=>'','note'=>'','budget_reviewed'=>false,'history'=>[],'entries'=>[],'archived'=>false,'version'=>1,'created'=>time(),'updated'=>time()];
  comm_put(finplan_key($uid,$id),$r);return $r;
 });
}
function finplan_store(int $uid,array $r):array{
 if(strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>600000)throw new RuntimeException('Financial period capacity reached; preserve retained evidence.');
 $r['version']++;$r['updated']=time();comm_put(finplan_key($uid,$r['id']),$r);return $r;
}
function finplan_source_token(array $d):string{return $d['id'].':'.$d['version'].':'.$d['sha256'];}
function finplan_source(int $uid,array $r,mixed $token):array{
 if(!is_string($token)||!preg_match('/^([a-f0-9]{32}):([1-9][0-9]{0,9}):([a-f0-9]{64})$/D',$token,$m))throw new InvalidArgumentException('Choose an exact reviewed original.');
 $d=docbox_owned($uid,$m[1]);
 if($d['entity']!==$r['entity']||!empty($d['archived'])||$d['state']!=='reviewed'||trim($d['report'])===''||(string)$d['version']!==$m[2]||!hash_equals($d['sha256'],$m[3]))throw new InvalidArgumentException('Use a current reviewed original in this exact organisation context.');
 docbox_bytes($d);return ['id'=>$d['id'],'revision'=>$d['version'],'sha256'=>$d['sha256'],'review_hash'=>hash('sha256',$d['report'])];
}
function finplan_source_status(int $uid,array $r,array $entry):string{
 try{
  $s=$entry['source'];$d=docbox_owned($uid,$s['id']);
  if($d['entity']!==$r['entity']||!hash_equals($d['sha256'],$s['sha256']))return 'source integrity or context changed';
  if(!empty($d['archived']))return 'source archived';
  if($d['state']!=='reviewed'||$d['version']!==$s['revision']||!hash_equals($s['review_hash'],hash('sha256',$d['report'])))return 'source review changed';
  return 'review current';
 }catch(Throwable){return 'source unavailable';}
}
function finplan_ref(string $v):string{return mb_strtolower(trim((string)preg_replace('/\s+/u',' ',$v)),'UTF-8');}
function finplan_entry_fields(int $uid,array $r,array $in):array{
 $date=comm_date($in['date']??null);if(substr($date,0,7)!==$r['month']||$date>cj_today())throw new InvalidArgumentException('Use an observed cash date in this reporting month, no later than today.');
 if(($in['cash_review']??null)!=='1')throw new InvalidArgumentException('Confirm reviewing actual movement evidence, not a quotation, proposed payment or invoice alone.');
 $alias=reader_text($in['account_alias']??'','Non-sensitive account label',80,true);$ref=reader_text($in['reference']??'','Evidence movement reference',160,true);
 foreach([$alias,$ref]as$v)if(preg_match('/[\r\n\t]/u',$v))throw new InvalidArgumentException('Use a single-line account label and reference.');
 $source=finplan_source($uid,$r,$in['source_token']??null);
 return ['date'=>$date,'direction'=>field_choice($in['direction']??null,['in'=>'Cash in','out'=>'Cash out'],'cash direction'),
  'category'=>field_choice($in['category']??null,finplan_categories(),'cash category'),'amount'=>finplan_amount($in['amount']??null,'observed amount',false,false),
  'account_alias'=>$alias,'reference'=>$ref,'description'=>reader_text($in['description']??'','Cash movement description',240,true),
  'source'=>$source,'basis'=>reader_text($in['basis']??'','Exact source line or evidence basis',500,true),
  'dedupe'=>field_digest([$r['entity'],$r['currency'],finplan_ref($alias),finplan_ref($ref)])];
}
/** Account-specific, month-to-date statement comparison. A review receipt
 * records owner-entered evidence and the exact observed subset, not a bank
 * connection, line-item import, accounting balance or settlement receipt. */
function finplan_statement_observations(array $r,string $alias,string $through):array{
 $rows=[];$totals=['in'=>0,'out'=>0];$ids=[];
 foreach($r['entries']as$e)if($e['state']==='observed'&&finplan_ref($e['account_alias'])===finplan_ref($alias)&&$e['date']<=$through){
  $rows[$e['id']]=$e['digest'];$ids[]=$e['id'];$totals[$e['direction']]+=$e['amount'];
 }
 ksort($rows,SORT_STRING);sort($ids,SORT_STRING);
 return ['digest'=>field_digest($rows),'ids'=>$ids,'count'=>count($rows),'in'=>$totals['in'],'out'=>$totals['out']];
}
function finplan_statement_fields(int $uid,array $r,array $in):array{
 $alias=reader_text($in['statement_account']??'','Non-sensitive account label',80,true);
 if(preg_match('/[\r\n\t]/u',$alias))throw new InvalidArgumentException('Use a single-line non-sensitive account label.');
 $through=comm_date($in['statement_through']??null);
 if(substr($through,0,7)!==$r['month']||$through>cj_today())throw new InvalidArgumentException('Choose an actual statement closing date in this reporting month.');
 if(($in['statement_review']??null)!=='1')throw new InvalidArgumentException('Confirm reviewing the complete original account statement from the first day of the month through the selected date.');
 $source=finplan_source($uid,$r,$in['statement_source']??null);
 $observed=finplan_statement_observations($r,$alias,$through);
 $opening=finplan_amount($in['statement_opening']??null,'statement opening',true);
 $closing=finplan_amount($in['statement_closing']??null,'statement closing',true);
 $credit=finplan_amount($in['statement_in']??null,'statement cash in');
 $debit=finplan_amount($in['statement_out']??null,'statement cash out');
 $linesReviewed=($in['statement_lines_reviewed']??null)==='1';
 return ['account_alias'=>$alias,'from'=>$r['month'].'-01','through'=>$through,'source'=>$source,
  'opening'=>$opening,'closing'=>$closing,'in'=>$credit,'out'=>$debit,
  'basis'=>reader_text($in['statement_basis']??'','Exact statement pages, references and coverage',500,true),
  'lines_reviewed'=>$linesReviewed,'observations'=>$observed];
}
function finplan_statement_id(array $r,string $alias,string $through):string{
 return substr(hash('sha256','finance-statement|'.$r['id'].'|'.field_digest([finplan_ref($alias),$through])),0,32);
}
function finplan_statement_differences(array $s):array{
 return ['statement_arithmetic'=>$s['closing']-($s['opening']+$s['in']-$s['out']),
  'in'=>$s['in']-$s['observations']['in'],'out'=>$s['out']-$s['observations']['out'],
  'closing'=>$s['closing']-($s['opening']+$s['observations']['in']-$s['observations']['out'])];
}
function finplan_statement_status(int $uid,array $r,array $s,array $statuses):string{
 $current=finplan_statement_observations($r,$s['account_alias'],$s['through']);
 if($current!==$s['observations'])return 'Observations changed — review again';
 if(finplan_source_status($uid,$r,$s)!=='review current')return 'Statement source review changed or unavailable';
 foreach($current['ids']as$id)if(($statuses[$id]??'')!=='review current')return 'Observation source review changed or unavailable';
 foreach(finplan_statement_differences($s)as$n)if($n!==0)return 'Differences remain';
 return $s['lines_reviewed']?'Owner-reviewed lines and totals match — local evidence only':'Totals match — line-by-line review outstanding';
}
function finplan_statement_save(int $uid,array $r,array $in):array{
 $fields=finplan_statement_fields($uid,$r,$in);
 $id=finplan_statement_id($r,$fields['account_alias'],$fields['through']);
 $rows=$r['statements']??[];$prior=$rows[$id]??null;$digest=field_digest($fields);
 if($prior&&hash_equals($prior['digest'],$digest))return $r;
 if(!$prior&&count($rows)>=30)throw new RuntimeException('Statement review capacity reached; preserve retained evidence.');
 $history=$prior['history']??[];
 if($prior){
  if(!is_string($in['statement_digest']??null)||!hash_equals($prior['digest'],$in['statement_digest']))throw new InvalidArgumentException('Review the exact existing statement receipt before revising it.');
  if(count($history)>=10)throw new RuntimeException('Statement review history capacity reached.');
  $history[]=['prior'=>array_diff_key($prior,['history'=>true]),'reason'=>reader_text($in['statement_reason']??'','Statement correction reason',500,true),'at'=>time()];
 }elseif(($in['statement_digest']??'')!=='')throw new InvalidArgumentException('The selected statement review identity changed.');
 $rows[$id]=$fields+['id'=>$id,'digest'=>$digest,'history'=>$history,'reviewed_at'=>time()];
 $r['statements']=$rows;return finplan_store($uid,$r);
}
/** Normalized transaction CSVs are immutable reviewed originals, not
 * provider-authenticated statements. Rows are staged, never posted on import.
 * The fixed schema avoids guessing bank-specific columns, currency or signs. */
function finplan_csv_rows(string $bytes,array $r,string $alias):array{
 $text=docbox_text($bytes);if(str_starts_with($text,"\xef\xbb\xbf"))$text=substr($text,3);
 $lines=explode("\n",rtrim($text,"\n"));
 if(count($lines)<2||count($lines)>101||$lines[0]!=='date,currency,reference,direction,amount,description')throw new InvalidArgumentException('Use the exact CSV header and 1–100 transaction rows.');
 $rows=[];$seen=[];
 foreach(array_slice($lines,1)as$i=>$line){
  if(strlen($line)>2400||!preg_match('/^(?:"(?:[^"]|"")*"|[^",]*)(?:,(?:"(?:[^"]|"")*"|[^",]*))*$/D',$line))throw new InvalidArgumentException('Invalid single-line CSV at row '.($i+2).'.');
  $cells=str_getcsv($line,',','"','');if(count($cells)!==6)throw new InvalidArgumentException('Each CSV row must have six columns.');
  [$date,$currency,$reference,$direction,$amount,$description]=$cells;
  $date=comm_date($date);if(substr($date,0,7)!==$r['month']||$date>cj_today()||$currency!==$r['currency'])throw new InvalidArgumentException('Every row must match the exact reporting month, currency and actual date.');
  $reference=reader_text($reference,'Statement movement reference',160,true);$description=reader_text($description,'Statement movement description',240,true);
  if(preg_match('/[\r\n\t]/u',$reference))throw new InvalidArgumentException('Use a single-line movement reference.');
  $dedupe=field_digest([$r['entity'],$r['currency'],finplan_ref($alias),finplan_ref($reference)]);
  if(isset($seen[$dedupe]))throw new InvalidArgumentException('Repeated reference within the CSV. Review the original statement rather than dropping rows.');
  $seen[$dedupe]=true;
  $fields=['date'=>$date,'currency'=>$currency,'reference'=>$reference,'direction'=>field_choice($direction,['in'=>'Cash in','out'=>'Cash out'],'movement direction'),'amount'=>finplan_amount($amount,'statement movement amount',false,false),'description'=>$description,'dedupe'=>$dedupe,'line'=>$i+2];
  $id=substr(hash('sha256','statement-line|'.$dedupe),0,32);$rows[$id]=$fields+['id'=>$id,'digest'=>field_digest($fields)];
 }
 return $rows;
}
function finplan_import_save(int $uid,array $r,array $in):array{
 if(($in['import_review']??null)!=='1')throw new InvalidArgumentException('Confirm the original, exact account, dates, normalization and currency before staging.');
 $alias=reader_text($in['import_account']??'','Non-sensitive account label',80,true);
 if(preg_match('/[\r\n\t]/u',$alias))throw new InvalidArgumentException('Use a single-line account label.');
 $source=finplan_source($uid,$r,$in['import_source']??null);$doc=docbox_owned($uid,$source['id']);
 if($doc['format']!=='csv')throw new InvalidArgumentException('Select a reviewed CSV original in Document Inbox.');
 $rows=finplan_csv_rows(docbox_bytes($doc),$r,$alias);
 foreach(finplan_rows($uid)as$p)if($p['entity']===$r['entity'])foreach($p['imports']??[]as$existing)if($existing['source']['sha256']===$source['sha256']&&($p['id']!==$r['id']||finplan_ref($existing['account_alias'])!==finplan_ref($alias)))throw new InvalidArgumentException('This original CSV is already retained under another account or reporting period. Reconcile the original import.');
 $id=substr(hash('sha256','statement-import|'.$r['id'].'|'.field_digest([$source,finplan_ref($alias)])),0,32);
 $imports=$r['imports']??[];if(isset($imports[$id]))return $r;
 if(count($imports)>=10)throw new RuntimeException('Statement import capacity reached; preserve the original records.');
 $imports[$id]=['id'=>$id,'account_alias'=>$alias,'source'=>$source,'rows'=>$rows,'digest'=>field_digest([$source,finplan_ref($alias),$rows]),'created'=>time()];
 $r['imports']=$imports;return finplan_store($uid,$r);
}
function finplan_import_row(array $r,array $in):array{
 $batch=$r['imports'][field_nonce($in['import_id']??null)]??null;
 if(!$batch||!is_string($in['import_digest']??null)||!hash_equals($batch['digest'],$in['import_digest']))throw new InvalidArgumentException('Review the exact staged import first.');
 $row=$batch['rows'][field_nonce($in['import_row']??null)]??null;
 if(!$row||!is_string($in['row_digest']??null)||!hash_equals($row['digest'],$in['row_digest']))throw new InvalidArgumentException('Review the exact statement row.');
 return [$batch,$row];
}
function finplan_import_match(array $r,array $row):array{
 foreach($r['entries']as$e)if(hash_equals($e['dedupe'],$row['dedupe'])){
  if($e['state']!=='observed')return ['state'=>'Reference reserved by a voided observation','entry'=>null];
  if($e['date']!==$row['date']||$e['direction']!==$row['direction']||$e['amount']!==$row['amount'])return ['state'=>'Reference exists with differing movement details','entry'=>null];
  return ['state'=>'Exact local movement match','entry'=>$e];
 }
 return ['state'=>'Unmatched — review before adopting','entry'=>null];
}
function finplan_import_adopt(int $uid,array $r,array $in):array{
 [$batch,$row]=finplan_import_row($r,$in);
 if(($in['import_row_review']??null)!=='1')throw new InvalidArgumentException('Confirm the exact actual movement and account from the original statement.');
 $source=$batch['source'];
 $token=$source['id'].':'.$source['revision'].':'.$source['sha256'];
 if(finplan_source($uid,$r,$token)!==$source)throw new InvalidArgumentException('Original statement review changed. Stage the newly reviewed original again.');
 $match=finplan_import_match($r,$row);if($match['entry'])return $r;
 foreach(finplan_rows($uid)as$p)if($p['entity']===$r['entity']&&$p['currency']===$r['currency'])foreach($p['entries']as$old)if(hash_equals($old['dedupe'],$row['dedupe']))throw new InvalidArgumentException('This movement reference is already reserved. Review the prior observation.');
 if(count($r['entries'])>=100)throw new RuntimeException('Monthly observation capacity reached.');
 $fields=finplan_entry_fields($uid,$r,['date'=>$row['date'],'direction'=>$row['direction'],'amount'=>finplan_decimal($row['amount']),'account_alias'=>$batch['account_alias'],'reference'=>$row['reference'],'description'=>$row['description'],'category'=>$in['category']??null,'source_token'=>$token,'basis'=>'Reviewed original CSV line '.$row['line'],'cash_review'=>'1']);
 $id=substr(hash('sha256','financial-import-observation|'.$r['id'].'|'.$row['dedupe']),0,32);
 $r['entries'][$id]=$fields+['id'=>$id,'digest'=>field_digest($fields),'state'=>'observed','created'=>time(),'corrections'=>[],'import_origin'=>['batch'=>$batch['id'],'row'=>$row['id'],'digest'=>$row['digest']]];
 return finplan_store($uid,$r);
}
/** Evidence-only matching against an existing commercial receipt. This does
 * not create a receipt, apply a payment, infer a merchant payout or update a job. */
function finplan_receipt_matches(int $uid,array $r,array $row,?array $jobs=null):array{
 if($row['direction']!=='in')return [];
 $matches=[];foreach(($jobs??cj_rows($uid,'job'))as$j)if($j['entity']===$r['entity']&&$j['currency']===$r['currency'])foreach($j['payments']??[]as$p){
  if(empty($p['void'])&&$p['date']===$row['date']&&$p['amount']===$row['amount']&&finplan_ref($p['reference'])===finplan_ref($row['reference'])&&is_string($p['bank_scope']??null)&&is_string($p['digest']??null))$matches[$j['id'].':'.$p['id']]=['job'=>$j['id'],'payment'=>$p['id'],'digest'=>$p['digest'],'bank_scope'=>$p['bank_scope'],'receipt'=>$p['receipt']];
 }
 return $matches;
}
function finplan_receipt_link(int $uid,array $r,array $in):array{
 [$batch,$row]=finplan_import_row($r,$in);$source=$batch['source'];$token=$source['id'].':'.$source['revision'].':'.$source['sha256'];
 if(finplan_source($uid,$r,$token)!==$source)throw new InvalidArgumentException('Statement review changed.');
 if(($in['receipt_account_review']??null)!=='1')throw new InvalidArgumentException('Independently verify the actual receiving account and exact original commercial receipt.');
 $matches=finplan_receipt_matches($uid,$r,$row);$key=$in['receipt_match']??null;
 if(!is_string($key)||!isset($matches[$key])||count($matches)!==1)throw new InvalidArgumentException('A unique exact commercial receipt match is required. Resolve conflicting evidence separately.');
 $match=$matches[$key];$id=substr(hash('sha256','financial-receipt-link|'.$r['id'].'|'.$row['dedupe']),0,32);$links=$r['receipt_links']??[];
 $fields=$match+['import'=>$batch['id'],'row'=>$row['id'],'row_digest'=>$row['digest'],'dedupe'=>$row['dedupe'],'source'=>$source,'basis'=>reader_text($in['receipt_basis']??'','Independent account and receipt verification evidence',500,true)];
 if(isset($links[$id])){if(hash_equals($links[$id]['link_digest'],field_digest($fields)))return $r;throw new InvalidArgumentException('A link already exists for this movement. Retain and reconcile its original evidence.');}
 foreach(finplan_rows($uid)as$p){foreach($p['receipt_links']??[]as$l)if($l['job']===$match['job']&&$l['payment']===$match['payment'])throw new InvalidArgumentException('This commercial receipt already has retained statement evidence.');foreach($p['payouts']??[]as$l)if($p['entity']===$r['entity']&&$p['currency']===$r['currency']&&$l['bank_dedupe']===$row['dedupe'])throw new InvalidArgumentException('This receiving credit is reserved for a reviewed provider payout.');}
 if(count($links)>=100)throw new RuntimeException('Receipt evidence capacity reached.');
 $links[$id]=$fields+['id'=>$id,'link_digest'=>field_digest($fields),'created'=>time()];$r['receipt_links']=$links;return finplan_store($uid,$r);
}
function finplan_receipt_status(int $uid,array $r,array $link,?array $jobs=null):string{
 try{
  $batch=$r['imports'][$link['import']]??null;$row=$batch['rows'][$link['row']]??null;
  if(!$row||!hash_equals($row['digest'],$link['row_digest'])||finplan_source_status($uid,$r,$link)!=='review current')return 'Statement evidence changed or unavailable';
  $matches=finplan_receipt_matches($uid,$r,$row,$jobs);$m=$matches[$link['job'].':'.$link['payment']]??null;
  if(!$m||count($matches)!==1||!hash_equals($m['digest'],$link['digest'])||!hash_equals($m['bank_scope'],$link['bank_scope']))return 'Commercial receipt changed, voided or ambiguous';
  return 'Owner-reviewed statement-to-receipt evidence match — no provider settlement verification';
 }catch(Throwable){return 'Evidence unavailable';}
}
/** Owner-reviewed payout advice to original bank-statement credit. A
 * provider checkout is not a bank payout; preserve both sources separately.
 * No contribution, commercial ledger, provider or bank write. */
function finplan_payout_fields(int $uid,array $r,array $in):array{
 [$batch,$row]=finplan_import_row($r,$in);
 if($row['direction']!=='in')throw new InvalidArgumentException('Select the actual receiving-account credit.');
 $bank=$batch['source'];$token=$bank['id'].':'.$bank['revision'].':'.$bank['sha256'];
 if(finplan_source($uid,$r,$token)!==$bank)throw new InvalidArgumentException('The original bank statement review changed.');
 $advice=finplan_source($uid,$r,$in['payout_source']??null);
 if(hash_equals($advice['sha256'],$bank['sha256']))throw new InvalidArgumentException('Retain the original provider payout advice separately from the receiving-bank statement.');
 if(($in['payout_review']??null)!=='1')throw new InvalidArgumentException('Independently review the provider payout advice, receiving account, currency, components and bank credit.');
 $provider=field_choice($in['payout_provider']??null,['pesapal'=>'Pesapal','mpesa'=>'M-Pesa','paypal'=>'PayPal','wise'=>'Wise','other'=>'Other reviewed provider'],'payout provider');
 $ref=reader_text($in['payout_reference']??'','Actual provider payout reference',160,true);
 $account=reader_text($in['payout_account']??'','Non-sensitive merchant account label',80,true);
 foreach([$ref,$account]as$text)if(preg_match('/[\r\n\t]/u',$text))throw new InvalidArgumentException('Use single-line labels and references.');
 $gross=finplan_amount($in['payout_gross']??null,'gross eligible payout',false,false);
 $fees=finplan_amount($in['payout_fees']??null,'fees');
 $refunds=finplan_amount($in['payout_refunds']??null,'refunds and chargebacks');
 $adjustment=finplan_amount($in['payout_adjustment']??null,'other net adjustment',true);
 $net=$gross-$fees-$refunds+$adjustment;
 if($net<=0)throw new InvalidArgumentException('This receiving-credit workflow requires positive expected net payout. Reconcile net debits separately.');
 $basis=reader_text($in['payout_basis']??'','Exact advice lines, receiving-account verification and adjustments',500,true);
 return ['provider'=>$provider,'merchant_alias'=>$account,'reference'=>$ref,'gross'=>$gross,'fees'=>$fees,'refunds'=>$refunds,'adjustment'=>$adjustment,'expected_net'=>$net,'bank_amount'=>$row['amount'],'difference'=>$row['amount']-$net,'currency'=>$r['currency'],'bank_alias'=>$batch['account_alias'],'bank_date'=>$row['date'],'bank_reference'=>$row['reference'],'bank_dedupe'=>$row['dedupe'],'import'=>$batch['id'],'row'=>$row['id'],'row_digest'=>$row['digest'],'bank_source'=>$bank,'source'=>$advice,'basis'=>$basis,'identity'=>field_digest([$r['entity'],$r['currency'],$provider,finplan_ref($account),finplan_ref($ref)])];
}
function finplan_payout_save(int $uid,array $r,array $in):array{
 $f=finplan_payout_fields($uid,$r,$in);$id=substr(hash('sha256','finance-payout|'.$r['id'].'|'.$f['identity']),0,32);
 $all=$r['payouts']??[];$prior=$all[$id]??null;$digest=field_digest($f);
 if($prior&&hash_equals($prior['digest'],$digest))return $r;
 foreach(finplan_rows($uid)as$p)if($p['entity']===$r['entity']&&$p['currency']===$r['currency']){
  foreach($p['payouts']??[]as$old)if(!($p['id']===$r['id']&&$old['id']===$id)&&($old['identity']===$f['identity']||$old['bank_dedupe']===$f['bank_dedupe']))throw new InvalidArgumentException('This provider payout or receiving credit is already reserved. Reconcile the retained evidence.');
  foreach($p['receipt_links']??[]as$link)if($link['dedupe']===$f['bank_dedupe'])throw new InvalidArgumentException('This receiving credit is already linked to an individual commercial receipt. Reconcile the existing evidence rather than treating it as a separate payout.');
 }
 $history=$prior['history']??[];
 if($prior){
  if(!is_string($in['payout_digest']??null)||!hash_equals($prior['digest'],$in['payout_digest'])||$prior['bank_dedupe']!==$f['bank_dedupe'])throw new InvalidArgumentException('Review the exact retained payout and the same receiving credit before revising.');
  if(count($history)>=10)throw new RuntimeException('Payout revision capacity reached; preserve evidence.');
  $history[]=['prior'=>array_diff_key($prior,['history'=>true]),'reason'=>reader_text($in['payout_reason']??'','Payout revision reason',500,true),'at'=>time()];
 }elseif(($in['payout_digest']??'')!==''||count($all)>=30)throw new InvalidArgumentException('Payout identity changed or capacity reached.');
 $all[$id]=$f+['id'=>$id,'digest'=>$digest,'history'=>$history,'at'=>time()];$r['payouts']=$all;
 return finplan_store($uid,$r);
}
function finplan_payout_status(int $uid,array $r,array $p):string{
 try{
  $batch=$r['imports'][$p['import']]??null;$row=$batch['rows'][$p['row']]??null;
  if(!$row||!hash_equals($row['digest'],$p['row_digest'])||$batch['source']!==$p['bank_source']||finplan_source_status($uid,$r,['source'=>$p['bank_source']])!=='review current'||finplan_source_status($uid,$r,$p)!=='review current')return 'Original payout or bank evidence changed — review again';
  if($p['difference']!==0)return 'Net payout difference remains';
  $m=finplan_import_match($r,$row);
  if(!$m['entry'])return 'Payout and bank credit amounts match; cash observation not matched';
  if(finplan_source_status($uid,$r,$m['entry'])!=='review current')return 'Cash observation source changed — review again';
  return 'Owner-reviewed payout and receiving credit match — no live settlement verification';
 }catch(Throwable){return 'Payout evidence unavailable';}
}
function finplan_change(int $uid,string $id,array $in,string $action):array{
 finplan_owner($uid);field_confirm($in);
 // Stable lock order matches the original document and agreement modules.
 return comm_lock('document.inbox.'.$uid,function()use($uid,$id,$in,$action){
  return comm_lock('finance.period.'.$uid,function()use($uid,$id,$in,$action){
   $r=finplan_owned($uid,$id);field_revision($r,$in);
   if($action==='archive'){$r['archived']=!$r['archived'];return finplan_store($uid,$r);}
   if($r['archived'])throw new InvalidArgumentException('Reopen the retained period before editing.');
   if($action==='budget'){
    $fields=finplan_fields($in)+['budget_reviewed'=>true];$prior=array_intersect_key($r,$fields);
    if($fields===$prior)return $r;
    if(count($r['history'])>=30)throw new RuntimeException('Budget revision history capacity reached.');
    $r['history'][]=['prior'=>$prior,'at'=>time(),'reason'=>reader_text($in['reason']??'','Planning revision reason',500,true)];return finplan_store($uid,array_replace($r,$fields));
   }
   if($action==='statement')return finplan_statement_save($uid,$r,$in);
   if($action==='statement-import')return finplan_import_save($uid,$r,$in);
   if($action==='statement-adopt')return finplan_import_adopt($uid,$r,$in);
   if($action==='statement-receipt')return finplan_receipt_link($uid,$r,$in);
   if($action==='statement-payout')return finplan_payout_save($uid,$r,$in);
   if($action==='timing-anchor')return finplan_timing_anchor($uid,$r,$in);
   if($action==='timing-item')return finplan_timing_item($uid,$r,$in);
   if($action==='timing-withdraw')return finplan_timing_withdraw($uid,$r,$in);
   if($action==='book-account')return finbook_add_account($uid,$r,$in);
   if($action==='book-account-review')return finbook_refresh_account($uid,$r,$in);
   if(in_array($action,['book-draft','book-post','book-withdraw','book-reverse','book-cross-reverse','book-open-item','book-open-allocation','book-open-control'],true))finledger_posting_guard($uid,$r);
   if($action==='book-ledger-opening')return finledger_opening($uid,$r,$in);
   if($action==='book-ledger-close')return finledger_close($uid,$r,$in);
   if($action==='book-ledger-reopen')return finledger_reopen($uid,$r,$in);
   if($action==='book-draft')return finbook_draft($uid,$r,$in);
   if($action==='book-post')return finbook_post($uid,$r,$in);
   if($action==='book-withdraw')return finbook_withdraw($uid,$r,$in);
   if($action==='book-reverse')return finbook_reverse($uid,$r,$in);
   if($action==='book-cross-reverse')return finbook_reverse($uid,$r,$in,true);
   if($action==='book-open-item')return finar_recognize($uid,$r,$in);
   if($action==='book-open-allocation')return finar_allocate($uid,$r,$in);
   if($action==='book-open-control')return fincontrol_save($uid,$r,$in);
   if($action==='observe'){
    $a=finplan_entry_fields($uid,$r,$in);$nonce=field_nonce($in['request_id']??null);$eid=substr(hash('sha256','financial-movement|'.$id.'|'.$nonce),0,32);
    if(isset($r['entries'][$eid])){if(!hash_equals($r['entries'][$eid]['digest'],field_digest($a)))throw new InvalidArgumentException('This form belongs to a different observation.');return $r;}
    if(count($r['entries'])>=100)throw new RuntimeException('Monthly observation capacity reached.');
    // A voided reference is also reserved. Never substitute or silently
    // rebook a cash movement. A mistaken observation needs reviewed correction.
    foreach(finplan_rows($uid)as$period)if($period['entity']===$r['entity']&&$period['currency']===$r['currency'])foreach($period['entries']as$old)if(hash_equals($old['dedupe'],$a['dedupe']))throw new InvalidArgumentException('This account label and movement reference are already retained. Review the existing observation.');
    $r['entries'][$eid]=$a+['id'=>$eid,'digest'=>field_digest($a),'state'=>'observed','created'=>time(),'corrections'=>[]];return finplan_store($uid,$r);
   }
   if(!in_array($action,['void','correct'],true))throw new InvalidArgumentException('Choose a supported financial record action.');
   $eid=field_nonce($in['entry']??null);$old=$r['entries'][$eid]??null;
   if(!$old||$old['state']!=='observed'||!is_string($in['entry_digest']??null)||!hash_equals($old['digest'],$in['entry_digest']))throw new InvalidArgumentException('Review the exact active observation first.');
   $reason=reader_text($in['reason']??'','Correction or void reason',500,true);
   if(count($old['corrections'])>=10)throw new RuntimeException('Observation correction history capacity reached.');
   $snapshot=array_diff_key($old,['corrections'=>true]);
   $history=$old['corrections'];$history[]=['prior'=>$snapshot,'reason'=>$reason,'at'=>time()];
   if($action==='void'){$old['state']='voided';$old['corrections']=$history;$r['entries'][$eid]=$old;}
   else{
    $a=finplan_entry_fields($uid,$r,$in);
    if(!hash_equals($a['dedupe'],$old['dedupe']))throw new InvalidArgumentException('Correction must retain the same account label and movement reference. Void an incorrectly identified movement and review a distinct reference.');
    $r['entries'][$eid]=$a+['id'=>$eid,'digest'=>field_digest($a),'state'=>'observed','created'=>$old['created'],'corrections'=>$history];
   }
   return finplan_store($uid,$r);
  });
 });
}
function finplan_summary(array $r):array{
 $actual=['in'=>[],'out'=>[]];foreach(['in','out']as$dir)foreach(finplan_categories()as$key=>$label)$actual[$dir][$key]=0;
 foreach($r['entries']as$a)if($a['state']==='observed')$actual[$a['direction']][$a['category']]+=$a['amount'];
 $plannedIn=array_sum($r['budget']['in']);$plannedOut=array_sum($r['budget']['out']);$in=array_sum($actual['in']);$out=array_sum($actual['out']);
 return ['actual'=>$actual,'planned_in'=>$plannedIn,'planned_out'=>$plannedOut,'observed_in'=>$in,'observed_out'=>$out,
  'planned_net'=>$plannedIn-$plannedOut,'observed_net'=>$in-$out,
  'planned_closing'=>$r['opening']===null||!$r['budget_reviewed']?null:$r['opening']+$plannedIn-$plannedOut,
  'recorded_balance'=>$r['opening']===null?null:$r['opening']+$in-$out];
}
/** Fetch before acquiring the financial write lock. Recheck exact period
 * version and the existing credential fingerprint before retaining evidence. */
function finplan_paypal_report(int $uid,string $id,array $in):array{
 finplan_owner($uid);field_confirm($in);$r=finplan_owned($uid,$id);field_revision($r,$in);
 if($r['archived'])throw new InvalidArgumentException('Reopen the reporting period first.');
 $plan=wn_paypal_report_plan($r,$in);
 if(paypal_base()!=='https://api-m.paypal.com'||(string)setting('paypal.client_id','')===''||(string)setting('paypal.secret','')==='')throw new InvalidArgumentException('Configure the exact live PayPal credentials and separate reporting permission first.');
 if(count($r['paypal_reports']??[])>=6)throw new RuntimeException('Report capacity reached; preserve previous snapshots.');
 if(!journeys_rate_limit('finance-paypal-report',(string)$uid,4,3600))throw new RuntimeException('Reporting read limit reached. Review existing evidence.');
 $connection=paypal_connection_fingerprint();$token=paypal_token();
 if(!hash_equals($connection,paypal_connection_fingerprint())||paypal_base()!=='https://api-m.paypal.com')throw new RuntimeException('PayPal connection changed.');
 $snapshot=wn_paypal_report_collect($plan,static fn($path)=>wn_paypal_report_transport($token,$path));
 return comm_lock('finance.period.'.$uid,function()use($uid,$id,$in,$connection,$snapshot){
  $r=finplan_owned($uid,$id);field_revision($r,$in);
  if($r['archived']||!hash_equals($connection,paypal_connection_fingerprint())||paypal_base()!=='https://api-m.paypal.com')throw new RuntimeException('Account connection or reporting period changed; report not retained.');
  $digest=field_digest([$connection,$snapshot]);$key=substr(hash('sha256','paypal-report|'.$id.'|'.$digest),0,32);
  if(isset($r['paypal_reports'][$key]))return $r;
  if(count($r['paypal_reports']??[])>=6)throw new RuntimeException('Report capacity reached; preserve existing evidence.');
  $r['paypal_reports'][$key]=$snapshot+['id'=>$key,'digest'=>$digest,'connection'=>$connection,'at'=>time()];
  return finplan_store($uid,$r);
 });
}
function finplan_dispatch(string $path):bool{
 if($path!=='/write/finance')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);return true;}
 $r=null;$rows=[];$docs=[];$statuses=[];$error='';$summary=null;$overview=null;$timing=null;$timingSources=null;$bookChart=null;$bookTrial=null;$bookLedger=null;$bookLocked=false;$openItems=null;$openIndex=null;$openControl=null;$accountHistory=null;$historyError='';$statementReview=null;
 if(array_key_exists('overview',$_GET)){
  journeys_method(['GET','HEAD']);
  try{
   $choice=finplan_overview_choice($_GET);$overview=finplan_overview_build(finplan_rows($uid),$choice);
   if(array_key_exists('overview_export',$_GET)){finplan_overview_download($overview,$_GET['overview_export'],$_GET['snapshot']??null);return true;}
  }catch(Throwable $e){
   if(array_key_exists('overview_export',$_GET)){http_response_code(409);header('Content-Type: text/plain; charset=UTF-8');if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo 'Private overview unavailable or changed. Reload the current view.';return true;}
   $error=$e instanceof InvalidArgumentException?$e->getMessage():'Some financial periods could not be read. Coverage is incomplete.';
  }
  render_write('finance_overview',['writeTitle'=>'Financial overview and forecast','financeOverview'=>$overview,'financeError'=>$error]);return true;
 }
 try{if(isset($_GET['id']))$r=finplan_owned($uid,field_nonce($_GET['id']));}catch(Throwable){not_found();return true;}
 if(array_key_exists('export',$_GET)){
  journeys_method(['GET','HEAD']);
  try{finplan_export_response($uid,$r,$_GET);}catch(Throwable){http_response_code(409);header('Content-Type: text/plain; charset=UTF-8');if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo 'Private review extract unavailable. Reload the current period and try again.';}
  return true;
 }
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';
  if($action==='create')$r=finplan_create($uid,$_POST);
  elseif($r&&$action==='paypal-report')$r=finplan_paypal_report($uid,$r['id'],$_POST);
  elseif($r&&is_string($action))$r=finplan_change($uid,$r['id'],$_POST,$action);
  else throw new InvalidArgumentException('Choose a supported financial planning action.');
  flash('success','Private financial planning record retained. No payment, bank or statutory accounting record changed.');
  $returnSuffix=str_starts_with($action,'timing-')?'&timing=1#dated-cash-scenario':(str_starts_with($action,'book-open-')?'&bookkeeping=1&open_items=1#open-items':(str_starts_with($action,'book-')?'&bookkeeping=1#bookkeeping':''));
  redirect(url('/write/finance?id='.$r['id'].$returnSuffix));
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'Private financial record could not be confirmed.';}}
 try{$rows=finplan_rows($uid);if($r){
  $r=finplan_owned($uid,$r['id']);$summary=finplan_summary($r);
  $docs=array_values(array_filter(docbox_records($uid),static fn($d)=>$d['entity']===$r['entity']&&empty($d['archived'])&&$d['state']==='reviewed'&&trim($d['report'])!==''));
  foreach($r['entries']as$e)$statuses[$e['id']]=finplan_source_status($uid,$r,$e);
  if(isset($_GET['timing'])){$timing=finplan_timing_view($uid,$r);if($timing&&!$r['archived'])$timingSources=finplan_timing_sources($uid,$r);}
  if(isset($_GET['bookkeeping'])){$bookChart=finbook_chart($uid,$r);$bookTrial=finbook_trial($uid,$r,$bookChart);$bookLedger=finledger_build($uid,$r,$bookChart);if(isset($_GET['statements']))$statementReview=finstmt_report($uid,$r,$bookChart,null,$bookLedger,$bookTrial);if(isset($_GET['ledger_account'])){try{$accountHistory=finhistory_report($uid,$r,finbook_code($_GET['ledger_account']),finhistory_range($_GET['ledger_range']??null),$bookChart,null,$bookLedger);}catch(InvalidArgumentException $e){$historyError=$e->getMessage();}}if(isset($_GET['open_items'])){$openIndex=finar_index($uid,$r);$openItems=finar_report($uid,$r,$openIndex);$openControl=fincontrol_report($uid,$r,$openItems,$openIndex,$bookLedger,$bookChart);}try{finledger_posting_guard($uid,$r);}catch(InvalidArgumentException){$bookLocked=true;}}
 }}catch(Throwable){if($error==='')$error='Some financial or source records could not be read. Coverage is incomplete.';}
 render_write('finance',['writeTitle'=>'Financial planning','financeRecord'=>$r,'financeRows'=>$rows,'financeDocuments'=>$docs,'financeStatuses'=>$statuses,'financeSummary'=>$summary,'financeError'=>$error,'financeTiming'=>$timing,'financeTimingSources'=>$timingSources,'financeBookChart'=>$bookChart,'financeBookTrial'=>$bookTrial,'financeBookLedger'=>$bookLedger,'financeBookLocked'=>$bookLocked,'financeOpenItems'=>$openItems,'financeOpenIndex'=>$openIndex,'financeOpenControl'=>$openControl,'financeAccountHistory'=>$accountHistory,'financeHistoryError'=>$historyError,'financeStatementReview'=>$statementReview]);return true;
}
