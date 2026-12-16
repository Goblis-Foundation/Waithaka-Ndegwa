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
/** Private plans can move without changing an evidenced application decision. */
function wpa_plan_review(array $in,int $actor,int $owner):array {
    wpa_owner($actor,$owner);
    $id=$in['id']??null;
    $version=filter_var($in['version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)||$version===false)throw new InvalidArgumentException('Choose a valid application.');
    $date=wpa_date($in['next_review']??null,'Next review date',false);
    $next=wpa_text($in['next_action']??null,'Next action',1000,false);
    return comm_lock('personal-application.'.$id,static function()use($id,$version,$actor,$date,$next){
        $r=comm_get(WPA_PREFIX.$id);
        if(($r['owner']??null)!==$actor||($r['id']??null)!==$id||($r['capacity']??null)!=='individual'||($r['version']??null)!==$version)throw new InvalidArgumentException('Record unavailable or changed. Reload before planning a review.');
        if($date!==''&&$date<$r['submitted_on'])throw new InvalidArgumentException('A review cannot precede the submission.');
        if($r['next_review']===$date&&$r['next_action']===$next)return $r;
        $at=time();
        $r['history'][]=['kind'=>'review_plan','at'=>$at,'actor'=>$actor,'version'=>$version+1,'status'=>$r['status'],
            'previous'=>['next_review'=>$r['next_review'],'next_action'=>$r['next_action']],
            'next_review'=>$date,'next_action'=>$next];
        $r=array_replace($r,['next_review'=>$date,'next_action'=>$next,'updated'=>$at,'version'=>$version+1]);
        comm_put(WPA_PREFIX.$id,$r);
        return $r;
    });
}

const WPA_REVIEW_FILTERS=[
    'all'=>'All applications','overdue'=>'Overdue','today'=>'Today','week'=>'Next seven days',
    'unscheduled'=>'Active without a date','check'=>'Award or receipt review','recorded'=>'Matching receipt amount'
];

/** Compare only the current recorded amounts in one currency. Never sum earlier revisions as payments. */
function wpa_receipt_review(array $r):array {
    if(($r['status']??null)!=='awarded')return ['',''];
    $check=static fn(string $label)=>['check',$label];
    try{
        wpa_text($r['outcome_evidence']??null,'Award evidence',1000);
        $decision=wpa_date($r['outcome_date']??null,'Award date',true,true);
        if($decision<($r['submitted_on']??''))return $check('Check the award date.');
        $amounts=[];
        foreach(['award','received'] as $key){
            $value=$r[$key]??[];
            $amounts[$key]=wpa_money(['v_amount'=>$value['amount']??'','v_currency'=>$value['currency']??''],'v');
        }
        $award=$amounts['award'];
        $receipt=$amounts['received'];
        if($award['amount']==='')return $check('Award amount unspecified. Check the terms, including any non-cash support.');
        if($receipt['amount']==='')return $check('No receipt recorded. Check the award terms before following up.');
        wpa_text($r['receipt_evidence']??null,'Receipt evidence',1000);
        if(wpa_date($r['receipt_date']??null,'Receipt date',true,true)<$decision)return $check('Check the receipt date.');
        if($award['currency']!==$receipt['currency'])return $check('Different currencies. Review the evidence separately.');
    }catch(InvalidArgumentException){
        return $check('Check the award and receipt evidence.');
    }
    // The register accepts 15 whole digits and 4 decimal places, beyond exact float precision.
    $fixed=static function(string $value):string{
        [$whole,$fraction]=array_pad(explode('.',$value,2),2,'');
        return str_pad($whole,15,'0',STR_PAD_LEFT).str_pad($fraction,4,'0');
    };
    $actual=$fixed($receipt['amount']);
    if($actual===$fixed('0'))return $check('Check the receipt amount.');
    $cmp=strcmp($actual,$fixed($award['amount']));
    if($cmp<0)return $check('Recorded receipt below the award. Check instalments and conditions.');
    if($cmp>0)return $check('Recorded receipt above the award. Review the evidence.');
    return ['recorded','Recorded amounts match in '.$award['currency'].'.'];
}

function wpa_review_register(array $records,int $uid,int $owner,string $filter,int $now):array {
    wpa_owner($uid,$owner);
    if(!isset(WPA_REVIEW_FILTERS[$filter]))throw new InvalidArgumentException('Choose a review filter.');
    $clock=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Africa/Nairobi'));
    $today=$clock->format('Y-m-d');
    $week=$clock->modify('+7 days')->format('Y-m-d');
    $counts=array_fill_keys(array_keys(WPA_REVIEW_FILTERS),0);
    $rows=[];
    foreach($records as $r){
        if(!is_array($r)||($r['owner']??null)!==$uid||($r['capacity']??null)!=='individual')continue;
        if(!is_string($r['id']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['id']))throw new RuntimeException('Application identifier unavailable.');
        $date=wpa_date($r['next_review']??'','Review date',false);
        [$receipt]=wpa_receipt_review($r);
        $category=match(true){
            $date===''&&in_array($r['status']??null,['submitted','shortlisted'],true)=>'unscheduled',
            $date===''||$date>$week=>'',
            $date<$today=>'overdue',
            $date===$today=>'today',
            default=>'week'
        };
        $counts['all']++;
        if($category!=='')$counts[$category]++;
        if($receipt!=='')$counts[$receipt]++;
        if($filter==='all'||$filter===$category||$filter===$receipt)$rows[]=$r;
    }
    usort($rows,static function($a,$b)use($filter){
        $aDay=$filter==='all'?'':(($a['next_review']??'')?:'9999-12-31');
        $bDay=$filter==='all'?'':(($b['next_review']??'')?:'9999-12-31');
        return $aDay<=>$bDay ?: ($b['updated']??0)<=>($a['updated']??0) ?: strcmp($a['id'],$b['id']);
    });
    return ['filter'=>$filter,'today'=>$today,'counts'=>$counts,'rows'=>$rows];
}

function wpa_owner_dispatch(int $uid):bool {
    $owner=(int)(comm_config()['owner']??0);wpa_owner($uid,$owner);$error='';$register=null;
    if(is_post()){
        journeys_verify_csrf();
        try{
            if(($_POST['action']??'')==='record_submission')wpa_submission($_POST,$uid,$owner);
            elseif(($_POST['action']??'')==='record_outcome')wpa_outcome($_POST,$uid,$owner);
            elseif(($_POST['action']??'')==='plan_review'){
                $saved=wpa_plan_review($_POST,$uid,$owner);
                flash('success','Review plan saved. Submission, decision and receipt evidence remain unchanged.');
                redirect(url('/write/applications?id='.$saved['id']));
                return true;
            }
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
            $filter=$_GET['review']??'all';
            if(!is_string($filter)||!isset(WPA_REVIEW_FILTERS[$filter])){not_found();return true;}
            $register=wpa_review_register(comm_records('personal.application',2000),$uid,$owner,$filter,time());
            $rows=$register['rows'];
            unset($register['rows']);
        }
        $total=count($rows);$pages=max(1,(int)ceil($total/15));$page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if($page===false)$page=1;$page=min($pages,$page);$rows=array_slice($rows,($page-1)*15,15);
    }catch(Throwable $e){$rows=[];$total=null;$page=$pages=1;http_response_code(503);$error='Private application records are unavailable. No zero-application conclusion is inferred.';}
    render_write('personal_applications',['writeTitle'=>'Personal applications','applicationRows'=>$rows,'applicationRegister'=>$register,'applicationTotal'=>$total,'applicationPage'=>$page,'applicationPages'=>$pages,'applicationError'=>$error]);return true;
}
