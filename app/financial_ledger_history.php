<?php
declare(strict_types=1);

/** Private account transaction history from the verified local ledger chain.
 * No new postings, bank reads or accounting classifications. */
function finhistory_range(mixed $value):int{
 return (int)field_choice($value??'3',['1'=>'One month','3'=>'Three months','6'=>'Six months','12'=>'Twelve months'],'ledger history interval');
}
function finhistory_report(int $uid,array $r,string $code,int $range,?array $chart=null,?array $periods=null,?array $ledger=null):array{
 if(!in_array($range,[1,3,6,12],true)||$r['month']>substr(cj_today(),0,7))throw new InvalidArgumentException('Choose an actual reporting month and supported history interval.');
 $code=finbook_code($code);$key='a:'.$code;
 $chart=$chart??finbook_chart($uid,$r);$account=$chart['accounts'][$key]??null;
 if(!$account)throw new InvalidArgumentException('Choose an account in the exact organisation and currency.');
 $periods=$periods??finledger_scope($uid,$r);$ledger=$ledger??finledger_build($uid,$r,$chart,$periods);
 $requested=finplan_shift_month($r['month'],1-$range);
 $result=['entity'=>$r['entity'],'currency'=>$r['currency'],'account'=>$code,'name'=>$account['name'],'type'=>$account['type'],'definition_digest'=>$account['definition_digest'],'chart_revision'=>$chart['version'],'requested_from'=>$requested,'through'=>$r['month'],'range'=>$range,'asof'=>finar_asof($r),'ready'=>$ledger['ready'],'reason'=>$ledger['reason'],'opening_month'=>$ledger['opening_month'],'opening_digest'=>$ledger['opening_digest'],'ledger_warnings'=>$ledger['warnings'],'opening'=>null,'closing'=>null,'debit'=>null,'credit'=>null,'months'=>[],'rows'=>[]];
 if(!$ledger['ready'])return $result;
 $start=max($requested,$ledger['opening_month']);$result['covered_from']=$start;
 $balance=$ledger['accounts'][$key]['initial'];$totalDr=0;$totalCr=0;$opening=null;
 foreach($ledger['periods']as$covered){
  $p=$periods[$covered['month']]??null;
  if(!$p||$p['id']!==$covered['id'])throw new RuntimeException('Ledger period coverage changed.');
  $included=$p['month']>=$start;
  if($included&&$opening===null)$opening=$balance;
  $journalRows=[];
  foreach($p['journals']??[]as$j){
   if($j['state']!=='posted')continue;
   foreach($j['lines']as$line)if($line['code']===$code){
    if($j['date']>$result['asof']||substr($j['date'],0,7)!==$p['month'])throw new RuntimeException('Posted journal date requires reconciliation.');
    $journalRows[]=['journal'=>$j,'line'=>$line];break;
   }
  }
  // Date is the economic-event date; posting time and ID are a deterministic
  // display order only, not proof of intra-day transaction timing.
  usort($journalRows,static fn($a,$b)=>[$a['journal']['date'],$a['journal']['posted_at'],$a['journal']['id']]<=>[$b['journal']['date'],$b['journal']['posted_at'],$b['journal']['id']]);
  $monthOpen=$balance;$dr=0;$cr=0;
  $trial=$included?finbook_trial($uid,$p,$chart):null;
  foreach($journalRows as$entry){
   $j=$entry['journal'];$line=$entry['line'];$before=$balance;
   $dr+=$line['debit'];$cr+=$line['credit'];$balance+=$line['debit']-$line['credit'];
   if(!$included)continue;
   $warning=$trial['warnings'][$j['id']]??null;
   if(isset($j['reversal_source'])){$w=finledger_reversal_warning($periods,$p,$j);if($w!==null)$warning=$warning?($warning.'; '.$w):$w;}
   $result['rows'][]=['month'=>$p['month'],'period'=>$p['id'],'revision'=>$p['version'],'close_digest'=>$covered['close_digest'],'date'=>$j['date'],'id'=>$j['id'],'digest'=>$j['digest'],'reference'=>$j['reference'],'description'=>$j['description'],'kind'=>$j['kind'],'posted_at'=>$j['posted_at'],'debit'=>$line['debit'],'credit'=>$line['credit'],'before'=>$before,'after'=>$balance,'source'=>$j['source'],'account_review'=>$j['posted_account_reviews'][$key],'warning'=>$warning,'reversal_of'=>$j['reversal_of'],'reversal_source'=>$j['reversal_source']??null];
  }
  if(!$included)continue;
  $expected=$trial['accounts'][$key]??['debit'=>0,'credit'=>0];
  if($dr!==$expected['debit']||$cr!==$expected['credit'])throw new RuntimeException('Account transaction history differs from posted movement totals.');
  $totalDr+=$dr;$totalCr+=$cr;
  $result['months'][]=['month'=>$p['month'],'id'=>$p['id'],'revision'=>$p['version'],'state'=>$covered['close_digest']?'closed':'open','close_digest'=>$covered['close_digest'],'opening'=>$monthOpen,'debit'=>$dr,'credit'=>$cr,'closing'=>$balance,'count'=>count($journalRows)];
 }
 if($opening===null||$balance!==$ledger['accounts'][$key]['closing']||$opening+$totalDr-$totalCr!==$balance)throw new RuntimeException('Account history does not reconcile to cumulative ledger.');
 $result['opening']=$opening;$result['closing']=$balance;$result['debit']=$totalDr;$result['credit']=$totalCr;
 return $result;
}
function finhistory_export(array $report,array $r):array{
 if(!$report['ready'])throw new InvalidArgumentException('Account history coverage is incomplete.');
 $headers=['schema','entity','currency','account_code','account_name','classification','requested_from','covered_from','through','as_of','selected_period_revision','row_kind','month','period_id','period_revision','period_close_digest','economic_date','journal_id','journal_digest','reference','description','posted_at_utc','debit','credit','opening_net_debit','closing_net_debit','source_id','source_revision','source_sha256','account_review_revision_at_posting','account_review_source_id_at_posting','reversal_of','original_period_id','original_close_digest','source_warning','qualification'];
 $common=['wa-general-ledger-history-v1',$report['entity'],$report['currency'],$report['account'],$report['name'],$report['type'],$report['requested_from'],$report['covered_from'],$report['through'],$report['asof'],(string)$r['version']];
 $rows=[];
 foreach($report['months']as$m){
  $rows[]=array_merge($common,['monthly subtotal',$m['month'],$m['id'],(string)$m['revision'],$m['close_digest'],null,null,null,null,null,null,$m['debit'],$m['credit'],$m['opening'],$m['closing'],null,null,null,null,null,null,null,null,null,'Subtotal of detailed posted lines; do not add to transaction rows']);
  foreach($report['rows']as$j)if($j['month']===$m['month']){
   $rows[]=array_merge($common,['posted transaction',$j['month'],$j['period'],(string)$j['revision'],$j['close_digest'],$j['date'],$j['id'],$j['digest'],$j['reference'],$j['description'],gmdate('Y-m-d\TH:i:s\Z',$j['posted_at']),$j['debit'],$j['credit'],$j['before'],$j['after']],finplan_export_source($j['source']),[(string)$j['account_review']['chart_revision'],$j['account_review']['source']['id'],$j['reversal_of'],$j['reversal_source']['period']??null,$j['reversal_source']['close_digest']??null,$j['warning'],'Posted local journal; same-day ordering is not actual intraday cash timing']);
  }
 }
 return ['headers'=>$headers,'rows'=>$rows];
}
