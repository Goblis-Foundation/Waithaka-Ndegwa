<?php
declare(strict_types=1);

/** AR/AP evidence allocation over immutable posted journal lines.
 * No invoice, receipt, payment or journal is created by this register. */
function finar_line_key(string $journal,string $code):string{return $journal.'|'.$code;}
function finar_side(array $line,string $kind,bool $settlement=false):int{
 if($kind==='receivable'&&$line['type']==='asset')return $settlement?$line['credit']:$line['debit'];
 if($kind==='payable'&&$line['type']==='liability')return $settlement?$line['debit']:$line['credit'];
 return 0;
}
function finar_scope_index(array $periods,array $r):array{
 $out=['periods'=>[],'journals'=>[],'items'=>[],'allocations'=>[],'reserved'=>[],'references'=>[],'reversals'=>[]];
 foreach($periods as$p)if($p['entity']===$r['entity']&&$p['currency']===$r['currency']){
  $out['periods'][$p['id']]=$p;
  foreach($p['journals']??[]as$j){
   if(isset($out['journals'][$j['id']]))throw new RuntimeException('Duplicate journal identity requires reconciliation.');
   $out['journals'][$j['id']]=['period'=>$p['id'],'record'=>$j];
  }
 }
 foreach($out['journals']as$id=>$entry){$j=$entry['record'];if($j['state']==='posted'&&$j['reversal_of']!==null){
  if(isset($out['reversals'][$j['reversal_of']]))throw new RuntimeException('Duplicate journal reversal requires reconciliation.');
  $out['reversals'][$j['reversal_of']]=$j['date'];
 }}
 foreach($out['periods']as$p)foreach(['open_items'=>'items','open_allocations'=>'allocations']as$key=>$type)foreach($p[$key]??[]as$id=>$record){
  if($id!==$record['id']||$record['period']!==$p['id']||!is_string($record['digest']??null)||!hash_equals($record['digest'],field_digest(array_diff_key($record,['digest'=>true]))))throw new RuntimeException('Retained open-item evidence requires reconciliation.');
  $entry=$out['journals'][$record['journal']]??null;$j=$entry['record']??null;
  if(!$j||$entry['period']!==$p['id']||$j['state']!=='posted'||$j['reversal_of']!==null||$j['date']!==$record['date']||!hash_equals($j['digest'],$record['journal_digest']))throw new RuntimeException('Open-item original journal requires reconciliation.');
  $line=null;foreach($j['lines']as$candidate)if($candidate['code']===$record['code'])$line=$candidate;
  if(!$line||finar_side($line,$record['kind'],$type==='allocations')!==$record['amount']||$record['amount']<=0)throw new RuntimeException('Open-item account line requires reconciliation.');
  $lineKey=finar_line_key($j['id'],$line['code']);
  if(isset($out['reserved'][$lineKey])||isset($out[$type][$id]))throw new RuntimeException('A posted line is allocated more than once.');
  $out['reserved'][$lineKey]=$id;$out[$type][$id]=$record;
  if($type==='items'){
   if(isset($out['references'][$record['reference_key']]))throw new RuntimeException('Duplicate obligation reference requires reconciliation.');
   $out['references'][$record['reference_key']]=$id;
  }
 }
 $amounts=[];
 foreach($out['allocations']as$alloc){
  $item=$out['items'][$alloc['item']]??null;
  if(!$item||$item['kind']!==$alloc['kind']||$item['code']!==$alloc['code']||$alloc['date']<$item['date']||!hash_equals($item['digest'],$alloc['item_digest']))throw new RuntimeException('Settlement allocation does not match its original open item.');
  $amounts[$item['id']]=($amounts[$item['id']]??0)+$alloc['amount'];
  if($amounts[$item['id']]>$item['amount'])throw new RuntimeException('Retained settlements exceed the original obligation.');
 }
 return $out;
}
function finar_index(int $uid,array $r):array{return finar_scope_index(finledger_scope($uid,$r),$r);}
function finar_posted_line(int $uid,array $r,array $in,array $chart,array $index,string $kind,bool $settlement):array{
 $id=field_nonce($in['open_journal']??null);$entry=$index['journals'][$id]??null;$j=$entry['record']??null;
 if(!$j||$entry['period']!==$r['id']||$j['state']!=='posted'||$j['reversal_of']!==null||isset($index['reversals'][$id])||!is_string($in['open_journal_digest']??null)||!hash_equals($j['digest'],$in['open_journal_digest']))throw new InvalidArgumentException('Select an exact unreversed posted journal in this reporting period.');
 finbook_validate($chart,$j);finbook_source_current($uid,$r,$j['source']);
 $code=finbook_code($in['open_code']??null);$line=null;
 foreach($j['lines']as$l)if($l['code']===$code)$line=$l;
 if(!$line||finar_side($line,$kind,$settlement)<=0)throw new InvalidArgumentException('Select the correct posted asset or liability line and direction.');
 finbook_source_current($uid,$r,$chart['accounts']['a:'.$code]['source']);
 if(isset($index['reserved'][finar_line_key($id,$code)]))throw new InvalidArgumentException('This exact posted account line is already reserved. Review the existing allocation.');
 return [$j,$line,finar_side($line,$kind,$settlement)];
}
function finar_text(mixed $value,string $label,int $max):string{
 $s=reader_text($value,$label,$max,true);
 if(preg_match('/[\r\n\t]/u',$s))throw new InvalidArgumentException('Use a single-line '.$label.'.');
 return $s;
}
function finar_recognize(int $uid,array $r,array $in):array{
 if(($in['open_review']??null)!=='1')throw new InvalidArgumentException('Confirm the existing actual receivable or payable, correct control account and supporting original.');
 $kind=field_choice($in['open_kind']??null,['receivable'=>'Receivable','payable'=>'Payable'],'open item kind');
 $chart=finbook_chart($uid,$r);$index=finar_index($uid,$r);
 [$j,$line,$amount]=finar_posted_line($uid,$r,$in,$chart,$index,$kind,false);
 $party=finar_text($in['open_party']??null,'counterparty label',120);$ref=finar_text($in['open_reference']??null,'invoice or obligation reference',160);$due=comm_date($in['open_due']??null);
 $refKey=field_digest([$kind,finplan_ref($party),finplan_ref($ref)]);
 if(isset($index['references'][$refKey]))throw new InvalidArgumentException('This counterparty obligation reference is already retained.');
 if(count($r['open_items']??[])>=100)throw new RuntimeException('Monthly open-item capacity reached; preserve retained evidence.');
 $id=substr(hash('sha256','open-item|'.$r['id'].'|'.finar_line_key($j['id'],$line['code'])),0,32);
 $fields=['id'=>$id,'period'=>$r['id'],'kind'=>$kind,'journal'=>$j['id'],'journal_digest'=>$j['digest'],'date'=>$j['date'],'code'=>$line['code'],'amount'=>$amount,'party'=>$party,'reference'=>$ref,'reference_key'=>$refKey,'due'=>$due,'source'=>finplan_source($uid,$r,$in['open_source']??null),'basis'=>reader_text($in['open_basis']??'','Original obligation and account classification evidence',500,true),'at'=>time()];
 $r['open_items'][$id]=$fields+['digest'=>field_digest($fields)];return finplan_store($uid,$r);
}
function finar_asof(array $r):string{
 $end=(new DateTimeImmutable($r['month'].'-01',new DateTimeZone('Africa/Nairobi')))->modify('last day of this month')->format('Y-m-d');
 return min($end,cj_today());
}
function finar_bucket(string $due,string $date):string{
 if($due>=$date)return 'current';
 $days=(new DateTimeImmutable($due))->diff(new DateTimeImmutable($date))->days;
 return $days<=30?'1-30':($days<=60?'31-60':($days<=90?'61-90':'91+'));
}
function finar_evidence_status(int $uid,array $scope,array $index,array $record,string $date,array $chart):array{
 $warnings=[];$p=$index['periods'][$record['period']];$j=$index['journals'][$record['journal']]['record'];
 finbook_validate($chart,$j);
 if(isset($index['reversals'][$record['journal']])&&$index['reversals'][$record['journal']]<=$date)$warnings[]='Linked journal has been reversed; review the allocation separately';
 if(finplan_source_status($uid,$scope,$record)!=='review current'||finplan_source_status($uid,$p,$j)!=='review current')$warnings[]='Original obligation or journal evidence review changed';
 $account=$chart['accounts']['a:'.$record['code']]??null;$review=$j['posted_account_reviews']['a:'.$record['code']]??null;
 if(!$account||!$review||finplan_source_status($uid,$scope,$account)!=='review current'||finplan_source_status($uid,$scope,$review)!=='review current')$warnings[]='Account review changed or unavailable';
 return $warnings;
}
function finar_report(int $uid,array $r,?array $index=null):array{
 $index=$index??finar_index($uid,$r);$date=finar_asof($r);$chart=finbook_chart($uid,$r);
 $totals=[];foreach(['receivable','payable']as$kind)$totals[$kind]=['current'=>0,'1-30'=>0,'31-60'=>0,'61-90'=>0,'91+'=>0,'review'=>0];
 $items=[];$allocations=[];
 foreach($index['allocations']as$alloc)if($alloc['date']<=$date)$allocations[$alloc['item']][]=$alloc;
 foreach($index['items']as$item)if($item['date']<=$date){
  $warnings=finar_evidence_status($uid,$r,$index,$item,$date,$chart);$amount=0;$details=[];
  foreach($allocations[$item['id']]??[]as$alloc){
   $w=finar_evidence_status($uid,$r,$index,$alloc,$date,$chart);$warnings=array_merge($warnings,$w);$amount+=$alloc['amount'];$details[]=$alloc+['warnings'=>$w];
  }
  $remaining=$item['amount']-$amount;if($remaining<0)throw new RuntimeException('Open-item allocation exceeds original.');
  $bucket=finar_bucket($item['due'],$date);$warnings=array_values(array_unique($warnings));
  $totals[$item['kind']][$warnings?'review':$bucket]+=$remaining;
  $items[$item['id']]=$item+['allocated'=>$amount,'outstanding'=>$remaining,'bucket'=>$bucket,'warnings'=>$warnings,'allocations'=>$details];
 }
 uasort($items,static fn($a,$b)=>[$a['due'],$a['id']]<=>[$b['due'],$b['id']]);
 return ['asof'=>$date,'items'=>$items,'totals'=>$totals,'chart_revision'=>$chart['version'],'coverage'=>'Retained posted-line allocations only; not a complete control-account reconciliation'];
}
function finar_allocate(int $uid,array $r,array $in):array{
 if(($in['open_review']??null)!=='1')throw new InvalidArgumentException('Review the exact original obligation and posted settlement, including amount and account classification.');
 $index=finar_index($uid,$r);$report=finar_report($uid,$r,$index);$id=field_nonce($in['open_item']??null);$item=$report['items'][$id]??null;
 if(!$item||!is_string($in['open_item_digest']??null)||!hash_equals($item['digest'],$in['open_item_digest'])||!is_string($in['open_snapshot']??null)||!hash_equals(field_digest($report),$in['open_snapshot'])||$item['warnings']||$item['outstanding']<=0)throw new InvalidArgumentException('Review the exact current outstanding item and allocation history before recording settlement evidence.');
 $chart=finbook_chart($uid,$r);[$j,$line,$amount]=finar_posted_line($uid,$r,$in,$chart,$index,$item['kind'],true);
 if($line['code']!==$item['code']||$j['date']<$item['date']||$amount>$item['outstanding'])throw new InvalidArgumentException('The full posted settlement line must use the same account, not predate the original, and not exceed outstanding.');
 // Reserve against all allocations, including later dates that may not appear in this as-of report.
 $total=0;foreach($index['allocations']as$old)if($old['item']===$id)$total+=$old['amount'];
 if($amount+$total>$item['amount'])throw new InvalidArgumentException('This allocation would exceed the original obligation across all periods.');
 if(count($r['open_allocations']??[])>=100)throw new RuntimeException('Monthly allocation capacity reached.');
 $aid=substr(hash('sha256','open-allocation|'.$r['id'].'|'.finar_line_key($j['id'],$line['code'])),0,32);
 $fields=['id'=>$aid,'period'=>$r['id'],'item'=>$id,'item_digest'=>$item['digest'],'kind'=>$item['kind'],'journal'=>$j['id'],'journal_digest'=>$j['digest'],'date'=>$j['date'],'code'=>$line['code'],'amount'=>$amount,'source'=>finplan_source($uid,$r,$in['open_source']??null),'basis'=>reader_text($in['open_basis']??'','Exact settlement or offset evidence',500,true),'at'=>time()];
 $r['open_allocations'][$aid]=$fields+['digest'=>field_digest($fields)];return finplan_store($uid,$r);
}
