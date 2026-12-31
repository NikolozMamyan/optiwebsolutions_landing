import { Controller } from '@hotwired/stimulus';

const storageKey = 'optiwebsolutions-measure';

/** Mesure de fréquentation du site : ni cookie, ni identifiant conservé dans le navigateur. */
export default class extends Controller {
    static targets = ['choice', 'state'];
    static values = { url: String };

    connect() {
        this.describe();
        if (this.refused) return;
        this.key = [...crypto.getRandomValues(new Uint8Array(8))].map(byte => byte.toString(16).padStart(2, '0')).join('');
        this.seconds = 0;
        this.since = document.hidden ? null : performance.now();
        const query = new URLSearchParams(window.location.search);
        this.send({ p: window.location.pathname, r: this.origin(document.referrer), us: query.get('utm_source') ?? '', um: query.get('utm_medium') ?? '', uc: query.get('utm_campaign') ?? '' });

        this.listeners = new AbortController();
        const options = { signal: this.listeners.signal };
        document.addEventListener('visibilitychange', () => this.pause(), options);
        window.addEventListener('pagehide', () => this.pause(true), options);
        window.addEventListener('site:action', event => this.action(event.detail), options);
        document.addEventListener('click', event => {
            const href = event.target.closest?.('a[href]')?.getAttribute('href') ?? '';
            if (href.startsWith('https://wa.me/')) this.action('whatsapp');
            else if (href.startsWith('tel:')) this.action('phone');
            else if (href.startsWith('mailto:')) this.action('email');
        }, { ...options, capture: true });
    }

    disconnect() {
        this.listeners?.abort();
    }

    toggle() {
        try {
            if (this.stopped) localStorage.removeItem(storageKey);
            else localStorage.setItem(storageKey, 'off');
        } catch {}
        this.listeners?.abort();
        this.describe();
    }

    describe() {
        if (!this.hasChoiceTarget) return;
        const { on, off, offLabel, onLabel } = this.choiceTarget.dataset;
        this.choiceTarget.textContent = this.stopped ? onLabel : offLabel;
        this.stateTarget.textContent = this.refused ? off : on;
    }

    action(name) {
        if (this.key) this.send({ e: name, p: window.location.pathname });
    }

    pause(leaving = false) {
        if (document.hidden || leaving) {
            if (this.since === null) return;
            this.seconds += (performance.now() - this.since) / 1000;
            this.since = null;
            if (this.seconds >= 1) this.send({ t: Math.round(this.seconds) });
        } else {
            this.since = performance.now();
        }
    }

    send(data) {
        const body = new URLSearchParams({ k: this.key, ...data });
        if (!navigator.sendBeacon?.(this.urlValue, body)) fetch(this.urlValue, { method: 'POST', body, keepalive: true }).catch(() => {});
    }

    /** Seul le site d'origine est transmis, jamais l'adresse complète de la page précédente. */
    origin(address) {
        try {
            return new URL(address).origin;
        } catch {
            return '';
        }
    }

    get stopped() {
        try {
            return localStorage.getItem(storageKey) === 'off';
        } catch {
            return false;
        }
    }

    get refused() {
        return this.stopped || navigator.globalPrivacyControl === true || navigator.doNotTrack === '1';
    }
}
