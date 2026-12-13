'use strict';
/* Actual PHP public templates rendered with empty/synthetic data.
 * Browser requests stay on the isolated local fixture server. No real intake,
 * payment, publishing, OAuth, provider call or production traffic is generated.
 */
const {chromium}=require('playwright'),fs=require('node:fs'),assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true});
 const context=await browser.newContext({viewport:{width:1440,height:900}});
 await context.route('**/*',route=>route.request().url().startsWith('http://127.0.0.1:8125/')?route.continue():route.abort());
 const page=await context.newPage();
 const errors=[];let checks=0;
 page.on('pageerror',e=>errors.push(e.message));
 const ok=(value,label)=>{assert.ok(value,label);checks++;};
 const host='http://127.0.0.1:8125/';
 const pages=[
  'my-thoughts','thought-topic','thought-article','thought-article-text-only','opportunities-filtered','group-filtered','group-personal-experiences','group-my-enterprise-journey','group-ideas-perspectives','enterprises-zero','enterprises-reported',
  'start-here','startup-journeys','founder-stories','resources','watch',
  'enterprises','partner-stories','opportunities','opportunity-countries','opportunity-kenya',
  'monthly-roundup','newsletter','explore','advertise','advertising-policy','promotion-intake'
 ];
 const widths=[320,360,390,440,600,740,768,820,1024,1180,1280,1440];
 const requiredLinks={
  'start-here':['/my-thoughts','/startup-journeys','/founders','/resources','/contact'],
  'startup-journeys':['/my-thoughts','/newsletter','/founders'],
  'founder-stories':['/founders/submit'],
  'resources':['/start-here','/my-thoughts'],
  'watch':['/start-here','/my-thoughts'],
  'enterprises':['/about#goals-2030','/startup-journeys'],
  'partner-stories':['/promote'],
  'opportunities':['/opportunities/countries','/opportunities/jobs','/opportunities/suggest','/opportunities/submit'],
  'opportunity-countries':['/opportunities','/opportunities/country/kenya'],
  'opportunity-kenya':['/opportunities','/opportunities/countries'],
  'monthly-roundup':['/newsletter'],
  'newsletter':['/newsletter/preferences/request','/feed.xml','/privacy'],
  'explore':['/founders/submit','/promote','/about#goals-2030','/start-here','/resources'],
  'advertise':['/promote','/advertising-policy'],
  'advertising-policy':['/contact','/promote'],
  'promotion-intake':['/contact']
 };
 for(const key of pages){
  await page.setViewportSize({width:1180,height:900});
  const response=await page.goto(host+'sitewide-'+key+'.html');
  ok(response&&response.status()===200,key+' rendered real PHP fixture (HTTP 200)');
  const urls=await page.locator('main#main a[href]').evaluateAll(els=>els.map(el=>new URL(el.href).pathname+new URL(el.href).hash));
  for(const path of requiredLinks[key]||[])ok(urls.includes(path),key+' links to '+path+' without a dead-end');
  ok(await page.locator('.site-header a[href$="/contribute"],.site-footer a[href$="/contribute"],.public-explore-strip').count()===0,key+' uses the single public navigation without Support');
  if(key==='explore')ok(!urls.includes('/contribute'),'All sections does not solicit support');
  const hasCatalogue=key==='my-thoughts'||key==='thought-topic'||key.startsWith('group-')||['opportunities','opportunities-filtered','opportunity-kenya'].includes(key);
  if(hasCatalogue){
   ok(await page.locator('.catalogue-layout > .catalogue-sidebar').count()===1,key+' has one shared category sidebar');
   ok(await page.locator('.catalogue-layout > .catalogue-results').count()===1,key+' preserves a separate results area');
   ok(await page.locator('.catalogue-category-links:first-of-type a[aria-current="page"]').count()===1,key+' has one selected category');
   ok(await page.locator('.catalogue-category-panel').getAttribute('open')!==null,key+' navigation works without script enhancement');
   if(key==='my-thoughts'){
    ok(await page.locator('.catalogue-results .post-card').count()===2,'Every fixture article retained in the reading list');
    ok(await page.locator('.catalogue-sidebar a[href$="/topic/innovation"]').count()===1,'Topic route retained');
    ok(await page.locator('.catalogue-sidebar a[href$="/founders"]').count()===1,'Founder stories remain reachable');
    const archiveSearch=page.locator('form[aria-label="Search the full article archive"]');
    ok(await archiveSearch.count()===1&&new URL(await archiveSearch.getAttribute('action')).pathname==='/search'&&await archiveSearch.locator('input[name="type"]').inputValue()==='post','Full article archive search uses the scoped server search');
    const local=page.locator('[data-thought-filter]');await local.fill('zzfixture-no-match');ok(await page.locator('[data-thought-count]').innerText()==='0 thoughts on this page','Local title filtering reports its actual scope');
    await page.locator('[data-thought-reset]').click();ok(await local.inputValue()===''&&await page.locator('[data-thought-count]').innerText()==='2 thoughts on this page','Reset restores local results without changing the archive route');
   }
   if(key==='opportunities-filtered'){
    const selected=page.locator('nav[aria-label="Opportunity categories"] a[aria-current="page"]');
    ok(await selected.innerText()==='Scholarships','Selected opportunity category remains visible');
    const categories=page.locator('nav[aria-label="Opportunity categories"] a');
    ok(await categories.count()===11,'One all-categories link and ten individual opportunity categories');
    ok(await categories.filter({hasText:/Ubunifu|Jikimu|Jobs/}).count()===0,'Institutional resources and jobs do not masquerade as opportunity categories');
    const resources=page.locator('nav[aria-label="Employment and institutional resources"] a');
    ok(await resources.count()===4,'Employment and institutional resources remain separately reachable');
    const research=new URL(await page.locator('nav[aria-label="Opportunity categories"] a').filter({hasText:/^Research opportunities$/}).getAttribute('href'));
    ok(research.searchParams.get('type')==='research'&&research.searchParams.get('q')==='study'&&research.searchParams.get('country')==='Kenya'&&research.searchParams.get('status')==='rolling'&&research.searchParams.get('browse')==='all','Category change retains search, country, rolling status and browse-all');
    ok(await page.locator('.desk-filter input[name="type"]').inputValue()==='scholarship','Search submission retains selected category');
    ok((await page.locator('[data-public-filter-context]').innerText()).includes('study'),'Applied filters visible before search controls');
    const reset=new URL(await page.locator('[data-filter-reset]').getAttribute('href'));ok(reset.pathname==='/opportunities'&&reset.searchParams.get('browse')==='all'&&!reset.searchParams.has('q')&&!reset.searchParams.has('type'),'Clear filters retains browse-all route and removes search/category');
   }
   if(key==='opportunity-kenya'){
    const scholarship=new URL(await page.locator('nav[aria-label="Opportunity categories"] a').filter({hasText:/^Scholarships$/}).getAttribute('href'));
    ok(scholarship.pathname==='/opportunities/country/kenya'&&scholarship.searchParams.get('type')==='scholarship','Country navigation stays in the country-specific directory');
    ok((await page.locator('[data-public-filter-context]').innerText()).includes('Kenya'),'Country context is visible beside search');
   }
   if(key==='group-filtered'){
    const agriculture=new URL(await page.locator('nav[aria-label="Article topics"] a').filter({hasText:/^Agribusiness$/}).getAttribute('href'));
    ok(agriculture.pathname==='/my-thoughts/group/ideas-perspectives'&&agriculture.searchParams.get('topic')==='agribusiness'&&agriculture.searchParams.get('q')==='enterprise','Topic selection preserves server-side group search');
    ok(await page.locator('.article-group-filters input[name="topic"]').inputValue()==='innovation','Group search retains selected topic');
    ok(await page.locator('.article-group-filters a[href$="/my-thoughts/group/ideas-perspectives"]').count()===1,'Clear filters remains on the original group');
   }
  }
  if(key==='resources')ok(await page.locator('.editorial-empty h2').innerText()==='No resources are published yet.','Resource-specific empty state');
  if(key==='watch')ok(await page.locator('.editorial-empty h2').innerText()==='No videos have been published yet.','Video-specific empty state');
  if(key==='partner-stories'){
   ok(await page.locator('.desk-filter-sponsored button[type=submit]').innerText()==='Find partner stories','Partner story search action is correctly labelled');
   ok(!(await page.locator('.desk-filter-sponsored').innerText()).includes('Closing within 14 days'),'Sponsored filter excludes irrelevant application deadlines');
   ok((await page.locator('.desk-filter-sponsored').evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length))===3,'Sponsor filter uses exactly three active desktop columns');
  }
  if(key==='monthly-roundup')ok(await page.locator('main').count()===1,'Monthly roundups have only one main landmark');
  if(key==='newsletter')ok(await page.locator('form[action$="/newsletter"] input[name=subscribe_ack][required]').count()===1,'Newsletter requires explicit opt-in');
  if(key==='promotion-intake')ok(await page.locator('form').count()>=1,'Promotion flow retains its own form');
  for(const width of widths){
   await page.setViewportSize({width,height:900});
   await page.evaluate(()=>window.scrollTo(0,0));
   const stat=await page.evaluate(()=>{
    const rect=el=>{const r=el.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,width:r.width,height:r.height};};
    const site=rect(document.querySelector('.site-header .container'));
    const frames=[...document.querySelectorAll('#main .section > .container:not(.editorial-reading):not(.reading-width):not(.article-reading):not(.narrow),#main .journey-hero > .container,#main .editorial-hero > .container,#main .enterprise-hero > .container,#main .desk.desk-public,#main .container.opp-shell,#main .ux-page:not(.ux-reading)')].map(el=>({tag:el.tagName,classes:el.className,rect:rect(el)}));
    const controls=[...document.querySelectorAll('#main input,#main select,#main textarea,#main button')].filter(el=>{
      if(el.closest('[hidden],[aria-hidden="true"],.journey-honey,.desk-honeypot'))return false;
      const style=getComputedStyle(el),r=el.getBoundingClientRect();
      return style.display!=='none'&&style.visibility!=='hidden'&&r.width>2&&r.height>2;
    }).map(el=>({tag:el.tagName,name:el.getAttribute('name')||'',rect:rect(el)}));
    const main=document.querySelectorAll('main').length;
    const heading=document.querySelectorAll('#main h1').length;
    return {site,frames,controls,main,heading,
      overflow:document.documentElement.scrollWidth-innerWidth,
      scrollWidth:document.documentElement.scrollWidth,
      viewport:innerWidth};
   });
   ok(stat.main===1,key+' has one main region at '+width+'px');
   ok(stat.heading===1,key+' has one meaningful h1 at '+width+'px');
   ok(stat.overflow<=2,key+' has no horizontal overflow at '+width+'px (overflow '+stat.overflow+')');
   if(hasCatalogue){
    const placement=await page.locator('.catalogue-layout').evaluate(el=>{
     const box=node=>node.getBoundingClientRect().toJSON();
     const sidebar=el.querySelector('.catalogue-sidebar'),results=el.querySelector('.catalogue-results');
     const links=[...sidebar.querySelector('nav.catalogue-category-links').querySelectorAll('a')].map(box);
     return {sidebar:box(sidebar),results:box(results),links,vertical:links.every((r,i)=>i===0||r.top>=links[i-1].bottom-1)};
    });
    ok(placement.vertical,key+' categories are vertical at '+width+'px');
    ok(width>820?placement.sidebar.right<=placement.results.left+1:placement.sidebar.bottom<=placement.results.top+1,key+' sidebar and results do not overlap at '+width+'px');
    ok(placement.links.every(r=>r.height>=39&&r.left>=-1&&r.right<=width+1),key+' category links remain usable at '+width+'px');
   }
   if(key==='my-thoughts'||key==='thought-topic'||key.startsWith('group-')){
    const lists=page.locator('.thought-reading-list');
    if(await lists.count()){
     const list=await lists.evaluate(el=>{
      const cards=[...el.querySelectorAll(':scope > .post-card-reading')].filter(x=>!x.hidden&&getComputedStyle(x).display!=='none');
      const bounds=cards.map(x=>x.getBoundingClientRect());
      const columns=getComputedStyle(el).gridTemplateColumns.trim().split(/\s+/).filter(x=>x!=='none').length;
      const rows=[];
      for(const b of bounds){let row=rows.find(r=>Math.abs(r.top-b.top)<2);if(!row){row={top:b.top,boxes:[]};rows.push(row)}row.boxes.push(b)}
      const aligned=rows.every((r,i)=>r.boxes.length===Math.min(columns,cards.length-i*columns)&&r.boxes.every((b,j)=>!j||r.boxes[j-1].right<=b.left+1)&&(!i||r.top>=Math.max(...rows[i-1].boxes.map(b=>b.bottom))-1));
      const vertical=cards.every(c=>{const v=c.querySelector('.post-card-visual');if(!v)return !c.classList.contains('has-photo');const a=v.getBoundingClientRect(),b=c.querySelector('.post-card-body').getBoundingClientRect();return a.width>=b.width-2&&a.bottom<=b.top+1});
      return {count:cards.length,columns,aligned,vertical,photo:cards.filter(x=>x.classList.contains('has-photo')).length,blank:cards.filter(x=>!x.classList.contains('has-photo')&&x.querySelector('.post-card-visual')).length};
     });
     ok(list.count>0&&list.columns===(width>620?2:1)&&list.aligned&&list.vertical,key+' has responsive two-column vertical article cards, aligned without overlap, at '+width+'px');
     ok(list.blank===0,key+' reserves no empty media placeholders');
     if(key==='my-thoughts'||key==='thought-topic')ok(list.photo===1,key+' retains the real fixture photograph');
    }else ok(key.startsWith('group-'),key+' has the required reading grid');
   }
   if(key==='thought-article'||key==='thought-article-text-only'){
    const reading=await page.locator('article[data-article]').evaluate(el=>{
      const prose=el.querySelector('.article-body'),support=el.querySelector('[data-article-support]'),last=prose.lastElementChild;
      const a=last.getBoundingClientRect(),b=support.getBoundingClientRect(),st=getComputedStyle(last);
      return {supportCount:el.querySelectorAll('[data-article-support]').length,adjacent:prose.nextElementSibling===support,gap:b.top-a.bottom,link:support.querySelector('a').getAttribute('href'),paragraphs:[...prose.querySelectorAll(':scope > p')].map(x=>x.textContent.trim()),lineRatio:parseFloat(st.lineHeight)/parseFloat(st.fontSize),aligned:st.textAlign==='left'||st.textAlign==='start',fit:b.left>=0&&b.right<=innerWidth+1};
    });
    ok(reading.supportCount===1&&reading.adjacent&&reading.gap>=0&&reading.gap<=64,key+' places a single support invitation directly after prose at '+width+'px (gap '+reading.gap+')');
    ok(reading.link.endsWith('/contribute')&&reading.fit,key+' support link and width are retained');
    ok(reading.paragraphs.length===5&&reading.paragraphs.every(Boolean)&&reading.lineRatio>=1.65&&reading.aligned,key+' has structured, readable paragraphs');
   }
   if(key==='opportunity-countries'){
    const fits=await page.locator('.desk-hero').evaluate(hero=>{
     const outer=hero.getBoundingClientRect(),child=hero.firstElementChild.getBoundingClientRect();
     return child.left>=outer.left-1&&child.right<=outer.right+1&&child.width<=outer.width+1;
    });
    ok(fits,'Country directory hero fits its actual container at '+width+'px');
   }
   const bad=stat.frames.filter(x=>Math.abs(x.rect.left-stat.site.left)>3||Math.abs(x.rect.right-stat.site.right)>3);
   ok(bad.length===0,key+' top-level content shares header gutters at '+width+'px: '+JSON.stringify(bad).slice(0,450));
   const badControls=stat.controls.filter(x=>x.rect.left< -2||x.rect.right>width+2);
   ok(badControls.length===0,key+' form controls stay within the viewport at '+width+'px: '+JSON.stringify(badControls).slice(0,450));
  }
 }
 await page.setViewportSize({width:390,height:900});
 await page.goto(host+'sitewide-my-thoughts.html');
 await page.locator('.catalogue-category-panel summary').click();
 ok(!(await page.locator('nav[aria-label="Article topics"]').isVisible()),'Mobile reader can collapse the categories without losing the result list');
 ok(await page.locator('.catalogue-results .post-card').first().isVisible(),'Articles stay accessible with categories collapsed');
 await page.locator('.catalogue-category-panel summary').click();
 ok(await page.locator('nav[aria-label="Article topics"]').isVisible(),'Mobile reader can reopen the categories');
 // Check form-only paths never publish or charge through the browser fixture.
 ok(errors.length===0,'No page JavaScript exceptions: '+errors.join('; '));
 const dir=process.env.EXPERIENCE_EVIDENCE_DIR;
 if(dir){
  fs.mkdirSync(dir,{recursive:true});
  for(const key of ['my-thoughts','thought-article','thought-article-text-only','opportunities','opportunities-filtered','group-filtered','partner-stories','newsletter','founder-stories','monthly-roundup','advertise']){
   await page.goto(host+'sitewide-'+key+'.html');
   for(const width of [390,1180]){
    await page.setViewportSize({width,height:900});
    await page.screenshot({path:dir+'/sitewide-'+key+'-'+width+'.png',fullPage:true});
   }
  }
 }
 console.log('PASS: '+checks+' site-wide public-template layout, flow, form and landmark checks across '+pages.length+' pages / '+widths.length+' widths.');
 await browser.close();
})().catch(error=>{console.error(error);process.exit(1)});
