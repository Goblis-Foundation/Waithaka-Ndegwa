(() => {
 'use strict';
 // This static client is deployed only on an independent origin. It accepts
 // no cookies, Portal session tokens, document data, or arbitrary endpoints.
 const parentOrigin='https://www.waithakandegwa.com';
 const status=document.getElementById('status'),form=document.getElementById('join-form'),join=document.getElementById('join'),leave=document.getElementById('leave'),name=document.getElementById('display-name'),pass=document.getElementById('passcode'),consent=document.getElementById('consent'),meeting=document.getElementById('meeting');
 let nonce=null,credential=null,client=null,phase='waiting';
 const say=text=>{status.textContent=text;};
 const report=state=>{if(nonce)window.parent.postMessage({type:'wa-room-state',nonce,state},parentOrigin);};
 const release=()=>{credential=null;pass.value='';name.value='';consent.checked=false;};
 async function stop(){
  if(phase==='closed')return;phase='closed';release();join.disabled=true;leave.disabled=true;form.hidden=true;
  if(client){try{await client.leaveMeeting();say('The SDK reports the leave operation completed.');report('left');}catch(_){say('Leave operation was not confirmed. Close the local client.');report('failed');}}
  else say('Room closed before joining.');
 }
 // The SDK and its vendor files are provisioned from the exact pinned
 // release on the isolated host. No Portal-origin code or unpinned URLs.
 const sdkFiles=['react.min.js','react-dom.min.js','redux.min.js','redux-thunk.min.js','lodash.min.js','zoom-meeting-embedded-6.10.5.min.js'];
 function loadScript(file){return new Promise((resolve,reject)=>{const s=document.createElement('script');const timeout=setTimeout(()=>{s.remove();reject(new Error('SDK load timed out'));},15000);s.src='./sdk/'+file;s.onload=()=>{clearTimeout(timeout);resolve();};s.onerror=()=>{clearTimeout(timeout);reject(new Error('SDK asset unavailable'));};document.head.append(s);});}
 window.addEventListener('message',event=>{
  if(window.parent===window||event.source!==window.parent||event.origin!==parentOrigin||!event.data)return;
  const data=event.data;
  if(data.type==='wa-room-init'&&phase==='waiting'&&typeof data.nonce==='string'&&/^[a-f0-9]{32}$/.test(data.nonce)){
   nonce=data.nonce;phase='handshake';window.parent.postMessage({type:'wa-room-ready',nonce},parentOrigin);say('Awaiting participant authorization.');return;
  }
  if(!nonce||data.nonce!==nonce)return;
  if(data.type==='wa-room-close'){void stop();return;}
  if(data.type==='wa-room-credential'&&phase==='handshake'&&typeof data.meetingNumber==='string'&&/^[1-9][0-9]{8,10}$/.test(data.meetingNumber)&&typeof data.signature==='string'&&data.signature.length<=4096&&/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/.test(data.signature)&&Number.isSafeInteger(data.expires)&&data.expires>Math.floor(Date.now()/1000)){
   credential={meetingNumber:data.meetingNumber,signature:data.signature,expires:data.expires};phase='ready';meeting.textContent='Approved internal meeting: '+credential.meetingNumber;form.hidden=false;say('Review the meeting details and explicitly join.');return;
  }
 });
 form.addEventListener('submit',event=>event.preventDefault());
 join.addEventListener('click',async()=>{
  if(phase!=='ready'||!credential||!form.reportValidity()||!name.value.trim()||!consent.checked)return;
  if(credential.expires<=Math.floor(Date.now()/1000)){release();phase='failed';form.hidden=true;say('Authorization expired. Return to the Portal and reload.');report('failed');return;}
  phase='joining';join.disabled=true;name.disabled=true;pass.disabled=true;consent.disabled=true;leave.hidden=false;
  const request={signature:credential.signature,meetingNumber:credential.meetingNumber,userName:name.value.trim(),password:pass.value};
  release();report('joining');say('Loading the approved Zoom SDK. Use Zoom’s device controls.');
  try{
   for(const file of sdkFiles){if(phase==='closed')return;await loadScript(file);}
   if(phase==='closed')return;
   if(typeof window.ZoomMtgEmbedded?.createClient!=='function')throw new Error('Unsupported SDK');
   client=window.ZoomMtgEmbedded.createClient();
   await client.init({zoomAppRoot:document.getElementById('zoom-root'),language:'en-US',patchJsMedia:false,assetPath:'https://source.zoom.us/6.10.5/lib/av',leaveOnPageUnload:true});
   if(phase==='closed'){try{await client.leaveMeeting();}catch(_){}return;}
   await client.join(request);
   if(phase==='closed'){try{await client.leaveMeeting();}catch(_){}return;}
   phase='joined';form.hidden=true;report('joined');say('Join request accepted by the SDK. Check Zoom’s meeting and waiting-room status.');
  }catch(_){if(phase!=='closed'){phase='failed';form.hidden=true;report('failed');say('The SDK could not confirm joining. Use the original Zoom client.');}}
  finally{request.signature='';request.password='';request.userName='';}
 });
 leave.addEventListener('click',()=>{void stop();});
 window.addEventListener('pagehide',()=>{release();if(client)try{void client.leaveMeeting();}catch(_){}});
 if(window.parent===window)say('Open this client only through the authorized private Portal.');
})();
