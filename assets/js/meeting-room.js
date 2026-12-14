(() => {
 'use strict';
 const root=document.querySelector('[data-meeting-room]');if(!root)return;
 const form=root.querySelector('[data-room-form]'),open=root.querySelector('[data-room-open]'),close=root.querySelector('[data-room-close]'),status=root.querySelector('[data-room-status]'),mount=root.querySelector('[data-room-frame]');
 const provider=root.dataset.roomProvider||'zoom';if(!['zoom','webex','teams'].includes(provider))return;
 const webex=provider==='webex',teams=provider==='teams',bearer=webex||teams;
 const origin=root.dataset.roomOrigin,endpoint=new URL(root.dataset.signatureEndpoint,location.href);
 if(!window.isSecureContext||endpoint.origin!==location.origin||!/^https:\/\/[a-z0-9.-]+$/.test(origin)||origin===location.origin){status.textContent='Secure isolated meeting client unavailable.';return;}
 let frame=null,nonce=null,number=null,phase='idle',timer=null;
 const say=text=>{status.textContent=text;};
 function dispose(message){
  clearTimeout(timer);phase='closed';
  if(frame){try{frame.contentWindow?.postMessage({type:'wa-room-close',nonce},origin);}catch(_){}frame.remove();frame=null;}
  nonce=null;number=null;open.disabled=true;close.disabled=true;say(message);
 }
 function start(){
  if(phase!=='idle'||!form.reportValidity()||form.elements.confirm.checked!==true)return;
  number=form.elements.meeting_number.value;
  if(teams?typeof number!=='string'||number.length>1800||!/^https:\/\/(teams\.microsoft\.com|teams\.cloud\.microsoft)\/l\/meetup-join\//.test(number):webex?typeof number!=='string'||number.length>512||!/^https:\/\/[a-z0-9-]+\.webex\.com\//.test(number):!/^[1-9][0-9]{8,10}$/.test(number))return;
  nonce=Array.from(crypto.getRandomValues(new Uint8Array(16)),v=>v.toString(16).padStart(2,'0')).join('');
  form.elements.meeting_number.disabled=true;form.elements.confirm.disabled=true;open.disabled=true;close.disabled=false;phase='loading';
  frame=document.createElement('iframe');frame.title='Isolated '+(teams?'Teams':webex?'Webex':'Zoom')+' participant meeting client';
  frame.setAttribute('sandbox','allow-scripts allow-same-origin allow-forms');
  frame.setAttribute('allow','camera '+origin+'; microphone '+origin+'; fullscreen '+origin);
  frame.setAttribute('referrerpolicy','no-referrer');frame.setAttribute('allowfullscreen','');
  frame.style.width='100%';frame.style.height='min(75vh,780px)';frame.style.minHeight='500px';frame.style.border='0';
  frame.addEventListener('load',()=>{
   if(phase!=='loading'){dispose('The isolated client navigated. Reload before opening another meeting.');return;}
   frame.contentWindow.postMessage({type:'wa-room-init',nonce},origin);
  });
  frame.src=origin+'/'+provider+'-room/';mount.append(frame);
  say('Opening the approved isolated client. No meeting has been joined.');
  timer=setTimeout(()=>dispose('Isolated client did not complete its handshake. Use the original provider or reload.'),20000);
 }
 window.addEventListener('message',async event=>{
  if(!frame||event.origin!==origin||event.source!==frame.contentWindow||!event.data||event.data.nonce!==nonce)return;
  const type=event.data.type;
  if(type==='wa-room-ready'&&phase==='loading'){
   phase='authorizing';clearTimeout(timer);
   const exactFrame=frame,exactNonce=nonce,body=new FormData();
   body.set('csrf',form.elements.csrf.value);body.set('request_id',form.elements.request_id.value);body.set('meeting_number',number);body.set('confirm','1');
   timer=setTimeout(()=>dispose('Authorization response was not confirmed. Reload before a new attempt.'),20000);
   try{
    const response=await fetch(endpoint,{method:'POST',body,credentials:'same-origin',cache:'no-store',redirect:'error'});
    const data=await response.json();
    if(phase!=='authorizing'||frame!==exactFrame||nonce!==exactNonce)return;
    if(!response.ok||data.request_id!==form.elements.request_id.value||!Number.isSafeInteger(data.expires)||data.expires<=Math.floor(Date.now()/1000))throw new Error('Invalid authorization');
    if(bearer){if(data.provider!==provider||data.destination!==number||typeof data.guestToken!=='string'||!/^[A-Za-z0-9._+/-]{16,8192}={0,2}$/.test(data.guestToken))throw new Error('Invalid guest authorization');}
    else if(data.meetingNumber!==number||typeof data.signature!=='string'||data.signature.length>4096||!/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/.test(data.signature))throw new Error('Invalid authorization');
    phase='authorized';clearTimeout(timer);
    exactFrame.contentWindow.postMessage(bearer?{type:'wa-room-credential',nonce:exactNonce,provider,destination:number,guestToken:data.guestToken,expires:data.expires}:{type:'wa-room-credential',nonce:exactNonce,meetingNumber:number,signature:data.signature,expires:data.expires},origin);
    delete data.signature;delete data.guestToken;
    say(teams?'Teams participant token delivered. Review the destination and explicitly join in the isolated client.':webex?'Guest authorization delivered to the isolated client. Review the exact destination and open the meeting widget there.':'Participant authorization delivered to the isolated client. Enter your display name and meeting passcode there, then explicitly join.');
   }catch(_){if(phase==='authorizing'&&frame===exactFrame)dispose('Authorization was unavailable or unconfirmed. No automatic retry was made.');}
  }else if(type==='wa-room-state'&&phase==='authorized'){
   const labels={joining:'The isolated client is requesting participation.',joined:'The SDK accepted the join request. Waiting room and attendance remain subject to the provider.',widget:'The Webex widget has been mounted. Use its controls to join and leave; attendance is not verified.',left:'The client reports it has left the meeting.',closed:'The local client was closed; departure is not independently verified.',failed:'The embedded client could not confirm its operation. Use the original provider.'};
   if(Object.hasOwn(labels,event.data.state))say(labels[event.data.state]);
  }
 });
 form.addEventListener('submit',event=>event.preventDefault());open.hidden=false;close.hidden=false;close.disabled=true;
 open.addEventListener('click',start);close.addEventListener('click',()=>dispose('Embedded client closed locally. Remote departure and any provider charges are not independently confirmed. Reload before opening another meeting.'));
 window.addEventListener('pagehide',()=>{if(frame)dispose('Local client closed.');});
 say('Choose an approved internal meeting and explicitly authorize the isolated participant client.');
})();
