import { Controller } from '@hotwired/stimulus';

const euro = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });

/** Devis → facture : montre sur la barre ce que la prochaine facture va couvrir. */
export default class extends Controller {
    static targets = ['form', 'deposit', 'amount', 'label', 'next'];
    static values = { total: Number, billed: Number };

    connect() {
        this.update();
    }

    share({ params }) {
        this.amountTarget.value = (Math.round(this.totalValue * params.share) / 100).toFixed(2).replace('.', ',');
        this.update();
    }

    update() {
        if (!this.hasFormTarget) return;
        const deposit = this.formTarget.elements.mode.value === 'deposit';
        const remaining = Math.max(0, this.totalValue - this.billedValue);
        const typed = Number(this.amountTarget.value.replace(/\s/g, '').replace(',', '.')) || 0;
        const amount = deposit ? typed : remaining;
        this.depositTarget.hidden = !deposit;
        this.amountTarget.required = deposit;
        this.amountTarget.setCustomValidity(deposit && (typed <= 0 || typed >= remaining) ? `Indiquez un montant compris entre 0 et ${euro.format(remaining)}.` : '');
        this.labelTarget.textContent = euro.format(amount);
        this.nextTarget.style.left = `${this.billedValue / this.totalValue * 100}%`;
        this.nextTarget.style.width = `${Math.min(remaining, amount) / this.totalValue * 100}%`;
    }
}
