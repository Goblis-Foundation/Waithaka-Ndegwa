<?php
declare(strict_types=1);
require_once __DIR__.'/ubunifu_personal_opportunities_release.php';
/** Bounded, source-reviewed publication of nine individual scholarship rounds. */
function europe_scholarship_release_catalog(): array {
    $c=json_decode((string)file_get_contents(__DIR__.'/content/europe-scholarship-publication-20261205.json'),true,128,JSON_THROW_ON_ERROR);
    $expected=['cyprusaid-university-limassol-scholarships-2026-2027'=>'2026-12-30','emildai-erasmus-mundus-masters-2027-2029'=>'2027-01-17','aalto-masters-excellence-scholarships-2027'=>'','floodrisk-erasmus-mundus-scholarships-2027-2029'=>'','imesc-erasmus-mundus-scholarships-2027-2029'=>'','globe-erasmus-mundus-scholarships-2027-2029'=>'2027-01-04','eu4m-mechatronics-scholarships-2027-2029'=>'2027-01-15','lawgid-erasmus-mundus-scholarships-2027'=>'2027-02-15','wintour-erasmus-mundus-scholarships-2027-2029'=>''];
    if(($c['release']??null)!=='europe-scholarship-publication-20261205'||($c['checked_on']??null)!=='2026-12-05'||($c['review_through']??null)!=='2026-12-12'||array_column($c['entries'],'deadline_date','slug')!==$expected)throw new RuntimeException('Unexpected scholarship release.');
    foreach($c['entries']as$e){
        if(($e['routing']??'')!=='personal_only'||$e['type']!=='scholarship'||!europe_scholarship_timing_valid($e)||!in_array($e['slug'],$e['aliases'],true))throw new RuntimeException('Invalid individual scholarship scope or date.');
        foreach(['slug','title','organisation','topic','sectors','summary','support','countries','source_key','source_file','deadline_label','notice']as$k)if(!is_string($e[$k]??null)||trim($e[$k])==='')throw new RuntimeException('Missing reviewed field.');
        if(!in_array($e['source_file'],['cyprus-personal-opportunities-reviewed-20261205.json','europe-personal-opportunities-transfer-extension-20261205.json','europe-personal-opportunities-transfer-20261205.json','slovenia-personal-opportunities-reviewed-20261205.json','serbia-personal-opportunities-reviewed-20261205.json','bosnia-personal-opportunities-reviewed-20261205.json','montenegro-personal-opportunities-reviewed-20261205.json'],true))throw new RuntimeException('Unexpected source ledger.');
        $ledger=json_decode((string)file_get_contents(__DIR__.'/content/'.$e['source_file']),true,128,JSON_THROW_ON_ERROR);
        $matches=array_filter($ledger['items']??$ledger['entries']??[],static fn($r)=>($r['canonical_key']??$r['key']??'')===$e['source_key']);
        if(count($matches)!==1)throw new RuntimeException('Research provenance mismatch.');
        // Multiple award routes from the same programme do not become duplicate listings.
        if(isset($e['related_source_key'])){
            $primary=reset($matches);$active=$ledger['items']??[];
            // A related award may be excluded from the selectable research ledger while still
            // being required evidence for a previously reviewed canonical publication.
            $archived=array_values(array_filter($ledger['publication_provenance_only']??[],static fn($r)=>($r['provenance_only']??false)===true&&($r['editorial_selection']??null)===false&&($r['africa_benefit_verified']??null)===false));
            $related=array_values(array_filter(array_merge($active,$archived),static fn($r)=>($r['key']??'')===$e['related_source_key']));
            if(count($related)!==1||empty($primary['canonical_programme_id'])||($related[0]['canonical_programme_id']??null)!==$primary['canonical_programme_id']||($e['source_key']??'')===$e['related_source_key'])throw new RuntimeException('Related funding route provenance mismatch.');
        }
        desk_url($e['apply_url'],'application destination',true);
        foreach($e['sources']as$s){if(count($s)!==2)throw new RuntimeException('Invalid source.');desk_url($s[1],'source',true);}
        foreach(['benefits','eligibility','conditions','steps']as$k)if(!is_array($e[$k]??null)||count($e[$k])<2)throw new RuntimeException('Missing scholarship details.');
        foreach(['context','fit','strategy','commitment']as$k)if(mb_strlen($e['guide'][$k]??'')<100)throw new RuntimeException('Incomplete guide.');
        if(count($e['guide']['prepare']??[])<3)throw new RuntimeException('Incomplete preparation checklist.');
    }
    return $c;
}
function europe_scholarship_timing_valid(array $e): bool {
    if($e['deadline_mode']==='unknown')return $e['deadline_iso']===null&&ol_date_valid($e['deadline_date'])&&empty($e['opens_iso']);
    $reviewed=[
        'aalto-masters-excellence-scholarships-2027'=>['2027-01-05T23:59:00+02:00','2026-12-07T09:00:00+02:00'],
        'floodrisk-erasmus-mundus-scholarships-2027-2029'=>['2027-01-03T23:59:00+01:00',''],
        'imesc-erasmus-mundus-scholarships-2027-2029'=>['2027-01-26T12:00:00+01:00','2026-11-09T15:00:00+01:00'],
        'wintour-erasmus-mundus-scholarships-2027-2029'=>['2026-12-17T23:59:00+01:00',''],
    ];
    return isset($reviewed[$e['slug']])&&$e['deadline_mode']==='fixed'&&$e['deadline_date']===''&&[$e['deadline_iso'],$e['opens_iso']??'']===$reviewed[$e['slug']];
}
function europe_scholarship_expired(array $e,?int $now=null): bool {
    $now??=time();return $e['deadline_iso']!==null?(new DateTimeImmutable($e['deadline_iso']))->getTimestamp()<=$now:ubunifu_personal_expired($e,$now);
}
function europe_scholarship_input(array $e,string $checked): array {
    $in=curated_release_input($e,$checked);$in['deadline_mode']=$e['deadline_mode'];$in['deadline_date']=$e['deadline_date'];$in['instrument']='';$in['source_excerpt']='';
    if(!empty($e['opens_iso']))$in['opens_at']=(new DateTimeImmutable($e['opens_iso']))->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('Y-m-d\TH:i');
    return $in;
}
function europe_scholarship_result(array $r): array {
    if(!empty($r['public_visible'])&&!empty($r['public'])&&opportunity_person_visible_record($r)&&ol_directory_match(ol_public_record($r),'upcoming'))return ['state'=>'existing_upcoming_preserved','url'=>url(desk_path($r))];
    return ubunifu_personal_result($r);
}
function europe_scholarship_existing(array $entry,array $records): ?array {
    $title=mb_strtolower(trim($entry['title']));
    foreach($records as$r){
        if(($r['kind']??'')!=='opportunity')continue;
        $f=$r['public']['fields']??$r['fields']??[];
        if(in_array($r['slug']??null,$entry['aliases'],true)||in_array($r['research_origin']['identity']??'',array_filter([$entry['source_key'],$entry['related_source_key']??null]),true)||mb_strtolower(trim((string)($f['title']??'')))===$title||in_array($f['source_url']??null,array_column($entry['sources'],1),true)||($f['apply_url']??null)===$entry['apply_url'])return $r;
    }
    return null;
}
function europe_scholarship_release_import(int $uid): array {
    if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new RuntimeException('Configured website owner required.');
    $q=db()->prepare('SELECT id FROM users WHERE id=? AND is_active=1');$q->execute([$uid]);if(!$q->fetchColumn())throw new RuntimeException('Active owner required.');
    $catalog=europe_scholarship_release_catalog();$report=[];
    foreach($catalog['entries']as$entry){
        $slug=$entry['slug'];$key='curated.release.20261205.europe_scholarship.'.$slug;
        $result=comm_lock('desk.catalog',function()use($catalog,$entry,$slug,$key,$uid){
            $saved=comm_get($key);
            if(!empty($saved['record']))return europe_scholarship_result(desk_get($saved['record']));
            if(($existing=europe_scholarship_existing($entry,desk_all()))!==null)return europe_scholarship_result($existing);
            if(europe_scholarship_expired($entry))return ['state'=>'expired_before_release','url'=>null];
            if(gmdate('Y-m-d')>$catalog['review_through'])return ['state'=>'source_recheck_required','url'=>null];
            $q=db()->prepare('SELECT id FROM posts WHERE slug=?');$q->execute([$slug]);if($q->fetchColumn())return ['state'=>'existing_article_review_required','url'=>null];
            $category=category_by_slug($entry['topic']);if(!$category)throw new RuntimeException('Missing editorial category.');
            $input=europe_scholarship_input($entry,$catalog['checked_on']);
            $input['verification_notes']='Reviewed organiser scholarship and admission terms on '.$catalog['checked_on'].'. '.$entry['notice'];
            desk_fields($input,'opportunity',true);
            $body=opportunity_guide_body($entry,$entry['guide'],$catalog['guidance_note']);
            if(mb_strlen(strip_tags($body))<1000)throw new RuntimeException('Insufficient reviewed guide.');
            $r=desk_new($input,'opportunity',$uid,null,true,['file'=>$entry['source_file'],'checked'=>$catalog['checked_on'],'identity'=>$entry['source_key'],'ref'=>hash('sha256',json_encode($entry,JSON_THROW_ON_ERROR))]);
            $r['slug']=$slug;$r['curated_release']=$catalog['release'];$r['fields']['deadline_label']=$entry['deadline_label'];$r['fields']['support_label']=$entry['support'];$r['fields']['review_notice']=$entry['notice'];
            $r['lifecycle']=['sources'=>array_slice(array_column($entry['sources'],1),0,2),'date'=>$entry['deadline_date'],'reported'=>false];
            $r=desk_store($r,'reviewed_europe_individual_release',(string)$uid);
            comm_put($key,['record'=>$r['id'],'stage'=>'draft','source_digest'=>hash('sha256',json_encode($entry,JSON_THROW_ON_ERROR))]);
            db()->prepare('UPDATE posts SET slug=? WHERE id=?')->execute([$slug,$r['post_id']]);
            $post=writer_post_by_id((int)$r['post_id']);$p=desk_post_input($post);$p['content_html']=$body;$p['category_id']=(int)$category['id'];$p['is_selected']=0;$p['seo_title']=$entry['title'];$p['seo_description']=mb_substr($entry['summary'],0,300);$p['source_notes']=json_encode($entry['sources'],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            writer_save_post($p,$uid,false);
            $r=desk_update($r['id'],['version'=>$r['version'],'action'=>'approve','approval_ack'=>'1','person_eligible_ack'=>'1'],$uid);
            $r=desk_update($r['id'],['version'=>$r['version'],'action'=>'publish'],$uid);
            if(!opportunity_person_public_approval($r)||!opportunity_person_visible_record($r)||($r['public']['article']['content_html']??'')!==$body||($r['public']['fields']['deadline_date']??'')!==$entry['deadline_date']||($entry['deadline_iso']!==null&&($r['public']['fields']['deadline']??null)!==(new DateTimeImmutable($entry['deadline_iso']))->getTimestamp())||(!empty($entry['opens_iso'])&&($r['public']['fields']['opens_at']??null)!==(new DateTimeImmutable($entry['opens_iso']))->getTimestamp()))throw new RuntimeException('Scholarship publication readback failed: '.$slug);
            comm_put($key,['record'=>$r['id'],'stage'=>'published','public_digest'=>$r['public']['digest'],'at'=>time()]);
            return ['state'=>'published','url'=>url(desk_path($r))];
        });$report[]=['slug'=>$slug]+$result;
    }
    return $report;
}
