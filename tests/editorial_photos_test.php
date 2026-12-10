<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/editorial_banners.php';
require dirname(__DIR__).'/app/article_banner_policy.php';
function url(string $path=''):string{return 'https://photo.example.com/'.ltrim($path,'/');}
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function featured_image_url(?string $source):string{return url((string)$source);}
function responsive_image_attrs(?string $source,string $sizes='100vw'):string{return 'src="'.e((string)$source).'"';}
function ensure(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$count=0;$seen=[];$photoCount=0;
foreach(ep_catalogues()as$directory=>$c){$photoCount+=count($c['photos']);
$base=dirname(__DIR__).'/assets/images/'.$directory.'/';
$evidence=json_decode((string)file_get_contents($base.'provenance.json'),true,64,JSON_THROW_ON_ERROR);
$proof=array_column($evidence['photos'],null,'id');
foreach($c['photos']as$p){
    foreach($proof[$p['id']]['files']as$f){
        ensure(hash_file('sha256',$base.$f['name'])===$f['sha256'],'Compiled photo hash mismatch');
        $s=getimagesize($base.$f['name']);$small=str_ends_with($f['name'],'-small.jpg');
        ensure($s['mime']==='image/jpeg'&&[$s[0],$s[1]]===($small?[640,336]:[1200,630]),'Photographic dimensions');
    }
    foreach(['articles','opportunities']as$scope)foreach($p[$scope]as$slug){
        // The original campus asset remains in the immutable source archive, not the live directory.
        if($scope==='opportunities'&&$slug==='opportunities-directory')continue;
        ensure(!isset($seen[$scope][$slug]),'Ambiguous photo assignment');$seen[$scope][$slug]=true;
        $a=ep_photo($slug,$scope);ensure($a!==null&&!$a['illustration']&&$a['real_photo'],'Real asset unavailable: '.$slug);
        ensure(str_contains(ep_credit($a),e(url('/photo-credits#photo-'.$p['id'])))&&!str_contains(ep_credit($a),e($p['source']))&&!str_contains(ep_credit($a),e($p['license_url'])),'Compact local attribution link; no external credit links on editorial pages');
        ensure(str_contains(ep_attrs($a),'width="1200"')&&str_contains(ep_attrs($a),'640w'),'Responsive asset variants');
        ensure(str_contains(ep_attrs($a),'data-editorial-photo-id="'.e($p['id']).'"'),'Exact source association retained in responsive image attributes');
        if($scope==='articles'){
            $r=abp_post_image(['slug'=>$slug,'featured_image'=>'/assets/images/logo.png']);ensure($r['url']===$a['url'],'Article photo selected over logo');
            $r=abp_post_image(['slug'=>$slug,'featured_image'=>'/assets/images/previous.jpg','featured_image_caption'=>'AI-generated editorial composite']);ensure($r['url']===$a['url'],'Real photo selected over illustration');
        }elseif($slug!=='opportunities-directory'){
            $r=eb_record_image(['kind'=>'opportunity','slug'=>$slug,'public'=>['fields'=>['sponsored'=>false]]]);
            ensure($r['url']===$a['url'],'Opportunity photo selected over illustration');
        }
        $count++;
    }
}
}
ensure(ep_photo('opportunities-directory','opportunities')===null,'Generic directory must not select a decorative photograph');
$view=file_get_contents(dirname(__DIR__).'/views/desk/index.php');
ensure(!str_contains($view,'data-directory-banner')&&!str_contains($view,'$directoryArt')&&str_contains($view,'opportunity-directory-hero')&&str_contains($view,'wn_social_default_url()'),'Compact text-only directory and approved metadata');
ensure($photoCount===57,'All twenty-four immutable photo catalogues must be verified');
$nairobi=ep_photo('undp-ieee-genai-for-good-cities-2026','opportunities');
ensure($nairobi!==null&&$nairobi['photo_id']==='nairobi-kicc-skyline-december-2025'&&$nairobi['license']==='CC BY-SA 4.0'&&str_contains($nairobi['caption'],'not an image of an UNDP'), 'Contextual city photograph only');
ensure(str_contains(ep_credit($nairobi),'/photo-credits#photo-nairobi-kicc-skyline-december-2025'),'Original attribution retained in local index');
$limassol=ep_photo('cyprusaid-university-limassol-scholarships-2026-2027','opportunities');
ensure($limassol!==null&&$limassol['photo_id']==='limassol-skyline-2024'&&$limassol['license']==='CC BY-SA 4.0'&&str_contains($limassol['caption'],'not a photograph of the University of Limassol campus'),'Exact reviewed contextual photo only: cyprusaid-university-limassol-scholarships-2026-2027');
ensure(str_contains(ep_credit($limassol),'/photo-credits#photo-limassol-skyline-2024'),'Original attribution retained in local index: limassol-skyline-2024');
$drissa=ep_photo('front-line-protection','opportunities');
ensure($drissa!==null&&$drissa['photo_id']==='drissa-traore-human-rights-conference-2021'&&$drissa['license']==='CC BY-SA 2.0'&&str_contains($drissa['caption'],'not a Front Line Defenders grantee'),'Exact reviewed contextual photo only: front-line-protection');
ensure(str_contains(ep_credit($drissa),'/photo-credits#photo-drissa-traore-human-rights-conference-2021'),'Original attribution retained in local index: drissa-traore-human-rights-conference-2021');
$saspol=ep_photo('prince-claus-relief','opportunities');
ensure($saspol!==null&&$saspol['photo_id']==='saspol-caves-ladakh-2021'&&$saspol['license']==='CC BY-SA 4.0'&&str_contains($saspol['caption'],'not a current relief-grant recipient'),'Exact reviewed contextual photo only: prince-claus-relief');
ensure(str_contains(ep_credit($saspol),'/photo-credits#photo-saspol-caves-ladakh-2021'),'Original attribution retained in local index: saspol-caves-ladakh-2021');
$usip=ep_photo('unaoc-generation-dialogue-young-peacebuilders-2027','opportunities');
ensure($usip!==null&&$usip['photo_id']==='usip-youth-peacebuilders-dialogue-2016'&&$usip['license']==='CC BY 2.0'&&str_contains($usip['caption'],'not a UNAOC Generation Dialogue event'),'Exact reviewed contextual photo only: unaoc-generation-dialogue-young-peacebuilders-2027');
ensure(str_contains(ep_credit($usip),'/photo-credits#photo-usip-youth-peacebuilders-dialogue-2016'),'Original attribution retained in local index: usip-youth-peacebuilders-dialogue-2016');
$au=ep_photo('au-ecosocc-civil-society-democratic-resilience-book-2026','opportunities');
ensure($au!==null&&$au['photo_id']==='adef-meeting-african-union-2016'&&$au['license']==='CC BY-SA 4.0'&&str_contains($au['caption'],'not an AU ECOSOCC book-call event'),'ADEF is institutional context, not an ECOSOCC event or participant photo.');
ensure(str_contains(ep_credit($au),'/photo-credits#photo-adef-meeting-african-union-2016'),'ADEF attribution retained in local index.');
$thrive=ep_photo('thrive-fellowship-summer-2027','opportunities');ensure($thrive!==null&&$thrive['photo_id']==='stripe-san-francisco-office-2019'&&$thrive['license']==='CC BY-SA 4.0'&&str_contains($thrive['caption'],'not a Thrive office'),'Reviewed historical portfolio context replaces rejected Puck Building, not a fellowship venue.');
$uneca=ep_photo('mo-ibrahim-leadership-fellowship-uneca-2027','opportunities');ensure($uneca!==null&&$uneca['photo_id']==='un-addis-ababa-plenary-hall-2009'&&$uneca['license']==='Public domain'&&str_contains($uneca['caption'],'does not show the 2027'),'Reviewed historic plenary context replaces rejected low-resolution UNECA photo.');
$malawi=ep_photo('malawi-drsh-flexible-seed-grants','opportunities');
ensure($malawi!==null&&$malawi['photo_id']==='malawi-local-sorghum-variety-2010'&&$malawi['license']==='CC BY-SA 2.0'&&str_contains($malawi['caption'],'not a photograph of a DRSH grant recipient'),'Exact reviewed crop context only');
ensure(str_contains(ep_credit($malawi),'/photo-credits#photo-malawi-local-sorghum-variety-2010'),'Original attribution retained in local index');
foreach(['ilo-safe-labour-migration-writing-competitions-2026'=>'ilo-geneva-headquarters-2012','aerc-industrial-policy-growth-africa-research-2026'=>'industrial-policy-research-panel-2013']as$slug=>$id){
    $image=ep_photo($slug,'opportunities');
    ensure($image!==null&&$image['photo_id']===$id&&$image['real_photo']&&!$image['illustration']&&str_contains($image['caption'],'not a photograph of'),'Archival institutional context does not represent the current opportunity: '.$slug);
    ensure(str_contains(ep_credit($image),'/photo-credits#photo-'.$id),'Exact archival photo attribution for '.$slug);
}
foreach(['mbzuai-graduate-scholarships-2027'=>'mbzuai-multiuse-hall-2023','vliruos-icp-connect-scholarships-2027-2028'=>'ku-leuven-library-reading-room-2017']as$slug=>$id){
    $image=ep_photo($slug,'opportunities');
    ensure($image!==null&&$image['photo_id']===$id&&$image['real_photo']&&!$image['illustration']&&str_contains($image['caption'],'not a photograph of'),'Institution-specific campus context does not claim scholarship participation: '.$slug);
    ensure(str_contains(ep_credit($image),'/photo-credits#photo-'.$id),'Exact local attribution for '.$slug);
}
$uwc=ep_photo('uwc-malawi-scholarships-2027','opportunities');
ensure($uwc!==null&&$uwc['photo_id']==='uwc-east-africa-rafiki-hall-2018'&&$uwc['real_photo']&&!$uwc['illustration']&&str_contains($uwc['caption'],'not a Malawi selection event'),'UWC campus context must not imply scholarship selection or placement.');
$yai=ep_photo('young-africa-innovates-nigeria-cohort-2-2026','opportunities');
ensure($yai!==null&&$yai['photo_id']==='bida-poly-building-tech-lab-2021'&&$yai['real_photo']&&!$yai['illustration']&&str_contains($yai['caption'],'not a Young Africa Innovates participant'),'YAI receives only the reviewed contextual Nigerian technical-lab photo.');
ensure(str_contains(ep_credit($yai),'/photo-credits#photo-bida-poly-building-tech-lab-2021'),'YAI image uses the local source-credit index.');
$pulitzer=ep_photo('pulitzer-africa-reporting','opportunities');
ensure($pulitzer!==null&&$pulitzer['photo_id']==='tanzania-photographers-at-work-2016'&&$pulitzer['real_photo']&&!$pulitzer['illustration']&&str_contains($pulitzer['caption'],'no Pulitzer Center grant'),'Pulitzer listing receives only the reviewed contextual photojournalism image.');
ensure(str_contains(ep_credit($pulitzer),'/photo-credits#photo-tanzania-photographers-at-work-2016'),'Pulitzer image uses the local source-credit index.');
foreach(['undp-timbuktoo-healthtech-launchpad'=>'kenya-laboratory-team-2015','undp-timbuktoo-creativetech-launchpad'=>'nigeria-language-workshop-2025','nigeria-uspf-changemaker-challenge-2026'=>'lagos-developer-meetup-2019']as$slug=>$photoId){
    $photo=ep_photo($slug,'opportunities');
    ensure($photo!==null&&$photo['photo_id']===$photoId&&$photo['real_photo']&&!$photo['illustration']&&str_contains($photo['caption'],'not a photograph'),'Distinct reviewed sector context for '.$slug);
    ensure(str_contains(ep_credit($photo),'/photo-credits#photo-'.$photoId),'Exact local attribution for '.$slug);
}

$berkeley=ep_photo('cega-african-research-fellowship-2027-2028','opportunities');
ensure($berkeley!==null&&$berkeley['photo_id']==='berkeley-memorial-glade-2022'&&$berkeley['real_photo']&&!$berkeley['illustration']&&str_contains($berkeley['caption'],'not a photograph of CEGA fellows'),'Reviewed Berkeley campus context is exact');
foreach(['nimasa-blue-economy-accelerator-hackathon-2026'=>'mombasa-container-ship','ecowyert-south-africa-regional-trade-training'=>'durban-container-terminal']as$slug=>$id){
    $image=ep_photo($slug,'opportunities');
    ensure($image!==null&&$image['photo_id']===$id&&$image['real_photo']&&!$image['illustration']&&str_contains($image['caption'],'not a photograph'),'Reviewed maritime context is exact: '.$slug);
}
ensure(ep_photo('ait-scholarships-january-2027','opportunities')['photo_id']==='ait-library-2018','Reviewed replacement library photograph is assigned.');
ensure(ep_photo('ejust-ticad9-african-scholarships-fall-2027','opportunities')['photo_id']==='ejust-campus-entrance-2020','Reviewed E-JUST campus entrance is assigned.');
foreach(['sfu-international-undergraduate-scholars-entrance-2027'=>'sfu-burnaby-campus','notre-dame-master-global-affairs-funding-2027'=>'notre-dame-golden-dome']as$slug=>$id){$image=ep_photo($slug,'opportunities');ensure($image!==null&&str_contains($image['url'],$id)&&!$image['illustration']&&str_contains($image['caption'],'not a photograph')||$image!==null&&str_contains($image['url'],$id)&&str_contains($image['caption'],'not the Keough School'),'Exact campus context: '.$slug);}
$institutional=['makerere-infectious-disease-modelling-fellowship-2026'=>'makerere-ivory-tower','makerere-midwize-embolden-phd-2026'=>'makerere-ivory-tower','mastercard-foundation-scholars-cmu-africa-open'=>'cmu-africa-campus','mastercard-foundation-scholars-alu-open'=>'alu-learning-lab'];
foreach($institutional as$slug=>$asset){$photo=ep_photo($slug,'opportunities');ensure($photo!==null&&str_contains($photo['url'],$asset)&&str_contains($photo['caption'],'not a photograph')||$photo!==null&&str_contains($photo['url'],$asset)&&str_contains($photo['caption'],'not an image'),'Institutional photograph matches exact scope: '.$slug);}
$ev=ep_photo('electric-vehicles-biofuels-africa','articles');
ensure($ev!==null&&str_contains($ev['url'],'nairobi-basigo-electric-bus')&&str_contains($ev['caption'],'not a photograph of the Dangote, Turkana or Crostar projects'),'EV photograph has exact Kenyan transport context.');
ensure(abp_post_image(['slug'=>'electric-vehicles-biofuels-africa','featured_image'=>'/assets/images/articles/ev-biofuels-approved-20261104.jpg','featured_image_caption'=>'AI-generated editorial composite'])['url']===$ev['url'],'Retired EV graphic is replaced by reviewed photograph.');
$choreo=ep_photo('choreomundus-erasmus-mundus-scholarships-2027','opportunities');
ensure($choreo!==null&&str_contains($choreo['url'],'vmu-central-building-')&&str_contains($choreo['caption'],'2 April 2017')&&str_contains($choreo['caption'],'not a photograph of the Choreomundus cohort'),'Selected photograph is accurate coordinating-university context');
$each=ep_photo('each-erasmus-mundus-analytical-chemistry-2027','opportunities');
$aurora=ep_photo('aurora-humanitarian-research-grants','opportunities');
ensure($each!==null&&str_contains($each['url'],'tartu-chemicum-laboratory-')&&str_contains($each['caption'],'not a photograph of scholarship recipients'),'EACH photo matches the chemistry context only');
ensure($aurora!==null&&str_contains($aurora['url'],'aurora-prize-ceremony-')&&str_contains($aurora['caption'],'24 April 2016')&&str_contains($aurora['caption'],'not a photograph of the online research assignment')&&str_contains($aurora['caption'],'not guaranteed'),'Aurora photo explicitly separates historical prize and research');
ensure(ep_photo('opportunities-directory','opportunities')===null,'General directory cannot inherit either institution photograph');
ensure(abp_post_image(['slug'=>'christmas-truce-humanity-leadership','featured_image'=>'/assets/images/owner-approved.jpg','featured_image_caption'=>'Approved photograph'])['policy']==='approved-custom-image','Existing approved custom photo retained');
$paid=['kind'=>'opportunity','slug'=>'idea-wild-equipment','public'=>['fields'=>['sponsored'=>true],'creatives'=>['landscape'=>['url'=>'https://photo.example.com/client.jpg','alt'=>'Client approved']]]];
ensure(eb_record_image($paid)===$paid['public']['creatives']['landscape'],'Commercial creative remains isolated');
ensure(ep_photo('unknown','articles')===null,'No inferred or misleading photography');
$contexts=ep_context_assignments();$contextCount=0;
foreach($contexts as$scope=>$rows)foreach($rows as$slug=>$row){
    ensure(!isset($seen[$scope][$slug]),'Context cannot override direct photo assignment.');
    $image=ep_photo($slug,$scope);
    ensure($image!==null&&!empty($image['real_photo'])&&!$image['illustration']&&$image['caption']===$row['caption'],'Explicit contextual photo retains exact caption: '.$slug);
    ensure(str_contains(ep_credit($image),e(url('/photo-credits#photo-'.$row['photo_id'])))&&!str_contains(ep_credit($image),e($image['source']))&&!str_contains(ep_credit($image),e($image['license_url'])),'Contextual photographs retain compact local attribution link');
    if($scope==='articles')ensure(abp_post_image(['slug'=>$slug,'featured_image'=>'/assets/article-banner.php?v=legacy'])['url']===$image['url'],'Replace the specific illustrated article with a verified contextual photo.');
    else ensure(eb_record_image(['kind'=>'opportunity','slug'=>$slug,'public'=>['fields'=>['sponsored'=>false]]])['url']===$image['url'],'Replace the specific illustrated opportunity with verified contextual photo.');
    $contextCount++;
}
ensure($contextCount===26,'All twenty-six reviewed contextual assignments are retained.');
$humboldt=ep_photo('humboldt-residency-oceanic-horizons-2027','opportunities');
ensure($humboldt!==null&&$humboldt['photo_id']==='mombasa-container-ship'&&$humboldt['license']==='CC BY 4.0'&&str_contains($humboldt['caption'],'not a photograph of the German residency'),'Humboldt has exact thematic maritime context and no implied participant or venue.');
$delivery=ep_photo('social-enterprise-s-next-test-turning-commitments-into-delivery','articles');
ensure($delivery!==null&&$delivery['photo_id']==='lodwar-mothers-greenhouse-2011'&&$delivery['credit']==='Marisol Grandon/Department for International Development'&&$delivery['license']==='CC BY-SA 2.0'&&str_contains($delivery['caption'],'not a photograph of the 2026 award recipients'),'Exact historical article context, source credit and license retained.');
ensure(abp_post_image(['slug'=>'social-enterprise-s-next-test-turning-commitments-into-delivery','featured_image'=>'/assets/images/logo.png'])['url']===$delivery['url'],'Article photo selected over any previous logo.');
foreach(['beit-trust-postgraduate-scholarships-2027-2028'=>'cambridge-kings','jj-wbgsp-2027-developing-country-scholarships'=>'berkeley-memorial-glade-2022','ecowyert-zimbabwe-regional-trade-training'=>'durban-container-terminal']as$slug=>$photoId){$image=ep_photo($slug,'opportunities');ensure($image!==null&&$image['photo_id']===$photoId,'Official programme-context photo retained: '.$slug);}
foreach(['commonwealth-shared-scholarships-2027-2028'=>'cambridge-kings','erasmus-mundus-joint-masters-2027'=>'dcu-oreilly-library']as$slug=>$photoId){$image=ep_photo($slug,'opportunities');ensure($image!==null&&$image['photo_id']===$photoId&&str_contains($image['caption'],'not a photograph of scholarship recipients')||$image!==null&&$image['photo_id']===$photoId&&str_contains($image['caption'],'Not a photograph of scholarship recipients'),'Verified participating institution and non-recipient context: '.$slug);}
foreach(['undp-timbuktoo-edtech-launchpad'=>'agriculture-learning','undp-timbuktoo-greentech-launchpad'=>'wastewater-recovery','twas-research-continuity-grants-africa-2026'=>'tartu-chemicum-laboratory','irex-community-solutions-program-2027'=>'conservation-fieldwork','growthafrica-sama-innovation-cafe-kenya-cohort-1'=>'nairobi-merchant','africa-business-accelerator-2027-cohort-1'=>'nairobi-merchant']as$slug=>$photoId){
    ensure(($contexts['opportunities'][$slug]['photo_id']??null)===$photoId,'Reviewed context is retained for '.$slug);
    $photo=ep_photo($slug,'opportunities');
    ensure($photo!==null&&str_contains($photo['url'],$photoId)&&!$photo['illustration'],'Reviewed contextual photograph is available for '.$slug);
}
foreach(['post.php','partials_post_card.php','partials_inaugural_story.php','desk/index.php','desk/article.php']as$template)ensure(!str_contains((string)file_get_contents(dirname(__DIR__).'/views/'.$template),'ep_credit('),'Public editorial template omits inline attribution: '.$template);
ensure(str_contains((string)file_get_contents(dirname(__DIR__).'/views/layout.php'),'data-editorial-photo-sources'),'Public footer keeps single image source index');
$credits=ep_credit_entries();$creditPage=ep_credit_page();
foreach($credits as$id=>$credit){
    ensure(substr_count($creditPage,'id="photo-'.e($id).'"')===1,'Exactly one local attribution destination per reviewed photo.');
    ensure(str_contains($creditPage,e($credit['source']))&&str_contains($creditPage,e($credit['license_url']))&&str_contains($creditPage,e($credit['credit']))&&str_contains($creditPage,e($credit['license'])),'Complete original source, credit and licence retained.');
}
foreach(ep_catalogues()as$catalog)foreach($catalog['photos']as$p)foreach(['articles','opportunities']as$scope)foreach($p[$scope]as$slug){if($slug==='opportunities-directory')continue;ensure(isset($credits[$p['id']]),'Every displayed direct photograph has a credit destination.');}
foreach($contexts as$rows)foreach($rows as$row)ensure(isset($credits[$row['photo_id']]),'Every displayed contextual photograph has a credit destination.');
ensure(ep_credit(['real_photo'=>false])==='','No photo credits for unreviewed or sponsored imagery.');
ensure(!preg_match('~>https?://[^<]+<~i',$creditPage),'No raw URL text in credits page.');
$count+=$contextCount;
echo "PASS: ". $photoCount." verified photographic sources, ".$count." explicit subject assignments, intact credits and image selection.\n";
