<?php
declare(strict_types=1);

/** One reviewed opening per entity/currency, contiguous closed-period
 * chain, and a current-month cumulative local ledger. No statutory or
 * source-system mutation. All earlier closures are immutable receipts. */
function finledger_scope(int $uid,array $r):array{
 $periods=[];foreach(finplan_rows($uid)as$p)if($p['entity']===$r['entity']&&$p['currency']===$r['currency']){
  if(isset($periods[$p['month']]))throw new RuntimeException('Duplicate ledger period requires reconciliation.');
  $periods[$p['month']]=$p;
 }
 $periods[$r['month']]=$r;ksort($periods,SORT_STRING);return $periods;
}
function finledger_current_close(array $p):?array{
 $h=$p['ledger_closures']??[];if(!$h)return null;$last=end($h);
 if(!is_array($last)||!in_array($last['state']??null,['closed','reopened'],true)||!is_string($last['digest']??null)||!hash_equals($last['digest'],field_digest(array_diff_key($last,['digest'=>true]))))throw new RuntimeException('Retained ledger close history requires reconciliation.');
 return $last['state']==='closed'?$last:null;
}
function finledger_posting_guard(int $uid,array $r):void{
 foreach(finledger_scope($uid,$r)as$p){
  if(isset($p['ledger_opening'])&&$p['month']>$r['month'])throw new InvalidArgumentException('This period predates the retained ledger opening. Earlier journal changes would invalidate the migration basis.');
  if($p['month']>=$r['month']&&finledger_current_close($p)!==null)throw new InvalidArgumentException('This or a later ledger period is closed. Reopen closed periods in reverse order before changing journals.');
 }
}
function finledger_opening(int $uid,array $r,array $in):array{
 finledger_posting_guard($uid,$r);
 $chart=finbook_chart($uid,$r);
 if(($in['chart_version']??null)!==(string)$chart['version']||count($chart['accounts'])<2)throw new InvalidArgumentException('Review the exact current chart with at least two accounts.');
 if($r['month']>substr(cj_today(),0,7)||($in['opening_complete']??null)!=='1')throw new InvalidArgumentException('Review all account balances at the start of an actual reporting month.');
 foreach(finledger_scope($uid,$r)as$p){
  if(isset($p['ledger_opening']))throw new InvalidArgumentException('This organisation/currency already has a retained ledger opening. Do not replace it; review a corrective journal.');
  if($p['month']<$r['month']&&array_filter($p['journals']??[],static fn($j)=>$j['state']!=='withdrawn'))throw new InvalidArgumentException('Earlier journal records exist. Select an opening no later than the earliest active journal period.');
 }
 $mode=field_choice($in['ledger_opening_mode']??null,['balances'=>'Reviewed nonzero balances','zero'=>'Explicitly reviewed all-zero opening'],'opening mode');
 $raw=$in['ledger_opening_lines']??null;
 if(!is_array($raw)||!array_is_list($raw)||count($raw)!==count($chart['accounts']))throw new InvalidArgumentException('Review each exact chart account.');
 $seen=[];$nonzero=[];
 foreach($raw as$row){
  if(!is_array($row)||array_diff_key($row,['code'=>true,'debit'=>true,'credit'=>true]))throw new InvalidArgumentException('Invalid opening line.');
  $code=finbook_code($row['code']??null);$key='a:'.$code;
  if(!isset($chart['accounts'][$key])||isset($seen[$key]))throw new InvalidArgumentException('Review each exact chart code once.');
  $seen[$key]=true;$d=$row['debit']??'';$c=$row['credit']??'';
  $dr=$d===''?0:finplan_amount($d,'opening debit');$cr=$c===''?0:finplan_amount($c,'opening credit');
  if($dr>0||$cr>0)$nonzero[]=['code'=>$code,'debit'=>finplan_decimal($dr),'credit'=>finplan_decimal($cr)];
 }
 if(count($seen)!==count($chart['accounts'])||($mode==='zero'&&$nonzero)||($mode==='balances'&&!$nonzero))throw new InvalidArgumentException('Choose the correct explicit opening mode and review every account.');
 $lines=$mode==='zero'?[]:finbook_lines($chart,$nonzero,100);
 $definitions=[];$reviews=[];
 foreach($chart['accounts']as$key=>$account){
  finbook_source_current($uid,$r,$account['source']);$definitions[$key]=$account['definition_digest'];
  $reviews[$key]=['definition_digest'=>$account['definition_digest'],'source'=>$account['source'],'chart_revision'=>$account['chart_revision'],'review_digest'=>$account['digest']];
 }
 $fields=['month'=>$r['month'],'date'=>$r['month'].'-01','mode'=>$mode,'lines'=>$lines,'definitions'=>$definitions,'account_reviews'=>$reviews,'chart_revision'=>$chart['version'],'source'=>finplan_source($uid,$r,$in['ledger_opening_source']??null),'basis'=>reader_text($in['ledger_opening_basis']??'','Opening balance coverage and original evidence',500,true),'at'=>time()];
 $r['ledger_opening']=$fields+['digest'=>field_digest($fields)];return finplan_store($uid,$r);
}
function finledger_opening_validate(array $chart,array $o,string $month):void{
 if(($o['month']??null)!==$month||($o['date']??null)!==$month.'-01'||!is_string($o['digest']??null)||!hash_equals($o['digest'],field_digest(array_diff_key($o,['digest'=>true]))))throw new RuntimeException('Opening balance receipt requires reconciliation.');
 if($o['mode']==='zero'){if($o['lines']!==[])throw new RuntimeException('Opening mode requires reconciliation.');}elseif($o['mode']==='balances')finbook_totals($o['lines']);else throw new RuntimeException('Unknown opening mode.');
 foreach($o['definitions']as$key=>$digest){$account=$chart['accounts'][$key]??null;$review=$o['account_reviews'][$key]??null;if(!$account||!$review||!hash_equals($digest,$account['definition_digest'])||!hash_equals($digest,$review['definition_digest']))throw new RuntimeException('Opening mapping requires reconciliation.');}
 foreach($o['lines']as$l){$a=$chart['accounts']['a:'.$l['code']]??null;if(!$a||!isset($o['definitions']['a:'.$l['code']])||!hash_equals($l['account_digest'],$a['definition_digest'])||$l['type']!==$a['type']||$l['name']!==$a['name'])throw new RuntimeException('Opening account definition requires reconciliation.');}
}
function finledger_period_digest(array $p,?string $previous):string{
 $journals=$p['journals']??[];ksort($journals,SORT_STRING);
 $fields=[$p['entity'],$p['currency'],$p['month'],$p['ledger_opening']['digest']??null,$previous,$journals];
 // Preserve existing closure digests when no allocation layer exists.
 if(!empty($p['open_items'])||!empty($p['open_allocations'])){$items=$p['open_items']??[];$alloc=$p['open_allocations']??[];ksort($items,SORT_STRING);ksort($alloc,SORT_STRING);$fields[]=['open_items'=>$items,'open_allocations'=>$alloc];}
 if(isset($p['open_control_review']))$fields[]=['open_control_review'=>$p['open_control_review']];
 return field_digest($fields);
}
/** Revalidate the immutable original, exact opposite lines and historical
 * receipt. A newer reclose is disclosed, not substituted into old evidence. */
function finledger_reversal_warning(array $periods,array $p,array $j):?string{
 $link=$j['reversal_source']??null;
 if($link===null)return null;
 if(!is_array($link)||$j['state']!=='posted'||$j['kind']!=='reversal'||!is_string($j['reversal_of']??null)||!is_string($link['month']??null)||$link['month']>=$p['month'])throw new RuntimeException('Cross-period reversal scope requires reconciliation.');
 $source=$periods[$link['month']]??null;
 if(!$source||$source['id']!==$link['period']||$source['entity']!==$p['entity']||$source['currency']!==$p['currency'])throw new RuntimeException('Cross-period original scope requires reconciliation.');
 $original=$source['journals'][$j['reversal_of']]??null;
 if(!$original||$original['state']!=='posted'||$original['reversal_of']!==null||$original['reference']!==$link['reference']||!hash_equals($original['digest'],$link['journal_digest'])||$j['date']<$original['date'])throw new RuntimeException('Cross-period original journal requires reconciliation.');
 $opposite=array_map(static fn($line)=>array_replace($line,['debit'=>$line['credit'],'credit'=>$line['debit']]),$original['lines']);
 if($j['lines']!==$opposite)throw new RuntimeException('Cross-period reversal amounts require reconciliation.');
 $matched=false;
 foreach($source['ledger_closures']??[]as$receipt)if($receipt['state']==='closed'&&hash_equals($receipt['digest'],$link['close_digest'])&&hash_equals($receipt['digest'],field_digest(array_diff_key($receipt,['digest'=>true]))))$matched=true;
 if(!$matched)throw new RuntimeException('Original cross-period closure receipt requires reconciliation.');
 $current=finledger_current_close($source);
 return !$current||!hash_equals($current['digest'],$link['close_digest'])?'Original reversal closure has since been reopened or superseded; review the retained original receipt':null;
}
function finledger_build(int $uid,array $r,array $chart,?array $periods=null):array{
 $periods=$periods??finledger_scope($uid,$r);ksort($periods,SORT_STRING);finbook_reversal_index($periods,$r);
 $anchor=null;foreach($periods as$p)if($p['entity']===$r['entity']&&$p['currency']===$r['currency']&&isset($p['ledger_opening'])){
  if($anchor!==null)throw new RuntimeException('Multiple retained openings require reconciliation.');
  $anchor=$p;
 }
 $result=['ready'=>false,'reason'=>'No reviewed ledger opening covers this period','opening_month'=>$anchor['month']??null,'opening_digest'=>$anchor['ledger_opening']['digest']??null,'previous_close'=>null,'accounts'=>[],'periods'=>[],'warnings'=>[],'closed'=>finledger_current_close($r),'chart_revision'=>$chart['version']];
 if(!$anchor||$anchor['month']>$r['month'])return $result;
 foreach($periods as$p)if($p['entity']===$r['entity']&&$p['currency']===$r['currency']&&$p['month']<$anchor['month']&&array_filter($p['journals']??[],static fn($j)=>$j['state']!=='withdrawn'))throw new RuntimeException('Earlier journal records precede the reviewed opening.');
 $o=$anchor['ledger_opening'];finledger_opening_validate($chart,$o,$anchor['month']);
 if(finplan_source_status($uid,$anchor,$o)!=='review current')$result['warnings'][]='Original opening source review changed or unavailable';
 foreach($o['account_reviews']as$key=>$review)if(finplan_source_status($uid,$anchor,$review)!=='review current')$result['warnings'][]='Original opening account review changed: '.$chart['accounts'][$key]['code'];
 $accounts=[];foreach($chart['accounts']as$key=>$a)$accounts[$key]=['code'=>$a['code'],'name'=>$a['name'],'type'=>$a['type'],'initial'=>0,'prior_net'=>0,'period_debit'=>0,'period_credit'=>0,'closing'=>0];
 foreach($o['lines']as$l)$accounts['a:'.$l['code']]['initial']=$l['debit']-$l['credit'];
 $previous=null;$month=$anchor['month'];
 // Bound traversal to the private period capacity. A missing month is not zero.
 for($step=0;$month<=$r['month']&&$step<120;$step++,$month=finplan_shift_month($month,1)){
  $p=$periods[$month]??null;
  if(!$p||$p['entity']!==$r['entity']||$p['currency']!==$r['currency']){$result['reason']='Missing ledger period: '.$month;return $result;}
  $close=finledger_current_close($p);
  if($month<$r['month']&&!$close){$result['reason']='Earlier ledger period is not closed: '.$month;return $result;}
  if($close&&($close['previous_close']!==$previous||!hash_equals($close['period_digest'],finledger_period_digest($p,$previous))))throw new RuntimeException('Closed ledger chain or retained journal history requires reconciliation.');
  if($close&&finplan_source_status($uid,$p,$close)!=='review current')$result['warnings'][]=$month.' · Original closing review changed or unavailable';
  $trial=finbook_trial($uid,$p,$chart);
  foreach($p['journals']??[]as$j)if(isset($j['reversal_source'])){$warning=finledger_reversal_warning($periods,$p,$j);if($warning!==null)$result['warnings'][]=$month.' · '.$j['id'].' · '.$warning;}
  foreach($trial['warnings']as$id=>$warning)$result['warnings'][]=$month.' · '.$id.' · '.$warning;
  foreach($trial['accounts']as$key=>$a){
   if($month===$r['month']){$accounts[$key]['period_debit']=$a['debit'];$accounts[$key]['period_credit']=$a['credit'];}
   else $accounts[$key]['prior_net']+=$a['net'];
  }
  $result['periods'][]=['month'=>$month,'id'=>$p['id'],'posted'=>$trial['posted'],'close_digest'=>$close['digest']??null];
  if($month===$r['month']){
   $result['previous_close']=$previous;
   foreach($accounts as&$a){$a['opening']=$a['initial']+$a['prior_net'];$a['closing']=$a['opening']+$a['period_debit']-$a['period_credit'];}unset($a);
   if(array_sum(array_column($accounts,'opening'))!==0||array_sum(array_column($accounts,'closing'))!==0)throw new RuntimeException('Cumulative ledger is not balanced.');
   $result['accounts']=$accounts;$result['ready']=true;$result['reason']=$close?'Closed local ledger':'Open local ledger; posted movements to date';
   return $result;
  }
  $previous=$close['digest'];
 }
 $result['reason']='Ledger interval exceeds retained scope';return $result;
}
function finledger_close(int $uid,array $r,array $in):array{
 if($r['month']>=substr(cj_today(),0,7))throw new InvalidArgumentException('Close only completed reporting months.');
 finledger_posting_guard($uid,$r);
 if(($in['close_review']??null)!=='1')throw new InvalidArgumentException('Confirm completeness, classifications, source reconciliation and all period movements.');
 $chart=finbook_chart($uid,$r);
 if(($in['chart_version']??null)!==(string)$chart['version'])throw new InvalidArgumentException('Reload the current chart.');
 $ledger=finledger_build($uid,$r,$chart);$trial=finbook_trial($uid,$r,$chart);
 if(!$ledger['ready']||$trial['drafts']!==0)throw new InvalidArgumentException('Require a contiguous ledger from reviewed opening and no unresolved journal drafts.');
 $warnings=$ledger['warnings'];$warningBasis='';
 if(!empty($r['open_items'])||!empty($r['open_allocations'])){
  $open=finar_report($uid,$r);foreach($open['items']as$item)if($item['warnings'])throw new InvalidArgumentException('Resolve flagged open-item evidence before closing a period containing new allocations.');
 }
 if($warnings){
  if(($in['close_warning_review']??null)!=='1')throw new InvalidArgumentException('Independently review every historical source warning before closing.');
  $warningBasis=reader_text($in['close_warning_basis']??'','Independent resolution of historical source warnings',500,true);
 }
 $snapshot=field_digest([$ledger['opening_digest'],$ledger['previous_close'],$ledger['accounts'],$warnings,$chart['version']]);
 if(!is_string($in['close_snapshot']??null)||!hash_equals($snapshot,$in['close_snapshot']))throw new InvalidArgumentException('The exact ledger snapshot changed. Review the current figures and warnings.');
 $history=$r['ledger_closures']??[];if(count($history)>=10)throw new RuntimeException('Period closure history capacity reached.');
 $source=finplan_source($uid,$r,$in['close_source']??null);
 $fields=['state'=>'closed','previous_close'=>$ledger['previous_close'],'period_digest'=>finledger_period_digest($r,$ledger['previous_close']),'opening_digest'=>$ledger['opening_digest'],'chart_revision'=>$chart['version'],'snapshot'=>$snapshot,'accounts'=>array_values($ledger['accounts']),'warnings'=>$warnings,'warning_basis'=>$warningBasis,'source'=>$source,'basis'=>reader_text($in['close_basis']??'','Period completeness and closing review evidence',500,true),'at'=>time()];
 $history[]=$fields+['digest'=>field_digest($fields)];$r['ledger_closures']=$history;return finplan_store($uid,$r);
}
function finledger_reopen(int $uid,array $r,array $in):array{
 $close=finledger_current_close($r);
 if(!$close||!is_string($in['close_digest']??null)||!hash_equals($close['digest'],$in['close_digest'])||($in['reopen_review']??null)!=='1')throw new InvalidArgumentException('Review the exact latest close receipt and explicitly confirm reopening.');
 foreach(finledger_scope($uid,$r)as$p)if($p['month']>$r['month']&&finledger_current_close($p)!==null)throw new InvalidArgumentException('Reopen later closed periods first, in reverse order.');
 $history=$r['ledger_closures'];if(count($history)>=10)throw new RuntimeException('Period closure history capacity reached.');
 $fields=['state'=>'reopened','prior_close'=>$close['digest'],'basis'=>reader_text($in['reopen_reason']??'','Reviewed reason for reopening',500,true),'at'=>time()];
 $history[]=$fields+['digest'=>field_digest($fields)];$r['ledger_closures']=$history;return finplan_store($uid,$r);
}
function finledger_snapshot(array $ledger):string{
 return field_digest([$ledger['opening_digest'],$ledger['previous_close'],$ledger['accounts'],$ledger['warnings'],$ledger['chart_revision']]);
}
