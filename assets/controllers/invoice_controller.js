import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['items', 'item', 'template', 'gross', 'discounts', 'total', 'type', 'status', 'paymentField', 'paidField', 'recurrenceField', 'dueLabel'];
    static values = { nextIndex: Number, deducted: Number };

    connect() {
        this.calculate();
        this.changeType();
    }

    add() {
        if (this.itemTargets.length >= 100) return;
        const markup = this.templateTarget.innerHTML.replaceAll('__index__', String(this.nextIndexValue++));
        this.itemsTarget.insertAdjacentHTML('beforeend', markup);
        this.calculate();
        this.itemTargets.at(-1).querySelector('textarea').focus();
    }

    remove(event) {
        if (this.itemTargets.length <= 1) return;
        event.currentTarget.closest('[data-invoice-target="item"]').remove();
        this.calculate();
    }

    changeType() {
        if (!this.hasTypeTarget) return;
        const quote = this.typeTarget.value === 'quote';
        this.paymentFieldTarget.hidden = quote;
        this.recurrenceFieldTarget.hidden = quote;
        this.dueLabelTarget.textContent = quote ? 'Valable jusqu’au' : 'À régler avant le';
        if (quote) {
            this.statusTarget.value = 'unpaid';
            this.recurrenceFieldTarget.querySelector('select').value = '';
        }
        this.changeStatus();
        const subtitle = this.element.querySelector('[name="texts[subtitle]"]');
        if (['Document de facturation', 'Proposition commerciale'].includes(subtitle.value)) {
            subtitle.value = quote ? 'Proposition commerciale' : 'Document de facturation';
        }
    }

    changeStatus() {
        this.paidFieldTarget.hidden = this.statusTarget.value !== 'paid';
        if (this.paidFieldTarget.hidden) this.paidFieldTarget.querySelector('input').value = '';
    }

    /** Reprend une prestation du catalogue, dans la première ligne encore vide ou dans une nouvelle. */
    pick({ currentTarget }) {
        if (!currentTarget.value) return;
        const chosen = JSON.parse(currentTarget.value);
        currentTarget.value = '';
        const count = this.itemTargets.length;
        if (!this.itemTargets.some(item => !item.querySelector('textarea').value.trim())) {
            this.add();
            if (this.itemTargets.length === count) return;
        }
        const line = this.itemTargets.find(item => !item.querySelector('textarea').value.trim());
        line.querySelector('textarea').value = chosen.description;
        line.querySelector('[data-line-value="price"]').value = chosen.price;
        line.querySelector('[type="checkbox"]').checked = chosen.showDetails;
        line.querySelector('[data-line-value="quantity"]').focus();
        this.calculate();
    }

    calculate() {
        let gross = 0n;
        let discounts = 0n;
        this.itemTargets.forEach((item, index) => {
            const read = (field, max) => {
                const value = item.querySelector(`[data-line-value="${field}"]`).value;
                if (!/^\d{1,7}(?:\.\d{0,2})?$/.test(value)) return 0n;
                const [whole, decimals = ''] = value.split('.');
                const cents = BigInt(whole) * 100n + BigInt(decimals.padEnd(2, '0'));
                return cents <= max ? cents : 0n;
            };
            const lineGross = (read('quantity', 100000000n) * read('price', 100000000n) + 50n) / 100n;
            const discount = (lineGross * read('discount', 10000n) + 5000n) / 10000n;
            gross += lineGross;
            discounts += discount;
            item.querySelector('[data-line-number]').textContent = String(index + 1);
            item.querySelector('[data-line-total]').textContent = this.currency(lineGross - discount);
            item.querySelector('[data-action="invoice#remove"]').disabled = this.itemTargets.length <= 1;
        });
        this.grossTarget.textContent = this.currency(gross);
        this.discountsTarget.textContent = `− ${this.currency(discounts)}`;
        this.totalTarget.textContent = this.currency(gross - discounts - BigInt(Math.round(this.deductedValue * 100)));
    }

    currency(cents) {
        if (cents < 0n) return `− ${this.currency(-cents)}`;
        const whole = (cents / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        return `${whole},${(cents % 100n).toString().padStart(2, '0')} €`;
    }
}
