const MAX_STATE=3800;
function clean(value,limit){
 if(typeof value!=='string'||value.length>limit||!value.trim()||/[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f]/.test(value))throw new Error('Invalid text');
 return value.trim();
}
export function agendaState(title,agenda){
 const data=JSON.stringify({version:1,kind:'agenda',title:clean(title,120),agenda:clean(agenda,1600)});
 if(data.length>MAX_STATE)throw new Error('Agenda exceeds safe sharing size');
 return data;
}
export function readAgenda(raw){
 if(typeof raw!=='string'||raw.length>MAX_STATE)throw new Error('Invalid agenda state');
 const data=JSON.parse(raw);
 if(!data||Array.isArray(data)||typeof data!=='object'||Object.keys(data).length!==4||data.version!==1||data.kind!=='agenda')throw new Error('Unsupported agenda state');
 return {title:clean(data.title,120),agenda:clean(data.agenda,1600)};
}
export function meetConfig(value,origin){
 if(!value||typeof value.projectNumber!=='string'||!/^[1-9][0-9]{5,15}$/.test(value.projectNumber)||value.origin!==origin)throw new Error('Deployment not configured');
 const u=new URL(origin);
 if(u.protocol!=='https:'||u.origin!==origin||u.port||u.username||u.password||/(^|\.)waithakandegwa\.com$/.test(u.hostname))throw new Error('Separate HTTPS add-on origin required');
 return {projectNumber:value.projectNumber,origin};
}
export async function createMeetAddon(win,doc,config,meet){
 const el=id=>doc.getElementById(id),status=el('status'),copyStatus=el('copy-status'),close=el('close'),end=el('end'),shared=el('shared'),title=el('shared-title'),text=el('shared-text'),frame=doc.body.dataset.frame;
 let client=null,phase='loading',current=null,localClosed=false;
 const say=value=>{status.textContent=value;};
 function erase(){
  localClosed=true;phase='closed';current=null;
  for(const id of ['private-notes','agenda-title','agenda-text']){const item=el(id);if(item)item.value='';}
  if(el('share-consent'))el('share-consent').checked=false;
  title.textContent='';text.textContent='';
  shared.hidden=true;
  for(const id of ['share-panel','private-panel','close','end']){const item=el(id);if(item)item.hidden=true;}
 }
 async function copy(value,field){
  if(!value||localClosed)return;
  try{
   if(!win.navigator?.clipboard?.writeText)throw new Error('Clipboard unavailable');
   await win.navigator.clipboard.writeText(value);
   copyStatus.textContent='Copied. Review before pasting or sharing elsewhere.';
  }catch(_){
   if(field&&typeof field.select==='function'){field.focus();field.select();copyStatus.textContent='Clipboard access unavailable. Use your device copy command on the selected text.';}
   else copyStatus.textContent='Clipboard unavailable. Select the displayed agenda and copy it manually.';
  }
 }
 function display(agenda){current=agenda;title.textContent=agenda.title;text.textContent=agenda.agenda;shared.hidden=false;if(end)end.hidden=false;}
 win.addEventListener('pagehide',erase);
 if(win.parent===win||!['side','main'].includes(frame)){say('Open this installed add-on inside Google Meet.');return;}
 try{
  const cfg=meetConfig(config,win.location.origin);
  const session=await meet.addon.createAddonSession({cloudProjectNumber:cfg.projectNumber});
  if(localClosed)return;
  client=frame==='side'?await session.createSidePanelClient():await session.createMainStageClient();
  if(localClosed)return;
  // Get only the activity starting state, not participant/meeting identity,
  // private Portal records or media. Treat received state as untrusted text.
  let existing=null;
  try{existing=await client.getActivityStartingState();}catch(error){if(error?.errorType!=='NoActivityFound')throw error;}
  if(localClosed)return;
  if(existing?.additionalData){display(readAgenda(existing.additionalData));phase='active';say('Shared agenda available.');}
  else if(frame==='main'){say('No valid shared agenda is available. Return to the Meet side panel.');phase='unavailable';}
  else{phase='ready';say('Ready. Nothing is shared until you confirm and start an activity.');}
  close.hidden=false;
  close.addEventListener('click',async()=>{
   if(localClosed||phase==='starting'||phase==='ending')return;
   if(phase==='active'){say('A shared activity is ongoing. Copy your personal notes before ending it or use Meet controls.');return;}
   close.disabled=true;
   try{await client.closeAddon();erase();}catch(_){say('Close was not confirmed. Use Meet controls to close the add-on.');close.disabled=false;}
  });
  end?.addEventListener('click',async()=>{
   if(localClosed||phase!=='active')return;
   phase='ending';end.disabled=true;
   try{await client.endActivity();if(!localClosed){phase='ended';current=null;shared.hidden=true;title.textContent='';text.textContent='';say('Meet accepted the end request. Copy personal notes before closing.');}}catch(_){phase='active';end.disabled=false;say('Ending was not confirmed. Only the activity initiator may end it. Use Meet controls.');}
  });
  if(frame==='main'){
   el('copy-agenda')?.addEventListener('click',()=>{if(current)void copy(current.title+'\n\n'+current.agenda);});
   return;
  }
  const inputTitle=el('agenda-title'),inputAgenda=el('agenda-text'),consent=el('share-consent'),share=el('share'),notes=el('private-notes');
  el('private-panel').hidden=false;el('share-panel').hidden=phase!=='ready';
  el('copy').addEventListener('click',()=>{void copy(notes.value,notes);});
  function refresh(){try{agendaState(inputTitle.value,inputAgenda.value);share.disabled=phase!=='ready'||!consent.checked;}catch(_){share.disabled=true;}}
  for(const field of [inputTitle,inputAgenda])field.addEventListener('input',()=>{consent.checked=false;refresh();});
  consent.addEventListener('change',refresh);
  share.addEventListener('click',async()=>{
   if(localClosed||phase!=='ready'||!consent.checked||share.disabled)return;
   let exact;try{exact=agendaState(inputTitle.value,inputAgenda.value);}catch(_){refresh();return;}
   phase='starting';share.disabled=true;consent.disabled=true;inputTitle.disabled=true;inputAgenda.disabled=true;
   say('Requesting the shared Meet activity. This may notify participants.');
   try{
    await client.startActivity({mainStageUrl:cfg.origin+'/meet-addon/main-stage.html',additionalData:exact});
    if(localClosed)return;
    display(readAgenda(exact));phase='active';el('share-panel').hidden=true;
    say('Meet accepted the activity request. Participant viewing is not independently verified.');
   }catch(_){
    if(localClosed)return;
    phase='unconfirmed';say('Activity start was not confirmed. No automatic retry; check Meet before reopening.');
   }
  });
  refresh();
 }catch(_){if(!localClosed){phase='unavailable';say('Meet add-on could not initialize or validate the shared agenda. Use the native meeting and private Portal workbench.');}}
}
