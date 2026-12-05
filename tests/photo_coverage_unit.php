<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/editorial_photo_coverage.php';
$n=0;function pc_ok(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);$GLOBALS['n']++;}
$photo=['url'=>'https://example.invalid/photo.jpg','real_photo'=>true,'credit'=>'Reviewed photographer','source'=>'https://example.invalid/source','license_url'=>'https://example.invalid/licence'];
pc_ok(epc_classify($photo,$photo)==='reviewed','Exact selected reviewed local asset');
pc_ok(epc_classify($photo,null)==='custom_review','Unbound real-photo flag is not provenance');
pc_ok(epc_classify(array_replace($photo,['url'=>'https://example.invalid/other.jpg']),$photo)==='custom_review','Different custom asset not verified');
pc_ok(epc_classify(['url'=>'https://example.invalid/generated.jpg','caption'=>'AI-generated editorial composite'],$photo)==='illustration','Illustration caption overrides absent flag');
pc_ok(epc_classify($photo+['illustration'=>true],$photo)==='illustration','Conflicting flags cannot count as verified');
pc_ok(epc_classify(null,$photo)==='missing','Missing selected image stays missing');
$rows=[
 epc_row('articles','article','Article','/my-thoughts/article','/write/edit/1',['url'=>'/a.jpg','illustration'=>true],null,'Published article',1),
 epc_row('opportunities','urgent','Urgent','/opportunities/urgent','/write/desk/a',null,null,'Closing soon',0),
 epc_row('opportunities','closed','Closed','/opportunities/closed','/write/desk/b',['url'=>'/old.jpg'],null,'Closed',4),
 epc_row('articles','reviewed','Reviewed','/my-thoughts/reviewed','/write/edit/2',$photo,$photo,'Published article',1)
];
pc_ok(epc_counts($rows)===['reviewed'=>1,'illustration'=>1,'custom_review'=>1,'missing'=>1],'Distinct coverage counts');
pc_ok(array_column(epc_filter($rows,'needs_review','all'),'slug')===['urgent','article','closed'],'Unresolved coverage priority and scope');
pc_ok(array_column(epc_filter($rows,'reviewed','articles'),'slug')===['reviewed'],'Reviewed photo filter');
pc_ok(array_column(epc_filter($rows,'all','opportunities'),'slug')===['urgent','closed'],'Opportunity scope filter');
$routes=file_get_contents(dirname(__DIR__).'/app/publishing_desk_routes.php');
pc_ok(str_contains($routes,"'/write/desk/photo-coverage'")&&str_contains($routes,"journeys_method(['GET','HEAD']);require_once __DIR__.'/editorial_photo_coverage.php'"),'Photo inventory uses read-only owner desk route');
echo "PASS: ".$n." photography coverage checks.\n";
