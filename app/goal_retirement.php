<?php
declare(strict_types=1);
/** Detect the retired personal numerical venture commitment, not unrelated
 * third-party opportunities mentioning a number of startups. */
function retired_goal_mentions(mixed $value): bool {
    if(is_array($value)){foreach($value as$v)if(retired_goal_mentions($v))return true;return false;}
    if(!is_string($value)||$value==='')return false;
    $s=html_entity_decode(strip_tags(str_replace(['</p>','</li>','<br>','<br/>']," ",$value)),ENT_QUOTES|ENT_HTML5,'UTF-8');
    $s=preg_replace('/\s+/u',' ',$s)??$s;
    if(preg_match('/\bMy enterprises\s*&\s*progress toward 30\b/iu',$s)===1)return true;
    // These exact generated report introductions belong to the retired
    // editorial/reporting sources, not independent articles about them.
    if(preg_match('/\\b(?:Goblis Group|Goblis Foundation)(?:[’\x27]s) source-approved report for\\b/iu',$s)===1)return true;
    return preg_match('/\b(?:goal|target|ambition|progress toward|establish or be directly involved in)\b[^.!?]{0,100}\b30\s+(?:successful\s+)?(?:startups|start-ups|ventures)\b|\b30\s+(?:successful\s+)?(?:startups|start-ups|ventures)\b[^.!?]{0,100}\b(?:by June 2030|Goal\s*2030|Goblis Group)\b|\bGoblis Group\b[^.!?]{0,120}\b(?:2,?030\s+permanent staff|30\s+successful startups)\b|\b2,?030\s+permanent staff\b[^.!?]{0,100}\b(?:Goblis Group|qualifying ventures|by June 2030)\b/iu',$s)===1;
}
/** Exact keys only; no other settings, sources, accounts, articles or receipts. */
function retired_goal_setting_keys(): array {
    $keys=[];
    foreach(['goblis_group','goblis_foundation']as$source)
        foreach(['url','token','snapshot']as$kind)$keys[]='impact.'.$kind.'.'.$source;
    return $keys;
}
function retired_goal_cleanup(): array {
    $pdo=db();
    if((int)$pdo->query("SELECT GET_LOCK('waithaka-impact-sync',10)")->fetchColumn()!==1)throw new RuntimeException('Could not lock retired impact feed settings.');
    try {
        return comm_lock('editorial.cycle.plan',static function()use($pdo):array{
            $keys=retired_goal_setting_keys();
            $pdo->beginTransaction();
            try {
                $marks=implode(',',array_fill(0,count($keys),'?'));
                $q=$pdo->prepare('DELETE FROM settings WHERE setting_key IN ('.$marks.')');$q->execute($keys);$removed=$q->rowCount();
                $old=comm_get('editorial.cycle.latest');$clean=communications_cycle_current_history($old);
                $pruned=count($old['rows']??[])-count($clean['rows']??[]);
                if($pruned>0){unset($clean['digest']);comm_put('editorial.cycle.latest',$clean);}
                $q=$pdo->prepare('SELECT COUNT(*) FROM settings WHERE setting_key IN ('.$marks.')');$q->execute($keys);
                if((int)$q->fetchColumn()!==0)throw new RuntimeException('Retired settings remain.');
                $pdo->commit();return ['retired_settings_removed'=>$removed,'retired_plan_rows_removed'=>$pruned,'retained_sources'=>array_keys(impact_sources())];
            }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        });
    }finally{$pdo->query("SELECT RELEASE_LOCK('waithaka-impact-sync')");}
}
