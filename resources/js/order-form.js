import { showErrorIos } from './ios-alert';

let seq = 0;
const money = (n) => (Number.isFinite(Number(n)) ? Number(n).toLocaleString('en-AU', { style: 'currency', currency: 'AUD' }) : '—');
const qty = (n) => String(Math.round(Number(n) * 1000) / 1000);

/**
 * Sales order form. Search or scan items, and the server prices every change: price source, GST, stock and
 * credit all come back from the preview call. The page never works out money itself.
 */
export default (config) => ({
    urls: config.urls,
    orderId: config.orderId ?? null,
    customer: config.customer ?? null,
    customerQuery: '',
    customers: [],
    addressId: String(config.customer?.order?.address_id ?? ''),
    // Orders from the web stores can go to several addresses; each line names the one it goes to by key.
    destinations: (config.destinations ?? []).map((d) => ({ ...d, key: String(d.id) })),
    lines: (config.lines ?? []).map((l) => ({ key: ++seq, ...l, unit_id: String(l.unit_id ?? ''), price: l.edited ? String(l.price) : '', shown: Number(l.price), destination: String(l.destination ?? '') })),
    query: '',
    results: [],
    searching: false,
    timer: null,
    previewTimer: null,
    preview: { subtotal: 0, gst: 0, total: 0, approval: [], warnings: [], refuse: null, credit: config.customer?.credit ?? null },
    busy: false,
    money,
    qty,

    init() {
        if (this.customer && !this.addressId) this.addressId = String(this.customer.addresses.find((a) => a.default)?.id ?? '');
        if (this.customer && this.lines.length) this.refresh();
        // The delivery fee can depend on where the goods go.
        this.$watch('addressId', () => this.refreshSoon());
        this.$watch('destinations', () => this.refreshSoon());
    },

    csrf() {
        return document.querySelector('meta[name=csrf-token]').content;
    },

    async getJson(url, params) {
        const response = await fetch(`${url}?${new URLSearchParams(params)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error(String(response.status));
        return response.json();
    },

    searchCustomers() {
        clearTimeout(this.timer);
        const q = this.customerQuery.trim();
        if (q.length < 2) return (this.customers = []);
        this.timer = setTimeout(async () => {
            try {
                const data = await this.getJson(this.urls.customers, { q });
                if (q === this.customerQuery.trim()) this.customers = data.customers;
            } catch {
                showErrorIos("Couldn't search", 'Check your connection and try again.');
            }
        }, 250);
    },

    pickCustomer(c) {
        this.customer = c;
        this.customers = [];
        this.customerQuery = '';
        this.addressId = String(c.addresses.find((a) => a.default)?.id ?? '');
        this.preview.credit = c.credit;
        this.refresh();
    },

    clearCustomer() {
        this.customer = null;
        this.addressId = '';
    },

    search() {
        clearTimeout(this.timer);
        const q = this.query.trim();
        if (q.length < 2) return (this.results = []);
        this.timer = setTimeout(async () => {
            const data = await this.fetchItems(q);
            if (q === this.query.trim()) this.results = data.items;
        }, 250);
    },

    async fetchItems(q) {
        this.searching = true;
        try {
            return await this.getJson(this.urls.items, { q });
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
        if (!data.items.length) showErrorIos('No match', `Nothing found for “${q}”.`);
    },

    scanned(code) {
        this.query = code;
        this.searchNow();
    },

    add(item) {
        this.results = [];
        this.query = '';
        // Scanning the same item and unit again adds one more.
        const same = this.lines.find((l) => l.variant_id === item.variant_id && l.unit_id === String(item.unit_id ?? ''));
        if (same) {
            same.quantity = Number(same.quantity) + 1;
        } else {
            this.lines.push({ key: ++seq, ...item, unit_id: String(item.unit_id ?? ''), quantity: 1, price: '', shown: item.price, note: '', destination: this.destinations[0]?.key ?? '' });
        }
        this.refreshSoon();
        this.$nextTick(() => this.$refs.query?.focus());
    },

    remove(line) {
        this.lines = this.lines.filter((l) => l.key !== line.key);
        this.refreshSoon();
    },

    destinationIndex(line) {
        return Math.max(0, this.destinations.findIndex((d) => d.key === line.destination));
    },

    goesTo(destination) {
        const count = this.lines.filter((l) => l.destination === destination.key).length;
        return count ? `· ${count} ${count === 1 ? 'line' : 'lines'}` : '· no items, won’t be kept';
    },

    addDestination() {
        this.destinations.push({ key: `new-${++seq}`, recipient: '', phone: '', email: '', address_line: '', suburb: '', state: 'NSW', postcode: '', instructions: '' });
    },

    removeDestination(destination) {
        this.destinations = this.destinations.filter((d) => d.key !== destination.key);
        for (const line of this.lines) if (line.destination === destination.key) line.destination = this.destinations[0].key;
        this.refreshSoon();
    },

    edited(line) {
        return line.price !== '';
    },

    resetPrice(line) {
        line.price = '';
        this.refreshSoon();
    },

    refreshSoon() {
        clearTimeout(this.previewTimer);
        this.previewTimer = setTimeout(() => this.refresh(), 350);
    },

    async refresh() {
        if (!this.customer) return;
        const payload = {
            customer_id: this.customer.id,
            order_id: this.orderId,
            address_id: this.addressId || null,
            destinations: this.destinations.map(({ suburb, postcode }) => ({ suburb, postcode })),
            lines: this.lines.map((l) => ({ variant_id: l.variant_id, unit_id: l.unit_id || null, quantity: l.quantity, price: l.price === '' ? null : l.price, destination: this.destinationIndex(l) })),
        };
        this.busy = true;
        try {
            const response = await fetch(this.urls.preview, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });
            const data = await response.json();
            if (response.status === 422) {
                this.preview = { ...this.preview, approval: [], warnings: [], refuse: Object.values(data.errors ?? {}).flat()[0] ?? 'Check the lines.' };
                return;
            }
            if (!response.ok) throw new Error(String(response.status));
            this.preview = data;
            // Lines come back in order; blank or zero lines are skipped, so match by position of valid ones.
            let i = 0;
            for (const line of this.lines) {
                if (!line.variant_id || !(Number(line.quantity) > 0)) continue;
                const priced = data.lines[i++];
                if (!priced) continue;
                line.shown = priced.unit_price;
                line.note = priced.price_note;
                line.line_total = priced.total;
                line.available = priced.available;
                line.base_qty = priced.quantity_base;
            }
        } catch {
            showErrorIos("Couldn't update prices", 'Check your connection and try again.');
        } finally {
            this.busy = false;
        }
    },

    short(line) {
        return line.available !== undefined && line.base_qty !== undefined && Number(line.available) < 0;
    },

    get creditText() {
        const c = this.preview.credit;
        if (!c) return '';
        if (c.limit === null) return `Owes ${money(c.exposure)} · no credit limit`;
        return `${money(c.remaining)} credit left of ${money(c.limit)}`;
    },

    submit(event) {
        if (!this.lines.length) {
            event.preventDefault();
            showErrorIos('Add items', 'Scan or search for at least one item.');
        }
    },
});
