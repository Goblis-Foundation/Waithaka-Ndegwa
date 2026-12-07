'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {createHash}=require('node:crypto');
(async()=>{
 const base='https://www.waithakandegwa.com';
 const manifest=JSON.parse(fs.readFileSync(path.join(__dirname,'../app/content/the-gold-that-is-nairobis-sewage.json'),'utf8'));
 // The original package remains immutable; the later approved editorial
 // photography catalogue controls the actual public header and preview.
 const catalogue=JSON.parse(fs.readFileSync(path.join(__dirname,'../app/content/editorial-photo-catalogue-20261205.json'),'utf8'));
 const provenance=JSON.parse(fs.readFileSync(path.join(__dirname,'../assets/images/editorial-photos/provenance.json'),'utf8'));
 const entry=catalogue.photos.find(p=>p.id==='wastewater-recovery'&&p.articles.includes(manifest.slug));
 assert.ok(entry,'Reviewed documentary photograph is explicitly assigned to this article');
 const proof=provenance.photos.find(p=>p.id===entry.id);
 assert.equal(proof.source,entry.source);assert.equal(proof.source_sha1,entry.sha1);
 assert.equal(proof.license,entry.license);assert.equal(proof.credit,entry.credit);
 const variants=proof.files.map(f=>({...f,path:'/assets/images/editorial-photos/'+f.name,mime:'image/jpeg',width:f.name.endsWith('-small.jpg')?640:1200,height:f.name.endsWith('-small.jpg')?336:630}));
 assert.equal(variants.length,2);const primary=variants.find(f=>f.width===1200);assert.ok(primary);
 const target=base+'/my-thoughts/'+manifest.slug;
 const out=process.env.ARTICLE_EVIDENCE_DIR||'/tmp/nairobi-sewage-evidence';fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true});
 const context=await browser.newContext({viewport:{width:1440,height:1000},reducedMotion:'reduce',serviceWorkers:'block'});
 await context.route('**/*',r=>{const q=r.request();return new URL(q.url()).origin===base&&['GET','HEAD'].includes(q.method())?r.continue():r.abort();});
 const page=await context.newPage();const errors=[];const results=[];page.on('pageerror',e=>errors.push(e.message));
 try{
  assert.equal(manifest.media_mode,'header-only');assert.equal(manifest.assets.length,1);
  await page.goto(target,{waitUntil:'domcontentloaded',timeout:45000});
  for(const asset of variants){const response=await context.request.get(base+asset.path);assert.equal(response.status(),200,asset.path);assert.ok((response.headers()['content-type']||'').includes(asset.mime),'Correct image MIME type');const bytes=await response.body();assert.equal(bytes.length,asset.bytes);assert.equal(createHash('sha256').update(bytes).digest('hex'),asset.sha256,'Exact reviewed photograph bytes');const actual=await page.evaluate(async src=>{const i=new Image();i.src=src;await i.decode();return [i.naturalWidth,i.naturalHeight];},base+asset.path);assert.deepEqual(actual,[asset.width,asset.height]);}
  for(const width of [360,390,768,1024,1440]){
   await page.setViewportSize({width,height:1000});
   const response=await page.goto(target,{waitUntil:'networkidle',timeout:45000});assert.equal(response.status(),200);
   const consent=page.locator('.cookie.show [data-consent="necessary"]');if(await consent.count())await consent.click();
   assert.equal(await page.locator('main h1').count(),1);assert.equal((await page.locator('main h1').innerText()).trim(),manifest.title);
   assert.equal(await page.locator('.article-sewage').count(),1);
   const body=await page.locator('.article-body').innerText();
   for(const text of ['Apeldoorn','Ruai','Ukambani','magnesium ammonium phosphate','not automatically drinking water'])assert.ok(body.includes(text),text);
   assert.ok(!body.includes('Research cut-off:')&&!body.includes('nuclear power'));
   assert.equal(await page.locator('.article-body figure,.article-body img').count(),0,'Body photos omitted as authorised');
   assert.ok(await page.locator('.article-body a[href^="https://"]').count()>=16);
   assert.equal(await page.locator('.article-featured img').count(),1,'Exactly one approved header');
   const image=page.locator('.article-featured img');await image.scrollIntoViewIfNeeded();await image.evaluate(i=>i.decode());
   const photo=await image.evaluate(i=>{const r=i.getBoundingClientRect();return {src:new URL(i.currentSrc).pathname,nw:i.naturalWidth,nh:i.naturalHeight,w:r.width,h:r.height,fit:getComputedStyle(i).objectFit,alt:i.alt};});
   const expected=variants.find(v=>v.path===photo.src);assert.ok(expected,'Only the exact reviewed responsive photograph may be used');assert.ok(Math.abs(photo.nw/photo.nh-expected.width/expected.height)<0.02,'Intrinsic image ratio');assert.equal(photo.fit,'contain');
   assert.ok(photo.w>0&&photo.h>0&&Math.abs(photo.w/photo.h-photo.nw/photo.nh)<0.02,'Complete uncropped header');assert.ok(photo.alt.length>25);
   const caption=page.locator('.article-featured figcaption');const credit=await caption.innerText();
   assert.ok(credit.includes(entry.caption),'Accurate documentary context retained');
   assert.equal(await page.locator('main .editorial-photo-credit').count(),0,'No inline photo credit blocks');
   assert.equal(await image.getAttribute('data-editorial-photo-id'),entry.id,'Exact photograph source identity retained');
   const creditLink=page.locator('footer.site-footer a[data-editorial-photo-sources]');
   assert.equal(await creditLink.count(),1,'One consolidated source index in the footer');
   assert.equal(await creditLink.getAttribute('href'),base+'/photo-credits');
   const creditUrl=base+'/photo-credits#photo-'+entry.id;
   assert.equal(await caption.locator('a[href="'+entry.source+'"],a[href="'+entry.license_url+'"]').count(),0,'No external credit links in the article header');
   const credits=await context.newPage();
   try{
    const creditResponse=await credits.goto(creditUrl,{waitUntil:'domcontentloaded',timeout:45000});
    assert.equal(creditResponse.status(),200);
    const attribution=credits.locator('#photo-'+entry.id);
    assert.equal(await attribution.count(),1,'Exact local credit destination exists');
    const text=await attribution.innerText();
    assert.ok(text.includes(entry.credit)&&text.includes(entry.license)&&text.includes(entry.caption),'Full original attribution, reuse rights and context retained');
    assert.equal(await attribution.locator('a[href="'+entry.source+'"]').count(),1);
    assert.equal(await attribution.locator('a[href="'+entry.license_url+'"]').count(),1);
   }finally{await credits.close();}
   assert.equal(photo.alt,entry.alt);
   assert.equal(await page.locator('.article-featured').getAttribute('data-banner-policy'),'reviewed-photograph');
   const anchors=await page.locator('.editorial-toc a').evaluateAll(nodes=>nodes.map(a=>({id:a.hash.slice(1),valid:!!document.getElementById(a.hash.slice(1))})));
   assert.equal(anchors.length,12);assert.ok(anchors.every(a=>a.valid));
   await page.locator('.editorial-toc a').last().click();assert.equal(new URL(page.url()).hash,'#'+anchors.at(-1).id);
   assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'),target);
   assert.equal(await page.locator('meta[property="og:image"]').getAttribute('content'),base+primary.path);
   assert.equal(await page.locator('meta[name="twitter:image"]').getAttribute('content'),base+primary.path);
   const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth);assert.ok(overflow<=2,'No horizontal overflow');
   if([390,1440].includes(width)){
    await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:path.join(out,'article-opening-'+width+'.png')});
    await page.locator('.article-featured').screenshot({path:path.join(out,'header-'+width+'.png')});
    await page.screenshot({path:path.join(out,'article-full-'+width+'.png'),fullPage:true});
   }
   results.push({width,status:response.status(),overflow,chapters:anchors.length,photo,bodyPhotos:0});
  }
  await page.goto(base+'/my-thoughts',{waitUntil:'networkidle'});assert.ok(await page.locator('a[href$="/my-thoughts/'+manifest.slug+'"]').count()>0,'Archive entry');
  await page.goto(base+'/',{waitUntil:'networkidle'});assert.equal(await page.locator('a[href$="/my-thoughts/'+manifest.slug+'"]').count(),0);assert.equal(await page.locator('.inaugural-section,.featured-thought,.post-card,.article-group-discovery').count(),0);
  assert.deepEqual(errors,[]);
  fs.writeFileSync(path.join(out,'acceptance.json'),JSON.stringify({passed:true,live:true,url:target,checkedAt:new Date().toISOString(),mediaMode:manifest.media_mode,assets:variants,originalPackageAssets:manifest.assets,results},null,2));
  console.log('PASS: live sewage article with exact reviewed photograph header only; responsive uncropped display; source links; archive and article-free homepage.');
 }catch(error){fs.writeFileSync(path.join(out,'failure.json'),JSON.stringify({error:String(error),errors,results},null,2));await page.screenshot({path:path.join(out,'failure.png'),fullPage:true}).catch(()=>{});throw error;}
 finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1)});
