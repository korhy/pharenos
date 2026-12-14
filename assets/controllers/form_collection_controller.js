import { Controller } from '@hotwired/stimulus';

/*
 * Adds and removes the rows of a Symfony CollectionType from its prototype.
 * Markup: data-controller="form-collection", the prototype HTML in data-form-collection-prototype-value
 * (with the __name__ placeholder), the next index in data-form-collection-index-value, an optional
 * data-form-collection-max-value, a list target holding the rows (each marked as an item target), and
 * buttons with data-action="form-collection#add" / "form-collection#remove".
 */
export default class extends Controller {
    static targets = ['list', 'item', 'addButton'];
    static values = { prototype: String, index: Number, max: Number };

    connect() {
        // The add button is rendered disabled: it only works once this controller is connected.
        this.addButtonTargets.forEach((button) => {
            button.disabled = false;
        });
    }

    add() {
        if (this.maxValue > 0 && this.itemTargets.length >= this.maxValue) {
            return;
        }

        const html = this.prototypeValue.replaceAll('__name__', String(this.indexValue));
        this.indexValue += 1;

        const template = document.createElement('template');
        template.innerHTML = html.trim();
        const row = template.content.firstElementChild;
        this.listTarget.append(row);
        row.querySelector('input, select, textarea')?.focus();
    }

    remove(event) {
        event.currentTarget.closest('[data-form-collection-target="item"]')?.remove();
    }
}
