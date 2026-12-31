import { Controller } from '@hotwired/stimulus';

const plain = text => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

/** Recherche et raccourcis du backoffice, ouverts avec Ctrl + K ou « / ». */
export default class extends Controller {
    static targets = ['dialog', 'input', 'list', 'shortcuts'];
    static values = { url: String, icons: String };

    connect() {
        this.shortcuts = JSON.parse(this.shortcutsTarget.content.textContent);
    }

    disconnect() {
        clearTimeout(this.timer);
        this.request?.abort();
    }

    shortcut(event) {
        const typing = event.target.closest?.('input, textarea, select, [contenteditable]');
        if ((event.key.toLowerCase() === 'k' && (event.ctrlKey || event.metaKey)) || (event.key === '/' && !typing && !document.querySelector('dialog[open]'))) {
            event.preventDefault();
            this.open();
        }
    }

    open() {
        if (this.dialogTarget.open) return;
        this.inputTarget.value = '';
        this.dialogTarget.showModal();
        this.render(this.matching(''));
        this.inputTarget.focus();
    }

    backdrop(event) {
        if (event.target === this.dialogTarget) this.dialogTarget.close();
    }

    closed() {
        clearTimeout(this.timer);
        this.request?.abort();
    }

    search() {
        const query = this.inputTarget.value.trim();
        clearTimeout(this.timer);
        this.request?.abort();
        this.render(this.matching(query));
        if (query.length < 2) return;
        this.timer = setTimeout(async () => {
            this.request = new AbortController();
            try {
                const response = await fetch(`${this.urlValue}?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: this.request.signal });
                if (response.ok) this.render([...await response.json(), ...this.matching(query)], true);
            } catch {}
        }, 160);
    }

    matching(query) {
        const words = plain(query).split(/\s+/).filter(Boolean);
        return this.shortcuts.filter(item => words.every(word => plain(item.title).includes(word))).map(item => ({ ...item, group: item.title.startsWith('Nouve') ? 'Créer' : 'Aller à' }));
    }

    render(items, searched = false) {
        this.options = [];
        const nodes = [];
        let group = null;
        for (const item of items) {
            if (item.group !== group) {
                group = item.group;
                const title = document.createElement('p');
                title.textContent = group;
                nodes.push(title);
            }
            const link = document.createElement('a');
            link.href = item.url;
            link.id = `palette-option-${this.options.length}`;
            link.setAttribute('role', 'option');
            link.tabIndex = -1;
            const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
            icon.setAttribute('class', 'icon');
            icon.setAttribute('aria-hidden', 'true');
            use.setAttribute('href', `${this.iconsValue}#${item.icon}`);
            icon.append(use);
            const label = document.createElement('span');
            label.textContent = item.title;
            link.append(icon, label);
            if (item.detail) {
                const detail = document.createElement('small');
                detail.textContent = item.detail;
                link.append(detail);
            }
            link.addEventListener('mousemove', () => this.select(this.options.indexOf(link)));
            link.addEventListener('click', () => this.dialogTarget.close());
            this.options.push(link);
            nodes.push(link);
        }
        if (!nodes.length) {
            const empty = document.createElement('p');
            empty.className = 'palette-empty';
            empty.textContent = searched || this.inputTarget.value.trim().length < 2 ? 'Aucun résultat. Essayez un nom, un numéro ou une adresse e-mail.' : 'Recherche…';
            nodes.push(empty);
        }
        this.listTarget.replaceChildren(...nodes);
        this.select(0);
    }

    select(index) {
        if (!this.options.length) return this.inputTarget.removeAttribute('aria-activedescendant');
        this.index = (index + this.options.length) % this.options.length;
        this.options.forEach((option, position) => option.setAttribute('aria-selected', String(position === this.index)));
        this.inputTarget.setAttribute('aria-activedescendant', this.options[this.index].id);
    }

    keydown(event) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            this.select(this.index + (event.key === 'ArrowDown' ? 1 : -1));
            this.options[this.index]?.scrollIntoView({ block: 'nearest' });
        } else if (event.key === 'Enter') {
            event.preventDefault();
            this.options[this.index]?.click();
        }
    }
}
