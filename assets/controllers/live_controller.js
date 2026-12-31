import { Controller } from '@hotwired/stimulus';

/** Actualise le nombre de visiteurs présents, seulement quand l'onglet est visible. */
export default class extends Controller {
    static values = { url: String };

    connect() {
        this.timer = setInterval(() => this.refresh(), 20000);
    }

    disconnect() {
        clearInterval(this.timer);
        this.request?.abort();
    }

    async refresh() {
        if (document.hidden) return;
        this.request = new AbortController();
        try {
            const response = await fetch(this.urlValue, { credentials: 'same-origin', signal: this.request.signal });
            const page = response.ok && !response.redirected ? new DOMParser().parseFromString(await response.text(), 'text/html') : null;
            const next = page?.querySelector('#live');
            if (next) this.element.replaceChildren(...[...next.childNodes].map(node => document.importNode(node, true)));
        } catch {}
    }
}
