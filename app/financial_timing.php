<?php
declare(strict_types=1);
require_once __DIR__.'/followups.php';

/** Private 13-week dated cash scenario. Reviewed assumptions only; no ledger,
 * actual cash, provider, obligation, invoice or communication mutation. */
function finplan_timing_end(string $date):string{
 return (new DateTimeImmutable(comm_date($date),new DateTimeZone('Africa/Nairobi')))->modify('+90 days')->format('Y-m-d');
}
function finplan_timing_anchor(int $uid,array $r,array $in):array{
 $date=comm_date($in['timing_start']??null);
 if(substr($date,0,7)!==$r['month']||$date>cj_today())throw new InvalidArgumentException('Use an actual reviewed start date in this reporting month.');
 if(($in['timing_review']??null)!=='1')throw new InvalidArgumentException('Review the start-of-day available cash, scope and original evidence independently.');
 $fields=['start'=>$date,'end'=>finplan_timing_end($date),'opening'=>finplan_amount($in['timing_opening']??null,'start-of-day available cash',true),'source'=>finplan_source($uid,$r,$in['timing_source']??null),'basis'=>reader_text($in['timing_basis']??'','Exact balance scope, date and evidence',500,true)];
 $old=$r['timing']??null;
 if($old&&hash_equals($old['anchor_digest'],field_digest($fields)))return $r;
 $history=$old['history']??[];
 if($old){
  if(($in['timing_replace']??null)!=='1'||!is_string($in['timing_digest']??null)||!hash_equals($old['digest'],$in['timing_digest']))throw new InvalidArgumentException('Review the exact previous scenario and explicitly confirm replacement. All its events are retained historically, not carried forward.');
  if(count($history)>=4)throw new RuntimeException('Scenario history capacity reached; preserve prior reviewed scenarios.');
  $history[]=['prior'=>array_diff_key($old,['history'=>true]),'reason'=>reader_text($in['timing_reason']??'','Scenario replacement reason',500,true),'at'=>time()];
 }
 $plan=$fields+['anchor_digest'=>field_digest($fields),'items'=>[],'history'=>$history,'at'=>time()];
 return finplan_timing_store($uid,$r,$plan);
}
function finplan_timing_store(int $uid,array $r,array $plan):array{
 $plan['digest']=field_digest(array_diff_key($plan,['history'=>true,'digest'=>true]));
 $r['timing']=$plan;return finplan_store($uid,$r);
}
function finplan_timing_invoice(int $uid,array $r,string $id):array{
 $j=cj_owned($uid,'job',$id);
 if($j['entity']!==$r['entity']||$j['currency']!==$r['currency']||!empty($j['completed'])||empty($j['invoice']))throw new InvalidArgumentException('Choose a current official invoice in the exact organisation and currency.');
 cj_accepted($j);$doc=$j['invoice'];$balance=cj_financials($j)['balance'];
 if($balance<=0||!empty($doc['hold'])||!cj_current_bank($uid,$j,$doc))throw new InvalidArgumentException('The invoice has no positive outstanding balance or receiving instructions require review.');
 return ['id'=>$id,'revision'=>$j['version'],'reference'=>$doc['external_reference'],'due'=>$doc['due_date'],'balance'=>$balance,'title'=>$j['title']];
}
function finplan_timing_commitment(int $uid,array $r,string $id):array{
 $c=followup_owned($uid,$id);
 if(portfolio_record_context($c)!==$r['entity']||$c['state']!=='open'||empty($c['due']))throw new InvalidArgumentException('Choose an open dated commitment in this exact organisation.');
 return ['id'=>$id,'revision'=>$c['version'],'due'=>$c['due'],'title'=>$c['title']];
}
function finplan_timing_item(int $uid,array $r,array $in):array{
 $plan=$r['timing']??null;if(!$plan)throw new InvalidArgumentException('Retain a reviewed scenario opening first.');
 if(!is_string($in['timing_digest']??null)||!hash_equals($plan['digest'],$in['timing_digest']))throw new InvalidArgumentException('Review the exact current scenario.');
 $date=comm_date($in['event_date']??null);
 if($date<$plan['start']||$date>$plan['end'])throw new InvalidArgumentException('Choose an expected cash date inside the 13-week scenario.');
 if(($in['event_review']??null)!=='1')throw new InvalidArgumentException('Confirm the expected cash amount and timing, and that it is not already reflected in the opening or another event.');
 $kind=field_choice($in['event_kind']??null,['document'=>'Reviewed document / commitment','invoice'=>'Official invoice receivable'],'dated assumption source');
 $amount=finplan_amount($in['event_amount']??null,'expected cash movement',false,false);
 $basis=reader_text($in['event_basis']??'','Expected timing, amount and coverage evidence',500,true);
 if($kind==='invoice'){
  $invoice=finplan_timing_invoice($uid,$r,field_nonce($in['event_invoice']??null));
  if((string)$invoice['revision']!==($in['event_invoice_version']??null)||$amount>$invoice['balance'])throw new InvalidArgumentException('Review the exact current invoice balance and version.');
  $fields=['kind'=>$kind,'date'=>$date,'direction'=>'in','amount'=>$amount,'reference'=>$invoice['reference'],'title'=>$invoice['title'],'invoice'=>$invoice,'basis'=>$basis,'identity'=>field_digest(['invoice',$invoice['id']])];
 }else{
  $ref=reader_text($in['event_reference']??'','Unique assumption or obligation reference',160,true);
  if(preg_match('/[\r\n\t]/u',$ref))throw new InvalidArgumentException('Use a single-line reference.');
  $source=finplan_source($uid,$r,$in['event_source']??null);$direction=field_choice($in['event_direction']??null,['in'=>'Expected inflow','out'=>'Expected outflow'],'cash direction');
  $commitment=null;if(($in['event_commitment']??'')!==''){
   $commitment=finplan_timing_commitment($uid,$r,field_nonce($in['event_commitment']));
   if((string)$commitment['revision']!==($in['event_commitment_version']??null))throw new InvalidArgumentException('Review the exact commitment revision.');
  }
  $fields=['kind'=>$kind,'date'=>$date,'direction'=>$direction,'amount'=>$amount,'reference'=>$ref,'title'=>reader_text($in['event_title']??'','Expected cash movement',240,true),'source'=>$source,'commitment'=>$commitment,'basis'=>$basis,'identity'=>field_digest($commitment?['commitment',$commitment['id']]:['document-reference',finplan_ref($ref)])];
 }
 $id=substr(hash('sha256','finance-timing-event|'.$r['id'].'|'.$fields['identity']),0,32);$prior=$plan['items'][$id]??null;
 // Also reserve normalized references across source types. One invoice or
 // commitment is one expected event; do not silently split or double count.
 foreach($plan['items']as$other)if($other['id']!==$id&&finplan_ref($other['reference'])===finplan_ref($fields['reference']))throw new InvalidArgumentException('This expected cash reference is already reserved in the scenario.');
 $digest=field_digest($fields);$history=$prior['history']??[];
 if($prior&&$prior['state']==='active'&&hash_equals($prior['digest'],$digest))return $r;
 if($prior){
  if(!is_string($in['event_digest']??null)||!hash_equals($prior['digest'],$in['event_digest']))throw new InvalidArgumentException('Review the exact retained event before revising.');
  if(count($history)>=5)throw new RuntimeException('Event revision capacity reached.');
  $history[]=['prior'=>array_diff_key($prior,['history'=>true]),'reason'=>reader_text($in['event_reason']??'','Event revision reason',500,true),'at'=>time()];
 }elseif(($in['event_digest']??'')!==''||count($plan['items'])>=60)throw new InvalidArgumentException('Event identity changed or scenario capacity reached.');
 $plan['items'][$id]=$fields+['id'=>$id,'digest'=>$digest,'state'=>'active','history'=>$history,'at'=>time()];
 return finplan_timing_store($uid,$r,$plan);
}
function finplan_timing_withdraw(int $uid,array $r,array $in):array{
 $plan=$r['timing']??null;
 if(!$plan||!is_string($in['timing_digest']??null)||!hash_equals($plan['digest'],$in['timing_digest']))throw new InvalidArgumentException('Review the exact current scenario.');
 $id=field_nonce($in['event_id']??null);$item=$plan['items'][$id]??null;
 if(!$item||$item['state']!=='active'||!is_string($in['event_digest']??null)||!hash_equals($item['digest'],$in['event_digest']))throw new InvalidArgumentException('Review the exact active event.');
 if(count($item['history'])>=5)throw new RuntimeException('Event revision capacity reached.');
 $item['history'][]=['prior'=>array_diff_key($item,['history'=>true]),'reason'=>reader_text($in['event_reason']??'','Withdrawal reason',500,true),'at'=>time()];
 $item['state']='withdrawn';$item['at']=time();$plan['items'][$id]=$item;return finplan_timing_store($uid,$r,$plan);
}
function finplan_timing_event_status(int $uid,array $r,array $item):string{
 if($item['state']!=='active')return 'withdrawn';
 try{
  if($item['kind']==='invoice')return finplan_timing_invoice($uid,$r,$item['invoice']['id'])===$item['invoice']?'review current':'invoice changed — review again';
  if(finplan_source_status($uid,$r,$item)!=='review current')return 'document review changed — review again';
  if($item['commitment']&&finplan_timing_commitment($uid,$r,$item['commitment']['id'])!==$item['commitment'])return 'commitment changed — review again';
  return 'review current';
 }catch(Throwable){return 'source unavailable or changed — review again';}
}
/** Conservative same-day ordering: outflows before receipts, no intra-day
 * timestamps inferred. This is a complete arithmetic view of entered items,
 * not a claim that all actual obligations have been captured. */
function finplan_timing_calculate(array $plan,array $statuses,bool $anchorCurrent):array{
 $blocked=!$anchorCurrent;$days=[];$count=0;$stale=0;
 foreach($plan['items']as$item)if($item['state']==='active'){
  $count++;if(($statuses[$item['id']]??null)!=='review current'){$stale++;$blocked=true;}
  $date=$item['date'];$days[$date]??=['in'=>0,'out'=>0];$days[$date][$item['direction']]+=$item['amount'];
 }
 $days[$plan['start']]??=['in'=>0,'out'=>0];$days[$plan['end']]??=['in'=>0,'out'=>0];ksort($days,SORT_STRING);
 $rows=[];$balance=$blocked?null:$plan['opening'];$minimum=$balance;$shortfall=$balance!==null&&$balance<0?$plan['start']:null;
 foreach($days as$date=>$flow){
  $opening=$balance;$low=$balance===null?null:$balance-$flow['out'];$balance=$low===null?null:$low+$flow['in'];
  if($low!==null){$minimum=min($minimum,$low);if($low<0&&$shortfall===null)$shortfall=$date;}
  $rows[]=['date'=>$date,'opening'=>$opening,'in'=>$flow['in'],'out'=>$flow['out'],'before_inflows'=>$low,'closing'=>$balance];
 }
 return ['blocked'=>$blocked,'stale'=>$stale,'count'=>$count,'minimum'=>$minimum,'closing'=>$balance,'first_shortfall'=>$shortfall,'rows'=>$rows];
}
function finplan_timing_view(int $uid,array $r):?array{
 $p=$r['timing']??null;if(!$p)return null;$statuses=[];
 foreach($p['items']as$i)$statuses[$i['id']]=finplan_timing_event_status($uid,$r,$i);
 $current=finplan_source_status($uid,$r,$p)==='review current'&&!$r['archived'];
 $result=finplan_timing_calculate($p,$statuses,$current);
 return ['anchor_current'=>$current,'historical'=>$p['start']!==cj_today(),'statuses'=>$statuses,'result'=>$result];
}
function finplan_timing_sources(int $uid,array $r):array{
 $invoices=[];$commitments=[];
 foreach(cj_rows($uid,'job')as$j)if($j['entity']===$r['entity']&&$j['currency']===$r['currency']&&!empty($j['invoice']))try{$invoices[]=finplan_timing_invoice($uid,$r,$j['id']);}catch(InvalidArgumentException){}
 foreach(followup_rows($uid)as$c)if(portfolio_record_context($c)===$r['entity']&&$c['state']==='open'&&!empty($c['due']))$commitments[]=finplan_timing_commitment($uid,$r,$c['id']);
 usort($commitments,static fn($a,$b)=>[$a['due'],$a['id']]<=>[$b['due'],$b['id']]);
 // Show only the first 100 dated commitments; an exact existing link is
 // also rendered for revisions. No claim of a complete obligations inventory.
 return ['invoices'=>$invoices,'commitments'=>array_slice($commitments,0,100),'commitment_count'=>count($commitments)];
}
