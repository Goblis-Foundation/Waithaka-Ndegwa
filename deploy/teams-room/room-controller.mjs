export function validTeamsDestination(value){
 if(typeof value!=='string'||value.length>1800)return false;
 try{
  const u=new URL(value);
  if(u.protocol!=='https:'||!['teams.microsoft.com','teams.cloud.microsoft'].includes(u.hostname)||u.username||u.password||u.port||u.hash)return false;
  const p=decodeURIComponent(u.pathname);
  if(!/^\/l\/meetup-join\/19:meeting_[A-Za-z0-9_-]{1,500}@thread\.v2\/0$/.test(p)||!u.search.startsWith('?context=')||u.search.includes('&'))return false;
  const ctx=JSON.parse(decodeURIComponent(u.search.slice(9)));
  return ctx&&Object.keys(ctx).length===2&&['Tid','Oid'].every(key=>typeof ctx[key]==='string'&&/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/.test(ctx[key]));
 }catch(_){return false;}
}
export function createTeamsRoom(win,doc,loadSdk){
 const origin='https://www.waithakandegwa.com',el=id=>doc.getElementById(id);
 const status=el('status'),review=el('review'),destination=el('destination'),name=el('display-name'),joinConsent=el('join-consent'),join=el('join'),leave=el('leave'),controls=el('controls'),notices=el('notices'),recordConsent=el('recording-consent'),grant=el('grant'),mic=el('mic'),camera=el('camera'),media=el('media-status'),videos=el('videos');
 let nonce=null,credential=null,session=null,phase='waiting',expiryTimer=null,view=null,ack=null,seenSignature=null,busy=false;
 const say=text=>{status.textContent=text;};
 const report=state=>{if(nonce)win.parent.postMessage({type:'wa-room-state',nonce,state},origin);};
 function release(){if(credential)credential.guestToken='';credential=null;name.value='';joinConsent.checked=false;}
 function stop(message='Local client closed. Provider departure not independently verified.'){
  if(phase==='closed')return;phase='closed';clearTimeout(expiryTimer);release();recordConsent.checked=false;
  controls.hidden=true;review.hidden=true;join.disabled=true;leave.disabled=true;
  const old=session;session=null;if(old)Promise.resolve(old.close()).catch(()=>{});
  say(message);report('closed');
 }
 function signature(v){return JSON.stringify([v.recording,v.transcription,v.required]);}
 function permitted(v){return v.state==='Connected'&&typeof v.required==='boolean'&&!v.required&&typeof v.recording==='boolean'&&typeof v.transcription==='boolean'&&(!(v.recording||v.transcription)||ack===signature(v));}
 function sync(v){
  if(phase==='closed')return;
  view=v;const known=v.state==='Connected'&&typeof v.recording==='boolean'&&typeof v.transcription==='boolean'&&typeof v.required==='boolean';
  const sig=signature(v);
  if(seenSignature!==sig){seenSignature=sig;if(ack!==sig)ack=null;recordConsent.checked=false;}
  notices.textContent=known?'Recording: '+(v.recording?'ACTIVE':'not reported active')+' · Transcription: '+(v.transcription?'ACTIVE':'not reported active')+(v.required?' · Teams requires explicit consent.':''):'Recording and transcription status unknown; outbound media disabled.';
  say('Teams: '+v.state);
  const needs=known&&(v.required||((v.recording||v.transcription)&&ack!==sig));
  const can=known&&!needs&&!busy;
  grant.disabled=!known||!needs||busy;
  mic.disabled=(!can&&v.muted!==false)||busy;camera.disabled=(!can&&!v.camera)||busy;
  mic.textContent=v.muted===false?'Mute microphone':'Unmute microphone';camera.textContent=v.camera?'Stop camera':'Start camera';
  media.textContent=can?'Use the controls to choose whether to transmit audio or video.':'Outbound media disabled unless current status and consent permit it.';
  if((!known||needs)&&(v.muted===false||v.camera)&&session)void session.quiet().catch(()=>stop('Media could not be stopped safely. Use native Teams.'));
  if(v.state==='Disconnected')stop('Teams reports disconnection. Provider billing remains separate.');
 }
 win.addEventListener('message',event=>{
  if(win.parent===win||event.source!==win.parent||event.origin!==origin||!event.data)return;
  const d=event.data;
  if(d.type==='wa-room-init'&&phase==='waiting'&&typeof d.nonce==='string'&&/^[a-f0-9]{32}$/.test(d.nonce)){nonce=d.nonce;phase='handshake';win.parent.postMessage({type:'wa-room-ready',nonce},origin);return;}
  if(!nonce||d.nonce!==nonce)return;
  if(d.type==='wa-room-close'){stop();return;}
  if(d.type==='wa-room-credential'&&phase==='handshake'&&d.provider==='teams'&&validTeamsDestination(d.destination)&&typeof d.guestToken==='string'&&d.guestToken.length<=8192&&/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/.test(d.guestToken)&&Number.isSafeInteger(d.expires)&&d.expires>Math.floor(Date.now()/1000)){
   credential={destination:d.destination,guestToken:d.guestToken,expires:d.expires};phase='ready';review.hidden=false;
   destination.textContent='Approved Teams destination: '+d.destination;say('Review the exact meeting. Joining will start muted with camera off.');
  }
 });
 join.addEventListener('click',async()=>{
  if(phase!=='ready'||!credential||!joinConsent.checked||!name.value.trim()||name.value.trim().length>80)return;
  if(credential.expires<=Math.floor(Date.now()/1000)){stop('Authorization expired. Use native Teams.');return;}
  phase='joining';join.disabled=true;leave.hidden=false;const exact=credential,displayName=name.value.trim();
  report('joining');say('Joining with microphone muted and camera off.');
  expiryTimer=setTimeout(()=>stop('Local token lifetime reached. Return to native Teams; no automatic renewal.'),Math.max(0,(exact.expires-Math.floor(Date.now()/1000))*1000));
  try{
   const adapter=await loadSdk();if(phase==='closed')return;
   const next=await adapter.joinTeams({token:exact.guestToken,destination:exact.destination,displayName,videos,onState:sync});
   if(phase==='closed'){await next.close();return;}
   session=next;phase='joined';release();review.hidden=true;controls.hidden=false;sync(next.snapshot());report('joined');
  }catch(_){if(phase!=='closed'){stop('Teams could not confirm joining or required notice support. Use native Teams.');report('failed');}}
  finally{exact.guestToken='';}
 });
 async function act(fn){
  if(!session||busy||phase==='closed'||!view)return;
  busy=true;sync(session.snapshot());
  try{await fn();}catch(_){media.textContent='Provider action was not confirmed; review notices before another attempt.';}
  finally{busy=false;if(session&&phase!=='closed')sync(session.snapshot());}
 }
 grant.addEventListener('click',()=>{if(grant.disabled||!recordConsent.checked||!session)return;const expected=signature(view);void act(async()=>{
  const before=session.snapshot();if(!recordConsent.checked||signature(before)!==expected||before.state!=='Connected'||typeof before.required!=='boolean'||typeof before.recording!=='boolean'||typeof before.transcription!=='boolean')return;
  if(before.required)await session.grantConsent();
  const after=session.snapshot();if(!after.required&&after.recording===before.recording&&after.transcription===before.transcription)ack=signature(after);
  recordConsent.checked=false;
 });});
 mic.addEventListener('click',()=>{if(mic.disabled||!session)return;void act(async()=>{const v=session.snapshot();if(v.muted===false)await session.mute();else if(permitted(v))await session.unmute();});});
 camera.addEventListener('click',()=>{if(camera.disabled||!session)return;void act(async()=>{const v=session.snapshot();if(v.camera)await session.stopCamera();else if(permitted(v))await session.startCamera(permitted);});});
 leave.addEventListener('click',()=>stop());win.addEventListener('pagehide',()=>stop());
 if(win.parent===win)say('Open this client through the authorized private Portal.');
}
