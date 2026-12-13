<?php
declare(strict_types=1);

/** Public person-focused categories. Stable persisted type keys are retained.
 * Editorial topics, geography, eligibility, lifecycle and institutional
 * collections are independent dimensions, not interchangeable categories. */
function opportunity_public_categories():array {
    return [
        'scholarship'=>'Scholarships',
        'fellowship'=>'Fellowships',
        'research'=>'Research opportunities',
        'grant'=>'Individual grants',
        'training'=>'Courses and training',
        'competition'=>'Competitions and awards',
        'accelerator'=>'Founder programmes',
        'startup-capital'=>'Founder funding',
        'conference'=>'Conferences and events',
        'call'=>'Other calls',
    ];
}
function opportunity_public_category_label(mixed $type):string {
    return is_string($type)?(opportunity_public_categories()[$type]??'Category needs review'):'Category needs review';
}
/** Exact source identities from the retained 5 December reviewed transfer.
 * These are not a new eligibility approval, source check or live feed. */
function opportunity_ubunifu_reviewed_categories():array {
    return [
        'mastercard-cambridge-scholars-2027-2028'=>['source'=>'mastercard-cambridge-scholars-2027-2028','type'=>'scholarship'],
        'rufford-small-grants-nature-conservation'=>['source'=>'rufford-small-grants','type'=>'grant'],
        'thrive-fellowship-summer-2027'=>['source'=>'thrive-fellowship-summer-2027','type'=>'fellowship'],
        'idea-wild-equipment'=>['source'=>'idea-wild-equipment','type'=>'grant'],
        'pulitzer-africa-reporting'=>['source'=>'pulitzer-africa-reporting','type'=>'grant'],
        'prince-claus-relief'=>['source'=>'prince-claus-relief','type'=>'grant'],
        'front-line-protection'=>['source'=>'front-line-protection','type'=>'grant'],
        'fao-elearning-academy'=>['source'=>'fao-elearning-academy','type'=>'training'],
        'uncc-learn-self-paced'=>['source'=>'uncc-learn-self-paced','type'=>'training'],
        'growthafrica-sama-innovation-cafe-kenya-cohort-1'=>['source'=>'growthafrica-sama-innovation-cafe-kenya-cohort-1','type'=>'training'],
    ];
}
function opportunity_ubunifu_category_review(array $r):?array {
    // Bind the original recorded transfer, not a matching title, generic
    // Ubunifu keyword or a later independently reviewed personal listing.
    $origin=$r['research_origin']??[];
    if(($origin['file']??null)!=='ubunifu-personal-opportunities-20261205.json'&&($r['curated_release']??null)!=='ubunifu-personal-opportunities-20261205')return null;
    $slug=(string)($r['slug']??'');$expected=opportunity_ubunifu_reviewed_categories()[$slug]??null;
    $actual=$r['public']['fields']['type']??$r['fields']['type']??null;
    $state='review_required';
    if($expected&&($origin['identity']??null)===$expected['source']&&$actual===$expected['type'])$state='matched';
    return ['slug'=>$slug,'source'=>(string)($origin['identity']??''),'current'=>is_string($actual)?$actual:'','expected'=>$expected['type']??null,'state'=>$state];
}
/** Owner review page inventory of saved public snapshots, including held ones.
 * Does not infer freshness, reopen, rewrite approval digests or publish. */
function opportunity_category_audit(array $records):array {
    $counts=array_fill_keys(array_keys(opportunity_public_categories()),0);$current=$counts;$upcoming=$counts;$source=[];$unknown=0;$held=0;$unknownRecords=[];
    foreach($records as$r){
        if(($r['kind']??null)!=='opportunity'||!is_array($r['public']['fields']??null)||!empty($r['public']['fields']['sponsored']))continue;
        $type=$r['public']['fields']['type']??null;
        if(!is_string($type)||!array_key_exists($type,$counts)){
            $unknown++;$unknownRecords[]=['id'=>(string)($r['id']??''),'title'=>(string)($r['public']['fields']['title']??$r['slug']??'Untitled'),'type'=>is_string($type)?$type:'Missing'];
        }elseif(!empty($r['public_visible'])&&($r['state']??'')!=='withdrawn'&&opportunity_person_visible_record($r)){
            $counts[$type]++;$public=ol_public_record($r);
            if(ol_directory_match($public,''))$current[$type]++;
            elseif(ol_directory_match($public,'upcoming'))$upcoming[$type]++;
        }
        if(($check=opportunity_ubunifu_category_review($r))!==null){
            if($check['state']!=='matched')$held++;
            $source[]=$check+['title'=>(string)($r['public']['fields']['title']??$check['slug']),'id'=>(string)($r['id']??'')];
        }
    }
    usort($source,static fn($a,$b)=>[$a['state']==='matched',$a['slug']]<=>[$b['state']==='matched',$b['slug']]);
    return ['counts'=>$counts,'current'=>$current,'upcoming'=>$upcoming,'unknown'=>$unknown,'unknown_records'=>$unknownRecords,'ubunifu'=>$source,'ubunifu_review_required'=>$held];
}
