(() => {
    'use strict';
    const root = document.getElementById('socs-exclusions');
    if (!root) return;
    const form = root.querySelector('form');
    const list = document.getElementById('socs-exclusion-list');
    const message = document.getElementById('socs-exclusion-message');
    const pagination = root.querySelector('nav');
    let loaded = false;
    let requestNumber = 0;
    // Keep the list in place while a checkbox update is being saved.
    let saving = 0;
    const request = async (path, options = {}) => {
        const response = await fetch(socsConfig.url + path, {
            credentials: 'same-origin', ...options,
            headers: { 'X-WP-Nonce': socsConfig.nonce, 'Content-Type': 'application/json' },
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'The request could not be completed.');
        return data;
    };
    const load = async (page = 1) => {
        if (saving) return;
        loaded = true;
        const current = ++requestNumber;
        root.setAttribute('aria-busy', 'true');
        message.textContent = 'Finding posts…';
        list.replaceChildren();
        pagination.replaceChildren();
        const params = new URLSearchParams({ q: form.elements.q.value, page, excluded: form.elements.excluded.checked ? 'true' : 'false' });
        try {
            const data = await request('exclusions?' + params);
            if (current !== requestNumber) return;
            message.textContent = data.posts.length ? 'Tick a post to exclude it, or untick it to include it again.' : 'No matching posts. Change the search or the excluded-only filter.';
            for (const post of data.posts) {
                const label = document.createElement('label');
                label.className = 'socs-exclusion-row';
                const check = document.createElement('input');
                check.type = 'checkbox';
                check.checked = post.excluded;
                check.setAttribute('aria-label', 'Exclude ' + (post.title || 'Untitled post') + ' from site search');
                const copy = document.createElement('span');
                const title = document.createElement('strong');
                title.textContent = post.title || 'Untitled post';
                const detail = document.createElement('small');
                detail.textContent = `${post.type} · #${post.id} · ${post.status}`;
                copy.append(title, detail);
                const status = document.createElement('span');
                status.className = 'socs-badge is-muted';
                status.textContent = post.excluded ? 'Excluded' : 'Not excluded';
                label.append(check, copy, status);
                list.append(label);
                check.addEventListener('change', async () => {
                    const desired = check.checked;
                    check.disabled = true;
                    saving++;
                    status.textContent = 'Saving…';
                    try {
                        const saved = await request('exclusions/' + post.id, { method: 'POST', body: JSON.stringify({ excluded: desired }) });
                        check.checked = saved.excluded;
                        status.textContent = saved.excluded ? 'Excluded' : 'Not excluded';
                        message.textContent = saved.excluded ? 'Saved. This post is excluded in every language.' : 'Saved. This post can appear again after indexing, if its content type is selected and it is eligible.';
                        document.dispatchEvent(new CustomEvent('socs:exclusion-saved'));
                    } catch (error) {
                        check.checked = !desired;
                        status.textContent = check.checked ? 'Excluded' : 'Not excluded';
                        message.textContent = error.message;
                    } finally { check.disabled = false; saving--; }
                });
            }
            for (const [text, target] of [['Previous', page - 1], ['Next', page + 1]]) {
                if (target < 1 || target > data.pages) continue;
                const button = document.createElement('button');
                button.type = 'button'; button.className = 'button'; button.textContent = text;
                button.addEventListener('click', () => load(target));
                pagination.append(button);
            }
        } catch (error) { if (current === requestNumber) message.textContent = error.message; }
        finally { if (current === requestNumber) root.removeAttribute('aria-busy'); }
    };
    form.addEventListener('submit', event => { event.preventDefault(); load(); });
    form.elements.excluded.addEventListener('change', () => load());
    const maybeLoad = () => { if (!loaded && location.hash === '#settings') load(); };
    window.addEventListener('hashchange', maybeLoad);
    window.addEventListener('beforeunload', event => { if (saving) { event.preventDefault(); event.returnValue = ''; } });
    maybeLoad();
})();
