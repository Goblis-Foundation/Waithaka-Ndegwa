import {CallClient,Features,LocalVideoStream,VideoStreamRenderer} from '@azure/communication-calling';
import {AzureCommunicationTokenCredential} from '@azure/communication-common';

export async function joinTeams({token,destination,displayName,videos,onState}){
 const credential=new AzureCommunicationTokenCredential(token);
 const client=new CallClient();let agent=null,call=null,recording=null,transcription=null,local=null,closed=false,quieting=false,timer=null;
 const subscriptions=[],participants=new Map(),streams=new Map();
 function listen(obj,event,fn){obj.on(event,fn);subscriptions.push(()=>obj.off(event,fn));}
 const snapshot=()=>{
  if(closed||!call)return {state:'Disconnected',recording:null,transcription:null,required:null,muted:true,camera:false};
  const r=recording?.isRecordingActive,t=transcription?.isTranscriptionActive,rc=recording?.isTeamsConsentRequired,tc=transcription?.isTeamsConsentRequired;
  return {state:call.state,recording:typeof r==='boolean'?r:null,transcription:typeof t==='boolean'?t:null,required:typeof rc==='boolean'&&typeof tc==='boolean'?(rc||tc):null,muted:call.isMuted,camera:call.isLocalVideoStarted===true||!!local};
 };
 function sync(){if(!closed)onState(snapshot());}
 async function stopCamera(){const stream=local;local=null;if(stream&&call)await call.stopVideo(stream);}
 async function quiet(){if(quieting||closed||!call)return;quieting=true;try{await call.mute();await stopCamera();}finally{quieting=false;sync();}}
 function removeStream(stream){const r=streams.get(stream);if(!r)return;streams.delete(stream);try{stream.off('isAvailableChanged',r.changed);}catch(_){}try{r.view?.dispose();r.renderer?.dispose();}catch(_){}r.node?.remove();}
 function addStream(stream){
  if(streams.has(stream)||streams.size>=12)return;
  const row={renderer:null,view:null,node:null,loading:false,changed:null};
  async function update(){
   if(closed||!streams.has(stream))return;
   if(!stream.isAvailable){try{row.view?.dispose();row.renderer?.dispose();}catch(_){}row.view=null;row.renderer=null;row.node?.remove();row.node=null;return;}
   if(row.loading||row.renderer)return;
   row.loading=true;
   try{
    const renderer=new VideoStreamRenderer(stream);row.renderer=renderer;
    const view=await renderer.createView();
    if(closed||!streams.has(stream)||!stream.isAvailable||row.renderer!==renderer){view.dispose();renderer.dispose();return;}
    row.view=view;row.node=document.createElement('div');row.node.append(view.target);videos.append(row.node);
   }catch(_){try{row.renderer?.dispose();}catch(_){}row.renderer=null;}
   finally{row.loading=false;}
  }
  row.changed=()=>{void update();};streams.set(stream,row);stream.on('isAvailableChanged',row.changed);row.changed();
 }
 function removeParticipant(p){const fn=participants.get(p);if(fn){try{p.off('videoStreamsUpdated',fn);}catch(_){}participants.delete(p);}for(const stream of p.videoStreams||[])removeStream(stream);}
 function addParticipant(p){if(participants.has(p)||participants.size>=40)return;const fn=e=>{for(const stream of e.removed||[])removeStream(stream);for(const stream of e.added||[])addStream(stream);};participants.set(p,fn);p.on('videoStreamsUpdated',fn);for(const stream of p.videoStreams||[])addStream(stream);}
 async function close(){
  if(closed)return;closed=true;clearInterval(timer);for(const fn of subscriptions.splice(0))try{fn();}catch(_){}
  for(const p of [...participants.keys()])removeParticipant(p);for(const s of [...streams.keys()])removeStream(s);
  try{if(call)await call.hangUp({forEveryone:false});}catch(_){}finally{try{await agent?.dispose();}catch(_){}try{credential.dispose();}catch(_){}}
 }
 try{
  agent=await client.createCallAgent(credential,{displayName});
  call=agent.join({meetingLink:destination},{audioOptions:{muted:true},videoOptions:{localVideoStreams:[]}});
  recording=call.feature(Features.Recording);transcription=call.feature(Features.Transcription);
  if(!recording||!transcription||typeof recording.grantTeamsConsent!=='function'||typeof transcription.grantTeamsConsent!=='function')throw new Error('Required notices unavailable');
  listen(recording,'isRecordingActiveChanged',sync);listen(transcription,'isTranscriptionActiveChanged',sync);listen(call,'stateChanged',sync);listen(call,'isMutedChanged',sync);
  listen(call,'remoteParticipantsUpdated',e=>{for(const p of e.removed||[])removeParticipant(p);for(const p of e.added||[])addParticipant(p);});
  for(const p of call.remoteParticipants||[])addParticipant(p);
  // Poll local SDK properties only to supplement notice events; no API poll.
  timer=setInterval(sync,500);sync();
  return {snapshot,quiet,close,mute:()=>call.mute(),unmute:()=>call.unmute(),stopCamera,
   async grantConsent(){if(recording.isTeamsConsentRequired)await recording.grantTeamsConsent();else if(transcription.isTeamsConsentRequired)await transcription.grantTeamsConsent();sync();},
   async startCamera(){
    if(closed||local)return;
    const dm=await client.getDeviceManager();await dm.askDevicePermission({audio:false,video:true});if(closed)return;
    const devices=await dm.getCameras();if(!devices.length||closed)throw new Error('Camera unavailable');
    const current=snapshot();if(current.required!==false||current.state!=='Connected'||current.recording!==false||current.transcription!==false)throw new Error('Camera requires renewed media review');
    const stream=new LocalVideoStream(devices[0]);local=stream;
    try{await call.startVideo(stream);}catch(e){local=null;throw e;}sync();
   }};
 }catch(error){await close();throw error;}
}
