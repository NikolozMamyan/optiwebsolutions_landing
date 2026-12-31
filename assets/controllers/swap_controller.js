import { Controller } from '@hotwired/stimulus';

/**
 * Navigation sans rechargement du backoffice.
 * - <form data-swap> : envoi en arrière-plan, puis remplacement de la page affichée ;
 * - <a data-swap> et formulaires GET : idem, ou seulement l'élément désigné par data-swap="#id" ;
 * - sans JavaScript, tout continue de fonctionner avec des pages classiques.
 */
export default class extends Controller {
    static targets = ['main', 'nav', 'toasts'];

    connect() {
        this.current = window.location.pathname + window.location.search;
    }

    disconnect() {
        clearTimeout(this.timer);
        this.request?.abort();
    }

    submit(event) {
        const form = event.target;
        if (!form.matches('form[data-swap]') || event.defaultPrevented) return;
        event.preventDefault();
        if (form.method === 'get') return this.query(form);
        const data = new FormData(form);
        if (event.submitter?.name) data.append(event.submitter.name, event.submitter.value);
        this.post(form.getAttribute('action'), data, event.submitter, form);
    }

    filter({ target }) {
        const form = target.form;
        if (!form?.matches('form[data-swap]') || form.method !== 'get') return;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.query(form), target.matches('select') ? 0 : 260);
    }

    follow(event) {
        const opener = event.target.closest('[data-dialog-open]');
        if (opener) {
            const dialog = document.getElementById(opener.dataset.dialogOpen);
            if (dialog && !dialog.open) dialog.showModal();
            event.preventDefault();
            return;
        }
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a[data-swap]');
        if (link) {
            event.preventDefault();
            this.visit(link.href, { region: link.dataset.swap, push: true });
            return;
        }
        const row = event.target.closest('tr[data-href]');
        if (row && !event.target.closest('a, button, input, select, summary, form') && !window.getSelection().toString()) window.location.assign(row.dataset.href);
    }

    restore() {
        if (window.location.pathname + window.location.search !== this.current) this.visit(window.location.href);
    }

    query(form) {
        clearTimeout(this.timer);
        const url = new URL(form.getAttribute('action'), window.location.href);
        for (const [name, value] of new FormData(form)) if (value !== '') url.searchParams.set(name, value);
        this.visit(url, { region: form.dataset.swap });
    }

    async visit(url, { region = '', push = false } = {}) {
        const page = await this.load(url, { method: 'GET' });
        if (!page) return;
        this.remember(page.url, push);
        this.show(page.document, region);
    }

    async post(url, body, button, form) {
        if (form.dataset.sending) return;
        form.dataset.sending = '1';
        if (button) button.disabled = true;
        const page = await this.load(url, { method: 'POST', body });
        delete form.dataset.sending;
        if (button?.isConnected) button.disabled = false;
        if (!page) return;
        // Une action lancée depuis une liste filtrée ramène à cette liste, avec ses filtres.
        const here = new URL(window.location.href);
        ['fiche', 'nouvelle'].forEach(name => here.searchParams.delete(name));
        if (page.url.pathname === here.pathname && here.search && !page.url.search) {
            const list = await this.load(here, { method: 'GET' });
            if (list) {
                this.remember(here, false);
                this.show(list.document, '', page.document);
                return;
            }
        }
        const moved = page.url.pathname !== window.location.pathname;
        this.remember(page.url, moved);
        this.show(page.document);
        if (moved) window.scrollTo({ top: 0, behavior: 'instant' });
    }

    async load(url, options) {
        this.request?.abort();
        const request = this.request = new AbortController();
        this.element.classList.add('is-loading');
        try {
            const response = await fetch(url, { ...options, credentials: 'same-origin', headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, signal: request.signal });
            const target = new URL(response.url);
            if (target.pathname === '/admin/login') return void window.location.assign(target);
            if (response.status === 403) throw new Error('expired');
            if (!response.ok && response.status !== 422) throw new Error('failed');
            return { url: target, document: new DOMParser().parseFromString(await response.text(), 'text/html') };
        } catch (error) {
            if (error.name !== 'AbortError') this.warn(error.message === 'expired' ? 'Cette page a expiré. Rechargez-la, puis recommencez.' : 'L’action n’a pas abouti. Vérifiez votre connexion, puis réessayez.');
            return null;
        } finally {
            if (this.request === request) {
                this.request = null;
                this.element.classList.remove('is-loading');
            }
        }
    }

    show(page, region = '', messages = page) {
        const update = () => {
            const next = region && page.querySelector(region);
            const now = region && document.querySelector(region);
            if (next && now) {
                now.replaceWith(document.importNode(next, true));
            } else {
                this.mainTarget.replaceChildren(...[...page.querySelector('[data-swap-target="main"]').childNodes].map(node => document.importNode(node, true)));
                document.title = page.title;
            }
            this.navTarget.innerHTML = page.querySelector('[data-swap-target="nav"]').innerHTML;
            this.toastsTarget.append(...[...messages.querySelector('[data-swap-target="toasts"]').children].map(node => document.importNode(node, true)));
        };
        if (!region && document.startViewTransition && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) document.startViewTransition(update);
        else update();
    }

    remember(url, push) {
        const address = url.pathname + url.search + url.hash;
        window.history[push ? 'pushState' : 'replaceState']({}, '', address);
        this.current = url.pathname + url.search;
    }

    warn(message) {
        const toast = document.createElement('p');
        toast.className = 'toast is-error';
        toast.setAttribute('role', 'alert');
        toast.dataset.controller = 'toast';
        toast.dataset.action = 'click->toast#dismiss';
        toast.textContent = message;
        this.toastsTarget.append(toast);
    }
}
