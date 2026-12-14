'use strict';
const assert=require('node:assert/strict');
const createCamera=require('../assets/js/voice-live-camera.js');
function node(){
 const events={};
 return {disabled:false,hidden:true,srcObject:null,addEventListener(name,fn){events[name]=fn;},emit(name){return events[name]?.();}};
}
function fixture(snapshotMode=false){
 let allowed=false,busy=false,oversized=false,requests=0,stops=0,callback=null,frames=[],resolveRequest=null,delayed=false,snapshots=[];
 const video=node(),open=node(),share=node(),stop=node(),status=node(),doc=node(),track=node();
 Object.assign(video,{readyState:2,videoWidth:1920,videoHeight:1080,play:async()=>{}});
 Object.assign(track,{stop(){stops++;}});
 const stream={getTracks:()=>[track],getVideoTracks:()=>[track],getAudioTracks:()=>[]};
 const canvas={width:0,height:0,getContext:()=>({drawImage(_v,_x,_y,w,h){assert.ok(w<=480&&h<=360);}}),toDataURL(){return 'data:image/jpeg;base64,'+(oversized?'x'.repeat(46001):'Zml4dHVyZQ==');}};
 doc.hidden=false;doc.createElement=()=>canvas;
 const root={querySelector(sel){return {'[data-camera-preview]':video,'[data-camera-open]':open,'[data-camera-share]':share,'[data-camera-stop]':stop,'[data-camera-status]':status}[sel];}};
 const camera=createCamera(root,{document:doc,media:{getUserMedia(options){
  requests++;assert.equal(options.audio,false);
  assert.ok(options.video);
  return delayed?new Promise(resolve=>{resolveRequest=resolve;}):Promise.resolve(stream);
 }},setInterval(fn,delay){assert.equal(delay,1000);callback=fn;return 7;},clearInterval(id){assert.equal(id,7);callback=null;},canShare:()=>allowed,sendFrame(data){if(busy)return false;frames.push(data);return true;},...(snapshotMode?{captureSnapshot(data){snapshots.push(data);}}:{})});
 return {video,open,share,stop,status,doc,camera,track,frames,snapshots,allow(value){allowed=value;camera.refresh();},busy(value){busy=value;},oversized(value){oversized=value;},counts(){return {requests,stops};},tick(){callback?.();},active(){return !!callback;},delay(){delayed=true;},resolve(){resolveRequest(stream);}};
}
const flush=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
 const f=fixture();
 assert.equal(f.counts().requests,0,'Construction never requests camera permission');
 f.open.emit('click');await flush();assert.equal(f.counts().requests,0,'No camera request without active authorized session');
 f.allow(true);f.open.emit('click');await flush();
 assert.equal(f.counts().requests,1);assert.equal(f.video.hidden,false);assert.equal(f.frames.length,0);assert.equal(f.active(),false,'Opening local preview does not send frames');
 f.share.emit('click');assert.equal(f.frames.length,0,'No immediate frame burst');
 f.tick();assert.deepEqual(f.frames,['Zml4dHVyZQ==']);
 f.busy(true);f.tick();assert.equal(f.frames.length,1,'Busy connection skips frames');
 f.busy(false);f.oversized(true);f.tick();assert.equal(f.frames.length,1,'Oversized JPEG is not sent');
 f.oversized(false);f.tick();assert.equal(f.frames.length,2);
 f.stop.emit('click');assert.equal(f.video.srcObject,null);assert.equal(f.active(),false);assert.equal(f.counts().stops,1);f.tick();assert.equal(f.frames.length,2);
 f.open.emit('click');await flush();f.share.emit('click');
 for(let i=0;i<200;i++)f.tick();
 assert.equal(f.frames.length,120,'Lifetime frame cap cannot be reset by reopening camera');assert.equal(f.active(),false);assert.equal(f.open.disabled,true);assert.equal(f.video.hidden,true);
 const pending=fixture();pending.allow(true);pending.delay();pending.open.emit('click');pending.camera.stop();pending.resolve();await flush();
 assert.equal(pending.counts().stops,1,'A camera permission response arriving after stop is released');assert.equal(pending.video.srcObject,null);assert.equal(pending.frames.length,0);
 const hidden=fixture();hidden.allow(true);hidden.open.emit('click');await flush();hidden.share.emit('click');hidden.doc.hidden=true;hidden.doc.emit('visibilitychange');
 assert.equal(hidden.counts().stops,1);assert.equal(hidden.active(),false);assert.equal(hidden.frames.length,0,'Hidden page ends camera sharing immediately');
 const ended=fixture();ended.allow(true);ended.open.emit('click');await flush();ended.share.emit('click');ended.track.emit('ended');assert.equal(ended.active(),false);assert.equal(ended.video.hidden,true);
 const shot=fixture(true);
 shot.allow(true);shot.open.emit('click');await flush();
 assert.equal(shot.frames.length,0);assert.equal(shot.snapshots.length,0,'Snapshot preview sends nothing');
 shot.oversized(true);shot.share.emit('click');assert.equal(shot.snapshots.length,0,'Oversized snapshot never enters review');
 shot.oversized(false);shot.share.emit('click');
 assert.deepEqual(shot.snapshots,['Zml4dHVyZQ==']);assert.equal(shot.frames.length,0,'Snapshot goes only to local review callback, not streaming transport');
 assert.equal(shot.active(),false);assert.equal(shot.counts().stops,1);assert.equal(shot.video.srcObject,null,'Capturing a snapshot releases camera tracks');
 shot.tick();assert.equal(shot.snapshots.length,1,'No recurring capture');
 console.log('Live camera: local preview, explicit sharing, authorization, bounded frames, stop, permission race, visibility and device-end checks passed.');
})().catch(error=>{console.error(error);process.exitCode=1;});
