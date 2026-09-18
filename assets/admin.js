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
        return data;
    };
    const run = async restart => {
        if (working) return;
        working = true;
        button.disabled = true;
        badge.className = 'socs-badge';
        badge.textContent = 'Checking';
        try {
            const data = await call(restart ? 'rebuild' : 'status');
            if (data.state.error) {
                badge.className = 'socs-badge is-error';
                badge.textContent = 'Retry scheduled';
                status.textContent = `Refresh delayed: ${data.state.error}. Automatic retries are scheduled. Existing search remains available.`;
            } else if (data.background && data.background.stalled) {
                badge.className = 'socs-badge is-error';
                badge.textContent = 'Background work waiting';
                status.textContent = data.background.message;
            } else if (data.pending || data.state.running || data.queued) {
                badge.textContent = 'Updating';
                status.textContent = `${data.state.processed || 0} posts processed. Updating in the background. Existing search remains available.`;
            } else if (data.background && data.background.search_error) {
                badge.className = 'socs-badge is-error';
                badge.textContent = 'Basic search available';
                status.textContent = `The full index needs attention: ${data.background.search_error}. Visitors can still search post titles.`;
            } else {
                badge.className = 'socs-badge ' + (data.posts ? 'is-ready' : 'is-muted');
                badge.textContent = data.posts ? 'Ready to search' : 'Index empty';
                status.textContent = data.posts ? `${Number(data.posts).toLocaleString()} posts indexed. Your search is up to date.` : 'Choose your content in Settings to build the index. Basic title search is available until it is ready.';
            }
        } catch (error) {
            badge.className = 'socs-badge is-error';
            badge.textContent = 'Needs attention';
            status.textContent = `Could not read index status: ${error.message}. This does not stop existing searches.`;
        } finally {
            working = false;
            button.disabled = false;
        }
    };
    button.addEventListener('click', () => run(true));
    document.addEventListener('socs:exclusion-saved', () => run(false));
    // Observe background work only. The dashboard is no longer the indexing worker.
    run(false);
    window.setInterval(() => { if (!document.hidden) run(false); }, 5000);
})();
