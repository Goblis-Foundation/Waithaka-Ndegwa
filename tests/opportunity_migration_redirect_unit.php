<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/opportunity_migration_redirect.php';

foreach([
    ['/opportunities',[]],
    ['/opportunities',['type'=>'training']],
    ['/opportunities/country/kenya',[]],
    ['/opportunities/country/senegal',['type'=>'fellowship']],
    ['/opportunities/suggest',[]],
] as [$path,$query]){
    if(wk_opportunity_migration_target($path,$query)!==null)throw new RuntimeException('Public Opportunities must render locally: '.$path);
}
foreach([
    ['/write/opportunities',[]],
    ['/write/opportunities',['token'=>'secret']],
    ['/write/opportunities/review/abc',['next'=>'https://evil.test']],
] as [$path,$query]){
    if(wk_opportunity_migration_target($path,$query)!=='/write/desk/reviews')throw new RuntimeException('Legacy Writer opportunity route must stay on-site: '.$path);
}
if(wk_opportunity_migration_target('/about',[])!==null)throw new RuntimeException('Unrelated route changed');
echo "PASS public Opportunities is local; only retired Writer routes redirect to the local review workspace.\n";
