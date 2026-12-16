<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/inaugural_story.php';
$checks=0;
function ist_check(bool $pass,string $message):void{if(!$pass)throw new RuntimeException($message);$GLOBALS['checks']++;}
$post=['slug'=>'impact-driven-inspiration'];
$html='<p>Original introduction.</p><h2 id="first">Agribusiness and food systems</h2><p>Original enterprise paragraph.</p><h3 id="child">Nested heading</h3><p>Keep nested content.</p><h2 id="second">Changed title</h2><p>Edited Writer content remains authoritative.</p>';
$parts=inaugural_story_parts($post,['html'=>$html]);
ist_check($parts!==null,'The inaugural article opts in.');
ist_check(count($parts['chapters'])===2,'Only H2 chapters partition the article.');
ist_check($parts['intro'].implode('',array_column($parts['chapters'],'html'))===$html,'All sanitized article markup is preserved exactly and in order.');
ist_check($parts['chapters'][0]['id']==='first','Existing editorial anchors are preserved.');
ist_check(count($parts['chapters'][0]['photos'])===1,'A relevant chapter receives its approved photograph.');
ist_check($parts['chapters'][1]['photos']===[],'An edited heading is not given a guessed photograph.');
ist_check(inaugural_story_parts(['slug'=>'another-article'],['html'=>$html])===null,'Other articles keep their original layout.');
ist_check(inaugural_story_parts($post,['html'=>'<p>No chapters.</p>'])===null,'Articles without chapters use the safe legacy layout.');
ist_check(inaugural_story_parts($post,['html'=>'<h2>No anchor</h2><p>Keep content.</p>'])===null,'Missing anchors use the legacy layout rather than losing content.');
foreach(['conversation','farm-cassava','travel-open-bus','skydiving']as$image)ist_check(is_file(dirname(__DIR__).'/assets/images/journey/'.$image.'.webp'),'Selected original photograph exists: '.$image);
require_once dirname(__DIR__).'/app/professional_profile.php';
$intro=file_get_contents(dirname(__DIR__).'/app/content/impact-driven-inspiration.html');
ist_check(!professional_retired_story_material($intro)&&count(professional_focus_areas())===6,'Current introduction and all six focus areas follow the professional boundary.');
ist_check(professional_retired_story_material('<p>Bosco Boys</p>')&&professional_retired_story_material('Christ the King High School')&&professional_retired_story_material('St. Pius X Seminary')&&professional_retired_story_material('/assets/images/journey/early-learning-480w.webp'),'Stale schooling text and image references are detected before republication.');
foreach(['<a href="/resources">Old worksheet</a>','<a href="https://www.waithakandegwa.com/resources/old">Old guide</a>','/resources?old=1']as$legacy)ist_check(professional_retired_story_material($legacy),'Retired personal resource destination is detected.');
ist_check(!professional_retired_story_material('<a href="https://www.ubunifuinstitute.com/resources">Official external provider</a>'),'Independent provider URLs are not treated as retired personal pages.');

foreach([
 '<a href="//www.waithakandegwa.com/resources/">Old protocol-relative worksheet</a>',
 '<a href="//waithakandegwa.co.ke/resources/guide?source=archive#old">Old vanity alias</a>',
 '<a href="https://www.waithakandegwa.com./resources">Old fully qualified alias</a>',
 '<a href="https://waithakandegwa.com:443/resources">Old explicit HTTPS port</a>',
 '<a href=/resources>Old unquoted root</a>',
 '<a href="&#47;&#47;www.waithakandegwa.com&#47;resources">Old encoded link</a>',
]as$legacy)ist_check(professional_retired_story_material($legacy),'Retired resource aliases cannot bypass the introduction publication guard.');
foreach([
 '<a href="//www.ubunifuinstitute.com/resources">Official external resources</a>',
 '<a href="https://waithakandegwa.com.example.org/resources">Unrelated host</a>',
 '<a href="/portal/resources">Private route</a>',
 '<a href="/resources-for-readers">Different route</a>',
 '<p>Education is an important social issue.</p>',
]as$allowed)ist_check(!professional_retired_story_material($allowed),'Current independent content and unrelated destinations remain allowed.');
ist_check(professional_retired_story_material(['content_html'=>['body'=>'<a href="//waithakandegwa.co.ke/resources">Old guide</a>']]),'Nested saved introduction fields receive the same check.');

$privateNotes=['source_notes'=>'An old link to /resources/ for comparison','writer_note'=>'Retired Bosco Boys chapter'];
ist_check(!professional_intro_publication_blocked($privateNotes+['title'=>'My work'],['Technology']),'Private research and planning notes remain private and do not block publishing.');
ist_check(professional_intro_publication_blocked($privateNotes+['seo_description'=>'See /resources/guide'],[]),'Final search metadata must pass the same check.');
ist_check(professional_intro_publication_blocked(['content_html'=>'Current article'],['Bosco Boys']),'Generated public tags cannot restore retired content.');
foreach(['early-learning.webp','early-learning-480w.webp']as$image)ist_check(!is_file(dirname(__DIR__).'/assets/images/journey/'.$image),'Retired photo is absent from active source: '.$image);
$home=file_get_contents(dirname(__DIR__).'/views/home.php');
ist_check(str_contains($home,'partials_professional_focus.php')&&strpos($home,'partials_professional_focus.php')<strpos($home,'experience-explore'),'Home presents the shared professional focus areas before general discovery.');
ist_check(!str_contains($home,'openingEssay')&&!str_contains($home,'featured-thought')&&!str_contains($home,'partials_post_card'),'Articles stay off the homepage.');
echo 'PASS: '.$checks." inaugural article content-preservation and asset checks.\n";
