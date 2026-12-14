<?php
declare(strict_types=1);
/* Build the actual new partial inside the real site layout, with no database. */
require __DIR__.'/experience_render_fixture.php';
require_once dirname(__DIR__).'/app/editorial.php';
require_once dirname(__DIR__).'/app/inaugural_story.php';
$_SERVER['REQUEST_URI']='/my-thoughts/impact-driven-inspiration';
$post=['id'=>1,'slug'=>'impact-driven-inspiration','title'=>'Impact-Driven Inspiration: My Work, Passions and Purpose','standfirst'=>'An introduction to the ideas behind my work in enterprise, agribusiness, infrastructure, technology, sustainability and travel—and an invitation to connect.','published_at'=>'2026-11-04 09:00:00','video_url'=>'','featured_image'=>'/assets/images/journey/speaking.webp','featured_image_alt'=>'Waithaka Ndegwa speaking during an event.','featured_image_caption'=>'Speaking during an event.','content_html'=>file_get_contents(dirname(__DIR__).'/app/content/impact-driven-inspiration.html')];
$articleToc=editorial_toc($post['content_html']);
$storyParts=inaugural_story_parts($post,$articleToc);
if(!$storyParts||count($storyParts['chapters'])!==8)throw new RuntimeException('Expected all eight professional article chapters.');
if($storyParts['intro'].implode('',array_column($storyParts['chapters'],'html'))!==$articleToc['html'])throw new RuntimeException('Article content changed during presentation.');
$body='<article class="article article-journey" data-article data-inaugural-story>'.ef_render('partials_inaugural_story',compact('post','storyParts')).'</article>';
file_put_contents($out.'/story-article.html',ef_render('layout',['page'=>'post','post'=>$post,'content'=>$body,'suppressAnalytics'=>true,'seo'=>['title'=>$post['title'],'type'=>'article','canonical'=>url($_SERVER['REQUEST_URI'])]]));
echo "Rendered the actual story template inside the actual production layout.\n";
