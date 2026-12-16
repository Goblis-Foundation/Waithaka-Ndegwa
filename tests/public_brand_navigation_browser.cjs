'use strict';
const {measureBooking} = require('./public_brand_navigation_booking.cjs');
const {chromium}=require('playwright');const fs=require('node:fs');const path=require('node:path');
const base='https://www.waithakandegwa.com',out=process.env.PUBLIC_BROWSER_OUT;
const routes=['/','/start-here','/about','/my-thoughts','/opportunities','/opportunities?browse=all&status=all','/opportunities/countries','/opportunities/country/kenya','/opportunities/country/malawi','/opportunities/suggest','/opportunities/jobs','/explore','/contact','/book','/newsletter','/partner-stories','/promote','/watch','/monthly-roundup','/search'];
(async()=>{
 fs.mkdirSync(out,{recursive:true});const browser=await chromium.launch({headless:true});const ctx=await browser.newContext({serviceWorkers:'block',reducedMotion:'reduce'});const page=await ctx.newPage();
 await ctx.route('**/*',r=>{const req=r.request();return new URL(req.url()).origin===base&&['GET','HEAD'].includes(req.method())?r.continue():r.abort()});
 const records=[];const failures=[];
 try{
  for(const width of [390,768,1440]){
   await page.setViewportSize({width,height:950});
   for(const route of routes){
    let result={route,width,findings:[]};
    try{
     const navigate=()=>page.goto(base+route,{waitUntil:'domcontentloaded',timeout:25000});
     const response=route==='/book'?await measureBooking(page,result,navigate):await navigate();
     if(!response||response.status()!==200)throw Error('HTTP '+(response?.status()??'none'));
     await page.waitForLoadState('load',{timeout:10000}).catch(()=>{});
     result={...result,...await page.evaluate(()=>{
      const main=document.querySelector('main');const hero=document.querySelector('.desk-hero');const meta=n=>document.querySelector(n)?.content||'';
      const body=document.body.innerText;const hostKey=h=>h.toLowerCase().replace(/^www\./,'');const internalHosts=new Set([hostKey(location.hostname),'waithakandegwa.com','waithakandegwa.co.ke']);const linkFailures=[];let externalLinks=0;
      for(const a of document.querySelectorAll('a[href],area[href]')){let u;try{u=new URL(a.getAttribute('href'),location.href)}catch{linkFailures.push('Invalid link URL');continue;}const external=['http:','https:'].includes(u.protocol)&&!internalHosts.has(hostKey(u.hostname));const target=(a.getAttribute('target')||'').toLowerCase();const rel=(a.getAttribute('rel')||'').toLowerCase().split(/\s+/);if(external){externalLinks++;if(target!=='_blank'||!rel.includes('noopener')||!rel.includes('noreferrer')||rel.includes('opener'))linkFailures.push('Unsafe external link: '+u.href);}else if(!['','_self'].includes(target))linkFailures.push('Internal link opens another context: '+u.href);}
      if(document.querySelector('base[target]'))linkFailures.push('Base target present');
      return {title:document.title,overflow:Math.max(0,document.documentElement.scrollWidth-innerWidth),externalLinks,linkFailures,main:!!main,slogan:/people\s*[·•|.]\s*ideas\s*[·•|.]\s*impact/i.test(body),directory:hero?{images:hero.querySelectorAll('img,picture,figure,[data-directory-banner],.editorial-directory-art,.editorial-directory-figure').length,children:hero.children.length,caption:/no programme, provider or award affiliation is implied|Practical learning in Kenya, Kisumu, 2013/i.test(body),og:meta('meta[property="og:image"]'),twitter:meta('meta[name="twitter:image"]'),compact:hero.classList.contains('opportunity-directory-hero')}:null};
     })};
     if(!result.main||!result.title)result.findings.push('Missing main or page title');
     if(result.overflow>2)result.findings.push('Horizontal overflow');
     if(result.linkFailures.length)result.findings.push(...result.linkFailures);
     if(result.slogan)result.findings.push('Retired slogan');
     if(route==='/my-thoughts'){
      const grid=await page.locator('.thought-reading-list').evaluate(el=>{
       const cards=[...el.querySelectorAll(':scope > .post-card-reading')].filter(c=>!c.hidden&&getComputedStyle(c).display!=='none');
       const bounds=cards.map(c=>c.getBoundingClientRect());const rows=[];
       for(const b of bounds){let row=rows.find(r=>Math.abs(r.top-b.top)<2);if(!row){row={top:b.top,boxes:[]};rows.push(row)}row.boxes.push(b)}
       const columns=getComputedStyle(el).gridTemplateColumns.trim().split(/\s+/).filter(x=>x!=='none').length;
       return {count:cards.length,columns,aligned:rows.every((r,i)=>r.boxes.length===Math.min(columns,cards.length-i*columns)&&r.boxes.every((b,j)=>!j||r.boxes[j-1].right<=b.left+1)&&(!i||r.top>=Math.max(...rows[i-1].boxes.map(b=>b.bottom))-1)),vertical:cards.every(c=>{const v=c.querySelector('.post-card-visual');if(!v)return !c.classList.contains('has-photo');const a=v.getBoundingClientRect(),b=c.querySelector('.post-card-body').getBoundingClientRect();return a.width>=b.width-2&&a.bottom<=b.top+1})};
      });
      result.thoughts=grid;
      if(grid.count<2||grid.columns!==(width>620?2:1)||!grid.aligned||!grid.vertical)result.findings.push('My Thoughts is not a responsive two-column vertical card catalogue');
     }
     if(route==='/opportunities'||route.startsWith('/opportunities?')||route.startsWith('/opportunities/country/')){
      const h=result.directory;
      if(!h||!h.compact||h.images!==0||h.children!==1||h.caption||h.og!==h.twitter||!['/assets/images/social-default.png','/assets/images/brand-lockup.webp'].includes(new URL(h.og,base).pathname)||new URL(h.og,base).origin!==base)result.findings.push('Directory retains decorative artwork, caption, extra column or unapproved share image');
     }
     if([390,1440].includes(width)&&(['/','/opportunities','/about','/my-thoughts','/opportunities/country/malawi'].includes(route)||result.findings.length)){
      const name=(route==='/'?'home':route.slice(1).replace(/[^a-z0-9-]/g,'-'))+'-'+width+'.png';
      await page.screenshot({path:path.join(out,name),fullPage:false,timeout:12000}).catch(e=>result.findings.push('Screenshot: '+e.message.slice(0,100)));
     }
    }catch(e){result.findings.push(String(e).slice(0,220));}
    records.push(result);if(result.findings.length)failures.push(result);
   }
  }
 }finally{await browser.close();fs.writeFileSync(path.join(out,'browser-acceptance.json'),JSON.stringify({checkedAt:new Date().toISOString(),records,failures},null,2));}
 console.log(JSON.stringify({pages:routes.length,viewports:3,checks:records.length,failures:failures.map(({route,width,findings})=>({route,width,findings}))},null,2));if(failures.length)process.exitCode=1;
})().catch(e=>{console.error(e);process.exitCode=1;});
