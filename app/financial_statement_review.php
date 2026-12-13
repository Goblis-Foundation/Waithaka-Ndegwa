<?php
declare(strict_types=1);

/** Read-only management review, never a statutory statement or year-end close.
 * All amounts are integers in the existing scoped ledger's minor units.
 * Income, liabilities and equity use normal credit-positive presentation;
 * assets and expenses use debit-positive presentation. */
function finstmt_report(int $uid,array $r,?array $chart=null,?array $periods=null,?array $ledger=null,?array $trial=null):array{
 $chart=$chart??finbook_chart($uid,$r);
 $ledger=$ledger??finledger_build($uid,$r,$chart,$periods);
 $trial=$trial??finbook_trial($uid,$r,$chart);
 $result=['entity'=>$r['entity'],'currency'=>$r['currency'],'month'=>$r['month'],'period'=>$r['id'],'revision'=>$r['version'],'asof'=>finar_asof($r),'chart_revision'=>$chart['version'],'opening_month'=>$ledger['opening_month'],'opening_digest'=>$ledger['opening_digest'],'coverage'=>$ledger['periods'],'ready'=>false,'reason'=>$ledger['reason'],'closed'=>$ledger['closed']['digest']??null,'archived'=>$r['archived'],'posted'=>$trial['posted'],'drafts'=>$trial['drafts'],'warnings'=>$ledger['warnings'],'accounts'=>[],'totals'=>[],'profit'=>null,'bridge'=>null];
 if($r['month']>substr(cj_today(),0,7)){$result['reason']='Future month; actual statement review unavailable';return $result;}
 if(!$ledger['ready'])return $result;
 $totals=[];foreach(finbook_types()as$type=>$label)$totals[$type]=['opening'=>0,'movement'=>0,'closing'=>0];
 foreach($ledger['accounts']as$key=>$a){
  $type=$a['type'];if(!isset($totals[$type]))throw new RuntimeException('Unknown statement account classification.');
  $sign=in_array($type,['liability','equity','income'],true)?-1:1;
  $movement=$a['period_debit']-$a['period_credit'];
  if($a['opening']+$movement!==$a['closing'])throw new RuntimeException('Statement account movement requires reconciliation.');
  $row=['code'=>$a['code'],'name'=>$a['name'],'type'=>$type,'opening'=>$sign*$a['opening'],'movement'=>$sign*$movement,'closing'=>$sign*$a['closing']];
  foreach(['opening','movement','closing']as$field)$totals[$type][$field]+=$row[$field];
  $result['accounts'][$key]=$row;
 }
 $bridge=[];
 foreach(['opening','closing']as$field){
  $assets=$totals['asset'][$field];$liabilities=$totals['liability'][$field];$equity=$totals['equity'][$field];
  $nominal=$totals['income'][$field]-$totals['expense'][$field];
  $difference=$assets-$liabilities-$equity-$nominal;
  if($difference!==0)throw new RuntimeException('Statement position bridge does not reconcile to ledger.');
  $bridge[$field]=['assets'=>$assets,'liabilities'=>$liabilities,'equity'=>$equity,'nominal_net'=>$nominal,'difference'=>$difference];
 }
 $income=$totals['income']['movement'];$expenses=$totals['expense']['movement'];$net=$income-$expenses;
 if($bridge['closing']['nominal_net']-$bridge['opening']['nominal_net']!==$net)throw new RuntimeException('Statement nominal movements require reconciliation.');
 $result['totals']=$totals;$result['bridge']=$bridge;$result['profit']=['income'=>$income,'expenses'=>$expenses,'net'=>$net];
 $result['ready']=true;return $result;
}
function finstmt_export(array $report):array{
 if(!$report['ready'])throw new InvalidArgumentException('Statement coverage is incomplete.');
 $headers=['schema','entity','currency','reporting_month','as_of','period_id','period_revision','chart_revision','reviewed_opening_month','opening_digest','selected_close_digest','ledger_state','row_kind','classification','account_code','label','opening_normal_balance','period_normal_movement','closing_normal_balance','qualification'];
 $common=['wa-statement-review-v1',$report['entity'],$report['currency'],$report['month'],$report['asof'],$report['period'],(string)$report['revision'],(string)$report['chart_revision'],$report['opening_month'],$report['opening_digest'],$report['closed'],$report['closed']?'closed local ledger':'open local ledger'];
 $rows=[];
 foreach($report['accounts']as$a)$rows[]=array_merge($common,['account',$a['type'],$a['code'],$a['name'],$a['opening'],$a['movement'],$a['closing'],'Normal-balance presentation; local posted ledger only']);
 foreach($report['totals']as$type=>$a)$rows[]=array_merge($common,['classification subtotal',$type,null,finbook_types()[$type],$a['opening'],$a['movement'],$a['closing'],'Subtotal; do not add to account rows']);
 $rows[]=array_merge($common,['monthly result','income less expense',null,'Monthly net income / expense movement',null,$report['profit']['net'],null,'Posted movements only; no year-end or restatement treatment inferred']);
 foreach(['assets','liabilities','equity','nominal_net','difference']as$key)$rows[]=array_merge($common,['position bridge',$key,null,str_replace('_',' ',$key),$report['bridge']['opening'][$key],null,$report['bridge']['closing'][$key],'Nominal balances are not classified as retained earnings; not a statutory statement']);
 $rows[]=array_merge($common,['coverage',null,null,'Unposted drafts: '.$report['drafts'],null,null,null,'Drafts excluded; neither completeness nor bank balance certified']);
 foreach($report['warnings']as$w)$rows[]=array_merge($common,['evidence warning',null,null,$w,null,null,null,'Original evidence review requires reconciliation']);
 return ['headers'=>$headers,'rows'=>$rows];
}
