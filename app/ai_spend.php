<?php
declare(strict_types=1);

/** Owner-entered budget and cumulative billing observations. Not a provider
 * billing integration, accounting posting, payment, or automated hard cap. */
function ai_spend_owner(int $uid):void {
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Owner access required.');
}
function ai_spend_currencies():array{return ['USD','KES','EUR','GBP','TZS','ZAR','AED','CHF','CAD','AUD','SGD'];}
function ai_spend_month(mixed $v):string {
 if(!is_string($v)||!preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D',$v))throw new InvalidArgumentException('Choose a valid UTC calendar month.');
 return $v;
}
function ai_spend_minor(mixed $v,bool $allowZero=false):int {
 if(!is_string($v)||!preg_match('/^(0|[1-9][0-9]{0,6})(?:\.([0-9]{1,2}))?$/D',$v,$m))throw new InvalidArgumentException('Enter a nonnegative amount with up to two decimal places and no separators.');
 $n=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
 if(!$allowZero&&$n===0)throw new InvalidArgumentException('Set a positive monthly budget.');
 return $n;
}
function ai_spend_decimal(int $n):string{return intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT);}
function ai_spend_threshold(mixed $v):int {
 if(!is_string($v)||!preg_match('/^(?:[1-9][0-9]?|100)$/D',$v))throw new InvalidArgumentException('Choose a warning threshold from 1 to 100 percent.');
 return (int)$v;
}
function ai_spend_label(mixed $v,string $name,int $max,bool $required=true):string{
 if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||preg_match('/[\x00-\x1f\x7f]/',$v)||mb_strlen(trim($v))>$max||($required&&trim($v)===''))throw new InvalidArgumentException('Enter a valid '.$name.' (up to '.$max.' characters).');
 return trim($v);
}
function ai_spend_key(int $uid,mixed $id):string{
 if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Choose an existing AI budget.');
 return 'ai.spend.'.$uid.'.'.$id;
}
function ai_spend_records(int $uid,string $month):array{
 ai_spend_owner($uid);ai_spend_month($month);
 $out=[];foreach(comm_records('ai.spend.'.$uid,300)as$r)if(($r['owner']??null)===$uid&&($r['month']??null)===$month)$out[]=$r;
 usort($out,static fn($a,$b)=>[$a['provider'],$a['entity'],$a['scope']]<=>[$b['provider'],$b['entity'],$b['scope']]);
 return $out;
}
function ai_spend_observation(array $r,array $in,int $now):array{
 $day=$in['through']??null;
 if(!is_string($day)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$day,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||substr($day,0,7)!==$r['month']||$day>gmdate('Y-m-d',$now))throw new InvalidArgumentException('Select a reported date within this budget month, not in the future.');
 if(($in['source_confirm']??'')!=='1')throw new InvalidArgumentException('Confirm the exact billing scope, currency, period and charge basis against the selected provider evidence.');
 $amount=ai_spend_minor($in['observed']??null,true);
 $ref=ai_spend_label($in['evidence']??null,'non-sensitive source reference',160);
 $reason=ai_spend_label($in['correction']??'','correction explanation',200,false);
 $last=$r['observations']?end($r['observations']):null;
 if($last&&$day<$last['through'])throw new InvalidArgumentException('Use a date on or after the previous observation.');
 if($last&&($amount<$last['amount']||$day===$last['through'])&&$reason==='')throw new InvalidArgumentException('Explain a reduced total or same-date correction; the preceding observation is retained.');
 return ['through'=>$day,'amount'=>$amount,'evidence'=>$ref,'correction'=>$reason,'at'=>$now];
}
/** Advisory state derived only from the latest retained owner observation.
 * Staleness is separate; a stale below-threshold observation is not safe. */
function ai_spend_status(array $r,int $now):array{
 if(!$r['observations'])return ['state'=>'unknown','stale'=>false,'percent'=>null,'latest'=>null];
 $last=end($r['observations']);$budget=$r['budget'];$amount=$last['amount'];
 $end=(new DateTimeImmutable($r['month'].'-01',new DateTimeZone('UTC')))->modify('last day of this month')->format('Y-m-d');
 $asof=(new DateTimeImmutable($last['through'],new DateTimeZone('UTC')))->getTimestamp();
 $stale=$last['through']!==$end&&$now>=$asof+8*86400;
 $state=$amount>=$budget?'budget reached':($amount*100>=$budget*$r['threshold']?'warning':($stale?'outdated observation':'below warning'));
 return ['state'=>$state,'stale'=>$stale,'percent'=>intdiv($amount*100,$budget),'latest'=>$last];
}

/** An invoice review is a manual comparison of the same usage-charge basis.
 * It does not represent the full invoice balance, payment or a provider attestation. */
function ai_spend_final_observation(array $r,int $now):?array {
 if($r['month']>=gmdate('Y-m',$now)||empty($r['observations']))return null;
 $end=(new DateTimeImmutable($r['month'].'-01',new DateTimeZone('UTC')))->modify('last day of this month')->format('Y-m-d');
 $last=end($r['observations']);
 return ($last['through']??null)===$end?$last:null;
}
function ai_spend_invoice_basis(array $r,array $last):string {
 return hash('sha256',json_encode([count($r['observations']),$last['through'],$last['amount'],$last['evidence'],$last['correction'],$last['at']],JSON_THROW_ON_ERROR));
}
function ai_spend_invoice_status(array $r,int $now):array {
 $history=$r['invoice_reviews']??[];$review=$history?end($history):null;
 $final=ai_spend_final_observation($r,$now);
 $state=$r['month']>=gmdate('Y-m',$now)?'period open':(!$final?'final observation missing':(!$review?'not reviewed':(!hash_equals(ai_spend_invoice_basis($r,$final),$review['basis'])?'review outdated':($review['difference']===0?'matches recorded usage':'variance recorded'))));
 return ['state'=>$state,'final'=>$final,'latest'=>$review];
}
function ai_spend_invoice_review(array $r,array $in,int $now):array {
 $final=ai_spend_final_observation($r,$now);
 if(!$final)throw new InvalidArgumentException('Complete the UTC budget month and retain a final-date usage observation before reviewing an invoice.');
 if(($in['invoice_confirm']??null)!=='1')throw new InvalidArgumentException('Confirm the exact invoice period, currency, scope and comparable usage-charge subtotal.');
 $amount=ai_spend_minor($in['invoice_usage']??null,true);
 $reference=ai_spend_label($in['invoice_reference']??null,'non-sensitive invoice reference',160);
 $note=ai_spend_label($in['invoice_note']??'','review explanation',200,false);
 $basis=ai_spend_invoice_basis($r,$final);$difference=$amount-$final['amount'];
 $history=$r['invoice_reviews']??[];$prior=$history?end($history):null;
 $row=['basis'=>$basis,'through'=>$final['through'],'observed'=>$final['amount'],'invoice_usage'=>$amount,'difference'=>$difference,'reference'=>$reference,'note'=>$note,'at'=>$now];
 if($prior&&$prior['basis']===$basis){
  if($prior['invoice_usage']===$amount&&$prior['reference']===$reference&&$prior['note']===$note)throw new InvalidArgumentException('This exact invoice review is already retained.');
  if($note==='')throw new InvalidArgumentException('Explain a revised review of the same observation.');
 }
 if($difference!==0&&$note==='')throw new InvalidArgumentException('Explain the difference between the invoice usage subtotal and recorded charges; do not mark it reconciled.');
 return $row;
}

function ai_spend_change(int $uid,array $in,int $now):array {
 ai_spend_owner($uid);
 if(($in['confirm']??'')!=='1')throw new InvalidArgumentException('Confirm retaining this local budget, observation or invoice review. No provider settings are changed.');
 $action=$in['action']??null;
 return comm_lock('ai.spend.'.$uid,function()use($uid,$in,$now,$action){
  if($action==='spend-create'){
   $provider=$in['spend_provider']??null;$currency=$in['currency']??null;
   if(!is_string($provider)||!isset(executive_ai_catalog()[$provider])||!is_string($currency)||!in_array($currency,ai_spend_currencies(),true))throw new InvalidArgumentException('Choose a supported AI provider and currency.');
   $entity=portfolio_context($in['entity']??null);if($entity==='unassigned')throw new InvalidArgumentException('Choose the billing organisation.');
   $month=ai_spend_month($in['month']??null);$scope=ai_spend_label($in['scope']??null,'billing scope label',100);
   $id=substr(hash('sha256',json_encode([$provider,$entity,$month,mb_strtolower($scope)],JSON_THROW_ON_ERROR)),0,32);$key=ai_spend_key($uid,$id);
   if(comm_get($key))throw new InvalidArgumentException('This provider, organisation, month and scope already has a budget. Open the retained record.');
   if(count(comm_records('ai.spend.'.$uid,300))>=300)throw new RuntimeException('Budget library is full. Preserve retained records.');
   $r=['id'=>$id,'owner'=>$uid,'provider'=>$provider,'entity'=>$entity,'month'=>$month,'scope'=>$scope,'currency'=>$currency,'budget'=>ai_spend_minor($in['budget']??null),'threshold'=>ai_spend_threshold($in['threshold']??null),'version'=>1,'budget_history'=>[],'observations'=>[],'created'=>$now,'updated'=>$now];
  }elseif(in_array($action,['spend-budget','spend-observe','spend-invoice-review'],true)){
   $key=ai_spend_key($uid,$in['id']??null);$r=comm_get($key);
   if(!$r||($r['owner']??null)!==$uid||($in['version']??null)!==(string)$r['version'])throw new InvalidArgumentException('The budget changed or is unavailable. Reload its current revision.');
   if($action==='spend-budget'){
    $next=ai_spend_minor($in['budget']??null);$threshold=ai_spend_threshold($in['threshold']??null);
    if($next===$r['budget']&&$threshold===$r['threshold'])return $r;
    if(count($r['budget_history'])>=24)throw new RuntimeException('Budget revision history is full.');
    $r['budget_history'][]=['budget'=>$r['budget'],'threshold'=>$r['threshold'],'version'=>$r['version'],'at'=>$now];
    $r['budget']=$next;$r['threshold']=$threshold;
   }elseif($action==='spend-observe'){
    if(count($r['observations'])>=60)throw new RuntimeException('Monthly observation history is full.');
    $r['observations'][]=ai_spend_observation($r,$in,$now);
   }else{
    if(count($r['invoice_reviews']??[])>=24)throw new RuntimeException('Invoice review history is full. Preserve prior reviews.');
    $r['invoice_reviews'][]=ai_spend_invoice_review($r,$in,$now);
   }
   $r['version']++;$r['updated']=$now;
  }else throw new InvalidArgumentException('Choose a local budget action.');
  comm_put($key,$r);return $r;
 });
}

/** Private aggregate only: no account labels, evidence, amounts or combined
 * currency totals. Historical incomplete periods remain reviewable. */
function ai_spend_attention_summary(array $records,int $uid,int $now):array {
 $current=gmdate('Y-m',$now);
 $prior=(new DateTimeImmutable($current.'-01',new DateTimeZone('UTC')))->modify('-1 month');
 $previous=$prior->format('Y-m');$previousEnd=$prior->modify('last day of this month')->format('Y-m-d');
 $out=['current_month'=>$current,'previous_month'=>$previous,'current_budgets'=>0,'current_attention'=>0,'reached'=>0,'warning'=>0,'unknown'=>0,'stale'=>0,'previous_budgets'=>0,'previous_incomplete'=>0,'previous_invoice_attention'=>0];
 foreach($records as$r){
  if(($r['owner']??null)!==$uid)continue;
  $month=$r['month']??null;
  if($month!==$current&&$month!==$previous)continue;
  $status=ai_spend_status($r,$now);
  if($month===$previous){
   $out['previous_budgets']++;
   if(($status['latest']['through']??null)!==$previousEnd)$out['previous_incomplete']++;
   elseif(ai_spend_invoice_status($r,$now)['state']!=='matches recorded usage')$out['previous_invoice_attention']++;
   continue;
  }
  $out['current_budgets']++;
  $state=$status['state'];
  if($state==='budget reached')$out['reached']++;
  elseif($state==='warning')$out['warning']++;
  elseif($state==='unknown')$out['unknown']++;
  if($status['stale'])$out['stale']++;
  if($state!=='below warning'||$status['stale'])$out['current_attention']++;
 }
 return $out;
}
function ai_spend_attention(int $uid,int $now):array {
 ai_spend_owner($uid);
 return ai_spend_attention_summary(comm_records('ai.spend.'.$uid,300),$uid,$now);
}
