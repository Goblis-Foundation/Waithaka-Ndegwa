(()=>{
  const header=document.querySelector('[data-site-header]');
  const updateHeader=()=>header?.classList.toggle('scrolled',scrollY>8);
  addEventListener('scroll',updateHeader,{passive:true});updateHeader();

  const menu=document.querySelector('[data-menu]');
  const nav=document.querySelector('[data-main-nav]');
  if(menu&&nav){
    const actions=menu.closest('.header-actions');
    const compact=matchMedia('(max-width: 1180px)');
    function expand(open){
      nav.classList.toggle('open',open);
      menu.setAttribute('aria-expanded',String(open));
      menu.setAttribute('aria-label',open?'Close menu':'Open menu');
    }
    // Keep native Tab order. On a compact header the disclosed links follow
    // their button. On a wide header they precede Search and Book time.
    function arrange(){
      const focused=document.activeElement;
      const wasLink=nav.contains(focused);
      expand(false);
      if(!actions||actions.parentElement!==nav.parentElement)return;
      if(compact.matches){
        actions.after(nav);
        if(wasLink)menu.focus({preventScroll:true});
      }else{
        if(nav.nextElementSibling!==actions)actions.before(nav);
        if(wasLink||focused===menu){
          const target=wasLink&&focused.getClientRects().length?focused:nav.querySelector('a[href]');
          target?.focus({preventScroll:true});
        }
      }
    }
    arrange();
    compact.addEventListener('change',arrange);
    menu.addEventListener('click',()=>expand(!nav.classList.contains('open')));
    nav.querySelectorAll('a').forEach(link=>link.addEventListener('click',()=>expand(false)));
    function dismissOutside(event){
      if(nav.classList.contains('open')&&!nav.contains(event.target)&&!menu.contains(event.target))expand(false);
    }
    document.addEventListener('focusin',dismissOutside);
    document.addEventListener('click',dismissOutside);
    document.addEventListener('keydown',event=>{
      if(event.key==='Escape'&&!event.isComposing&&nav.classList.contains('open')){
        expand(false);
        menu.focus();
      }
    });
  }

  document.querySelectorAll('[data-copy]').forEach(b=>b.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(b.dataset.copy||location.href);const old=b.textContent;b.textContent='Copied';setTimeout(()=>b.textContent=old,1200)}catch(e){}}));

  const cookie=document.querySelector('.cookie');
  const ga4=document.body.dataset.ga4||'';
  let consent=null;
  try{consent=localStorage.getItem('wk_consent')}catch(e){}
  if(!['analytics','necessary'].includes(consent))consent=null;
  if(cookie&&!consent&&ga4)cookie.classList.add('show');
  document.querySelectorAll('[data-cookie-settings]').forEach(button=>button.addEventListener('click',()=>cookie?.classList.add('show')));
  document.querySelectorAll('[data-consent]').forEach(button=>button.addEventListener('click',()=>{
    const choice=button.dataset.consent==='analytics'?'analytics':'necessary';consent=choice;try{localStorage.setItem('wk_consent',choice)}catch(e){}cookie?.classList.remove('show');
    window.wkAnalytics?.setConsent(choice);
    if(choice==='necessary'){
      if(ga4)window['ga-disable-'+ga4]=true;
      document.cookie.split(';').forEach(item=>{const key=item.trim().split('=')[0];if(!/^(_ga|_gid)/.test(key))return;
        [location.hostname,'.'+location.hostname,'.waithakandegwa.com','.waithakandegwa.co.ke'].forEach(domain=>{document.cookie=key+'=; Max-Age=0; path=/; domain='+domain});document.cookie=key+'=; Max-Age=0; path=/';
      });
    }
  }));
  document.addEventListener('click',event=>{
    const link=event.target.closest?.('[data-analytics-event][data-content-id]');
    if(link&&!event.defaultPrevented)window.wkAnalytics?.track(link.dataset.analyticsEvent,link.dataset.contentId);
  });

  const methods=[...document.querySelectorAll('input[name="method"]')];
  const methodPanels=[...document.querySelectorAll('[data-method-fields]')];
  const currencyPanels=[...document.querySelectorAll('[data-currency-panel]')];
  const syncPayments=()=>{if(!methods.length)return;const v=document.querySelector('input[name="method"]:checked')?.value||'pesapal';methodPanels.forEach(p=>{const active=p.dataset.methodFields===v;p.hidden=!active;p.querySelectorAll('input,select,textarea').forEach(el=>el.disabled=!active)});const target=v==='mpesa'?'kes':v==='pesapal'?'card':v==='paypal'?'usd':'none';document.querySelectorAll('[data-checkout-controls]').forEach(p=>{p.hidden=v==='wise';p.querySelectorAll('input,button').forEach(el=>el.disabled=v==='wise')});currencyPanels.forEach(p=>{const active=p.dataset.currencyPanel===target;p.hidden=!active;p.querySelectorAll('input,select,textarea').forEach(el=>el.disabled=!active)})};
  if(new URLSearchParams(location.search).get('method')==='wise'||location.hash==='#wise-bank-transfer'){const bankMethod=methods.find(x=>x.value==='wise');if(bankMethod)bankMethod.checked=true;}methods.forEach(x=>x.addEventListener('change',syncPayments));syncPayments();

  const cardCurrency=document.querySelector('[data-card-currency]');
  const cardPresets=document.querySelector('[data-card-presets]');
  const cardLabels=[...document.querySelectorAll('[data-card-currency-label]')];
  const cardCustom=document.querySelector('#amount_card');
  const presetMap={KES:[250,500,1000,2500,5000],USD:[5,10,25,50,100],EUR:[5,10,25,50,100],GBP:[5,10,25,50,100]};
  const symbolMap={KES:'',USD:'$',EUR:'€',GBP:'£'};
  const syncCardCurrency=()=>{if(!cardCurrency||!cardPresets)return;const cur=cardCurrency.value||'USD',vals=presetMap[cur]||presetMap.USD,sym=symbolMap[cur]||'';cardLabels.forEach(x=>x.textContent=cur);cardPresets.innerHTML=vals.map((v,i)=>`<label><input type="radio" name="amount_choice_card" value="${v}" ${i===(cur==='KES'?2:1)?'checked':''}><span>${sym}${Number(v).toLocaleString()}</span></label>`).join('')+'<label><input type="radio" name="amount_choice_card" value="other"><span>Other</span></label>';if(cardCustom){cardCustom.min=cur==='KES'?'50':'1';cardCustom.max=cur==='KES'?'1000000':'100000';cardCustom.placeholder=cur==='KES'?'e.g. 1000':'e.g. 25'}};
  cardCurrency?.addEventListener('change',syncCardCurrency);syncCardCurrency();

  const anonymous=document.querySelector('[data-anonymous-toggle]'),identity=document.querySelector('[data-optional-identity]');
  const syncAnonymous=()=>{if(identity&&anonymous)identity.hidden=anonymous.checked};anonymous?.addEventListener('change',syncAnonymous);syncAnonymous();
  document.querySelectorAll('[data-support-identity]').forEach(root=>{
    const sync=()=>{const kind=root.querySelector('[name=supporter_type]:checked')?.value||'anonymous';root.querySelectorAll('[data-support-fields]').forEach(panel=>{const active=panel.dataset.supportFields===kind||(panel.dataset.supportFields==='named'&&kind!=='anonymous');panel.hidden=!active;panel.querySelectorAll('input,textarea,select').forEach(el=>{el.disabled=!active;if(el.hasAttribute('data-support-required'))el.required=active;});});
      const value=name=>root.querySelector('[name='+name+']')?.value.trim()||'';const name=kind==='organisation'?value('organisation_name'):kind==='individual'?['supporter_first','supporter_middle','supporter_last'].map(value).filter(Boolean).join(' '):'Anonymous supporter';root.querySelector('[data-receipt-name]').textContent=name||(kind==='organisation'?'Your company or institution':'Your name');root.querySelector('[data-receipt-purpose]').textContent=value('support_purpose')==='sponsorship'?'Sponsorship of independent writing':'Support for independent writing';};
    root.addEventListener('input',sync);root.addEventListener('change',sync);sync();
  });
  const contactType=document.querySelector('[data-card-contact-type]'),paymentContact=document.querySelector('[data-card-payment-contact]');
  const syncCardContact=()=>{if(!contactType||!paymentContact)return;const phone=contactType.value==='phone';paymentContact.type=phone?'tel':'email';paymentContact.placeholder=phone?'+254 7XX XXX XXX':'you@example.com';paymentContact.autocomplete=phone?'tel':'email';};contactType?.addEventListener('change',syncCardContact);syncCardContact();

  const contributionStatus=document.querySelector('[data-contribution-status]');
  if(contributionStatus&&['pending','initiated'].includes(contributionStatus.dataset.status||'')){const ref=contributionStatus.dataset.reference;let attempts=0;const poll=async()=>{if(!ref||attempts++>45)return;try{const r=await fetch(`${location.origin}${location.pathname.replace(/\/contribute\/?$/,'')}/payments/status?ref=${encodeURIComponent(ref)}`,{headers:{'Accept':'application/json'}});const j=await r.json();if(j.ok&&j.status==='completed'){location.reload();return}if(j.ok&&['failed','cancelled'].includes(j.status)){location.reload();return}}catch(e){}setTimeout(poll,4000)};setTimeout(poll,3500)}

  const contactForm=document.querySelector('[data-contact-form]');
  if(contactForm){const message=contactForm.querySelector('#message');const counter=document.querySelector('[data-message-count]');const updateCount=()=>{if(counter&&message)counter.textContent=(message.value.length).toLocaleString()+' / 10,000'};message?.addEventListener('input',updateCount);updateCount()}

  const reveals=[...document.querySelectorAll('[data-reveal]')];
  if('IntersectionObserver'in window&&!matchMedia('(prefers-reduced-motion: reduce)').matches){try{const io=new IntersectionObserver(entries=>entries.forEach(e=>{if(e.isIntersecting){e.target.classList.add('revealed');io.unobserve(e.target)}}),{threshold:.07,rootMargin:'0px 0px -28px 0px'});reveals.forEach(el=>{if(el.getBoundingClientRect().top>innerHeight)el.classList.add('reveal-ready');io.observe(el)});setTimeout(()=>reveals.forEach(el=>el.classList.add('revealed')),1800)}catch(e){reveals.forEach(el=>el.classList.add('revealed'))}}else reveals.forEach(el=>el.classList.add('revealed'));

  const progress=document.querySelector('[data-reading-progress]');const article=document.querySelector('[data-article]');
  if(progress&&article){const update=()=>{const r=article.getBoundingClientRect();const total=Math.max(1,article.offsetHeight-innerHeight);const read=Math.min(total,Math.max(0,-r.top));progress.style.width=(read/total*100)+'%'};addEventListener('scroll',update,{passive:true});addEventListener('resize',update);update()}

  const filter=document.querySelector('[data-thought-filter]');const sort=document.querySelector('[data-thought-sort]');const items=[...document.querySelectorAll('[data-thought-item]')];const list=document.querySelector('[data-thought-list]');const count=document.querySelector('[data-thought-count]');const empty=document.querySelector('[data-thought-empty]');
  const localTools=document.querySelector('[data-local-thought-tools]');if(localTools&&items.length)localTools.hidden=false;
  const filterThoughts=()=>{if(!items.length)return;const q=(filter?.value||'').trim().toLocaleLowerCase();let visible=0;items.forEach(item=>{const match=!q||(item.dataset.title||'').includes(q);item.classList.toggle('is-filtered-out',!match);if(match)visible++});if(count)count.textContent=visible+' '+(visible===1?'thought':'thoughts')+' on this page';if(empty)empty.hidden=visible!==0};filter?.addEventListener('input',filterThoughts);
  document.querySelector('[data-thought-reset]')?.addEventListener('click',()=>{if(filter){filter.value='';filterThoughts();filter.focus();}if(sort){sort.value='newest';sort.dispatchEvent(new Event('change'));}});
  sort?.addEventListener('change',()=>{if(!list)return;const mode=sort.value;const cards=[...list.querySelectorAll('[data-thought-item]')];cards.sort((a,b)=>mode==='oldest'?Number(a.dataset.published||0)-Number(b.dataset.published||0):mode==='title'?(a.dataset.title||'').localeCompare(b.dataset.title||''):Number(b.dataset.published||0)-Number(a.dataset.published||0));cards.forEach(c=>list.appendChild(c))});
  if(filter)addEventListener('keydown',e=>{const t=(document.activeElement?.tagName||'').toLowerCase();if(e.key==='/'&&!['input','textarea','select'].includes(t)){e.preventDefault();filter.focus()}});
})();

(()=>{document.querySelectorAll('[data-native-share]').forEach(button=>{if(!navigator.share)return;button.hidden=false;button.addEventListener('click',async()=>{try{await navigator.share({title:button.dataset.shareTitle||document.title,url:document.querySelector('link[rel=canonical]')?.href||location.href});}catch(error){if(error.name!=='AbortError')button.textContent='Use a share link below';}});});})();

// Public, consented projection only; no receipt tokens or payer metadata in the response.
document.querySelectorAll('[data-support-feed]').forEach(feed=>{
  const list=feed.querySelector('[data-support-feed-list]'), empty=feed.querySelector('[data-support-feed-empty]');
  let busy=false;
  const refresh=async()=>{if(busy||document.hidden)return;busy=true;try{
    const response=await fetch(feed.dataset.endpoint,{cache:'no-store',credentials:'omit'});
    if(!response.ok)throw new Error('Unavailable');
    const data=await response.json();if(!Array.isArray(data.supporters))throw new Error('Unavailable');
    const rows=data.supporters.slice(0,12).map(item=>{const row=document.createElement('li'),name=document.createElement('strong'),amount=document.createElement('span');name.textContent=item.name;amount.textContent=item.currency+' '+item.amount;row.append(name,amount);return row;});
    list.replaceChildren(...rows);empty.hidden=rows.length>0;empty.textContent='Public acknowledgements will appear here as supporters choose to share verified contributions.';
  }catch{list.replaceChildren();empty.hidden=false;empty.textContent='Recent support is temporarily unavailable. Please check again shortly.';}finally{busy=false;}};
  refresh();setInterval(refresh,60000);document.addEventListener('visibilitychange',refresh);
});
