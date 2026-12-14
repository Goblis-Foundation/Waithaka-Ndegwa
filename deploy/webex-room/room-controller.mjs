export function createWebexRoom(win,doc,loadWidget){
 const origin='https://www.waithakandegwa.com';
 const status=doc.getElementById('status'),review=doc.getElementById('review'),destination=doc.getElementById('destination'),consent=doc.getElementById('consent'),open=doc.getElementById('open'),close=doc.getElementById('close'),root=doc.getElementById('widget');
 let nonce=null,credential=null,phase='waiting',dispose=null;
 const say=text=>{status.textContent=text;};
 const report=state=>{if(nonce)win.parent.postMessage({type:'wa-room-state',nonce,state},origin);};
 function release(){if(credential)credential.guestToken='';credential=null;}
 function stop(){
  if(phase==='closed')return;phase='closed';release();review.hidden=true;open.disabled=true;close.disabled=true;
  try{if(dispose)dispose();}catch(_){}dispose=null;
  say('Local widget closed. Provider departure and guest token expiry remain separate.');report('closed');
 }
 function validDestination(value){
  if(typeof value!=='string'||value.length>512)return false;
  try{
   const u=new URL(value);
   return u.protocol==='https:'&&/^[a-z0-9](?:[a-z0-9-]{0,62})\.webex\.com$/.test(u.hostname)&&!u.username&&!u.password&&!u.port&&!u.hash&&
     ((/^\/(?:meet|join)\/[A-Za-z0-9._-]{1,100}$/.test(u.pathname)&&!u.pathname.includes('..')&&!u.search)||(u.pathname==='/j.php'&&/^\?MTID=m[a-fA-F0-9]{32}$/.test(u.search)));
  }catch(_){return false;}
 }
 win.addEventListener('message',event=>{
  if(win.parent===win||event.source!==win.parent||event.origin!==origin||!event.data)return;
  const data=event.data;
  if(data.type==='wa-room-init'&&phase==='waiting'&&typeof data.nonce==='string'&&/^[a-f0-9]{32}$/.test(data.nonce)){
   nonce=data.nonce;phase='handshake';win.parent.postMessage({type:'wa-room-ready',nonce},origin);return;
  }
  if(!nonce||data.nonce!==nonce)return;
  if(data.type==='wa-room-close'){stop();return;}
  if(data.type==='wa-room-credential'&&phase==='handshake'&&data.provider==='webex'&&validDestination(data.destination)&&typeof data.guestToken==='string'&&/^[A-Za-z0-9._+/-]{16,8192}={0,2}$/.test(data.guestToken)&&Number.isSafeInteger(data.expires)&&data.expires>Math.floor(Date.now()/1000)){
   credential={destination:data.destination,guestToken:data.guestToken,expires:data.expires};
   phase='ready';destination.textContent='Approved Webex destination: '+credential.destination;review.hidden=false;say('Review the destination before opening the meeting widget.');return;
  }
 });
 open.addEventListener('click',async()=>{
  if(phase!=='ready'||!credential||!consent.checked)return;
  if(credential.expires<=Math.floor(Date.now()/1000)){release();phase='failed';review.hidden=true;report('failed');say('Guest authorization expired. Use native Webex or return to the Portal.');return;}
  phase='loading';open.disabled=true;close.hidden=false;say('Loading the reviewed local Webex widget.');
  const exact=credential;
  try{
   const adapter=await loadWidget();
   if(phase==='closed')return;
   if(exact.expires<=Math.floor(Date.now()/1000))throw new Error('Expired');
   dispose=adapter.mountWidget(root,exact.guestToken,exact.destination);
   release();phase='mounted';review.hidden=true;report('widget');say('Widget loaded. Use Webex controls to join and leave.');
  }catch(_){if(phase!=='closed'){phase='failed';release();review.hidden=true;report('failed');say('Webex widget could not be opened. Use the original provider.');}}
  finally{exact.guestToken='';}
 });
 close.addEventListener('click',stop);win.addEventListener('pagehide',stop);
 if(win.parent===win)say('Open this client through the authorized private Portal.');
}
