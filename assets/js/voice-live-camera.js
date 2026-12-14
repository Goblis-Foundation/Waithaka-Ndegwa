/* User-controlled sampled Gemini camera input. No recording, storage or independent network access. */
(function(rootFactory){
 if(typeof module==='object'&&module.exports)module.exports=rootFactory;
 else window.createWaithakaLiveCamera=rootFactory;
})(function createLiveCamera(root,options){
 'use strict';
 const preview=root.querySelector('[data-camera-preview]'),open=root.querySelector('[data-camera-open]'),share=root.querySelector('[data-camera-share]'),stop=root.querySelector('[data-camera-stop]'),status=root.querySelector('[data-camera-status]');
 if(!preview||!open||!share||!stop||!status)throw new Error('Camera controls unavailable');
 const media=options.media||navigator.mediaDevices,doc=options.document||document;
 const schedule=options.setInterval||setInterval,cancel=options.clearInterval||clearInterval;
 const canvas=doc.createElement('canvas'),ctx=canvas.getContext('2d',{alpha:false});
 let stream=null,sharing=false,pending=false,generation=0,interval=null,frames=0;
 const MAX_FRAMES=120,MAX_BASE64=46000;
 const say=text=>{status.textContent=text;};
 const permitted=()=>!doc.hidden&&options.canShare();
 const stopTracks=value=>{if(value)for(const track of value.getTracks())track.stop();};
 function stopCamera(message='Camera off. No additional frames will be sent.'){
  generation++;pending=false;sharing=false;
  if(interval!==null){cancel(interval);interval=null;}
  stopTracks(stream);stream=null;preview.srcObject=null;preview.hidden=true;
  canvas.width=0;canvas.height=0;
  open.disabled=!permitted()||frames>=MAX_FRAMES;share.disabled=true;stop.disabled=true;
  say(message);
 }
 async function openCamera(){
  if(!ctx||!media?.getUserMedia||!permitted()||pending||stream||frames>=MAX_FRAMES)return;
  const attempt=++generation;pending=true;open.disabled=true;stop.disabled=false;say('Requesting local camera access. No frames are being sent.');
  let acquired=null;
  try{
   acquired=await media.getUserMedia({audio:false,video:{facingMode:{ideal:'environment'},width:{ideal:480,max:640},height:{ideal:360,max:480},frameRate:{ideal:5,max:10}}});
   if(attempt!==generation||!permitted()){stopTracks(acquired);return;}
   if(acquired.getAudioTracks().length!==0||acquired.getVideoTracks().length!==1){stopTracks(acquired);throw new Error('Unexpected camera tracks');}
   stream=acquired;preview.srcObject=stream;preview.hidden=false;
   const track=stream.getVideoTracks()[0];track.addEventListener('ended',()=>{if(stream===acquired)stopCamera('Camera disconnected. Sharing stopped.');},{once:true});
   await preview.play();
   if(attempt!==generation||!permitted()||stream!==acquired){stopTracks(acquired);return;}
   pending=false;share.disabled=false;say(typeof options.captureSnapshot==='function'?'Local preview only. Capture a snapshot to review before any AI analysis.':'Local preview only. Nothing is being sent. Review the view before starting sharing.');
  }catch(_){
   if(attempt===generation){stopTracks(acquired);stopCamera('Camera unavailable or permission denied. Voice can continue.');}
  }finally{if(attempt===generation)pending=false;}
 }
 function encodeFrame(){
  if(preview.readyState<2||!preview.videoWidth||!preview.videoHeight)return null;
  const scale=Math.min(1,480/preview.videoWidth,360/preview.videoHeight);
  canvas.width=Math.max(1,Math.floor(preview.videoWidth*scale));canvas.height=Math.max(1,Math.floor(preview.videoHeight*scale));
  ctx.drawImage(preview,0,0,canvas.width,canvas.height);
  const image=canvas.toDataURL('image/jpeg',0.55);
  canvas.width=0;canvas.height=0;
  const prefix='data:image/jpeg;base64,';
  if(!image.startsWith(prefix)||image.length-prefix.length>MAX_BASE64)return null;
  return image.slice(prefix.length);
 }
 function tick(){
  if(!sharing||!permitted()||!stream){stopCamera();return;}
  if(frames>=MAX_FRAMES){stopCamera('Session camera frame limit reached. No more frames will be sent.');return;}
  try{
   const data=encodeFrame();
   if(!data){say('Camera sharing on. Frame unavailable or oversized; skipped.');return;}
   if(!sharing||!permitted())return;
   if(options.sendFrame(data)!==true){say('Camera sharing on. Frame skipped while connection is busy.');return;}
   frames++;say('Camera sharing on · '+frames+' of '+MAX_FRAMES+' sampled frames sent.');
   if(frames>=MAX_FRAMES)stopCamera('Session camera frame limit reached. No more frames will be sent.');
  }catch(_){stopCamera('Camera sharing stopped because a frame could not be processed. Voice can continue.');}
 }
 function beginSharing(){
  if(!permitted()||!stream||pending||sharing||frames>=MAX_FRAMES)return;
  if(typeof options.captureSnapshot==='function'){
   try{
    const data=encodeFrame();
    if(!data){say('Snapshot not available or too large. Reposition the camera and try again.');return;}
    if(!permitted())return;
    stopCamera('Camera off. Snapshot captured locally; no image has been sent.');
    options.captureSnapshot(data);
   }catch(_){stopCamera('Snapshot could not be captured. Voice can continue.');}
   return;
  }
  sharing=true;share.disabled=true;say('Camera sharing on. Sampled images are being sent to Gemini.');
  // First frame after a full second. No automatic restart or repeated burst.
  interval=schedule(tick,1000);
 }
 open.addEventListener('click',()=>{void openCamera();});
 share.addEventListener('click',beginSharing);stop.addEventListener('click',()=>stopCamera());
 doc.addEventListener('visibilitychange',()=>{if(doc.hidden)stopCamera();});
 open.disabled=!permitted();
 return {refresh(){open.disabled=!permitted()||pending||!!stream||frames>=MAX_FRAMES;},stop:stopCamera};
});
