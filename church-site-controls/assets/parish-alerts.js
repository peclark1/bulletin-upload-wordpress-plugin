(() => {
    'use strict';
    const root = document.getElementById('csc-parish-alerts');
    if (!root) return;
    const labels = { weather: 'Weather alert', cancellation: 'Cancellation', parish: 'Parish alert' };
    let timer = null, expiryTimer = null, controller = null, generation = 0;
    let records = [], lastSignature = '';
    let policy = '', serverClock = 0, monotonic = 0;
    const now = () => serverClock + (performance.now() - monotonic) / 1000;
    function clear() {
        records = [];
        if (expiryTimer !== null) clearTimeout(expiryTimer);
        expiryTimer = null;
        lastSignature = '';
        root.replaceChildren();
        root.hidden = true;
    }
    function render() {
        if (expiryTimer !== null) clearTimeout(expiryTimer);
        records = records.filter(row => row.expires_at > now());
        if (!records.length) { clear(); return; }
        const signature = JSON.stringify([records,policy]);
        if (signature !== lastSignature) {
            const fragment = document.createDocumentFragment();
            records.forEach(row => {
                const card = document.createElement('article');
                card.className = 'csc-alert-card';
                card.dataset.category = row.category;
                const label = document.createElement('div');
                label.className = 'csc-alert-label';
                label.textContent = labels[row.category];
                const title = document.createElement('strong');
                title.className = 'csc-alert-title';
                title.textContent = row.title;
                const message = document.createElement('div');
                message.className = 'csc-alert-message';
                message.textContent = row.message;
                card.append(label,title,message);
                if (policy && (row.category === 'weather' || row.category === 'cancellation')) {
                    const link = document.createElement('a');
                    link.href = policy;
                    link.textContent = 'View our winter weather policy';
                    card.append(link);
                }
                fragment.append(card);
            });
            root.replaceChildren(fragment);
            root.hidden = false;
            lastSignature = signature;
        }
        const next = Math.min(...records.map(row => row.expires_at));
        expiryTimer = setTimeout(render, Math.max(0, (next - now()) * 1000));
    }
    async function refresh() {
        if (timer !== null) clearTimeout(timer);
        if (controller) controller.abort();
        const seq = ++generation;
        controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 8000);
        const started = performance.now();
        try {
            const url = new URL(root.dataset.feed,location.href);
            if (url.origin !== location.origin) throw Error('Unexpected feed origin');
            url.searchParams.set('_csc_alert',Date.now()+'-'+Math.random());
            const response = await fetch(url.href,{cache:'no-store',credentials:'same-origin',signal:controller.signal});
            if (!response.ok) throw Error('Feed unavailable');
            const data = await response.json();
            if (seq !== generation) return;
            if (!Number.isInteger(data.server_time) || !Array.isArray(data.items)) throw Error('Invalid feed');
            // Reject obviously old cached responses. This assumes the client clock
            // is roughly accurate; a badly mis-set clock fails closed.
            if (Math.abs(Date.now()/1000 - data.server_time) > 300) throw Error('Stale feed or clock');
            serverClock = data.server_time + (performance.now()-started)/1000 + 1;
            monotonic = performance.now();
            policy = '';
            if (data.policy_url) {
                const candidate = new URL(data.policy_url);
                if (candidate.protocol === 'https:' && candidate.origin === location.origin) policy = candidate.href;
            }
            records = data.items.filter(row => row && Object.prototype.hasOwnProperty.call(labels,row.category) &&
                typeof row.title === 'string' && typeof row.message === 'string' && Number.isInteger(row.expires_at));
            render();
        } catch (err) {
            if (seq === generation) clear();
        } finally {
            clearTimeout(timeout);
            if (seq === generation) timer = setTimeout(refresh,30000);
        }
    }
    document.addEventListener('visibilitychange',() => {
        if (!document.hidden) { clear(); refresh(); }
    });
    window.addEventListener('pageshow',event => {
        if (event.persisted) { clear(); refresh(); }
    });
    refresh();
})();
