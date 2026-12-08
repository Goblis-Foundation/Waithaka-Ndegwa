<?php
declare(strict_types=1);
/** Private innovation-access requests. No mail, invoice, pass, external transfer or course activation. */
const WFA_PREFIX='foundation.intake.';
const WFA_DECISIONS=['clarification_requested'=>'Request clarification','declined'=>'Decline','approved_for_referral'=>'Approve for referral'];
function wfa_text(mixed $v,string $label,int $max,bool $required=true):string {
    if(!is_string($v)||!mb_check_encoding($v,'UTF-8'))throw new InvalidArgumentException($label.' is invalid.');
    $v=trim(str_replace(["\r\n","\r"],"\n",$v));
    if(preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v)||($required&&$v==='')||mb_strlen($v)>$max)throw new InvalidArgumentException($label.' is required within the indicated length.');
    return $v;
}
function wfa_values(array $in):array {
    if(($in['privacy_ack']??null)!=='1')throw new InvalidArgumentException('Confirm private review of your information.');
    if(($in['website']??'')!=='')throw new InvalidArgumentException('The request could not be accepted.');
    $email=strtolower(wfa_text($in['email']??null,'Email',254));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Enter a valid email address.');
    return ['name'=>wfa_text($in['name']??null,'Name',120),'email'=>$email,
        'location'=>wfa_text($in['location']??null,'Country and region',120),
        'title'=>wfa_text($in['title']??null,'Idea title',160),
        'problem'=>wfa_text($in['problem']??null,'Problem and intended beneficiaries',2000),
        'solution'=>wfa_text($in['solution']??null,'Solution and what is different',3000),
        'evidence'=>wfa_text($in['evidence']??'','Evidence or testing so far',2000,false),
        'learning'=>wfa_text($in['learning']??null,'Learning needs',1500)];
}
function wfa_submit(array $in,string $key):array {
    if($key==='')throw new RuntimeException('Secure request storage is unavailable.');
    $v=wfa_values($in);
    $id=hash_hmac('sha256','wa-foundation-intake-v1|'.json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$key);
    return comm_lock('foundation-intake.'.$id,static function()use($id,$v){
        $old=comm_get(WFA_PREFIX.$id);
        if($old)return $old; // exact replay cannot create another application or erase a decision
        $r=['id'=>$id,'created'=>time(),'version'=>1,'state'=>'submitted','funding'=>'','applicant'=>$v,'review_history'=>[],'consent'=>'private-review-v1'];
        comm_put(WFA_PREFIX.$id,$r);return $r;
    });
}
function wfa_review(array $in,int $actor,int $owner):array {
    if($owner<=0||$actor!==$owner)throw new InvalidArgumentException('Owner access required.');
    $id=$in['id']??null;$version=filter_var($in['version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $decision=$in['decision']??null;
    if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)||$version===false||!is_string($decision)||!isset(WFA_DECISIONS[$decision]))throw new InvalidArgumentException('Choose a valid saved request and decision.');
    $notes=wfa_text($in['notes']??null,'Review notes',2000);
    $funding=$in['funding']??'';
    if($decision==='approved_for_referral'){
        if(!in_array($funding,['sponsored','waiver'],true))throw new InvalidArgumentException('Choose sponsored access or a direct waiver.');
    }else{$funding='';}
    return comm_lock('foundation-intake.'.$id,static function()use($id,$version,$decision,$notes,$funding,$actor){
        $r=comm_get(WFA_PREFIX.$id);
        if(!$r||($r['id']??null)!==$id||($r['version']??null)!==$version)throw new InvalidArgumentException('The saved request changed. Reload it before reviewing.');
        $r['state']=$decision;$r['funding']=$funding;$r['version']++;
        $r['review_history'][]=['actor'=>$actor,'at'=>time(),'decision'=>$decision,'funding'=>$funding,'notes'=>$notes,'version'=>$r['version']];
        comm_put(WFA_PREFIX.$id,$r);return $r;
    });
}
function wfa_page(mixed $page):array {
    $page=filter_var($page,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
    if($page===false)throw new InvalidArgumentException('Choose a valid page.');
    $prefix='communication.'.WFA_PREFIX;$q=db()->prepare('SELECT COUNT(*) FROM settings WHERE setting_key LIKE ?');$q->execute([$prefix.'%']);$total=(int)$q->fetchColumn();
    $pages=max(1,(int)ceil($total/20));$page=min($page,$pages);$offset=($page-1)*20;
    $q=db()->prepare('SELECT setting_key FROM settings WHERE setting_key LIKE ? ORDER BY setting_key DESC LIMIT 20 OFFSET '.$offset);$q->execute([$prefix.'%']);
    $rows=[];foreach($q->fetchAll(PDO::FETCH_COLUMN)as$key){
        $id=substr((string)$key,strlen($prefix));if(!preg_match('/^[a-f0-9]{64}$/D',$id))throw new RuntimeException('Unexpected request record.');
        $r=comm_get(WFA_PREFIX.$id);if(($r['id']??null)!==$id)throw new RuntimeException('Request record unavailable.');$rows[]=$r;
    }
    return ['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages];
}
function wfa_public_dispatch(string $path):bool {
    if($path!=='/ubunifu/access')return false;
    journeys_method(['GET','HEAD','POST']);private_response_headers();
    $error='';$values=[];$receipt=$_SESSION['wfa_receipt']??'';unset($_SESSION['wfa_receipt']);
    if(is_post()){
        journeys_verify_csrf();$values=array_intersect_key($_POST,array_flip(['name','email','location','title','problem','solution','evidence','learning','privacy_ack']));
        try{
            if(!journeys_rate_limit('foundation-intake-ip',ip_hash(),6))throw new InvalidArgumentException('Too many requests. Try again later.');
            $v=wfa_values($_POST);
            if(!journeys_rate_limit('foundation-intake-email',$v['email'],4,86400))throw new InvalidArgumentException('Too many requests. Try again later.');
            $r=wfa_submit($_POST,(string)app_config('app_key'));$_SESSION['wfa_receipt']='WFA-'.strtoupper(substr($r['id'],0,20));redirect(url($path));
        }catch(InvalidArgumentException $e){http_response_code(422);$error=$e->getMessage();}
        catch(Throwable $e){http_response_code(503);error_log('Foundation intake unavailable: '.get_class($e));$error='The request could not be saved. Please try again later.';}
    }
    render('foundation_access_request',['page'=>'opportunities','privatePage'=>true,'suppressAnalytics'=>true,'values'=>$values,'error'=>$error,'receipt'=>is_string($receipt)?$receipt:'','seo'=>['title'=>'Request Foundation Course access · Waithaka Ndegwa','description'=>'Submit an innovation idea for private review.','canonical'=>url($path),'robots'=>'noindex,nofollow']]);return true;
}
function wfa_owner_dispatch(int $uid):bool {
    $error='';$page=$_GET['page']??1;
    if(is_post()){
        journeys_verify_csrf();
        try{wfa_review($_POST,$uid,(int)(comm_config()['owner']??0));flash('success','Review saved. No invitation, email, charge or learner activation was created.');redirect(url('/write/foundation-access'));}
        catch(InvalidArgumentException $e){http_response_code(422);$error=$e->getMessage();}
        catch(Throwable $e){http_response_code(503);error_log('Foundation review unavailable: '.get_class($e));$error='The review could not be saved.';}
    }
    try{$queue=wfa_page($page);}
    catch(Throwable $e){http_response_code(503);$queue=['rows'=>[],'total'=>null,'page'=>1,'pages'=>1];$error='The private request queue is unavailable. No empty-queue conclusion is inferred.';}
    render_write('foundation_access',['writeTitle'=>'Foundation access','foundationQueue'=>$queue,'foundationError'=>$error]);return true;
}
