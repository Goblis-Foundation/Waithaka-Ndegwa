<?php
declare(strict_types=1);
require_once __DIR__.'/opportunity_guides.php';
require_once __DIR__.'/curated_opportunities_release.php';
require_once __DIR__.'/opportunity_countries.php';

/** Explicit owner-requested release, not a general cross-site importer. */
function ubunifu_personal_release_catalog(): array {
    $data=json_decode((string)file_get_contents(__DIR__.'/content/ubunifu-personal-opportunities-20261205.json'),true,128,JSON_THROW_ON_ERROR);
    $expected=['mastercard-cambridge-scholars-2027-2028','rufford-small-grants-nature-conservation','thrive-fellowship-summer-2027','idea-wild-equipment','pulitzer-africa-reporting','prince-claus-relief','front-line-protection','fao-elearning-academy','uncc-learn-self-paced','growthafrica-sama-innovation-cafe-kenya-cohort-1'];
    if(($data['release']??null)!=='ubunifu-personal-opportunities-20261205'||($data['checked_on']??null)!=='2026-12-05'||($data['review_through']??null)!=='2026-12-12'||array_column($data['entries'],'slug')!==$expected)throw new RuntimeException('Unexpected reviewed personal release manifest.');
    $classification=array_column($data['classifications'],null,'slug');
    if(count($data['classifications'])!==73||count($classification)!==73)throw new RuntimeException('Expected the complete observed catalogue inventory.');
    $categories=opportunity_ubunifu_reviewed_categories();
    if(array_keys($categories)!==array_column($data['entries'],'slug'))throw new RuntimeException('Reviewed transfer category inventory changed.');
    foreach($data['entries']as$entry){
        if($categories[$entry['slug']]!==['source'=>$entry['source_slug'],'type'=>$entry['type']])throw new RuntimeException('Reviewed source category changed: '.$entry['slug']);
        if(($classification[$entry['source_slug']]['target']??null)!==$entry['slug']||($classification[$entry['source_slug']]['decision']??null)!=='reviewed_destination_release')throw new RuntimeException('Unreviewed source record.');
        foreach(['slug','title','organisation','type','topic','sectors','summary','support','deadline_label','countries','apply_url','routing']as$key)desk_text($entry[$key]??null,$key,2000,true);
        if(!isset(desk_types()[$entry['type']])||!in_array($entry['deadline_mode'],['rolling','unknown'],true)||$entry['deadline_iso']!==null)throw new RuntimeException('Unsupported reviewed deadline or type.');
        if($entry['deadline_date']!==''&&!ol_date_valid($entry['deadline_date']))throw new RuntimeException('Invalid date-only cutoff.');
        if($entry['deadline_mode']==='rolling'&&$entry['deadline_date']!=='')throw new RuntimeException('Rolling source cannot have an inferred deadline.');
        if(!in_array($entry['slug'],$entry['aliases'],true)||!in_array($entry['source_slug'],$entry['aliases'],true))throw new RuntimeException('Source aliases must be retained.');
        desk_url($entry['apply_url'],'official application',true);
        foreach($entry['sources']as$source){if(count($source)!==2)throw new RuntimeException('Malformed official source.');desk_url($source[1],'official source',true);}
        foreach(['benefits','eligibility','conditions','steps']as$key)if(!is_array($entry[$key]??null)||count($entry[$key])<2)throw new RuntimeException('Incomplete individual guide.');
        foreach(['context','fit','strategy','commitment']as$key)desk_text($entry['guide'][$key]??null,$key,7000,true);
        if(count($entry['guide']['prepare']??[])<3)throw new RuntimeException('Missing preparation guidance.');
    }
    return $data;
}
function ubunifu_personal_existing(array $entry,array $records): ?array {
    $name=mb_strtolower(trim($entry['title']));
    foreach($records as$r){
        if(($r['kind']??'')!=='opportunity')continue;
        $public=$r['public']['fields']??[];$f=$r['fields']??[];
        if(in_array($r['slug']??null,$entry['aliases'],true)||
           (($r['research_origin']['identity']??'')===$entry['source_slug'])||
           mb_strtolower(trim((string)($public['title']??$f['title']??'')))===$name)return $r;
    }
    return null;
}
function ubunifu_personal_result(array $record): array {
    $visible=!empty($record['public_visible'])&&!empty($record['public'])&&opportunity_person_visible_record($record)&&ol_directory_match(ol_public_record($record),'');
    return ['state'=>$visible?'existing_current_preserved':'existing_review_required','url'=>$visible?url(desk_path($record)):null];
}
function ubunifu_personal_expired(array $entry,?int $now=null): bool {
    $now??=time();$date=$entry['deadline_date'];
    return $date!==''&&(new DateTimeImmutable($date.'T00:00:00+00:00'))->modify('+1 day +12 hours')->getTimestamp()<=$now;
}
function ubunifu_personal_release_input(array $entry,string $checked): array {
    $input=curated_release_input($entry,$checked);
    $input['deadline_mode']=$entry['deadline_mode'];$input['deadline_date']=$entry['deadline_date'];
    $input['instrument']='';$input['source_excerpt']='';
    if(isset($entry['currency']))$input['currency']=$entry['currency'];
    $input['verification_notes']='Reviewed official individual application conditions on '.$checked.'; original public listing: https://www.ubunifuinstitute.com/opportunities/'.$entry['source_slug'].'. '.$entry['notice'];
    return $input;
}
function ubunifu_personal_release_import(int $uid): array {
    if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new RuntimeException('Configured website owner required.');
    $q=db()->prepare('SELECT id FROM users WHERE id=? AND is_active=1');$q->execute([$uid]);if(!$q->fetchColumn())throw new RuntimeException('Active owner required.');
    $catalog=ubunifu_personal_release_catalog();$report=[];
    foreach($catalog['entries']as$entry){
        $slug=$entry['slug'];$key='curated.release.20261205.ubunifu_personal.'.$slug;
        $result=comm_lock('desk.catalog',function()use($entry,$slug,$key,$catalog,$uid){
            $saved=comm_get($key);if(!empty($saved['record']))return ubunifu_personal_result(desk_get($saved['record']));
            $records=desk_all();$existing=ubunifu_personal_existing($entry,$records);
            if($existing!==null)return ubunifu_personal_result($existing);
            if(ubunifu_personal_expired($entry))return ['state'=>'expired_before_release','url'=>null];
            if(gmdate('Y-m-d')>$catalog['review_through'])return ['state'=>'source_recheck_required','url'=>null];
            $collision=db()->prepare('SELECT id FROM posts WHERE slug=?');$collision->execute([$slug]);
            if($collision->fetchColumn())return ['state'=>'existing_article_review_required','url'=>null];
            $category=category_by_slug($entry['topic']);if(!$category)throw new RuntimeException('Missing editorial category.');
            $input=ubunifu_personal_release_input($entry,$catalog['checked_on']);desk_fields($input,'opportunity',true);
            $body=opportunity_guide_body($entry,$entry['guide'],$catalog['guidance_note']);
            if(mb_strlen(strip_tags($body))<1000)throw new RuntimeException('Insufficient reviewed guide.');
            $record=desk_new($input,'opportunity',$uid,null,true,[
                'file'=>'ubunifu-personal-opportunities-20261205.json','checked'=>$catalog['checked_on'],
                'identity'=>$entry['source_slug'],'ref'=>hash('sha256',json_encode($entry,JSON_THROW_ON_ERROR))
            ]);
            $record['slug']=$slug;$record['curated_release']=$catalog['release'];
            $record['fields']['deadline_label']=$entry['deadline_label'];$record['fields']['support_label']=$entry['support'];$record['fields']['review_notice']=$entry['notice'];
            $record['lifecycle']=['sources'=>array_slice(array_column($entry['sources'],1),0,2),'date'=>$entry['deadline_date'],'reported'=>false];
            $record=desk_store($record,'reviewed_ubunifu_individual_release',(string)$uid);
            comm_put($key,['record'=>$record['id'],'stage'=>'draft','source_digest'=>hash('sha256',json_encode($entry,JSON_THROW_ON_ERROR))]);
            db()->prepare('UPDATE posts SET slug=? WHERE id=?')->execute([$slug,$record['post_id']]);
            $post=writer_post_by_id((int)$record['post_id']);$postInput=desk_post_input($post);
            $postInput['content_html']=$body;$postInput['category_id']=(int)$category['id'];$postInput['is_selected']=0;
            $postInput['seo_title']=$entry['title'];$postInput['seo_description']=mb_substr($entry['summary'],0,300);
            $postInput['source_notes']=json_encode($entry['sources'],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            writer_save_post($postInput,$uid,false);
            $record=desk_update($record['id'],['version'=>$record['version'],'action'=>'approve','approval_ack'=>'1','person_eligible_ack'=>'1'],$uid);
            $record=desk_update($record['id'],['version'=>$record['version'],'action'=>'publish'],$uid);
            if(!opportunity_person_public_approval($record)||!opportunity_person_visible_record($record)||($record['public']['article']['content_html']??'')!==$body||($record['public']['fields']['deadline_date']??'')!==$entry['deadline_date'])throw new RuntimeException('Individual publication readback failed: '.$slug);
            comm_put($key,['record'=>$record['id'],'stage'=>'published','public_digest'=>$record['public']['digest'],'at'=>time()]);
            return ['state'=>'published','url'=>url(desk_path($record))];
        });
        $report[]=['slug'=>$slug]+$result;
    }
    foreach($catalog['classifications']as$row)if($row['decision']==='already_on_destination_first_page'){
        $record=ubunifu_personal_existing(['title'=>'','aliases'=>[$row['target']],'source_slug'=>$row['slug']],desk_all());
        $report[]=['slug'=>$row['target']]+($record?ubunifu_personal_result($record):['state'=>'existing_destination_review_required','url'=>null]);
    }
    return $report;
}
