'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {createHash}=require('node:crypto');
(async()=>{
 const base='https://www.waithakandegwa.com';
 const slug='electric-vehicles-biofuels-africa';
 const target=base+'/my-thoughts/'+slug;
 const retiredImagePath='/assets/images/articles/ev-biofuels-approved-20261104.jpg';
 const root=path.resolve(__dirname,'..');
 // Resolve the same explicit reviewed asset assignment as the immutable catalogue audit.
 const assignmentText=require('node:child_process').execFileSync('python3',['-B','-c','import sys,json; from pathlib import Path; sys.path.insert(0,"deploy/aws"); from audit_live_editorial_catalogue import photo_assignments; print(json.dumps(photo_assignments(Path.cwd()).get("/my-thoughts/electric-vehicles-biofuels-africa")))'],{cwd:root,encoding:'utf8'});
 const assignment=JSON.parse(assignmentText);
 const out=process.env.ARTICLE_EVIDENCE_DIR||'/tmp/ev-biofuels-evidence';fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true});
 const context=await browser.newContext({viewport:{width:1440,height:1000},reducedMotion:'reduce',serviceWorkers:'block'});
 await context.route('**/*',route=>{const req=route.request();const u=new URL(req.url());return u.origin===base&&['GET','HEAD'].includes(req.method())?route.continue():route.abort();});
 const page=await context.newPage();const errors=[];const results=[];
 page.on('pageerror',e=>errors.push(e.message));
 try{
  if(assignment){
   const photo=await context.request.get(assignment.url);
   assert.equal(photo.status(),200,'Reviewed photographic asset available');
   assert.equal(createHash('sha256').update(await photo.body()).digest('hex'),assignment.sha256,'Exact reviewed photo bytes retained');
  }
  for(const width of [360,390,768,1024,1440]){
   await page.setViewportSize({width,height:1000});
   const response=await page.goto(target,{waitUntil:'networkidle',timeout:45000});
   assert.equal(response.status(),200,'Published article returns HTTP 200');
   const consent=page.locator('.cookie.show [data-consent="necessary"]');if(await consent.count())await consent.click();
   assert.equal(await page.locator('main h1').count(),1,'Exactly one title');
   assert.ok((await page.locator('main h1').textContent()).includes('Dangote'),'Original title is present');
   const body=await page.locator('.article-body').innerText();
   for(const text of ['4 November 2026','30 September 2026','3 November 2026','Turkana','US$99','Crostar Energy LTD','traceable renewable-oils'])assert.ok(body.includes(text),'Published content retains '+text);
   for(const text of ['Research cut-off:','Sources are linked beside the relevant claims.','This article updates an earlier 2023 draft.','January 2027','Jan 2027','Q4 2026','late-2026','CEOS'])assert.ok(!body.includes(text),'Excluded content stays off article: '+text);
   const hero=page.locator('.article-featured img');
   const og=await page.locator('meta[property="og:image"]').getAttribute('content');
   const twitter=await page.locator('meta[name="twitter:image"]').getAttribute('content');
   assert.equal(og,twitter,'Sharing metadata is consistent');
   assert.ok(!og.includes(retiredImagePath),'Retired illustration cannot appear in social sharing');
   let image=null;
   if(assignment){
    assert.equal(await hero.count(),1,'One reviewed photographic header');
    assert.equal(await page.locator('article[data-photo-review-required]').count(),0,'No unresolved marker after reviewed photo assignment');
    await hero.scrollIntoViewIfNeeded();await hero.evaluate(img=>img.decode());
    image=await hero.evaluate(img=>{const r=img.getBoundingClientRect();return {src:img.currentSrc,width:r.width,height:r.height,naturalWidth:img.naturalWidth,naturalHeight:img.naturalHeight,fit:getComputedStyle(img).objectFit,alt:img.alt};});
    assert.ok(image.src===assignment.url||image.src===assignment.url.replace(/\.jpg$/,'-small.jpg'),'Header uses an immutable reviewed responsive asset');
    assert.equal(await hero.getAttribute('data-editorial-photo'),'','Reviewed photographic marker retained');
    assert.equal(image.fit,'contain');
    assert.ok(Math.abs(image.width/image.height-1200/630)<0.02,'Photo not stretched or cropped');
    assert.ok(image.alt.trim().length>0,'Meaningful image description');
    assert.equal(og,assignment.url,'Reviewed photograph used for sharing');
    assert.equal(await page.locator('.article-featured figcaption .editorial-photo-credit').count(),0,'No inline photo credits');
    assert.ok(await page.locator('.article-featured img[data-editorial-photo-id]').count(),'Exact source identity retained');
    assert.equal(await page.locator('footer.site-footer a[data-editorial-photo-sources]').count(),1,'Single centralized image sources link');
   }else{
    assert.equal(await hero.count(),0,'No generated image or unrelated placeholder');
    assert.equal(await page.locator('article[data-photo-review-required]').count(),1,'Outstanding photograph remains explicitly recorded');
    assert.ok(new URL(og).origin===base&&/^\/assets\/images\/(?:social-default\.png|brand-lockup\.webp)$/.test(new URL(og).pathname),'Only approved sharing identity used while photo awaits review');
   }
   assert.ok(await page.locator('.article-body a[href^="https://"]').count()>=20,'Research evidence retained');
   const links=await page.locator('.editorial-toc a').evaluateAll(nodes=>nodes.map(a=>({hash:a.hash,valid:!!document.getElementById(a.hash.slice(1))})));
   assert.equal(links.length,12);assert.ok(links.every(x=>x.valid),'Chapter links resolve');
   assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'),target,'Canonical preserved');
   assert.ok(await page.locator('.article-footer a[href$="/newsletter"]').count()>0);
   const support=page.locator('article[data-article] [data-article-support]');
   assert.equal(await support.count(),1,'Exactly one voluntary support invitation');
   assert.equal(await support.getByRole('link',{name:'Support My Thoughts →'}).getAttribute('href'),base+'/contribute','Support destination retained');
   assert.ok(await support.evaluate(node=>node.previousElementSibling?.classList.contains('article-body')===true),'Support immediately follows article prose');
   assert.equal(await page.locator('.article-footer a[href$="/contribute"]').count(),0,'No duplicate footer contribution link');
   const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth);assert.ok(overflow<=2,'No horizontal overflow at '+width);
   const schema=await page.locator('script[type="application/ld+json"]').allTextContents();
   assert.ok(schema.some(s=>JSON.stringify(JSON.parse(s)).includes('BlogPosting')),'Article structured data retained');
   if([390,1440].includes(width)){
    if(assignment)await page.locator('.article-featured').screenshot({path:path.join(out,'reviewed-header-'+width+'.png')});
    await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:path.join(out,'article-'+width+'.png'),fullPage:true});
   }
   results.push({width,status:response.status(),overflow,chapters:links.length,image,photoReviewRequired:!assignment,researchNoteAbsent:true});
  }
  await page.goto(base+'/my-thoughts',{waitUntil:'networkidle'});
  assert.ok(await page.locator('a[href$="/my-thoughts/'+slug+'"]').count()>0,'Original article remains in My Thoughts');
  await page.goto(base+'/',{waitUntil:'networkidle'});
  assert.equal(await page.locator('.inaugural-section,.featured-thought,.post-card,.article-group-discovery').count(),0,'No homepage article sections');
  assert.equal(await page.locator('a[href$="/my-thoughts/'+slug+'"]').count(),0,'No homepage article promotion');
  assert.deepEqual(errors,[],'No page JavaScript errors');
  fs.writeFileSync(path.join(out,'acceptance.json'),JSON.stringify({passed:true,live:true,url:target,assetSha256:assignment?.sha256??null,photoReviewRequired:!assignment,checkedAt:new Date().toISOString(),results},null,2));
  console.log('PASS: photographic-only article presentation, sharing metadata and retained article/homepage boundaries. '+(assignment?'Exact reviewed photograph verified.':'PHOTO REVIEW REQUIRED: no new reviewed photograph is assigned; coverage is not complete.'));
 }catch(error){fs.writeFileSync(path.join(out,'failure.json'),JSON.stringify({error:String(error),results,errors},null,2));await page.screenshot({path:path.join(out,'failure.png'),fullPage:true}).catch(()=>{});throw error;}
 finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1)});
