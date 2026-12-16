// Only store a title and the public, query-free path after an explicit save.
(()=>{
  'use strict';
  const root=document.querySelector('[data-reader-tools]');
  if(!root)return;
  const key='wn.saved.reading.v1', limit=100;
  const save=root.querySelector('[data-reader-save]');
  const panel=root.querySelector('[data-reader-list]');
  const list=panel.querySelector('ul'), count=panel.querySelector('[data-reader-count]');
  const status=root.querySelector('[data-reader-status]');
  const current=save?.dataset.readerSave;
  const valid=path=>typeof path==='string' && path.length<=280 &&
    /^\/(?:my-thoughts\/[a-z0-9]+(?:-[a-z0-9]+)*|opportunities\/(?:[a-f0-9]{32}|[a-z0-9]+(?:-[a-z0-9]+)+))$/.test(path);
  // Directory data is public and identical for every visitor. Never request a user's saved paths.
  const directory=panel.dataset.readerDirectory;
  let statuses=new Map();
  if(directory){
    try{statuses=new Map(Object.entries(JSON.parse(directory)));}catch{/* Keep saved links usable. */}
  }
  function control(tag,text){
    const el=document.createElement(tag);
    el.textContent=text;
    if(tag==='button')el.type='button';
    return el;
  }
  const controls=control('div',''), filter=control('select',''), shown=control('span','');
  controls.className='reader-filters';
  filter.setAttribute('aria-label','Filter saved links');
  filter.add(new Option('All saved links','all'));
  filter.add(new Option('Articles','articles'));
  filter.add(new Option('Opportunities','opportunities'));
  if(directory)filter.add(new Option('Closed or archived','closed'));
  shown.setAttribute('aria-live','polite');
  const clear=control('button','Remove shown'), confirm=control('button',''), cancel=control('button','Cancel');
  controls.append(filter,shown,clear,confirm,cancel);
  panel.insertBefore(controls,list);
  let items=[], visible=[], pending=null;
  function resetRemoval(){
    pending=null;
    confirm.hidden=cancel.hidden=true;
    clear.hidden=items.length<2||!visible.length;
  }
  function focusList(){
    const target=panel.hidden ? (save||status) : panel.querySelector('summary');
    if(target===status)status.tabIndex=-1;
    target.focus();
  }
  clear.addEventListener('click',()=>{
    pending={snapshot:JSON.stringify(items),paths:new Set(visible.map(row=>row.path))};
    clear.hidden=true;
    confirm.textContent='Remove '+visible.length+(visible.length===1?' link?':' links?');
    confirm.hidden=cancel.hidden=false;
    cancel.focus();
  });
  cancel.addEventListener('click',()=>{resetRemoval();clear.focus();});
  confirm.addEventListener('click',()=>{
    const latest=read();
    if(!pending||JSON.stringify(latest)!==pending.snapshot){
      status.textContent='Your list changed. Review it before removing links.';
      render();
    }else{
      write(latest.filter(item=>!pending.paths.has(item.path)),'Shown links removed from this browser.');
      resetRemoval();
    }
    focusList();
  });
  panel.addEventListener('toggle',()=>{if(!panel.open)resetRemoval();});
  filter.addEventListener('change',()=>{status.textContent='';render();});
  function read(){
    try{
      const raw=localStorage.getItem(key);
      if(!raw)return [];
      if(raw.length>150000)return [];
      const rows=JSON.parse(raw);
      if(!Array.isArray(rows))return [];
      const seen=new Set(), clean=[];
      for(const item of rows){
        if(!valid(item?.path)||seen.has(item.path)||typeof item.title!=='string'||!item.title.trim())continue;
        seen.add(item.path);
        clean.push({path:item.path,title:item.title.slice(0,320)});
        if(clean.length===limit)break;
      }
      return clean;
    }catch{return [];}
  }
  function change(path,title){
    if(!valid(path))return;
    const previous=read();
    const next=previous.filter(item=>item.path!==path);
    if(title){
      if(next.length>=limit){status.textContent='Your list has 100 links. Remove one to save another.';return;}
      next.unshift({path,title:title.slice(0,320)});
    }
    write(next,title?'Saved in this browser.':'Removed from this browser.');
  }
  function write(next,message){
    try{
      if(next.length)localStorage.setItem(key,JSON.stringify(next));
      else localStorage.removeItem(key);
    }catch{status.textContent='Storage is unavailable. Bookmark this page in your browser instead.';return;}
    status.textContent=message;
    render();
  }
  function render(){
    items=read();
    const saved=items.some(item=>item.path===current);
    if(save && valid(current) && location.pathname.replace(/\/$/,'')===current){
      save.hidden=false;
      save.textContent=saved?'Remove from saved':'Save on this device';
    }
    list.replaceChildren();
    if(!items.length)filter.value='all';
    visible=items.filter(item=>{
      if(filter.value==='closed')return statuses.get(item.path)?.closed===true;
      if(filter.value==='articles')return item.path.startsWith('/my-thoughts/');
      if(filter.value==='opportunities')return item.path.startsWith('/opportunities/');
      return true;
    });
    shown.textContent=visible.length?visible.length+' of '+items.length:'No matching links';
    resetRemoval();
    for(const item of visible){
      const row=document.createElement('li'), link=document.createElement('a'), remove=document.createElement('button');
      link.href=item.path;
      link.textContent=item.title;
      const content=control('div','');
      content.append(link);
      if(directory&&item.path.startsWith('/opportunities/')){
        const label=statuses.get(item.path)?.label;
        content.append(control('small',label||'Open the listing to check dates and availability.'));
      }
      remove.type='button';
      remove.textContent='Remove';
      remove.setAttribute('aria-label','Remove '+item.title+' from saved');
      remove.addEventListener('click',()=>{
        change(item.path);
        focusList();
      });
      row.append(content,remove);
      list.append(row);
    }
    count.textContent=String(items.length);
    panel.hidden=!items.length;
    if(panel.hidden)panel.open=false;
    root.hidden=!save&&!items.length&&!status.textContent;
  }
  save?.addEventListener('click',()=>change(current,items.some(item=>item.path===current)?null:save.dataset.readerTitle));
  addEventListener('storage',event=>{if(event.key===key||event.key===null){status.textContent='';render();}});
  addEventListener('pageshow',event=>{if(event.persisted){status.textContent='';render();}});
  function openSavedReading(){
    if(location.hash!=='#saved-reading')return;
    status.textContent='';
    filter.value='all';
    render();
    if(items.length){
      panel.open=true;
      panel.scrollIntoView({block:'start'});
    }
  }
  addEventListener('hashchange',openSavedReading);
  if(location.hash==='#saved-reading')openSavedReading();
  else render();
})();
