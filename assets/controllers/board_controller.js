import { Controller } from '@hotwired/stimulus';

/** Glisser une fiche d'une étape à l'autre. Au clavier et au doigt, l'étape se change dans la fiche. */
export default class extends Controller {
    static targets = ['column'];

    start(event) {
        this.card = event.currentTarget;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', this.card.dataset.id);
        requestAnimationFrame(() => this.card?.classList.add('is-dragged'));
        this.element.classList.add('is-dragging');
    }

    end() {
        this.card?.classList.remove('is-dragged');
        this.element.classList.remove('is-dragging');
        this.columnTargets.forEach(column => column.classList.remove('is-over'));
        this.card = null;
    }

    over(event) {
        if (!this.card) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        this.columnTargets.forEach(column => column.classList.toggle('is-over', column === event.currentTarget));
    }

    leave(event) {
        if (!event.currentTarget.contains(event.relatedTarget)) event.currentTarget.classList.remove('is-over');
    }

    drop(event) {
        event.preventDefault();
        const column = event.currentTarget;
        const card = this.card;
        if (!card || card.closest('[data-status]') === column) return;
        column.querySelector('.board-empty')?.remove();
        column.querySelector('.board-cards').prepend(card);
        const form = card.querySelector(':scope > form');
        form.elements.status.value = column.dataset.status;
        form.requestSubmit();
    }
}
