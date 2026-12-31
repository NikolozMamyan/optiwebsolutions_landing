import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['stage', 'card', 'tab'];

    connect() {
        this.go(0);
    }

    go(index) {
        const count = this.cardTargets.length;
        this.index = (index + count) % count;
        this.cardTargets.forEach((card, position) => {
            let distance = (position - this.index + count) % count;
            if (distance > count / 2) distance -= count;
            card.style.setProperty('--d', distance);
            card.style.setProperty('--a', Math.abs(distance));
            card.classList.toggle('is-active', !distance);
            card.querySelector('.deck-copy').inert = Boolean(distance);
        });
        this.tabTargets.forEach((tab, position) => tab.setAttribute('aria-pressed', String(position === this.index)));
    }

    choose({ currentTarget }) {
        this.go(this.tabTargets.indexOf(currentTarget));
    }

    pick({ currentTarget }) {
        if (!this.swiped) this.go(this.cardTargets.indexOf(currentTarget));
    }

    previous() {
        this.go(this.index - 1);
    }

    next() {
        this.go(this.index + 1);
    }

    grab(event) {
        this.from = event.clientX;
        this.swiped = false;
    }

    release(event) {
        const distance = event.clientX - (this.from ?? event.clientX);
        if (Math.abs(distance) < 45) return;
        this.swiped = true;
        this.go(this.index + (distance < 0 ? 1 : -1));
        setTimeout(() => { this.swiped = false; });
    }
}
