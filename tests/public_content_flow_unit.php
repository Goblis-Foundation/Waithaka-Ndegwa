<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);

// Use the production templates with local, unsigned fixtures only.
$CONFIG=['app_env'=>'testing','base_url'=>'https://example.invalid','timezone'=>'Africa/Nairobi','app_key'=>'test-only-'.str_repeat('x',40)];
$APP_INSTALLED=false;
$_SESSION=[];
$_GET=[];
foreach(['functions','reader','contact_experience','discovery','impact'] as $module)
    require_once dirname(__DIR__).'/app/'.$module.'.php';
function comm_config(): array {return ['enabled'=>false,'owner'=>0];}
function flow_render(string $template,array $data=[]): string {
    extract($data,EXTR_SKIP);
    ob_start();
    require dirname(__DIR__).'/views/'.$template.'.php';
    return (string)ob_get_clean();
}
function flow_check(bool $ok,string $message): void {
    if(!$ok)throw new RuntimeException($message);
}
function flow_dom(string $body): DOMXPath {
    $dom=new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8"><main>'.$body.'</main>',LIBXML_NONET);
    return new DOMXPath($dom);
}

$home=flow_render('home',['homeOpportunities'=>[]]);
// WebKit can measure the unstyled footer before the brand stylesheet loads.
// Keep the original aspect ratio even on a narrow 320px screen.
$layout=file_get_contents(dirname(__DIR__).'/views/layout.php');
flow_check(preg_match('~class="footer-brand brand-approved".*?<img .*?width="([0-9]+)" height="([0-9]+)"~', $layout, $brand)===1,
    'The footer needs explicit image dimensions before CSS loads.');
flow_check((int)$brand[1]>0 && (int)$brand[1]<=288 && (int)$brand[1]*2===(int)$brand[2]*9,
    'The footer must fit the narrowest viewport and preserve the original 9 to 2 aspect ratio.');

// A failed identity lookup must not offer a personal booking, copy guest
// parameters into Contact, disclose the host, or prompt for a nonexistent slot.
foreach (['ubunifu-institute','goblis-foundation','goblis-group','labl-group'] as $slug) {
    $unavailable=flow_render('booking',[
        'scopedUnavailable'=>true, 'bookingPath'=>'/book/'.$slug, 'manage'=>null, 'cfg'=>['enabled'=>true],
        'error'=>'INTERNAL_LOOKUP_FAILURE', 'hostIdentity'=>['id'=>'','label'=>'REDACTED_HOST']
    ]);
    $doc=flow_dom($unavailable);
    flow_check($doc->query('//form|//input')->length===0 && $doc->query('//a')->length===1
        && $doc->evaluate('string(//a/@href)')===url('/contact'),'An unavailable identity offers only general contact.');
    foreach (['Choose a meeting type','REDACTED_HOST','INTERNAL_LOOKUP_FAILURE','booking-steps'] as $forbidden) {
        flow_check(!str_contains($unavailable,$forbidden),'No inactive booking or private error details.');
    }
}
$about=flow_render('about');
$media=flow_render('media_centre');
$intro=plain_text((string)file_get_contents(dirname(__DIR__).'/app/content/impact-driven-inspiration.html'));
foreach([$home,$about] as $page){
    $xp=flow_dom($page);
    $links=$xp->query('//*[@id="focus-areas"]//article/a');
    $phrases=[];
    foreach($links as $link){
        $href=$link->getAttribute('href');
        parse_str((string)parse_url($href,PHP_URL_QUERY),$params);
        $phrase=$params['q']??'';
        flow_check(str_starts_with($href,url('/search?'))&&($params['type']??'')==='post','Each focus card must lead to the published article search.');
        flow_check(discovery_document_matches(['body'=>$intro],$phrase),'The focus query must match actual introductory writing.');
        $phrases[]=$phrase;
    }
    flow_check(count(array_unique($phrases))===6,'All six focus areas need distinct reading paths.');
    flow_check(!str_contains($page,'/resources')&&!str_contains($page,'/contribute'),'No retired resource or global contribution links.');
}
flow_check(str_contains($home,'href="#focus-areas"')&&str_contains($home,url('/opportunities?browse=all')),'Direct homepage links to focus areas and the complete directory.');
foreach(['media'=>$media,'reader_question'=>$about,'collaboration'=>$home] as $purpose=>$origin){
    flow_check(str_contains($origin,url('/contact?type='.$purpose.'#contact-message')),'The selected purpose must reach the form.');
    $contact=flow_render('contact',['contactValues'=>['country'=>'Kenya','phone_code'=>'+254','enquiry_type'=>$purpose],'contactReceipt'=>null]);
    $xp=flow_dom($contact);
    flow_check($xp->evaluate('string(//*[@id="contact-message"]//select[@name="enquiry_type"]/option[@selected]/@value)')===$purpose,'Purpose must survive without JavaScript.');
    flow_check(str_contains($contact,url('/founders/submit'))&&str_contains($contact,url('/founders').'"'),'Founder stories and submission must both be reachable.');
}

foreach(['reader_question','correction']as$intent){
    try{
        contact_required_values(['first_name'=>'A','last_name'=>'B','email'=>'reader@example.org',
            'message'=>url('/my-thoughts/sample-essay')."\n\n",'enquiry_type'=>$intent]);
        throw new RuntimeException('A page link alone cannot be submitted as feedback.');
    }catch(InvalidArgumentException $e){
        flow_check(str_contains($e->getMessage(),'20 characters'),'Carried publication link is excluded from reader context.');
    }
}
$phrase='A & B <test>';
$counts=array_fill_keys(array_keys(discovery_types()),0);
$search=['q'=>$phrase,'type'=>'post','results'=>[],'categories'=>[],'pagination'=>['total'=>0,'pages'=>1]];
$empty=flow_render('search',$search+['counts'=>$counts]);
flow_check(!str_contains(strtolower($empty),'resources')&&!str_contains($empty,'across all sections')&&!str_contains($empty,'<test>'),'No retired search options, invented matches or unescaped input.');
$counts['all']=$counts['opportunity']=1;
$broader=flow_render('search',$search+['counts'=>$counts]);
$more=flow_dom($broader)->evaluate('string(//div[contains(@class,"empty-state")]//a[1]/@href)');
flow_check($more===url('/search?q='.rawurlencode($phrase)),'Broader search keeps the original phrase without carrying the empty filter.');

$directory=['kind'=>'opportunity','pageNumber'=>1,'pageSize'=>36,'total'=>0,'items'=>[],
    'jobs'=>[['id'=>str_repeat('a',32),'title'=>'UNRELATED_ROLE','organisation'=>'Fixture']]];
$filters=['q'=>'','type'=>'','country'=>'','sector'=>'','status'=>'','browse'=>'all'];
$browse=flow_render('desk/index',$directory+['filters'=>$filters]);
// The catalogue's first navigation section immediately follows the page H1.
// A disclosure summary does not provide a parent heading for these groups.
require_once dirname(__DIR__).'/app/article_groups.php';
$readingNav=flow_render('partials_thought_categories',['categories'=>[]]);
foreach ([[$readingNav,1],[$browse,2]] as [$fragment,$expectedGroups]) {
    $navDom=flow_dom($fragment);
    $selector='//nav[contains(concat(" ",normalize-space(@class)," ")," catalogue-secondary-links ")]';
    flow_check($navDom->query($selector)->length===$expectedGroups
        && $navDom->query($selector.'/*[1][self::h2 and normalize-space(.)!=""]')->length===$expectedGroups,
        'Every catalogue navigation group needs a named level-two heading below the page title.');
}
flow_check(str_contains($browse,'For individual applicants.')&&str_contains($browse,'Organisation-only grants are excluded.'),'Keep the individual eligibility rule explicit.');
flow_check(str_contains($browse,'UNRELATED_ROLE'),'Unfiltered browsing retains approved roles.');
foreach(['q'=>'0','type'=>'scholarship','country'=>'Kenya','sector'=>'energy','status'=>'archived'] as $key=>$value){
    $filtered=flow_render('desk/index',$directory+['filters'=>array_replace($filters,[$key=>$value])]);
    flow_check(!str_contains($filtered,'UNRELATED_ROLE')&&str_contains($filtered,'class="desk-empty"')&&str_contains($filtered,url('/opportunities/jobs')),'Unrelated roles cannot mask an empty '.$key.' result.');
}
$country=['slug'=>'kenya','demonym'=>'Kenyan','name'=>'Kenya','region'=>'East Africa'];
$filters['country']='Kenya';
unset($filters['browse']);
$countryPage=flow_render('desk/index',$directory+['countryPage'=>$country,'filters'=>$filters]);
flow_check(!str_contains($countryPage,'data-filter-reset')&&!str_contains($countryPage,'UNRELATED_ROLE'),'Country scope is permanent and cannot display an ineffective reset.');
$filters['type']='scholarship';
$narrow=flow_render('desk/index',$directory+['countryPage'=>$country,'filters'=>$filters]);
flow_check(flow_dom($narrow)->evaluate('string(//a[@data-filter-reset]/@href)')===url('/opportunities/country/kenya'),'Reset clears refinements but keeps country scope.');
echo "PASS public reading, enquiry, search and country directory journeys.\n";
