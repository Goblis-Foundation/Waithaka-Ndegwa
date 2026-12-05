<?php
declare(strict_types=1);
/** Local, read-only editorial backlog. This is not a live remote browser audit. */
function epc_classify(?array $image,?array $reviewed): string {
    if(!$image||empty($image['url']))return 'missing';
    if(!empty($image['illustration'])||preg_match('~(?:ai[- ]generated|editorial (?:illustration|composite)|illustrative composite)~i',(string)($image['caption']??'')))return 'illustration';
    // A custom image or creative may carry arbitrary flags. Verify the actual selected local asset against the reviewed catalogue.
    if($reviewed&&!empty($reviewed['real_photo'])&&!empty($image['real_photo'])&&$image['url']===$reviewed['url']&&!empty($reviewed['credit'])&&!empty($reviewed['source'])&&!empty($reviewed['license_url']))return 'reviewed';
    return 'custom_review';
}
function epc_labels(): array {
    return ['reviewed'=>'Reviewed catalogue photo','illustration'=>'Illustration — photo needed','custom_review'=>'Custom image — provenance review','missing'=>'Missing image'];
}
function epc_row(string $scope,string $slug,string $title,string $public,string $edit,?array $image,?array $reviewed,string $status,int $priority): array {
    return ['scope'=>$scope,'slug'=>$slug,'title'=>$title,'public'=>$public,'edit'=>$edit,'coverage'=>epc_classify($image,$reviewed),'status'=>$status,'priority'=>$priority,'photo_assigned'=>$reviewed!==null];
}
function epc_inventory(): array {
    $rows=[];$now=time();
    // Use the same publication predicate as My Thoughts. Read only public article records.
    $posts=db()->query('SELECT p.id,p.slug,p.title,p.standfirst,p.content_html,p.featured_image,p.featured_image_alt,p.featured_image_caption,c.name category_name,c.slug category_slug FROM posts p LEFT JOIN categories c ON c.id=p.category_id WHERE '.editorial_public_where().' ORDER BY p.published_at DESC,p.id DESC')->fetchAll();
    foreach($posts as$p){
        $slug=(string)$p['slug'];$reviewed=ep_photo($slug,'articles');
        $rows[]=epc_row('articles',$slug,(string)$p['title'],'/my-thoughts/'.$slug,'/write/edit/'.(int)$p['id'],abp_post_image($p),$reviewed,'Published article',1);
    }
    // Use the same individual-scope and public-snapshot gates as public discovery.
    // The existing bounded Publishing Desk catalogue is authoritative here; no private drafts or client creatives.
    foreach(desk_public_list('opportunity',true)as$r){
        if(!opportunity_person_visible_record($r)||!empty($r['public']['fields']['sponsored']))continue;
        $slug=(string)$r['slug'];$public=ol_public_record($r);$post=$r['public']['article']??[];$reviewed=ep_photo($slug,'opportunities');
        $priority=ol_archived($public,$now)?5:(ol_closed($public,$now)?4:(ol_upcoming($public,$now)?2:(ol_directory_match($public,'soon',$now)?0:2)));
        $rows[]=epc_row('opportunities',$slug,(string)($r['public']['fields']['title']??$post['title']??'Untitled opportunity'),desk_path($r),'/write/desk/'.$r['id'],eb_record_image($r,$post,false),$reviewed,ol_status($public,$now),$priority);
    }
    return $rows;
}
function epc_counts(array $rows): array {
    $out=array_fill_keys(array_keys(epc_labels()),0);
    foreach($rows as$r)if(isset($out[$r['coverage']??'']))$out[$r['coverage']]++;
    return $out;
}
function epc_filter(array $rows,string $filter,string $scope): array {
    $rows=array_values(array_filter($rows,static fn($r)=>($scope==='all'||$r['scope']===$scope)&&($filter==='all'||($filter==='needs_review'?$r['coverage']!=='reviewed':$r['coverage']===$filter))));
    // Soon-closing opportunities first, then articles, other current/upcoming calls, closed/archive.
    // Missing and illustrated banners precede unclassified custom assets within each priority.
    $rank=['missing'=>0,'illustration'=>1,'custom_review'=>2,'reviewed'=>3];
    usort($rows,static fn($a,$b)=>$a['priority']<=>$b['priority']?:($rank[$a['coverage']]??9)<=>($rank[$b['coverage']]??9)?:strcasecmp($a['title'],$b['title'])?:strcmp($a['public'],$b['public']));
    return $rows;
}
