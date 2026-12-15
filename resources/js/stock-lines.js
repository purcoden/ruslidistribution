import { showErrorIos } from './ios-alert';

let seq = 0;

/**
 * Item lines of a transfer or adjustment. Search or scan adds an item; scanning the same item again adds
 * one more (or a whole pack when the pack's barcode is scanned). Quantities are in base units.
 *
 * mode: 'out' (transfer: stock leaves), 'signed' (adjustment: + or − per line).
 */
export default (config) => ({
    lookupUrl: config.lookupUrl,
    mode: config.mode ?? 'out',
    lines: (config.lines ?? []).map((l) => ({ key: ++seq, direction: l.quantity < 0 ? 'out' : 'in', ...l, quantity: Math.abs(l.quantity) })),
    query: '',
    results: [],
    searching: false,
    timer: null,

    locationId() {
        return this.$root.querySelector('[data-location]')?.value || '';
    },

    search() {
        clearTimeout(this.timer);
        if (this.query.trim().length < 2) {
            this.results = [];
            return;
        }
        const q = this.query.trim();
        this.timer = setTimeout(async () => {
            const data = await this.fetchItems(q);
            if (q === this.query.trim()) this.results = data.items;
        }, 250);
    },

    async fetchItems(q) {
        this.searching = true;
        try {
            const params = new URLSearchParams({ q, location_id: this.locationId() });
            const response = await fetch(`${this.lookupUrl}?${params}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) throw new Error(String(response.status));
            return await response.json();
        } catch {
            showErrorIos("Couldn't search", 'Check your connection and try again.');
            return { items: [], exact: false };
        } finally {
            this.searching = false;
        }
    },

    async searchNow() {
        clearTimeout(this.timer);
        if (!this.query.trim()) return;
        const data = await this.fetchItems(this.query.trim());
        if (data.exact && data.items.length === 1) return this.add(data.items[0]);
        this.results = data.items;
        if (!data.items.length) showErrorIos('Not found', `Nothing matches “${this.query.trim()}” in this company.`);
    },

    async onScan(code) {
        this.query = code;
        await this.searchNow();
    },

    add(item) {
        const step = item.factor || 1;
        const existing = this.lines.find((l) => l.variant_id === item.id && !l.batch_id && !l.expiry_date);
        if (existing) existing.quantity = Math.round((Number(existing.quantity || 0) + step) * 1000) / 1000;
        else this.lines.push({ key: ++seq, variant_id: item.id, sku: item.sku, name: item.name, unit: item.unit, tracked: item.tracked, on_hand: item.on_hand, batches: item.batches, quantity: step, direction: 'out', batch_id: '', batch_number: '', expiry_date: '' });
        this.query = '';
        this.results = [];
        this.$nextTick(() => this.$refs.search?.focus());
    },

    remove(index) {
        this.lines.splice(index, 1);
    },

    signed(line) {
        return this.mode === 'signed' && line.direction === 'out' ? -Math.abs(line.quantity) : Math.abs(line.quantity);
    },

    needsNewBatch(line) {
        return line.tracked && (this.mode === 'signed' && line.direction === 'in');
    },
});
