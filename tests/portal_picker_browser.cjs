'use strict';
const fs=require('node:fs');
const path=require('node:path');
module.exports=async function portalPickerChecks(browser,check){
 const context=await browser.newContext({viewport:{width:360,height:780},serviceWorkers:'block'});
 const assets=name=>fs.readFileSync(path.join(__dirname,'../assets',name),'utf8');
 const origin='http://127.0.0.1:8125';
 const csrf='a'.repeat(64),posts=[],errors=[];
 const fixture=(owner)=>'<!doctype html><html lang="en"><head><title>Private search fixture</title>'+
   '<meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="data:,"><style>'+assets('css/unified-experience.css')+'</style></head>'+
   '<body class="workspace-auth" data-csrf="'+csrf+'"><div class="workspace-top-actions">'+
   (owner?'<a href="/portal/knowledge" data-knowledge-launch>Records</a>':'')+'</div>'+
   '<nav class="workspace-nav"><details><summary>Daily work</summary>'+
   '<a data-workspace-link href="/portal/projects">Projects</a>'+
   '<a data-workspace-link href="/portal/communication?tab=content">Editorial calendar</a>'+
   '<a data-workspace-link href="/write/letters">Letters</a>'+
   '<a data-workspace-link href="/portal/unrelated?token=fixture">Excluded</a>'+
   '<a data-workspace-link href="/writer">Excluded</a>'+
   '<a data-workspace-link href="https://example.invalid/portal/">Excluded</a>'+
   '</details></nav><textarea aria-label="Draft">Unsaved draft</textarea>'+
   '<script>'+assets('js/unified-experience.js')+'</script><script>'+assets('js/knowledge.js')+'</script></body></html>';
 try{
  await context.route('**/*',route=>{
   const request=route.request(),url=new URL(request.url());
   if(url.origin!==origin||request.resourceType()!=='document'){
    errors.push('Unexpected request');return route.abort();
   }
   if(request.method()==='POST'){
    posts.push({url:url.href,body:Object.fromEntries(new URLSearchParams(request.postData()))});
    return route.fulfill({contentType:'text/html',body:'<title>Search results</title><link rel="icon" href="data:,">Results'});
   }
   return route.fulfill({contentType:'text/html',body:fixture(url.pathname==='/portal/')});
  });
  const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));
  await page.goto(origin+'/portal/');
  const input=page.locator('dialog[open] input[type=search]'),options=page.locator('.ux-command-result');
  const query='Review <private> notes';
  await page.locator('textarea').focus();
  await page.keyboard.press('Control+k');
  check(await options.count()===3,'Only menu destinations in the two supported Portal namespaces appear');
  await input.fill('calendar daily');
  check(await options.count()===1&&(await options.first().getAttribute('href')).endsWith('/portal/communication?tab=content'),'Menu context and workspace title both match');
  await input.fill('');
  await page.keyboard.press('ArrowDown');
  await page.keyboard.press('End');
  check(await options.last().evaluate(a=>a===document.activeElement),'End moves to the last match');
  await page.keyboard.press('Home');await page.keyboard.press('ArrowUp');
  check(await input.evaluate(a=>a===document.activeElement),'ArrowUp on first match returns to search');
  await input.fill(query);
  check(!posts.length&&await options.count()===0,'Typing sends no search or provider request');
  check(await page.locator('dialog[open]').evaluate(el=>el.scrollWidth<=el.clientWidth+1),'Record search fits a narrow dialog');
  const scope=page.locator('.ux-record-search select');
  check(await scope.inputValue()==='personal','Personal scope by default');
  await scope.selectOption('all');
  const [popup]=await Promise.all([context.waitForEvent('page'),page.locator('.ux-record-search button').click()]);
  await popup.waitForLoadState('domcontentloaded');
  check(posts.length===1&&posts[0].url===origin+'/portal/knowledge'&&posts[0].body.csrf===csrf&&
    posts[0].body.query===query&&posts[0].body.action==='search'&&posts[0].body.entity==='all','Confirmed private search uses POST and never puts query in URL');
  check(await popup.evaluate(()=>window.opener===null)&&await page.locator('textarea').inputValue()==='Unsaved draft','Search keeps the draft in an independent tab');
  await popup.close();
  await page.keyboard.press('Escape');
  await page.locator('dialog').first().waitFor({state:'hidden'});
  await page.keyboard.press('Control+k');
  check(await input.inputValue()===''&&await page.locator('.ux-record-search').count()===0,'Closed search leaves no extra form on the underlying page');
  await input.fill('another review');
  check(await scope.inputValue()==='personal','Opening again resets the search scope');
  await page.goto(origin+'/write');
  await page.keyboard.press('Control+k');await input.fill(query);
  check(await page.locator('.ux-record-search').count()===0&&posts.length===1&&!errors.length,'Users without an owner search link only see menu entries');
 }finally{await context.close();}
};
