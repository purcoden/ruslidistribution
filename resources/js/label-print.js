import { showErrorIos } from './ios-alert';

let seq = 0;

/**
 * Print labels: pick a template, then items (search or scan; scanning again adds a copy) or bins.
 */
export default (config) => ({
    itemsUrl: config.itemsUrl,
    templates: config.templates,
    templateId: String(config.templateId ?? ''),
    locations: config.locations,
    locationId: String(config.locationId ?? config.locations[0]?.id ?? ''),
    bins: [],
    lines: (config.lines ?? []).map((l) => ({ key: ++seq, ...l, unit_id: String(l.unit_id ?? ''), batch_id: String(l.batch_id ?? '') })),
    start: 1,
    query: '',
    results: [],
    searching: false,
    timer: null,

    init() {
        if (this.isBin) this.bins = this.locationBins.map((b) => b.id);
        this.$watch('locationId', () => (this.bins = this.locationBins.map((b) => b.id)));
    },

    get template() {
        return this.templates.find((t) => String(t.id) === this.templateId);
    },

    get isBin() {
        return this.template?.kind === 'bin';
    },

    get locationBins() {
        return this.locations.find((l) => String(l.id) === this.locationId)?.bins ?? [];
    },

    get total() {
        return this.isBin ? this.bins.length : this.lines.reduce((sum, l) => sum + (Number(l.copies) || 0), 0);
    },

    get sheets() {
        const perPage = this.template?.per_page || 1;
        return Math.ceil((this.total + Number(this.start || 1) - 1) / perPage);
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

    async searchNow() {
        clearTimeout(this.timer);
        const q = this.query.trim();
        if (!q) return;
        const data = await this.fetchItems(q);
        if (data.exact && data.items.length === 1) return this.add(data.items[0]);
        this.results = data.items;
        if (!data.items.length) showErrorIos('Not found', `Nothing matches “${q}” in this company.`);
    },

    async onScan(code) {
        this.query = code;
        await this.searchNow();
    },

    add(item) {
        const unitId = String(item.unit_id ?? '');
        const existing = this.lines.find((l) => l.variant_id === item.variant_id && l.unit_id === unitId && !l.batch_id);
        if (existing) existing.copies = Number(existing.copies || 0) + 1;
        else this.lines.push({ key: ++seq, ...item, unit_id: unitId, batch_id: '' });
        this.query = '';
        this.results = [];
        this.$nextTick(() => this.$refs.search?.focus());
    },

    remove(index) {
        this.lines.splice(index, 1);
    },

    submit(event) {
        if (this.total === 0) {
            event.preventDefault();
            showErrorIos('Nothing to print', this.isBin ? 'Choose at least one bin.' : 'Add an item with 1 or more labels.');
        }
    },
});
