// The Portal can search original private records after an explicit form submission.
// Filtering destinations uses only the links already rendered for this user.
(()=>{
 'use strict';
 const link=document.querySelector('.workspace-top-actions [data-knowledge-launch]');
 if(!link)return;
 const destination=new URL(link.href);
 if(destination.origin!==location.origin||destination.username||destination.password||
    !/^\/(?:portal|write)\/knowledge$/.test(destination.pathname)||destination.search||destination.hash)return;
 const panel=document.querySelector('dialog[data-workspace-picker]');
 if(!panel){
  // Retain a keyboard shortcut if native modal support is missing.
  document.addEventListener('keydown',e=>{
   if(e.defaultPrevented||e.isComposing||e.altKey||e.shiftKey||!(e.ctrlKey||e.metaKey)||e.key.toLowerCase()!=='k')return;
   if(document.querySelector('dialog[open]'))return;
   e.preventDefault();
   const field=document.querySelector('[data-knowledge-query]');
   if(field){field.focus();field.select();}
   else window.location.assign(destination.href);
  });
  return;
 }
 const csrf=document.body.dataset.csrf;
 if(!/^[a-f0-9]{64}$/.test(csrf||''))return;
 const input=panel.querySelector('input[type=search]'),results=panel.querySelector('.ux-command-results');
 if(!input||!results)return;
 const form=document.createElement('form');
 form.method='post';form.action=destination.href;form.target='_blank';form.rel='noopener';
 form.autocomplete='off';form.className='ux-record-search';
 function hidden(name,value){
  const field=document.createElement('input');
  field.type='hidden';field.name=name;field.value=value;
  form.append(field);
  return field;
 }
 hidden('csrf',csrf);hidden('action','search');
 const query=hidden('query','');
 const scope=document.createElement('select');
 scope.name='entity';scope.setAttribute('aria-label','Private record search scope');
 scope.add(new Option('Personal records','personal'));
 scope.add(new Option('All my organisations and personal records','all'));
 const submit=document.createElement('button');
 submit.type='submit';submit.textContent='Search private records in a new tab';submit.className='ux-button';
 form.append(scope,submit);
 input.setAttribute('aria-label','Find a workspace or search private records');
 input.addEventListener('input',()=>{
  if(!panel.open||!input.value.trim()){
   query.value='';form.remove();return;
  }
  if(!form.isConnected)input.insertAdjacentElement('afterend',form);
 });
 form.addEventListener('submit',event=>{
  const value=input.value.trim();
  if(!value||value.length>160){event.preventDefault();input.focus();return;}
  query.value=value;
 });
 // Keep the active document and any unsaved work in place. Never store a query in a URL.
 function clear(){
  input.value='';query.value='';scope.value='personal';form.remove();
 }
 panel.addEventListener('workspace-reset',clear);
 window.addEventListener('pagehide',()=>{if(panel.open)panel.close();clear();});
})();
