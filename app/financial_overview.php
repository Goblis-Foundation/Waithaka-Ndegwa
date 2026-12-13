<?php
declare(strict_types=1);

/** Read-only portfolio comparison and rolling budget scenarios. Never mix
 * currencies, sum legal entities, infer an opening balance or rewrite a period. */
function finplan_shift_month(string $month,int $offset):string{
 $date=DateTimeImmutable::createFromFormat('!Y-m',finplan_month($month),new DateTimeZone('UTC'));
 if(!$date)throw new InvalidArgumentException('Choose a valid month.');
 return finplan_month($date->modify(($offset>=0?'+':'').$offset.' months')->format('Y-m'));
}
function finplan_overview_choice(array $query):array{
 $entity=finplan_entity($query['entity']??'personal');$currency=cj_currency($query['currency']??'KES');
 $month=finplan_month($query['month']??substr(cj_today(),0,7));
 $horizon=field_choice($query['horizon']??'6',['3'=>'3 months','6'=>'6 months','12'=>'12 months'],'forecast horizon');
 $history=field_choice($query['history']??'6',['3'=>'3 months','6'=>'6 months','12'=>'12 months'],'history length');
 $in=field_choice($query['stress_in']??'80',['50'=>'50%','60'=>'60%','70'=>'70%','80'=>'80%','90'=>'90%','100'=>'100%'],'downside inflows');
 $out=field_choice($query['stress_out']??'110',['100'=>'100%','110'=>'110%','120'=>'120%','130'=>'130%','140'=>'140%','150'=>'150%'],'downside outflows');
 finplan_shift_month($month,1-(int)$history);finplan_shift_month($month,(int)$horizon-1);
 return ['entity'=>$entity,'currency'=>$currency,'month'=>$month,'horizon'=>(int)$horizon,'history'=>(int)$history,'stress_in'=>(int)$in,'stress_out'=>(int)$out];
}
function finplan_overview_index(array $periods):array{
 $index=[];foreach($periods as$p){
  $key=$p['entity'].'|'.$p['currency'].'|'.$p['month'];
  if(isset($index[$key]))throw new RuntimeException('Duplicate reporting scope requires reconciliation.');
  $index[$key]=$p;
 }return $index;
}
function finplan_overview_row(?array $p,string $month):array{
 if(!$p)return ['month'=>$month,'id'=>null,'revision'=>null,'archived'=>false,'budget_reviewed'=>false,'opening'=>null,'planned_in'=>null,'planned_out'=>null,'planned_net'=>null,'observed_in'=>null,'observed_out'=>null,'observed_net'=>null,'observed_count'=>null,'recorded_balance'=>null,'transfer_in'=>null,'transfer_out'=>null];
 $s=finplan_summary($p);$count=count(array_filter($p['entries'],static fn($e)=>$e['state']==='observed'));
 return ['month'=>$month,'id'=>$p['id'],'revision'=>$p['version'],'archived'=>(bool)$p['archived'],'budget_reviewed'=>(bool)$p['budget_reviewed'],'opening'=>$p['opening'],
  'planned_in'=>$p['budget_reviewed']?$s['planned_in']:null,'planned_out'=>$p['budget_reviewed']?$s['planned_out']:null,'planned_net'=>$p['budget_reviewed']?$s['planned_net']:null,
  'observed_in'=>$s['observed_in'],'observed_out'=>$s['observed_out'],'observed_net'=>$s['observed_net'],'observed_count'=>$count,'recorded_balance'=>$s['recorded_balance'],'transfer_in'=>$s['actual']['in']['transfer'],'transfer_out'=>$s['actual']['out']['transfer']];
}
function finplan_overview_status(array $row):string{
 if(!$row['id'])return 'No retained period';
 return ($row['archived']?'Archived; ':'').($row['budget_reviewed']?'Reviewed budget':'Budget not reviewed').' · '.$row['observed_count'].' recorded movements';
}
function finplan_scale_minor(int $amount,int $percent):int{
 if($amount<0||$percent<0||$percent>150)throw new InvalidArgumentException('Unsupported budget stress assumption.');
 return intdiv($amount*$percent+50,100);
}
function finplan_overview_build(array $periods,array $choice):array{
 $index=finplan_overview_index($periods);$scope=$choice['entity'].'|'.$choice['currency'].'|';$month=$choice['month'];$history=[];$portfolio=[];$forecast=[];
 foreach(array_diff_key(portfolio_entities(),['unassigned'=>true])as$entity=>$label){
  $row=finplan_overview_row($index[$entity.'|'.$choice['currency'].'|'.$month]??null,$month);$portfolio[]=$row+['entity'=>$entity,'label'=>$label];
 }
 for($i=1-$choice['history'];$i<=0;$i++){
  $m=finplan_shift_month($month,$i);$history[]=finplan_overview_row($index[$scope.$m]??null,$m);
 }
 // Start only from the selected month’s reviewed opening. The scenarios
 // use full-month budgets, not remaining-month actual cash. A missing or
 // archived budget breaks the chain; later openings are shown, not substituted.
 $anchor=$index[$scope.$month]??null;
 $baseOpening=$anchor&&!$anchor['archived']&&$anchor['budget_reviewed']?$anchor['opening']:null;
 $stressOpening=$baseOpening;$baseFirstShortfall=null;$stressFirstShortfall=null;$covered=0;$broken=$baseOpening===null;
 for($i=0;$i<$choice['horizon'];$i++){
  $m=finplan_shift_month($month,$i);$p=$index[$scope.$m]??null;$row=finplan_overview_row($p,$m);
  $available=$p&&!$p['archived']&&$p['budget_reviewed'];
  $baseIn=$available?$row['planned_in']:null;$baseOut=$available?$row['planned_out']:null;
  $stressIn=$available?finplan_scale_minor($baseIn,$choice['stress_in']):null;$stressOut=$available?finplan_scale_minor($baseOut,$choice['stress_out']):null;
  $start=$broken?null:$baseOpening;$stressStart=$broken?null:$stressOpening;
  $variance=$i>0&&$start!==null&&$available&&$row['opening']!==null?$row['opening']-$start:null;
  if(!$available||$start===null||$stressStart===null){
   $end=null;$stressEnd=null;$broken=true;
   $status=!$p?'Missing monthly budget':($p['archived']?'Archived period: forecast stopped':(!$p['budget_reviewed']?'Unreviewed monthly budget':($i===0?'Reviewed starting balance required':'Earlier gap: forecast not continued')));
  }else{
   $end=$start+$baseIn-$baseOut;$stressEnd=$stressStart+$stressIn-$stressOut;$covered++;
   if(($start<0||$end<0)&&$baseFirstShortfall===null)$baseFirstShortfall=$m;
   if(($stressStart<0||$stressEnd<0)&&$stressFirstShortfall===null)$stressFirstShortfall=$m;
   $status=$variance!==null&&$variance!==0?'Later reviewed opening differs from scenario — review scope':'Full-month budget scenario';
   $baseOpening=$end;$stressOpening=$stressEnd;
  }
  $forecast[]=['month'=>$m,'id'=>$row['id'],'revision'=>$row['revision'],'reviewed_opening'=>$available?$row['opening']:null,'opening_difference'=>$variance,
    'base_opening'=>$start,'base_in'=>$baseIn,'base_out'=>$baseOut,'base_closing'=>$end,'stress_opening'=>$stressStart,'stress_in'=>$stressIn,'stress_out'=>$stressOut,'stress_closing'=>$stressEnd,'status'=>$status];
 }
 return ['choice'=>$choice,'portfolio'=>$portfolio,'history'=>$history,'forecast'=>$forecast,'covered'=>$covered,'base_shortfall'=>$baseFirstShortfall,'stress_shortfall'=>$stressFirstShortfall,'as_of'=>gmdate('Y-m-d\TH:i:s\Z')];
}
function finplan_overview_export(array $overview,string $type):array{
 $c=$overview['choice'];$common=['schema','entity','currency','selected_month','calculated_at_utc'];$headers=[];$rows=[];
 if($type==='portfolio'||$type==='history'){
  $headers=['month','period_id','period_revision','coverage','opening_reviewed','planned_in','planned_out','planned_net','observed_in','observed_out','observed_net','observed_count','observed_transfer_in','observed_transfer_out','opening_plus_observations'];
  foreach($overview[$type]as$p)$rows[]=array_merge(['wa-finance-overview-v1',$p['entity']??$c['entity'],$c['currency'],$c['month'],$overview['as_of']],[$p['month'],$p['id'],$p['revision']===null?null:(string)$p['revision'],finplan_overview_status($p),$p['opening'],$p['planned_in'],$p['planned_out'],$p['planned_net'],$p['observed_in'],$p['observed_out'],$p['observed_net'],$p['observed_count']===null?null:(string)$p['observed_count'],$p['transfer_in'],$p['transfer_out'],$p['recorded_balance']]);
 }elseif($type==='forecast'){
  $headers=['month','period_id','period_revision','coverage','stress_in_percent','stress_out_percent','separate_reviewed_opening','reviewed_opening_minus_base_scenario','base_opening','base_in','base_out','base_closing','stress_opening','stress_in','stress_out','stress_closing','qualification'];
  foreach($overview['forecast']as$p)$rows[]=array_merge(['wa-finance-overview-v1',$c['entity'],$c['currency'],$c['month'],$overview['as_of']],[$p['month'],$p['id'],$p['revision']===null?null:(string)$p['revision'],$p['status'],(string)$c['stress_in'],(string)$c['stress_out'],$p['reviewed_opening'],$p['opening_difference'],$p['base_opening'],$p['base_in'],$p['base_out'],$p['base_closing'],$p['stress_opening'],$p['stress_in'],$p['stress_out'],$p['stress_closing'],'Full-month reviewed budget scenario, not forecast of confirmed cash or bank balance']);
 }else throw new InvalidArgumentException('Choose a valid overview extract.');
 return ['headers'=>array_merge($common,$headers),'rows'=>$rows];
}
function finplan_overview_download(array $overview,mixed $type,mixed $snapshot):void{
 if(!is_string($type)||!is_string($snapshot)||!hash_equals(finplan_overview_digest($overview),$snapshot))throw new InvalidArgumentException('The underlying periods changed. Reload the overview before exporting.');
 $data=finplan_overview_export($overview,$type);$body=finplan_export_csv($data['headers'],$data['rows']);$c=$overview['choice'];
 $name='wa-finance-overview-'.$c['entity'].'-'.$c['currency'].'-'.$c['month'].'-'.$type.'.csv';
 if(!preg_match('/^[A-Za-z0-9_-]+\.csv$/D',$name))throw new RuntimeException('Invalid overview filename.');
 header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$name.'"');header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($body));
 if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo $body;
}
function finplan_overview_digest(array $overview):string{
 unset($overview['as_of']);return field_digest($overview);
}
