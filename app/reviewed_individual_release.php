<?php
declare(strict_types=1);
require_once __DIR__.'/ubunifu_personal_opportunities_release.php';
function reviewed_individual_expired(array $e,?int $now=null): bool {
    $now??=time();return $e['deadline_iso']!==null?(new DateTimeImmutable($e['deadline_iso']))->getTimestamp()<=$now:ubunifu_personal_expired($e,$now);
}
function reviewed_individual_input(array $e,string $checked): array {
    $in=curated_release_input($e,$checked);$in['deadline_mode']=$e['deadline_mode'];$in['deadline_date']=$e['deadline_date'];$in['instrument']='';$in['source_excerpt']='';
    if(isset($e['asset_permissions']))$in['asset_permissions']=$e['asset_permissions'];
    if(!empty($e['opens_iso']))$in['opens_at']=(new DateTimeImmutable($e['opens_iso']))->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('Y-m-d\TH:i');
    return $in;
}
function reviewed_individual_result(array $r): array {
    if(!empty($r['public_visible'])&&!empty($r['public'])&&opportunity_person_visible_record($r)&&ol_directory_match(ol_public_record($r),'upcoming'))return ['state'=>'existing_upcoming_preserved','url'=>url(desk_path($r))];
    return ubunifu_personal_result($r);
}
function reviewed_individual_existing(array $entry,array $records): ?array {
    $title=mb_strtolower(trim($entry['title']));$keys=array_map(static fn($k)=>mb_strtolower(trim($k)),array_filter([$entry['source_key'],$entry['related_source_key']??null],'is_string'));
    foreach($records as$r){
        if(($r['kind']??'')!=='opportunity')continue;
        $f=$r['public']['fields']??$r['fields']??[];
        if(in_array($r['slug']??null,$entry['aliases'],true)||in_array(mb_strtolower(trim((string)($r['research_origin']['identity']??''))),$keys,true)||mb_strtolower(trim((string)($f['title']??'')))===$title||in_array($f['source_url']??null,array_column($entry['sources'],1),true)||($f['apply_url']??null)===$entry['apply_url'])return $r;
    }
    return null;
}
/** Internal importer: call only with an independently validated, source-controlled manifest. */
function reviewed_individual_release_import(int $uid,array $catalog,string $markerPrefix,string $reviewAction): array {
    if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new RuntimeException('Configured website owner required.');
    $q=db()->prepare('SELECT id FROM users WHERE id=? AND is_active=1');$q->execute([$uid]);if(!$q->fetchColumn())throw new RuntimeException('Active owner required.');
    $report=[];
    foreach($catalog['entries']as$entry){
        $slug=$entry['slug'];$key=$markerPrefix.$slug;
        $result=comm_lock('desk.catalog',function()use($catalog,$entry,$slug,$key,$uid,$reviewAction){
            $saved=comm_get($key);
            if(!empty($saved['record']))return reviewed_individual_result(desk_get($saved['record']));
            if(($existing=reviewed_individual_existing($entry,desk_all()))!==null)return reviewed_individual_result($existing);
            if(reviewed_individual_expired($entry))return ['state'=>'expired_before_release','url'=>null];
            if(gmdate('Y-m-d')>$catalog['review_through'])return ['state'=>'source_recheck_required','url'=>null];
            $q=db()->prepare('SELECT id FROM posts WHERE slug=?');$q->execute([$slug]);if($q->fetchColumn())return ['state'=>'existing_article_review_required','url'=>null];
            $category=category_by_slug($entry['topic']);if(!$category)throw new RuntimeException('Missing editorial category.');
            $input=reviewed_individual_input($entry,$catalog['checked_on']);
            $input['verification_notes']='Reviewed official individual application conditions on '.$catalog['checked_on'].'. '.$entry['notice'];
            desk_fields($input,'opportunity',true);
            $body=opportunity_guide_body($entry,$entry['guide'],$catalog['guidance_note']);
            if(mb_strlen(strip_tags($body))<1000)throw new RuntimeException('Insufficient reviewed guide.');
            $r=desk_new($input,'opportunity',$uid,null,true,['file'=>$entry['source_file'],'checked'=>$catalog['checked_on'],'identity'=>$entry['source_key'],'ref'=>hash('sha256',json_encode($entry,JSON_THROW_ON_ERROR))]);
            $r['slug']=$slug;$r['curated_release']=$catalog['release'];$r['fields']['deadline_label']=$entry['deadline_label'];$r['fields']['support_label']=$entry['support'];$r['fields']['review_notice']=$entry['notice'];
            $r['lifecycle']=['sources'=>array_slice(array_column($entry['sources'],1),0,2),'date'=>$entry['deadline_date'],'reported'=>false];
            $r=desk_store($r,$reviewAction,(string)$uid);
            comm_put($key,['record'=>$r['id'],'stage'=>'draft','source_digest'=>hash('sha256',json_encode($entry,JSON_THROW_ON_ERROR))]);
            db()->prepare('UPDATE posts SET slug=? WHERE id=?')->execute([$slug,$r['post_id']]);
            $post=writer_post_by_id((int)$r['post_id']);$p=desk_post_input($post);$p['content_html']=$body;$p['category_id']=(int)$category['id'];$p['is_selected']=0;$p['seo_title']=$entry['title'];$p['seo_description']=mb_substr($entry['summary'],0,300);$p['source_notes']=json_encode($entry['sources'],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            writer_save_post($p,$uid,false);
            $r=desk_update($r['id'],['version'=>$r['version'],'action'=>'approve','approval_ack'=>'1','person_eligible_ack'=>'1'],$uid);
            $r=desk_update($r['id'],['version'=>$r['version'],'action'=>'publish'],$uid);
            if(!opportunity_person_public_approval($r)||!opportunity_person_visible_record($r)||($r['public']['article']['content_html']??'')!==$body||($r['public']['fields']['deadline_date']??'')!==$entry['deadline_date']||($entry['deadline_iso']!==null&&($r['public']['fields']['deadline']??null)!==(new DateTimeImmutable($entry['deadline_iso']))->getTimestamp())||(!empty($entry['opens_iso'])&&($r['public']['fields']['opens_at']??null)!==(new DateTimeImmutable($entry['opens_iso']))->getTimestamp()))throw new RuntimeException('Individual publication readback failed: '.$slug);
            comm_put($key,['record'=>$r['id'],'stage'=>'published','public_digest'=>$r['public']['digest'],'at'=>time()]);
            return ['state'=>'published','url'=>url(desk_path($r))];
        });$report[]=['slug'=>$slug]+$result;
    }
    return $report;
}
