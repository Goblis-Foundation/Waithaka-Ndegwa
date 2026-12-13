<?php
declare(strict_types=1);

/** Private, single-currency local bookkeeping. No tax submission, bank
 * operation, statutory declaration or automatic posting from source systems.
 * Account definitions are append-only; journals post only after a separate
 * explicit review. Posted entries are immutable, including after reversal. */
function finbook_types():array{return ['asset'=>'Assets','liability'=>'Liabilities','equity'=>'Equity','income'=>'Income','expense'=>'Expenses'];}
function finbook_code(mixed $value):string{
 if(!is_string($value)||!preg_match('/^[A-Z0-9]{3,12}$/D',$value))throw new InvalidArgumentException('Use a stable uppercase alphanumeric account code of 3–12 characters.');return $value;
}
function finbook_definition(array $account):string{return field_digest(array_intersect_key($account,['code'=>true,'name'=>true,'type'=>true]));}
function finbook_key(int $uid,array $r):string{return 'finance.chart.'.$uid.'.'.finplan_entity($r['entity']).'.'.cj_currency($r['currency']);}
function finbook_chart(int $uid,array $r):array{
 finplan_owner($uid);$chart=comm_get(finbook_key($uid,$r));
 if(!$chart)return ['owner'=>$uid,'entity'=>$r['entity'],'currency'=>$r['currency'],'version'=>0,'accounts'=>[]];
 if(($chart['owner']??null)!==$uid||($chart['entity']??null)!==$r['entity']||($chart['currency']??null)!==$r['currency']||!is_int($chart['version']??null)||!is_array($chart['accounts']??null))throw new RuntimeException('Chart scope requires reconciliation.');
 foreach($chart['accounts']as$key=>$account)if($key!=='a:'.finbook_code($account['code']??null)||!isset(finbook_types()[$account['type']??''])||!is_string($account['definition_digest']??null)||!hash_equals($account['definition_digest'],finbook_definition($account))||!is_string($account['digest']??null)||!hash_equals($account['digest'],field_digest(array_diff_key($account,['digest'=>true]))))throw new RuntimeException('Chart account integrity requires reconciliation.');
 return $chart;
}
function finbook_add_account(int $uid,array $r,array $in):array{
 $chart=finbook_chart($uid,$r);
 if(($in['chart_version']??null)!==(string)$chart['version'])throw new InvalidArgumentException('Reload the exact current chart of accounts.');
 if(($in['account_review']??null)!=='1')throw new InvalidArgumentException('Review the classification and supporting original before creating a permanent account code.');
 $code=finbook_code($in['account_code']??null);$key='a:'.$code;
 $name=reader_text($in['account_name']??'','Account name',120,true);
 if(preg_match('/[\r\n\t]/u',$name))throw new InvalidArgumentException('Use a single-line account name.');
 $type=field_choice($in['account_type']??null,finbook_types(),'account classification');
 $source=finplan_source($uid,$r,$in['account_source']??null);
 $fields=['code'=>$code,'name'=>$name,'type'=>$type,'source'=>$source,'basis'=>reader_text($in['account_basis']??'','Account classification review evidence',500,true)];
 if(isset($chart['accounts'][$key])){
  $old=$chart['accounts'][$key];if(array_intersect_key($old,$fields)===$fields)return $r;
  throw new InvalidArgumentException('This account code is already reserved. Existing definitions cannot be overwritten.');
 }
 foreach($chart['accounts']as$old)if(finplan_ref($old['name'])===finplan_ref($name))throw new InvalidArgumentException('This account name is already reserved. Review the existing chart.');
 if(count($chart['accounts'])>=100)throw new RuntimeException('Chart capacity reached; preserve retained accounts.');
 $chart['version']++;$record=$fields+['definition_digest'=>finbook_definition($fields),'chart_revision'=>$chart['version'],'review_history'=>[],'at'=>time()];$chart['accounts'][$key]=$record+['digest'=>field_digest($record)];
 ksort($chart['accounts'],SORT_STRING);if(strlen(json_encode($chart,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>400000)throw new RuntimeException('Chart capacity reached; preserve retained evidence.');comm_put(finbook_key($uid,$r),$chart);return $r;
}
/** Refresh only the reviewed evidence, never the permanent code/type/name.
 * Historical journals bind the stable definition and the review used at posting. */
function finbook_refresh_account(int $uid,array $r,array $in):array{
 $chart=finbook_chart($uid,$r);
 if(($in['chart_version']??null)!==(string)$chart['version'])throw new InvalidArgumentException('Reload the current chart.');
 $code=finbook_code($in['account_code']??null);$key='a:'.$code;$old=$chart['accounts'][$key]??null;
 if(!$old||!is_string($in['account_digest']??null)||!hash_equals($old['digest'],$in['account_digest']))throw new InvalidArgumentException('Review the exact current account definition and evidence.');
 if(($in['account_review']??null)!=='1')throw new InvalidArgumentException('Explicitly review the original and unchanged classification.');
 $source=finplan_source($uid,$r,$in['account_source']??null);$basis=reader_text($in['account_basis']??'','Updated classification review evidence',500,true);
 if($source===$old['source']&&$basis===$old['basis'])return $r;
 $history=$old['review_history'];if(count($history)>=8)throw new RuntimeException('Account review history capacity reached.');
 $history[]=['prior'=>array_diff_key($old,['review_history'=>true]),'reason'=>reader_text($in['account_reason']??'','Account evidence review reason',500,true),'at'=>time()];
 $chart['version']++;
 $record=array_replace(array_diff_key($old,['digest'=>true]),['source'=>$source,'basis'=>$basis,'chart_revision'=>$chart['version'],'review_history'=>$history,'at'=>time()]);
 $chart['accounts'][$key]=$record+['digest'=>field_digest($record)];
 if(strlen(json_encode($chart,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>400000)throw new RuntimeException('Chart review capacity reached; preserve retained evidence.');
 comm_put(finbook_key($uid,$r),$chart);return $r;
}
function finbook_account_reviews(int $uid,array $r,array $chart,array $lines,bool $requireCurrent):array{
 $reviews=[];
 foreach($lines as$l){
  $a=$chart['accounts']['a:'.$l['code']];
  if($requireCurrent)finbook_source_current($uid,$r,$a['source']);
  $reviews['a:'.$l['code']]=['definition_digest'=>$a['definition_digest'],'review_digest'=>$a['digest'],'source'=>$a['source'],'basis'=>$a['basis'],'chart_revision'=>$a['chart_revision']];
 }return $reviews;
}
function finbook_lines(array $chart,mixed $input,int $maximum=12):array{
 if(!is_array($input)||!array_is_list($input)||count($input)<2||count($input)>$maximum)throw new InvalidArgumentException('Use between two and the allowed number of distinct account lines.');
 $lines=[];$seen=[];$debit=0;$credit=0;
 foreach($input as$row){
  if(!is_array($row)||array_diff_key($row,['code'=>true,'debit'=>true,'credit'=>true]))throw new InvalidArgumentException('Invalid journal line fields.');
  $code=$row['code']??'';$d=$row['debit']??'';$c=$row['credit']??'';
  if($code===''&&$d===''&&$c==='')continue;
  $code=finbook_code($code);$account=$chart['accounts']['a:'.$code]??null;
  if(!$account||isset($seen['a:'.$code]))throw new InvalidArgumentException('Select distinct existing chart accounts; combine repeated account amounts before review.');
  $seen['a:'.$code]=true;
  $dr=$d===''?0:finplan_amount($d,'debit');$cr=$c===''?0:finplan_amount($c,'credit');
  if(($dr>0)===($cr>0))throw new InvalidArgumentException('Each journal line must have one positive debit or credit, not both.');
  $debit+=$dr;$credit+=$cr;
  $lines[]=['code'=>$code,'name'=>$account['name'],'type'=>$account['type'],'account_digest'=>$account['definition_digest'],'debit'=>$dr,'credit'=>$cr];
 }
 if(count($lines)<2||$debit<=0||$debit!==$credit)throw new InvalidArgumentException('Total debits and credits must be positive and exactly equal.');
 return $lines;
}
function finbook_totals(array $lines):array{
 $d=0;$c=0;$seen=[];
 foreach($lines as$l){
  $code=finbook_code($l['code']??null);
  if(isset($seen['a:'.$code])||!is_int($l['debit']??null)||!is_int($l['credit']??null)||$l['debit']<0||$l['credit']<0||($l['debit']>0)===($l['credit']>0))throw new RuntimeException('Retained journal line requires reconciliation.');
  $seen['a:'.$code]=true;$d+=$l['debit'];$c+=$l['credit'];
 }
 if(count($lines)<2||$d<=0||$d!==$c)throw new RuntimeException('Retained journal is not balanced.');
 return ['debit'=>$d,'credit'=>$c];
}
function finbook_reference(string $reference,array $r):string{return field_digest([$r['entity'],$r['currency'],finplan_ref($reference)]);}
function finbook_id(array $r,string $reference):string{return substr(hash('sha256','finance-journal|'.finbook_reference($reference,$r)),0,32);}
function finbook_date(array $r,mixed $value):string{
 $date=comm_date($value);if(substr($date,0,7)!==$r['month']||$date>cj_today())throw new InvalidArgumentException('Use an actual economic-event date in this reporting month, no later than today.');return $date;
}
function finbook_assert_unique(int $uid,array $r,string $id):void{
 foreach(finplan_rows($uid)as$p)if($p['entity']===$r['entity']&&$p['currency']===$r['currency']&&$p['id']!==$r['id']&&isset($p['journals'][$id]))throw new InvalidArgumentException('This journal reference is already reserved in another period. Review the existing record.');
}
function finbook_fields(array $journal):array{
 return array_intersect_key($journal,array_fill_keys(['reference','date','kind','description','source','basis','lines','reversal_of','reversal_source'],true));
}
function finbook_validate(array $chart,array $journal):void{
 if(!is_string($journal['digest']??null)||!hash_equals($journal['digest'],field_digest(finbook_fields($journal))))throw new RuntimeException('Retained journal integrity requires reconciliation.');
 finbook_totals($journal['lines']);
 foreach($journal['lines']as$l){
  $a=$chart['accounts']['a:'.$l['code']]??null;
  if(!$a||$l['name']!==$a['name']||$l['type']!==$a['type']||!hash_equals($l['account_digest'],$a['definition_digest']))throw new RuntimeException('Journal account mapping changed; reconcile the original.');
 }
}
function finbook_source_current(int $uid,array $r,array $source):void{
 $token=$source['id'].':'.$source['revision'].':'.$source['sha256'];
 if(finplan_source($uid,$r,$token)!==$source)throw new InvalidArgumentException('Review the current exact original before posting.');
}
function finbook_draft(int $uid,array $r,array $in):array{
 $chart=finbook_chart($uid,$r);
 if(($in['chart_version']??null)!==(string)$chart['version'])throw new InvalidArgumentException('Reload the current chart before preparing the journal.');
 $reference=reader_text($in['journal_reference']??'','Unique economic event reference',160,true);
 if(preg_match('/[\r\n\t]/u',$reference))throw new InvalidArgumentException('Use a single-line event reference.');
 $id=finbook_id($r,$reference);finbook_assert_unique($uid,$r,$id);
 $fields=['reference'=>$reference,'date'=>finbook_date($r,$in['journal_date']??null),'kind'=>field_choice($in['journal_kind']??null,['transaction'=>'Transaction','adjustment'=>'Adjustment'],'journal kind'),'description'=>reader_text($in['journal_description']??'','Economic event description',240,true),'source'=>finplan_source($uid,$r,$in['journal_source']??null),'basis'=>reader_text($in['journal_basis']??'','Exact event, classification and source evidence',500,true),'lines'=>finbook_lines($chart,$in['journal_lines']??null),'reversal_of'=>null];
 $old=$r['journals'][$id]??null;$digest=field_digest($fields);$history=$old['history']??[];
 if($old){
  if($old['state']!=='draft')throw new InvalidArgumentException('This reference is reserved by a posted or withdrawn journal. Posted entries require a separate reversal.');
  if(hash_equals($old['digest'],$digest))return $r;
  if(!is_string($in['journal_digest']??null)||!hash_equals($old['digest'],$in['journal_digest']))throw new InvalidArgumentException('Review the exact retained draft before revising.');
  if(count($history)>=5)throw new RuntimeException('Draft revision capacity reached.');
  $history[]=['prior'=>array_diff_key($old,['history'=>true]),'reason'=>reader_text($in['journal_reason']??'','Draft revision reason',500,true),'at'=>time()];
 }elseif(($in['journal_digest']??'')!==''||count($r['journals']??[])>=100)throw new InvalidArgumentException('Journal identity changed or monthly capacity reached.');
 $r['journals'][$id]=$fields+['id'=>$id,'digest'=>$digest,'state'=>'draft','chart_revision'=>$chart['version'],'history'=>$history,'at'=>time()];
 return finplan_store($uid,$r);
}
function finbook_exact(array $r,array $in):array{
 $id=field_nonce($in['journal_id']??null);$j=$r['journals'][$id]??null;
 if(!$j||!is_string($in['journal_digest']??null)||!hash_equals($j['digest'],$in['journal_digest']))throw new InvalidArgumentException('Review the exact current journal.');
 return $j;
}
function finbook_post(int $uid,array $r,array $in):array{
 $j=finbook_exact($r,$in);if($j['state']!=='draft')throw new InvalidArgumentException('Only a retained draft can be posted.');
 if(($in['journal_post_review']??null)!=='1')throw new InvalidArgumentException('Explicitly confirm the economic event, unique reference, accounting treatment and exact balanced lines.');
 $chart=finbook_chart($uid,$r);if(($in['chart_version']??null)!==(string)$chart['version'])throw new InvalidArgumentException('Reload the current chart.');
 finbook_validate($chart,$j);finbook_source_current($uid,$r,$j['source']);finbook_assert_unique($uid,$r,$j['id']);
 $j['posted_account_reviews']=finbook_account_reviews($uid,$r,$chart,$j['lines'],true);
 $j['state']='posted';$j['posted_at']=time();$j['posted_chart_revision']=$chart['version'];$j['posting_basis']=reader_text($in['posting_basis']??'','Posting review evidence',500,true);
 $r['journals'][$j['id']]=$j;return finplan_store($uid,$r);
}
function finbook_withdraw(int $uid,array $r,array $in):array{
 $j=finbook_exact($r,$in);if($j['state']!=='draft')throw new InvalidArgumentException('Only an unposted draft may be withdrawn.');
 $j['state']='withdrawn';$j['withdrawn_at']=time();$j['withdrawn_reason']=reader_text($in['journal_reason']??'','Withdrawal reason',500,true);$r['journals'][$j['id']]=$j;return finplan_store($uid,$r);
}
/** Original journal IDs are unique across months within the entity/currency.
 * Reserve the original across the entire scope, not merely its own month. */
function finbook_reversal_index(array $periods,array $scope):array{
 $index=[];
 foreach($periods as$p)if($p['entity']===$scope['entity']&&$p['currency']===$scope['currency'])foreach($p['journals']??[]as$j){
  if($j['state']!=='posted'||($j['reversal_of']??null)===null)continue;
  $id=$j['reversal_of'];
  if(isset($index[$id]))throw new RuntimeException('Duplicate retained reversals require reconciliation.');
  $index[$id]=['period'=>$p['id'],'month'=>$p['month'],'journal'=>$j['id'],'reference'=>$j['reference']];
 }
 return $index;
}
function finbook_reversed(array $r,string $id):bool{
 return isset(finbook_reversal_index([$r],$r)[$id]);
}
function finbook_cross_original(int $uid,array $r,array $in,array $chart):array{
 $source=finplan_owned($uid,field_nonce($in['source_period']??null));
 if($source['entity']!==$r['entity']||$source['currency']!==$r['currency']||$source['month']>=$r['month'])throw new InvalidArgumentException('Choose an earlier period in the same organisation and currency.');
 $close=finledger_current_close($source);
 if(!$close||!is_string($in['source_close']??null)||!hash_equals($close['digest'],$in['source_close']))throw new InvalidArgumentException('Review the exact current closed-period receipt before retaining a later reversal.');
 $ledger=finledger_build($uid,$r,$chart);
 if(!$ledger['ready']||$ledger['closed']!==null)throw new InvalidArgumentException('Require an open destination period and contiguous reviewed ledger coverage.');
 $original=finbook_exact($source,$in);
 return [$source,$original,$close];
}
function finbook_reverse(int $uid,array $r,array $in,bool $cross=false):array{
 $chart=finbook_chart($uid,$r);
 if(($in['chart_version']??null)!==(string)$chart['version'])throw new InvalidArgumentException('Reload the current chart.');
 if($cross){
  if(($in['cross_period_review']??null)!=='1')throw new InvalidArgumentException('Independently review and confirm the accounting treatment in the later period, rather than restating the original closed period.');
  [$sourcePeriod,$original,$close]=finbook_cross_original($uid,$r,$in,$chart);
 }else{$original=finbook_exact($r,$in);}
 $reserved=finbook_reversal_index(finledger_scope($uid,$r),$r);
 if($original['state']!=='posted'||$original['reversal_of']!==null||isset($reserved[$original['id']]))throw new InvalidArgumentException('Choose a posted original not already reversed in any period. Reversal entries cannot be reversed through this workflow.');
 if(($in['journal_reverse_review']??null)!=='1')throw new InvalidArgumentException('Independently review and authorize the exact reversal.');
 finbook_validate($chart,$original);
 $reference=reader_text($in['reversal_reference']??'','Distinct reversal reference',160,true);
 if(preg_match('/[\r\n\t]/u',$reference))throw new InvalidArgumentException('Use a single-line reversal reference.');
 $id=finbook_id($r,$reference);finbook_assert_unique($uid,$r,$id);
 if(isset($r['journals'][$id])||count($r['journals']??[])>=100)throw new InvalidArgumentException('Reversal reference already reserved or monthly capacity reached.');
 $date=finbook_date($r,$in['reversal_date']??null);if($date<$original['date'])throw new InvalidArgumentException('Reversal cannot predate the original journal.');
 $source=finplan_source($uid,$r,$in['reversal_source']??null);
 $reason=reader_text($in['reversal_reason']??'','Reason and independently reviewed reversal evidence',500,true);
 $lines=array_map(static fn($l)=>array_replace($l,['debit'=>$l['credit'],'credit'=>$l['debit']]),$original['lines']);
 $fields=['reference'=>$reference,'date'=>$date,'kind'=>'reversal','description'=>'Reversal of '.$original['reference'],'source'=>$source,'basis'=>$reason,'lines'=>$lines,'reversal_of'=>$original['id']];
 if($cross)$fields['reversal_source']=['period'=>$sourcePeriod['id'],'month'=>$sourcePeriod['month'],'reference'=>$original['reference'],'journal_digest'=>$original['digest'],'close_digest'=>$close['digest']];
 $r['journals'][$id]=$fields+['id'=>$id,'digest'=>field_digest($fields),'state'=>'posted','chart_revision'=>$chart['version'],'history'=>[],'at'=>time(),'posted_at'=>time(),'posted_chart_revision'=>$chart['version'],'posting_basis'=>$reason,'posted_account_reviews'=>finbook_account_reviews($uid,$r,$chart,$lines,true)];return finplan_store($uid,$r);
}
function finbook_trial(int $uid,array $r,array $chart):array{
 $accounts=[];$count=0;$drafts=0;$withdrawn=0;$debit=0;$credit=0;$warnings=[];
 foreach($r['journals']??[]as$j){
  finbook_validate($chart,$j);
  if($j['state']==='draft'){$drafts++;continue;}if($j['state']==='withdrawn'){$withdrawn++;continue;}if($j['state']!=='posted')throw new RuntimeException('Unknown journal state.');
  $count++;
  if(finplan_source_status($uid,$r,$j)!=='review current')$warnings[$j['id']]='Original source review changed or unavailable';
  foreach($j['lines']as$l){
   $key='a:'.$l['code'];$a=$chart['accounts'][$key];
   $review=$j['posted_account_reviews'][$key]??null;
   if(!$review||!hash_equals($review['definition_digest'],$l['account_digest']))throw new RuntimeException('Posted account review snapshot requires reconciliation.');
   if(finplan_source_status($uid,$r,$a)!=='review current'||finplan_source_status($uid,$r,$review)!=='review current')$warnings[$j['id']]='Original journal or account review changed or unavailable';
   $accounts[$key]??=['code'=>$l['code'],'name'=>$l['name'],'type'=>$l['type'],'debit'=>0,'credit'=>0,'net'=>0];
   $accounts[$key]['debit']+=$l['debit'];$accounts[$key]['credit']+=$l['credit'];$accounts[$key]['net']+=$l['debit']-$l['credit'];$debit+=$l['debit'];$credit+=$l['credit'];
  }
 }
 if($debit!==$credit)throw new RuntimeException('Posted journal totals require reconciliation.');
 ksort($accounts,SORT_STRING);
 return ['accounts'=>$accounts,'posted'=>$count,'drafts'=>$drafts,'withdrawn'=>$withdrawn,'debit'=>$debit,'credit'=>$credit,'warnings'=>$warnings];
}
