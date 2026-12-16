<?php
declare(strict_types=1);
/** Owner-only, source-controlled research ledger; never publishes or contacts anyone. */
function opportunity_editorial_research(): array {
    $sources=[
        'greece-personal-opportunities-20261205.json'=>'Greece',
        'europe-personal-opportunities-transfer-20261205.json'=>'Europe — initial transfer',
        'europe-personal-opportunities-transfer-extension-20261205.json'=>'Europe — extension',
        'portugal-personal-opportunities-transfer-20261205.json'=>'Portugal',
        'cyprus-personal-opportunities-reviewed-20261205.json'=>'Cyprus',
        'malta-personal-opportunities-reviewed-20261205.json'=>'Malta',
        'kenya-unaoc-generation-dialogue-reviewed-20261205.json'=>null,
    ];
    $directory=__DIR__.'/content/';
    $files=glob($directory.'*-personal-opportunities-*.json');
    if($files===false)throw new RuntimeException('Research source enumeration failed.');
    // Discover future reviewed/transfer country files only. Other repository JSON
    // and user-supplied paths are never read. The original mixed transfer files
    // remain explicitly registered for backward compatibility.
    foreach($files as$path){
        $file=basename($path);
        if(isset($sources[$file]))continue;
        if(preg_match('/^[a-z][a-z0-9-]{0,79}-personal-opportunities-(?:reviewed|transfer)-[0-9]{8}\.json$/D',$file)!==1)continue;
        $sources[$file]=null;
    }
    $batches=[];
    foreach($sources as$file=>$label){
        $j=json_decode((string)file_get_contents($directory.$file),true,512,JSON_THROW_ON_ERROR);
        if(!is_array($j))throw new RuntimeException('Invalid personal research source: '.$file);
        if($label===null){
            if(!in_array($j['schema']??null,['waithaka-personal-opportunity-review/v1','waithaka-personal-opportunity-transfer/v1'],true)
                ||($j['owner']??null)!=='Waithaka Ndegwa'
                ||!is_string($j['source_country']??null)||trim($j['source_country'])===''
                ||!is_string($j['publication_state']??null)||!preg_match('/(?:research|review)/i',$j['publication_state'])
                ||!preg_match('/(?:not_live|not_public|not_published)/i',$j['publication_state']))
                throw new RuntimeException('Unrecognised private personal research batch: '.$file);
            $label=trim($j['source_country']);
        }
        $items=$j['items']??$j['entries']??null;
        if(!is_array($items)||!array_is_list($items))throw new RuntimeException('Missing research records: '.$file);
        if($items===[]){
            $excluded=opportunity_editorial_research_exclusions_only($j,$file);
            $batches[]=['name'=>$label,'file'=>$file,'state'=>(string)$j['publication_state'],'checked'=>(string)($j['checked_at']??$j['checked_on']??''),'items'=>[],'excluded'=>$excluded];
            continue;
        }
        $seen=[];$eligible=[];$unverified=[];
        foreach($items as$item){
            if(!is_array($item)||opportunity_editorial_research_title($item)==='')throw new RuntimeException('Invalid research record: '.$file);
            // Explicit Africa eligibility is mandatory, including for private draft selection.
            // Country-name matches, historical applications and European-only calls are not sufficient.
            if(($item['africa_benefit_verified']??false)!==true){$unverified[]=$item;continue;}
            $key=opportunity_editorial_research_identity($item);
            if(isset($seen[$key]))throw new RuntimeException('Duplicate Africa-eligible research identity within batch: '.$file);
            $seen[$key]=true;$eligible[]=$item;
        }
        if($eligible===[])continue;
        $batches[]=['name'=>$label,'file'=>$file,'state'=>(string)($j['publication_state']??'Research only'),'checked'=>(string)($j['checked_at']??$j['checked_on']??''),'items'=>$eligible,'screening'=>opportunity_editorial_research_mixed_screening($j,$unverified)];
    }
    return $batches;
}
/** A reviewed, explicitly private exclusion-only batch is valid evidence of screening, not a draft source. */
function opportunity_editorial_research_exclusions_only(array $data,string $file): array {
    $excluded=$data['excluded']??null;
    if(($data['schema']??null)!=='waithaka-personal-opportunity-review/v1'||($data['owner']??null)!=='Waithaka Ndegwa'
        ||($data['publication_state']??null)!=='private_research_not_live_not_public'
        ||($data['items']??null)!==[]||!is_array($excluded)||!array_is_list($excluded)||$excluded===[])
        throw new RuntimeException('Missing research records or valid exclusion-only screening: '.$file);
    foreach($excluded as$row){
        if(!is_array($row)||!is_string($row['name']??null)||trim($row['name'])===''
            ||!is_string($row['reason']??null)||trim($row['reason'])===''
            ||!is_string($row['official_url']??null)||opportunity_editorial_research_url($row)==='')
            throw new RuntimeException('Invalid exclusion-only screening record: '.$file);
    }
    return $excluded;
}
/** Mixed-batch exclusions and duplicate cross-references are private screening evidence.
 * Never merge these into selectable items or infer eligibility from a historical note.
 * Distinct recorded screening entries are retained even when names/URLs repeat.
 */
function opportunity_editorial_research_mixed_screening(array $data,array $unverified=[]): array {
    $rows=[];
    $groups=['excluded'=>'Excluded','exclusions'=>'Excluded','excluded_local_sources'=>'Excluded local source','existing_not_duplicated'=>'Existing programme / duplicate avoided','existing_items_not_duplicated'=>'Existing programme / duplicate avoided','urgent_holds'=>'Verification hold','unverified_items'=>'Africa eligibility not verified'];
    foreach($groups as$key=>$label){
        $group=$key==='unverified_items'?$unverified:($data[$key]??[]);
        if(!is_array($group))continue;
        foreach($group as$row){
            if(is_string($row)&&trim($row)!=='')$row=['name'=>$row];
            if(!is_array($row))continue;
            $name=opportunity_editorial_research_text($row['name']??$row['title']??$row['canonical_programme_id']??$row['key']??'');
            $reason=opportunity_editorial_research_text($row['reason']??$row['note']??$row['canonical_handling']??$row['verification_hold']??$row['next_action']??$row['eligibility']??'');
            if($name==='')$name=$reason!==''?'Recorded screening note':'Unnamed screening record';
            $link='';
            foreach(['official_url','url','source_url','source_confirmed']as$field){
                if(!is_string($row[$field]??null))continue;
                try{$link=desk_url($row[$field]);if($link!=='')break;}catch(InvalidArgumentException){}
            }
            $rows[]=['group'=>$label,'name'=>$name,'reason'=>$reason,'status'=>opportunity_editorial_research_text($row['status']??''),
                'deadline'=>opportunity_editorial_research_text($row['deadline']??$row['deadline_date']??''),
                'programme'=>opportunity_editorial_research_text($row['canonical_programme_id']??''),
                'source_file'=>opportunity_editorial_research_text($row['file']??$row['existing_file']??''),'source_url'=>$link];
        }
    }
    return $rows;
}
function opportunity_editorial_research_text(mixed $value): string {
    if(is_array($value))return implode("\n",array_filter($value,'is_string'));
    return is_string($value)?trim($value):'';
}
function opportunity_editorial_research_title(array $item): string {
    return opportunity_editorial_research_text($item['name']??$item['title']??'');
}
function opportunity_editorial_research_identity(array $item): string {
    foreach(['canonical_key','existing_canonical_slug','original_key','key','slug']as$key){
        if(is_string($item[$key]??null)&&trim($item[$key])!=='')return mb_strtolower(trim($item[$key]));
    }
    return mb_strtolower(opportunity_editorial_research_title($item));
}
function opportunity_editorial_research_ref(string $file,array $item): string {
    return hash('sha256',json_encode([$file,$item],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
function opportunity_editorial_research_selection(string $ref): array {
    if(preg_match('/^[a-f0-9]{64}$/D',$ref)!==1)throw new InvalidArgumentException('Select a current research record.');
    foreach(opportunity_editorial_research()as$b)foreach($b['items']as$item){
        if(hash_equals(opportunity_editorial_research_ref($b['file'],$item),$ref))
            return ['file'=>$b['file'],'checked'=>$b['checked'],'identity'=>opportunity_editorial_research_identity($item),'ref'=>$ref,'item'=>$item];
    }
    throw new InvalidArgumentException('Research source has changed or is unavailable. Return to the research ledger.');
}
function opportunity_editorial_research_url(array $item): string {
    foreach(['official_url','apply_url','application_url']as$key){
        $value=$item[$key]??null;
        if(!is_string($value)||$value==='')continue;
        try{return desk_url($value);}catch(InvalidArgumentException){}
    }
    return '';
}
/** A source-supplied application route, not proof that the form is available. */
function opportunity_editorial_research_apply_url(array $item): string {
    foreach(['application_url','apply_url']as$key){
        if(!is_string($item[$key]??null))continue;
        try{$value=desk_url($item[$key]);if($value!=='')return $value;}catch(InvalidArgumentException){}
    }
    return '';
}
/** No inferred deadlines, award currency, countries or source-verification date. */
function opportunity_editorial_research_prefill(array $selection): array {
    $item=$selection['item'];$title=opportunity_editorial_research_title($item);
    $fields=['title'=>mb_substr($title,0,180),'organisation'=>mb_substr(opportunity_editorial_research_text($item['organisation']??''),0,180),
        'summary'=>mb_substr(opportunity_editorial_research_text($item['summary']??''),0,800),
        'description'=>opportunity_editorial_research_text($item['summary']??''),
        'eligibility'=>opportunity_editorial_research_text($item['eligibility']??$item['eligible_audience']??''),
        'countries'=>opportunity_editorial_research_text($item['countries']??$item['eligible_countries']??''),
        'benefits'=>opportunity_editorial_research_text($item['benefits']??$item['benefit']??$item['support']??$item['award_type']??''),
        'conditions'=>opportunity_editorial_research_text($item['conditions']??''),
        'steps'=>opportunity_editorial_research_text($item['steps']??''),
        'source_url'=>opportunity_editorial_research_url($item),'apply_url'=>opportunity_editorial_research_apply_url($item),'deadline_mode'=>'unknown','deadline'=>'','deadline_date'=>'','verified_on'=>''];
    if(is_string($item['type']??null)&&isset(desk_types()[$item['type']]))$fields['type']=$item['type'];
    // Historical research stays private. Do not treat a saved status, headline
    // deadline, or a host institution's award as verified direct eligibility.
    $notes=['Research source: '.$selection['file'],'Source review date: '.$selection['checked'],'Verify original call, applicant route, award and country eligibility before approval. Check exact round and duplicates; never treat research notes as official evidence.'];
    foreach(['type','status','application_route_checked_on','application_route_review','open_date','opening_date','open_time','deadline_label','deadline','deadline_date','deadline_at_utc','deadline_time','deadline_eat','deadline_note','date_note','source_conflict','canonical_handling','verification_hold','next_action','notice','eligible_region','indexed_source_rechecked_at','indexed_source_readback']as$key){
        $value=opportunity_editorial_research_text($item[$key]??'');if($value!=='')$notes[]=$key.': '.$value;
    }
    $fields['verification_notes']=mb_substr(implode("\n",$notes),0,5000);
    return $fields;
}
/** A curated programme identifier denotes an exact intake/round, not merely an organiser. */
function opportunity_editorial_research_programme(array $item): ?string {
    $id=$item['canonical_programme_id']??null;
    return is_string($id)&&preg_match('/^[A-Z0-9][A-Z0-9:._-]{1,159}$/D',$id)===1?$id:null;
}
/** Resolve known programme IDs using the original source file AND research identity.
 * Never trust a similarly named programme or a URL shared by different rounds.
 */
function opportunity_editorial_research_programme_index(array $batches): array {
    $index=[];
    foreach($batches as$b)foreach($b['items']as$item){
        $id=opportunity_editorial_research_programme($item);
        if($id!==null)$index[$b['file']][opportunity_editorial_research_identity($item)]=$id;
    }
    return $index;
}
/** Exact key/title/canonical-slug/curated programme match. Shared organiser URLs are not identity. */
function opportunity_editorial_research_duplicate(array $selection,array $records,?array $programmeIndex=null): ?string {
    $item=$selection['item'];$title=mb_strtolower(opportunity_editorial_research_title($item));
    $slugs=array_filter([$item['existing_canonical_slug']??null,$item['slug']??null],'is_string');
    $programme=opportunity_editorial_research_programme($item);
    if($programme!==null&&$programmeIndex===null)$programmeIndex=opportunity_editorial_research_programme_index(opportunity_editorial_research());
    foreach($records as$r){
        if(($r['kind']??'')!=='opportunity')continue;
        $origin=$r['research_origin']??[];
        $identity=is_string($origin['identity']??null)?mb_strtolower(trim($origin['identity'])):'';
        $sameProgramme=$programme!==null&&is_string($origin['file']??null)&&$identity!==''
            &&($programmeIndex[$origin['file']][$identity]??null)===$programme;
        if($sameProgramme||($identity!==''&&$identity===mb_strtolower(trim($selection['identity'])))||in_array($r['slug']??null,$slugs,true)
            ||mb_strtolower(trim((string)($r['fields']['title']??'')))===$title)return (string)$r['id'];
    }
    return null;
}

/** Dates copied from private research are review hints, never confirmed closing times or publication status.
 * Conflicting or invalid date-only fields are omitted from this queue, but their records remain in the full ledger.
 */
function opportunity_editorial_research_review_date(array $item): ?string {
    $dates=[];
    foreach(['deadline','deadline_date']as$key){
        $value=$item[$key]??null;
        if($value===null||$value==='')continue;
        if(!is_string($value)||preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value)!==1)return null;
        [$year,$month,$day]=array_map('intval',explode('-',$value));
        if(!checkdate($month,$day,$year))return null;
        $dates[$value]=true;
    }
    return count($dates)===1?(string)array_key_first($dates):null;
}
/** Use an explicit UTC instant only for the private review calendar. The source
 * date and the exact selection snapshot remain intact. Do not parse prose or
 * invent a time for date-only records. Keep conflicting facts in the ledger.
 */
function opportunity_editorial_research_nairobi_hint(array $item): ?array {
    $date=opportunity_editorial_research_review_date($item);
    if($date===null)return null;
    $utc=$item['deadline_at_utc']??null;
    if($utc===null||$utc==='')return ['date'=>$date,'time'=>''];
    if(!is_string($utc)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$utc))return null;
    $format='Y-m-d\TH:i:s\Z';
    $at=DateTimeImmutable::createFromFormat('!'.$format,$utc,new DateTimeZone('UTC'));
    if(!$at||$at->format($format)!==$utc)return null;
    // No source calendar date outside the world's UTC offsets can describe this instant.
    if($date<$at->modify('-12 hours')->format('Y-m-d')||$date>$at->modify('+14 hours')->format('Y-m-d'))return null;
    $local=$at->setTimezone(new DateTimeZone('Africa/Nairobi'));
    $eat=$item['deadline_eat']??'';
    if($eat!==''&&$eat!==$local->format('Y-m-d H:i').' EAT')return null;
    return ['date'=>$local->format('Y-m-d'),'time'=>$local->format($local->format('s')==='00'?'H:i':'H:i:s').' EAT'];
}
/** A read-only calendar of dates requiring editorial checks, including conditional and held calls.
 * Does not change existing source data, deduplicate potentially distinct award routes, or infer an open status.
 */
function opportunity_editorial_research_deadline_queue(array $batches,?DateTimeImmutable $today=null): array {
    $zone=new DateTimeZone('Africa/Nairobi');
    $today=($today??new DateTimeImmutable('now',$zone))->setTimezone($zone)->setTime(0,0);
    $first=$today->format('Y-m-d');$last=$today->modify('+30 days')->format('Y-m-d');
    $rows=[];
    foreach($batches as$b)foreach($b['items']as$item){
        if(($item['africa_benefit_verified']??false)!==true)continue;
        $hint=opportunity_editorial_research_nairobi_hint($item);
        if($hint===null||$hint['date']<$first||$hint['date']>$last)continue;
        $rows[]=$hint+['title'=>opportunity_editorial_research_title($item),'batch'=>$b['name'],'status'=>opportunity_editorial_research_text($item['status']??''),'ref'=>opportunity_editorial_research_ref($b['file'],$item)];
    }
    usort($rows,static fn($a,$b)=>[$a['date'],$a['time'],$a['title'],$a['ref']]<=>[$b['date'],$b['time'],$b['title'],$b['ref']]);
    return $rows;
}

/** Recorded opening dates are source-calendar hints, not inferred availability.
 * Reject malformed or conflicting explicit aliases; never derive dates from a status label.
 */
function opportunity_editorial_research_opening_date(array $item): ?string {
    $dates=[];
    foreach(['open_date','opening_date']as$key){
        $value=$item[$key]??null;
        if($value===null||$value==='')continue;
        if(!is_string($value)||preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value)!==1)return null;
        [$year,$month,$day]=array_map('intval',explode('-',$value));
        if(!checkdate($month,$day,$year))return null;
        $dates[$value]=true;
    }
    if(count($dates)!==1)return null;
    $date=(string)array_key_first($dates);
    $deadline=opportunity_editorial_research_review_date($item);
    return $deadline!==null&&$deadline<$date?null:$date;
}
/** Separate opening-date watch: seven previous Nairobi dates through 30 future dates.
 * The source dates remain unverified; do not turn an elapsed date into an open call.
 * Unverified Africa eligibility and screening-only rows cannot enter this queue.
 */
function opportunity_editorial_research_opening_queue(array $batches,?DateTimeImmutable $today=null): array {
    $zone=new DateTimeZone('Africa/Nairobi');
    $today=($today??new DateTimeImmutable('now',$zone))->setTimezone($zone)->setTime(0,0);
    $dateToday=$today->format('Y-m-d');
    $first=$today->modify('-7 days')->format('Y-m-d');
    $last=$today->modify('+30 days')->format('Y-m-d');
    $rows=[];
    foreach($batches as$b)foreach($b['items']as$item){
        if(($item['africa_benefit_verified']??false)!==true)continue;
        $date=opportunity_editorial_research_opening_date($item);
        if($date===null||$date<$first||$date>$last)continue;
        $rows[]=['date'=>$date,'title'=>opportunity_editorial_research_title($item),'batch'=>$b['name'],
            'status'=>opportunity_editorial_research_text($item['status']??''),
            'timing'=>$date<$dateToday?'Earlier recorded date':($date===$dateToday?'Recorded today':'Forthcoming recorded date'),
            'ref'=>opportunity_editorial_research_ref($b['file'],$item)];
    }
    usort($rows,static fn($a,$b)=>[$a['date'],$a['title'],$a['ref']]<=>[$b['date'],$b['title'],$b['ref']]);
    return $rows;
}

/** Reconcile research source rows with existing local editorial records.
 * Counts are per research row, not distinct awards or verified live publications.
 * No private record fields are returned and no research is modified.
 */
function opportunity_editorial_research_progress(array $batches,array $records): array {
    $index=opportunity_editorial_research_programme_index($batches);
    $byId=[];
    foreach($records as$r)if(($r['kind']??'')==='opportunity'&&is_string($r['id']??null)&&$r['id']!=='')$byId[$r['id']]=$r;
    $matches=[];$counts=['matched'=>0,'unmatched'=>0,'snapshot_visible'=>0];$distinct=[];
    foreach($batches as$b)foreach($b['items']as$item){
        if(($item['africa_benefit_verified']??false)!==true)continue;
        $ref=opportunity_editorial_research_ref($b['file'],$item);
        $selection=['file'=>$b['file'],'identity'=>opportunity_editorial_research_identity($item),'item'=>$item];
        $id=opportunity_editorial_research_duplicate($selection,array_values($byId),$index);
        if($id===null||!isset($byId[$id])){$counts['unmatched']++;continue;}
        $r=$byId[$id];$state=$r['state']??'unknown';
        if(!in_array($state,['submitted','draft','review','approved','scheduled','published','closed','withdrawn'],true))$state='unknown';
        $visible=!empty($r['public_visible'])&&!empty($r['public'])&&$state!=='withdrawn';
        $matches[$ref]=['id'=>$id,'state'=>$state,'snapshot_visible'=>$visible];
        $counts['matched']++;if($visible)$counts['snapshot_visible']++;
        $distinct[$id]=true;
    }
    return ['counts'=>$counts,'distinct_records'=>count($distinct),'matches'=>$matches];
}
