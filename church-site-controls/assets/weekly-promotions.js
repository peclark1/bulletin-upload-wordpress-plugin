/* Weekly Events uses the same date-controlled, no-store public feed as Home. */
(() => {
  'use strict';
  const safeUrl = (value) => {
    try {
      const url = new URL(value);
      return ['http:', 'https:'].includes(url.protocol) ? url.href : '';
    } catch (_) { return ''; }
  };
  const node = (tag, className, text) => {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text) el.textContent = text;
    return el;
  };
  const card = (item) => {
    if (!item || typeof item.anchor !== 'string' || !/^parish-promotion-[1-9]\d*$/.test(item.anchor)) return null;
    const src = safeUrl(item.image?.src);
    const flyer = safeUrl(item.flyer_url);
    if (!src || !flyer || typeof item.title !== 'string') return null;
    const article = node('article', 'csc-weekly-promotion');
    article.id = item.anchor;
    article.append(node('h3', 'csc-weekly-title', item.title));
    const details = node('div', 'csc-weekly-details');
    [item.event_when, item.event_where, item.description].filter(v => typeof v === 'string' && v.trim()).forEach(v => details.append(node('p', '', v)));
    if (details.childNodes.length) article.append(details);
    const link = node('a', 'csc-weekly-flyer');
    link.href = flyer;
    link.target = '_blank';
    link.rel = 'noopener noreferrer';
    const img = node('img', 'csc-weekly-poster');
    img.src = src;
    img.alt = item.image?.alt || item.title;
    img.loading = 'lazy';
    link.append(img);
    article.append(link);
    const open = node('a', 'csc-weekly-open', 'Open the Flyer');
    open.href = flyer;
    open.target = '_blank';
    open.rel = 'noopener noreferrer';
    article.append(open);
    return article;
  };
  const init = async (root) => {
    root.hidden = true;
    try {
      const url = new URL(root.dataset.feedUrl);
      url.searchParams.set('_csc_weekly', String(Date.now()));
      const resp = await fetch(url.href, {cache:'no-store', credentials:'same-origin'});
      if (!resp.ok) return;
      const data = await resp.json();
      if (data.mode !== 'managed' || !Array.isArray(data.weekly_items)) return;
      const seen = new Set();
      const cards = data.weekly_items.map(card).filter(el => {
        if (!el || seen.has(el.id)) return false;
        seen.add(el.id);
        return true;
      });
      if (!cards.length) return;
      root.replaceChildren(...cards);
      root.hidden = false;
      const hash = window.location.hash.slice(1);
      if (seen.has(hash)) {
        const target = document.getElementById(hash);
        if (target) target.scrollIntoView({block:'start'});
      }
    } catch (_) {
      // Fail closed: do not show expired or cached promotional artwork.
      root.hidden = true;
    }
  };
  const run = () => document.querySelectorAll('.csc-weekly-promotions[data-feed-url]').forEach(init);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run, {once:true});
  else run();
})();
