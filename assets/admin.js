(() => {
    'use strict';
    const button = document.getElementById('socs-rebuild');
    const status = document.getElementById('socs-status');
    const badge = document.getElementById('socs-index-badge');
    if (!button) return;
    let working = false;
    const call = async action => {
        const response = await fetch(socsConfig.url + action, {
            method: action === 'status' ? 'GET' : 'POST', headers: { 'X-WP-Nonce': socsConfig.nonce }, credentials: 'same-origin'
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'Index request failed.');
        document.dispatchEvent(new CustomEvent('socs:index-status', { detail: data }));
        if (data.state.error) throw new Error(data.state.error);
        return data;
    };
    const run = async restart => {
        if (working) return;
        working = true;
        button.disabled = true;
        badge.className = 'socs-badge';
        badge.textContent = 'Checking';
        try {
            let data = await call(restart ? 'rebuild' : 'status');
            while (data.pending || data.state.running || data.queued) {
                badge.textContent = 'Updating';
                status.textContent = `${data.state.processed || 0} posts processed. Building the index…`;
                data = await call('batch');
            }
            badge.className = 'socs-badge ' + (data.posts ? 'is-ready' : 'is-muted');
            badge.textContent = data.posts ? 'Ready to search' : 'Index empty';
            status.textContent = data.posts ? `${Number(data.posts).toLocaleString()} posts indexed. Your search is up to date.` : 'Choose your content in Settings, then rebuild the index to start searching.';
        } catch (error) {
            badge.className = 'socs-badge is-error';
            badge.textContent = 'Needs attention';
            status.textContent = `Index paused: ${error.message}`;
        } finally {
            working = false;
            button.disabled = false;
        }
    };
    button.addEventListener('click', () => run(true));
    document.addEventListener('socs:exclusion-saved', () => run(false));
    // Saving settings reloads this page. Resume queued work without relying on site traffic.
    run(false);
})();
