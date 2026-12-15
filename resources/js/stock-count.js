import { showErrorIos } from './ios-alert';

/**
 * Counting screen. Scan or search an item, enter how many (1 by default when scanning one by one) and save.
 * Saving adds to an earlier count of the same item and batch; "Replace" sets the number instead.
 * The quantity on hand is never shown here (blind count).
 */
export default (config) => ({
    lookupUrl: config.lookupUrl,
    saveUrl: config.saveUrl,
    locationId: config.locationId,
    companyId: config.companyId,
    lines: config.lines ?? [],
    query: '',
    results: [],
    current: null,
    quantity: 1,
    batchId: '',
    batchNumber: '',
    expiryDate: '',
    saving: false,
    filter: '',

    get shown() {
        const f = this.filter.trim().toLowerCase();
        return f ? this.lines.filter((l) => `${l.name} ${l.sku} ${l.batch ?? ''}`.toLowerCase().includes(f)) : this.lines;
    },

    async lookup(q) {
        const params = new URLSearchParams({ q, location_id: this.locationId, company_id: this.companyId, blind: 1 });
        const response = await fetch(`${this.lookupUrl}?${params}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error(String(response.status));
        return response.json();
    },

    async find() {
        const q = this.query.trim();
        if (!q) return;
        try {
            const data = await this.lookup(q);
            if (data.exact && data.items.length === 1) return this.pick(data.items[0]);
            this.results = data.items;
            if (!data.items.length) showErrorIos('Not found', `Nothing matches “${q}”.`);
        } catch {
            showErrorIos("Couldn't search", 'Check your connection and try again.');
        }
    },

    onScan(code) {
        this.query = code;
        this.find();
    },

    pick(item) {
        this.current = item;
        this.quantity = item.factor || 1;
        this.batchId = item.batches?.length === 1 ? item.batches[0].id : '';
        this.batchNumber = '';
        this.expiryDate = '';
        this.results = [];
        this.query = '';
        this.$nextTick(() => this.$refs.quantity?.select());
    },

    async save(mode = 'add') {
        if (!this.current || this.saving) return;
        if (this.current.tracked && !this.batchId && !this.expiryDate) {
            showErrorIos('Expiry date needed', `${this.current.sku} tracks expiry. Choose the batch or enter the expiry date.`);
            return;
        }
        this.saving = true;
        try {
            const response = await fetch(this.saveUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify({ variant_id: this.current.id, quantity: this.quantity, mode, batch_id: this.batchId || null, batch_number: this.batchNumber || null, expiry_date: this.expiryDate || null }),
            });
            const body = await response.json().catch(() => ({}));
            if (!response.ok) {
                showErrorIos("Couldn't save the count", body.message || 'Please try again.', Object.values(body.errors || {}).flat());
                return;
            }
            const index = this.lines.findIndex((l) => l.id === body.line.id);
            if (index >= 0) this.lines.splice(index, 1);
            this.lines.unshift(body.line);
            this.current = null;
            navigator.vibrate?.(20);
            this.$nextTick(() => this.$refs.search?.focus());
        } catch {
            showErrorIos("Couldn't save the count", 'Check your connection. The count was not saved.');
        } finally {
            this.saving = false;
        }
    },

    async remove(line) {
        const response = await fetch(line.delete_url, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
        });
        if (response.ok) this.lines = this.lines.filter((l) => l.id !== line.id);
        else showErrorIos("Couldn't remove the line", 'Please try again.');
    },
});
