<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||count($argv)!==2)exit(2);
$out=realpath($argv[1]);if(!$out||!str_starts_with($out,sys_get_temp_dir().'/')&&!str_starts_with($out,(string)getenv('RUNNER_TEMP').'/'))throw new RuntimeException('Use a disposable fixture directory.');
$CONFIG=['app_env'=>'testing','base_url'=>'http://127.0.0.1:8125','timezone'=>'Africa/Nairobi','app_key'=>'local-only-fixture-'.str_repeat('x',40)];$APP_INSTALLED=false;$_SESSION=[];$_GET=[];
foreach(['functions','location','reader','contact_experience','publishing_desk_policy','commercial_control','experience_workflows','promotion_experience','analytics','discovery','journeys','enterprises','opportunity_countries']as$m)require_once dirname(__DIR__).'/app/'.$m.'.php';
function ef_render(string $view,array $data=[]):string{extract($data,EXTR_SKIP);ob_start();include dirname(__DIR__).'/views/'.$view.'.php';return (string)ob_get_clean();}
function ef_page(string $body,bool $workspace=false):string{
 $styles=$workspace?['write','workspace','workspace-polish','unified-experience']:['site','experience','personal-refresh','brand-refresh','unified-experience','article-groups'];$head='';foreach($styles as$s)$head.='<link rel="stylesheet" href="/assets/css/'.$s.'.css">';
 $nav='';if($workspace){$nav='<div class="workspace-top-actions"></div><nav class="workspace-nav">';foreach(ux_workspace_groups()as$group=>$links){$nav.='<details open><summary>'.e($group).'</summary>';foreach($links as$href=>$label)$nav.='<a data-workspace-link href="'.e($href).'">'.e($label).'</a>';$nav.='</details>';}$nav.='</nav>';}
 return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$head.'</head><body class="'.($workspace?'workspace-auth':'page-experience').'">'.$nav.'<main id="'.($workspace?'writer-content':'main').'">'.$body.'</main><script src="/assets/js/unified-experience.js" defer></script></body></html>';
}
$nonce=str_repeat('a',32);$promote=ef_render('desk/promote',['values'=>[],'nonce'=>$nonce,'received'=>false,'error'=>'']);file_put_contents($out.'/promote.html',ef_page($promote));
file_put_contents($out.'/explore.html',ef_page(ef_render('experience/hub')));file_put_contents($out.'/purpose.html',ef_page(ef_render('personal_purpose')));
$body=ef_render('write/control_centre',['counts'=>['Fixture drafts'=>2,'Fixture messages'=>3,'Fixture review'=>null,'Fixture posts'=>1]]);
$body.='<form method="post" action="/fixture-only"><h2>Fixture contact</h2>';foreach(['Name','Email','Company','Country','County','Town','Message']as$i=>$name)$body.='<label>'.$name.'<input name="field'.$i.'" '.($i<2?'required':'').'></label>';$body.='<input name="csrf" type="hidden" value="DO-NOT-PREVIEW"><button type="submit">Explicit fixture save</button></form><h2>Fixture records</h2><table><tbody>';foreach(['Alpha','Beta','Gamma','Delta','Epsilon']as$name)$body.='<tr><td>'.$name.'</td></tr>';$body.='</tbody></table>';
file_put_contents($out.'/workspace.html',ef_page($body,true));
/* An isolated render of the actual public layout, including its header,
 * secondary navigation, footer and production stylesheet ordering.
 * No live site, external account, production database or submission is used.
 */
$_SERVER['REQUEST_URI']='/';
$publicHome='<section class="home-hero"><div class="container home-hero-grid">'
    .'<div class="home-hero-copy"><h1>Waithaka Ndegwa</h1><p>Public layout fixture</p></div>'
    .'<div class="home-hero-media" aria-hidden="true"></div></div></section>'
    .'<section class="section"><div class="container"><h2>Experience</h2><p>Sample section</p>'
    .'<h2>Lessons</h2><p>Sample section</p><h2>Next steps</h2><p>Sample section</p>'
    .'</div></section>';
file_put_contents($out.'/public-home.html',ef_render('layout',['page'=>'home','content'=>$publicHome,'suppressAnalytics'=>true]));
/* Real home view for the discovery-card acceptance; installed() is false, so impact snapshots remain unavailable and there are no database or provider reads. */
require_once dirname(__DIR__).'/app/impact.php';
$homeArticleFixtures=[];
foreach(range(1,4)as$i)$homeArticleFixtures[]=['slug'=>'fixture-article-'.$i,'title'=>'Synthetic editorial article '.$i,'category_name'=>'Enterprise','standfirst'=>'A bounded summary of the published article.','content_html'=>'<p>Original content remains in the article.</p>','published_at'=>'2026-12-01 12:00:00'];
file_put_contents($out.'/public-home-journey.html',ef_render('layout',['page'=>'home','content'=>ef_render('home',['homeOpportunities'=>[],'homePosts'=>$homeArticleFixtures]),'suppressAnalytics'=>true]));
function comm_config():array{return ['enabled'=>false,'owner'=>0];}
$_SERVER['REQUEST_URI']='/contact';
file_put_contents($out.'/public-contact.html',ef_render('layout',['page'=>'contact','content'=>ef_render('contact',['contactValues'=>['country'=>'Kenya','phone_code'=>'+254'],'contactReceipt'=>null]),'suppressAnalytics'=>true]));
file_put_contents($out.'/public-contact-opportunity.html',ef_render('layout',['page'=>'contact','content'=>ef_render('contact',['contactValues'=>['country'=>'Kenya','phone_code'=>'+254','enquiry_type'=>'opportunity_suggestion'],'contactReceipt'=>null]),'suppressAnalytics'=>true]));
file_put_contents($out.'/public-contact-sent.html',ef_render('layout',['page'=>'contact','content'=>ef_render('contact',['contactValues'=>['country'=>'Kenya','phone_code'=>'+254'],'contactReceipt'=>['first'=>'Fixture reader','reference'=>'WK-CONTACT-FIXTURE']]),'suppressAnalytics'=>true]));
$_SERVER['REQUEST_URI']='/explore';
$publicPage='<article class="ux-page"><h1>Public page layout</h1><p>Equivalent public page gutters and content width.</p></article>';
file_put_contents($out.'/public-explore-layout.html',ef_render('layout',['page'=>'explore','content'=>$publicPage,'suppressAnalytics'=>true]));
$_SERVER['REQUEST_URI']='/search';
$searchEmpty=ef_render('search',[
  'q'=>'','type'=>'all','categories'=>[
    ['slug'=>'social-entrepreneurship','name'=>'Social entrepreneurship'],
    ['slug'=>'travel','name'=>'Travel']
  ],'results'=>[],'counts'=>array_fill_keys(array_keys(discovery_types()),0),
  'pagination'=>['total'=>0,'start'=>0,'end'=>0,'page'=>1,'pages'=>0,'previous'=>'','next'=>'']
]);
file_put_contents($out.'/public-search.html',ef_render('layout',['page'=>'search','content'=>$searchEmpty,'suppressAnalytics'=>true]));
$searchResults=ef_render('search',[
  'q'=>'enterprise','type'=>'post','categories'=>[],
  'results'=>[[
    'type'=>'post','title'=>'Synthetic enterprise search result',
    'summary'=>'Local fixture only; no production article or client record.',
    'url'=>url('/my-thoughts/fixture-only'),'image'=>'',
    'published_at'=>'2026-10-01 09:00:00'
  ]],
  'counts'=>array_fill_keys(array_keys(discovery_types()),1),
  'pagination'=>['total'=>1,'start'=>1,'end'=>1,'page'=>1,'pages'=>1,'previous'=>'','next'=>'']
]);
file_put_contents($out.'/public-search-results.html',ef_render('layout',['page'=>'search','content'=>$searchResults,'suppressAnalytics'=>true]));
/* Actual shared field partials, rendered as used in each eligible journey.
 * No private customer data, backend writes or genuine submitted forms. */
foreach(['contact','booking','founder','consent','promote','opportunity','client-contact'] as $prefix){
  $form='<main class="container"><h1>Contact location fixture</h1><form action="/fixture-no-submit" method="post">'
   .ef_render('partials_location_fields',[
     'locationValues'=>['country'=>'Kenya','phone_code'=>'+254'],
     'locationPrefix'=>$prefix,
     'locationCountryRequired'=>in_array($prefix,['founder','booking','opportunity'],true),
     'locationPhone'=>$prefix!=='opportunity',
     'locationLegend'=>'Contact and location'
   ]).'<button type="button">No submission</button></form></main>';
  file_put_contents($out.'/location-'.$prefix.'.html',ef_page($form));
}
/* Broader flow acceptance: render real static public templates with empty or
 * synthetic data. No production connection, real client or external service.
 * The page layout and its body-loaded CSS are retained, so alignment checks
 * can compare actual public surfaces against the same header gutters. */
$emptyPage=['total'=>0,'start'=>0,'end'=>0,'page'=>1,'pages'=>0,'previous'=>'','next'=>''];
$thoughtCategories=[['id'=>1,'slug'=>'innovation','name'=>'Innovation'],['id'=>2,'slug'=>'agribusiness','name'=>'Agribusiness'],['id'=>3,'slug'=>'travel','name'=>'Travel']];
$thoughtRecords=[
 ['id'=>101,'slug'=>'electric-vehicles-biofuels-africa','title'=>'An innovation article with a deliberately longer headline for testing consistent reading rows','standfirst'=>'A local test article with a verified photograph, attribution and longer summary to exercise the reading-list layout.','content_html'=>'<p>Fixture only.</p>','category_id'=>1,'category_name'=>'Innovation','category_slug'=>'innovation','published_at'=>'2026-12-05 09:00:00','featured_image'=>''],
 ['id'=>102,'slug'=>'fixture-thought-beta','title'=>'Beta fixture on agriculture','standfirst'=>'A second local test article.','content_html'=>'<p>Fixture only.</p>','category_id'=>2,'category_name'=>'Agribusiness','category_slug'=>'agribusiness','published_at'=>'2026-12-04 09:00:00','featured_image'=>'']
];
$paragraphFixture=array_replace($thoughtRecords[0],[
 'title'=>'A readable article with clearly structured paragraphs',
 'standfirst'=>'Synthetic article summary for layout validation only.',
 'content_html'=>'<p>First paragraph with <strong>emphasis</strong>.<br><br>A second paragraph with <a href="https://example.org/source">a source link</a>.<br>Intentional line break.</p><p>&nbsp;<br></p><h2>A main heading</h2>Text between sections.<br><br>A separate thought.<h3>A subheading</h3><p>Final paragraph.</p>',
 'travel_city'=>'','travel_country'=>'','video_url'=>'','tags'=>[]]);
$textOnlyFixture=array_replace($paragraphFixture,['id'=>102,'slug'=>'fixture-thought-beta','featured_image'=>'']);
$fixtures=[
  'thought-article'=>['/my-thoughts/electric-vehicles-biofuels-africa','thoughts','post',['post'=>$paragraphFixture,'related'=>[]]],
  'thought-article-text-only'=>['/my-thoughts/fixture-thought-beta','thoughts','post',['post'=>$textOnlyFixture,'related'=>[]]],
  'my-thoughts'=>['/my-thoughts','thoughts','writing',['posts'=>$thoughtRecords,'categories'=>$thoughtCategories,'activeCategory'=>null,'pagination'=>archive_pagination(1,2,24,'/my-thoughts')]],
  'thought-topic'=>['/topic/innovation','thoughts','writing',['posts'=>[$thoughtRecords[0]],'categories'=>$thoughtCategories,'activeCategory'=>$thoughtCategories[0],'heading'=>'Innovation','pagination'=>archive_pagination(1,1,24,'/topic/innovation')]],
  'opportunities-filtered'=>['/opportunities?browse=all&type=scholarship&q=study&status=rolling&country=Kenya','experience','desk/index',[
    'kind'=>'opportunity','items'=>[],'filters'=>['q'=>'study','type'=>'scholarship','country'=>'Kenya','sector'=>'','status'=>'rolling','browse'=>'all'],
    'pageNumber'=>1,'pageSize'=>36,'total'=>0,'jobs'=>[],'landing'=>false
  ]],
  'start-here'=>['/start-here','editorial','editorial/start',['seasons'=>[]]],
  'startup-journeys'=>['/startup-journeys','journeys','journeys/index',['seasons'=>[]]],
  'founder-stories'=>['/founders','founders','founders/index',['stories'=>[],'pagination'=>$emptyPage]],
  'resources'=>['/resources','editorial','editorial/collection',['type'=>'resource','items'=>[],'pagination'=>$emptyPage]],
  'watch'=>['/watch','editorial','editorial/collection',['type'=>'watch','items'=>[],'pagination'=>$emptyPage]],
  'enterprises'=>['/enterprises','enterprises','enterprises/index',[
    'filters'=>['q'=>'','country'=>'','sector'=>'','stage'=>''],'countries'=>[],'sectors'=>[],'profiles'=>[]
  ]],
  'opportunities'=>['/opportunities','experience','desk/index',[
    'kind'=>'opportunity','items'=>[],'filters'=>['q'=>'','type'=>'','country'=>'','sector'=>'','status'=>'','browse'=>''],
    'pageNumber'=>1,'pageSize'=>12,'total'=>0,'jobs'=>[],'landing'=>true
  ]],
  'opportunity-countries'=>['/opportunities/countries','experience','desk/countries',[
    'countries'=>opportunity_africa_countries(),'indexed'=>['kenya'=>opportunity_country('kenya')],
    'available'=>['kenya'=>true,'uganda'=>true]
  ]],
  'opportunity-kenya'=>['/opportunities/country/kenya','experience','desk/index',[
    'kind'=>'opportunity','items'=>[],'filters'=>['q'=>'','type'=>'','country'=>'Kenya','sector'=>'','status'=>''],
    'pageNumber'=>1,'pageSize'=>36,'total'=>0,'jobs'=>[],'countryPage'=>opportunity_country('kenya')
  ]],
  'partner-stories'=>['/partner-stories','experience','desk/index',[
    'kind'=>'sponsored','items'=>[],'filters'=>['q'=>'','type'=>'','country'=>'','sector'=>'','status'=>''],
    'pageNumber'=>1,'pageSize'=>18,'total'=>0,'jobs'=>[]
  ]],
  'monthly-roundup'=>['/monthly-roundup','newsletter','roundup/index',['editions'=>[]]],
  'newsletter'=>['/newsletter','newsletter','journeys/newsletter',['values'=>[]]],
  'explore'=>['/explore','experience','experience/hub',[]],
  'advertise'=>['/advertise','experience','experience/advertise',[]],
  'advertising-policy'=>['/advertising-policy','experience','experience/advertising_policy',[]],
  'promotion-intake'=>['/promote','experience','desk/promote',[
    'values'=>[],'nonce'=>$nonce,'received'=>false,'error'=>''
  ]],
];
foreach($fixtures as$key=>[$path,$page,$view,$values]){
    $_SERVER['REQUEST_URI']=$path;
    $body=ef_render($view,$values);
    file_put_contents($out.'/sitewide-'.$key.'.html',
        ef_render('layout',['page'=>$page,'content'=>$body,'suppressAnalytics'=>true,
            'privatePage'=>in_array($key,['newsletter','promotion-intake'],true)]));
}
foreach(article_editable_groups()as$key=>$definition){
 $_SERVER['REQUEST_URI']=$definition['path'];
 $pagination=archive_pagination(1,0,24,$definition['path']);
 $body=ef_render('article_group',['group'=>$key,'filters'=>['q'=>'','topic'=>''],'categories'=>[['slug'=>'innovation','name'=>'Innovation']],'posts'=>[],'pagination'=>$pagination]);
 file_put_contents($out.'/sitewide-group-'.$key.'.html',ef_render('layout',['page'=>'thoughts','content'=>$body,'suppressAnalytics'=>true]));
}
$_SERVER['REQUEST_URI']='/my-thoughts/group/ideas-perspectives?q=enterprise&topic=innovation';
$body=ef_render('article_group',['group'=>'ideas-perspectives','filters'=>['q'=>'enterprise','topic'=>'innovation'],'categories'=>$thoughtCategories,'posts'=>[],'pagination'=>archive_pagination(1,0,24,'/my-thoughts/group/ideas-perspectives',['q'=>'enterprise','topic'=>'innovation'])]);
file_put_contents($out.'/sitewide-group-filtered.html',ef_render('layout',['page'=>'thoughts','content'=>$body,'suppressAnalytics'=>true]));
$_SERVER['REQUEST_URI']='/enterprises';
foreach(['zero'=>0,'reported'=>7]as$key=>$count){
 $body=ef_render('enterprises/index',['profiles'=>[],'filters'=>['q'=>'','country'=>'','sector'=>'','stage'=>''],'countries'=>[],'sectors'=>[],'enterpriseProgress'=>['value'=>$count,'status'=>'Source-reported progress','as_of'=>'2026-10-31T20:59:59Z']]);
 file_put_contents($out.'/sitewide-enterprises-'.$key.'.html',ef_render('layout',['page'=>'enterprises','content'=>$body,'suppressAnalytics'=>true]));
}
$_SERVER['REQUEST_URI']='/';

echo "Rendered isolated actual-view fixtures. No database, provider or production content accessed.\n";

// Synthetic support identities and receipts; no provider or real customer data.
require_once dirname(__DIR__).'/app/contribution_receipts.php';
require_once dirname(__DIR__).'/app/wise_giving.php';
function comm_get(string $key,array $default=[]): array {return $key==='giving.wise'?['accounts'=>['USD'=>['enabled'=>true,'currency'=>'USD','holder'=>'Synthetic account','bank'=>'Synthetic bank','routing'=>'000000000','account'=>'TEST-ONLY','account_type'=>'Checking']]]:$default;}
function integration_hub_configured(string $provider): bool {return true;}
$_SERVER['REQUEST_URI']='/contribute';
file_put_contents($out.'/support-contribute.html',ef_render('layout',['page'=>'contribute','content'=>ef_render('contribute',['contribution'=>null]),'suppressAnalytics'=>true]));
$_SERVER['REQUEST_URI']='/contribute/monthly';
file_put_contents($out.'/support-monthly.html',ef_render('layout',['page'=>'giving','content'=>ef_render('monthly_giving',['error'=>'','management'=>false,'record'=>null,'choices'=>['10.00'=>['id'=>'SYNTHETIC']]]),'suppressAnalytics'=>true]));
$receiptFixture=['id'=>str_repeat('a',32),'token'=>str_repeat('b',64),'issuer'=>'Isaac Waithaka Ndegwa','identity'=>['type'=>'organisation','name'=>'Synthetic Institute <script>unsafe()</script>','address'=>"Synthetic billing address\nNairobi",'email'=>'PRIVATE-ACCOUNTS@example.invalid','purpose'=>'sponsorship'],'reference'=>'CON-SYNTHETIC','kind'=>'online','method'=>'paypal','amount'=>'25.00','currency'=>'USD'];
foreach([false,true]as$paid){$_SERVER['REQUEST_URI']='/contribute/receipt/fixture';file_put_contents($out.'/support-receipt-'.(int)$paid.'.html',ef_render('layout',['page'=>'contribute','content'=>ef_render('contribution_receipt',['receipt'=>$receiptFixture,'receiptState'=>['paid'=>$paid,'state'=>$paid?'verified':'pending','at'=>'2026-11-03 10:00:00']]),'suppressAnalytics'=>true,'seo'=>['robots'=>'noindex,nofollow']]));}
