<?php
declare(strict_types=1);
/** Owner-entered personal applications, not an institutional grant or public opportunity feed. */
const WPA_PREFIX='personal.application.';
const WPA_STATES=['submitted'=>'Submitted','shortlisted'=>'Shortlisted','awarded'=>'Awarded','declined'=>'Declined','withdrawn'=>'Withdrawn'];
function wpa_text(mixed $v,string $label,int $max,bool $required=true):string {
    if(!is_string($v)||!mb_check_encoding($v,'UTF-8'))throw new InvalidArgumentException($label.' is invalid.');
    $v=trim(str_replace(["\r\n","\r"],"\n",$v));
    if($v!==''&&preg_match('/[^\s\p{Z}\p{C}]/u',$v)!==1)throw new InvalidArgumentException($label.' needs visible text.');
    if(preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v)||($required&&$v==='')||mb_strlen($v)>$max)throw new InvalidArgumentException($label.' is required within the indicated length.');
    return $v;
}
function wpa_date(mixed $v,string $label,bool $required=true,bool $past=false):string {
    $v=wpa_text($v,$label,10,$required);if($v==='')return '';
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone('Africa/Nairobi'));
    if(!$d||$d->format('Y-m-d')!==$v||($past&&$v>(new DateTimeImmutable('now',new DateTimeZone('Africa/Nairobi')))->format('Y-m-d')))throw new InvalidArgumentException($label.' is not a valid recorded date.');
    return $v;
}
function wpa_money(array $in,string $prefix):array {
    $amount=wpa_text($in[$prefix.'_amount']??'','Amount',22,false);
    $currency=strtoupper(wpa_text($in[$prefix.'_currency']??'','Currency',3,false));
    if(($amount==='')!==($currency==='')||($amount!==''&&(!preg_match('/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,4})?$/D',$amount)||!preg_match('/^[A-Z]{3}$/D',$currency))))throw new InvalidArgumentException('Record both a non-negative decimal amount and the three-letter currency, or leave both blank.');
    return ['amount'=>$amount,'currency'=>$currency];
}
function wpa_source(mixed $v):string {
    $v=wpa_text($v,'Official source URL',1000);
    $p=parse_url($v);
    if(!$p||($p['scheme']??'')!=='https'||empty($p['host'])||isset($p['user'],$p['pass'])||isset($p['user'])||isset($p['pass'])||preg_match('/[\s\x00-\x1F]/',$v))throw new InvalidArgumentException('Enter a public HTTPS official source, not a credential or portal token.');
    parse_str($p['query']??'',$q);foreach(array_keys($q)as$k)if(preg_match('/token|secret|password|session|signature|auth/i',(string)$k))throw new InvalidArgumentException('Do not record an authenticated or signed URL.');
    return $v;
}
function wpa_identity(array $in):array {
    $v=['title'=>wpa_text($in['title']??null,'Opportunity',200),'provider'=>wpa_text($in['provider']??null,'Provider',180),'round'=>wpa_text($in['round']??null,'Round or cycle',120),'official_source'=>wpa_source($in['official_source']??null)];
    // Preserve saved identifiers while preventing invisible boundary characters from creating another key.
    foreach(['provider','title','round'] as $field){
        if(preg_match('/\A[\p{Z}\p{Cf}]|[\p{Z}\p{Cf}]\z/u',$v[$field]))throw new InvalidArgumentException('Remove the invisible spacing at the beginning or end of the provider, opportunity or round.');
    }
    $v['id']=hash('sha256',implode('|',array_map(static fn($k)=>mb_strtolower(preg_replace('/\s+/u',' ',$v[$k])),['provider','title','round'])));
    return $v;
}
function wpa_owner(int $actor,int $owner):void {if($owner<=0||$actor!==$owner)throw new InvalidArgumentException('Owner access required.');}
function wpa_submission(array $in,int $actor,int $owner):array {
    wpa_owner($actor,$owner);
    if(($in['personal_ack']??null)!=='1')throw new InvalidArgumentException('Confirm this is an actual submission in your individual capacity.');
    $v=wpa_identity($in);
    $date=wpa_date($in['submitted_on']??null,'Submission date',true,true);
    $reference=wpa_text($in['reference']??'','Submission reference',160,false);
    $proof=wpa_text($in['submission_evidence']??null,'Submission receipt or evidence reference',1000);
    $requested=wpa_money($in,'requested');$review=wpa_date($in['next_review']??'','Next review date',false);
    $next=wpa_text($in['next_action']??'','Next action',1000,false);
    return comm_lock('personal-application.'.$v['id'],static function()use($v,$date,$reference,$proof,$requested,$review,$next,$actor){
        if(comm_get(WPA_PREFIX.$v['id']))throw new InvalidArgumentException('A record already exists for this provider, opportunity and round. Update its existing outcome.');
        $r=$v+['capacity'=>'individual','owner'=>$actor,'version'=>1,'status'=>'submitted','submitted_on'=>$date,'reference'=>$reference,'submission_evidence'=>$proof,'requested'=>$requested,'award'=>['amount'=>'','currency'=>''],'outcome_date'=>'','outcome_evidence'=>'','conditions'=>'','received'=>['amount'=>'','currency'=>''],'receipt_date'=>'','receipt_evidence'=>'','next_review'=>$review,'next_action'=>$next,'updated'=>time(),'history'=>[]];
        $r['history'][]=['at'=>time(),'actor'=>$actor,'status'=>'submitted','version'=>1,'evidence'=>$proof];
        comm_put(WPA_PREFIX.$r['id'],$r);return $r;
    });
}
function wpa_outcome(array $in,int $actor,int $owner):array {
    wpa_owner($actor,$owner);$id=$in['id']??null;$version=filter_var($in['version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $status=$in['status']??null;
    if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)||$version===false||!is_string($status)||!isset(WPA_STATES[$status]))throw new InvalidArgumentException('Choose a valid saved record and status.');
    $date=wpa_date($in['outcome_date']??null,'Outcome evidence date',true,true);
    $evidence=wpa_text($in['outcome_evidence']??null,'Outcome evidence reference',1000);
    $conditions=wpa_text($in['conditions']??'','Award conditions or decision details',2000,false);
    $award=wpa_money($in,'award');$received=wpa_money($in,'received');
    $receiptDate=wpa_date($in['receipt_date']??'','Receipt date',false,true);
    $receiptProof=wpa_text($in['receipt_evidence']??'','Receipt evidence reference',1000,false);
    $review=wpa_date($in['next_review']??'','Next review date',false);
    $next=wpa_text($in['next_action']??'','Next action',1000,false);
    if($status!=='awarded'&&($award['amount']!==''||$received['amount']!==''||$receiptDate!==''||$receiptProof!==''))throw new InvalidArgumentException('Award or receipt details require evidenced award status.');
    if($received['amount']!==''&&((float)$received['amount']<=0||$receiptDate===''||$receiptProof===''||$receiptDate<$date||($award['currency']!==''&&$award['currency']!==$received['currency'])))throw new InvalidArgumentException('A recorded receipt requires a positive amount, compatible currency, date and actual receipt evidence.');
    if($received['amount']===''&&($receiptDate!==''||$receiptProof!==''))throw new InvalidArgumentException('Record the actual received amount with its receipt evidence.');
    return comm_lock('personal-application.'.$id,static function()use($id,$version,$status,$date,$evidence,$conditions,$award,$received,$receiptDate,$receiptProof,$review,$next,$actor){
        $r=comm_get(WPA_PREFIX.$id);
        if(!$r||($r['owner']??null)!==$actor||($r['id']??null)!==$id||($r['capacity']??'')!=='individual'||($r['version']??null)!==$version)throw new InvalidArgumentException('Record unavailable or changed; reload before updating.');
        $transitions=['submitted'=>['submitted','shortlisted','awarded','declined','withdrawn'],'shortlisted'=>['shortlisted','awarded','declined','withdrawn'],'awarded'=>['awarded'],'declined'=>['declined'],'withdrawn'=>['withdrawn']];
        if(!in_array($status,$transitions[$r['status']]??[],true)||$date<$r['submitted_on']||($r['outcome_date']!==''&&$date<$r['outcome_date']))throw new InvalidArgumentException('Outcome sequence is inconsistent with the saved evidence.');
        if($r['received']['amount']!==''&&$received['amount']==='')throw new InvalidArgumentException('An existing evidenced receipt must not be silently erased.');
        $r['history'][]=['at'=>time(),'actor'=>$actor,'version'=>$r['version']+1,'status'=>$status,'date'=>$date,'evidence'=>$evidence,'previous'=>array_intersect_key($r,array_flip(['status','outcome_date','outcome_evidence','conditions','award','received','receipt_date','receipt_evidence','next_review','next_action']))];
        $r=array_replace($r,['version'=>$r['version']+1,'status'=>$status,'outcome_date'=>$date,'outcome_evidence'=>$evidence,'conditions'=>$conditions,'award'=>$award,'received'=>$received,'receipt_date'=>$receiptDate,'receipt_evidence'=>$receiptProof,'next_review'=>$review,'next_action'=>$next,'updated'=>time()]);
        comm_put(WPA_PREFIX.$id,$r);return $r;
    });
}
function wpa_owner_dispatch(int $uid):bool {
    $owner=(int)(comm_config()['owner']??0);wpa_owner($uid,$owner);$error='';
    if(is_post()){
        journeys_verify_csrf();
        try{
            if(($_POST['action']??'')==='record_submission')wpa_submission($_POST,$uid,$owner);
            elseif(($_POST['action']??'')==='record_outcome')wpa_outcome($_POST,$uid,$owner);
            else throw new InvalidArgumentException('Choose a supported record action.');
            flash('success','Private evidence record saved. No external application, message, payment or publication was made.');redirect(url('/write/applications'));
        }catch(InvalidArgumentException $e){http_response_code(422);$error=$e->getMessage();}
        catch(Throwable $e){http_response_code(503);error_log('Personal application record unavailable: '.get_class($e));$error='The record could not be saved.';}
    }
    try{
        if(isset($_GET['id'])){
            // Opening one record should not decrypt every application or depend on list capacity.
            $id=$_GET['id'];
            if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)){not_found();return true;}
            $record=comm_get(WPA_PREFIX.$id);
            if(($record['id']??null)!==$id||($record['owner']??null)!==$uid||($record['capacity']??'')!=='individual'){not_found();return true;}
            $rows=[$record];
        }else{
            $rows=comm_records('personal.application',2000);
            $rows=array_values(array_filter($rows,static fn($r)=>is_array($r)&&($r['owner']??null)===$uid&&($r['capacity']??'')==='individual'));
        }
        usort($rows,static fn($a,$b)=>($b['updated']??0)<=>($a['updated']??0));
        $total=count($rows);$pages=max(1,(int)ceil($total/15));$page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if($page===false)$page=1;$page=min($pages,$page);$rows=array_slice($rows,($page-1)*15,15);
    }catch(Throwable $e){$rows=[];$total=null;$page=$pages=1;http_response_code(503);$error='Private application records are unavailable. No zero-application conclusion is inferred.';}
    render_write('personal_applications',['writeTitle'=>'Personal applications','applicationRows'=>$rows,'applicationTotal'=>$total,'applicationPage'=>$page,'applicationPages'=>$pages,'applicationError'=>$error]);return true;
}
