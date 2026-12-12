(()=>{'use strict';
 const root=document.querySelector('[data-field-capture]');if(!root)return;
 const consent=root.querySelector('[data-field-permission]'),file=root.querySelector('[data-field-video]'),preview=root.querySelector('[data-field-preview]'),save=root.querySelector('[data-field-download]'),clear=root.querySelector('[data-field-clear]'),status=root.querySelector('[data-field-status]');
 if(!consent||!file||!preview||!save||!clear||!status)return;
 let localUrl='';
 const reset=()=>{preview.pause();preview.removeAttribute('src');preview.load();preview.hidden=true;save.removeAttribute('href');save.hidden=true;clear.disabled=true;if(localUrl){URL.revokeObjectURL(localUrl);localUrl='';}file.value='';status.textContent='No video selected.';};
 consent.addEventListener('change',()=>{file.disabled=!consent.checked;if(!consent.checked)reset();});
 file.addEventListener('change',()=>{
  const selected=file.files?.[0];if(localUrl){URL.revokeObjectURL(localUrl);localUrl='';}preview.pause();preview.removeAttribute('src');preview.load();preview.hidden=true;save.removeAttribute('href');save.hidden=true;clear.disabled=true;
  if(!consent.checked||!selected){reset();return;}
  if(!selected.type.startsWith('video/')||selected.size>150*1024*1024||selected.size===0){reset();status.textContent='Choose a supported video up to 150 MB for local preview. Keep larger recordings in your device camera app.';return;}
  try{localUrl=URL.createObjectURL(selected);preview.src=localUrl;preview.hidden=false;save.href=localUrl;save.download=selected.name||'field-video';save.hidden=false;clear.disabled=false;status.textContent='Local preview ready. Nothing has been uploaded or broadcast.';}catch(_){reset();status.textContent='This device could not open the local preview. Keep the original in your camera app.';}
 });
 clear.addEventListener('click',reset);window.addEventListener('pagehide',reset);
})();