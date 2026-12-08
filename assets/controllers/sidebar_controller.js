import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['panel', 'toggle'];

    toggle() {
        this.element.classList.contains('is-open') ? this.close() : this.open();
    }

    open() {
        this.element.classList.add('is-open');
        this.toggleTarget.setAttribute('aria-expanded', 'true');
    }

    close() {
        this.element.classList.remove('is-open');
        this.toggleTarget.setAttribute('aria-expanded', 'false');
    }
}
