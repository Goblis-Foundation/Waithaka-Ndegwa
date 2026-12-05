'use strict';
const {chromium}=require('playwright');const fs=require('node:fs');const path=require('node:path');
const base='https://www.waithakandegwa.com',out=process.env.PUBLIC_BROWSER_OUT;
const routes=['/','/start-here','/about','/my-thoughts','/opportunities','/opportunities?browse=all&status=all','/opportunities/countries','/opportunities/country/kenya','/opportunities/country/malawi','/opportunities/suggest','/opportunities/jobs','/explore','/contact','/book','/newsletter','/partner-stories','/promote','/resources','/watch','/monthly-roundup','/search'];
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
     const response=await page.goto(base+route,{waitUntil:'domcontentloaded',timeout:25000});
     if(!response||response.status()!==200)throw Error('HTTP '+(response?.status()??'none'));
     await page.waitForLoadState('load',{timeout:10000}).catch(()=>{});
     result={...result,...await page.evaluate(()=>{
      const main=document.querySelector('main');const h=document.querySelector('[data-directory-banner] img');const meta=n=>document.querySelector(n)?.content||'';
      const body=document.body.innerText;const forced=[...document.querySelectorAll('a[target],area[target],base[target]')].filter(x=>!['','_self'].includes(x.getAttribute('target')));
      return {title:document.title,overflow:Math.max(0,document.documentElement.scrollWidth-innerWidth),forcedTabs:forced.length,main:!!main,slogan:/people\s*[·•|.]\s*ideas\s*[·•|.]\s*impact/i.test(body),directory:h?{src:h.src,loaded:h.complete&&h.naturalWidth>0,linked:!!h.closest('a'),photo:h.hasAttribute('data-editorial-photo'),og:meta('meta[property="og:image"]'),twitter:meta('meta[name="twitter:image"]'),ratio:h.getBoundingClientRect().width/h.getBoundingClientRect().height}:null};
     })};
     if(!result.main||!result.title)result.findings.push('Missing main or page title');
     if(result.overflow>2)result.findings.push('Horizontal overflow');
     if(result.forcedTabs)result.findings.push('Forced new tabs after scripts');
     if(result.slogan)result.findings.push('Retired slogan');
     if(route==='/opportunities'||route.startsWith('/opportunities?')||route.startsWith('/opportunities/country/')){
      const h=result.directory;
      if(!h||!h.loaded||!h.photo||h.linked||!h.src.includes('climate-learning-')||h.src!==h.og||h.src!==h.twitter||Math.abs(h.ratio-1200/630)>.03)result.findings.push('Incorrect, cropped, unlinked-to-metadata, or unavailable directory banner');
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
