import { esc } from './escape.js';

export function serviceIcon(item) {
    return `<span class="service-icon" data-icon="${esc(item.slug)}" aria-hidden="true">
        <svg focusable="false"><use href="/services.svg#${esc(item.slug)}"/></svg>
        <span>${esc(item.mark || item.name[0])}</span>
    </span>`;
}

const normalize = (text) => text.toLocaleLowerCase('ru').replace(/[\s-]+/g, '');

export function matches(catalog, value) {
    const query = normalize(value);
    if (!query) return catalog;
    const rank = (item) => {
        const names = [item.name, item.slug, ...(item.aliases || '').split(','),
            ...(item.plans || []).map((plan) => plan.legacyName)].filter(Boolean);
        return Math.max(...names.map((name) => {
            const key = normalize(name);
            if (!key) return 0;
            if (key === query) return 1000;
            if (query.includes(key)) return 200 + key.length;
            if (key.startsWith(query)) return 100;
            return key.includes(query) ? 1 : 0;
        }));
    };
    return catalog.map(item => ({ item, score: rank(item) }))
        .filter(entry => entry.score > 0)
        .sort((a, b) => b.score - a.score)
        .map(entry => entry.item);
}

export function suggestServices(form) {
    const input = form.elements.q;
    const list = form.querySelector('[role=listbox]');
    let catalog;
    let loading;
    let selected = -1;

    function close() {
        list.hidden = true;
        selected = -1;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    }

    function update() {
        close();
        const value = input.value.trim();
        if (!catalog || !value || document.activeElement !== input) return;
        const items = matches(catalog, value).slice(0, 5);
        if (!items.length) return;
        list.innerHTML = items.map((item, index) =>
            `<a href="${esc(item.path)}" tabindex="-1" id="suggestion-${index}" role="option" aria-selected="false">
                ${serviceIcon(item)}${esc(item.name)}
            </a>`).join('');
        list.hidden = false;
        list.scrollTop = 0;
        input.setAttribute('aria-expanded', 'true');
    }

    input.addEventListener('focus', async () => {
        try {
            loading ??= fetch(form.dataset.url).then(response => response.json());
            catalog = await loading;
            update();
        } catch {
            // The form still submits to the full catalog if suggestions are offline.
            loading = undefined;
        }
    });
    input.addEventListener('input', update);
    form.addEventListener('focusout', event => {
        if (!form.contains(event.relatedTarget)) close();
    });
    document.addEventListener('pointerdown', event => {
        if (!form.contains(event.target)) close();
    });
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape') close();
        if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
        if (list.hidden) update();
        if (list.hidden) return;
        event.preventDefault();
        const count = list.children.length;
        selected = event.key === 'ArrowDown' ? (selected + 1) % count : (selected <= 0 ? count - 1 : selected - 1);
        for (const option of list.children) option.setAttribute('aria-selected', 'false');
        const option = list.children[selected];
        option.setAttribute('aria-selected', 'true');
        option.scrollIntoView({ block: 'nearest' });
        input.setAttribute('aria-activedescendant', option.id);
    });
    form.addEventListener('submit', event => {
        if (list.hidden) return;
        event.preventDefault();
        location.assign(list.children[Math.max(0, selected)].href);
    });
}
