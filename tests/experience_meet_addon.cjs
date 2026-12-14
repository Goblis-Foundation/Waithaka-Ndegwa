'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),os=require('node:os'),path=require('node:path'),crypto=require('node:crypto'),{spawnSync}=require('node:child_process');
const flush=()=>new Promise(resolve=>setImmediate(resolve));
function node(){const events={};return {hidden:true,disabled:false,value:'',checked:false,textContent:'',addEventListener(n,fn){events[n]=fn;},emit(n){return events[n]?.();},focus(){},select(){this.selected=true;}};}
(async()=>{
 const {agendaState,readAgenda,meetConfig,createMeetAddon}=await import('../deploy/meet-addon/addon-controller.mjs');
 const origin='https://meet-addon.example.net',config={origin,projectNumber:'123456789012'};
 assert.deepEqual(meetConfig(config,origin),config);
 for(const bad of ['https://www.waithakandegwa.com','http://meet-addon.example.net','https://meet-addon.example.net/path','https://meet-addon.example.net:444'])assert.throws(()=>meetConfig({...config,origin:bad},bad));
 assert.throws(()=>meetConfig({...config,projectNumber:'bad'},origin));
 const raw=agendaState(' Agenda ','<img src=x onerror=bad()>');
 assert.deepEqual(readAgenda(raw),{title:'Agenda',agenda:'<img src=x onerror=bad()>'});
 for(const bad of [null,'invalid','{"version":2,"kind":"agenda","title":"a","agenda":"b"}','{"version":1,"kind":"agenda","title":"a","agenda":"b","privateNotes":"secret"}','x'.repeat(3801)])assert.throws(()=>readAgenda(bad));
 assert.throws(()=>agendaState('x','a'.repeat(1601)));assert.throws(()=>agendaState('x','\u0000bad'));assert.throws(()=>agendaState('x',' '));assert.throws(()=>agendaState('x','\\'.repeat(1600)+'a'.repeat(1)));
 function fixture(frame,initial=null,failStart=false,outside=false,failState=false){
  const ids=['status','copy-status','close','end','shared','shared-title','shared-text','share-panel','private-panel','agenda-title','agenda-text','share-consent','share','private-notes','copy','copy-agenda'];
  const els=Object.fromEntries(ids.map(id=>[id,node()]));
  const win=node(),calls=[],clipboard=[];win.parent=outside?win:{};win.location={origin};win.navigator={clipboard:{async writeText(v){clipboard.push(v);}}};
  const client={async getActivityStartingState(){if(failState)throw {errorType:'InternalError'};if(!initial)throw {errorType:'NoActivityFound'};return {additionalData:initial};},async startActivity(v){calls.push(['start',v]);if(failStart)throw Error('synthetic failure');},async endActivity(){calls.push(['end']);},async closeAddon(){calls.push(['close']);}};
  const meet={addon:{async createAddonSession(cfg){calls.push(['session',cfg]);return {async createSidePanelClient(){calls.push(['side']);return client;},async createMainStageClient(){calls.push(['main']);return client;}};}}};
  const doc={body:{dataset:{frame}},getElementById:id=>els[id]||null};
  return {els,win,calls,clipboard,async init(){await createMeetAddon(win,doc,config,meet);}};
 }
 const outside=fixture('side',null,false,true);await outside.init();assert.equal(outside.calls.length,0,'Standalone page never starts Meet session');
 const bad=fixture('side',null,false,false,true);await bad.init();assert.equal(bad.els['share-panel'].hidden,true,'Unconfirmed activity status cannot authorize new sharing');
 const side=fixture('side');await side.init();assert.equal(side.calls[0][1].cloudProjectNumber,config.projectNumber);assert.equal(side.calls[1][0],'side');
 assert.equal(side.els['private-panel'].hidden,false);assert.equal(side.els.share.disabled,true);
 side.els['private-notes'].value='Private fixture notes never shared';
 side.els['agenda-title'].value='Approved agenda';side.els['agenda-text'].value='Discuss budget and deadlines';
 side.els['agenda-text'].emit('input');side.els.share.emit('click');assert.equal(side.calls.length,2);
 side.els['share-consent'].checked=true;side.els['share-consent'].emit('change');assert.equal(side.els.share.disabled,false);
 side.els['agenda-text'].value='Updated authorized agenda';side.els['agenda-text'].emit('input');assert.equal(side.els['share-consent'].checked,false);assert.ok(side.els.share.disabled);
 side.els['share-consent'].checked=true;side.els['share-consent'].emit('change');await side.els.share.emit('click');
 assert.equal(side.calls[2][0],'start');const payload=side.calls[2][1];assert.equal(payload.mainStageUrl,origin+'/meet-addon/main-stage.html');assert.deepEqual(readAgenda(payload.additionalData),{title:'Approved agenda',agenda:'Updated authorized agenda'});
 assert.ok(!JSON.stringify(payload).includes('Private fixture notes'));assert.equal(side.els['share-panel'].hidden,true);
 await side.els.share.emit('click');assert.equal(side.calls.length,3,'No duplicate activity start');
 await side.els.close.emit('click');assert.equal(side.calls.length,3,'Close is not reported successful during active activity');
 side.els.copy.emit('click');await flush();assert.deepEqual(side.clipboard,['Private fixture notes never shared']);
 await side.els.end.emit('click');assert.equal(side.calls[3][0],'end');assert.equal(side.els['private-notes'].value,'Private fixture notes never shared','Ending request does not prematurely erase scratchpad');
 side.win.emit('pagehide');assert.equal(side.els['private-notes'].value,'');
 const main=fixture('main',raw);await main.init();assert.equal(main.calls[1][0],'main');assert.equal(main.els['shared-text'].textContent,'<img src=x onerror=bad()>');assert.equal(main.els['private-panel'].hidden,true);
 main.els['copy-agenda'].emit('click');await flush();assert.deepEqual(main.clipboard,['Agenda\n\n<img src=x onerror=bad()>']);
 const invalid=fixture('main','{"version":9}');await invalid.init();assert.equal(invalid.els.shared.hidden,true);
 const failed=fixture('side',null,true);await failed.init();failed.els['agenda-title'].value='A';failed.els['agenda-text'].value='B';failed.els['share-consent'].checked=true;failed.els['share-consent'].emit('change');await failed.els.share.emit('click');await failed.els.share.emit('click');assert.equal(failed.calls.filter(c=>c[0]==='start').length,1,'No automatic or ambiguous retry');
 // Staging procedure uses only synthetic SDK and PNG bytes: no network.
 const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'meet-addon-fixture-'));
 try{
  const sdk=path.join(tmp,'sdk.js'),logo=path.join(tmp,'logo.png'),stage=path.join(tmp,'stage'),manifest=path.join(tmp,'manifest.json');
  const bytes=Buffer.from('/* synthetic SDK, not a vendor asset */');fs.writeFileSync(sdk,bytes);fs.writeFileSync(logo,Buffer.concat([Buffer.from('89504e470d0a1a0a','hex'),Buffer.alloc(24)]));
  const digest=crypto.createHash('sha256').update(bytes).digest('hex');
  const run=(hash)=>spawnSync(process.execPath,['deploy/meet-addon/provision-addon.mjs',origin,config.projectNumber,sdk,hash,logo,stage,manifest],{encoding:'utf8'});
  assert.notEqual(run('a'.repeat(64)).status,0,'Reject unreviewed SDK digest');assert.equal(fs.existsSync(stage),false);
  const r=run(digest);assert.equal(r.status,0,r.stderr);const m=JSON.parse(fs.readFileSync(manifest,'utf8'));
  assert.deepEqual(m.addOns.meet.web.addOnOrigins,[origin]);assert.equal(m.addOns.meet.web.supportsScreenSharing,false);assert.equal(m.addOns.meet.web.sidePanelUrl,origin+'/meet-addon/side-panel.html');assert.ok(!('oauthScopes' in m));assert.ok(!fs.existsSync(path.join(stage,'meet-addon','manifest.json')));assert.equal(fs.readFileSync(path.join(stage,'meet-addon','sdk','meet.addons.js'),'utf8'),bytes.toString());assert.notEqual(run(digest).status,0,'Do not overwrite staged output');
 }finally{fs.rmSync(tmp,{recursive:true,force:true});}
 console.log('PASS: isolated Meet shared agenda, explicit consent, scratchpad separation, untrusted state, no replay, private handoff and reviewed staging.');
})().catch(error=>{console.error(error);process.exit(1);});
