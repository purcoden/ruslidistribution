import { showErrorIos } from './ios-alert';

let seq = 0;
const LABELS = { cash: 'Cash', card: 'Card', bank_transfer: 'Transfer' };
const money = (n) => (Number.isFinite(Number(n)) ? Number(n).toLocaleString('en-AU', { style: 'currency', currency: 'AUD' }) : '—');

/**
 * Cashier screen. The server prices the basket and takes the payment; the screen only shows what it returns.
 */
export default (config) => ({
    urls: config.urls,
    locationId: localStorage.getItem('pos.location') && config.locations.includes(Number(localStorage.getItem('pos.location'))) ? localStorage.getItem('pos.location') : String(config.locations[0] ?? ''),
    lines: [],
    query: '',
    results: [],
    totals: { subtotal: 0, gst: 0, total: 0 },
    paying: false,
    tenders: [],
    method: 'cash',
    given: '',
    busy: false,
    done: null,
    timer: null,
    /** A Square payment the customer is making: { token, kind, status, amount, qr }. */
    card: null,
    money,

    csrf: () => document.querySelector('meta[name=csrf-token]').content,

    init() {
        this.$nextTick(() => this.$refs.query?.focus());
        window.addEventListener('keydown', (e) => {
            if (e.key === 'F2') (e.preventDefault(), this.$refs.query?.focus());
            if (e.key === 'F4' && this.lines.length && !this.done && !this.paying) (e.preventDefault(), this.openPay());
            if (e.key === 'Escape') this.closePay();
        });
        this.$watch('locationId', (v) => localStorage.setItem('pos.location', v));
    },

    async call(url, options = {}) {
        const response = await fetch(url, {
            ...options, credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrf(), ...(options.headers ?? {}) },
        });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) {
            const first = body.errors ? Object.values(body.errors).flat()[0] : null;
            throw new Error(first || body.message || 'Something went wrong.');
        }
        return body;
    },

    async lookup(q) {
        const params = new URLSearchParams({ q, location_id: this.locationId });
        const response = await fetch(`${this.urls.items}?${params}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error();
        return response.json();
    },

    search() {
        clearTimeout(this.timer);
        const q = this.query.trim();
        if (q.length < 2) return (this.results = []);
        this.timer = setTimeout(async () => {
            try {
                const data = await this.lookup(q);
                if (q === this.query.trim()) this.results = data.items;
            } catch {
                showErrorIos("Couldn't search", 'Check your connection and try again.');
            }
        }, 200);
    },

    async enter() {
        const q = this.query.trim();
        if (!q) return;
        clearTimeout(this.timer);
        try {
            const data = await this.lookup(q);
            if (data.items.length === 1 && (data.exact || data.items.length === 1)) return this.add(data.items[0]);
            this.results = data.items;
            if (!data.items.length) showErrorIos('No match', `Nothing found for “${q}”.`);
        } catch {
            showErrorIos("Couldn't search", 'Check your connection and try again.');
        }
    },

    scanned(code) {
        this.query = code;
        this.enter();
    },

    add(item) {
        this.results = [];
        this.query = '';
        const unit = String(item.unit_id ?? '');
        const same = this.lines.find((l) => l.variant_id === item.variant_id && l.unit_id === unit);
        if (same) same.quantity = Number(same.quantity) + 1;
        else this.lines.push({ key: ++seq, ...item, unit_id: unit, quantity: 1, shown: item.price, total: null });
        this.refresh();
        this.$nextTick(() => this.$refs.query?.focus());
    },

    remove(line) {
        this.lines = this.lines.filter((l) => l.key !== line.key);
        this.refresh();
    },

    bump(line, by) {
        line.quantity = Math.max(0, Number(line.quantity) + by);
        if (line.quantity <= 0) return this.remove(line);
        this.refresh();
    },

    clear() {
        this.lines = [];
        this.totals = { subtotal: 0, gst: 0, total: 0 };
        this.tenders = [];
        this.paying = false;
    },

    payload() {
        return this.lines.map((l) => ({ variant_id: l.variant_id, unit_id: l.unit_id || null, quantity: Number(l.quantity) }));
    },

    async refresh() {
        if (!this.lines.length) return this.clear();
        try {
            const data = await this.call(this.urls.preview, { method: 'POST', body: JSON.stringify({ lines: this.payload() }) });
            data.lines.forEach((p, i) => this.lines[i] && Object.assign(this.lines[i], { shown: p.unit_price, total: p.total }));
            this.totals = { subtotal: data.subtotal, gst: data.gst, total: data.total };
        } catch (e) {
            showErrorIos('Check the basket', e.message);
        }
    },

    get paid() {
        return this.tenders.reduce((s, t) => s + t.amount, 0);
    },
    get owing() {
        return Math.max(0, Math.round((this.totals.total - this.paid) * 100) / 100);
    },
    get change() {
        return Math.max(0, Math.round((this.paid - this.totals.total) * 100) / 100);
    },

    get square() {
        return this.method === 'scan' || this.method === 'terminal';
    },

    openPay() {
        // Card money that is in already stays on this sale.
        this.tenders = this.tenders.filter((t) => t.online_payment);
        this.method = 'cash';
        this.given = this.owing.toFixed(2);
        this.paying = true;
    },

    /** Not while a card payment is running: it has to be cancelled first. */
    closePay() {
        if (!this.card) this.paying = false;
    },

    async startCard() {
        const amount = Math.round(Math.min(Number(this.given) || this.owing, this.owing) * 100) / 100;
        if (this.busy || this.card || !(amount > 0)) return;
        this.busy = true;
        try {
            this.card = await this.call(this.urls.card, { method: 'POST', body: JSON.stringify({ kind: this.method, amount }) });
            this.watchCard(this.card.token);
        } catch (e) {
            showErrorIos('Card payment not started', e.message);
        } finally {
            this.busy = false;
        }
    },

    async watchCard(token) {
        while (this.card?.token === token) {
            await new Promise((done) => setTimeout(done, 2500));
            if (this.card?.token !== token) return;
            const now = await this.call(`${this.urls.card}/${token}`).catch(() => null);
            if (now && this.card?.token === token) this.cardAnswer(now);
        }
    },

    async cancelCard() {
        if (this.busy || !this.card) return;
        this.busy = true;
        try {
            const now = await this.call(`${this.urls.card}/${this.card.token}`, { method: 'DELETE' });
            if (now.status === 'pending') now.status = 'left';
            this.cardAnswer(now);
        } catch (e) {
            showErrorIos('Not cancelled', e.message);
        } finally {
            this.busy = false;
        }
    },

    cardAnswer(now) {
        if (now.status === 'pending') return;
        this.card = null;
        if (now.status !== 'paid') {
            if (now.status === 'cancelled') showErrorIos('Card payment cancelled', 'No money was taken.');
            else showErrorIos('Check the terminal', 'Make sure it stopped before you take the money another way.');
            return;
        }
        this.tenders.push({ method: 'square', amount: now.amount, label: now.detail || 'Card (Square)', online_payment: now.token });
        this.given = this.owing > 0 ? this.owing.toFixed(2) : '';
        if (this.owing > 0) this.method = 'cash';
        else this.complete();
    },

    addTender() {
        const amount = Math.round(Number(this.given) * 100) / 100;
        if (!(amount > 0) || this.square) return;
        this.tenders.push({ method: this.method, amount, label: LABELS[this.method] });
        this.given = this.owing > 0 ? this.owing.toFixed(2) : '';
    },

    async complete() {
        if (this.given && this.owing > 0) this.addTender();
        if (this.busy || this.card || this.owing > 0) return;
        this.busy = true;
        try {
            this.done = await this.call(this.urls.store, {
                method: 'POST',
                body: JSON.stringify({ location_id: Number(this.locationId), lines: this.payload(), tenders: this.tenders.map(({ label, ...t }) => t) }),
            });
            this.paying = false;
            window.open(this.done.receipt, '_blank', 'noopener');
        } catch (e) {
            showErrorIos('Sale not completed', e.message);
        } finally {
            this.busy = false;
        }
    },

    next() {
        this.done = null;
        this.clear();
        this.$nextTick(() => this.$refs.query?.focus());
    },
});
