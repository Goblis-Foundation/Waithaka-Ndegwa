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
  let items=[];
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
    try{
      if(next.length)localStorage.setItem(key,JSON.stringify(next));
      else localStorage.removeItem(key);
    }catch{status.textContent='Storage is unavailable. Bookmark this page in your browser instead.';return;}
    status.textContent=title?'Saved in this browser.':'Removed from this browser.';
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
    for(const item of items){
      const row=document.createElement('li'), link=document.createElement('a'), remove=document.createElement('button');
      link.href=item.path;
      link.textContent=item.title;
      remove.type='button';
      remove.textContent='Remove';
      remove.setAttribute('aria-label','Remove '+item.title+' from saved');
      remove.addEventListener('click',()=>{
        change(item.path);
        const target=panel.hidden ? (save||status) : panel.querySelector('summary');
        if(target===status)status.tabIndex=-1;
        target.focus();
      });
      row.append(link,remove);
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
  render();
})();
