'use strict';
const assert=require('node:assert/strict');
const {test}=require('node:test');
const {findArticleInArchive}=require('./editorial_archive_navigation.cjs');
const base='https://archive.example.invalid';
const archive=base+'/my-thoughts';
const target=archive+'/original-article';
const second=archive+'?page=2';
function fixture(rows){
 let current,url;const requests=[];
 return {requests,async goto(address){
  requests.push(address);current=rows[address];assert.ok(current,'Unexpected navigation: '+address);
  url=current.redirect||address;
  return {status:()=>current.status??200};
 },url:()=>url,locator(selector){
  if(selector==='link[rel="canonical"]')return {getAttribute:async()=>current.canonical??url};
  if(selector==='main .post-card[data-thought-item] h3 a')return {evaluateAll:async()=>current.cards??[]};
  if(selector==='main nav.archive-pagination a[rel="next"]')return {count:async()=>current.count??(current.next?1:0),isVisible:async()=>current.visible!==false,getAttribute:async()=>current.next};
  throw Error('Unexpected selector '+selector);
 }};
}
test('finds a card through the exact public Next link',async()=>{
 const p=fixture({[archive]:{cards:[archive+'/new-article'],next:'?page=2'},[second]:{cards:[target]}});
 assert.deepEqual(await findArticleInArchive(p,base,'original-article'),{article:target,page:2,visited:[archive,second]});
 assert.deepEqual(p.requests,[archive,second]);
});
test('first page still passes without pagination',async()=>{
 const p=fixture({[archive]:{cards:[target]}});
 assert.equal((await findArticleInArchive(p,base,'original-article')).page,1);
});
test('missing article, invalid scope, skipped page and repeated page fail closed',async()=>{
 for(const next of [null,'?page=3','?page=1','https://external.example.invalid/my-thoughts?page=2','/topic/other?page=2','?page=2&sort=oldest','?page=2#card']){
  const p=fixture({[archive]:{cards:[],next}});
  await assert.rejects(findArticleInArchive(p,base,'original-article'),/Original article missing|Next link must advance/);
  assert.deepEqual(p.requests,[archive]);
 }
});
test('noncanonical, unavailable, redirected and inaccessible archive navigation fail',async()=>{
 for(const row of [{status:503},{canonical:archive+'?page=8'},{redirect:second},{next:'?page=2',count:2},{next:'?page=2',visible:false}]){
  const p=fixture({[archive]:row});await assert.rejects(findArticleInArchive(p,base,'original-article'));
 }
});
test('bounded pagination never guesses further pages or treats a missing article as success',async()=>{
 const rows={};for(let n=1;n<=50;n++)rows[archive+(n===1?'':'?page='+n)]={next:'?page='+(n+1)};
 const p=fixture(rows);await assert.rejects(findArticleInArchive(p,base,'original-article'),/exceeded 50 pages/);assert.equal(p.requests.length,50);
});
