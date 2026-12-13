<?php
declare(strict_types=1);

/** Explicit monthly review of AR/AP control-account scope. Selection never
 * changes the permanent chart definition, journals or open-item amounts. */
function fincontrol_kind(array $a):?string{
 return match($a['type']??null){'asset'=>'receivable','liability'=>'payable',default=>null};
}
function fincontrol_selection(array $r,array $chart):?array{
 $selection=$r['open_control_review']??null;if($selection===null)return null;
 if(!is_array($selection)||!is_string($selection['digest']??null)||!hash_equals($selection['digest'],field_digest(array_diff_key($selection,['digest'=>true]))))throw new RuntimeException('Retained control-account scope requires reconciliation.');
 foreach($selection['accounts']as$key=>$review){
  $account=$chart['accounts'][$key]??null;
  if(!$account||fincontrol_kind($account)!==$review['kind']||!hash_equals($account['definition_digest'],$review['definition_digest']))throw new RuntimeException('Control-account definition requires reconciliation.');
 }
 return $selection;
}
function fincontrol_save(int $uid,array $r,array $in):array{
 if($r['month']>substr(cj_today(),0,7)||($in['control_review']??null)!=='1')throw new InvalidArgumentException('Review the complete receivable/payable control-account scope for an actual reporting period.');
 $chart=finbook_chart($uid,$r);$prior=fincontrol_selection($r,$chart);
 if(($in['chart_version']??null)!==(string)$chart['version'])throw new InvalidArgumentException('Reload the exact current chart.');
 if(($in['control_digest']??'')!==($prior['digest']??''))throw new InvalidArgumentException('Review the exact existing control-account selection.');
 $mode=field_choice($in['control_mode']??null,['accounts'=>'Reviewed control accounts','none'=>'Explicitly no AR/AP control accounts'],'control scope');
 $codes=$in['control_codes']??[];
 if(!is_array($codes)||!array_is_list($codes)||count($codes)>100||($mode==='accounts'&&!$codes)||($mode==='none'&&$codes))throw new InvalidArgumentException('Select the exact account scope or explicitly confirm there are none.');
 $accounts=[];
 foreach($codes as$code){
  $key='a:'.finbook_code($code);$account=$chart['accounts'][$key]??null;
  if(!$account||isset($accounts[$key])||!fincontrol_kind($account))throw new InvalidArgumentException('Choose distinct reviewed asset or liability control accounts.');
  finbook_source_current($uid,$r,$account['source']);
  $accounts[$key]=['kind'=>fincontrol_kind($account),'definition_digest'=>$account['definition_digest'],'account_review_digest'=>$account['digest'],'source'=>$account['source']];
 }
 ksort($accounts,SORT_STRING);
 $fields=['mode'=>$mode,'accounts'=>$accounts,'chart_revision'=>$chart['version'],'source'=>finplan_source($uid,$r,$in['control_source']??null),'basis'=>reader_text($in['control_basis']??'','Control-account scope and classification review',500,true)];
 if($prior&&array_intersect_key($prior,$fields)===$fields)return $r;
 $history=$prior['history']??[];
 if($prior){
  if(count($history)>=5)throw new RuntimeException('Control-account review history capacity reached.');
  $history[]=['prior'=>array_diff_key($prior,['history'=>true]),'reason'=>reader_text($in['control_reason']??'','Control-scope revision reason',500,true),'at'=>time()];
 }
 $record=$fields+['history'=>$history,'at'=>time()];
 $r['open_control_review']=$record+['digest'=>field_digest($record)];return finplan_store($uid,$r);
}
/** All values refer to one entity, currency and as-of day. The bridge
 * exposes both sides of each unexplained difference, including opening
 * amounts not represented in the subledger and unallocated reversals. */
function fincontrol_report(int $uid,array $r,?array $open=null,?array $index=null,?array $ledger=null,?array $chart=null):array{
 $chart=$chart??finbook_chart($uid,$r);$index=$index??finar_index($uid,$r);$open=$open??finar_report($uid,$r,$index);$ledger=$ledger??finledger_build($uid,$r,$chart);
 $selection=fincontrol_selection($r,$chart);$selected=$selection['accounts']??[];$accounts=[];$scopeWarnings=[];
 if(!$selection)$scopeWarnings[]='No explicit control-account scope review retained';
 else{
  if($selection['chart_revision']!==$chart['version'])$scopeWarnings[]='Chart changed since control-account scope review';
  if(finplan_source_status($uid,$r,$selection)!=='review current')$scopeWarnings[]='Control-account scope evidence changed or unavailable';
 }
 foreach($selected as$key=>$review){
  $account=$chart['accounts'][$key];
  if(!hash_equals($review['account_review_digest'],$account['digest'])||finplan_source_status($uid,$r,$review)!=='review current')$scopeWarnings[]='Account review changed: '.$account['code'];
 }
 $codes=array_fill_keys(array_keys($selected),true);
 foreach($open['items']as$item)$codes['a:'.$item['code']]=true;
 ksort($codes,SORT_STRING);
 foreach($codes as$key=>$_){
  $account=$chart['accounts'][$key]??null;if(!$account||!fincontrol_kind($account))throw new RuntimeException('Open-item account classification requires reconciliation.');
  $kind=fincontrol_kind($account);$sign=$kind==='receivable'?1:-1;
  $a=$ledger['ready']?($ledger['accounts'][$key]??null):null;
  $accounts[$key]=['code'=>$account['code'],'name'=>$account['name'],'kind'=>$kind,'selected'=>isset($selected[$key]),'initial'=>$a?$sign*$a['initial']:null,'ledger_balance'=>$a?$sign*$a['closing']:null,'recognized'=>0,'allocated'=>0,'outstanding'=>0,'flagged'=>0,'flagged_items'=>0,'unallocated_increase'=>0,'unallocated_decrease'=>0,'unallocated_lines'=>[],'difference'=>null,'bridge_residual'=>null];
  if(!isset($selected[$key]))$scopeWarnings[]='Retained open items use an account outside reviewed scope: '.$account['code'];
 }
 foreach($open['items']as$item){
  $key='a:'.$item['code'];$a=&$accounts[$key];
  $a['recognized']+=$item['amount'];$a['allocated']+=$item['allocated'];$a['outstanding']+=$item['outstanding'];
  if($item['warnings']){$a['flagged']+=$item['outstanding'];$a['flagged_items']++;}
  unset($a);
 }
 foreach($index['journals']as$id=>$entry){
  $j=$entry['record'];if($j['state']!=='posted'||$j['date']>$open['asof'])continue;
  foreach($j['lines']as$line){
   $key='a:'.$line['code'];if(!isset($accounts[$key])||isset($index['reserved'][finar_line_key($id,$line['code'])]))continue;
   $a=&$accounts[$key];$increase=finar_side($line,$a['kind']);$decrease=finar_side($line,$a['kind'],true);
   if($increase<=0&&$decrease<=0)throw new RuntimeException('Control-account movement requires reconciliation.');
   $a['unallocated_increase']+=$increase;$a['unallocated_decrease']+=$decrease;
   $a['unallocated_lines'][]=['period'=>$entry['period'],'journal'=>$id,'reference'=>$j['reference'],'date'=>$j['date'],'increase'=>$increase,'decrease'=>$decrease,'reversal'=>$j['reversal_of']!==null];
   unset($a);
  }
 }
 $exceptionCount=0;$unallocatedCount=0;
 foreach($accounts as&$a){
  usort($a['unallocated_lines'],static fn($x,$y)=>[$x['date'],$x['journal']]<=>[$y['date'],$y['journal']]);
  if($a['ledger_balance']!==null){
   $a['difference']=$a['ledger_balance']-$a['outstanding'];
   $a['bridge_residual']=$a['difference']-($a['initial']+$a['unallocated_increase']-$a['unallocated_decrease']);
  }
  $unallocatedCount+=count($a['unallocated_lines']);
  $a['status']=!$ledger['ready']?'Ledger coverage incomplete':(!$a['selected']?'Outside reviewed scope':(($a['difference']!==0||$a['flagged_items']||$a['unallocated_lines']||$a['bridge_residual']!==0)?'Reconciliation required':'Amounts agree; local evidence only'));
  if($a['status']!=='Amounts agree; local evidence only')$exceptionCount++;
 }unset($a);
 $scopeWarnings=array_values(array_unique($scopeWarnings));
 return ['asof'=>$open['asof'],'selection_digest'=>$selection['digest']??null,'chart_revision'=>$chart['version'],'ledger_ready'=>$ledger['ready'],'ledger_reason'=>$ledger['reason'],'ledger_digest'=>$ledger['ready']?finledger_snapshot($ledger):null,'ledger_warnings'=>$ledger['warnings'],'open_digest'=>field_digest($open),'scope_warnings'=>$scopeWarnings,'accounts'=>$accounts,'exception_count'=>$exceptionCount,'unallocated_count'=>$unallocatedCount,'status'=>!$ledger['ready']?'Ledger coverage incomplete':(($scopeWarnings||$ledger['warnings']||$exceptionCount)?'Review required':($accounts?'Reviewed control-account amounts agree — local evidence only':'No control accounts in explicitly reviewed scope'))];
}
