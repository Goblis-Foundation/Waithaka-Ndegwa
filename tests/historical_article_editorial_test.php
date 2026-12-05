<?php
declare(strict_types=1);
$root=dirname(__DIR__).'/app/content/';$count=0;
foreach(glob($root.'*.html')as$file){
    $html=(string)file_get_contents($file);
    $doc=new DOMDocument();@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);
    foreach($doc->getElementsByTagName('p')as$p){
        $text=$p->textContent;
        if(!preg_match('/\b(?:my earlier|in an earlier|in a previous|in my previous|earlier note|previous note|earlier article|previous article|previously wrote|earlier piece|previous piece)\b/i',$text))continue;
        $linked=false;
        foreach($p->getElementsByTagName('a')as$a)if(preg_match('~^(?:https://www\.waithakandegwa\.com)?/my-thoughts/[a-z0-9-]+$~D',$a->getAttribute('href')))$linked=true;
        if(!$linked)throw new RuntimeException('Unlinked earlier-publication reference: '.basename($file));
    }
    $count++;
}
if($count<12)throw new RuntimeException('Historical article inventory incomplete.');
echo "PASS: ".$count." source-controlled essays checked for unlinked earlier-publication references.\n";
