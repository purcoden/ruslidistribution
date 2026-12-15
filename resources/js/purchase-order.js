import { showErrorIos } from './ios-alert';

let seq = 0;

const round = (n, d = 2) => Math.round((Number(n) || 0) * 10 ** d) / 10 ** d;

/**
 * Purchase order form: supplier (sets the currency), item lines with unit, price, discount and tax,
 * and live totals with the AUD value and whether it needs approval.
 */
export default (config) => ({
    itemsUrl: config.itemsUrl,
    suppliers: config.suppliers,
    taxCodes: config.taxCodes,
    lastRates: config.lastRates ?? {},
    limit: Number(config.limit) || 0,
    supplierId: String(config.supplierId ?? ''),
    rate: config.rate ?? '',
    lines: (config.lines ?? []).map((l) => ({ key: ++seq, ...l, factor: l.units.find((u) => u.id === l.unit_id)?.factor ?? 1 })),
    query: '',
    results: [],
    searching: false,
    timer: null,

    init() {
        this.$watch('supplierId', () => {
            if (this.currency !== 'AUD' && !this.rate) this.rate = this.lastRates[this.currency] ?? '';
        });
    },

    get supplier() {
        return this.suppliers.find((s) => String(s.id) === this.supplierId) ?? null;
    },

    get currency() {
        return this.supplier?.currency ?? 'AUD';
    },

    money(amount, currency = this.currency) {
        return new Intl.NumberFormat('en-AU', { style: 'currency', currency, currencyDisplay: currency === 'AUD' ? 'narrowSymbol' : 'code' }).format(amount || 0);
    },

    taxRate(line) {
        return Number(this.taxCodes.find((t) => String(t.id) === String(line.tax_code_id))?.rate ?? 0);
    },

    lineTotal(line) {
        return round(Number(line.quantity) * Number(line.price) * (1 - Number(line.discount_percent || 0) / 100));
    },

    get subtotal() {
        return round(this.lines.reduce((sum, l) => sum + this.lineTotal(l), 0));
    },

    get taxTotal() {
        return round(this.lines.reduce((sum, l) => sum + round((this.lineTotal(l) * this.taxRate(l)) / 100), 0));
    },

    get total() {
        return round(this.subtotal + this.taxTotal);
    },

    get totalAud() {
        if (this.currency === 'AUD') return this.total;
        return Number(this.rate) > 0 ? round(this.total / Number(this.rate)) : null;
    },

    get needsApproval() {
        return this.limit > 0 && this.totalAud !== null && this.totalAud > this.limit;
    },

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

    async fetchItems(q) {
        this.searching = true;
        try {
            const params = new URLSearchParams({ q, supplier_id: this.supplierId });
            const response = await fetch(`${this.itemsUrl}?${params}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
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
        const q = this.query.trim();
        if (!q) return;
        const data = await this.fetchItems(q);
        if (data.exact && data.items.length === 1) return this.add(data.items[0]);
        this.results = data.items;
        if (!data.items.length) showErrorIos('Not found', `No stock item matches “${q}”.`);
    },

    async onScan(code) {
        this.query = code;
        await this.searchNow();
    },

    startPrice(item, factor) {
        if (item.last_price !== null && item.last_currency === this.currency) return item.last_price;
        return this.currency === 'AUD' && item.cost !== null ? round(item.cost * factor, 4) : '';
    },

    add(item) {
        const existing = this.lines.find((l) => l.variant_id === item.id && l.unit_id === item.unit_id);
        if (existing) {
            existing.quantity = round(Number(existing.quantity || 0) + 1, 3);
        } else {
            const factor = item.units.find((u) => u.id === item.unit_id)?.factor ?? 1;
            this.lines.push({
                key: ++seq, variant_id: item.id, sku: item.sku, name: item.name, units: item.units, unit_id: item.unit_id, factor,
                quantity: 1, price: this.startPrice(item, factor), discount_percent: 0,
                tax_code_id: item.tax_code_id ?? this.taxCodes[0]?.id, supplier_sku: item.supplier_sku,
            });
        }
        this.query = '';
        this.results = [];
        this.$nextTick(() => this.$refs.search?.focus());
    },

    changeUnit(line) {
        const factor = line.units.find((u) => String(u.id) === String(line.unit_id))?.factor ?? 1;
        if (line.price !== '' && line.factor) line.price = round((Number(line.price) * factor) / line.factor, 4);
        line.factor = factor;
    },

    remove(index) {
        this.lines.splice(index, 1);
    },
});
