'use strict';
const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs'),{webcrypto}=require('node:crypto');
const flush=()=>new Promise(resolve=>setImmediate(resolve));
function element(){
 const listeners={};return {listeners,hidden:false,disabled:false,value:'',checked:false,dataset:{},style:{},textContent:'',attributes:{},addEventListener(type,fn){listeners[type]=fn;},emit(type,event={}){return listeners[type]?.(event);},setAttribute(k,v){this.attributes[k]=v;},reportValidity(){return true;},remove(){this.removed=true;}};
}
(async()=>{
 const origin='https://webex-room.example.net',portal='https://www.waithakandegwa.com',dest='https://fixture.webex.com/meet/fixture-owner',token='fixture-dedicated-guest-token';
 const frame=element(),root=element(),form=element(),open=element(),close=element(),status=element(),mount=element(),host=element(),messages=[],requests=[];
 frame.contentWindow={postMessage(data,target){messages.push({data,target});}};mount.append=child=>assert.equal(child,frame);
 root.dataset={roomProvider:'webex',roomOrigin:origin,signatureEndpoint:portal+'/portal/meetings/room/webex-token'};
 form.elements={confirm:{checked:false},meeting_number:{value:dest},csrf:{value:'fixture-csrf'},request_id:{value:'a'.repeat(32)}};
 root.querySelector=s=>({'[data-room-form]':form,'[data-room-open]':open,'[data-room-close]':close,'[data-room-status]':status,'[data-room-frame]':mount}[s]);
 host.isSecureContext=true;
 class Body{constructor(){this.fields={};}set(k,v){this.fields[k]=v;}}
 const ctx={document:{querySelector:()=>root,createElement:()=>frame},window:host,location:{href:portal+'/portal/meetings/room?provider=webex',origin:portal},URL,crypto:webcrypto,FormData:Body,Date,setTimeout:()=>1,clearTimeout:()=>{},fetch:async(endpoint,opts)=>{requests.push({endpoint:String(endpoint),opts});return {ok:true,json:async()=>({provider:'webex',destination:dest,guestToken:token,expires:Math.floor(Date.now()/1000)+1800,request_id:'a'.repeat(32)})};}};
 vm.runInNewContext(fs.readFileSync('assets/js/meeting-room.js','utf8'),ctx);
 open.emit('click');assert.equal(frame.src,undefined);form.elements.confirm.checked=true;open.emit('click');assert.equal(frame.src,origin+'/webex-room/');
 frame.emit('load');const nonce=messages[0].data.nonce;
 const ready={type:'wa-room-ready',nonce};
 await host.emit('message',{origin:'https://evil.invalid',source:frame.contentWindow,data:ready});
 await host.emit('message',{origin,source:{},data:ready});assert.equal(requests.length,0);
 await host.emit('message',{origin,source:frame.contentWindow,data:ready});assert.equal(requests.length,1);
 assert.equal(requests[0].opts.body.fields.meeting_number,dest);assert.equal(requests[0].opts.body.fields.confirm,'1');
 assert.equal(messages[1].target,origin);assert.equal(messages[1].data.provider,'webex');assert.equal(messages[1].data.guestToken,token);
 await host.emit('message',{origin,source:frame.contentWindow,data:ready});assert.equal(requests.length,1);
 const runner=element(),els={},parentMessages=[],mounted=[],closed=[];
 for(const id of ['status','review','destination','consent','open','close','widget'])els[id]=element();
 runner.parent={postMessage(data,target){parentMessages.push({data,target});}};
 const {createWebexRoom}=await import('../deploy/webex-room/room-controller.mjs');
 let loads=0;
 createWebexRoom(runner,{getElementById:id=>els[id]},async()=>{loads++;return {mountWidget(node,credential,destination){mounted.push({node,credential,destination});return ()=>closed.push(true);}};});
 await runner.emit('message',{origin:'https://evil.invalid',source:runner.parent,data:messages[0].data});assert.equal(parentMessages.length,0);
 await runner.emit('message',{origin:portal,source:runner.parent,data:messages[0].data});assert.equal(parentMessages[0].data.type,'wa-room-ready');
 await runner.emit('message',{origin:portal,source:runner.parent,data:{...messages[1].data,destination:'https://evil.invalid/meet/fixture'}});assert.equal(els.destination.textContent,'');
 await runner.emit('message',{origin:portal,source:runner.parent,data:messages[1].data});
 assert.ok(els.destination.textContent.includes(dest));await els.open.emit('click');assert.equal(loads,0);
 els.consent.checked=true;await els.open.emit('click');await flush();assert.equal(loads,1);assert.equal(mounted.length,1);assert.equal(mounted[0].credential,token);assert.equal(mounted[0].destination,dest);
 assert.equal(parentMessages.at(-1).data.state,'widget');assert.ok(!JSON.stringify(parentMessages).includes(token),'Never echo guest bearer to parent');
 await els.open.emit('click');assert.equal(mounted.length,1);
 els.close.emit('click');assert.equal(closed.length,1);assert.equal(parentMessages.at(-1).data.state,'closed');
 close.emit('click');assert.equal(frame.removed,true);
 console.log('PASS: exact isolated Webex origin, two consent steps, guest-only handoff, widget lifecycle and replay rejection.');
})().catch(error=>{console.error(error);process.exitCode=1;});
