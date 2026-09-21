(() => {
    'use strict';
    const root = document.querySelector('.socs-admin');
    if (!root) return;
    const sections = [...root.querySelectorAll('[data-socs-section]')];
    const navigation = [...root.querySelectorAll('[data-socs-nav]')];
    const showSection = (focus = false) => {
        const id = sections.some(section => '#' + section.id === location.hash) ? location.hash.slice(1) : 'overview';
        sections.forEach(section => { section.hidden = section.id !== id; });
        navigation.forEach(link => {
            if (link.dataset.socsNav === id) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        if (focus) document.getElementById('socs-heading-' + id).focus({ preventScroll: true });
    };
    root.classList.add('is-enhanced');
    showSection();
    window.addEventListener('hashchange', () => showSection(true));

    // Browser-provided language names avoid another library or a network request.
    let languageNames;
    try { languageNames = new Intl.DisplayNames(['en'], { type: 'language' }); } catch (_) { /* Codes remain a usable fallback. */ }
    const languageLabel = code => {
        try { return languageNames?.of(code.replaceAll('_', '-')) || code; } catch (_) { return code; }
    };
    root.querySelectorAll('.socs-search select[name="language"] option').forEach(option => {
        option.textContent = languageLabel(option.value);
    });
    const formatLanguage = cell => {
        const code = cell.dataset.languageCode;
        const name = document.createTextNode(languageLabel(code));
        const small = document.createElement('small');
        small.textContent = code;
        cell.replaceChildren(name, small);
    };
    root.querySelectorAll('[data-language-code]').forEach(formatLanguage);
    document.addEventListener('socs:index-status', event => {
        const data = event.detail;
        for (const [name, value] of Object.entries({ posts: data.posts, languages: data.languages.length, queued: data.queued })) {
            root.querySelector(`[data-socs-stat="${name}"]`).textContent = Number(value).toLocaleString();
        }
        const rows = document.getElementById('socs-language-rows');
        rows.replaceChildren();
        for (const language of data.languages) {
            const row = document.createElement('tr');
            const label = document.createElement('th');
            label.scope = 'row';
            label.dataset.languageCode = language.language;
            formatLanguage(label);
            row.append(label);
            for (const value of [language.documents, language.translated_segments]) {
                const cell = document.createElement('td');
                cell.textContent = Number(value).toLocaleString();
                row.append(cell);
            }
            rows.append(row);
        }
        if (!data.languages.length) {
            const row = rows.insertRow();
            const cell = row.insertCell();
            cell.colSpan = 3;
            cell.textContent = 'No indexed languages yet. Choose your content in Settings, then rebuild the index.';
        }
    });

    const form = document.getElementById('socs-settings-form');
    const ruleRows = document.getElementById('socs-rule-rows');
    const addRule = document.getElementById('socs-add-rule');
    let nextRule = ruleRows.children.length;
    const updateRuleCount = () => {
        const count = ruleRows.children.length;
        addRule.disabled = count >= 100;
        document.getElementById('socs-rule-count').textContent = `${count} / 100 rows`;
    };
    addRule.addEventListener('click', () => {
        if (ruleRows.children.length >= 100) return;
        const fragment = document.getElementById('socs-rule-template').content.cloneNode(true);
        fragment.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace('__INDEX__', nextRule); });
        nextRule++;
        ruleRows.append(fragment);
        updateRuleCount();
        ruleRows.lastElementChild.querySelector('input').focus();
        form.dispatchEvent(new Event('change'));
    });
    ruleRows.addEventListener('click', event => {
        if (!event.target.closest('.socs-remove-rule')) return;
        const row = event.target.closest('.socs-rule-row');
        const next = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        updateRuleCount();
        (next?.querySelector('input') || addRule).focus();
        form.dispatchEvent(new Event('change'));
    });
    ruleRows.addEventListener('input', () => form.dispatchEvent(new Event('change')));
    updateRuleCount();
    const settingsSnapshot = () => JSON.stringify([...new FormData(form)].filter(([key]) => key.startsWith('socs_settings[')));
    const initialSettings = settingsSnapshot();
    let dirty = false;
    form.addEventListener('change', () => {
        dirty = settingsSnapshot() !== initialSettings;
        root.querySelector('.socs-save-bar').classList.toggle('is-dirty', dirty);
        document.getElementById('socs-save-state').textContent = dirty ? 'You have unsaved changes.' : 'Changes to content selection require a fresh index.';
        form.querySelectorAll('.socs-type').forEach(type => {
            type.querySelector('.socs-field-count').textContent = type.querySelectorAll('input[type="checkbox"]:checked').length + ' selected';
        });
    });
    form.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', event => {
        if (dirty) { event.preventDefault(); event.returnValue = ''; }
    });
    root.querySelectorAll('[data-socs-field-filter]').forEach(input => {
        input.addEventListener('input', () => {
            const fields = input.closest('.socs-type').querySelector('.socs-fields');
            let visible = 0;
            fields.querySelectorAll('label').forEach(label => {
                label.hidden = !label.textContent.toLowerCase().includes(input.value.trim().toLowerCase());
                if (!label.hidden) visible++;
            });
            fields.querySelector('.socs-no-fields').hidden = visible > 0;
        });
    });
    root.querySelector('.socs-form').addEventListener('submit', () => { root.querySelector('.socs-tester-empty').hidden = true; });
})();
