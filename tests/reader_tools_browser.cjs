'use strict';
const fs=require('node:fs');
const assert=require('node:assert/strict');
const path=require('node:path');
module.exports=async function readerChecks(browser,check){
  const context=await browser.newContext({viewport:{width:320,height:768},serviceWorkers:'block'});
  const source=fs.readFileSync(path.join(__dirname,'../assets/js/reader-tools.js'),'utf8');
  const css=fs.readFileSync(path.join(__dirname,'../assets/css/reader.css'),'utf8');
  const key='wn.saved.reading.v1';
  const errors=[],unexpected=[];
  try{
    await context.route('**/*',route=>{
      const req=route.request();
      const u=new URL(req.url());
      if(u.origin!=='http://127.0.0.1:8125'||req.method()!=='GET'||req.resourceType()!=='document'){
        unexpected.push(req.resourceType());return route.abort();
      }
      const detail=u.pathname.startsWith('/my-thoughts/');
      const directory=u.pathname==='/opportunities'?`data-reader-directory='${JSON.stringify({
        '/opportunities/old-round':{label:'Closed',closed:true},
        '/opportunities/past-round':{label:'Archived',closed:true},
        '/opportunities/new-round':{label:'Closing soon · Closes 8 Jan 2027, 17:30 EAT',closed:false}
      })}'`:'';
      return route.fulfill({contentType:'text/html',body:`<!doctype html><html lang="en"><meta charset="utf-8"><link rel="icon" href="data:,"><style>${css}</style>
       <div data-reader-tools class="reader-tools">
       ${detail?'<div class="reader-actions"><button hidden data-reader-save="/my-thoughts/a-story" data-reader-title="A story &amp; its source">Save</button></div>':''}
       <details hidden data-reader-list id="saved-reading" ${directory}><summary>Saved (<span data-reader-count></span>)</summary><ul></ul></details>
       <span role="status" data-reader-status></span></div>
       <script>${source}</script></html>`});
    });
    const page=await context.newPage();
    page.on('pageerror',e=>errors.push(e.message));
    const start='http://127.0.0.1:8125/my-thoughts/a-story?ignored=private#fragment';
    await page.goto(start);
    check(await page.evaluate(k=>!localStorage.getItem(k),key),'Nothing saved on page load');
    await page.locator('[data-reader-save]').click();
    check(await page.locator('[data-reader-count]').innerText()==='1','Save once');
    const rows=await page.evaluate(k=>JSON.parse(localStorage.getItem(k)),key);
    assert.deepEqual(rows,[{path:'/my-thoughts/a-story',title:'A story & its source'}]);
    await page.goto('http://127.0.0.1:8125/opportunities');
    await page.locator('summary').click();
    check(await page.locator('li a').getAttribute('href')===rows[0].path,'Reopen on another page, no query or fragment retained');
    await page.evaluate(k=>localStorage.setItem(k,JSON.stringify([
      {path:'//other.example',title:'External'},{path:'/portal/notes',title:'Private'},
      {path:'/opportunities/real-call',title:'<img src=x>'+('a'.repeat(200))},
      {path:'/opportunities/real-call',title:'Duplicate'}
    ])),key);
    await page.reload();
    await page.locator('summary').click();
    check(await page.locator('li').count()===1&&await page.locator('img').count()===0,'Only deduplicated local links with text labels');
    check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Reading list fits a 320px screen');
    await page.locator('li button').click();
    check(await page.evaluate(k=>localStorage.getItem(k)===null,key),'Remove the last entry and its storage key');
    const mixed=[...rows,{path:'/opportunities/old-round',title:'Old round'},
      {path:'/opportunities/past-round',title:'Past round'},
      {path:'/opportunities/new-round',title:'New round'},
      {path:'/opportunities/unlisted-call',title:'Missing from directory'}];
    await page.evaluate(([k,list])=>localStorage.setItem(k,JSON.stringify(list)),[key,mixed]);
    await page.goto('http://127.0.0.1:8125/opportunities#saved-reading');
    await page.locator('li').first().waitFor({state:'visible',timeout:5000});
    check(await page.locator('[data-reader-list]').evaluate(el=>el.open),'Same-page shortcut opens the saved list');
    await page.reload();
    check(await page.locator('li').first().isVisible(),'Review shortcut also opens the saved list on fresh navigation');
    check((await page.locator('li small').allTextContents()).join(' ').includes('17:30 EAT'),'Public deadlines shown in Nairobi time');
    check((await page.locator('li small').last().textContent()).includes('check dates'),'Missing entry has no inferred status');
    const filter=page.getByLabel('Filter saved links');
    await filter.selectOption('articles');
    check(await page.locator('li').count()===1,'Articles filter');
    await filter.selectOption('opportunities');
    check(await page.locator('li').count()===4,'Opportunities filter');
    await filter.selectOption('closed');
    assert.deepEqual(await page.locator('li small').allTextContents(),['Closed','Archived']);
    const clear=page.getByRole('button',{name:'Remove shown'});
    await clear.click();
    await page.getByRole('button',{name:'Cancel'}).click();
    assert.deepEqual(await page.evaluate(k=>JSON.parse(localStorage.getItem(k)),key),mixed);
    await clear.click();
    const confirm=page.getByRole('button',{name:'Remove 2 links?'});
    await page.evaluate(k=>{const all=JSON.parse(localStorage.getItem(k));all.reverse();localStorage.setItem(k,JSON.stringify(all));},key);
    await confirm.click();
    check((await page.locator('[role=status]').innerText()).includes('list changed'),'Stale confirmation cannot overwrite a newer list');
    await clear.click();
    await confirm.click();
    check(await page.locator('li').count()===0,'Remove only matching rows');
    await filter.selectOption('all');
    assert.deepEqual(await page.evaluate(k=>JSON.parse(localStorage.getItem(k)),key),[mixed[4],mixed[3],mixed[0]]);
    check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth&&!location.search),'Filters fit at 320px without query parameters');
    await page.addInitScript(()=>Object.defineProperty(window,'localStorage',{get(){throw new Error('Unavailable');}}));
    await page.goto(start);
    await page.locator('[data-reader-save]').click();
    check((await page.locator('[role=status]').innerText()).includes('Bookmark'),'Blocked browser storage offers an alternative');
    check(errors.length===0&&unexpected.length===0,'No script failures or external calls from saved reading');
  }finally{await context.close();}
};
