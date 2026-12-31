import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['dialog'];
    static values = { anchor: String, open: Boolean };

    connect() {
        this.checkAnchor = () => { if (this.anchorValue && window.location.hash === `#${this.anchorValue}`) this.reveal(); };
        window.addEventListener('hashchange', this.checkAnchor);
        this.checkAnchor();
        if (this.openValue) this.reveal();
    }

    disconnect() {
        window.removeEventListener('hashchange', this.checkAnchor);
    }

    reveal() {
        if (!this.dialogTarget.open) this.dialogTarget.showModal();
        // L'adresse redevient neutre : recharger la page ne rouvre pas la fenêtre.
        if (this.anchorValue || this.openValue) {
            const url = new URL(window.location.href);
            url.hash = '';
            url.searchParams.delete('fiche');
            window.history.replaceState({}, '', url.pathname + url.search);
        }
    }

    open() {
        this.dialogTarget.showModal();
    }

    close() {
        this.dialogTarget.close();
    }

    backdrop(event) {
        if (event.target === this.dialogTarget) this.close();
    }
}
