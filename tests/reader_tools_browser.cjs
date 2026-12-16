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
      return route.fulfill({contentType:'text/html',body:`<!doctype html><html lang="en"><meta charset="utf-8"><link rel="icon" href="data:,"><style>${css}</style>
       <div data-reader-tools class="reader-tools">
       ${detail?'<div class="reader-actions"><button hidden data-reader-save="/my-thoughts/a-story" data-reader-title="A story &amp; its source">Save</button></div>':''}
       <details hidden data-reader-list><summary>Saved (<span data-reader-count></span>)</summary><ul></ul></details>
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
    await page.addInitScript(()=>Object.defineProperty(window,'localStorage',{get(){throw new Error('Unavailable');}}));
    await page.goto(start);
    await page.locator('[data-reader-save]').click();
    check((await page.locator('[role=status]').innerText()).includes('Bookmark'),'Blocked browser storage offers an alternative');
    check(errors.length===0&&unexpected.length===0,'No script failures or external calls from saved reading');
  }finally{await context.close();}
};
