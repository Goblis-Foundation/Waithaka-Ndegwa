<?php
declare(strict_types=1);
require_once __DIR__.'/field_operations.php';
require_once __DIR__.'/document_brand.php';

/** Private custom professional work. No automatic tax filing, payment or mail. */
function cj_currencies():array{return ['KES'=>'KES','USD'=>'USD','EUR'=>'EUR','GBP'=>'GBP','TZS'=>'TZS','ZAR'=>'ZAR','AED'=>'AED','CHF'=>'CHF','CAD'=>'CAD','AUD'=>'AUD','SGD'=>'SGD'];}
function cj_units():array{return ['job'=>'Assignment','hour'=>'Hour','day'=>'Day','deliverable'=>'Deliverable','session'=>'Session','month'=>'Month / retainer','item'=>'Item','km'=>'Kilometre'];}
function cj_tax_modes():array{return ['not_registered'=>'Supplier not VAT-registered','exempt'=>'Exempt supply','zero'=>'Zero-rated supply','standard_inclusive'=>'16% VAT included','standard_exclusive'=>'16% VAT added'];}
function cj_text(mixed $v,string $label,int $max,bool $required=true):string{return reader_text($v,$label,$max,$required);}
function cj_key(int $uid,string $kind,string $id):string{
 if($uid<1||!in_array($kind,['rate','job'],true))throw new InvalidArgumentException('Choose a private commercial record.');
 return 'customjob.'.$kind.'.'.$uid.'.'.field_nonce($id);
}
function cj_owned(int $uid,string $kind,string $id):array{
 $r=comm_get(cj_key($uid,$kind,$id));if(($r['owner']??null)!==$uid||($r['id']??null)!==$id||($r['kind']??null)!==$kind)throw new InvalidArgumentException('Private commercial record unavailable.');return $r;
}
function cj_rows(int $uid,string $kind):array{
 if($uid<1||!in_array($kind,['rate','job'],true))throw new InvalidArgumentException('Choose a commercial collection.');
 $rows=array_values(array_filter(comm_records('customjob.'.$kind.'.'.$uid,150),static fn($r)=>($r['owner']??null)===$uid&&($r['kind']??null)===$kind));
 usort($rows,static fn($a,$b)=>[$b['updated'],$b['id']]<=>[$a['updated'],$a['id']]);return $rows;
}
function cj_entity(mixed $v):string{$e=portfolio_context($v);if($e==='unassigned')throw new InvalidArgumentException('Select the actual contracting organisation.');return $e;}
function cj_currency(mixed $v):string{return field_choice($v,cj_currencies(),'invoice currency');}
function cj_today():string{return (new DateTimeImmutable('now',new DateTimeZone('Africa/Nairobi')))->format('Y-m-d');}
function cj_profile_key(int $uid,string $entity,string $currency):string{
 if($uid<1)throw new InvalidArgumentException('Sign in first.');return 'customjob.profile.'.$uid.'.'.cj_entity($entity).'.'.cj_currency($currency);
}
function cj_profile(int $uid,string $entity,string $currency):array{
 $r=comm_get(cj_profile_key($uid,$entity,$currency));if(!$r)return [];
 if(($r['owner']??null)!==$uid||($r['entity']??null)!==$entity||($r['currency']??null)!==$currency)throw new RuntimeException('The seller profile cannot be verified.');return $r;
}
function cj_profiles(int $uid):array{return array_values(array_filter(comm_records('customjob.profile.'.$uid,200),static fn($r)=>($r['owner']??null)===$uid));}
function cj_normal_name(string $value):string{return mb_strtolower(preg_replace('/\s+/u',' ',trim($value))??$value);}
function cj_bank_fingerprint(array $p):string{return field_digest([$p['entity'],$p['currency'],$p['seller'],$p['bank']]);}
function cj_seller_identity(array $p):string{return field_digest([$p['entity'],$p['seller'],$p['tax_registration'],$p['pin']]);}
function cj_profile_save(int $uid,array $in):array{
 field_confirm($in);$entity=cj_entity($in['entity']??null);$currency=cj_currency($in['currency']??null);
 if(($in['bank_review']??null)!=='1'||($in['supplier_review']??null)!=='1')throw new InvalidArgumentException('Confirm the actual supplier and independently reviewed receiving account.');
 $seller=cj_text($in['seller']??'','Legal supplier name',180);$email=cj_text($in['email']??'','Billing email',254);
 if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Enter the actual billing email.');
 $registration=field_choice($in['tax_registration']??null,['registered'=>'VAT registered','not_registered'=>'Not VAT registered'],'VAT registration');
 $pin=strtoupper(cj_text($in['pin']??'','KRA PIN',20,$registration==='registered'));
 if($pin!==''&&!preg_match('/^[A-Z][0-9]{9}[A-Z]$/D',$pin))throw new InvalidArgumentException('Enter the supplier KRA PIN, not an eTIMS credential.');
 $holder=cj_text($in['holder']??'','Bank account holder',180);
 if(cj_normal_name($holder)!==cj_normal_name($seller))throw new InvalidArgumentException('Use an account held by the same named legal supplier. Third-party receiving accounts are not supported.');
 $account=cj_text($in['account']??'','Account number / IBAN',48);
 if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9 -]{3,47}$/D',$account))throw new InvalidArgumentException('Enter only the receiving account number or IBAN.');
 $swift=strtoupper(cj_text($in['swift']??'','SWIFT / BIC',11,false));
 if($swift!==''&&!preg_match('/^[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?$/D',$swift))throw new InvalidArgumentException('Use an 8- or 11-character SWIFT / BIC.');
 $bank=['name'=>cj_text($in['bank_name']??'','Bank name',180),'holder'=>$holder,'account'=>$account,'branch'=>cj_text($in['branch']??'','Branch',120,false),'swift'=>$swift,'routing'=>cj_text($in['routing']??'','Routing / branch code',80,false)];
 $data=['entity'=>$entity,'currency'=>$currency,'seller'=>$seller,'email'=>$email,'address'=>cj_text($in['address']??'','Invoice address',500),'tax_registration'=>$registration,'pin'=>$pin,'bank'=>$bank,'verification'=>cj_text($in['verification']??'','Independent bank and supplier verification reference',500),'active'=>($in['active']??null)==='1'];
 return comm_lock('customjob.'.$uid,function()use($uid,$entity,$currency,$data,$in){
  $old=cj_profile($uid,$entity,$currency);$version=(int)($old['version']??0);
  if(($in['version']??null)!==(string)$version)throw new RuntimeException('Supplier profile changed. Reload before saving.');
  $history=$old['history']??[];if(count($history)>=30)throw new RuntimeException('Profile history is full. Retain this record and arrange reviewed archival.');
  if($old){$prior=$old;unset($prior['history']);$history[]=$prior;}
  $r=$data+['owner'=>$uid,'version'=>$version+1,'updated'=>time(),'history'=>$history];$r['bank_hash']=cj_bank_fingerprint($r);$r['seller_hash']=cj_seller_identity($r);
  comm_put(cj_profile_key($uid,$entity,$currency),$r);return $r;
 });
}
function cj_profile_required(int $uid,string $entity,string $currency):array{
 $r=cj_profile($uid,$entity,$currency);if(!$r||empty($r['active'])||!hash_equals((string)($r['bank_hash']??''),cj_bank_fingerprint($r))||!hash_equals((string)($r['seller_hash']??''),cj_seller_identity($r)))throw new InvalidArgumentException('Activate the reviewed supplier and receiving bank profile for this organisation and currency first.');return $r;
}

/** Assisted official KRA access and owner-recorded onboarding evidence only.
 * A recorded milestone is not provider authentication, certification verification or API activation. */
function cj_kra_links():array{return [
 'eCitizen / KRA services'=>'https://ecitizen.kra.go.ke/',
 'KRA alternative sign-in'=>'https://ecitizen.kra.go.ke/alternative-login',
 'eTIMS taxpayer portal'=>'https://etims.kra.go.ke/',
 'iTax returns and certificates'=>'https://itax.kra.go.ke/KRA-Portal/',
 'Official PIN, WHT and certificate checkers'=>'https://www.kra.go.ke/our-online-services',
 'eTIMS integration guidance'=>'https://www.kra.go.ke/business/etims-electronic-tax-invoice-management-system/learn-about-etims/etims-system-to-system-integration',
 'eTIMS sandbox taxpayer portal'=>'https://etims-sbx.kra.go.ke/'
];}
function cj_kra_stages():array{return ['manual'=>'Manual official portal access / review','sandbox_requested'=>'Sandbox access requested','sandbox_tested'=>'Sandbox test evidence recorded','certification_requested'=>'Certification submitted','certification_recorded'=>'Certification evidence recorded','provisioning_recorded'=>'Production provisioning evidence recorded','held'=>'Held / further review required'];}
function cj_kra_key(int $uid,string $entity,string $currency):string{
 if($uid<1)throw new InvalidArgumentException('Choose the private taxpayer profile.');
 return 'customjob.kra.'.$uid.'.'.cj_entity($entity).'.'.cj_currency($currency);
}
function cj_kra_read(int $uid,array $p):array{
 $r=comm_get(cj_kra_key($uid,$p['entity'],$p['currency']));
 if(!$r)return [];
 if(($r['owner']??null)!==$uid||($r['entity']??null)!==$p['entity']||($r['currency']??null)!==$p['currency'])throw new RuntimeException('Tax readiness record unavailable.');
 return $r;
}
function cj_kra_current(array $p,array $r):bool{
 return !empty($p['active'])&&$r&&is_string($r['seller_hash']??null)&&hash_equals($p['seller_hash'],$r['seller_hash']);
}
function cj_kra_save(int $uid,array $in):array{
 field_confirm($in);$entity=cj_entity($in['entity']??null);$currency=cj_currency($in['currency']??null);
 $stage=field_choice($in['stage']??null,cj_kra_stages(),'tax readiness stage');
 $date=comm_date($in['review_date']??null);if($date>cj_today())throw new InvalidArgumentException('Use the actual review date, not a future date.');
 if(($in['source_confirm']??null)!=='1')throw new InvalidArgumentException('Confirm the exact taxpayer and official evidence were checked.');
 // Evidence references only; no credentials, session tokens or raw provider response.
 $evidence=cj_text($in['evidence']??'','Non-secret official evidence reference',300);
 return comm_lock('customjob.'.$uid,function()use($uid,$entity,$currency,$stage,$date,$evidence,$in){
  $p=cj_profile_required($uid,$entity,$currency);
  if(!preg_match('/^[A-Z][0-9]{9}[A-Z]$/D',$p['pin'])||!is_string($in['seller_hash']??null)||!hash_equals($p['seller_hash'],$in['seller_hash']))throw new InvalidArgumentException('Review the current exact taxpayer PIN and supplier profile first.');
  $old=cj_kra_read($uid,$p);$version=(int)($old['version']??0);
  if(($in['kra_version']??null)!==(string)$version)throw new InvalidArgumentException('Tax readiness changed. Reload before saving.');
  $history=$old['history']??[];if(count($history)>=30)throw new RuntimeException('Tax readiness history is full. Preserve existing evidence.');
  if($old){$prior=$old;unset($prior['history']);$history[]=$prior;}
  $r=['owner'=>$uid,'entity'=>$entity,'currency'=>$currency,'seller_hash'=>$p['seller_hash'],'stage'=>$stage,'review_date'=>$date,'evidence'=>$evidence,'version'=>$version+1,'history'=>$history,'updated'=>time()];
  comm_put(cj_kra_key($uid,$entity,$currency),$r);return $r;
 });
}
/** Validate the exact accepted KES source; no external operation. */
function cj_kra_source(int $uid,array $r):array{
 cj_accepted($r);
 if($r['invoice']||$r['completed'])throw new InvalidArgumentException('An official invoice already exists. Reconcile the original; do not create a duplicate.');
 if($r['currency']!=='KES')throw new InvalidArgumentException('This initial worksheet is KES only. Review foreign currency tax treatment independently.');
 $q=$r['quote'];$p=cj_profile_required($uid,$r['entity'],$r['currency']);
 if(!hash_equals($q['supplier']['seller_hash'],$p['seller_hash'])||!preg_match('/^[A-Z][0-9]{9}[A-Z]$/D',$p['pin']))throw new InvalidArgumentException('Verify the exact supplier and KRA PIN before preparing a tax handoff.');
 $buyerPin=strtoupper(trim($q['client']['pin']));
 if($buyerPin!==''&&!preg_match('/^[A-Z][0-9]{9}[A-Z]$/D',$buyerPin))throw new InvalidArgumentException('The recorded buyer tax reference is not a Kenyan PIN. Review the appropriate fiscal treatment manually.');
 return ['quote'=>$q,'profile'=>$p,'buyer_pin'=>$buyerPin];
}
/** Local preparation identity, never a statutory invoice number. */
function cj_kra_intent_digest(array $r,array $p):string{
 return field_digest(['manual-etims-preparation-v1',$r['id'],cj_quote_hash($r),$p['seller_hash'],$r['currency'],$r['quote']['totals']]);
}
function cj_kra_solutions():array{return ['ecitizen_lite'=>'eCitizen / eTIMS Lite','online_portal'=>'eTIMS online portal','client'=>'eTIMS Client','oscu'=>'OSCU (requires separate certification)','vscu'=>'VSCU (requires separate certification)'];}
function cj_kra_intent_solution(array $intent):?string{
 $solution=$intent['solution']??null;
 return is_string($solution)&&array_key_exists($solution,cj_kra_solutions())?$solution:null;
}
function cj_kra_intent_states():array{return ['prepared'=>'Prepared for manual review','awaiting'=>'Awaiting official invoice evidence — do not repeat','held'=>'Held — reconcile uncertain outcome first','withdrawn'=>'Withdrawn after official absence review','linked'=>'Existing official eTIMS invoice linked','alternative'=>'Closed with separately evidenced alternative'];}
function cj_kra_intent_valid(array $r,array $p,array $intent):bool{
 return is_string($intent['digest']??null)&&hash_equals(cj_kra_intent_digest($r,$p),$intent['digest']);
}
function cj_kra_intent_update(int $uid,string $id,array $in,string $action):array{
 field_confirm($in);
 return comm_lock('customjob.'.$uid,function()use($uid,$id,$in,$action){
  $r=cj_owned($uid,'job',$id);field_revision($r,$in);
  $source=cj_kra_source($uid,$r);$p=$source['profile'];$digest=cj_kra_intent_digest($r,$p);
  if(!is_string($in['fiscal_digest']??null)||!hash_equals($digest,$in['fiscal_digest']))throw new InvalidArgumentException('Fiscal preparation source changed. Reload and review.');
  $intent=$r['fiscal_intent']??null;
  if($action==='kra-prepare'){
   if($intent)throw new InvalidArgumentException('A fiscal preparation record already exists. Review its current state.');
   if(($in['tax_review']??null)!=='1'||($in['absence_confirm']??null)!=='1')throw new InvalidArgumentException('Review the fiscal treatment and independently check that no official invoice already exists.');
   $evidence=cj_text($in['evidence']??'','Non-secret fiscal review evidence',500);
   $solution=field_choice($in['solution']??null,cj_kra_solutions(),'intended eTIMS solution');
   $r['fiscal_intent']=['id'=>cj_ref($r,'FISCAL-PREP'),'digest'=>$digest,'solution'=>$solution,'state'=>'prepared','history'=>[['state'=>'prepared','at'=>time(),'evidence'=>$evidence,'solution'=>$solution]],'created'=>time(),'updated'=>time()];
   return cj_store($uid,$r);
  }
  if(!$intent||!cj_kra_intent_valid($r,$p,$intent))throw new InvalidArgumentException('Review the current fiscal preparation record first.');
  $state=$intent['state'];$solution=cj_kra_intent_solution($intent);
  // Older records predate solution binding. Never infer their original solution.
  if($action==='kra-bind-solution'){
   if($solution!==null||!in_array($state,['prepared','awaiting','held','withdrawn'],true)||($in['original_solution_confirm']??null)!=='1')throw new InvalidArgumentException('Verify the original solution independently before binding an older preparation.');
   if(count($intent['history'])>=30)throw new RuntimeException('Preparation history is full; preserve the record for reconciliation.');
   $solution=field_choice($in['solution']??null,cj_kra_solutions(),'original eTIMS solution');
   $intent['solution']=$solution;$intent['history'][]=['state'=>$state,'at'=>time(),'evidence'=>cj_text($in['evidence']??'','Original solution review evidence',500),'solution'=>$solution,'action'=>'legacy-solution-bound'];
   $intent['updated']=time();$r['fiscal_intent']=$intent;return cj_store($uid,$r);
  }
  if($solution===null&&$action!=='kra-hold')throw new InvalidArgumentException('Bind the independently verified original eTIMS solution before continuing. Do not assume an unknown solution.');
  $next=match($action){
   'kra-start'=>$state==='prepared'?'awaiting':null,
   'kra-hold'=>in_array($state,['prepared','awaiting'],true)?'held':null,
   'kra-reopen'=>in_array($state,['held','withdrawn'],true)?'prepared':null,
   'kra-withdraw'=>in_array($state,['prepared','awaiting','held'],true)?'withdrawn':null,
   default=>null,
  };
  if($next===null)throw new InvalidArgumentException('This fiscal preparation transition is unavailable. Reconcile the original outcome first.');
  if(in_array($action,['kra-reopen','kra-withdraw'],true)&&($in['absence_confirm']??null)!=='1')throw new InvalidArgumentException('Independently verify that no official invoice exists before reopening or withdrawing this preparation.');
  if($action==='kra-reopen'&&($in['tax_review']??null)!=='1')throw new InvalidArgumentException('Review the fiscal treatment again before reopening.');
  if(count($intent['history'])>=30)throw new RuntimeException('Preparation history is full; preserve the record for reconciliation.');
  $previousSolution=$solution;
  if($action==='kra-reopen'){
   // Existing solution may change only after the actual prior solution has
   // been checked for absence and the new fiscal preparation is reviewed.
   $solution=field_choice($in['solution']??null,cj_kra_solutions(),'reviewed eTIMS solution');
   $intent['solution']=$solution;
  }
  $intent['history'][]=['state'=>$next,'at'=>time(),'evidence'=>cj_text($in['evidence']??'','Non-secret review or outcome evidence',500),'solution'=>$solution,'previous_solution'=>$previousSolution];
  $intent['state']=$next;$intent['updated']=time();$r['fiscal_intent']=$intent;
  return cj_store($uid,$r);
 });
}
/** Local worksheet is available only for a reviewed preparation, not while
 * awaiting a result, held, withdrawn or already linked. */
function cj_kra_worksheet(int $uid,array $r):array{
 $source=cj_kra_source($uid,$r);$q=$source['quote'];$p=$source['profile'];$buyerPin=$source['buyer_pin'];
 $intent=$r['fiscal_intent']??null;
 if(!$intent||$intent['state']!=='prepared'||!cj_kra_intent_valid($r,$p,$intent)||cj_kra_intent_solution($intent)===null)throw new InvalidArgumentException('Prepare and review the fiscal record first. Resolve any prior uncertain result before another worksheet.');
 $lines=[['heading','KRA eTIMS preparation worksheet'],['meta','NOT A TAX INVOICE — NOT SUBMITTED TO KRA'],['body','Local preparation: '.$intent['id']."\nReviewed eTIMS solution: ".cj_kra_solutions()[cj_kra_intent_solution($intent)]."\nAccepted quotation: ".cj_ref($r,'Q')."\nQuote digest: ".cj_quote_hash($r)."\nSupplier: ".$q['supplier']['seller']."\nSupplier KRA PIN: ".$p['pin']."\nBuyer: ".$q['client']['name']."\nBuyer KRA PIN: ".($buyerPin!==''?$buyerPin:'Not recorded — verify whether required')."\nCurrency: KES"],['heading','Reviewed commercial lines']];
 $lines=array_merge($lines,cj_line_rows($q['items'],'KES'),cj_money_lines($r),[['heading','Before issuing in KRA'],['body','Review actual supply and tax point, buyer identity and PIN where required, KRA item and unit codes, current tax obligations, branch/device, invoice sequence and rounding. Review the exact accepted scope and totals against the official invoice. Do not duplicate an existing invoice.'],['meta','Use the official KRA portal to issue and obtain the original statutory invoice; return to the commercial record and link the actual official reference and evidence. This is not a KRA response, QR, signed invoice or certification.']]);
 return ['lines'=>$lines,'label'=>'KRA eTIMS preparation worksheet','status'=>'PRIVATE PREPARATION — NOT A TAX INVOICE','slug'=>'kra-etims-preparation'];
}

function cj_mask_bank(array $p):string{return ($p['bank']['name']??'Bank').' · ending '.substr(preg_replace('/[^A-Za-z0-9]/','',$p['bank']['account']??''),-4);}
function cj_store(int $uid,array $r):array{
 if(strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>480000)throw new RuntimeException('Record retention limit reached. No existing data was deleted.');
 $r['version']++;$r['updated']=time();comm_put(cj_key($uid,$r['kind'],$r['id']),$r);return $r;
}
function cj_decimal(mixed $v,string $label,int $maxWhole=8,bool $zero=false):int{
 if(!is_string($v)||!preg_match('/^(?:0|[1-9][0-9]{0,'.($maxWhole-1).'})(?:\.[0-9]{1,2})?$/D',$v))throw new InvalidArgumentException('Enter '.$label.' as a decimal with up to two decimal places.');
 [$a,$b]=array_pad(explode('.',$v,2),2,'');$n=(int)$a*100+(int)str_pad($b,2,'0');if(!$zero&&$n===0)throw new InvalidArgumentException('Enter a positive '.$label.'.');return $n;
}
function cj_amount(int $n):string{return intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT);}
function cj_money(int $n,string $currency):string{return $currency.' '.number_format(intdiv($n,100),0,'.',',').'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT);}
/** Explicit fixed-point rounding, never floating point currency arithmetic. */
function cj_round(int $numerator,int $denominator):int{return intdiv($numerator+intdiv($denominator,2),$denominator);}
function cj_items(mixed $input,bool $rateCard=false):array{
 if(!is_array($input)||count($input)>12)throw new InvalidArgumentException('Use up to twelve itemised lines.');
 $lines=[];foreach($input as$row){
  if(!is_array($row))throw new InvalidArgumentException('Review the line items.');
  $description=cj_text($row['description']??'','Service / deliverable',240,false);
  if($description===''&&trim((string)($row['rate']??''))==='')continue;
  if($description==='')throw new InvalidArgumentException('Describe each priced line.');
  $unit=field_choice($row['unit']??null,cj_units(),'pricing unit');$rate=cj_decimal($row['rate']??null,'unit rate',8);
  $quantity=$rateCard?100:cj_decimal($row['quantity']??null,'quantity',5);
  $discount=$rateCard?0:cj_decimal($row['discount']??'0','discount percentage',3,true);
  if($discount>10000)throw new InvalidArgumentException('Discount must be between 0 and 100%.');
  $amount=cj_round($rate*$quantity,100);if($amount>99999999999)throw new InvalidArgumentException('Line value exceeds the supported commercial limit.');$discountAmount=cj_round($amount*$discount,10000);
  $lines[]=['description'=>$description,'unit'=>$unit,'rate'=>$rate,'quantity'=>$quantity,'discount'=>$discount,'line_amount'=>$amount,'discount_amount'=>$discountAmount,'net_price'=>$amount-$discountAmount];
 }
 if(!$lines)throw new InvalidArgumentException('Add at least one priced line.');return $lines;
}
function cj_totals(array $lines,string $tax):array{
 if(!isset(cj_tax_modes()[$tax]))throw new InvalidArgumentException('Review applicable VAT treatment.');
 $base=0;$discount=0;$net=0;$vat=0;$gross=0;
 foreach($lines as$l){$base+=$l['line_amount'];$discount+=$l['discount_amount'];$price=$l['net_price'];
  if($tax==='standard_inclusive'){$n=cj_round($price*100,116);$v=$price-$n;$g=$price;}
  elseif($tax==='standard_exclusive'){$n=$price;$v=cj_round($n*16,100);$g=$n+$v;}
  else{$n=$price;$v=0;$g=$price;}
  $net+=$n;$vat+=$v;$gross+=$g;
 }
 if($gross<=0||$gross>99999999999)throw new InvalidArgumentException('The total must be positive and within the supported commercial limit.');
 return compact('base','discount','net','vat','gross');
}
function cj_rate_fields(array $in):array{
 $from=comm_date($in['valid_from']??null);$until=comm_date($in['valid_until']??null);if($until<$from)throw new InvalidArgumentException('Rate validity must follow its start.');
 return ['title'=>cj_text($in['title']??'','Rate card title',200),'entity'=>cj_entity($in['entity']??null),'currency'=>cj_currency($in['currency']??null),'valid_from'=>$from,'valid_until'=>$until,'items'=>cj_items($in['items']??null,true),'terms'=>cj_text($in['terms']??'','Rate assumptions and terms',3000)];
}
function cj_rate_create(int $uid,array $in):array{
 field_confirm($in);$id=substr(hash('sha256','customjob-rate|'.$uid.'|'.field_nonce($in['request_id']??null)),0,32);$data=cj_rate_fields($in);$sup=$in['supersedes']??'';
 if(!is_string($sup))throw new InvalidArgumentException('Choose a valid earlier rate card.');
 return comm_lock('customjob.'.$uid,function()use($uid,$id,$data,$sup){
  if($sup!==''){$old=cj_owned($uid,'rate',$sup);if($old['entity']!==$data['entity']||$old['currency']!==$data['currency'])throw new InvalidArgumentException('Rate revision must retain organisation and currency.');}
  $data['supersedes']=$sup;$digest=field_digest($data);$prior=comm_get(cj_key($uid,'rate',$id));if($prior){if(!hash_equals($prior['create_digest'],$digest))throw new RuntimeException('This rate-card form was already used.');return $prior;}
  if(count(cj_rows($uid,'rate'))>=150)throw new RuntimeException('Rate-card register is full. Preserve retained cards.');
  $r=$data+['kind'=>'rate','id'=>$id,'owner'=>$uid,'version'=>1,'archived'=>false,'create_digest'=>$digest,'created'=>time(),'updated'=>time()];
  comm_put(cj_key($uid,'rate',$id),$r);return $r;
 });
}
function cj_rate_archive(int $uid,string $id,array $in):array{
 field_confirm($in);return comm_lock('customjob.'.$uid,function()use($uid,$id,$in){$r=cj_owned($uid,'rate',$id);field_revision($r,$in);$r['archived']=!$r['archived'];return cj_store($uid,$r);});
}
function cj_quote_fields(int $uid,array $in):array{
 $entity=cj_entity($in['entity']??null);$currency=cj_currency($in['currency']??null);$p=cj_profile_required($uid,$entity,$currency);
 $tax=field_choice($in['tax']??null,cj_tax_modes(),'applicable tax treatment');
 if(($tax==='not_registered')!==($p['tax_registration']==='not_registered'))throw new InvalidArgumentException('Tax treatment must match the actual supplier registration. Review the supplier profile.');
 $taxBasis=cj_text($in['tax_basis']??'','Tax treatment evidence / rationale',500);
 $valid=comm_date($in['valid_until']??null);if($valid<cj_today())throw new InvalidArgumentException('Choose a current quote expiry date.');
 $items=cj_items($in['items']??null);$totals=cj_totals($items,$tax);
 $email=cj_text($in['client_email']??'','Client email',254,false);if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Enter a valid client email.');
 $rate=$in['rate_source']??'';$source=null;
 if(!is_string($rate))throw new InvalidArgumentException('Choose a valid source rate card.');
 if($rate!==''){$card=cj_owned($uid,'rate',$rate);if($card['entity']!==$entity||$card['currency']!==$currency||$card['archived']||$card['valid_from']>cj_today()||$card['valid_until']<cj_today())throw new InvalidArgumentException('Choose a current rate card for the same organisation and currency.');$source=['id'=>$rate,'version'=>$card['version'],'hash'=>field_digest($card),'title'=>$card['title']];}
 $supplier=array_intersect_key($p,array_flip(['seller','email','address','pin','tax_registration','seller_hash']));
 return ['title'=>cj_text($in['title']??'','Job / quotation title',200),'entity'=>$entity,'currency'=>$currency,'supplier'=>$supplier,'client'=>['name'=>cj_text($in['client_name']??'','Client legal name',180),'email'=>$email,'address'=>cj_text($in['client_address']??'','Client invoice address',500,false),'pin'=>cj_text($in['client_pin']??'','Client tax reference',80,false)],'scope'=>cj_text($in['scope']??'','Scope and deliverables',4000),'exclusions'=>cj_text($in['exclusions']??'','Exclusions and change terms',1500,false),'terms'=>cj_text($in['terms']??'','Payment and delivery terms',3000),'valid_until'=>$valid,'tax'=>$tax,'tax_basis'=>$taxBasis,'items'=>$items,'totals'=>$totals,'rate_source'=>$source];
}
function cj_job_create(int $uid,array $in):array{
 field_confirm($in);$id=substr(hash('sha256','customjob-job|'.$uid.'|'.field_nonce($in['request_id']??null)),0,32);$data=cj_quote_fields($uid,$in);
 return comm_lock('customjob.'.$uid,function()use($uid,$id,$data){
  $digest=field_digest($data);$prior=comm_get(cj_key($uid,'job',$id));if($prior){if(!hash_equals($prior['create_digest'],$digest))throw new RuntimeException('This quotation form was already used.');return $prior;}
  if(count(cj_rows($uid,'job'))>=150)throw new RuntimeException('Commercial register is full. Retain existing records.');
  $r=['kind'=>'job','id'=>$id,'owner'=>$uid,'title'=>$data['title'],'entity'=>$data['entity'],'currency'=>$data['currency'],'quote'=>$data,'quote_revision'=>1,'quote_state'=>'draft','history'=>[],'accepted'=>null,'invoice'=>null,'proforma'=>null,'payments'=>[],'credits'=>[],'completed'=>null,'version'=>1,'create_digest'=>$digest,'created'=>time(),'updated'=>time()];
  comm_put(cj_key($uid,'job',$id),$r);return $r;
 });
}
function cj_ref(array $r,string $type):string{return 'WN-'.$type.'-'.gmdate('Y',$r['created']).'-'.strtoupper($r['id']).($type==='Q'?'-R'.$r['quote_revision']:'');}
function cj_quote_hash(array $r):string{return field_digest([$r['id'],$r['quote_revision'],$r['quote']]);}
function cj_quote_revise(int $uid,string $id,array $in):array{
 field_confirm($in);$next=cj_quote_fields($uid,$in);
 return comm_lock('customjob.'.$uid,function()use($uid,$id,$in,$next){
  $r=cj_owned($uid,'job',$id);field_revision($r,$in);
  if(!in_array($r['quote_state'],['draft','ready'],true)||$r['accepted'])throw new InvalidArgumentException('Accepted or closed quotations cannot be rewritten. Prepare a separate amendment.');
  if($next['entity']!==$r['entity']||$next['currency']!==$r['currency'])throw new InvalidArgumentException('Organisation and currency cannot change on this job.');
  // Never move an active personal identifier to a changed contracting party.
  foreach(['supplier','client']as$role){$identity=cj_identity($uid,$id,$role);if($identity&&empty($identity['revoked'])&&cj_party_hash($r['quote'],$role)!==cj_party_hash($next,$role))throw new InvalidArgumentException('Remove the restricted identifier for the changed '.($role==='supplier'?'supplier':'client').' before revising its contracting details. Review and record a new identifier only if necessary.');}
  if(count($r['history'])>=20)throw new RuntimeException('Quotation revision history is full.');
  $r['history'][]=['quote'=>$r['quote'],'revision'=>$r['quote_revision'],'state'=>$r['quote_state'],'hash'=>cj_quote_hash($r),'at'=>time(),'reason'=>cj_text($in['reason']??'','Revision reason',500)];
  $r['quote']=$next;$r['title']=$next['title'];$r['quote_revision']++;$r['quote_state']='draft';unset($r['ready_at']);return cj_store($uid,$r);
 });
}
function cj_quote_decision(int $uid,string $id,array $in,string $action):array{
 field_confirm($in);return comm_lock('customjob.'.$uid,function()use($uid,$id,$in,$action){
  $r=cj_owned($uid,'job',$id);field_revision($r,$in);
  if(!is_string($in['quote_hash']??null)||!hash_equals(cj_quote_hash($r),$in['quote_hash']))throw new InvalidArgumentException('Reload the exact quotation.');
  if($action==='ready'){
   if($r['quote_state']!=='draft'||$r['quote']['valid_until']<cj_today())throw new InvalidArgumentException('Review a current draft first.');
   $p=cj_profile_required($uid,$r['entity'],$r['currency']);if(!hash_equals($r['quote']['supplier']['seller_hash'],$p['seller_hash']))throw new InvalidArgumentException('Supplier identity changed. Revise the quotation.');
   $r['quote_state']='ready';$r['ready_at']=time();
  }elseif($action==='accept'){
   if($r['quote_state']!=='ready'||$r['quote']['valid_until']<cj_today())throw new InvalidArgumentException('Only a current prepared quotation can be accepted.');
   $date=comm_date($in['accepted_date']??null);if($date>cj_today()||$date>$r['quote']['valid_until']||$date<(new DateTimeImmutable('@'.$r['ready_at']))->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('Y-m-d'))throw new InvalidArgumentException('Record the actual acceptance date during the quotation validity.');
   $r['accepted']=['hash'=>cj_quote_hash($r),'date'=>$date,'evidence'=>cj_text($in['evidence']??'','Client acceptance evidence',1000),'at'=>time()];$r['quote_state']='accepted';
  }elseif($action==='decline'){
   if(!in_array($r['quote_state'],['draft','ready'],true))throw new InvalidArgumentException('An accepted quote cannot be withdrawn here.');
   $r['quote_state']='closed';$r['closed_reason']=cj_text($in['reason']??'','Closure reason',500);
  }else throw new InvalidArgumentException('Choose a supported quotation action.');
  return cj_store($uid,$r);
 });
}

function cj_accepted(array $r):void{
 if($r['quote_state']!=='accepted'||!is_string($r['accepted']['hash']??null)||!hash_equals(cj_quote_hash($r),$r['accepted']['hash']))throw new InvalidArgumentException('Record acceptance of the exact quotation first.');
}
function cj_current_bank(int $uid,array $r,array $document):bool{
 try{$p=cj_profile_required($uid,$r['entity'],$r['currency']);return hash_equals($document['bank_hash'],$p['bank_hash'])&&hash_equals($r['quote']['supplier']['seller_hash'],$p['seller_hash']);}catch(Throwable){return false;}
}
function cj_supplier_scope(array $r):string{return field_digest([$r['entity'],cj_normal_name($r['quote']['supplier']['seller']),strtoupper($r['quote']['supplier']['pin'])]);}
/** A taxpayer cannot evade fiscal reference deduplication by changing a local organisation label or currency. */
function cj_fiscal_supplier_scope(array $r):string{$pin=strtoupper($r['quote']['supplier']['pin']);return preg_match('/^[A-Z][0-9]{9}[A-Z]$/D',$pin)?field_digest(['kra-taxpayer',$pin]):cj_supplier_scope($r);}
function cj_invoice_prepare(int $uid,string $id,array $in,string $kind):array{
 field_confirm($in);if(!in_array($kind,['proforma','invoice'],true))throw new InvalidArgumentException('Choose a supported document.');
 return comm_lock('customjob.'.$uid,function()use($uid,$id,$in,$kind){
  $r=cj_owned($uid,'job',$id);field_revision($r,$in);cj_accepted($r);
  if($r[$kind]||($kind==='proforma'&&$r['invoice']))throw new InvalidArgumentException('An existing document is retained. Do not create a duplicate.');
  $p=cj_profile_required($uid,$r['entity'],$r['currency']);
  if(!hash_equals($r['quote']['supplier']['seller_hash'],$p['seller_hash']))throw new InvalidArgumentException('Supplier identity changed. Resolve the accepted contract independently.');
  if(($in['account_confirm']??null)!=='1'||!is_string($in['bank_hash']??null)||!hash_equals($p['bank_hash'],$in['bank_hash']))throw new InvalidArgumentException('Confirm the current exact receiving account. Reload if it changed.');
  $issued=comm_date($in['issue_date']??null);$due=comm_date($in['due_date']??null);
  if($issued>cj_today()||$issued<$r['accepted']['date']||$due<$issued)throw new InvalidArgumentException('Review the issue date and due date.');
  $document=['id'=>cj_ref($r,$kind==='invoice'?'INV':'PF'),'issue_date'=>$issued,'due_date'=>$due,'quote_hash'=>cj_quote_hash($r),'amount'=>$r['quote']['totals']['gross'],'bank'=>$p['bank'],'bank_hash'=>$p['bank_hash'],'bank_profile_revision'=>$p['version'],'at'=>time(),'hold'=>null];
  if($kind==='invoice'){
   if(($in['official_confirm']??null)!=='1')throw new InvalidArgumentException('Confirm that the official document already exists and matches the exact accepted quotation.');
   $document['source']=field_choice($in['source']??null,['etims'=>'eTIMS invoice','buyer_initiated'=>'Buyer-initiated eTIMS invoice','exception'=>'Documented applicable exception'],'official invoice source');
   if($document['source']==='buyer_initiated'&&$p['tax_registration']==='registered')throw new InvalidArgumentException('Buyer-initiated invoicing is not available for VAT-registered sellers.');
   $document['external_reference']=cj_text($in['external_reference']??'','Actual official invoice reference',150);
   $document['evidence']=cj_text($in['evidence']??'','Official invoice evidence / documented exception',1500);
   $intent=$r['fiscal_intent']??null;
   if($intent){
    if(!cj_kra_intent_valid($r,$p,$intent)||!is_string($in['fiscal_digest']??null)||!hash_equals($intent['digest'],$in['fiscal_digest'])||($in['fiscal_reconcile_confirm']??null)!=='1')throw new InvalidArgumentException('Reconcile the exact retained fiscal preparation and actual official document before linking.');
    if(!in_array($intent['state'],['prepared','awaiting','held','withdrawn'],true))throw new InvalidArgumentException('The fiscal preparation is already closed.');
    if($intent['state']!=='withdrawn'&&$document['source']!=='etims')throw new InvalidArgumentException('Resolve and withdraw the prior eTIMS preparation with official absence evidence before selecting another invoice source.');
    $solution=cj_kra_intent_solution($intent);
    if($solution===null)throw new InvalidArgumentException('Verify and bind the original eTIMS solution before fiscal reconciliation.');
    if($document['source']==='etims'){
     if(($in['actual_solution']??null)!==$solution)throw new InvalidArgumentException('The actual official invoice must come from the same reviewed eTIMS solution.');
     $document['etims_solution']=$solution;
    }
    $document['fiscal_intent_digest']=$intent['digest'];
    $intent['state']=$document['source']==='etims'?'linked':'alternative';
    $intent['history'][]=['state'=>$intent['state'],'at'=>time(),'evidence'=>$document['external_reference'],'solution'=>$solution];
    $intent['updated']=time();$r['fiscal_intent']=$intent;
   }
   foreach(cj_rows($uid,'job')as$other){
    if($other['id']===$r['id']||!$other['invoice'])continue;
    $bothFiscal=$document['source']!=='exception'&&($other['invoice']['source']??'')!=='exception';
    $same=$bothFiscal?cj_fiscal_supplier_scope($other)===cj_fiscal_supplier_scope($r):cj_supplier_scope($other)===cj_supplier_scope($r);
    if($same&&cj_normal_name($other['invoice']['external_reference'])===cj_normal_name($document['external_reference']))throw new InvalidArgumentException('That invoice reference is already linked to another job.');
   }
   if($r['proforma']&&$r['proforma']['bank_hash']!==$document['bank_hash'])throw new InvalidArgumentException('Receiving account differs from the earlier payment request. Reconcile the request independently; no silent account substitution.');
  }
  $r[$kind]=$document;return cj_store($uid,$r);
 });
}
/** Reissued payment directions are separate local versions. The original
 * official invoice, quote, receiving evidence and existing receipts are unchanged. */
function cj_reissue_bank(int $uid,string $id,array $in):array{
 field_confirm($in);$type=field_choice($in['document']??null,['proforma'=>'Pro forma','invoice'=>'Invoice summary'],'document');
 return comm_lock('customjob.'.$uid,function()use($uid,$id,$in,$type){
  $r=cj_owned($uid,'job',$id);field_revision($r,$in);cj_accepted($r);$old=$r[$type]??null;
  if(!$old||$r['completed']||cj_financials($r)['balance']<=0||($type==='proforma'&&$r['invoice']))throw new InvalidArgumentException('Choose the current outstanding payment document.');
  $p=cj_profile_required($uid,$r['entity'],$r['currency']);
  if(!hash_equals($p['seller_hash'],$r['quote']['supplier']['seller_hash']))throw new InvalidArgumentException('The supplier changed; an accepted contract cannot be rewritten.');
  if(hash_equals($old['bank_hash'],$p['bank_hash']))throw new InvalidArgumentException('The receiving account is already current.');
  if(($in['account_confirm']??null)!=='1'||($in['client_notice_confirm']??null)!=='1'||!is_string($in['bank_hash']??null)||!hash_equals($p['bank_hash'],$in['bank_hash']))throw new InvalidArgumentException('Confirm the independently reviewed replacement account and evidence that the prior directions were withdrawn from the client or never sent.');
  $history=$old['bank_history']??[];if(count($history)>=10)throw new RuntimeException('Bank instruction history is full.');
  $prior=$old;unset($prior['bank_history']);
  $history[]=['previous'=>$prior,'reason'=>cj_text($in['reason']??'','Account correction reason and affected-client evidence',1500),'at'=>time()];
  $r[$type]=array_replace($old,['id'=>cj_ref($r,$type==='invoice'?'INV':'PF').'-B'.(count($history)+1),'bank'=>$p['bank'],'bank_hash'=>$p['bank_hash'],'bank_profile_revision'=>$p['version'],'bank_history'=>$history,'bank_reissued_at'=>time()]);
  return cj_store($uid,$r);
 });
}
function cj_financials(array $r):array{
 $total=(int)($r['invoice']['amount']??$r['proforma']['amount']??$r['quote']['totals']['gross']);
 $received=0;$credits=0;$withheld=0;$refunded=0;
 foreach($r['payments']as$row)if(empty($row['void'])){$received+=$row['amount'];$withheld+=(int)($row['withheld']??0);}
 foreach($r['credits']as$row)if(empty($row['void']))$credits+=$row['amount'];
 foreach($r['refunds']??[]as$row)if(empty($row['void']))$refunded+=$row['amount'];
 return ['total'=>$total,'received'=>$received,'withheld'=>$withheld,'credits'=>$credits,'refunded'=>$refunded,'balance'=>$total-$received-$withheld-$credits+$refunded];
}
function cj_receipt_reference(array $r,string $pid):string{return cj_ref($r,'RCT').'-'.strtoupper($pid);}
function cj_transaction_add(int $uid,string $id,array $in,string $kind):array{
 field_confirm($in);if(!in_array($kind,['payments','credits','refunds'],true))throw new InvalidArgumentException('Choose an evidence type.');
 $nonce=field_nonce($in['request_id']??null);$tid=substr(hash('sha256','customjob-'.$kind.'|'.$uid.'|'.$id.'|'.$nonce),0,32);
 $amount=cj_decimal($in['amount']??null,'amount',8);$date=comm_date($in['date']??null);
 $reference=cj_text($in['reference']??'','Bank transaction or official credit note reference',180);
 $evidence=cj_text($in['evidence']??'','Independent reconciliation evidence reference',1500);
 $currency=cj_currency($in['currency']??null);
 if(($in['evidence_checked']??null)!=='1')throw new InvalidArgumentException('Confirm independent evidence was checked, not just a payment screenshot.');
 $withheld=$kind==='payments'?cj_decimal($in['withheld']??'0','withholding amount',8,true):0;
 $certificate=$withheld>0?cj_text($in['certificate']??'','Actual withholding tax certificate reference',180):'';
 if($withheld>0&&($in['certificate_checked']??null)!=='1')throw new InvalidArgumentException('Verify the withholding certificate before applying this amount to the balance.');
 $payer=$kind==='payments'?cj_text($in['payer']??'','Actual payer name',180):'';
 $data=compact('amount','date','reference','evidence','currency','withheld','certificate','payer');
 return comm_lock('customjob.'.$uid,function()use($uid,$id,$in,$kind,$tid,$data){
  $r=cj_owned($uid,'job',$id);$digest=field_digest($data);$rows=$r[$kind]??[];
  if(isset($rows[$tid])){if(!hash_equals($rows[$tid]['digest'],$digest))throw new RuntimeException('This reconciliation form was already used with different details.');return $r;}
  field_revision($r,$in);cj_accepted($r);if($r['completed'])throw new InvalidArgumentException('Completed records require a reviewed correction.');
  $doc=$r['invoice']??$r['proforma'];if(!$doc||($kind!=='payments'&&!$r['invoice']))throw new InvalidArgumentException('Prepare the relevant payment request or official invoice record first.');
  if($data['currency']!==$r['currency']||$data['date']>cj_today()||$data['date']<$doc['issue_date']&&(!$r['proforma']||$data['date']<$r['proforma']['issue_date']))throw new InvalidArgumentException('The reconciliation date or currency does not match this document.');
  if($kind==='payments'&&$data['withheld']>0&&!$r['invoice'])throw new InvalidArgumentException('Link the official invoice before applying a withholding certificate.');
  if(count($rows)>=80)throw new RuntimeException('Transaction history is full. Retain existing evidence.');
  // Bank statement references cannot be allocated twice, even after a local correction.
  $scope=cj_supplier_scope($r);$bankScope=field_digest([$doc['bank']['name'],$doc['bank']['holder'],preg_replace('/[^A-Za-z0-9]/','',$doc['bank']['account']),$r['currency']]);
  foreach(cj_rows($uid,'job')as$other){
   foreach(['payments','credits','refunds']as$collection)foreach($other[$collection]??[]as$prior){
    $sameScope=$collection==='credits'||$kind==='credits'?cj_supplier_scope($other)===$scope:($prior['bank_scope']??'')===$bankScope;
    if($sameScope&&cj_normal_name($prior['reference'])===cj_normal_name($data['reference']))throw new InvalidArgumentException('This reference is already retained. Review the original allocation.');
    if($data['certificate']!==''&&cj_supplier_scope($other)===$scope&&cj_normal_name($prior['certificate']??'')===cj_normal_name($data['certificate']))throw new InvalidArgumentException('This withholding certificate is already allocated.');
   }
  }
  $fin=cj_financials($r);
  if($kind==='payments'&&$data['amount']+$data['withheld']>$fin['balance'])throw new InvalidArgumentException('Amount exceeds the open balance. Reconcile an overpayment separately.');
  if($kind==='credits'&&$data['amount']>$fin['total']-$fin['credits'])throw new InvalidArgumentException('Credit exceeds the remaining original invoice value.');
  if($kind==='refunds'&&($data['amount']>$fin['received']-$fin['refunded']||$data['amount']>max(0,-$fin['balance'])))throw new InvalidArgumentException('Refund evidence must match an existing credit/overpayment and retained actual receipts.');
  $row=$data+['id'=>$tid,'digest'=>$digest,'at'=>time(),'bank_scope'=>$bankScope,'bank_hash'=>$doc['bank_hash'],'document'=>$doc['id'],'void'=>false];
  if($kind==='payments'){$row['receipt']=cj_receipt_reference($r,$tid);$row['balance_after']=$fin['balance']-$data['amount']-$data['withheld'];$row['received_after']=$fin['received']+$data['amount'];}
  $rows[$tid]=$row;$r[$kind]=$rows;
  return cj_store($uid,$r);
 });
}
function cj_void_transaction(int $uid,string $id,array $in):array{
 field_confirm($in);$kind=field_choice($in['collection']??null,['payments'=>'Payment','credits'=>'Credit','refunds'=>'Refund'],'transaction type');$tid=field_nonce($in['transaction']??null);
 return comm_lock('customjob.'.$uid,function()use($uid,$id,$in,$kind,$tid){
  $r=cj_owned($uid,'job',$id);field_revision($r,$in);$row=$r[$kind][$tid]??null;
  if(!$row||!empty($row['void']))throw new InvalidArgumentException('Select an active retained transaction.');
  if(($in['correction_checked']??null)!=='1')throw new InvalidArgumentException('Confirm the actual correction evidence. This does not reverse a bank transaction or a tax document.');
  $r[$kind][$tid]['void']=true;$r[$kind][$tid]['void_reason']=cj_text($in['reason']??'','Correction evidence and reason',1000);$r[$kind][$tid]['void_at']=time();
  $f=cj_financials($r);if($f['refunded']>$f['received']||$f['credits']>$f['total'])throw new InvalidArgumentException('Review dependent transactions before correcting this entry.');
  if($r['completed']){$r['completion_history'][]=$r['completed'];$r['completed']=null;}
  return cj_store($uid,$r);
 });
}
function cj_complete(int $uid,string $id,array $in):array{
 field_confirm($in);return comm_lock('customjob.'.$uid,function()use($uid,$id,$in){
  $r=cj_owned($uid,'job',$id);field_revision($r,$in);cj_accepted($r);
  if(!$r['invoice']||$r['completed']||cj_financials($r)['balance']!==0)throw new InvalidArgumentException('Link the invoice and reconcile the exact balance before closing the job.');
  $r['completed']=['evidence'=>cj_text($in['evidence']??'','Delivery and client completion evidence',1500),'at'=>time()];return cj_store($uid,$r);
 });
}
/** Identity numbers are segregated from quotes, prices and payment receipts.
 * The full number is accessible only in the explicitly selected private identity document. */
/** Bind disclosure to the exact reviewed contracting party, not the price or scope. */
function cj_party_hash(array $quote,string $role):string{
 if(!in_array($role,['supplier','client'],true))throw new InvalidArgumentException('Choose an identity role.');
 return field_digest([$role,$quote['entity'],$quote[$role]]);
}
function cj_identity_matches(array $r,string $role,array $identity):bool{
 return is_string($identity['party_hash']??null)&&hash_equals(cj_party_hash($r['quote'],$role),$identity['party_hash']);
}
function cj_identity_key(int $uid,string $id,string $role):string{
 if(!in_array($role,['supplier','client'],true))throw new InvalidArgumentException('Choose an identity role.');
 return 'customjob.identity.'.$uid.'.'.field_nonce($id).'.'.$role;
}
function cj_identity(int $uid,string $id,string $role):array{
 cj_owned($uid,'job',$id);$row=comm_get(cj_identity_key($uid,$id,$role));
 if(!$row)return [];if(($row['owner']??null)!==$uid||($row['job']??null)!==$id||($row['role']??null)!==$role)throw new RuntimeException('Identity record unavailable.');return $row;
}
function cj_identity_save(int $uid,string $id,array $in):array{
 field_confirm($in);$role=field_choice($in['role']??null,['supplier'=>'Supplier','client'=>'Client'],'identity role');
 if(($in['necessity_confirm']??null)!=='1')throw new InvalidArgumentException('Confirm that the identity is necessary for a specified legitimate purpose.');
 $type=field_choice($in['identity_type']??null,['ke_id'=>'Kenyan national ID','passport'=>'International passport'],'identity type');
 $number=strtoupper(cj_text($in['number']??'','ID or passport number',30));
 if($type==='ke_id'?!preg_match('/^[0-9]{5,12}$/D',$number):!preg_match('/^[A-Z0-9][A-Z0-9-]{2,29}$/D',$number))throw new InvalidArgumentException('Enter the document number as issued. This is a format check, not government verification.');
 $country=$type==='ke_id'?'Kenya':cj_text($in['country']??'','Passport issuing country',100);
 $purpose=cj_text($in['purpose']??'','Specific identification purpose and lawful basis',1000);
 $until=comm_date($in['retain_until']??null);if($until<cj_today())throw new InvalidArgumentException('Choose a current retention review date.');
 return comm_lock('customjob.'.$uid,function()use($uid,$id,$in,$role,$type,$number,$country,$purpose,$until){
  $r=cj_owned($uid,'job',$id);field_revision($r,$in);$old=cj_identity($uid,$id,$role);$iv=(int)($old['version']??0);
  if(($in['identity_version']??null)!==(string)$iv)throw new InvalidArgumentException('Identity record changed. Reload.');
  // Superseded full identifiers are not kept in ordinary revision history.
  $row=['owner'=>$uid,'job'=>$id,'role'=>$role,'identity_type'=>$type,'number'=>$number,'country'=>$country,'purpose'=>$purpose,'retain_until'=>$until,'party_hash'=>cj_party_hash($r['quote'],$role),'version'=>$iv+1,'updated'=>time(),'revoked'=>false];
  comm_put(cj_identity_key($uid,$id,$role),$row);return $row;
 });
}
function cj_identity_remove(int $uid,string $id,array $in):void{
 field_confirm($in);$role=field_choice($in['role']??null,['supplier'=>'Supplier','client'=>'Client'],'identity role');
 comm_lock('customjob.'.$uid,function()use($uid,$id,$role,$in){
  $r=cj_owned($uid,'job',$id);field_revision($r,$in);$row=cj_identity($uid,$id,$role);
  if(!$row||($in['identity_version']??null)!==(string)$row['version'])throw new InvalidArgumentException('Reload the current identity record.');
  // Retain only non-identifying revocation metadata; no number, country or purpose.
  comm_put(cj_identity_key($uid,$id,$role),['owner'=>$uid,'job'=>$id,'role'=>$role,'version'=>$row['version']+1,'updated'=>time(),'revoked'=>true]);
 });
}

function cj_party_lines(array $q):array{
 $s=$q['supplier'];$c=$q['client'];
 $seller=$s['seller']."\n".$s['address']."\n".$s['email'].($s['pin']!==''?"\nSupplier tax PIN: ".$s['pin']:'');
 $client=$c['name'].($c['address']!==''?"\n".$c['address']:'').($c['email']!==''?"\n".$c['email']:'').($c['pin']!==''?"\nClient tax reference: ".$c['pin']:'');
 return [['heading','Supplier'],['body',$seller],['heading','Bill to'],['body',$client]];
}
function cj_line_rows(array $items,string $currency,bool $card=false):array{
 $lines=[];foreach($items as$i=>$l){
  $body=cj_money($l['rate'],$currency).' / '.cj_units()[$l['unit']];
  if(!$card)$body.=' × '.cj_amount($l['quantity']).' | Discount '.cj_amount($l['discount']).'% | Line amount after discount: '.cj_money($l['net_price'],$currency);
  $lines[]=['heading',($i+1).'. '.$l['description']];$lines[]=['body',$body];
 }return $lines;
}
function cj_money_lines(array $r):array{
 $q=$r['quote'];$c=$q['currency'];$t=$q['totals'];
 return [['heading','Quotation totals'],['body','Price before discounts: '.cj_money($t['base'],$c)."\nDiscounts: ".cj_money($t['discount'],$c)."\nNet before VAT: ".cj_money($t['net'],$c)."\nVAT: ".cj_money($t['vat'],$c)."\nTotal: ".cj_money($t['gross'],$c)],['meta',cj_tax_modes()[$q['tax']].' | Owner-reviewed tax treatment; not a tax determination.']];
}
function cj_bank_lines(int $uid,array $r,array $doc):array{
 if(!cj_current_bank($uid,$r,$doc))return [['heading','Payment instructions on hold'],['body','The saved receiving account is no longer the active reviewed profile. Do not send funds using this document; confirm revised instructions independently with the named supplier.']];
 $b=$doc['bank'];return [['heading','Bank transfer instructions'],['body','Beneficiary: '.$b['holder']."\nBank: ".$b['name']."\nAccount / IBAN: ".$b['account'].($b['branch']!==''?"\nBranch: ".$b['branch']:'').($b['routing']!==''?"\nRouting / branch code: ".$b['routing']:'').($b['swift']!==''?"\nSWIFT / BIC: ".$b['swift']:'')."\nCurrency: ".$r['currency']."\nPayment reference: ".$doc['id']],['meta','Owner-confirmed receiving instructions. Independently verify any request to change bank details.']];
}
function cj_document(int $uid,array $r,string $type,string $transaction=''):array{
 if($r['kind']==='rate'){
  if($type!=='rate')throw new InvalidArgumentException('Choose a rate card.');
  $lines=[['heading',$r['title']],['meta',cj_ref($r,'RATE').' | '.portfolio_label($r).' | '.$r['currency']],['body','Valid '.$r['valid_from'].' to '.$r['valid_until']]];
  $lines=array_merge($lines,cj_line_rows($r['items'],$r['currency'],true),[['heading','Pricing assumptions and terms'],['body',$r['terms']]]);
  return ['lines'=>$lines,'label'=>'Custom job rate card','status'=>$r['archived']?'Archived — historical rates':'Indicative rates — subject to quotation','slug'=>'rate-card'];
 }
 if($type==='kra-worksheet')return cj_kra_worksheet($uid,$r);
 $q=$r['quote'];$c=$q['currency'];
 $lines=[['heading',$q['title']],['meta',cj_ref($r,'Q').' | '.$c]];
 if($type==='receipt'){
  $row=$r['payments'][field_nonce($transaction)]??null;if(!$row)throw new InvalidArgumentException('Choose a retained payment.');
  $lines=[['heading','Payment receipt'],['meta',$row['receipt'].' | Payment date '.$row['date']],['body','Job: '.$q['title']."\nSupplier: ".$q['supplier']['seller']."\nClient: ".$q['client']['name']."\nPaid by: ".$row['payer']."\nOriginal payment request reference: ".$row['document'].(!empty($r['invoice'])?"\nLinked official invoice reference: ".$r['invoice']['external_reference']:'')],['heading','Amount received'],['body',cj_money($row['amount'],$c)."\nBank transaction reference: ".$row['reference']]];
  if($row['withheld']>0)$lines[]=['body','Separate verified withholding certificate amount: '.cj_money($row['withheld'],$c)."\nCertificate reference: ".$row['certificate']."\nWithholding is not cash received."];
  $lines[]=['body','Outstanding balance immediately after this recorded payment: '.cj_money($row['balance_after'],$c)."\nTotal cash recorded at that time: ".cj_money($row['received_after'],$c)];
  $lines[]=['meta','Owner-reconciled commercial payment acknowledgement, not an eTIMS tax invoice. Does not establish independent bank confirmation.'];
  if(!empty($row['void']))$lines[]=['body','VOID — Do not rely on this receipt as evidence of an active payment. Contact the supplier for reconciliation.'];
  return ['lines'=>$lines,'label'=>'Payment receipt','status'=>!empty($row['void'])?'VOID — historical record':'Owner-reconciled payment','slug'=>'payment-receipt'];
 }
 if($type==='statement'){
  cj_accepted($r);$fin=cj_financials($r);$lines=array_merge($lines,cj_party_lines($q),[['heading','Account statement'],['body','Original amount: '.cj_money($fin['total'],$c)."\nCash received: ".cj_money($fin['received'],$c)."\nVerified withholding: ".cj_money($fin['withheld'],$c)."\nCredits: ".cj_money($fin['credits'],$c)."\nRefunds recorded: ".cj_money($fin['refunded'],$c)."\nBalance: ".($fin['balance']<0?'-':'').cj_money(abs($fin['balance']),$c)]]);
  foreach(['payments'=>'Receipt','credits'=>'Credit note','refunds'=>'Refund']as$kind=>$label)foreach($r[$kind]??[]as$row)$lines[]=['body',$label.' | '.$row['date'].' | '.($row['receipt']??$row['reference']).' | '.cj_money($row['amount'],$c).(!empty($row['void'])?' | VOID':'')];
  return ['lines'=>$lines,'label'=>'Account statement','status'=>'Owner-reconciled commercial record','slug'=>'account-statement'];
 }
 if(!in_array($type,['quote','proforma','invoice'],true))throw new InvalidArgumentException('Choose a supported document.');
 $doc=null;$label='Quotation';$status=match($r['quote_state']){'accepted'=>'Accepted quotation (owner-recorded evidence)','ready'=>$q['valid_until']<cj_today()?'Expired quotation':'Prepared quotation','closed'=>'Closed quotation',default=>'DRAFT — not approved'};
 if($type!=='quote'){cj_accepted($r);$doc=$r[$type]??null;if(!$doc)throw new InvalidArgumentException('Prepare this document first.');$label=$type==='invoice'?'Invoice payment summary':'Pro forma payment request';$status=$type==='invoice'?'Accompanies the official invoice — not a tax invoice':'PRO FORMA — not a tax invoice';$lines[]=['meta',$doc['id'].' | Issued '.$doc['issue_date'].' | Due '.$doc['due_date']];if($type==='invoice')$lines[]=['body','Official invoice reference: '.$doc['external_reference'].' ('.$doc['source'].'). Supply the original official invoice separately.'];}
 else $lines[]=['meta','Valid until '.$q['valid_until']];
 $lines=array_merge($lines,cj_party_lines($q),[['heading','Scope and deliverables'],['body',$q['scope']]],cj_line_rows($q['items'],$c),cj_money_lines($r),[['heading','Payment and delivery terms'],['body',$q['terms']]]);
 if($q['exclusions']!=='')$lines=array_merge($lines,[['heading','Exclusions and changes'],['body',$q['exclusions']]]);
 if($doc){
  if(!empty($doc['bank_reissued_at']))$lines[]=['meta','Payment directions revised '.gmdate('Y-m-d',$doc['bank_reissued_at']).'; prior local instructions withdrawn. The official invoice reference is unchanged.'];
  $f=cj_financials($r);$lines[]=['body','Cash received: '.cj_money($f['received'],$c)."\nVerified withholding: ".cj_money($f['withheld'],$c)."\nCredits: ".cj_money($f['credits'],$c)."\nRefunds: ".cj_money($f['refunded'],$c)."\nCurrent balance: ".($f['balance']<0?'-':'').cj_money(abs($f['balance']),$c)];
  if($type==='proforma'&&$r['invoice'])$lines[]=['meta','Historical pro forma — use the linked official invoice and current payment summary. No funds are requested by this pro forma.'];
  elseif($f['balance']>0)$lines=array_merge($lines,cj_bank_lines($uid,$r,$doc));else $lines[]=['meta','No outstanding payment is requested on this document.'];
 }
 return ['lines'=>$lines,'label'=>$label,'status'=>$status,'slug'=>$type==='quote'?'quotation':($type==='invoice'?'invoice-payment-summary':'proforma')];
}
function cj_identity_document(int $uid,array $r,array $in):array{
 field_confirm($in);field_revision($r,$in);if(($in['disclosure_confirm']??null)!=='1')throw new InvalidArgumentException('Confirm this specific full identifier disclosure.');
 $role=field_choice($in['role']??null,['supplier'=>'Supplier','client'=>'Client'],'identity role');$row=cj_identity($uid,$r['id'],$role);
 if(!$row||!empty($row['revoked'])||$row['retain_until']<cj_today()||($in['identity_version']??null)!==(string)$row['version']||!cj_identity_matches($r,$role,$row))throw new InvalidArgumentException('The identifier is unavailable, due for retention review or not bound to the current contracting party.');
 $name=$role==='supplier'?$r['quote']['supplier']['seller']:$r['quote']['client']['name'];
 $lines=[['heading','Restricted identity annex'],['meta',$r['title'].' | '.cj_ref($r,'Q')],['body',ucfirst($role).': '.$name."\n".($row['identity_type']==='ke_id'?'Kenyan national ID':'Passport').': '.$row['number']."\nIssuing country: ".$row['country']],['body','Specified purpose: '.$row['purpose']."\nRetention review date: ".$row['retain_until']],['meta','Restricted personal data. Use only for the stated purpose. This is a private recorded identifier, not an official identity certificate or verification.']];
 $selected=$in['identity_document']??'annex';
 if(!is_string($selected))throw new InvalidArgumentException('Choose a restricted document.');
 if($selected==='annex')return wn_document_output($lines,'Restricted identity annex','CONFIDENTIAL — restricted disclosure','docx');
 $transaction='';if(str_starts_with($selected,'receipt:')){$transaction=substr($selected,8);$selected='receipt';}
 if(!in_array($selected,['quote','proforma','invoice','receipt'],true))throw new InvalidArgumentException('Choose an available commercial document.');
 $d=cj_document($uid,$r,$selected,$transaction);
 return wn_document_output(array_merge($d['lines'],$lines),$d['label'].' with restricted identity annex','CONFIDENTIAL — '.$d['status'],'docx');
}
function cj_dispatch(string $path):bool{
 if(!in_array($path,['/write/jobs','/write/jobs/output','/write/jobs/identity-output'],true))return false;
 require_auth();private_response_headers();journeys_method($path==='/write/jobs'?['GET','HEAD','POST']:($path==='/write/jobs/output'?['GET','HEAD']:['POST']));
 $uid=(int)current_user()['id'];if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);return true;}
 $kind=($_GET['kind']??'job')==='rate'?'rate':'job';$r=null;$error='';
 try{if(isset($_GET['id']))$r=cj_owned($uid,$kind,field_nonce($_GET['id']));}catch(Throwable){not_found();return true;}
 if($path!=='/write/jobs'){
  try{
   if(!$r)throw new InvalidArgumentException('Choose a saved record.');
   if($path==='/write/jobs/identity-output'){
    verify_csrf();if($kind!=='job')throw new InvalidArgumentException('Choose a job.');
    $out=comm_lock('customjob.'.$uid,fn()=>cj_identity_document($uid,cj_owned($uid,'job',$r['id']),$_POST));wn_document_serve($out,'restricted-identity-annex');
   }else{
    $version=$_GET['version']??null;$format=$_GET['format']??null;$type=$_GET['type']??null;$transaction=$_GET['transaction']??'';
    if(!is_string($version)||$version!==(string)$r['version']||!is_string($format)||!is_string($type)||!is_string($transaction))throw new InvalidArgumentException('Reload the current document.');
    if($format==='pdf'&&!journeys_rate_limit('private-native-pdf',(string)$uid,30,3600))throw new RuntimeException('PDF export limit reached.');
    $d=cj_document($uid,$r,$type,$transaction);wn_document_serve(wn_document_output($d['lines'],$d['label'],$d['status'],$format),$d['slug']);
   }
  }catch(Throwable){http_response_code(409);header('Content-Type: text/plain; charset=UTF-8');echo 'The current private commercial document is unavailable. Reload and review the record.';}return true;
 }
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??null;$id=$r['id']??'';
  if($action==='profile'){cj_profile_save($uid,$_POST);flash('success','Supplier profile saved privately. No payment or provider action was made.');redirect(url('/write/jobs#supplier-profiles'));}
  elseif($action==='kra-review'){cj_kra_save($uid,$_POST);flash('success','Owner-recorded KRA readiness saved. No government login, API call or tax submission was made.');redirect(url('/write/jobs#kra-services'));}
  elseif($action==='rate-create'){$kind='rate';$r=cj_rate_create($uid,$_POST);}
  elseif($action==='rate-archive'&&$kind==='rate'&&$r)$r=cj_rate_archive($uid,$id,$_POST);
  elseif($action==='job-create'){$kind='job';$r=cj_job_create($uid,$_POST);}
  elseif($kind==='job'&&$r){
   if($action==='quote-revise')$r=cj_quote_revise($uid,$id,$_POST);
   elseif(in_array($action,['ready','accept','decline'],true))$r=cj_quote_decision($uid,$id,$_POST,$action);
   elseif(in_array($action,['proforma','invoice'],true))$r=cj_invoice_prepare($uid,$id,$_POST,$action);
   elseif(in_array($action,['kra-prepare','kra-start','kra-hold','kra-reopen','kra-withdraw','kra-bind-solution'],true))$r=cj_kra_intent_update($uid,$id,$_POST,$action);
   elseif($action==='bank-reissue')$r=cj_reissue_bank($uid,$id,$_POST);
   elseif(in_array($action,['payments','credits','refunds'],true))$r=cj_transaction_add($uid,$id,$_POST,$action);
   elseif($action==='void')$r=cj_void_transaction($uid,$id,$_POST);
   elseif($action==='complete')$r=cj_complete($uid,$id,$_POST);
   elseif($action==='identity'){cj_identity_save($uid,$id,$_POST);}
   elseif($action==='identity-remove'){cj_identity_remove($uid,$id,$_POST);}
   else throw new InvalidArgumentException('Choose a supported private action.');
  }else throw new InvalidArgumentException('Choose a saved commercial record.');
  flash('success','Private commercial record saved. No payment, tax submission or message was initiated.');redirect(url('/write/jobs?kind='.$kind.'&id='.$r['id']));
 }catch(InvalidArgumentException $e){$error=$e->getMessage();}catch(Throwable){$error='The requested update could not be confirmed. Reload and review existing evidence before retrying.';}}
 $rates=cj_rows($uid,'rate');$jobs=cj_rows($uid,'job');$profiles=cj_profiles($uid);$identities=[];$currentProfile=[];
 if($r&&$kind==='job'){foreach(['supplier','client']as$role)$identities[$role]=cj_identity($uid,$r['id'],$role);$currentProfile=cj_profile($uid,$r['entity'],$r['currency']);}
 $newRate=null;if(!$r&&isset($_GET['rate']))try{$newRate=cj_owned($uid,'rate',field_nonce($_GET['rate']));if($newRate['archived']||$newRate['valid_from']>cj_today()||$newRate['valid_until']<cj_today())$newRate=null;}catch(Throwable){}
 render_write('custom_jobs',['writeTitle'=>'Jobs, quotations & invoices','cjRecord'=>$r,'cjKind'=>$kind,'cjRates'=>$rates,'cjJobs'=>$jobs,'cjProfiles'=>$profiles,'cjIdentities'=>$identities,'cjProfile'=>$currentProfile,'cjNewRate'=>$newRate,'cjError'=>$error,'cjUid'=>$uid]);return true;
}
