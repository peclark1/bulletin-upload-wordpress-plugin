/* Date-controlled Parish Highlights: public REST and authenticated draft preview. */
(() => {
  'use strict';
  const root = document.querySelector('.csc-parish-highlights');
  if (!root) return;
  const el = (tag, cls, text) => {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text !== undefined) node.textContent = text;
    return node;
  };
  const sameOrigin = value => {
    const url = new URL(value, location.href);
    if (url.origin !== location.origin) throw new Error('Unexpected endpoint');
    return url;
  };
  let generation = 0, expiration = null;
  const clear = () => {
    if (expiration !== null) { clearTimeout(expiration); expiration = null; }
    root.replaceChildren(); root.hidden = true;
  };
  const preview = new URL(location.href).searchParams.get('csc_highlight_preview') === '1';
  const fragment = new URLSearchParams(location.hash.slice(1));
  function render(items, privateMode) {
    clear();
    if (!items.length) return;
    if (privateMode) root.appendChild(el('p','csc-highlight-preview-label','PRIVATE PREVIEW — NOT PUBLIC'));
    root.appendChild(el('p','csc-highlight-eyebrow','Parish Highlights'));
    for (const item of items) {
      if (!item || typeof item.title !== 'string' || typeof item.message !== 'string') continue;
      const article = el('article','csc-highlight-card');
      article.appendChild(el('h2','csc-highlight-title',item.title));
      article.appendChild(el('p','csc-highlight-message',item.message));
      if (item.url) {
        try {
          const url = new URL(item.url);
          if (url.protocol === 'https:' && !url.username && !url.password) {
            const link = el('a','csc-highlight-link','View full schedule');
            link.href = url.href;
            article.appendChild(link);
          }
        } catch (_) {}
      }
      root.appendChild(article);
    }
    root.hidden = !root.querySelector('.csc-highlight-card');
  }
  async function refresh() {
    const request = ++generation;
    try {
      if (preview) {
        if (document.hidden) { clear(); return; }
        const id = fragment.get('csc-highlight-preview'), nonce = fragment.get('nonce');
        if (!id || !nonce) { clear(); return; }
        const body = new URLSearchParams({action:'csc_highlight_preview',id,nonce});
        const response = await fetch(sameOrigin(root.dataset.preview),{
          method:'POST',body,credentials:'same-origin',cache:'no-store',redirect:'error'
        });
        if (!response.ok) throw new Error('Preview unavailable');
        const data = await response.json();
        if (request !== generation || document.hidden) return;
        if (!data.success || !data.data) throw new Error('Preview denied');
        render([data.data],true);
        return;
      }
      const url = sameOrigin(root.dataset.feed);
      url.searchParams.set('_',String(Date.now()));
      const started = performance.now();
      const response = await fetch(url,{credentials:'same-origin',cache:'no-store',redirect:'error'});
      if (!response.ok) throw new Error('Highlights unavailable');
      const data = await response.json();
      if (request !== generation) return;
      if (!Array.isArray(data.items) || !Number.isFinite(data.server_time) ||
          Math.abs(Date.now()/1000-data.server_time)>300) throw new Error('Invalid or stale feed');
      const elapsed = (performance.now()-started)/1000;
      const now = data.server_time + elapsed;
      const items = data.items.filter(item => item && Number.isFinite(item.expires_at) && item.expires_at>now);
      render(items,false);
      if (items.length) {
        const next = Math.min(...items.map(item=>item.expires_at));
        expiration = setTimeout(() => { ++generation; clear(); refresh(); },
          Math.max(0, Math.min(2147483647,(next-now)*1000)));
      }
    } catch (_) {
      if (request === generation) clear();
    }
  }
  window.addEventListener('pagehide',()=>{ ++generation; clear(); });
  window.addEventListener('pageshow',event=>{ if(event.persisted) refresh(); });
  document.addEventListener('visibilitychange',()=>{
    if (document.hidden) { ++generation; clear(); }
    else refresh();
  });
  refresh();
  if (!preview) setInterval(()=>{ if(!document.hidden) refresh(); },60000);
})();
