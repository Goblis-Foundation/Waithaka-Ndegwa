'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium,firefox,webkit} = require('playwright');
const axe = require('axe-core').source;
const root = path.resolve(__dirname,'..');
const engine = process.env.SENTINEL_BROWSER || 'chromium';
const engines = {chromium,firefox,webkit};
assert.ok(Object.hasOwn(engines,engine),'Valid isolated browser engine');
const styles = ['site','experience','impact','journeys','editorial','reader','discovery','article-groups','inaugural-essay','personal-refresh','brand-refresh','unified-experience','layout-refinement','contact-experience','publishing-desk','editorial-banners','opportunity-quality','communication','support-receipts'];
function luminance(rgb){
  const channels = rgb.match(/[\d.]+/g).slice(0,3).map(Number);
  assert.equal(channels.length,3,'RGB color available');
  return channels.map(c=>c/255).map(c=>c<=.04045?c/12.92:((c+.055)/1.055)**2.4).reduce((s,c,i)=>s+c*[.2126,.7152,.0722][i],0);
}
function contrast(fg,bg){const a=luminance(fg),b=luminance(bg);return (Math.max(a,b)+.05)/(Math.min(a,b)+.05);}
(async()=>{
 const browser=await engines[engine].launch({headless:true});
 try{
  for(const width of [390,1366]){
   const context=await browser.newContext({viewport:{width,height:900},reducedMotion:'reduce',serviceWorkers:'block'});
   try{
    await context.route('**/*',route=>route.abort());
    const page=await context.newPage();
    // Build the exact stylesheet order before the first paint; optional
    // extensions match the production layout's is_file guard.
    const optional=new Set(['editorial','reader','discovery','article-groups','inaugural-essay']);
    const css=styles.map(name=>{
      const file=path.join(root,'assets/css',name+'.css');
      return optional.has(name)&&!fs.existsSync(file)?'':fs.readFileSync(file,'utf8');
    }).join('\n');
    const html='<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Editorial contrast fixture</title></head><body><main id="main"><h1>My Thoughts</h1><section style="background:white"><span class="eyebrow" id="ordinary">Start with a lens</span><button id="keyboard-start" type="button">Start keyboard test</button></section><section class="section thought-workflow"><div class="container"><div class="section-heading narrow-heading"><div><span class="eyebrow">From experience to a published view</span><h2>The point is to understand better.</h2></div><p>A thought can begin anywhere.</p></div><ol class="thought-path"><li><span>01</span><div><strong>Experience</strong><h3>Notice the question.</h3><p>Begin with observation.</p></div></li><li><span>02</span><div><strong>Context</strong><h3>Follow the system.</h3><p>Understand the context.</p></div></li><li><span>03</span><div><strong>Evidence</strong><h3>Test the answer.</h3><p>Compare evidence.</p></div></li><li><span>04</span><div><strong>View</strong><h3>Publish clearly.</h3><p>Remain revisable.</p></div></li></ol></div></section><article class="article"><footer class="article-reading article-footer"><div class="author-card"><div class="author-monogram" aria-hidden="true">WN</div><div><span class="eyebrow">About the writer</span><h3>Waithaka Ndegwa</h3><p>Personal experience and views.</p><div><a id="author-link" href="/about">About me</a><button id="author-focus" type="button">More about the writer</button></div></div></div></footer></article><section class="impact-section"><div class="container"><nav class="goal-tabs" aria-label="Goal pathways"><a id="goal-incubation-tab" href="#incubation" aria-selected="true"><span class="goal-tab-copy"><strong>Incubation</strong><small>2,030 enterprises</small></span></a><a id="goal-market-tab" href="#markets" aria-selected="false"><span class="goal-tab-copy"><strong>Market access</strong><small>30,000 enterprises</small></span></a></nav></div></section><section class="contact-experience"><aside class="contact-booking-card"><h2 id="contact-booking-heading">Find a time to talk.</h2></aside></section><section class="desk desk-public opportunity-compact-directory"><nav class="desk-tabs" aria-label="Discover"><a href="/opportunities" aria-current="page">Opportunities</a><a href="/partner-stories">Partner stories</a><a href="/promote">Promote your business</a></nav><div class="catalogue-layout opportunity-catalogue-layout"><aside class="catalogue-sidebar"><nav class="catalogue-category-links"><a href="/opportunities">All categories</a></nav></aside><div class="catalogue-results"><form class="desk-filter desk-filter-opportunities"><label><span>Search</span><input aria-label="Search" placeholder="Search by title or provider"></label><label><span>Status</span><select aria-label="Status"><option>Current, upcoming and recently closed</option></select></label><button class="desk-button primary" type="button">Find opportunities</button></form><div class="opportunity-selected-heading"><h2>Current opportunities</h2><p>12 of 63 listings · <a href="/opportunities?browse=all">Browse all</a></p></div><div class="desk-list opportunity-directory-list"><article class="desk-card desk-feature-card opportunity-compact-card has-thumbnail"><div class="opportunity-card-thumb"><img class="editorial-card-art" width="1200" height="630" alt="Reviewed contextual opportunity photograph"></div><div class="opportunity-card-copy"><h2>Comparative international research opportunity</h2><p>Source-confirmed eligibility</p></div></article></div></div></div></section></main></body></html>';
    await page.setContent(html.replace('</head>','<style>'+css+'</style></head>'),{waitUntil:'load'});
    await page.evaluate(()=>document.fonts.ready);
    await page.waitForFunction(()=>getComputedStyle(document.documentElement).getPropertyValue('--ux-green').trim()==='#2f6f3e');
    const result=await page.evaluate(()=>{
      return [...document.querySelectorAll('.thought-workflow .eyebrow,.thought-path strong,.author-card .eyebrow')].map(el=>{
        const panel=el.closest('.thought-workflow,.author-card');
        return {text:el.textContent,color:getComputedStyle(el).color,background:getComputedStyle(panel).backgroundColor};
      });
    });
    assert.equal(result.length,6,'All six affected editorial labels are represented');
    for(const label of result)assert.ok(contrast(label.color,label.background)>=4.5,label.text+' normal text contrast '+contrast(label.color,label.background));
    assert.equal(await page.locator('#ordinary').evaluate(el=>getComputedStyle(el).color),'rgb(47, 111, 62)','Ordinary eyebrow brand color unchanged');
    const authorHeading=await page.locator('.article-footer .author-card h3').evaluate(el=>({color:getComputedStyle(el).color,background:getComputedStyle(el.closest('.author-card')).backgroundColor}));
    assert.equal(authorHeading.color,'rgb(255, 255, 255)','Author heading uses explicit white on the dark surface');
    assert.ok(contrast(authorHeading.color,authorHeading.background)>=4.5,'Author heading contrast at both viewports '+JSON.stringify(authorHeading));
    const booking=await page.locator('#contact-booking-heading').evaluate(el=>({color:getComputedStyle(el).color,background:getComputedStyle(el.closest('.contact-booking-card')).backgroundColor}));
    assert.ok(contrast(booking.color,booking.background)>=4.5,'Contact booking heading contrast '+JSON.stringify(booking));
    for(const id of ['goal-incubation-tab','goal-market-tab']){
      const tab=await page.locator('#'+id).evaluate(el=>({color:getComputedStyle(el.querySelector('strong')).color,background:getComputedStyle(el).backgroundColor}));
      assert.ok(contrast(tab.color,tab.background)>=4.5,'Goal pathway label contrast '+id+' '+JSON.stringify(tab));
    }
    const fit=await page.locator('.opportunity-compact-directory').evaluate(el=>{
      const b=el.getBoundingClientRect();
      const selectors='.desk-tabs,.desk-tabs a,.catalogue-layout,.catalogue-results,.desk-filter,.desk-filter label,.desk-filter input,.desk-filter select,.desk-button,.opportunity-selected-heading,.opportunity-compact-card';
      return [...el.querySelectorAll(selectors)].map(x=>({tag:x.tagName,rect:x.getBoundingClientRect().toJSON()})).filter(x=>x.rect.left<b.left-2||x.rect.right>b.right+2);
    });
    assert.deepEqual(fit,[],'All opportunity directory controls fit their actual parent without hiding overflow');
    const thumbnail=await page.locator('.opportunity-card-thumb').boundingBox();
    const thumbnailImage=await page.locator('.opportunity-card-thumb .editorial-card-art').boundingBox();
    assert.ok(thumbnail&&thumbnailImage&&thumbnailImage.width<=thumbnail.width+1&&thumbnailImage.x+thumbnailImage.width<=thumbnail.x+thumbnail.width+1,'Editorial card image stays inside its responsive thumbnail '+JSON.stringify({thumbnail,thumbnailImage}));
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2),'Opportunity thumbnail does not create horizontal page overflow');
    // Start from a real focusable control. Some WebKit configurations skip
    // links during ordinary Tab navigation; a button remains keyboard reachable.
    await page.locator('#keyboard-start').focus();
    for(let attempt=0;attempt<3;attempt++){
      await page.keyboard.press('Tab');
      if(await page.locator('#author-focus').evaluate(el=>document.activeElement===el))break;
    }
    await page.waitForFunction(id=>{
      const el=document.getElementById(id),css=getComputedStyle(el);
      return document.activeElement===el&&el.matches(':focus-visible')&&parseFloat(css.outlineWidth)>=2;
    },'author-focus',{timeout:3000});
    const focus=await page.locator('#author-focus').evaluate(el=>({active:document.activeElement===el,focused:el.matches(':focus-visible'),style:getComputedStyle(el).outlineStyle,width:parseFloat(getComputedStyle(el).outlineWidth),color:getComputedStyle(el).outlineColor,background:getComputedStyle(el.closest('.author-card')).backgroundColor}));
    assert.ok(focus.active&&focus.focused&&focus.style!=='none'&&focus.width>=2&&contrast(focus.color,focus.background)>=3,'Keyboard focus is visible against dark panel: '+JSON.stringify(focus));
    // The actual link must also receive the scoped visible outline when focused.
    await page.locator('#author-link').focus();
    await page.waitForFunction(id=>{
      const el=document.getElementById(id),css=getComputedStyle(el);
      return document.activeElement===el&&el.matches(':focus-visible')&&parseFloat(css.outlineWidth)>=2;
    },'author-link',{timeout:3000});
    const link=await page.locator('#author-link').evaluate(el=>({active:document.activeElement===el,focused:el.matches(':focus-visible'),style:getComputedStyle(el).outlineStyle,width:parseFloat(getComputedStyle(el).outlineWidth),color:getComputedStyle(el).outlineColor,background:getComputedStyle(el.closest('.author-card')).backgroundColor}));
    assert.ok(link.active&&link.focused&&link.style!=='none'&&link.width>=2&&contrast(link.color,link.background)>=3,'Author link keyboard-mode focus contrast: '+JSON.stringify(link));
    await page.addScriptTag({content:axe});
    const audit=await page.evaluate(async()=>window.axe.run(document,{runOnly:{type:'rule',values:['color-contrast']}}));
    assert.deepEqual(audit.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)})),[],'No color-contrast rule violation in the isolated editorial fixture');
    console.log('PASS '+engine+' '+width+'px: six editorial labels, contact booking heading, unchanged light-surface color, keyboard focus and axe contrast');
    // The actual footer uses a 720x160 lazy picture. Its intrinsic width must
    // never enlarge the grid track, anchor or picture before or after decoding.
    const footer='<main id="main" style="min-height:1200px"><h1>Employment opportunities</h1></main><footer class="site-footer"><div class="container footer-main"><div class="footer-about"><a class="footer-brand brand-approved" href="/"><picture><img id="footer-wordmark" src="/assets/images/brand-lockup.png" alt="Waithaka Ndegwa" width="720" height="160" loading="lazy"></picture></a><p>My experience and views.</p></div><div class="footer-nav"><span>Explore</span><a href="/opportunities">Opportunities</a></div><div class="footer-nav"><span>Connect</span><a href="/contact">Contact</a></div></div></footer>';
    await page.setContent('<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Footer intrinsic sizing</title><style>'+css+'</style></head><body>'+footer+'</body></html>',{waitUntil:'load'});
    async function footerFit(phase){
      const fit=await page.locator('.footer-brand.brand-approved').evaluate(el=>{
        const box=x=>({left:x.getBoundingClientRect().left,right:x.getBoundingClientRect().right,width:x.getBoundingClientRect().width,height:x.getBoundingClientRect().height});
        return {viewport:innerWidth,scroll:document.documentElement.scrollWidth,parent:box(el.closest('.footer-about')),anchor:box(el),picture:box(el.querySelector('picture')),image:box(el.querySelector('img'))};
      });
      assert.ok(fit.scroll<=fit.viewport+2&&fit.anchor.width>0&&fit.anchor.width<=(width<=600?255:285)+1&&fit.anchor.left>=fit.parent.left-1&&fit.anchor.right<=fit.parent.right+1&&fit.picture.width<=fit.anchor.width+1&&fit.image.width<=fit.picture.width+1&&fit.image.right<=fit.anchor.right+1,'Footer wordmark fits without clipping: '+phase+' '+JSON.stringify(fit));
      return fit;
    }
    await footerFit('lazy or unavailable image');
    // The real PNG is generated during deployment and is not tracked in source.
    // Decode an isolated dimension-matched SVG; actual branding is verified by
    // brand-assets tests and the exact deployed browser audit.
    const asset=Buffer.from('<svg xmlns="http://www.w3.org/2000/svg" width="720" height="160" viewBox="0 0 720 160"><rect width="720" height="160" fill="#073b6a"/></svg>').toString('base64');
    await page.locator('#footer-wordmark').evaluate(async (el,data)=>{el.loading='eager';el.src='data:image/svg+xml;base64,'+data;await el.decode();},asset);
    const decoded=await footerFit('decoded dimension-matched image');
    assert.ok(Math.abs(decoded.image.width/decoded.image.height-720/160)<.06,'Decoded dimension-matched image proportions preserved');
    console.log('PASS '+engine+' '+width+'px: footer lazy and decoded dimension-matched image stay within their real grid cell');
    // Separate realistic public booking and giving form structure, no network or submission.
    const forms='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Booking and contribution fit</title></head><body><main id="main"><div class="booking-shell"><nav class="booking-week" aria-label="Choose an upcoming date"><a id="current-date" href="#date" aria-current="date">Mon<strong>7 Dec</strong></a><a id="other-date" href="#date">Tue<strong>8 Dec</strong></a></nav></div><section class="section surface support-main"><div class="container support-layout"><div class="support-context"><h2>Simple, secure and deliberately low-pressure.</h2><div class="support-method-summary"><div><span class="bank-rail-logos">ACH · SEPA · Faster Payments</span><span><strong>Wise bank transfer</strong><small>EUR · SEPA / USD · ACH / GBP · UK</small></span></div></div></div><div class="support-form-card"><form data-contribution-form><section class="support-identity"><fieldset class="support-type-options"><legend>Supporter type</legend><label><input type="radio" name="supporter_type" value="anonymous" checked><span>Anonymous</span></label><label><input type="radio" name="supporter_type" value="organisation"><span>Company / Institution</span></label></fieldset><fieldset class="support-public-choice"><legend>Optional public thank-you</legend><label class="support-field">Display as<select name="public_support_name" aria-describedby="public-support-name-help"><option value="anonymous">Anonymous</option><option value="first" selected>My first name</option></select></label><p id="public-support-name-help">Only individual supporters may display their first name. Company/institution and anonymous support always display as Anonymous. Leave the box unchecked to stay private.</p></fieldset></section><div class="field"><label>Payment method</label><div class="payment-tabs"><label><input type="radio" name="method" value="card" checked><span><strong>Card</strong><small>Pesapal</small></span></label><label><input type="radio" name="method" value="wise"><span><strong>Bank transfer</strong><small>Wise · USD / EUR / GBP</small></span></label></div></div><div class="field"><label>Amount</label><div class="amount-grid"><label><input type="radio" name="amount" value="10" checked><span>10</span></label><label><input type="radio" name="amount" value="other"><span>Other</span></label></div></div><div class="currency-picker"><div><label>Currency<select><option>USD · US Dollar</option></select></label></div><p>Choose the currency to request.</p></div><div class="payment-detail"><div class="payment-detail-head card-detail"><div><strong>Card payment</strong><small>Securely processed by Pesapal</small></div><span class="card-logos">Visa Mastercard American Express</span></div><div class="payment-contact-row"><select aria-label="Contact type"><option>Email</option></select><input aria-label="Transaction contact" placeholder="you@example.com"></div></div><button type="button">Continue securely</button></form></div></div></section></main></body></html>';
    await page.setContent(forms.replace('</head>','<style>'+css+'</style></head>'),{waitUntil:'load'});
    for(const id of ['current-date','other-date']){
      const tab=await page.locator('#'+id).evaluate(el=>({color:getComputedStyle(el.querySelector('strong')).color,background:getComputedStyle(el).backgroundColor}));
      const bg=id==='other-date'?'rgb(255,255,255)':tab.background;
      assert.ok(contrast(tab.color,bg)>=4.5,'Booking date label contrast '+id+' '+JSON.stringify(tab));
    }
    const supportFit=await page.locator('.support-main').evaluate(el=>{
      const bounds=el.querySelector('.support-layout').getBoundingClientRect();
      const controls=[...el.querySelectorAll('form,fieldset,select,input,button,.payment-tabs,.amount-grid,.payment-detail,.support-form-card')].filter(x=>x.getClientRects().length);
      return {width:Math.max(document.documentElement.scrollWidth,document.body.scrollWidth),
        outside:controls.filter(x=>{const r=x.getBoundingClientRect();return r.left<bounds.left-2||r.right>bounds.right+2;}).map(x=>x.tagName+'.'+x.className),
        radios:[...el.querySelectorAll('.payment-tabs input,.amount-grid input')].every(x=>{const r=x.getBoundingClientRect(),label=x.closest('label').getBoundingClientRect();return r.width<=2&&r.height<=2&&r.left>=label.left-1&&r.right<=label.right+1;})};
    });
    assert.ok(supportFit.width<=width+2&&supportFit.outside.length===0&&supportFit.radios,'Contribution controls fit without masking overflow: '+JSON.stringify(supportFit));
    console.log('PASS '+engine+' '+width+'px: selected booking date contrast and contained contribution radio/fieldset controls');
    // Retain the complete public header on the contribution journey, including
    // the intrinsic logo dimensions and all compact-navigation alternatives.
    if(width===390){
      const header='<header class="site-header" data-site-header><div class="container header-inner"><a class="brand brand-approved" href="/" aria-label="Waithaka Ndegwa home"><picture><img width="720" height="160" alt="Waithaka Ndegwa"></picture></a><nav id="site-main-nav" class="main-nav" data-main-nav aria-label="Main navigation"><a href="/">Home</a><a class="nav-mobile-search" href="/search">Search</a><a href="/opportunities">Opportunities</a><a class="nav-mobile-book" href="/book">Book time</a><a class="nav-mobile-support" href="/contribute">Support the writing</a></nav><div class="header-actions"><a class="icon-button" href="/search" aria-label="Search My Thoughts">Search</a><a class="header-support-link" href="/contribute">Support</a><a class="support-button header-book-button" href="/book">Book time</a><button type="button" class="menu-button" data-menu aria-controls="site-main-nav" aria-expanded="false" aria-label="Open menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg><span class="menu-label">Menu</span></button></div></div></header>';
      // Do not combine an unrelated booking calendar with the Support route.
      const supportSection=forms.slice(forms.indexOf('<section class="section surface support-main">'),forms.indexOf('</main>'));
      const supportPage='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Support fixture</title></head><body class="page-contribute">'+header+'<main id="main">'+supportSection+'</main></body></html>';
      // Use independent viewport contexts. A reused resized page can expose
      // stale viewport-unit or intrinsic scroll metrics between engine frames.
      for(const mobileWidth of [320,360,390,440]){
        const mobileContext=await browser.newContext({viewport:{width:mobileWidth,height:900},reducedMotion:'reduce',serviceWorkers:'block'});
        try{
          await mobileContext.route('**/*',route=>route.abort());
          const mobilePage=await mobileContext.newPage();
          await mobilePage.setContent(supportPage.replace('</head>','<style>'+css+'</style></head>'),{waitUntil:'load'});
          await mobilePage.locator('.brand-approved img').evaluate(img=>{img.src='data:image/svg+xml,'+encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="720" height="160"><rect width="720" height="160" fill="white"/></svg>');});
          await mobilePage.locator('.brand-approved img').evaluate(img=>img.decode());
          await mobilePage.evaluate(()=>document.fonts.ready);
          await mobilePage.waitForFunction(w=>innerWidth===w&&document.documentElement.clientWidth===w,mobileWidth,{timeout:5000});
          await mobilePage.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
          const displayChoice=mobilePage.locator('select[name="public_support_name"]');
          assert.equal(await displayChoice.getAttribute('aria-describedby'),'public-support-name-help','Eligibility explanation remains programmatically associated');
          assert.match(await mobilePage.locator('#public-support-name-help').textContent(),/Only individual supporters/);
          assert.equal(await displayChoice.inputValue(),'first','Keep the previously selected first-name value');
          assert.deepEqual(await displayChoice.locator('option').evaluateAll(options=>options.map(o=>o.value)),['anonymous','first'],'Original public display choices preserved');
          const headerFit=await mobilePage.evaluate(()=>{
            const box=document.querySelector('.header-inner').getBoundingClientRect();
            const menu=document.querySelector('[data-menu]').getBoundingClientRect();
            const brand=document.querySelector('.brand-approved').getBoundingClientRect();
            const content=document.querySelector('.support-layout').getBoundingClientRect();
            return {box:{left:box.left,right:box.right},menu:{left:menu.left,right:menu.right,width:menu.width,height:menu.height},brandRight:brand.right,content:{left:content.left,right:content.right},documentWidth:Math.max(document.documentElement.scrollWidth,document.body.scrollWidth),overflowElements:[...document.body.querySelectorAll('*')].filter(el=>{const r=el.getBoundingClientRect();return r.width>0&&r.right>innerWidth+2&&r.left>=0;}).slice(0,12).map(el=>({tag:el.tagName,cls:typeof el.className==='string'?el.className:'',right:Math.round(el.getBoundingClientRect().right)}))};
          });
          if(headerFit.documentWidth>mobileWidth+2){
            // Include native-control scroll overflow, text-node ranges and
            // document/viewport metrics even when element rectangles fit.
            const intrinsic=await mobilePage.evaluate(()=>{
              const nodes=[document.documentElement,document.body,...document.body.querySelectorAll('*')];
              const scroll=nodes.filter(el=>el.clientWidth>0&&el.scrollWidth>el.clientWidth+2)
                .map(el=>({tag:el.tagName,cls:typeof el.className==='string'?el.className:'',client:el.clientWidth,scroll:el.scrollWidth,overflow:getComputedStyle(el).overflowX})).slice(0,24);
              const text=[];const walker=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT);
              for(let node=walker.nextNode();node;node=walker.nextNode()){
                if(!node.textContent.trim())continue;
                const r=document.createRange();r.selectNodeContents(node);
                for(const rect of r.getClientRects())if(rect.width>0&&rect.right>innerWidth+2&&rect.left>=0)text.push({parent:node.parentElement.tagName,cls:typeof node.parentElement.className==='string'?node.parentElement.className:'',right:Math.round(rect.right)});
                if(text.length>=15)break;
              }
              return {innerWidth,client:document.documentElement.clientWidth,visualViewport:visualViewport?.width,scroll,text};
            });
            console.log('NARROW SUPPORT INTRINSIC OVERFLOW '+engine+' '+mobileWidth+'px '+JSON.stringify(intrinsic));
          }
          assert.ok(headerFit.box.left>=0&&headerFit.box.right<=mobileWidth+1&&headerFit.menu.right<=headerFit.box.right+1&&headerFit.menu.left>=headerFit.brandRight-1&&headerFit.menu.width>=44&&headerFit.menu.height>=44&&headerFit.documentWidth<=mobileWidth+2,'Compact contribution header fits '+engine+' '+mobileWidth+'px: '+JSON.stringify(headerFit));
          assert.ok(Math.abs(headerFit.box.left-headerFit.content.left)<=2&&Math.abs(headerFit.box.right-headerFit.content.right)<=2,'Header and support content share the same edges '+engine+' '+mobileWidth+'px: '+JSON.stringify(headerFit));
          await mobilePage.locator('[data-main-nav]').evaluate(nav=>nav.classList.add('open'));
          await mobilePage.locator('[data-menu]').evaluate(menu=>menu.setAttribute('aria-expanded','true'));
          const nav=mobilePage.locator('[data-main-nav]');
          for(const selector of ['.nav-mobile-search','.nav-mobile-book','.nav-mobile-support'])assert.ok(await nav.locator(selector).isVisible(),'Compact menu preserves '+selector);
          const navFit=await nav.boundingBox();
          assert.ok(navFit&&navFit.x>=0&&navFit.x+navFit.width<=mobileWidth+1,'Expanded menu remains inside viewport');
          await nav.evaluate(el=>el.classList.remove('open'));
          await mobilePage.locator('[data-menu]').evaluate(menu=>menu.setAttribute('aria-expanded','false'));
        }finally{await mobileContext.close();}
      }
      console.log('PASS '+engine+': compact contribution header and open menu at 320, 360, 390 and 440px');
    }

   }finally{await context.close();}
  }
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
