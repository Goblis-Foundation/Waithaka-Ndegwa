'use strict';
/* Read-only check of the exact public homepage card section, not a fixture. */
const {chromium}=require('playwright');
const fs=require('node:fs');
const base='https://www.waithakandegwa.com';
const expected=process.env.HOME_CARDS_EXPECTED_RELEASE||'';
const evidence=process.env.HOME_CARDS_EVIDENCE_DIR||'';
const cards=[
 ['Read My Thoughts','/my-thoughts'],
 ['Find an opportunity','/opportunities'],
 ['Follow a venture','/startup-journeys'],
 ['Find your starting point','/start-here'],
 ['Explore Goal 2030','/#goals-2030'],
 ['Connect with me','/contact']
];
const widths=[1440,768,390];
const assert=(condition,message)=>{if(!condition)throw new Error(message);};
(async()=>{
 if(expected)assert(/^[0-9a-f]{40}$/.test(expected),'Invalid release identity');
 if(evidence)fs.mkdirSync(evidence,{recursive:true});
 const browser=await chromium.launch({headless:true});
 const report=[];
 try{
  const context=await browser.newContext({viewport:{width:1440,height:900},reducedMotion:'reduce',serviceWorkers:'block'});
  await context.route('**/*',route=>{
   const q=route.request();
   if(new URL(q.url()).origin!==base||q.method()!=='GET'||!['document','stylesheet','script','image','font'].includes(q.resourceType()))return route.abort();
   return route.continue();
  });
  const page=await context.newPage();
  for(const width of widths){
   await page.setViewportSize({width,height:900});
   const response=await page.goto(base+'/',{waitUntil:'load',timeout:35000});
   assert(response&&response.status()===200,'Homepage is not HTTP 200');
   const revision=await response.headerValue('x-waithaka-release');
   const cache=await response.headerValue('cache-control');
   await page.waitForFunction(()=>document.fonts.status==='loaded');
   const section=page.locator('.experience-explore');
   const rows=await section.locator('.experience-grid > a.experience-card').evaluateAll(nodes=>nodes.map(a=>{
    const r=a.getBoundingClientRect(),u=new URL(a.href);
    return {title:a.querySelector('h3')?.textContent.trim().replace(/\s*→\s*$/u,''),target:u.pathname+u.hash,origin:u.origin,left:r.left,right:r.right,top:r.top,bottom:r.bottom,width:r.width,height:r.height,visible:r.width>0&&r.height>0&&getComputedStyle(a).visibility==='visible'};
   }));
   const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth);
   report.push({width,revision,cache,overflow,cards:rows});
   if(evidence){
    fs.writeFileSync(evidence+'/home-card-acceptance.json',JSON.stringify(report,null,2)+'\n');
    if(await section.count()===1)await section.screenshot({path:evidence+'/live-home-journey-'+width+'.png',animations:'disabled'});
    else await page.screenshot({path:evidence+'/live-home-missing-section-'+width+'.png',fullPage:true,animations:'disabled'});
   }
   assert(/^[0-9a-f]{40}$/.test(revision||''),'Missing exact public revision at '+width);
   if(expected){
    assert(revision===expected,'Wrong public revision at '+width+': '+revision);
    assert((cache||'').toLowerCase().includes('no-store'),'Homepage HTML must not be cached');
   }
   assert(await section.count()===1,'Missing or duplicate starting-point section');
   assert(rows.length===6,'Expected six live journey cards; found '+rows.length+' at '+width+'px');
   assert(JSON.stringify(rows.map(x=>[x.title,x.target]))===JSON.stringify(cards),'Live cards or destinations differ from approved inventory: '+JSON.stringify(rows.map(x=>[x.title,x.target])));
   assert(rows.every(x=>x.visible&&x.origin===base&&x.left>=-1&&x.right<=width+1),'Hidden, external or offscreen card at '+width);
   assert(await page.locator('#goals-2030').count()===1,'Goal 2030 card anchor missing');
   const columns=width<=600?1:width<=1000?2:3;
   const groups=Array.from({length:6/columns},(_,i)=>rows.slice(i*columns,(i+1)*columns));
   assert(groups.every(g=>g.length===columns&&g.every((x,i)=>Math.abs(x.top-g[0].top)<=2&&Math.abs(x.width-g[0].width)<=2&&Math.abs(x.height-g[0].height)<=2&&(i===0||x.left>=g[i-1].right-1))),'Incomplete, misaligned or overlapping live card row at '+width);
   assert(groups.every((g,i)=>i===0||g[0].top>=groups[i-1][0].bottom-1),'Overlapping live rows at '+width);
   if(columns>1)assert(rows.every(x=>Math.abs(x.height-rows[0].height)<=2),'Live cards are not equally tall');
   assert(overflow<=2,'Homepage horizontal overflow at '+width);
   console.log('PASS: '+rows.length+' live homepage cards at '+width+'px ('+columns+' columns); revision '+revision+'; cache-control '+cache);
  }
  assert(new Set(report.map(r=>r.revision)).size===1,'Deployment changed during checks; repeat against a stable revision');
  console.log('PASS: all six public homepage cards, exact internal destinations, complete responsive rows, and stable live revision.');
 }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
