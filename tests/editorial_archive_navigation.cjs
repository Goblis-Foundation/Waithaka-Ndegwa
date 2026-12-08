'use strict';
const assert=require('node:assert/strict');

const ARCHIVE='/my-thoughts';
const CARD_LINKS='main .post-card[data-thought-item] h3 a';
const NEXT='main nav.archive-pagination a[rel="next"]';
const LIMIT=50;
function archiveUrl(origin,n){
 return new URL(ARCHIVE+(n===1?'':'?page='+n),origin).href;
}
/** Follow only the exact next unfiltered archive page exposed by the public UI. */
async function findArticleInArchive(page,base,slug){
 const origin=new URL(base).origin;
 assert.match(slug,/^[a-z0-9]+(?:-[a-z0-9]+)*$/,'Article slug must be canonical');
 const article=new URL(ARCHIVE+'/'+slug,origin).href;
 let address=archiveUrl(origin,1);
 const visited=[];
 for(let n=1;n<=LIMIT;n++){
  assert.equal(address,archiveUrl(origin,n),'Archive traversal must stay on the expected page');
  const response=await page.goto(address,{waitUntil:'networkidle',timeout:45000});
  assert.ok(response,'Archive returned no response');
  assert.equal(response.status(),200,'Archive page must return HTTP 200');
  assert.equal(page.url(),address,'Archive redirected or changed scope');
  assert.equal(await page.locator('link[rel="canonical"]').getAttribute('href'),address,'Archive page canonical must match');
  visited.push(address);
  const hrefs=await page.locator(CARD_LINKS).evaluateAll(links=>links.map(a=>a.href));
  if(hrefs.includes(article))return {article,page:n,visited};
  const next=page.locator(NEXT);
  const count=await next.count();
  assert.ok(count<=1,'Archive contains multiple next links');
  if(count===0)assert.fail('Original article missing from My Thoughts after '+n+' page(s): '+slug);
  assert.ok(await next.isVisible(),'Next archive link is not visible');
  const href=await next.getAttribute('href');
  assert.ok(href,'Next archive link missing destination');
  const candidate=new URL(href,address).href;
  assert.equal(candidate,archiveUrl(origin,n+1),'Next link must advance exactly one page without changing archive scope');
  address=candidate;
 }
 assert.fail('Archive navigation exceeded '+LIMIT+' pages without finding '+slug);
}
module.exports={findArticleInArchive};
