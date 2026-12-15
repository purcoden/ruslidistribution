import { showErrorIos } from './ios-alert';

let seq = 0;

const money = (n) => (Number.isFinite(n) ? n.toLocaleString('en-AU', { style: 'currency', currency: 'AUD' }) : '—');

/**
 * Item prices of a level or a customer: search or scan an item, then a fixed price or a % off per unit.
 */
export default (config) => ({
    itemsUrl: config.itemsUrl,
    dated: Boolean(config.dated),
    lines: (config.lines ?? []).map((l) => ({ key: ++seq, ...l })),
    query: '',
    results: [],
    searching: false,
    timer: null,

    search() {
        clearTimeout(this.timer);
        const q = this.query.trim();
        if (q.length < 2) {
            this.results = [];
            return;
        }
        this.timer = setTimeout(async () => {
            const data = await this.fetchItems(q);
            if (q === this.query.trim()) this.results = data.items;
        }, 250);
    },

    async searchNow() {
        clearTimeout(this.timer);
        const q = this.query.trim();
        if (!q) return;
        const data = await this.fetchItems(q);
        if (data.exact && data.items.length === 1) return this.add(data.items[0]);
        this.results = data.items;
        if (!data.items.length) showErrorIos('No match', `Nothing found for “${q}”.`);
    },

    async fetchItems(q) {
        this.searching = true;
        try {
            const response = await fetch(`${this.itemsUrl}?${new URLSearchParams({ q })}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) throw new Error(String(response.status));
            return await response.json();
        } catch {
            showErrorIos("Couldn't search", 'Check your connection and try again.');
            return { items: [], exact: false };
        } finally {
            this.searching = false;
        }
    },

    scanned(code) {
        this.query = code;
        this.searchNow();
    },

    add(item) {
        this.results = [];
        this.query = '';
        // A second row for the same item gets the first free unit, so it doesn't clash.
        const used = this.lines.filter((l) => l.variant_id === item.variant_id).map((l) => l.unit_id);
        const unit = ['', ...item.units.filter((u) => u.factor > 1).map((u) => String(u.id))].find((u) => !used.includes(u));
        if (unit === undefined) return showErrorIos('Already added', `${item.sku} already has a price for every unit.`);
        this.lines.push({ key: ++seq, ...item, unit_id: unit, type: 'fixed', value: '', valid_until: '' });
        this.$nextTick(() => this.$refs.list?.querySelector('li:last-child input[data-value]')?.focus());
    },

    remove(line) {
        this.lines = this.lines.filter((l) => l.key !== line.key);
    },

    expired(line) {
        return this.dated && Boolean(line.valid_until) && line.valid_until < config.today;
    },

    factor(line) {
        return line.unit_id ? (line.units.find((u) => String(u.id) === String(line.unit_id))?.factor ?? 1) : 1;
    },

    unitName(line) {
        return line.unit_id ? line.units.find((u) => String(u.id) === String(line.unit_id))?.name : line.units.find((u) => u.factor === 1)?.name ?? 'unit';
    },

    base(line) {
        return line.price * this.factor(line);
    },

    result(line) {
        const value = parseFloat(line.value);
        if (!Number.isFinite(value)) return NaN;
        if (line.type === 'discount') return Math.round(this.base(line) * (100 - value)) / 100;
        return value;
    },

    preview(line) {
        const price = this.result(line);
        const unit = this.unitName(line);
        if (!Number.isFinite(price)) return `Base ${money(this.base(line))} per ${unit}`;
        const diff = this.base(line) > 0 ? Math.round((1 - price / this.base(line)) * 1000) / 10 : 0;
        const note = diff > 0 ? ` · ${diff}% below base` : diff < 0 ? ` · ${-diff}% above base` : '';
        return `${money(price)} per ${unit} (base ${money(this.base(line))})${note}`;
    },
});
