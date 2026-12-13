<?php
declare(strict_types=1);

/** Read-only, bounded transaction search. No arbitrary URLs, payer details,
 * accounting entries or settlement inference. */
function wn_paypal_report_time(mixed $value):DateTimeImmutable{
 if(!is_string($value)||!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?(?:Z|[+-][0-9]{2}:[0-9]{2})$/D',$value))throw new RuntimeException('Invalid provider timestamp.');
 try{$d=new DateTimeImmutable($value);}catch(Throwable){throw new RuntimeException('Invalid provider timestamp.');}
 $errors=DateTimeImmutable::getLastErrors();if(is_array($errors)&&($errors['warning_count']||$errors['error_count']))throw new RuntimeException('Invalid provider timestamp.');
 return $d;
}
function wn_paypal_report_plan(array $period,array $in,?string $today=null):array{
 if(($period['entity']??null)!=='personal'||!in_array($period['currency']??null,['USD','EUR','GBP'],true))throw new InvalidArgumentException('Use the exact personal reporting context in USD, EUR or GBP.');
 if(($in['paypal_read_confirm']??null)!=='1'||($in['paypal_storage_confirm']??null)!=='1')throw new InvalidArgumentException('Confirm the specific read and private retention separately.');
 $account=$in['paypal_account']??null;if(!is_string($account)||!preg_match('/^[A-Za-z0-9_]{1,24}$/D',$account))throw new InvalidArgumentException('Enter the exact independently verified PayPal merchant account ID, not an email or credential.');
 $dates=[];$zone=new DateTimeZone('UTC');
 foreach(['paypal_from','paypal_through']as$key){
  $s=$in[$key]??null;$d=is_string($s)&&preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D',$s)?DateTimeImmutable::createFromFormat('!Y-m-d',$s,$zone):false;
  if(!$d||$d->format('Y-m-d')!==$s||substr($s,0,7)!==$period['month'])throw new InvalidArgumentException('Select dates within the exact reporting month.');
  $dates[]=$d;
 }
 [$from,$through]=$dates;$today=$today??gmdate('Y-m-d');
 if($through<$from||$through->format('Y-m-d')>=$today||$from->diff($through)->days>30)throw new InvalidArgumentException('Select up to 31 completed UTC days in the selected month.');
 return ['account'=>$account,'currency'=>$period['currency'],'from'=>$from->format('Y-m-d'),'through'=>$through->format('Y-m-d'),'start'=>$from->format('Y-m-d\T00:00:00\Z'),'end'=>$through->format('Y-m-d\T23:59:59.999\Z')];
}
function wn_paypal_report_path(array $plan,int $page):string{
 if($page<1||$page>3)throw new InvalidArgumentException('Select a shorter interval with at most 300 entries.');
 return '/v1/reporting/transactions?'.http_build_query(['start_date'=>$plan['start'],'end_date'=>$plan['end'],'currency_code'=>$plan['currency'],'fields'=>'transaction_info','balance_affecting_records_only'=>'Y','page_size'=>100,'page'=>$page],'','&',PHP_QUERY_RFC3986);
}
function wn_paypal_report_minor(mixed $money,string $currency):int{
 if(!is_array($money)||($money['currency_code']??null)!==$currency||!is_string($money['value']??null)||!preg_match('/^-?(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D',$money['value']))throw new RuntimeException('Unrecognised transaction amount or currency.');
 $v=$money['value'];$negative=str_starts_with($v,'-');[$whole,$decimal]=array_pad(explode('.',$negative?substr($v,1):$v,2),2,'');
 $n=(int)$whole*100+(int)str_pad($decimal,2,'0');return $negative?-$n:$n;
}
function wn_paypal_report_row(array $data,array $plan):array{
 $i=$data['transaction_info']??null;if(!is_array($i))throw new RuntimeException('Missing transaction information.');
 $id=$i['transaction_id']??null;$event=$i['transaction_event_code']??null;$status=$i['transaction_status']??null;
 if(!is_string($id)||!preg_match('/^[A-Za-z0-9_]{1,24}$/D',$id)||!is_string($event)||!preg_match('/^T[0-9]{4}$/D',$event)||!in_array($status,['D','P','S','V'],true))throw new RuntimeException('Unknown transaction identity, event or status. No partial report retained.');
 $started=wn_paypal_report_time($i['transaction_initiation_date']??null);$updated=wn_paypal_report_time($i['transaction_updated_date']??null);
 $ref=$i['paypal_reference_id']??null;$type=$i['paypal_reference_id_type']??null;
 if($ref!==null&&(!is_string($ref)||!preg_match('/^[A-Za-z0-9_-]{1,24}$/D',$ref)))throw new RuntimeException('Invalid related transaction reference.');
 if($type!==null&&!in_array($type,['ODR','TXN','SUB','PAP'],true))throw new RuntimeException('Unrecognised reference type.');
 return ['transaction'=>$id,'event'=>$event,'status'=>$status,'initiated'=>$started->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),'updated'=>$updated->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),'reference'=>$ref,'reference_type'=>$type,'gross'=>wn_paypal_report_minor($i['transaction_amount']??null,$plan['currency']),'fee'=>array_key_exists('fee_amount',$i)?wn_paypal_report_minor($i['fee_amount'],$plan['currency']):null];
}
function wn_paypal_report_collect(array $plan,callable $fetch):array{
 $rows=[];$fingerprints=[];$pages=null;$total=null;$refresh=null;
 for($page=1;$page<=($pages??1);$page++){
  $res=$fetch(wn_paypal_report_path($plan,$page));
  if(!is_array($res)||($res['account_number']??null)!==$plan['account']||($res['page']??null)!==$page||!is_int($res['total_pages']??null)||!is_int($res['total_items']??null)||!is_array($res['transaction_details']??null)||!array_is_list($res['transaction_details']))throw new RuntimeException('The response does not confirm the exact account and page.');
  if(wn_paypal_report_time($res['start_date']??null)!=wn_paypal_report_time($plan['start'])||wn_paypal_report_time($res['end_date']??null)!=wn_paypal_report_time($plan['end']))throw new RuntimeException('The response interval differs from the request.');
  $at=wn_paypal_report_time($res['last_refreshed_datetime']??null)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
  if($at<wn_paypal_report_time($plan['end'])->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'))throw new RuntimeException('The provider has not refreshed through the requested interval.');
  if($pages===null){$pages=$res['total_pages'];$total=$res['total_items'];$refresh=$at;
   if($pages<0||$pages>3||$total<0||$total>300||($total===0&&!in_array($pages,[0,1],true))||($total>0&&$pages!==intdiv($total+99,100)))throw new RuntimeException('Report exceeds the bounded read or has inconsistent page counts. Select a shorter interval.');
  }elseif($pages!==$res['total_pages']||$total!==$res['total_items']||$refresh!==$at)throw new RuntimeException('The report changed during pagination. No partial report retained; review and request again.');
  $expected=max(0,min(100,$total-($page-1)*100));
  if(count($res['transaction_details'])!==$expected)throw new RuntimeException('Incomplete provider page.');
  foreach($res['transaction_details']as$data){
   if(!is_array($data))throw new RuntimeException('Invalid provider record.');
   $row=wn_paypal_report_row($data,$plan);$hash=hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
   if(isset($fingerprints[$hash]))throw new RuntimeException('Repeated indistinguishable provider row; reconcile rather than silently deduplicating.');
   $fingerprints[$hash]=true;$rows[]=$row;
  }
 }
 if(count($rows)!==$total)throw new RuntimeException('Incomplete report.');
 return ['from'=>$plan['from'],'through'=>$plan['through'],'currency'=>$plan['currency'],'account_fingerprint'=>hash('sha256',$plan['account']),'refreshed'=>$refresh,'rows'=>$rows,'count'=>count($rows)];
}
function wn_paypal_report_transport(string $token,string $path):array{
 if(!preg_match('~^/v1/reporting/transactions\?start_date=[0-9TZ%:-]+&end_date=[0-9TZ%.:-]+&currency_code=(USD|EUR|GBP)&fields=transaction_info&balance_affecting_records_only=Y&page_size=100&page=[123]$~D',$path)||$token===''||preg_match('/\s/',$token))throw new InvalidArgumentException('Unsupported report request.');
 $ch=curl_init('https://api-m.paypal.com'.$path);if($ch===false)throw new RuntimeException('Reporting transport unavailable.');
 $raw='';try{
  curl_setopt_array($ch,[CURLOPT_HTTPGET=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json','PayPal-Enforce-ISO8601-Format: true'],CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSLVERSION=>CURL_SSLVERSION_TLSv1_2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_PROXY=>'',CURLOPT_WRITEFUNCTION=>static function($h,string $chunk)use(&$raw):int{if(strlen($raw)+strlen($chunk)>1048576)return 0;$raw.=$chunk;return strlen($chunk);}]);
  if(curl_exec($ch)===false)throw new RuntimeException('Reporting request was incomplete.');
  $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
  if($status!==200)throw new RuntimeException('PayPal reporting unavailable (HTTP '.$status.'). Verify Transaction Search permission. No automatic retry.');
  $res=json_decode($raw,true,64,JSON_THROW_ON_ERROR);if(!is_array($res))throw new RuntimeException('Invalid report response.');return $res;
 }finally{curl_close($ch);}
}
