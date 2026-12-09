(() => {
    'use strict';
    const root = document.getElementById('csc-parish-alerts');
    if (!root) return;
    // A visible alert owns this temporary layout state, not a saved theme
    // setting. The outer header returns to normal when the notice is hidden.
    function setVisible(visible) {
        document.documentElement.classList.toggle('csc-alert-visible',visible);
        root.hidden = !visible;
    }
    setVisible(false);
    const labels = { weather: 'Weather alert', cancellation: 'Cancellation', parish: 'Parish alert' };
    const fragment = new URLSearchParams(location.hash.slice(1));
    const previewId = fragment.get('csc-alert-preview');
    if (previewId) {
        // Only an authenticated, nonce-bound POST can return saved draft data.
        // Neither the HTML shell nor the public REST feed contains the draft.
        const clearPreview = () => { root.replaceChildren(); setVisible(false); };
        let request = null;
        async function preview() {
            clearPreview();
            if (request) request.abort();
            request = new AbortController();
            const activeRequest = request;
            const timeout = setTimeout(() => activeRequest.abort(),8000);
            try {
                const url = new URL(root.dataset.previewEndpoint,location.href);
                if (url.origin !== location.origin) throw Error('Unexpected preview origin');
                const body = new URLSearchParams({action:'csc_alert_preview',id:previewId,nonce:fragment.get('nonce') || ''});
                const response = await fetch(url.href,{method:'POST',body,cache:'no-store',credentials:'same-origin',signal:activeRequest.signal});
                if (!response.ok) throw Error('Preview access denied');
                const result = await response.json();
                const row = result.data;
                if (request !== activeRequest || activeRequest.signal.aborted || document.hidden ||
                    !result.success || !row || !Object.prototype.hasOwnProperty.call(labels,row.category) ||
                    typeof row.title !== 'string' || typeof row.message !== 'string') return;
                const marker = document.createElement('div');
                marker.className = 'csc-alert-preview-marker';
                marker.textContent = 'PRIVATE PREVIEW — NOT A PUBLIC ALERT';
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
                const inner = document.createElement('div');
                inner.className = 'csc-alert-inner';
                inner.append(label,title,message);
                card.append(inner);
                root.replaceChildren(marker,card);
                setVisible(true);
            } catch (err) {
                if (request === activeRequest) clearPreview();
            } finally { clearTimeout(timeout); }
        }
        function hidePreview() { if (request) request.abort(); clearPreview(); }
        window.addEventListener('pagehide',hidePreview);
        window.addEventListener('pageshow',event => { if (event.persisted) preview(); });
        document.addEventListener('visibilitychange',() => { if (document.hidden) hidePreview(); else preview(); });
        preview();
        return;
    }
    if (root.dataset.public !== '1') return;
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
        setVisible(false);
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
                const inner = document.createElement('div');
                inner.className = 'csc-alert-inner';
                inner.append(label,title,message);
                if (policy && (row.category === 'weather' || row.category === 'cancellation')) {
                    const link = document.createElement('a');
                    link.href = policy;
                    link.textContent = 'View our winter weather policy';
                    inner.append(link);
                }
                card.append(inner);
                fragment.append(card);
            });
            root.replaceChildren(fragment);
            setVisible(true);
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
        const activeController = controller;
        const timeout = setTimeout(() => activeController.abort(), 8000);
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
