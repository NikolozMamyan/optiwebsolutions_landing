import { Controller } from '@hotwired/stimulus';

/** Referme un menu <details> au clic extérieur ou avec Échap. */
export default class extends Controller {
    outside(event) {
        if (this.element.open && (!this.element.contains(event.target) || event.target.closest('a'))) this.element.open = false;
    }

    close() {
        this.element.open = false;
        this.element.querySelector('summary').focus();
    }
}
