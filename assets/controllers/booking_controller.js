import { Controller } from '@hotwired/stimulus';

/*
 * Encart de réservation : met à jour le prix, les places libres et les choix
 * possibles quand le passager change de portion.
 *
 * Ce n'est qu'une aide à la saisie : le serveur recalcule et vérifie tout au
 * moment de réserver.
 *
 * config = {
 *   stops:     [{ id, position, price, departed }]  price = prix du segment qui mène à l'étape
 *   available: [places libres du segment 0, du segment 1, …]
 *   maxSeats:  nombre maximal de places par réservation
 * }
 */
export default class extends Controller {
    static targets = ['from', 'to', 'seats', 'unit', 'available', 'total', 'full', 'submit'];
    static values = { config: Object, priceTemplate: String };

    connect() {
        this.refresh();
    }

    refresh() {
        const stops = this.configValue.stops;
        const byId = new Map(stops.map((stop) => [String(stop.id), stop]));

        // Montée : impossible depuis une étape déjà passée.
        let from = byId.get(this.fromTarget.value);
        if (!from || from.departed) {
            const firstOpen = [...this.fromTarget.options].find((option) => !option.disabled);
            if (!firstOpen) {
                this.submitTarget.disabled = true;
                return;
            }
            this.fromTarget.value = firstOpen.value;
            from = byId.get(firstOpen.value);
        }

        // Descente : forcément après la montée.
        for (const option of this.toTarget.options) {
            option.disabled = byId.get(option.value).position <= from.position;
        }
        let to = byId.get(this.toTarget.value);
        if (!to || to.position <= from.position) {
            const firstValid = [...this.toTarget.options].find((option) => !option.disabled);
            this.toTarget.value = firstValid.value;
            to = byId.get(firstValid.value);
        }

        // Prix : somme des segments parcourus. Places : le segment le plus chargé limite.
        const unitPrice = stops
            .filter((stop) => stop.position > from.position && stop.position <= to.position)
            .reduce((sum, stop) => sum + stop.price, 0);
        const available = Math.min(...this.configValue.available.slice(from.position, to.position));

        for (const option of this.seatsTarget.options) {
            option.disabled = Number(option.value) > Math.max(1, available);
        }
        if (Number(this.seatsTarget.value) > available) {
            this.seatsTarget.value = String(Math.max(1, available));
        }
        const seats = Number(this.seatsTarget.value);

        this.unitTarget.textContent = this.formatPrice(unitPrice);
        this.availableTarget.textContent = String(available);
        this.totalTarget.textContent = this.formatPrice(unitPrice * seats);

        const full = available < 1;
        this.fullTarget.hidden = !full;
        this.submitTarget.disabled = full;
    }

    formatPrice(amount) {
        // Séparateur de milliers par blocs de 3 chiffres, sans expression régulière.
        const digits = String(amount);
        let grouped = '';
        for (let i = 0; i < digits.length; i++) {
            if (i > 0 && (digits.length - i) % 3 === 0) {
                grouped += ' ';
            }
            grouped += digits[i];
        }

        return this.priceTemplateValue.replace('__AMOUNT__', grouped);
    }
}
