<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('APP_ENV')!=='testing')exit(2);
require __DIR__.'/prepare.php';
$fixtureSettings=wk_test_database_settings();
$fixtureDatabase=(string)getenv('DB_DATABASE');wk_test_assert_database_name($fixtureDatabase);
if(getenv('WK_TEST_DB_NAME')!==$fixtureDatabase||getenv('DB_HOST')!==$fixtureSettings['host']
    ||getenv('DB_PORT')!==(string)$fixtureSettings['port']||getenv('DB_USERNAME')!==$fixtureSettings['user']
    ||getenv('DB_PASSWORD')!==$fixtureSettings['pass']||getenv('APP_READY')!=='1'){
    throw new RuntimeException('Use the explicit isolated database environment from tests/run.php.');
}
$fixtureConfiguration=getenv('APP_CONFIG_FILE');
if($fixtureConfiguration===false||!is_file($fixtureConfiguration)
    ||realpath($fixtureConfiguration)===realpath(dirname(__DIR__).'/app/config.php')
    ||preg_match('/\A<\?php\s+return\s+\[\]\s*;\s*\z/',(string)file_get_contents($fixtureConfiguration))!==1){
    throw new RuntimeException('APP_CONFIG_FILE must point to an isolated empty fixture configuration.');
}
$base=rtrim((string)getenv('TEST_BASE_URL'),'/');$parsed=parse_url($base);
if(($parsed['scheme']??'')!=='http'||($parsed['host']??'')!=='127.0.0.1'
    ||!isset($parsed['port'])||$parsed['port']<1||$parsed['port']>65535
    ||isset($parsed['user'])||isset($parsed['pass'])||isset($parsed['query'])||isset($parsed['fragment'])||isset($parsed['path']))exit(2);
require dirname(__DIR__).'/app/bootstrap.php';
if(app_config('app_env')!=='testing'||!installed()||base_url()!==$base
    ||app_config('db.host')!==$fixtureSettings['host']||(int)app_config('db.port')!==$fixtureSettings['port']
    ||app_config('db.name')!==$fixtureDatabase||app_config('db.user')!==$fixtureSettings['user']
    ||app_config('db.pass')!==$fixtureSettings['pass']){
    throw new RuntimeException('The loaded configuration does not match the isolated fixture environment.');
}
if(db()->query('SELECT DATABASE()')->fetchColumn()!==$fixtureDatabase)throw new RuntimeException('The connected database is not the explicit fixture database.');
$checks=0;$prefix='growth-http-'.bin2hex(random_bytes(5));$cookie=tempnam(sys_get_temp_dir(),'wk-growth-cookie-');
if($cookie===false)throw new RuntimeException('Cannot create the isolated HTTP cookie jar.');
function growth_check(bool $ok,string $label):void{if(!$ok){fwrite(STDERR, 'FAIL: '.$label.PHP_EOL);throw new RuntimeException($label);}$GLOBALS['checks']++;}
function growth_request(string $path,?array $post=null,bool $multipart=false):array{
    global$base,$cookie;$headers=[];$c=curl_init($base.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>20,CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_HTTP,CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie,CURLOPT_HEADERFUNCTION=>static function($handle,$line)use(&$headers){$pair=explode(':',$line,2);if(count($pair)===2)$headers[strtolower(trim($pair[0]))]=trim($pair[1]);return strlen($line);}]);
    if($post!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$multipart?$post:http_build_query($post)]);$body=curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);if($body===false)throw new RuntimeException('Local HTTP fixture failed.');return compact('headers','body','status');
}
function growth_csrf(array $response):string{if(!preg_match('/name="csrf"\\s+value="([a-f0-9]{64})"/',$response['body'],$match))throw new RuntimeException('Missing CSRF field.');return $match[1];}
function growth_navigation_failures(DOMXPath $xpath):array{
    $baseHost=(string)parse_url(base_url(),PHP_URL_HOST);
    $normalise=static fn(string $host):string=>preg_replace('/^www\\./i','',strtolower(rtrim($host,'.')))??strtolower(rtrim($host,'.'));
    $baseHost=$normalise($baseHost);$allowed=app_config('allowed_hosts',[]);if(!is_array($allowed))$allowed=[];$internal=array_unique(array_merge([$baseHost],array_map($normalise,array_values(array_filter($allowed,'is_string')))));$failures=[];
    if($xpath->query('//base[@target]')->length)$failures[]='base target is forbidden';
    foreach($xpath->query('//a[@href]|//area[@href]')as$link){
        $href=html_entity_decode($link->getAttribute('href'),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $candidate=str_starts_with($href,'//')?'https:'.$href:$href;$parts=parse_url($candidate);
        $external=is_array($parts)&&in_array(strtolower((string)($parts['scheme']??'')),['http','https'],true)&&!empty($parts['host'])&&!in_array($normalise((string)$parts['host']),$internal,true);
        $target=strtolower(trim($link->getAttribute('target')));$rel=preg_split('/\\s+/',strtolower(trim($link->getAttribute('rel'))))?:[];
        if($external&&($target!=='_blank'||!in_array('noopener',$rel,true)||!in_array('noreferrer',$rel,true)||in_array('opener',$rel,true)))$failures[]='external link lacks safe new-tab attributes: '.$href;
        if(!$external&&!in_array($target,['','_self'],true))$failures[]='internal link unexpectedly opens another context: '.$href;
    }
    return $failures;
}
$password=bin2hex(random_bytes(18));$email=$prefix.'@example.invalid';
db()->prepare('INSERT INTO users(name,email,password_hash)VALUES(?,?,?)')->execute(['Growth HTTP fixture',$email,password_hash($password,PASSWORD_DEFAULT)]);$user=(int)db()->lastInsertId();
db()->prepare("INSERT INTO posts(user_id,title,slug,standfirst,content_html,status,published_at,writer_note,source_notes)VALUES(?,?,?,?,?,'published',DATE_SUB(NOW(),INTERVAL 1 DAY),?,?)")->execute([$user,'A public test article',$prefix,'A test introduction.','<h2>Question</h2><p>First section.</p><p><a href="https://source.example.org/reference">External source</a></p><h2>Experiment</h2><p>Second section.</p><h2>Decision</h2><p>Third section.</p>','PRIVATE_WRITER_NOTE','PRIVATE_SOURCE_NOTES']);$post=(int)db()->lastInsertId();
$prior=db()->query("SELECT setting_key,setting_value FROM settings WHERE setting_key IN ('google.ga4','google.analytics_enabled')")->fetchAll(PDO::FETCH_KEY_PAIR);
try{
    db()->exec("UPDATE settings SET setting_value='G-RN0YXC2WCH' WHERE setting_key='google.ga4'");db()->exec("UPDATE settings SET setting_value='1' WHERE setting_key='google.analytics_enabled'");
    foreach(['/','/about','/my-thoughts','/my-thoughts/'.$prefix,'/startup-journeys','/founders','/start-here','/resources','/watch','/privacy','/cookies','/legal','/photo-credits']as$route){
        $r=growth_request($route);growth_check($r['status']===200,'Public route renders: '.$route);
        growth_check(substr_count($r['body'],'src="https://www.googletagmanager.com/gtag/js?id=G-RN0YXC2WCH"')===1,'Exactly one supplied tag is rendered: '.$route);
        growth_check(preg_match('~<head>\s*<!-- Google tag \(gtag\.js\)~',$r['body'])===1,'The shared tag starts immediately after head: '.$route);
        growth_check(!str_contains($r['body'],'G-WCKVHN823V'),'The old property does not appear: '.$route);
        growth_check(!str_contains($r['body'],'PRIVATE_WRITER_NOTE')&&!str_contains($r['body'],'PRIVATE_SOURCE_NOTES'),'Private editorial notes are excluded: '.$route);
        if($route==='/my-thoughts/'.$prefix){$articleDom=new DOMDocument();@$articleDom->loadHTML($r['body']);$articleXp=new DOMXPath($articleDom);$articleLink=$articleXp->query('//a[@href="https://source.example.org/reference"]')->item(0);$articleRel=preg_split('/\\s+/',strtolower($articleLink instanceof DOMElement?$articleLink->getAttribute('rel'):''))?:[];growth_check($articleLink instanceof DOMElement&&$articleLink->getAttribute('target')==='_blank'&&in_array('noopener',$articleRel,true)&&in_array('noreferrer',$articleRel,true),'External article references open in a protected new tab.');}
    }
    // The public events page intentionally remains unindexed while the source cannot be confirmed.
    // Do not weaken the common noindex/analytics policy merely to make the new route pass.
    $oldEvents=comm_get(UBI_EVENTS_STORAGE);
    try{
        comm_put(UBI_EVENTS_STORAGE,['state'=>'unavailable','attempted_at'=>time(),'success_at'=>null,'accepted'=>null]);
        $r=growth_request('/events');
        growth_check($r['status']===200&&str_contains($r['body'],'Event information is temporarily unavailable.'),'Unavailable event source renders the real public route with an honest notice');
        growth_check(!str_contains($r['body'],'googletagmanager.com')&&str_contains($r['body'],'noindex,follow'),'Unconfirmed event page remains unindexed without analytics');
        growth_check(str_contains($r['headers']['cache-control']??'','no-store'),'Event updates must not be served from stale HTML');
        $now=time();$day=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Africa/Nairobi'))->modify('+1 day')->format('Y-m-d');
        $row=['id'=>'field:HTTP-FIXTURE','title'=>'Public event fixture','date'=>$day,'starts_at'=>null,'ends_at'=>null,'timezone'=>'Africa/Nairobi','venue'=>'Fixture venue','county'=>'Kilifi','access'=>'free','status'=>'published','url'=>'https://www.ubunifuinstitute.com/network/events?event=field%3AHTTP-FIXTURE'];
        $data=['schema'=>'ubunifu-public-events/v1','source'=>'ubunifu','complete'=>true,'generated_at'=>$now,'events'=>[$row]];
        comm_put(UBI_EVENTS_STORAGE,['state'=>'available','attempted_at'=>$now,'success_at'=>$now,'accepted'=>ubie_validate($data,$now)]);
        $r=growth_request('/events');
        growth_check($r['status']===200&&str_contains($r['body'],'Public event fixture')&&str_contains($r['body'],'Time not specified'),'Confirmed source event renders without inventing a time');
        growth_check(substr_count($r['body'],'src="https://www.googletagmanager.com/gtag/js?id=G-RN0YXC2WCH"')===1,'Available indexed event directory uses exactly the approved analytics tag');
        growth_check(str_contains($r['body'],'https://www.ubunifuinstitute.com/network/events?event=field%3AHTTP-FIXTURE'),'Event destination stays with the original source');
        $r=growth_request('/sitemap.xml');
        growth_check($r['status']===200&&str_contains($r['body'],$base.'/events</loc>'),'Confirmed current event directory is discoverable');
        $data['events']=[];
        comm_put(UBI_EVENTS_STORAGE,['state'=>'available','attempted_at'=>$now,'success_at'=>$now,'accepted'=>ubie_validate($data,$now)]);
        $r=growth_request('/events');
        growth_check($r['status']===200&&str_contains($r['body'],'No current published events.')&&!str_contains($r['body'],'Event information is temporarily unavailable.'),'Confirmed empty feed differs from unavailable feed');
        growth_check(!str_contains($r['body'],'googletagmanager.com')&&str_contains($r['body'],'noindex,follow'),'Empty directory retains noindex analytics boundary');
    }finally{comm_put(UBI_EVENTS_STORAGE,$oldEvents);}
    // Disposable source fixtures only: no real public network fetch or enrolment.
    $oldCatalogue=[];foreach(UBIP_NAMES as $kind=>$label)$oldCatalogue[$kind]=comm_get(ubip_storage($kind));
    try{
        foreach(UBIP_NAMES as $kind=>$label)comm_put(ubip_storage($kind),['state'=>'unavailable','attempted_at'=>time(),'accepted'=>null]);
        $r=growth_request('/ubunifu');
        growth_check($r['status']===200&&substr_count($r['body'],'Source information is temporarily unavailable.')===3,'Public catalogue has three explicit source-unavailable states');
        growth_check(str_contains($r['headers']['cache-control']??'','no-store')&&str_contains($r['body'],'noindex,follow')&&!str_contains($r['body'],'googletagmanager.com'),'Source mirror is non-indexed, untracked and uncached');
        $now=time();
        $fixture=['id'=>'foundation-course','title'=>'Foundation Course','url'=>UBIP_ORIGIN.'/courses/foundation'];
        $feed=['schema'=>'ubunifu-public-programmes/v1','source'=>'ubunifu','complete'=>true,'generated_at'=>$now,'count'=>1,'programmes'=>[$fixture]];
        comm_put(ubip_storage('programmes'),['state'=>'available','attempted_at'=>$now,'success_at'=>$now,'accepted'=>ubip_validate('programmes',$feed,$now)]);
        $empty=['schema'=>'ubunifu-public-cohorts/v1','source'=>'ubunifu','complete'=>true,'generated_at'=>$now,'count'=>0,'cohorts'=>[]];
        comm_put(ubip_storage('cohorts'),['state'=>'available','attempted_at'=>$now,'success_at'=>$now,'accepted'=>ubip_validate('cohorts',$empty,$now)]);
        $r=growth_request('/ubunifu');
        growth_check($r['status']===200&&str_contains($r['body'],UBIP_ORIGIN.'/courses/foundation')&&str_contains($r['body'],'No published cohorts returned by the source.')&&substr_count($r['body'],'Source information is temporarily unavailable.')===1,'Partial public source availability renders independently with canonical destination and confirmed empty distinction');
    }finally{foreach($oldCatalogue as $kind=>$snapshot)comm_put(ubip_storage($kind),$snapshot);}
    foreach(['/newsletter'=>200,'/contact'=>200,'/contribute'=>200,'/search?q=PRIVATE_SEARCH'=>200,'/newsletter/preferences?token=PRIVATE_TOKEN'=>410,'/founders/follow-up?token=PRIVATE_TOKEN'=>410,'/newsletter/confirm?token=PRIVATE_TOKEN'=>410,'/write/login'=>200]as$route=>$expectedStatus){
        $r=growth_request($route);growth_check($r['status']===$expectedStatus,'Sensitive route returns its expected response: '.$route);
        growth_check(!str_contains($r['body'],'googletagmanager.com'),'Sensitive routes do not load the tag: '.$route);
    }
    foreach(['/founders/submit','/founders/follow-up/request','/newsletter','/newsletter/preferences/request','/opportunities/submit','/opportunities/suggest','/promote']as$route){
        $r=growth_request($route);growth_check($r['status']===200,'Public form remains reachable: '.$route);
        $dom=new DOMDocument();@$dom->loadHTML($r['body']);$xp=new DOMXPath($dom);
        $navigationFailures=growth_navigation_failures($xp);growth_check($navigationFailures===[],'Privacy-protected public form follows the external-link policy: '.$route.' '.implode('; ',$navigationFailures));
        growth_check(str_contains($r['headers']['cache-control']??'','no-store')&&!str_contains($r['body'],'googletagmanager.com'),'Public form keeps no-store and analytics privacy: '.$route);
    }
    foreach(['/opportunities','/opportunities?browse=all','/opportunities?type=scholarship','/opportunities/country/kenya','/opportunities/country/malawi']as$route){
        $r=growth_request($route);growth_check($r['status']===200,'Compact opportunity directory renders: '.$route);
        $dom=new DOMDocument();@$dom->loadHTML($r['body']);$xp=new DOMXPath($dom);
        $hero="//header[contains(concat(' ',normalize-space(@class),' '),' opportunity-directory-hero ')]";
        growth_check($xp->query($hero)->length===1&&$xp->query($hero.'/*')->length===1&&$xp->query($hero.'//img|'.$hero.'//figure|'.$hero.'//picture')->length===0,'Text-only header without empty photo column: '.$route);
        growth_check($xp->query('//*[@data-directory-banner]')->length===0&&!str_contains($r['body'],'no programme, provider or award affiliation is implied'),'Retired directory figure and caption absent: '.$route);
        $og=$xp->query('//meta[@property="og:image"]')->item(0)?->getAttribute('content')??'';
        $twitter=$xp->query('//meta[@name="twitter:image"]')->item(0)?->getAttribute('content')??'';
        growth_check($og===$twitter&&(str_contains($og,'/assets/images/social-default.png')||str_contains($og,'/assets/images/brand-lockup.webp')),'Approved metadata retained without visible hero artwork: '.$route);
        growth_check($xp->query('//form[contains(@class,"desk-filter")]')->length===1,'Search and filters remain available: '.$route);
        growth_check(!str_contains($r['body'],'View the full opportunity directory')&&$xp->query('//main//*[contains(concat(" ",normalize-space(@class)," ")," editorial-photo-credit ")]')->length===0,'No browse-all pagination or inline photo credit blocks: '.$route);
        growth_check($xp->query('//footer[contains(@class,"site-footer")]//a[@data-editorial-photo-sources]')->length===1,'Centralized image-source index is discoverable: '.$route);
        $nav='//nav[contains(concat(" ",normalize-space(@class)," ")," desk-pagination ")]';
        $next=$xp->evaluate('string('.$nav.'//a[@rel="next"]/@href)');
        if($next!==''){
            growth_check(str_contains($xp->evaluate('string('.$nav.'//a[@rel="next"])'),'Next')&&str_starts_with($next,$base.'/opportunities'),'Next link stays in the current opportunity directory: '.$route);
            $nextPath=substr($next,strlen($base));parse_str((string)parse_url($nextPath,PHP_URL_QUERY),$nextQuery);parse_str((string)parse_url($route,PHP_URL_QUERY),$routeQuery);$routeQuery['page']='2';
            growth_check($nextQuery==$routeQuery&&parse_url($nextPath,PHP_URL_PATH)===parse_url($route,PHP_URL_PATH),'Next preserves country/filter scope and advances to page 2: '.$route);
            $r2=growth_request($nextPath);$d2=new DOMDocument();@$d2->loadHTML($r2['body']);$x2=new DOMXPath($d2);
            $cards='//article[contains(@class,"opportunity-compact-card")]/div/h2/a';
            $first=[];foreach($xp->query($cards)as$link)$first[]=$link->getAttribute('href');
            $second=[];foreach($x2->query($cards)as$link)$second[]=$link->getAttribute('href');
            growth_check($r2['status']===200&&$first&&$second&&!array_intersect($first,$second),'Next opens distinct opportunity listings: '.$route);
            growth_check($x2->evaluate('string('.$nav.'//a[@rel="prev"]/@href)')===$base.$route,'Previous returns to the same initial filter: '.$route);
        }
    }
    $r=growth_request('/?utm_source=instagram&utm_medium=social&utm_campaign=post-'.$post.'&token=PRIVATE_QUERY&email=PRIVATE_EMAIL');
    preg_match('~<script>\s*(.*?)</script>~s',$r['body'],$script);growth_check(isset($script[1])&&!str_contains($script[1],'PRIVATE_QUERY')&&!str_contains($script[1],'PRIVATE_EMAIL')&&str_contains($script[1],'utm_source=instagram'),'Only approved campaign identifiers reach the tag.');
    $about=growth_request('/about');preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s',$about['body'],$schemas);
    $profilePages=[];foreach($schemas[1]as$json){$value=json_decode($json,true,512,JSON_THROW_ON_ERROR);if(($value['@type']??'')==='ProfilePage')$profilePages[]=$value;}
    growth_check(count($profilePages)===1,'About includes exactly one ProfilePage schema.');
    growth_check(!array_key_exists('dateModified',$profilePages[0]),'About does not invent a modification timestamp.');
    growth_check($profilePages[0]['@id']===$base.'/about#webpage'&&$profilePages[0]['mainEntity']['@id']===$base.'/about#person'&&!str_contains($about['body'],'"@type": "WebPage"'),'ProfilePage owns one stable page identity without a competing generic page entity.');
    $article=growth_request('/my-thoughts/'.$prefix);preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s',$article['body'],$articleSchemas);
    $nodes=array_map(static fn($v)=>json_decode($v,true,512,JSON_THROW_ON_ERROR),$articleSchemas[1]);$nodeTypes=array_column($nodes,'@type');
    $blog=$nodes[array_search('BlogPosting',$nodeTypes,true)];
    growth_check(count(array_filter($nodeTypes,static fn($t)=>$t==='BreadcrumbList'))===1&&$blog['@id']===$base.'/my-thoughts/'.$prefix.'#article'&&$blog['author']['@id']===$base.'/about#person'&&$blog['mainEntityOfPage']['@id']===$base.'/my-thoughts/'.$prefix.'#webpage','Article metadata links one breadcrumb, authoritative person and exact article/page identifiers.');
    $filt=growth_request('/opportunities?type=scholarship&q=SEO-PRIVATE-QUERY-FIXTURE');$fd=new DOMDocument();@$fd->loadHTML($filt['body']);$fx=new DOMXPath($fd);
    growth_check($filt['status']===200&&str_contains($fx->evaluate('string(//meta[@name="robots"]/@content)'),'noindex')&&$fx->evaluate('string(//link[@rel="canonical"]/@href)')===$base.'/opportunities'&&$fx->query('//script[@type="application/ld+json"]')->length===0,'Filtered directory remains usable without indexed facets or misleading public structured data.');
    $countryFiltered=growth_request('/opportunities/country/kenya?status=closed');$cd=new DOMDocument();@$cd->loadHTML($countryFiltered['body']);$cx=new DOMXPath($cd);
    growth_check($countryFiltered['status']===200&&str_contains($cx->evaluate('string(//meta[@name="robots"]/@content)'),'noindex')&&$cx->query('//script[@type="application/ld+json"]')->length===0,'Country filters do not inherit indexable country rich results.');
    $allBrowse=growth_request('/opportunities?browse=all&utm_source=fixture');$bd=new DOMDocument();@$bd->loadHTML($allBrowse['body']);$bx=new DOMXPath($bd);
    growth_check($bx->evaluate('string(//link[@rel="canonical"]/@href)')===$base.'/opportunities?browse=all','Complete directory uses its own canonical without tracking parameters.');

    $sitemap=growth_request('/sitemap.xml');$xml=simplexml_load_string($sitemap['body']);growth_check($sitemap['status']===200&&$xml!==false,'The public sitemap is valid XML.');
    $locations=[];foreach($xml->url as$item)$locations[]=(string)$item->loc;growth_check(count($locations)===count(array_unique($locations)),'Sitemap canonical entries are not duplicated.');
    growth_check(in_array($base.'/start-here',$locations,true)&&in_array($base.'/resources',$locations,true),'New public collections are discoverable in the sitemap.');
    foreach(['/opportunities','/opportunities/countries','/partner-stories','/explore']as$publicPath)growth_check(in_array($base.$publicPath,$locations,true),'Primary sitemap includes canonical public collection '.$publicPath);
    foreach($locations as$loc)growth_check(!str_contains($loc,'?')&&!str_starts_with($loc,$base.'/write/')&&$loc!==$base.'/promote','Sitemap excludes private and faceted destinations.');
    $publishedQuery=db()->prepare('SELECT published_at FROM posts WHERE id=?');$publishedQuery->execute([$post]);$publishedDate=(string)$publishedQuery->fetchColumn();
    $lastmod=null;foreach($xml->url as$item)if((string)$item->loc===$base.'/my-thoughts/'.$prefix)$lastmod=(string)$item->lastmod;
    growth_check($lastmod!==null&&strtotime($lastmod)===strtotime($publishedDate),'Article sitemap date reflects meaningful publication rather than private row updated_at.');

    $home=growth_request('/');growth_check(str_contains($home['body'],'srcset=')&&str_contains($home['body'],'480w'),'Actual smaller public photography is offered to responsive browsers.');
    db()->exec("UPDATE settings SET setting_value='' WHERE setting_key='google.ga4'");growth_check(!str_contains(growth_request('/')['body'],'googletagmanager.com'),'A blank setting has no fallback tag.');
    db()->exec("UPDATE settings SET setting_value='G-RN0YXC2WCH' WHERE setting_key='google.ga4'");db()->exec("UPDATE settings SET setting_value='0' WHERE setting_key='google.analytics_enabled'");growth_check(!str_contains(growth_request('/')['body'],'googletagmanager.com'),'The explicit off switch disables the shared tag.');
    $r=growth_request('/write/account');growth_check($r['status']===302,'Account controls require authentication.');
    foreach(['/write/newsletter/sender','/write/activity','/write/studio','/write/capture','/write/assist','/write/media-centre']as$privateRoute){$r=growth_request($privateRoute);growth_check($r['status']===302&&str_ends_with($r['headers']['location']??'','/write/login'),'Studio endpoints require authentication: '.$privateRoute);if($privateRoute==='/write/activity')growth_check(str_contains($r['headers']['cache-control']??'','no-store')&&($r['headers']['referrer-policy']??'')==='no-referrer','Unauthenticated activity redirects retain privacy headers.');}
    $r=growth_request('/write/impact');growth_check($r['status']===302&&str_ends_with($r['headers']['location']??'','/write/login'),'Reporting connections require Writer authentication.');
    $r=growth_request('/write/campaigns');growth_check($r['status']===302&&str_ends_with($r['headers']['location']??'','/write/login'),'Campaigns require Writer authentication.');
    $resume=growth_request('/write/edit/'.$post.'?token=PRIVATE_RESUME');growth_check($resume['status']===302,'Editor deep link requires authentication.');
    $login=growth_request('/write/login');$r=growth_request('/write/login',['csrf'=>growth_csrf($login),'email'=>$email,'password'=>$password]);growth_check($r['status']===302,'The synthetic Writer can authenticate.');
    growth_check(str_ends_with($r['headers']['location']??'','/write/edit/'.$post),'Sign-in resumes the editor without private parameters.');
    $overview=growth_request('/write');growth_check($overview['status']===200&&str_contains($overview['body'],'<h1>My day</h1>')&&str_contains($overview['body'],"Today's activities")&&str_contains($overview['body'],'/write/program#program-intake')&&str_contains($overview['body'],'workspace-sidebar'),'Day-first executive dashboard retains grouped sidebar, schedule and document intake.');
    foreach(['Open commitments','Due or overdue','Active projects','Documents to review','Next commitments','AI &amp; capture','Projects &amp; organisations','Meetings &amp; communication','Connections &amp; continuity']as$label)growth_check(str_contains($overview['body'],$label),'Executive dashboard shows: '.$label);
    growth_check(!str_contains($overview['body'],'class="writer-library"')&&!str_contains($overview['body'],'data-writer-post')&&!str_contains($overview['body'],'data-writer-search')&&!str_contains($overview['body'],'Publishing overview'),'Main dashboard no longer renders article records, filters or publishing statistics.');
    foreach(['Daily work','Create &amp; publish','Audience','Journeys &amp; impact','Manage workspace']as$group)growth_check(str_contains($overview['body'],$group),'Sidebar keeps workspace group: '.$group);
    growth_check(str_contains($overview['body'],'id="library"')&&str_contains($overview['body'],'href="'.$base.'/write/articles"'),'Legacy library anchor points users to the dedicated publishing workspace.');
    $library=growth_request('/write/articles');growth_check($library['status']===200&&str_contains($library['body'],'<h1>Article library</h1>')&&str_contains($library['body'],'data-writer-search')&&str_contains($library['body'],'data-writer-filter')&&str_contains($library['body'],'data-writer-post'),'Dedicated article route retains full library and filters.');
    growth_check(str_contains($library['body'],'of 10 platforms with saved account access')&&str_contains($library['body'],'Publishing overview')&&!str_contains($library['body'],'googletagmanager.com')&&str_contains($library['headers']['cache-control']??'','no-store'),'Publishing overview preserved in the private tracker-free library.');
    $legacyLibrary=growth_request('/write?q='.rawurlencode('A public test article').'&page=2');growth_check($legacyLibrary['status']===302&&str_contains($legacyLibrary['headers']['location']??'','/write/articles?')&&str_contains($legacyLibrary['headers']['location']??'','page=2')&&str_contains($legacyLibrary['headers']['location']??'','q=A+public+test+article'),'Legacy library search and pagination redirect without losing filters.');
    growth_check(str_contains($overview['body'],'data-workspace-search')&&str_contains($overview['body'],'<details class="workspace-nav-group"')&&str_contains($overview['body'],'id="attention"'),'Workspace search, expandable navigation and attention panel render.');
    foreach(['/write/program','/write/communication','/write/meetings','/write/meetings/workbench','/write/chatgpt','/write/continuity','/write/documents','/write/portfolio','/write/projects','/write/followups','/write/studio','/write/capture','/write/new','/write/articles','/write/media-centre','/write/publishing','/write/media','/write/connections','/write/newsletter','/write/readers','/write/campaigns','/write/discovery','/write/journeys','/write/journeys/founders','/write/editorial','/write/releases','/write/impact','/write/google','/write/app','/write/security','/write/operations','/write/settings','/write/account']as$destination)growth_check(str_contains($overview['body'],'href="'.$base.$destination.'"'),'Navigation retains destination: '.$destination);
    growth_check(str_contains($overview['headers']['cache-control']??'','no-store')&&!str_contains($overview['body'],'googletagmanager.com'),'Dashboard stays private and tracker-free.');
    growth_check(!str_contains($overview['body'],'workspace-section-bar')&&str_contains($overview['body'],'Website &amp; workspace'),'Dashboard avoids duplicate tabs and offers public/private journey map.');
    $found=writer_posts(200,0,'A public test article');growth_check(in_array($post,array_column($found,'id')),'Whole-library bound search finds a known title.');
    growth_check(writer_posts(200,0,'UNMATCHED_LITERAL_%_'.bin2hex(random_bytes(4)))===[],'Literal wildcard search does not expand to unrelated articles.');
    growth_check(writer_posts(200,1000000)===[],'Bounded offset supports safe empty-page recovery.');
    $search=growth_request('/write/articles?q='.rawurlencode('A public test article'));growth_check($search['status']===200&&str_contains($search['body'],'A public test article'),'Authenticated search route renders matching articles.');
    $missing=growth_request('/write/articles?q=UNMATCHED_'.bin2hex(random_bytes(4)));growth_check($missing['status']===200&&str_contains($missing['body'],'No articles match this search.'),'No-match server search has a recovery state.');
    // Due scheduled content is live; future published content must remain preview-only.
    $original=db()->query('SELECT status,published_at FROM posts WHERE id='.(int)$post)->fetch();
    try{
        db()->prepare("UPDATE posts SET status='scheduled',published_at=DATE_SUB(NOW(),INTERVAL 1 DAY) WHERE id=?")->execute([$post]);
        $due=array_values(array_filter(writer_posts(),static fn($p)=>(int)$p['id']===$GLOBALS['post']))[0];growth_check($due['_is_public']===true,'Due scheduled article uses the same public policy as the website.');
        db()->prepare("UPDATE posts SET status='published',published_at=DATE_ADD(NOW(),INTERVAL 1 DAY) WHERE id=?")->execute([$post]);
        $future=growth_request('/write/articles?q='.rawurlencode('A public test article'));
        growth_check($future['status']===200&&str_contains($future['body'],'/write/preview/'.$post)&&!str_contains($future['body'],'/my-thoughts/'.$prefix),'Future published article offers preview without a broken live link.');
    }finally{db()->prepare('UPDATE posts SET status=?,published_at=? WHERE id=?')->execute([$original['status'],$original['published_at'],$post]);}
    $fitness=growth_request('/write/activity');growth_check($fitness['status']===200&&str_contains($fitness['headers']['cache-control']??'','no-store')&&!str_contains($fitness['body'],'googletagmanager.com'),'Activity workspace is private and tracker-free.');
    $fitnessCsrf=growth_csrf($fitness);$plan=growth_request('/write/activity',['csrf'=>$fitnessCsrf,'action'=>'select_period','source'=>'strava','period'=>'year','anchor'=>'2026-01-07','timezone'=>'Africa/Nairobi']);growth_check($plan['status']===200&&str_contains($plan['body'],'Period applied')&&!str_contains($plan['body'],'Connect and confirm your own activity account first.'),'Annual target planning does not require cloud access.');$activityFixture=tempnam(sys_get_temp_dir(),'wk-activity-');if($activityFixture===false)throw new RuntimeException('Cannot create disposable activity CSV.');
    try{
        file_put_contents($activityFixture,"id,title,type,start_time,end_time,duration_seconds,distance_m,steps,origin\nfixture-only,PRIVATE_ACTIVITY_CANARY,Walk,2026-01-07T03:00:00Z,2026-01-07T04:00:00Z,3000,5000,6000,fixture\n");
        $uploaded=growth_request('/write/activity',['csrf'=>$fitnessCsrf,'action'=>'preview_import','source'=>'health_connect','mode'=>'merge','import_consent'=>'1','activities'=>new CURLFile($activityFixture,'text/csv','fixture.csv')],true);growth_check($uploaded['status']===302,'Activity upload stages a private preview.');
        growth_check(comm_get(fitness_key($user,'data','health_connect'))===[],'Preview is not silently committed.');$preview=comm_get(fitness_key($user,'stage'));growth_check(($preview['owner']??0)===$user&&count($preview['rows'])===1,'Import preview is isolated to the authenticated Writer.');
        $raw=db()->prepare('SELECT setting_value,is_secret FROM settings WHERE setting_key=?');$raw->execute(['communication.'.fitness_key($user,'stage')]);$stored=$raw->fetch();growth_check((int)$stored['is_secret']===1&&!str_contains($stored['setting_value'],'PRIVATE_ACTIVITY_CANARY'),'Activity previews are encrypted at rest.');
        $csrfDenied=growth_request('/write/activity',['csrf'=>'bad','action'=>'confirm_import','source'=>'health_connect','revision'=>$preview['revision']]);growth_check($csrfDenied['status']===419&&comm_get(fitness_key($user,'data','health_connect'))===[],'Activity import confirmation requires CSRF.');
        growth_check(growth_request('/write/activity',['csrf'=>$fitnessCsrf,'action'=>'confirm_import','source'=>'health_connect','revision'=>$preview['revision']])['status']===302,'Reviewed activity copy is saved.');
        $nike=growth_request('/write/activity',['csrf'=>$fitnessCsrf,'action'=>'preview_import','source'=>'nike_run_club','mode'=>'replace','import_consent'=>'1','activities'=>new CURLFile($activityFixture,'text/csv','nike-fixture.csv')],true);
        growth_check($nike['status']===302&&comm_get(fitness_key($user,'data','nike_run_club'))===[],'Nike upload stages without committing or requesting an account login.');
        $nikeStage=comm_get(fitness_key($user,'stage'));
        growth_check($nikeStage['source']==='nike_run_club'&&growth_request('/write/activity',['csrf'=>$fitnessCsrf,'action'=>'confirm_import','source'=>'nike_run_club','revision'=>$nikeStage['revision']])['status']===302,'Nike confirmation uses its own one-use private source preview.');
        $nikeReport=growth_request('/write/activity',['csrf'=>$fitnessCsrf,'action'=>'report','source'=>'nike_run_club','period'=>'week','anchor'=>'2026-01-07','timezone'=>'Africa/Nairobi']);
        growth_check($nikeReport['status']===200&&str_contains($nikeReport['body'],'PRIVATE_ACTIVITY_CANARY')&&str_contains($nikeReport['body'],'Nike Run Club'),'Reviewed Nike summaries use the protected report and graph path.');
        growth_check(growth_request('/write/activity',['csrf'=>$fitnessCsrf,'action'=>'purge','source'=>'nike_run_club'])['status']===302&&comm_get(fitness_key($user,'data','nike_run_club'))===[],'Nike deletion clears its stored copy.');
        growth_check(count(comm_get(fitness_key($user,'data','health_connect'))['rows'])===1,'Nike deletion never deletes another activity source.');
        $reportFields=['csrf'=>$fitnessCsrf,'source'=>'health_connect','period'=>'week','anchor'=>'2026-01-07','timezone'=>'Africa/Nairobi','metric'=>'activities','coverage_complete'=>'1'];
        $activityReport=growth_request('/write/activity',$reportFields+['action'=>'report']);growth_check($activityReport['status']===200&&str_contains($activityReport['body'],'PRIVATE_ACTIVITY_CANARY')&&str_contains($activityReport['body'],'cumulative recorded performance'),'Private activity report and graph render from reviewed import.');
        foreach(['week','month','year']as$i=>$period){$fields=$reportFields;$fields['period']=$period;$saved=growth_request('/write/activity',$fields+['action'=>'save_targets','version'=>(string)$i,'activities'=>'5','distance_km'=>'20']);growth_check($saved['status']===200&&str_contains($saved['body'],'Targets saved'),'Calendar target saves: '.$period);}
        growth_check(count(comm_get(fitness_key($user,'targets','health_connect'))['periods'])===3,'Weekly/monthly/annual targets remain distinct.');
        $export=growth_request('/write/activity',$reportFields+['action'=>'export']);growth_check($export['status']===200&&str_contains($export['headers']['content-type']??'','text/csv')&&str_contains($export['body'],'PRIVATE_ACTIVITY_CANARY'),'Private CSV export uses the selected source and period.');
        $public=growth_request('/');growth_check(!str_contains($public['body'],'PRIVATE_ACTIVITY_CANARY'),'Private activity data does not enter the public homepage.');$privacy=growth_request('/privacy');growth_check($privacy['status']===200&&str_contains($privacy['body'],'id="activity-data"')&&!str_contains($privacy['body'],'PRIVATE_ACTIVITY_CANARY'),'Public privacy notice describes the feature without exposing signed-in activity records.');
        $activityOtherCookie=tempnam(sys_get_temp_dir(),'wk-activity-other-');if($activityOtherCookie===false)throw new RuntimeException('Cannot create isolated activity session.');$activityPrimaryCookie=$cookie;$activityOtherUser=0;
        try{
            db()->prepare('INSERT INTO users(name,email,password_hash)VALUES(?,?,?)')->execute(['Activity isolation fixture',$prefix.'-activity@example.invalid',password_hash($password,PASSWORD_DEFAULT)]);$activityOtherUser=(int)db()->lastInsertId();$cookie=$activityOtherCookie;
            $otherLogin=growth_request('/write/login');growth_check(growth_request('/write/login',['csrf'=>growth_csrf($otherLogin),'email'=>$prefix.'-activity@example.invalid','password'=>$password])['status']===302,'Second synthetic Writer authenticates independently.');
            $otherPage=growth_request('/write/activity');$otherFields=$reportFields;$otherFields['csrf']=growth_csrf($otherPage);$otherFields['uid']=(string)$user;$isolated=growth_request('/write/activity',$otherFields+['action'=>'report']);growth_check($isolated['status']===200&&!str_contains($isolated['body'],'PRIVATE_ACTIVITY_CANARY')&&str_contains($isolated['body'],'Import and confirm your own activity file first.'),'Another Writer cannot read the private source even with a forged user parameter.');
        }finally{$cookie=$activityPrimaryCookie;unlink($activityOtherCookie);if($activityOtherUser){db()->prepare('DELETE FROM settings WHERE setting_key LIKE ?')->execute(['communication.activity.'.$activityOtherUser.'.%']);db()->prepare('DELETE FROM users WHERE id=?')->execute([$activityOtherUser]);}}
        $purged=growth_request('/write/activity',['csrf'=>$fitnessCsrf,'action'=>'purge','source'=>'health_connect']);growth_check($purged['status']===302&&comm_get(fitness_key($user,'data','health_connect'))===[],'Source-copy deletion removes the private import.');
    }finally{unlink($activityFixture);db()->prepare("DELETE FROM settings WHERE setting_key LIKE ?")->execute(['communication.activity.'.$user.'.%']);}
    $centre=growth_request('/write/media-centre');growth_check($centre['status']===200&&str_contains($centre['headers']['cache-control']??'','no-store')&&!str_contains($centre['body'],'googletagmanager.com'),'Media centre is private and has no analytics tracker.');
    foreach(['LinkedIn','Facebook','Instagram','X','YouTube','TikTok','Threads','Telegram','Discord','Signal']as$platform)growth_check(str_contains($centre['body'],'<h3>'.$platform.'</h3>'),'Media centre covers '.$platform);
    growth_check(substr_count($centre['body'],'>Connect</button>')===6&&str_contains($centre['body'],'Set up personal Login')&&str_contains($centre['body'],'Prepare Facebook post'),'Personal Facebook identity connection and assisted posting are presented.');
    $mediaCsrf=growth_csrf($centre);
    $r=growth_request('/write/media-centre/report',['csrf'=>'invalid','action'=>'record']);growth_check($r['status']===419,'Social report writes require CSRF.');
    $r=growth_request('/write/media-centre/report',['csrf'=>$mediaCsrf,'action'=>'record','platform'=>'facebook','account'=>'PRIVATE_METRIC_ACCOUNT','start'=>'2026-01-01','end'=>'2026-01-28','followers'=>'0','views'=>'1234','basis'=>'Synthetic native dashboard fixture']);growth_check($r['status']===302,'Native analytics can be recorded through the protected form.');
    $centre=growth_request('/write/media-centre');growth_check(str_contains($centre['body'],'PRIVATE_METRIC_ACCOUNT')&&str_contains($centre['body'],'Owner-recorded native report')&&str_contains($centre['body'],'1,234'),'Recorded metrics retain identity, provenance and actual values.');
    $r=growth_request('/write/media-centre/report',['csrf'=>$mediaCsrf,'action'=>'refresh','platform'=>'x']);growth_check($r['status']===302,'Unconnected API report fails recoverably.');
    $centre=growth_request('/write/media-centre');growth_check(str_contains($centre['body'],'PRIVATE_METRIC_ACCOUNT'),'Failed report requests retain the last native report.');
    $public=growth_request('/about');growth_check(str_contains($public['body'],'10,150')&&str_contains($public['body'],'Indirect beneficiaries')&&!str_contains($public['body'],'PRIVATE_METRIC_ACCOUNT'),'Employment target and beneficiary definitions are public; account reports stay private.');
    growth_check(!str_contains($public['body'],'>goblisgroup.com')&&!str_contains($public['body'],'opens in a new tab'),'Organisation links mask raw domains and remove visible new-tab wording.');
    $studio=growth_request('/write/studio');growth_check($studio['status']===200&&str_contains($studio['headers']['cache-control']??'','no-store')&&!str_contains($studio['body'],'googletagmanager.com'),'Studio is private and excludes analytics.');
    $studioCsrf=growth_csrf($studio);
    $r=growth_request('/write/capture',['csrf'=>'invalid','idea'=>'A private idea']);growth_check($r['status']===419,'Capture requires CSRF.');
    $r=growth_request('/write/capture',['csrf'=>$studioCsrf,'title'=>$prefix.' idea','idea'=>"PRIVATE_CAPTURE <script>alert(1)</script>\nA second observation."]);growth_check($r['status']===302&&preg_match('~/write/edit/(\d+)$~',$r['headers']['location']??'',$captureMatch)===1,'Capture creates a real saved draft.');
    $capturedId=(int)$captureMatch[1];$captured=writer_post_by_id($capturedId);growth_check($captured['status']==='draft'&&str_contains($captured['content_html'],'&lt;script&gt;'),'Captured text is escaped and remains private.');
    $public=growth_request('/my-thoughts');growth_check(!str_contains($public['body'],'PRIVATE_CAPTURE'),'Captured ideas never appear in public archive.');
    $r=growth_request('/write/assist',['csrf'=>$studioCsrf,'selected_text'=>'Test notes','mode'=>'outline']);growth_check($r['status']===200&&str_contains($r['body'],'Confirm that this selected text'),'AI requires explicit request consent.');
    $r=growth_request('/write/assist',['csrf'=>$studioCsrf,'selected_text'=>'Test notes','mode'=>'outline','ai_consent'=>'1']);growth_check($r['status']===200&&str_contains($r['body'],'AI is not configured'),'Missing API configuration produces honest recoverable feedback.');
    db()->prepare('DELETE FROM posts WHERE id=?')->execute([$capturedId]);
    $professional=growth_request('/professional-information');growth_check($professional['status']===200&&str_contains($professional['body'],'Professional profile')&&str_contains($professional['body'],'Energy &amp; Environmental Sustainability')&&!str_contains($professional['body'],'Short biography')&&!professional_retired_story_material($professional['body'])&&!str_contains($professional['body'],'PRIVATE_METRIC_ACCOUNT'),'Professional information is public without exposing private Media Centre reports.');
    $r=growth_request('/write/mail-test',['csrf'=>'invalid']);growth_check($r['status']===419,'Owner mail acceptance requires CSRF before any delivery.');
    $r=growth_request('/write/mail-test');growth_check($r['status']===200&&str_contains($r['body'],'does not process the outbox'),'Mail acceptance is owner-scoped and separate from outbox processing.');
    $r=growth_request('/write/newsletter/sender');growth_check($r['status']===403&&!str_contains($r['body'],'Approved mailing address'),'Non-owner cannot read sender configuration.');
    $oldSenderConfig=comm_config();$oldPostal=comm_get('newsletter.sender-postal');$outboxBefore=(int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn();
    try{
        comm_put('config',array_replace($oldSenderConfig,['owner'=>$user]));$r=growth_request('/write/newsletter/sender');growth_check($r['status']===200&&str_contains($r['headers']['cache-control']??'','no-store'),'Owner sender setup is private.');$postalCsrf=growth_csrf($r);
        $snapshot=['sender'=>newsletter_sender(),'site_url'=>base_url()];
        $r=growth_request('/write/newsletter/sender',['csrf'=>'invalid','version'=>'0','postal_address'=>'PRIVATE_SYNTHETIC_POSTAL','confirm_public_footer'=>'1']);growth_check($r['status']===419&&comm_get('newsletter.sender-postal')===$oldPostal,'Sender writes enforce CSRF.');
        $r=growth_request('/write/newsletter/sender',['csrf'=>$postalCsrf,'version'=>'0','postal_address'=>'PRIVATE_SYNTHETIC_POSTAL']);growth_check($r['status']===422&&comm_get('newsletter.sender-postal')===$oldPostal,'Footer disclosure needs explicit review.');
        $r=growth_request('/write/newsletter/sender',['csrf'=>$postalCsrf,'version'=>'0','postal_address'=>"PRIVATE_SYNTHETIC_POSTAL\nSecond line",'confirm_public_footer'=>'1']);growth_check($r['status']===302&&comm_get('newsletter.sender-postal')['version']===1,'Owner saves a versioned approved address through the actual form.');
        $stored=db()->query("SELECT setting_value,is_secret FROM settings WHERE setting_key='communication.newsletter.sender-postal'")->fetch();growth_check((int)$stored['is_secret']===1&&!str_contains($stored['setting_value'],'PRIVATE_SYNTHETIC_POSTAL'),'Saved sender address is encrypted.');
        $blocked=false;try{newsletter_assert_snapshot_current($snapshot);}catch(NewsletterConflictException){$blocked=true;}growth_check($blocked,'A prior approved sender snapshot is held after this real configuration change.');
        $r=growth_request('/write/newsletter/sender',['csrf'=>$postalCsrf,'version'=>'0','postal_address'=>'stale overwrite','confirm_public_footer'=>'1']);growth_check($r['status']===409&&comm_get('newsletter.sender-postal')['version']===1,'Stale sender form cannot overwrite the current address.');
        growth_check((int)db()->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===$outboxBefore,'Sender setup sends no mail or confirmation.');growth_check(!str_contains(growth_request('/')['body'],'PRIVATE_SYNTHETIC_POSTAL'),'The private sender address is not published on the website.');
    }finally{if($oldPostal)comm_put('newsletter.sender-postal',$oldPostal);else db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['communication.newsletter.sender-postal']);comm_put('config',$oldSenderConfig);}
    $r=growth_request('/media-centre');growth_check($r['status']===301&&str_ends_with($r['headers']['location']??'','/contact'),'Former public media URL redirects to contact; media centre belongs to Writer.');
    growth_check(!in_array($base.'/media-centre',$locations,true),'Private media centre is not advertised in sitemap.');
    $r=growth_request('/write/impact');growth_check($r['status']===200&&str_contains($r['headers']['cache-control']??'','no-store')&&str_contains($r['headers']['x-robots-tag']??'','noindex')&&!str_contains($r['body'],'googletagmanager.com'),'Reporting controls are private and render without analytics.');
    growth_check(!str_contains($r['body'],'Approved reporting URL')&&!str_contains($r['body'],'ubunifu_token'),'Non-owner overview omits source connection and token controls.');
    $impactCsrf=$studioCsrf;
    $r=growth_request('/write/impact',['action'=>'save','csrf'=>'invalid']);growth_check($r['status']===419,'Reporting writes require CSRF.');
    $r=growth_request('/write/impact',['action'=>'save','csrf'=>$impactCsrf,'ubunifu_url'=>'http://127.0.0.1/internal']);growth_check($r['status']===403,'Other Writers cannot submit a source endpoint even when its URL is unsafe.');
    growth_check(!setting('impact.url.ubunifu',''),'Unsafe reporting URL was not persisted.');
    foreach(['/','/about'] as $goalRoute){$r=growth_request($goalRoute);growth_check($r['status']===200&&str_contains($r['body'],'goals-2030')&&str_contains($r['body'],'30,000')&&str_contains($r['body'],'2,030')&&str_contains($r['body'],'Awaiting source data'),'Goals distinguish targets and unavailable progress: '.$goalRoute);$dom=new DOMDocument();@$dom->loadHTML($r['body']);$xp=new DOMXPath($dom);growth_check($xp->query('//*[@data-goal-tab]')->length===2&&$xp->query('//*[@data-goal-panel]')->length===2&&$xp->query('//*[@id="goal-ventures"]')->length===0,'Only incubation and markets remain: '.$goalRoute);growth_check(!str_contains($r['body'],'30 successful startups')&&!str_contains($r['body'],'2,030 permanent staff')&&!str_contains($r['body'],'Build ventures'),'Retired Goal 2030 claims absent: '.$goalRoute);}
    foreach(['/','/about'] as $logoRoute){
        $r=growth_request($logoRoute);$document=new DOMDocument();@$document->loadHTML($r['body']);$xpath=new DOMXPath($document);
        foreach(impact_organisations()as$org){$nodes=$xpath->query('//div[contains(@class,"impact-groups")]//a[@href="'.$org['url'].'"]');growth_check($nodes->length===1,'Each organisation has one website link under the introduction.');$node=$nodes->item(0);$orgRel=preg_split('/\\s+/',strtolower($node->getAttribute('rel')))?:[];growth_check($node->getAttribute('target')==='_blank'&&in_array('noopener',$orgRel,true)&&in_array('noreferrer',$orgRel,true)&&!in_array('opener',$orgRel,true)&&$node->getElementsByTagName('img')->length===1,'External organisation logo links open in protected new tabs while preserving their source image.');}
    }
    $r=growth_request('/');growth_check(!str_contains($r['body'],'Writer sign in')&&!preg_match('~<footer\\b[^>]*>.*?href=[\"\\\'](?:[^\"\\\']*/)?write/login[\"\\\']~s',$r['body']),'Public footer omits the Writer sign-in link.');
    $r=growth_request('/write/campaigns/'.$post);growth_check($r['status']===200&&str_contains($r['headers']['cache-control']??'','no-store')&&!str_contains($r['body'],'googletagmanager.com'),'Campaign plans render privately without analytics.');$csrf=growth_csrf($r);
    $r=growth_request('/write/campaigns/'.$post,['csrf'=>'invalid','version'=>'0','objective'=>'read','success_measure'=>'Readership']);growth_check($r['status']===419,'Campaign saves enforce CSRF.');
    $r=growth_request('/write/campaigns/'.$post,['csrf'=>$csrf,'version'=>'0','objective'=>'subscribe','success_measure'=>'Confirmed subscription count']);growth_check($r['status']===302&&campaign_plan($post)['objective']==='subscribe','Campaign objectives persist through the real Writer form.');
    $r=growth_request('/write/campaigns/'.$post);growth_check(str_contains($r['body'],'utm_source=instagram')&&str_contains($r['body'],'utm_source=tiktok'),'Professional channels have campaign links in the real UI.');
    $account=growth_request('/write/account');growth_check($account['status']===200&&str_contains($account['headers']['cache-control']??'','no-store'),'Account form renders privately.');$accountCsrf=growth_csrf($account);
    $newPassword=bin2hex(random_bytes(18));
    $r=growth_request('/write/account',['csrf'=>'invalid','current_password'=>$password,'new_password'=>$newPassword,'confirm_password'=>$newPassword]);growth_check($r['status']===419,'Password change enforces CSRF.');
    $r=growth_request('/write/account',['csrf'=>$accountCsrf,'current_password'=>'wrong','new_password'=>$newPassword,'confirm_password'=>$newPassword]);growth_check($r['status']===302,'Incorrect current password is rejected.');
    $q=db()->prepare('SELECT password_hash FROM users WHERE id=?');$q->execute([$user]);growth_check(password_verify($password,$q->fetchColumn()),'Wrong current password does not modify the account.');
    $r=growth_request('/write/account',['csrf'=>$accountCsrf,'current_password'=>$password,'new_password'=>$newPassword,'confirm_password'=>'different']);growth_check($r['status']===302,'Mismatched new passwords are rejected.');
    $primaryCookie=$cookie;$secondaryCookie=tempnam(sys_get_temp_dir(),'wk-secondary-cookie-');$cookie=$secondaryCookie;
    $login=growth_request('/write/login');$r=growth_request('/write/login',['csrf'=>growth_csrf($login),'email'=>$email,'password'=>$password]);growth_check($r['status']===302,'Second fixture session can sign in before password rotation.');$cookie=$primaryCookie;
    $r=growth_request('/write/account',['csrf'=>$accountCsrf,'current_password'=>$password,'new_password'=>$newPassword,'confirm_password'=>$newPassword]);growth_check($r['status']===302&&str_ends_with($r['headers']['location']??'','/write/login'),'Password change signs out the current session.');
    $q->execute([$user]);growth_check(password_verify($newPassword,$q->fetchColumn()),'New password hash is saved.');
    $cookie=$secondaryCookie;$r=growth_request('/write/account');growth_check($r['status']===302,'Password rotation invalidates the other Writer session.');$cookie=$primaryCookie;
    $login=growth_request('/write/login');$r=growth_request('/write/login',['csrf'=>growth_csrf($login),'email'=>$email,'password'=>$password]);growth_check(str_ends_with($r['headers']['location']??'','/write/login'),'Old password no longer authenticates.');
    $login=growth_request('/write/login');$r=growth_request('/write/login',['csrf'=>growth_csrf($login),'email'=>$email,'password'=>$newPassword]);growth_check(str_ends_with($r['headers']['location']??'','/write'),'New password authenticates.');
    $r=growth_request('/write/account');growth_check($r['status']===200,'The refreshed session works after password rotation.');$accountDom=new DOMDocument();@$accountDom->loadHTML($r['body']);$accountXp=new DOMXPath($accountDom);$accountNavigationFailures=growth_navigation_failures($accountXp);growth_check($accountNavigationFailures===[],'Authenticated Writer pages follow the external-link policy: '.implode('; ',$accountNavigationFailures));
    $preview=growth_request('/write/preview/'.$post);$previewDom=new DOMDocument();@$previewDom->loadHTML($preview['body']);$previewXp=new DOMXPath($previewDom);$previewLink=$previewXp->query('//a[@href="https://source.example.org/reference"]')->item(0);$previewRel=preg_split('/\\s+/',strtolower($previewLink instanceof DOMElement?$previewLink->getAttribute('rel'):''))?:[];growth_check($preview['status']===200&&$previewLink instanceof DOMElement&&$previewLink->getAttribute('target')==='_blank'&&in_array('noopener',$previewRel,true)&&in_array('noreferrer',$previewRel,true),'Private article previews also open external references in a protected new tab.');
    echo "Growth and Google tag HTTP checks passed: $checks\n";
}finally{
    if(isset($secondaryCookie)&&is_file($secondaryCookie))unlink($secondaryCookie);
    db()->prepare('DELETE FROM settings WHERE setting_key=?')->execute(['auth.password_epoch.'.$user]);
    foreach($prior as$key=>$value)db()->prepare('UPDATE settings SET setting_value=? WHERE setting_key=?')->execute([$value,$key]);
    db()->prepare('DELETE FROM posts WHERE id=?')->execute([$post]);db()->prepare('DELETE FROM users WHERE id=?')->execute([$user]);if(is_file($cookie))unlink($cookie);
}
