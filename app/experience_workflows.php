<?php
declare(strict_types=1);
/** Shared discovery, navigation and technical SEO. Never changes a transaction or consent. */
function ux_journeys(): array {
 return [
  ['key'=>'read','title'=>'Read, learn & find opportunities','intro'=>'Start with articles, practical tools or opportunities for individuals.','links'=>['/my-thoughts'=>'Read all My Thoughts','/start-here'=>'Start here: practical guides','/my-thoughts/group/personal-experiences'=>'Personal Experiences','/my-thoughts/group/my-enterprise-journey'=>'My Enterprise Journey articles','/enterprises'=>'My Enterprise Journey profiles','/my-thoughts/group/ideas-perspectives'=>'Ideas & Perspectives','/startup-journeys'=>'Follow Startup Journeys','/founders'=>'Read Founder Stories','/resources'=>'Use a practical resource','/watch'=>'Watch published videos','/monthly-roundup'=>'Read the monthly roundup','/opportunities'=>'Find individual opportunities']],
  ['key'=>'participate','title'=>'Share a story or correction','intro'=>'Contribute a founder story or suggest a correction for review.','links'=>['/founders/submit'=>'Submit a founder story','/contact?type=correction'=>'Suggest a factual correction','/contact?type=reader_question'=>'Continue a conversation']],
  ['key'=>'promote','title'=>'Sponsored publishing','intro'=>'Check suitability, build a brief, agree the scope and follow verified delivery.','links'=>['/advertise'=>'Explore the publishing service','/advertising-policy'=>'Check advertising suitability','/promote'=>'Build an interactive brief','/partner-stories'=>'Read published partner stories']],
  ['key'=>'connect','title'=>'Contact & subscribe','intro'=>'Choose a purposeful conversation or subscribe with control over your preferences.','links'=>['/book'=>'Request a meeting','/contact'=>'Send an enquiry','/professional-information'=>'Media and professional information','/newsletter'=>'Subscribe to My Thoughts','/newsletter/preferences/request'=>'Manage email preferences']],
  ['key'=>'about','title'=>'About & Goal 2030','intro'=>'Read about my background, values, enterprise commitments and progress.','links'=>['/about'=>'Read my story and values','/about#goals-2030'=>'Goal 2030 commitments and progress','/editorial-independence'=>'Editorial independence']]
 ];
}
function ux_workspace_groups(): array {
 return [
  'Create and publish'=>['/write/articles'=>'Article library','/write/new'=>'New thought','/write/studio'=>'Studio & AI','/write/desk'=>'Sponsored features','/write/publishing'=>'Posting & calendar','/write/media'=>'Images & videos'],
  'People and messages'=>['/write/communication'=>'Communication Centre','/write/correspondence'=>'Email & response log','/write/readers'=>'Reader enquiries','/write/contact-controls'=>'Held enquiries & review','/write/meetings'=>'Meetings & booking','/write/meetings/workbench'=>'Meeting workbench'],
  'Plan and document'=>['/write/ai'=>'AI Operations Centre','/write/chatgpt'=>'ChatGPT workspace','/write/portfolio'=>'Executive portfolio','/write/followups'=>'Commitments & deadlines','/write/projects'=>'Projects & milestones','/write/documents'=>'Document inbox','/write/activity'=>'Activity & fitness','/write/program'=>'Daily & weekly programme','/write/notes'=>'Notes & reports','/write/voice'=>'Voice notes & ideas','/write/journeys'=>'Startup Journeys','/write/enterprises'=>'Enterprise portfolio'],
  'Audience and discovery'=>['/write/monthly-roundup'=>'Automatic monthly newsletter','/write/newsletter'=>'Newsletter editions','/write/seo-checks'=>'SEO publishing checks','/write/discovery'=>'Search performance','/write/visitor-statistics'=>'Visitor statistics'],
  'Review and manage'=>['/write/desk/orders'=>'Commercial orders','/write/desk/settings'=>'Commercial configuration','/write/foundation-access'=>'Foundation access','/write/applications'=>'Personal applications','/write/desk/reviews'=>'Opportunities & lifecycle review','/write/impact'=>'Impact reporting','/write/reconciliation'=>'Implementation register'],
  'Connections and security'=>['/write/continuity'=>'Independent access & recovery','/write/connections'=>'Integration directory','/write/google'=>'Google Workspace','/write/microsoft'=>'Microsoft 365','/write/security'=>'Devices & passkeys','/write/security/sign-in'=>'Sign-in & verification','/write/operations'=>'Operations & delivery','/write/activation'=>'Activation & launch readiness','/write/account'=>'My account']
 ];
}
function ux_public_metadata(): array {
 return [
  '/explore'=>['Explore the journeys · Waithaka Ndegwa','Read practical ideas, share a founder story, propose a sponsored feature or connect with Waithaka Ndegwa.'],
  '/advertise'=>['Sponsored articles and social promotion · Waithaka Ndegwa','Explore reviewed sponsored articles and agreed social promotion. Compare publishing packages, check suitability and build a private business brief.'],
  '/advertising-policy'=>['Advertising suitability and editorial standards · Waithaka Ndegwa','Understand what is reviewed before a sponsored feature is accepted: relevance, truthful claims, safety, evidence, permissions and clear disclosure.'],
  '/partner-stories'=>['Sponsored partner stories · Waithaka Ndegwa','Read clearly disclosed sponsored features about businesses, products and services, with information and links to the responsible providers.'],
  '/monthly-roundup'=>['Monthly roundups · Waithaka Ndegwa','Explore the monthly public record of writing and practical updates, with a welcome to each new month.']
 ];
}
/** Keep curated country and genuine paginated directories indexable. Search,
 * eligibility, status and arbitrary facet combinations are reader tools only. */
function ux_seo(array $seo,string $path,bool $private=false,array $query=[]): array {
 if($private)return $seo;
 $blocked=str_contains(strtolower((string)($seo['robots']??'')),'noindex');
 $meta=ux_public_metadata()[$path]??null;if($meta&&!$blocked){$seo['title']=$meta[0];$seo['description']=$meta[1];}
 $directory=in_array($path,['/opportunities','/partner-stories'],true)||preg_match('~^/opportunities/country/[a-z0-9-]+$~D',$path);
 if($directory){
  $facets=$path==='/opportunities'||$path==='/partner-stories'?['q','type','country','sector','status']:['q','type','sector','status'];
  $filtered=false;foreach($facets as$key)if(isset($query[$key])&&(!is_string($query[$key])||trim($query[$key])!=='')){$filtered=true;break;}
  $page=archive_page_number($query['page']??null);
  if($filtered||$page===null){$seo['robots']='noindex,follow';$seo['canonical']=url($path);return $seo;}
  $browse=$path==='/opportunities'&&($query['browse']??null)==='all'?['browse'=>'all']:[];
  $seo['canonical']=url(archive_page_path($path,$page,$browse));
  if($path==='/partner-stories'&&$page>1&&!$blocked)$seo['title'].=' · Page '.$page;
 }
 return $seo;
}
/** One page identity and one breadcrumb trail. Preserve specific route markup
 * (e.g. ProfilePage and CollectionPage) rather than emit a competing WebPage. */
function ux_page_schema(array $schema,array $seo,array $crumbs,bool $private=false):array {
 if($private||str_contains(strtolower((string)($seo['robots']??'')),'noindex')||(http_response_code()?:200)>=400)return [];
 $out=[];$pageIndex=null;$hasBreadcrumb=false;$global=global_webpage_schema($seo);
 foreach($schema as$node){
  if(!is_array($node))continue;$type=$node['@type']??'';
  if($type==='BreadcrumbList'){if($hasBreadcrumb)continue;$hasBreadcrumb=true;}
  if(in_array($type,['WebPage','ProfilePage','CollectionPage','AboutPage','ContactPage'],true)&&$global){
   if($pageIndex!==null){if(($out[$pageIndex]['@type']??'')==='WebPage'&&$type!=='WebPage')$out[$pageIndex]=array_replace($global,$node,['@id'=>$global['@id'],'url'=>$global['url']]);continue;}
   $node=array_replace($global,$node,['@id'=>$global['@id'],'url'=>$global['url']]);$pageIndex=count($out);
  }
  $out[]=$node;
 }
 if(!$hasBreadcrumb&&$crumbs)$out[]=ux_breadcrumb_schema($crumbs);
 if($global&&$pageIndex===null)$out[]=$global;
 return $out;
}
/** At this site sitemaps enumerate clean canonical public routes, not search
 * filters, private forms, tokens, other hosts or arbitrary URL spellings. */
function ux_clean_sitemap_entries(array $entries):array {
 $out=[];foreach($entries as$entry){
  $loc=$entry['loc']??null;if(!is_string($loc)||strlen($loc)>2048)continue;$parts=parse_url($loc);
  if(!$parts||isset($parts['query'])||isset($parts['fragment'])||isset($parts['user'])||isset($parts['pass']))continue;
  $path=$parts['path']??'';if(!preg_match('~^/(?:[A-Za-z0-9][A-Za-z0-9._-]*(?:/[A-Za-z0-9][A-Za-z0-9._-]*)*)?$~D',$path)||$loc!==url($path))continue;
  if(preg_match('~^/(?:portal|write|client|app|storage|install|payments|consent|webhooks)(?:/|$)~',$path)||in_array($path,['/promote','/search','/opportunities/suggest','/opportunities/submit'],true)||preg_match('~^/(?:newsletter/(?:confirm|unsubscribe|preferences)|founders/follow-up|opportunities/(?:review|evidence))(?:/|$)~',$path))continue;
  $row=['loc'=>$loc];$last=$entry['lastmod']??null;
  if(is_string($last)&&preg_match('/^\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2}))?$/D',$last)){
   $stamp=strtotime($last);$date=DateTimeImmutable::createFromFormat('!Y-m-d',substr($last,0,10),new DateTimeZone('UTC'));
   if($stamp!==false&&$stamp<=time()&&$date&&$date->format('Y-m-d')===substr($last,0,10))$row['lastmod']=$last;
  }
  if(!isset($out[$loc])||isset($row['lastmod'])&&(!isset($out[$loc]['lastmod'])||strtotime($row['lastmod'])>strtotime($out[$loc]['lastmod'])))$out[$loc]=$row;
 }
 return array_values($out);
}
function ux_breadcrumbs(array $seo,string $path,bool $private=false): array {
 if($private||$path==='/'||str_contains(strtolower((string)($seo['robots']??'')),'noindex')||(http_response_code()?:200)>=400||str_starts_with($path,'/portal')||str_starts_with($path,'/write')||str_starts_with($path,'/client'))return [];
 $known=['/my-thoughts'=>'My Thoughts','/startup-journeys'=>'Startup Journeys','/founders'=>'Founder Stories','/resources'=>'Resources','/watch'=>'Watch','/partner-stories'=>'Partner stories','/monthly-roundup'=>'Monthly roundups','/enterprises'=>'Enterprise areas','/explore'=>'All sections','/advertise'=>'Sponsored publishing','/advertising-policy'=>'Advertising policy','/about'=>'About','/start-here'=>'Start here','/professional-information'=>'Professional information','/opportunities'=>'Opportunities'];
 $parts=explode('/',trim($path,'/'));$root='/'.($parts[0]??'');if(!isset($known[$root]))return [];
 $out=[['name'=>'Home','url'=>url('/')]];$out[]=['name'=>$known[$root],'url'=>url($root)];
 if($path!==$root){$name=preg_replace('/\s*[·|—]\s*Waithaka Ndegwa.*$/u','',(string)($seo['title']??''));if(!$name)return [];$out[]=['name'=>mb_substr(strip_tags($name),0,160),'url'=>(string)($seo['canonical']??url($path))];}
 return $out;
}
function ux_breadcrumb_schema(array $crumbs): array {
 $items=[];foreach($crumbs as$i=>$crumb)$items[]=['@type'=>'ListItem','position'=>$i+1,'name'=>$crumb['name'],'item'=>$crumb['url']];return ['@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>$items];
}
function ux_sitemap_entries(): array {
 $entries=desk_sitemap();$extra=['/explore','/advertise','/advertising-policy','/monthly-roundup'];foreach($extra as$path)$entries[]=['loc'=>url($path)];
 foreach(comm_records('roundup.edition',240)as$r)if(!empty($r['public'])&&is_int($r['published_at']??null)&&$r['published_at']<=time()&&preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D',$r['key']??''))$entries[]=['loc'=>url('/monthly-roundup/'.$r['key']),'lastmod'=>gmdate(DATE_ATOM,$r['published_at'])];
 return ux_clean_sitemap_entries($entries);
}
/** Shared authoritative sitemap inventory. Reader-facing sitemap and editorial
 * link review use the same visibility and canonical boundary. */
function ux_primary_sitemap_entries():array {
 require_once __DIR__.'/ubunifu_events.php';
 $entries=[];foreach(['/','/my-thoughts','/about','/contact','/contribute','/privacy','/cookies','/legal','/terms','/contribution-terms','/editorial-independence','/photo-credits']as$p)$entries[]=['loc'=>url($p)];
 foreach(categories()as$c)$entries[]=['loc'=>url('/topic/'.$c['slug'])];
 foreach(article_editable_groups()as$definition)$entries[]=['loc'=>url($definition['path'])];
 $entries=array_merge($entries,editorial_article_sitemap_entries());
 if(function_exists('app_sitemap_entries'))$entries=array_merge($entries,app_sitemap_entries());
 $entries=array_merge($entries,enterprise_sitemap(),opportunity_sitemap(),ux_sitemap_entries());
 if(ubie_public_state()['events'])$entries[]=['loc'=>url('/events')];
 return ux_clean_sitemap_entries($entries);
}
/** Offline contextual link checks. Absence from the sitemap does not prove a
 * broken link; no requests, redirects, raw unknown URLs or credentials. */
function ux_contextual_links(string $source,string $html,array $inventory):array {
 $result=['coverage'=>'complete','targets'=>[],'unknown'=>0,'noncanonical'=>0,'private'=>0,'generic'=>0];
 if(strlen($html)>262144){$result['coverage']='unavailable';return $result;}
 if(trim($html)==='')return $result;
 $dom=new DOMDocument();$prior=libxml_use_internal_errors(true);
 try{$ok=$dom->loadHTML('<?xml encoding="UTF-8"?>'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}catch(Throwable){$ok=false;}finally{libxml_clear_errors();libxml_use_internal_errors($prior);}
 if(!$ok){$result['coverage']='unavailable';return $result;}
 $origin=parse_url(base_url());$host=strtolower((string)($origin['host']??''));$links=$dom->getElementsByTagName('a');$targets=[];
 if($links->length>500){$result['coverage']='partial';}
 for($i=0;$i<min(500,$links->length);$i++){
  $a=$links->item($i);if(!$a||!$a->hasAttribute('href'))continue;
  $href=trim($a->getAttribute('href'));if($href===''||str_starts_with($href,'#'))continue;
  if(preg_match('/[\x00-\x20\x7f\\\\]/',$href)){$result['noncanonical']++;continue;}
  $p=parse_url($href);if(!$p){$result['noncanonical']++;continue;}
  if(isset($p['scheme'])&&!in_array(strtolower($p['scheme']),['http','https'],true))continue;
  if(isset($p['host'])&&strtolower($p['host'])!==$host)continue;
  if(!isset($p['host'])&&!str_starts_with($href,'/')){$result['noncanonical']++;continue;}
  $path=$p['path']??'/';
  if(preg_match('~^/(?:portal|write|client|app|storage|install|payments|consent|webhooks)(?:/|$)~i',$path)||preg_match('~^/(?:newsletter/(?:confirm|unsubscribe|preferences)|founders/follow-up|opportunities/(?:review|evidence|submit|suggest))(?:/|$)~i',$path)){$result['private']++;continue;}
  $canonical=url($path);
  if(isset($p['query'])||isset($p['user'])||isset($p['pass'])||str_contains($path,'%')||str_contains($path,'..')||isset($p['host'])&&(($p['scheme']??'')!==($origin['scheme']??'')||($p['port']??null)!==($origin['port']??null))){$result['noncanonical']++;continue;}
  if($canonical===$source)continue;
  if(!isset($inventory[$canonical])){$result['unknown']++;continue;}
  $targets[$canonical]=true;
  $label=trim(preg_replace('/\s+/u',' ',$a->textContent)??'');
  if($label===''){foreach($a->getElementsByTagName('img')as$img)$label.=' '.$img->getAttribute('alt');$label=trim($label);}
  if($label===''||preg_match('/^(?:click here|here|read more|learn more|more|link|website|this|continue)(?:\s*[.!:→↗])?$/iu',$label))$result['generic']++;
 }
 $result['targets']=array_keys($targets);return $result;
}

function ux_pending_counts(): array {
 $queries=['Enquiries awaiting a next step'=>"SELECT COUNT(*) FROM reader_enquiries WHERE status IN ('new','waiting')",'Email needing attention'=>"SELECT COUNT(*) FROM email_outbox WHERE status IN ('failed','ambiguous')",'Publishing jobs needing review'=>"SELECT COUNT(*) FROM publishing_jobs WHERE status IN ('failed','ambiguous','reconnect')",'Private article drafts'=>"SELECT COUNT(*) FROM posts WHERE status='draft'"];
 $out=[];foreach($queries as$label=>$sql)try{$out[$label]=(int)db()->query($sql)->fetchColumn();}catch(Throwable){$out[$label]=null;}return $out;
}
/** Check effective public metadata, not private desk draft fields. All
 * findings are editorial prompts, never inferred Google ranking penalties. */
function ux_seo_review(array $rows,?array $sitemap=null):array {
 $seenTitles=[];$seenDescriptions=[];$links=[];$incoming=[];$inventory=[];
 if($sitemap!==null){foreach($sitemap as$entry)if(isset($entry['loc']))$inventory[$entry['loc']]=true;foreach($rows as$r){$source=(string)$r['url'];$summary=ux_contextual_links($source,(string)($r['content_html']??''),$inventory);$links[$source]=$summary;foreach($summary['targets']as$target)$incoming[$target][$source]=true;}}
 $prepared=[];
 foreach($rows as$r){
  $title=plain_text((string)($r['seo_title']??''))?:plain_text((string)($r['title']??''));
  $description=plain_text((string)($r['seo_description']??''))?:plain_text((string)($r['standfirst']??''));
  if($description==='')$description=excerpt((string)($r['content_html']??''),160);
  $titleKey=mb_strtolower($title);$descriptionKey=mb_strtolower($description);
  if($titleKey!=='')$seenTitles[$titleKey]=($seenTitles[$titleKey]??0)+1;
  if($descriptionKey!=='')$seenDescriptions[$descriptionKey]=($seenDescriptions[$descriptionKey]??0)+1;
  $prepared[]=[$r,$title,$description,$titleKey,$descriptionKey];
 }
 $out=[];foreach($prepared as[$r,$title,$description,$titleKey,$descriptionKey]){
  $notes=[];
  if($title==='')$notes[]='Add a distinct descriptive search title.';
  elseif(($seenTitles[$titleKey]??0)>1)$notes[]='Another sampled page has the same effective search title.';
  if(mb_strlen($title)>80)$notes[]='Review whether the search title can be more focused.';
  if($description==='')$notes[]='Add a useful original summary.';
  elseif(($seenDescriptions[$descriptionKey]??0)>1)$notes[]='Another sampled page has the same effective search description.';
  if(trim((string)($r['seo_description']??''))===''&&trim((string)($r['standfirst']??''))==='')$notes[]='Review the generated excerpt; write an original summary.';
  if(mb_strlen($description)>220)$notes[]='Review the preview description for focus; length is not a ranking rule.';
  if(empty($r['image_ready']))$notes[]='Approved relevant photograph is missing or awaiting review.';
  elseif(empty($r['image_alt_ready']))$notes[]='Write an accurate featured-image description instead of a fallback title.';
  $linkSummary=null;if($sitemap!==null){
   $l=$links[$r['url']];$linkSummary=['coverage'=>$l['coverage'],'outbound'=>count($l['targets']),'inbound_sample'=>count($incoming[$r['url']]??[]),'unknown'=>$l['unknown'],'noncanonical'=>$l['noncanonical'],'private'=>$l['private'],'generic'=>$l['generic']];
   if($l['coverage']!=='complete')$notes[]='Contextual link scan was incomplete; review the article body manually.';
   elseif(!$l['targets'])$notes[]='Consider a useful contextual link to a related canonical article or resource when relevant.';
   if($l['unknown'])$notes[]='Verify local links outside the current sitemap inventory; these are not confirmed broken links.';
   if($l['noncanonical'])$notes[]='Review relative, parameterized or noncanonical local links.';
   if($l['private'])$notes[]='Review possible private-route links in the public article urgently.';
   if($l['generic'])$notes[]='Use descriptive, concise link text where it helps readers.';
  }
  $out[]=['id'=>(int)$r['id'],'title'=>$r['title'],'url'=>$r['url'],'effective_title'=>$title,'effective_description'=>$description,'notes'=>$notes,'links'=>$linkSummary];
 }
 return $out;
}
function ux_seo_audit(): array {
 require_once __DIR__.'/article_banner_policy.php';require_once __DIR__.'/editorial_banners.php';
 $q=db()->query('SELECT p.id,p.title,p.slug,p.standfirst,p.seo_title,p.seo_description,p.content_html,p.featured_image,p.featured_image_alt,p.featured_image_caption FROM posts p WHERE '.editorial_public_where().' ORDER BY p.published_at DESC,p.id DESC LIMIT 120');
 $rows=[];foreach($q->fetchAll()as$p){$image=abp_post_image($p);$p['url']=url('/my-thoughts/'.$p['slug']);$p['image_ready']=$image['url']!=='';$p['image_alt_ready']=!empty($image['real_photo'])&&trim((string)$image['alt'])!==''||$p['image_ready']&&trim((string)$p['featured_image_alt'])!=='';$rows[]=$p;}
 // Public desk records use the frozen public fields and article, never the
 // current writer draft. Keep each original canonical opportunity URL.
 foreach(['opportunity'=>60,'sponsored'=>20]as$kind=>$limit){$count=0;foreach(desk_public_list($kind)as$r){
  if($kind==='opportunity'&&!opportunity_person_visible_record($r))continue;
  $p=$r['public']['article']??null;if(!is_array($p))continue;
  $publicRecord=$r;$publicRecord['fields']=$r['public']['fields'];
  $image=eb_record_image($publicRecord,$p,false);$p['id']=(int)$r['post_id'];$p['url']=url(desk_path($r));
  // The desk route's actual search metadata is its public title/standfirst,
  // not optional private writer SEO overrides.
  $p['seo_title']='';$p['seo_description']='';if($kind==='sponsored')$p['standfirst']='Sponsored feature. '.($p['standfirst']?:excerpt($p['content_html'],220));
  $p['image_ready']=!empty($image['url'])||$kind==='sponsored'&&!empty($p['featured_image']);$p['image_alt_ready']=!empty($image['alt'])||$kind==='sponsored'&&!empty($p['featured_image_alt']);$rows[]=$p;
  if(++$count>=$limit)break;
 }}
 return ux_seo_review($rows,ux_primary_sitemap_entries());
}
function ux_dispatch(string $path): bool {
 if($path==='/publishing-sitemap.xml'){journeys_method(['GET','HEAD']);header('Content-Type: application/xml; charset=utf-8');if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo sitemap_xml(ux_sitemap_entries());return true;}
 if(in_array($path,['/explore','/advertise','/advertising-policy'],true)){journeys_method(['GET','HEAD']);$meta=ux_public_metadata()[$path];$view=match($path){'/explore'=>'hub','/advertise'=>'advertise',default=>'advertising_policy'};render('experience/'.$view,['page'=>'experience','seo'=>['title'=>$meta[0],'description'=>$meta[1],'canonical'=>url($path)]]);return true;}
 if(!in_array($path,['/write/control-centre','/write/seo-checks'],true))return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD']);try{desk_owner();}catch(Throwable){http_response_code(403);return true;}
 if($path==='/write/control-centre')render_write('control_centre',['writeTitle'=>'Control centre','counts'=>ux_pending_counts()]);else render_write('seo_checks',['writeTitle'=>'SEO publishing checks','checks'=>ux_seo_audit()]);return true;
}
