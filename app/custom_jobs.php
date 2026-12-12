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
 $r=cj_profile($uid,$entity,$currency);if(!$r||empty($r['active'])||!hash_equals((string)($r['bank_hash']??''),cj_bank_fingerprint($r)))throw new InvalidArgumentException('Activate the reviewed supplier and receiving bank profile for this organisation and currency first.');return $r;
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
  $amount=cj_round($rate*$quantity,100);$discountAmount=cj_round($amount*$discount,10000);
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
   $date=comm_date($in['accepted_date']??null);if($date>cj_today()||$date>=$r['quote']['valid_until']&&$date>$r['quote']['valid_until']||$date<gmdate('Y-m-d',$r['ready_at']))throw new InvalidArgumentException('Record the actual acceptance date during the quotation validity.');
   $r['accepted']=['hash'=>cj_quote_hash($r),'date'=>$date,'evidence'=>cj_text($in['evidence']??'','Client acceptance evidence',1000),'at'=>time()];$r['quote_state']='accepted';
  }elseif($action==='decline'){
   if(!in_array($r['quote_state'],['draft','ready'],true))throw new InvalidArgumentException('An accepted quote cannot be withdrawn here.');
   $r['quote_state']='closed';$r['closed_reason']=cj_text($in['reason']??'','Closure reason',500);
  }else throw new InvalidArgumentException('Choose a supported quotation action.');
  return cj_store($uid,$r);
 });
}
