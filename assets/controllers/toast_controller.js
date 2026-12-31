import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    connect() {
        if (!this.element.classList.contains('is-error')) this.timer = setTimeout(() => this.dismiss(), 4500);
    }

    disconnect() {
        clearTimeout(this.timer);
    }

    dismiss() {
        this.element.classList.add('is-leaving');
        setTimeout(() => this.element.remove(), 220);
    }
}
