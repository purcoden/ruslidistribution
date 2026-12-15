import { showErrorIos } from './ios-alert';

let seq = 0;
const money = (n) => (Number.isFinite(Number(n)) ? Number(n).toLocaleString('en-AU', { style: 'currency', currency: 'AUD' }) : '—');

/**
 * Trade store: browse or search, set quantities, and the server prices the basket. Nothing here works out money.
 */
export default (config) => ({
    urls: config.urls,
    items: [],
    query: '',
    lines: [],
    totals: { subtotal: 0, gst: 0, total: 0, refuse: null, held: false },
    addressId: String(config.addressId ?? ''),
    deliveryDate: '',
    reference: '',
    notes: '',
    busy: false,
    loading: false,
    timer: null,
    money,

    csrf: () => document.querySelector('meta[name=csrf-token]').content,

    init() {
        this.load();
    },

    async call(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin', ...options,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrf() },
        });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) {
            const first = body.errors ? Object.values(body.errors).flat()[0] : null;
            throw new Error(first || body.message || 'Something went wrong.');
        }
        return body;
    },

    search() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.load(), 250);
    },

    async load() {
        this.loading = true;
        try {
            this.items = (await this.call(`${this.urls.items}?${new URLSearchParams({ q: this.query.trim() })}`)).items;
        } catch (e) {
            showErrorIos("Couldn't load items", e.message);
        } finally {
            this.loading = false;
        }
    },

    qtyOf(item, unit) {
        return this.lines.find((l) => l.variant_id === item.variant_id && l.unit_id === String(unit.id))?.quantity ?? 0;
    },

    set(item, unit, quantity) {
        const q = Math.max(0, Math.floor(Number(quantity) || 0));
        const existing = this.lines.find((l) => l.variant_id === item.variant_id && l.unit_id === String(unit.id));
        if (existing && q === 0) this.lines = this.lines.filter((l) => l !== existing);
        else if (existing) existing.quantity = q;
        else if (q > 0) this.lines.push({ key: ++seq, variant_id: item.variant_id, unit_id: String(unit.id), name: item.name, sku: item.sku, unit: unit.name, factor: unit.factor, quantity: q, price: unit.price, total: null });
        this.refreshSoon();
    },

    refreshSoon() {
        clearTimeout(this.previewTimer);
        this.previewTimer = setTimeout(() => this.refresh(), 250);
    },

    payload() {
        return this.lines.map((l) => ({ variant_id: l.variant_id, unit_id: Number(l.unit_id), quantity: l.quantity }));
    },

    async refresh() {
        if (!this.lines.length) return (this.totals = { subtotal: 0, gst: 0, total: 0, refuse: null, held: false });
        try {
            const data = await this.call(this.urls.preview, { method: 'POST', body: JSON.stringify({ lines: this.payload() }) });
            data.lines.forEach((p, i) => this.lines[i] && Object.assign(this.lines[i], { price: p.unit_price, total: p.total }));
            this.totals = { subtotal: data.subtotal, gst: data.gst, total: data.total, refuse: data.refuse, held: data.held };
        } catch (e) {
            showErrorIos('Check your order', e.message);
        }
    },

    async place() {
        if (this.busy || !this.lines.length) return;
        this.busy = true;
        try {
            const result = await this.call(this.urls.checkout, {
                method: 'POST',
                body: JSON.stringify({ lines: this.payload(), address_id: Number(this.addressId), delivery_date: this.deliveryDate || null, customer_reference: this.reference || null, notes: this.notes || null }),
            });
            window.location.href = result.url;
        } catch (e) {
            showErrorIos('Order not placed', e.message);
            this.busy = false;
        }
    },
});
