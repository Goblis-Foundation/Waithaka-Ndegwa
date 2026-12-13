<?php
declare(strict_types=1);

/** Owner-only, version-bound accounting review extracts, not journal postings.
 * Integer amounts in the retained record are rendered as exact major-unit
 * decimal numbers. All other cells are text, protected from CSV formula injection. */
function finplan_export_types():array{
 return ['summary'=>'Period summary','budget'=>'Budget and observed movements by category','cash'=>'Retained cash observations (including voided)','staged'=>'Staged statement lines (not additional cash)','statements'=>'Statement comparisons','payouts'=>'Provider payout evidence','receipts'=>'Commercial receipt evidence links','paypal'=>'PayPal transaction report snapshots','timing'=>'Dated cash scenario results','timing-events'=>'Dated cash assumptions and source status','journals'=>'Local journal lines','trial'=>'Posted journal movement trial balance'];
}
function finplan_export_cell(mixed $v):string{
 if($v===null)return '';
 if(is_int($v))return finplan_decimal($v);
 if(!is_string($v))throw new RuntimeException('Unexpected export cell.');
 // Keep typed amounts numeric. Untrusted descriptions/references stay text,
 // including whitespace/control-prefixed and full-width formula initiators.
 if(preg_match('/^(?:[\s\p{Z}\p{Cf}]*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]|[\t\r\n])/u',$v)!==0)return "'".$v;
 return $v;
}
function finplan_export_csv(array $headers,array $rows):string{
 $stream=fopen('php://temp/maxmemory:2097152','w+b');if($stream===false)throw new RuntimeException('Export unavailable.');
 try{
  if(fputcsv($stream,$headers,',','"','',"\r\n")===false)throw new RuntimeException('Export header failed.');
  foreach($rows as$row){if(count($row)!==count($headers)||fputcsv($stream,array_map('finplan_export_cell',$row),',','"','',"\r\n")===false)throw new RuntimeException('Export row failed.');}
  if(ftell($stream)>4194304||!rewind($stream))throw new RuntimeException('Export exceeds the private download limit.');
  $body=stream_get_contents($stream);if(!is_string($body))throw new RuntimeException('Export unavailable.');return $body;
 }finally{fclose($stream);}
}
function finplan_export_source(array $source):array{
 return [$source['id']??null,isset($source['revision'])?(string)$source['revision']:null,$source['sha256']??null];
}
function finplan_export_data(int $uid,array $r,string $type):array{
 if(!in_array($type,['chart','ledger','open-items','open-allocations','control-accounts','control-unallocated'],true)&&!isset(finplan_export_types()[$type]))throw new InvalidArgumentException('Choose a supported review extract.');
 $base=['wa-finance-review-v1',$r['entity'],$r['currency'],$r['month'],(string)$r['version'],$r['archived']?'archived':'active',gmdate('Y-m-d\TH:i:s\Z')];
 $headers=[];$rows=[];$statuses=[];
 foreach($r['entries']as$e)$statuses[$e['id']]=finplan_source_status($uid,$r,$e);
 switch($type){
 case 'summary':
  $headers=['budget_reviewed','opening_reviewed_balance','planned_in','planned_out','planned_net','observed_in','observed_out','observed_net','planned_closing_scenario','opening_plus_observations','observations_active','observations_voided','coverage'];
  $s=finplan_summary($r);$active=count(array_filter($r['entries'],static fn($e)=>$e['state']==='observed'));
  $rows[]=[!empty($r['budget_reviewed'])?'yes':'no',$r['opening'],$r['budget_reviewed']?$s['planned_in']:null,$r['budget_reviewed']?$s['planned_out']:null,$r['budget_reviewed']?$s['planned_net']:null,$s['observed_in'],$s['observed_out'],$s['observed_net'],$s['planned_closing'],$s['recorded_balance'],(string)$active,(string)(count($r['entries'])-$active),'Partial owner-retained records; not bank-confirmed balances or statutory accounts'];
  break;
 case 'budget':
  $headers=['category','budget_reviewed','planned_in','observed_in','planned_out','observed_out','outflow_variance'];
  $s=finplan_summary($r);
  foreach(finplan_categories()as$key=>$label)$rows[]=[$label,$r['budget_reviewed']?'yes':'no',$r['budget_reviewed']?$r['budget']['in'][$key]:null,$s['actual']['in'][$key],$r['budget_reviewed']?$r['budget']['out'][$key]:null,$s['actual']['out'][$key],$r['budget_reviewed']?$r['budget']['out'][$key]-$s['actual']['out'][$key]:null];
  break;
 case 'cash':
  $headers=['observation_id','date','account_label','movement_reference','description','category','direction','amount','state','included_in_observed_totals','source_id','source_revision','source_sha256','source_review_status_at_export','correction_count'];
  foreach($r['entries']as$e)$rows[]=array_merge([$e['id'],$e['date'],$e['account_alias'],$e['reference'],$e['description'],finplan_categories()[$e['category']]??$e['category'],$e['direction'],$e['amount'],$e['state'],$e['state']==='observed'?'yes':'no'],finplan_export_source($e['source']),[$statuses[$e['id']]??'source unavailable',(string)count($e['corrections'])]);
  break;
 case 'staged':
  $headers=['import_id','line_id','source_line','account_label','date','reference','description','direction','amount','local_match_status','observation_id','source_id','source_revision','source_sha256','source_review_status_at_export','coverage'];
  foreach($r['imports']??[]as$b){$sourceStatus=finplan_source_status($uid,$r,$b);foreach($b['rows']as$e){$m=finplan_import_match($r,$e);$rows[]=array_merge([$b['id'],$e['id'],(string)$e['line'],$b['account_alias'],$e['date'],$e['reference'],$e['description'],$e['direction'],$e['amount'],$m['state'],$m['entry']['id']??null],finplan_export_source($b['source']),[$sourceStatus,'Staged evidence; overlapping imports are not additive']);}}
  break;
 case 'statements':
  $headers=['comparison_id','account_label','from','through','statement_opening','statement_in','statement_out','statement_closing','observed_in_at_review','observed_out_at_review','statement_arithmetic_difference','in_difference','out_difference','closing_difference','owner_line_review','status_at_export','source_id','source_revision','source_sha256','prior_review_count'];
  foreach($r['statements']??[]as$s){$d=finplan_statement_differences($s);$rows[]=array_merge([$s['id'],$s['account_alias'],$s['from'],$s['through'],$s['opening'],$s['in'],$s['out'],$s['closing'],$s['observations']['in'],$s['observations']['out'],$d['statement_arithmetic'],$d['in'],$d['out'],$d['closing'],$s['lines_reviewed']?'yes':'no',finplan_statement_status($uid,$r,$s,$statuses)],finplan_export_source($s['source']),[(string)count($s['history'])]);}
  break;
 case 'payouts':
  $headers=['payout_id','provider','merchant_label','payout_reference','gross','fees','refunds','adjustment','expected_net','bank_credit','difference','bank_account_label','bank_date','bank_reference','status_at_export','advice_source_id','advice_source_revision','advice_source_sha256','bank_source_id','bank_source_revision','bank_source_sha256','prior_review_count'];
  foreach($r['payouts']??[]as$p)$rows[]=array_merge([$p['id'],$p['provider'],$p['merchant_alias'],$p['reference'],$p['gross'],$p['fees'],$p['refunds'],$p['adjustment'],$p['expected_net'],$p['bank_amount'],$p['difference'],$p['bank_alias'],$p['bank_date'],$p['bank_reference'],finplan_payout_status($uid,$r,$p)],finplan_export_source($p['source']),finplan_export_source($p['bank_source']),[(string)count($p['history'])]);
  break;
 case 'receipts':
  $headers=['link_id','commercial_job_id','receipt_reference','import_id','line_id','movement_date','movement_reference','amount','status_at_export','source_id','source_revision','source_sha256','coverage'];
  $jobs=cj_rows($uid,'job');foreach($r['receipt_links']??[]as$l){$row=$r['imports'][$l['import']]['rows'][$l['row']]??[];$rows[]=array_merge([$l['id'],$l['job'],$l['receipt'],$l['import'],$l['row'],$row['date']??null,$row['reference']??null,$row['amount']??null,finplan_receipt_status($uid,$r,$l,$jobs)],finplan_export_source($l['source']),['Evidence link only; no new receipt or settlement']);}
  break;
 case 'timing':
  $headers=['scenario_digest','start','end','opening_source_id','opening_source_revision','opening_source_sha256','historical_start','scenario_status','date','opening','expected_out','expected_in','after_outflows_before_inflows','closing','qualification'];
  $p=$r['timing']??null;$timed=finplan_timing_view($uid,$r);
  if($p&&$timed)foreach($timed['result']['rows']as$day)$rows[]=array_merge([$p['digest'],$p['start'],$p['end']],finplan_export_source($p['source']),[$timed['historical']?'yes':'no',$timed['result']['blocked']?'Evidence changed or period archived; projections withheld':'Reviewed assumptions only',$day['date'],$day['opening'],$day['out'],$day['in'],$day['before_inflows'],$day['closing'],'Expected movements, not actual bank cash; scenarios are not additive']);
  break;
 case 'timing-events':
  $headers=['scenario_digest','event_id','kind','reference','title','expected_date','direction','expected_amount','state','review_status_at_export','source_id','source_revision','source_sha256','linked_commitment_id','linked_commitment_revision','linked_invoice_id','linked_invoice_revision','invoice_balance_at_review','basis','revision_count'];
  $p=$r['timing']??null;$timed=finplan_timing_view($uid,$r);
  if($p&&$timed)foreach($p['items']as$i)$rows[]=array_merge([$p['digest'],$i['id'],$i['kind'],$i['reference'],$i['title'],$i['date'],$i['direction'],$i['amount'],$i['state'],$timed['statuses'][$i['id']]],finplan_export_source($i['source']??[]),[$i['commitment']['id']??null,isset($i['commitment']['revision'])?(string)$i['commitment']['revision']:null,$i['invoice']['id']??null,isset($i['invoice']['revision'])?(string)$i['invoice']['revision']:null,$i['invoice']['balance']??null,$i['basis'],(string)count($i['history'])]);
  break;
 case 'chart':
  $headers=['chart_revision','code','name','classification','account_revision','source_id','source_revision','source_sha256','source_review_status_at_export','classification_basis','prior_review_count'];
  $chart=finbook_chart($uid,$r);foreach($chart['accounts']as$a)$rows[]=array_merge([(string)$chart['version'],$a['code'],$a['name'],$a['type'],(string)$a['chart_revision']],finplan_export_source($a['source']),[finplan_source_status($uid,$r,$a),$a['basis'],(string)count($a['review_history'])]);
  break;
 case 'journals':
  $headers=['journal_id','reference','date','kind','description','state','included_in_posted_movements','reversal_of','reversal_original_period','reversal_original_month','reversal_original_digest','reversal_original_close_digest','account_code','account_name','account_classification','debit','credit','source_id','source_revision','source_sha256','source_review_status_at_export','basis','posting_basis','account_review_revision_at_posting','account_review_source_id_at_posting','account_review_status_at_export'];
  $chart=finbook_chart($uid,$r);foreach($r['journals']??[]as$j){finbook_validate($chart,$j);$status=finplan_source_status($uid,$r,$j);foreach($j['lines']as$l){$review=$j['posted_account_reviews']['a:'.$l['code']]??null;$rows[]=array_merge([$j['id'],$j['reference'],$j['date'],$j['kind'],$j['description'],$j['state'],$j['state']==='posted'?'yes':'no',$j['reversal_of'],$j['reversal_source']['period']??null,$j['reversal_source']['month']??null,$j['reversal_source']['journal_digest']??null,$j['reversal_source']['close_digest']??null,$l['code'],$l['name'],$l['type'],$l['debit'],$l['credit']],finplan_export_source($j['source']),[$status,$j['basis'],$j['posting_basis']??null,$review?(string)$review['chart_revision']:null,$review['source']['id']??null,$review?finplan_source_status($uid,$r,$review):null]);}}
  break;
 case 'control-accounts':
  $headers=['as_of','scope_review_digest','report_status','ledger_coverage','account_code','account_name','kind','selected','ledger_balance','recognized','allocated','outstanding','difference','migration_opening','unallocated_increase','unallocated_decrease','bridge_residual','flagged_item_count','flagged_outstanding','account_status','scope_warnings','ledger_warning_count'];
  $control=fincontrol_report($uid,$r);
  foreach($control['accounts']as$c)$rows[]=[$control['asof'],$control['selection_digest'],$control['status'],$control['ledger_reason'],$c['code'],$c['name'],$c['kind'],$c['selected']?'yes':'no',$c['ledger_balance'],$c['recognized'],$c['allocated'],$c['outstanding'],$c['difference'],$c['initial'],$c['unallocated_increase'],$c['unallocated_decrease'],$c['bridge_residual'],(string)$c['flagged_items'],$c['flagged'],$c['status'],implode('; ',$control['scope_warnings']),(string)count($control['ledger_warnings'])];
  if(!$rows)$rows[]=[$control['asof'],$control['selection_digest'],$control['status'],$control['ledger_reason'],null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,implode('; ',$control['scope_warnings']),(string)count($control['ledger_warnings'])];
  break;
 case 'control-unallocated':
  $headers=['as_of','scope_review_digest','account_code','kind','journal_id','period_id','reference','date','normal_balance_increase','normal_balance_decrease','reversal','qualification'];
  $control=fincontrol_report($uid,$r);foreach($control['accounts']as$c)foreach($c['unallocated_lines']as$l)$rows[]=[$control['asof'],$control['selection_digest'],$c['code'],$c['kind'],$l['journal'],$l['period'],$l['reference'],$l['date'],$l['increase'],$l['decrease'],$l['reversal']?'yes':'no','Unallocated local posted line; review separately'];
  break;
 case 'open-items':
  $headers=['as_of','kind','item_id','party_label','obligation_reference','original_date','due_date','account_code','original_amount','allocated_amount','outstanding_amount','age_bucket','review_warnings','journal_id','source_id','source_revision','source_sha256','coverage'];
  $open=finar_report($uid,$r);foreach($open['items']as$i)$rows[]=array_merge([$open['asof'],$i['kind'],$i['id'],$i['party'],$i['reference'],$i['date'],$i['due'],$i['code'],$i['amount'],$i['allocated'],$i['outstanding'],$i['warnings']?'review':$i['bucket'],implode('; ',$i['warnings']),$i['journal']],finplan_export_source($i['source']),[$open['coverage']]);
  break;
 case 'open-allocations':
  $headers=['as_of','item_id','obligation_reference','allocation_id','date','account_code','allocated_amount','settlement_journal_id','settlement_period_id','review_warnings','source_id','source_revision','source_sha256','coverage'];
  $open=finar_report($uid,$r);foreach($open['items']as$i)foreach($i['allocations']as$a)$rows[]=array_merge([$open['asof'],$i['id'],$i['reference'],$a['id'],$a['date'],$a['code'],$a['amount'],$a['journal'],$a['period'],implode('; ',$a['warnings'])],finplan_export_source($a['source']),[$open['coverage']]);
  break;
 case 'ledger':
  $headers=['opening_month','opening_digest','previous_close_digest','ledger_state','account_code','account_name','classification','initial_net_debit','prior_posted_net','opening_net_debit','period_debit','period_credit','closing_net_debit','source_warning_count','qualification'];
  $ledger=finledger_build($uid,$r,finbook_chart($uid,$r));
  if(!$ledger['ready'])throw new InvalidArgumentException('Cumulative ledger coverage is incomplete.');
  foreach($ledger['accounts']as$a)$rows[]=[$ledger['opening_month'],$ledger['opening_digest'],$ledger['previous_close'],$ledger['reason'],$a['code'],$a['name'],$a['type'],$a['initial'],$a['prior_net'],$a['opening'],$a['period_debit'],$a['period_credit'],$a['closing'],(string)count($ledger['warnings']),'Reviewed local cumulative ledger; not certified financial statements or bank balances'];
  break;
 case 'trial':
  $headers=['account_code','account_name','classification','posted_debits','posted_credits','net_debit_minus_credit','posted_journal_count','source_warning_count','qualification'];
  $trial=finbook_trial($uid,$r,finbook_chart($uid,$r));foreach($trial['accounts']as$a)$rows[]=[$a['code'],$a['name'],$a['type'],$a['debit'],$a['credit'],$a['net'],(string)$trial['posted'],(string)count($trial['warnings']),'Posted period movements only; not accumulated balances or statutory accounts'];
  $rows[]=['TOTAL','Total posted period movements','',$trial['debit'],$trial['credit'],$trial['debit']-$trial['credit'],(string)$trial['posted'],(string)count($trial['warnings']),'Grand total of posted period movements; not accumulated balances or statutory accounts'];
  break;
 case 'paypal':
  $headers=['report_id','from','through','provider_refreshed_utc','retained_at_utc','connection_status_at_export','transaction_id','event_code','provider_status','initiated_utc','updated_utc','related_reference','related_reference_type','gross_signed','fee_signed','coverage'];
  foreach($r['paypal_reports']??[]as$p){$connection=hash_equals($p['connection'],paypal_connection_fingerprint())?'same saved connection fingerprint':'historical connection';foreach($p['rows']as$e)$rows[]=[$p['id'],$p['from'],$p['through'],$p['refreshed'],gmdate('Y-m-d\TH:i:s\Z',$p['at']),$connection,$e['transaction'],$e['event'],$e['status'],$e['initiated'],$e['updated'],$e['reference'],$e['reference_type'],$e['gross'],$e['fee'],'Provider activity; overlapping snapshots are not additive and do not verify bank settlement'];}
  break;
 }
 return ['headers'=>array_merge(['schema','entity','currency','period','period_revision','period_state','exported_at_utc'],$headers),'rows'=>array_map(static fn($row)=>array_merge($base,$row),$rows)];
}
function finplan_export_response(int $uid,?array $r,array $query):void{
 if(!$r||!is_string($query['export']??null)||!is_string($query['version']??null)||$query['version']!==(string)$r['version'])throw new InvalidArgumentException('Reload the exact current reporting period.');
 if($query['export']==='chart'&&($query['chart_version']??null)!==(string)finbook_chart($uid,$r)['version'])throw new InvalidArgumentException('Reload the exact current chart.');
 if($query['export']==='ledger'){ $ledger=finledger_build($uid,$r,finbook_chart($uid,$r));if(!$ledger['ready']||!is_string($query['ledger_snapshot']??null)||!hash_equals(finledger_snapshot($ledger),$query['ledger_snapshot']))throw new InvalidArgumentException('Reload the exact current cumulative ledger.');}
 if(in_array($query['export'],['open-items','open-allocations'],true)&&(!is_string($query['open_snapshot']??null)||!hash_equals(field_digest(finar_report($uid,$r)),$query['open_snapshot'])))throw new InvalidArgumentException('Reload the exact current open-item report.');
 if(in_array($query['export'],['control-accounts','control-unallocated'],true)&&(!is_string($query['control_snapshot']??null)||!hash_equals(field_digest(fincontrol_report($uid,$r)),$query['control_snapshot'])))throw new InvalidArgumentException('Reload the exact current control-account reconciliation.');
 if($query['export']==='ledger-history'){
  $history=finhistory_report($uid,$r,finbook_code($query['ledger_account']??null),finhistory_range($query['ledger_range']??null));
  if(!$history['ready']||!is_string($query['history_snapshot']??null)||!hash_equals(field_digest($history),$query['history_snapshot']))throw new InvalidArgumentException('Reload the exact current account transaction history.');
  $data=finhistory_export($history,$r);
 }elseif($query['export']==='statement-review'){
  $statement=finstmt_report($uid,$r);
  if(!$statement['ready']||!is_string($query['statement_snapshot']??null)||!hash_equals(field_digest($statement),$query['statement_snapshot']))throw new InvalidArgumentException('Reload the exact current statement review.');
  $data=finstmt_export($statement);
 }else $data=finplan_export_data($uid,$r,$query['export']);
 $body=finplan_export_csv($data['headers'],$data['rows']);
 // All components are canonical retained identifiers or allow-listed types.
 $filename='wa-finance-'.$r['entity'].'-'.$r['month'].'-'.$r['currency'].'-v'.$r['version'].'-'.$query['export'].'.csv';
 if(!preg_match('/^[A-Za-z0-9_-]+\.csv$/D',$filename))throw new RuntimeException('Invalid export filename.');
 header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$filename.'"');header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($body));
 if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo $body;
}
