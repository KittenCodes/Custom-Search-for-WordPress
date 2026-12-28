(() => {
    'use strict';
    document.querySelectorAll('.socs-search').forEach(root => {
        const form = root.querySelector('form');
        const list = root.querySelector('.socs-results');
        const message = root.querySelector('.socs-message');
        const pagination = root.querySelector('.socs-pagination');
        let controller;
        // Ignore responses from a search superseded by another request.
        let sequence = 0;
        const search = async page => {
            controller?.abort();
            controller = new AbortController();
            const request = ++sequence;
            root.setAttribute('aria-busy', 'true');
            message.textContent = 'Searching…';
            list.replaceChildren();
            pagination.replaceChildren();
            const params = new URLSearchParams(new FormData(form));
            params.set('page', page);
            try {
                const response = await fetch(socsConfig.url + 'search?' + params, {
                    headers: { 'X-WP-Nonce': socsConfig.nonce }, signal: controller.signal, credentials: 'same-origin'
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || 'Search could not be completed.');
                if (request !== sequence) return;
                message.textContent = `${data.total}${data.capped ? '+' : ''} ${data.total === 1 && !data.capped ? 'result' : 'results'}` + (root.dataset.tester === '1' ? ` · ${data.query_ms} ms in search · ${data.engine}` : '');
                if (data.language_fallback && data.total) message.textContent += ' · Matches found in other languages';
                for (const result of data.results) {
                    const item = document.createElement('li');
                    const heading = document.createElement('h3');
                    const link = document.createElement('a');
                    link.textContent = result.title;
                    link.href = result.url;
                    heading.append(link);
                    const excerpt = document.createElement('p');
                    excerpt.textContent = result.excerpt;
                    item.append(heading, excerpt);
                    if (data.language_fallback) {
                        const language = document.createElement('small');
                        language.textContent = `Matched language: ${result.language_label}`;
                        item.append(language);
                    }
                    if (root.dataset.tester === '1') {
                        const detail = document.createElement('small');
                        detail.textContent = `${result.post_type} · #${result.id} · ${result.sources.join(', ')} · ${result.translated_segments} translated segments`;
                        item.append(detail);
                    }
                    list.append(item);
                }
                for (const [label, target] of [['Previous', page - 1], ['Next', page + 1]]) {
                    if (target < 1 || target > data.pages) continue;
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = label;
                    button.addEventListener('click', () => search(target));
                    pagination.append(button);
                }
            } catch (error) {
                if (request === sequence && error.name !== 'AbortError') message.textContent = error.message;
            } finally {
                if (request === sequence) root.removeAttribute('aria-busy');
            }
        };
        form.addEventListener('submit', event => { event.preventDefault(); search(1); });
    });
})();
