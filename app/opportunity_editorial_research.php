<?php
declare(strict_types=1);
/** Read-only private source ledger; never creates or publishes a catalogue record. */
function opportunity_editorial_research(): array {
    $sources=[
        'greece-personal-opportunities-20261205.json'=>'Greece',
        'europe-personal-opportunities-transfer-20261205.json'=>'Europe — initial transfer',
        'europe-personal-opportunities-transfer-extension-20261205.json'=>'Europe — extension',
        'portugal-personal-opportunities-transfer-20261205.json'=>'Portugal',
        'cyprus-personal-opportunities-reviewed-20261205.json'=>'Cyprus',
        'malta-personal-opportunities-reviewed-20261205.json'=>'Malta',
    ];
    $batches=[];
    foreach($sources as$file=>$name){
        $j=json_decode((string)file_get_contents(__DIR__.'/content/'.$file),true,512,JSON_THROW_ON_ERROR);
        $items=$j['items']??$j['entries']??[];
        $batches[]=['name'=>$name,'file'=>$file,'state'=>(string)($j['publication_state']??'Research only'),'checked'=>(string)($j['checked_at']??$j['checked_on']??''),'items'=>$items];
    }
    return $batches;
}
function opportunity_editorial_research_url(array $item): string {
    foreach(['official_url','apply_url','application_url']as$key){
        $value=$item[$key]??null;
        if(!is_string($value)||$value==='')continue;
        try{return desk_url($value);}catch(InvalidArgumentException){}
    }
    return '';
}
