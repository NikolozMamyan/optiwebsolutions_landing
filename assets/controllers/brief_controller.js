import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['form', 'step', 'counter', 'bar', 'back', 'nextLabel', 'error', 'maker', 'title', 'blocks', 'facts', 'done'];
    static values = { presets: Object, labels: Object };

    connect() {
        this.next = this.nextLabelTarget.textContent;
        this.step = 0;
        const type = this.checked('type');
        if (type) {
            this.applyPreset(type.value);
            this.go(1, false);
        }
        this.draw();
    }

    disconnect() {
        this.request?.abort();
    }

    changed({ target }) {
        if (target.name === 'type') this.applyPreset(target.value);
        this.errorTarget.hidden = true;
        this.draw();
    }

    applyPreset(type) {
        this.parts.forEach(input => { input.checked = this.presetsValue[type].includes(input.value); });
    }

    back() {
        this.go(this.step - 1);
    }

    go(step, focus = true) {
        this.step = step;
        this.stepTargets.forEach((element, index) => { element.hidden = index !== step; });
        this.barTargets.forEach((bar, index) => bar.classList.toggle('is-on', index <= step));
        this.counterTarget.textContent = this.labelsValue.step.replace('%now%', step + 1).replace('%count%', this.stepTargets.length);
        this.backTarget.hidden = !step;
        this.nextLabelTarget.textContent = step === this.stepTargets.length - 1 ? this.labelsValue.send : this.next;
        this.errorTarget.hidden = true;
        if (!focus) return;
        const legend = this.stepTargets[step].querySelector('legend');
        legend.focus({ preventScroll: true });
        if (this.formTarget.getBoundingClientRect().top < 0) this.formTarget.scrollIntoView({ block: 'start' });
    }

    submit(event) {
        event.preventDefault();
        if (this.step === 0 && !this.checked('type')) return this.fail(this.labelsValue.pick);
        if (this.step < this.stepTargets.length - 1) return this.go(this.step + 1);
        this.send();
    }

    clear({ target }) {
        target.setCustomValidity?.('');
    }

    async send() {
        if (this.request) return;
        const fields = this.formTarget.elements;
        for (const name of ['firstName', 'lastName']) fields[name].setCustomValidity(fields[name].value.trim() ? '' : this.labelsValue.required);
        const invalid = [...this.stepTargets.at(-1).querySelectorAll('input, textarea')].find(field => !field.checkValidity());
        if (invalid) return invalid.reportValidity();

        const data = new FormData();
        for (const name of ['_token', 'firstName', 'lastName', 'email', 'phone']) data.append(name, fields[name].value);
        data.append('message', this.summary);
        const button = this.formTarget.querySelector('[type=submit]');
        this.request = new AbortController();
        button.disabled = true;
        this.nextLabelTarget.textContent = this.labelsValue.sending;
        try {
            const response = await fetch(this.formTarget.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: this.request.signal });
            const result = await response.json();
            if (response.ok && result.success) return this.finish();
            for (const [name, message] of Object.entries(result.errors ?? {})) fields.namedItem(name)?.setCustomValidity(message);
            [...fields].find(field => !field.checkValidity())?.reportValidity();
            this.fail(response.status === 429 ? this.labelsValue.limit : response.status === 403 ? this.labelsValue.session : this.labelsValue.error);
        } catch (error) {
            if (error.name !== 'AbortError') this.fail(this.labelsValue.error);
        } finally {
            this.request = null;
            button.disabled = false;
            this.nextLabelTarget.textContent = this.labelsValue.send;
        }
    }

    finish() {
        window.dispatchEvent(new CustomEvent('site:action', { detail: 'request_sent' }));
        this.formTarget.hidden = true;
        this.doneTarget.hidden = false;
        this.doneTarget.querySelector('h2').focus({ preventScroll: true });
        this.doneTarget.scrollIntoView({ block: 'center' });
        this.makerTarget.classList.add('is-sent');
    }

    fail(message) {
        this.errorTarget.textContent = message;
        this.errorTarget.hidden = false;
    }

    async copy({ currentTarget }) {
        const label = currentTarget.querySelector('span');
        try {
            await navigator.clipboard.writeText(this.summary);
            label.textContent = this.labelsValue.copied;
            setTimeout(() => { label.textContent = this.labelsValue.copy; }, 2200);
        } catch {}
    }

    draw() {
        const type = this.checked('type');
        this.makerTarget.dataset.kind = type?.value ?? 'empty';
        if (type) this.titleTarget.textContent = type.dataset.label;
        const chosen = new Set(this.parts.filter(input => input.checked).map(input => input.value));
        let order = 0;
        for (const block of this.blocksTarget.children) {
            const visible = chosen.has(block.dataset.part);
            if (visible && block.hidden) block.style.setProperty('--i', order++);
            block.hidden = !visible;
        }
        this.factsTarget.replaceChildren(...['start', 'when', 'budget'].flatMap(name => {
            const value = this.checked(name)?.value;
            if (!value) return [];
            const row = document.createElement('div');
            const term = document.createElement('dt');
            const detail = document.createElement('dd');
            term.textContent = this.labelsValue[name];
            detail.textContent = value;
            row.append(term, detail);
            return [row];
        }));
    }

    checked(name) {
        return this.formTarget.querySelector(`input[name="${name}"]:checked`);
    }

    get parts() {
        return [...this.formTarget.querySelectorAll('input[name="part"]')];
    }

    get summary() {
        const labels = this.labelsValue;
        const parts = this.parts.filter(input => input.checked).map(input => input.dataset.label).join(', ');
        const note = this.formTarget.elements.note.value.trim();
        return [
            [labels.type, this.checked('type')?.dataset.label], [labels.parts, parts],
            ...['start', 'when', 'budget'].map(name => [labels[name], this.checked(name)?.value]),
        ].filter(([, value]) => value).map(([label, value]) => `${label} : ${value}`).join('\n') + (note ? `\n\n${labels.message} :\n${note}` : '');
    }
}
