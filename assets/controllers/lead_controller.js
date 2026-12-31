import { Controller } from '@hotwired/stimulus';

/** Formulaire court des pages d'offre. */
export default class extends Controller {
    static targets = ['form', 'label', 'error', 'done'];
    static values = { labels: Object };

    clear({ target }) {
        target.setCustomValidity?.('');
        this.errorTarget.hidden = true;
    }

    async submit(event) {
        event.preventDefault();
        if (this.busy) return;
        const { name, message } = this.formTarget.elements;
        const [firstName, ...rest] = name.value.trim().split(/\s+/);
        name.setCustomValidity(rest.length ? '' : this.labelsValue.name);
        message.value = message.value.trim();
        if (!this.formTarget.reportValidity()) return;

        const data = new FormData(this.formTarget);
        data.delete('name');
        data.append('firstName', firstName);
        data.append('lastName', rest.join(' '));
        const button = this.formTarget.querySelector('[type=submit]');
        const label = this.labelTarget.textContent;
        this.busy = button.disabled = true;
        this.labelTarget.textContent = this.labelsValue.sending;
        try {
            const response = await fetch(this.formTarget.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const result = await response.json();
            if (response.ok && result.success) return this.finish();
            for (const [field, text] of Object.entries(result.errors ?? {})) this.formTarget.elements.namedItem(['firstName', 'lastName'].includes(field) ? 'name' : field)?.setCustomValidity(text);
            this.formTarget.reportValidity();
            this.fail(response.status === 429 ? this.labelsValue.limit : response.status === 403 ? this.labelsValue.session : this.labelsValue.error);
        } catch {
            this.fail(this.labelsValue.error);
        } finally {
            this.busy = button.disabled = false;
            this.labelTarget.textContent = label;
        }
    }

    finish() {
        window.dispatchEvent(new CustomEvent('site:action', { detail: 'request_sent' }));
        this.formTarget.hidden = true;
        this.doneTarget.hidden = false;
        this.doneTarget.querySelector('h3').focus({ preventScroll: true });
    }

    fail(text) {
        this.errorTarget.textContent = text;
        this.errorTarget.hidden = false;
    }
}
