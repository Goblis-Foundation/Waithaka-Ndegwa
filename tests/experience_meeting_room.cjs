'use strict';
const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs'),{webcrypto}=require('node:crypto');
const flush=()=>new Promise(resolve=>setImmediate(resolve));
function element(){
 const listeners={};return {listeners,hidden:false,disabled:false,value:'',checked:false,dataset:{},style:{},textContent:'',attributes:{},addEventListener(type,fn){listeners[type]=fn;},emit(type,event={}){return listeners[type]?.(event);},setAttribute(k,v){this.attributes[k]=v;},reportValidity(){return true;},remove(){this.removed=true;}};
}
(async()=>{
 const origin='https://isolated-meeting.example.net',portal='https://www.waithakandegwa.com',frame=element(),root=element(),form=element(),open=element(),close=element(),status=element(),mount=element(),host=element(),messages=[],requests=[];
 frame.contentWindow={postMessage(data,target){messages.push({data,target});}};
 mount.append=child=>{assert.equal(child,frame);};
 root.dataset={roomOrigin:origin,signatureEndpoint:portal+'/portal/meetings/room/signature'};
 form.elements={confirm:{checked:false},meeting_number:{value:'12345678901'},csrf:{value:'fixture-csrf'},request_id:{value:'a'.repeat(32)}};
 root.querySelector=s=>({'[data-room-form]':form,'[data-room-open]':open,'[data-room-close]':close,'[data-room-status]':status,'[data-room-frame]':mount}[s]);
 const doc={querySelector:()=>root,createElement:type=>{assert.equal(type,'iframe');return frame;}};
 host.isSecureContext=true;
 class Body{constructor(){this.fields={};}set(k,v){this.fields[k]=v;}}
 const ctx={document:doc,window:host,location:{href:portal+'/portal/meetings/room',origin:portal},URL,crypto:webcrypto,FormData:Body,Date,setTimeout:()=>1,clearTimeout:()=>{},fetch:async(endpoint,opts)=>{requests.push({endpoint:String(endpoint),opts});return {ok:true,json:async()=>({meetingNumber:'12345678901',signature:'fixture.jwt.signature',expires:Math.floor(Date.now()/1000)+1800,request_id:'a'.repeat(32)})};}};
 vm.runInNewContext(fs.readFileSync('assets/js/meeting-room.js','utf8'),ctx);
 assert.equal(requests.length,0);assert.equal(frame.src,undefined,'No frame loads on render');
 open.emit('click');assert.equal(frame.src,undefined,'No frame before explicit consent');
 form.elements.confirm.checked=true;open.emit('click');assert.equal(frame.src,origin+'/zoom-room/');assert.equal(frame.attributes.referrerpolicy,'no-referrer');assert.ok(!frame.attributes.sandbox.includes('allow-top-navigation'));
 frame.emit('load');const nonce=messages[0].data.nonce;
 assert.equal(messages[0].target,origin);assert.equal(messages[0].data.type,'wa-room-init');
 const ready={type:'wa-room-ready',nonce};
 await host.emit('message',{origin:'https://evil.invalid',source:frame.contentWindow,data:ready});
 await host.emit('message',{origin,source:{},data:ready});await host.emit('message',{origin,source:frame.contentWindow,data:{...ready,nonce:'b'.repeat(32)}});
 assert.equal(requests.length,0,'Wrong origin, source or nonce cannot mint a token');
 await host.emit('message',{origin,source:frame.contentWindow,data:ready});
 assert.equal(requests.length,1);assert.equal(requests[0].opts.body.fields.confirm,'1');assert.equal(requests[0].opts.body.fields.meeting_number,'12345678901');
 assert.equal(messages[1].target,origin);assert.equal(messages[1].data.signature,'fixture.jwt.signature');
 await host.emit('message',{origin,source:frame.contentWindow,data:ready});assert.equal(requests.length,1,'No handshake replay');
 close.emit('click');assert.equal(frame.removed,true);assert.equal(messages.at(-1).data.type,'wa-room-close');
 // Isolated runner. Only a synthetic SDK is supplied; no network or device.
 const runner=element(),parentMessages=[],loaded=[],joins=[],leaves=[];const elements={};
 for(const id of ['status','join-form','join','leave','display-name','passcode','consent','meeting','zoom-root'])elements[id]=element();
 runner.parent={postMessage(data,target){parentMessages.push({data,target});}};
 runner.ZoomMtgEmbedded={createClient(){return {init:async args=>assert.equal(args.assetPath,'https://source.zoom.us/6.10.5/lib/av'),join:async args=>joins.push({...args}),leaveMeeting:async()=>leaves.push(true)};}};
 const runnerDoc={getElementById:id=>elements[id],createElement:()=>element(),head:{append(script){loaded.push(script.src);script.onload();}}};
 vm.runInNewContext(fs.readFileSync('deploy/zoom-room/room.js','utf8'),{document:runnerDoc,window:runner,Date,setTimeout:()=>1,clearTimeout:()=>{}});
 await runner.emit('message',{origin:'https://evil.invalid',source:runner.parent,data:{type:'wa-room-init',nonce}});
 assert.equal(parentMessages.length,0);
 await runner.emit('message',{origin:portal,source:runner.parent,data:{type:'wa-room-init',nonce}});
 assert.equal(parentMessages[0].target,portal);assert.equal(parentMessages[0].data.type,'wa-room-ready');
 const credential={type:'wa-room-credential',nonce,meetingNumber:'12345678901',signature:'fixture.jwt.signature',expires:Math.floor(Date.now()/1000)+1800};
 await runner.emit('message',{origin:portal,source:{},data:credential});assert.equal(elements.meeting.textContent,'');
 await runner.emit('message',{origin:portal,source:runner.parent,data:credential});
 elements['display-name'].value='Synthetic attendee';elements.passcode.value='synthetic-passcode';
 await elements.join.emit('click');assert.equal(loaded.length,0,'No SDK loading before second explicit consent');
 elements.consent.checked=true;await elements.join.emit('click');await flush();
 assert.equal(loaded.length,6);assert.equal(joins.length,1);assert.equal(joins[0].meetingNumber,'12345678901');assert.equal(joins[0].signature,'fixture.jwt.signature');assert.equal(elements.passcode.value,'');assert.equal(elements['display-name'].value,'');
 assert.ok(!JSON.stringify(parentMessages).includes('synthetic-passcode')&&!JSON.stringify(parentMessages).includes('fixture.jwt.signature'),'The runner does not echo credentials to the parent');
 await elements.join.emit('click');assert.equal(joins.length,1,'No repeated join');
 await elements.leave.emit('click');await flush();assert.equal(leaves.length,1);assert.equal(parentMessages.at(-1).data.state,'left');
 console.log('PASS: isolated meeting room parent/child consent, strict handshake, exact credential transfer, replay rejection, synthetic SDK join and leave.');
})().catch(error=>{console.error(error);process.exitCode=1;});
