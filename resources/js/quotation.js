/**
 * Pembangun quotation: layanan (Ocean, Customs, Trucking, atau bebas), baris, satu currency per dokumen,
 * ringkasan langsung. Hanya pratinjau: angka resmi dihitung ulang di server.
 * config.currencies: { KODE: { exp, rate } } dari Konfigurasi > Currency.
 */
let seq = 0;

const BASE = 'IDR';

// Sama dengan Currency::toMinor di server: "1.250,50", "1,250.50", "1250.5" => 1250.5
function parseAmount(value, exponent) {
    const text = String(value ?? '').replace(/[^\d.,]/g, '');
    if (text === '') return 0;
    if (exponent === 0) return Number(text.replace(/\D/g, '')) || 0;

    const dot = text.lastIndexOf('.');
    const comma = text.lastIndexOf(',');
    let at = -1;
    if (dot >= 0 && comma >= 0) at = Math.max(dot, comma);
    else if (comma >= 0 && (text.match(/,/g) || []).length === 1 && text.length - comma - 1 <= 2) at = comma;
    else if (dot >= 0 && (text.match(/\./g) || []).length === 1 && text.length - dot - 1 <= 2) at = dot;

    const int = (at >= 0 ? text.slice(0, at) : text).replace(/\D/g, '') || '0';
    const frac = at >= 0 ? text.slice(at + 1).replace(/\D/g, '') : '';
    return Number(`${int}.${frac || '0'}`) || 0;
}

const newItem = (i = {}) => ({ key: ++seq, description: i.description ?? '', unit: i.unit ?? '', qty: i.qty ?? 1, price: i.unit_price ?? '', cost: i.unit_cost ?? '' });

export default (config) => ({
    currency: config.currency,
    currencies: config.currencies,
    units: config.units,
    sections: (config.sections.length ? config.sections : [{ title: '', items: [{}] }]).map((s) => ({ key: ++seq, title: s.title ?? '', items: s.items.map(newItem) })),
    discount: config.discount === '0' ? '' : config.discount,
    tax: config.tax,
    rate: config.rate,
    minMargin: config.minMargin,

    init() {
        // Ganti currency: kurs ikut kurs terbaru dari konfigurasi (masih bisa diubah manual).
        this.$watch('currency', () => {
            const latest = this.currencies[this.currency]?.rate;
            this.rate = latest ? String(latest) : '';
        });
        if (!this.isBase && !parseAmount(this.rate, 2)) this.rate = this.currencies[this.currency]?.rate ? String(this.currencies[this.currency].rate) : '';
    },
    get exp() {
        return this.currencies[this.currency]?.exp ?? (this.isBase ? 0 : 2);
    },
    get isBase() {
        return this.currency === BASE;
    },
    lineTotal(item, field = 'price') {
        return parseAmount(item.qty, 2) * parseAmount(item[field], this.exp);
    },
    sectionSubtotal(section) {
        return section.items.reduce((s, i) => s + this.lineTotal(i), 0);
    },
    /** Satuan lama yang tidak ada di daftar konfigurasi tetap bisa dipilih sampai diganti. */
    legacyUnit(item) {
        return item.unit !== '' && !this.units.includes(item.unit);
    },
    flatIndex(si, ii) {
        return this.sections.slice(0, si).reduce((n, s) => n + s.items.length, 0) + ii;
    },
    addSection() {
        this.sections.push({ key: ++seq, title: '', items: [newItem()] });
    },
    removeSection(si) {
        this.sections.splice(si, 1);
    },
    addItem(si) {
        this.sections[si].items.push(newItem());
    },
    removeItem(si, ii) {
        this.sections[si].items.splice(ii, 1);
    },
    get allItems() {
        return this.sections.flatMap((s) => s.items);
    },
    get subtotal() {
        return this.allItems.reduce((s, i) => s + this.lineTotal(i), 0);
    },
    get costTotal() {
        return this.allItems.reduce((s, i) => s + this.lineTotal(i, 'cost'), 0);
    },
    get net() {
        return Math.max(0, this.subtotal - parseAmount(this.discount, this.exp));
    },
    get taxAmount() {
        return (this.net * parseAmount(this.tax, 2)) / 100;
    },
    get total() {
        return this.net + this.taxAmount;
    },
    get margin() {
        return this.net > 0 ? ((this.net - this.costTotal) / this.net) * 100 : 0;
    },
    get grossProfit() {
        return this.net - this.costTotal;
    },
    get idrEquivalent() {
        return this.isBase ? null : this.total * parseAmount(this.rate, 2);
    },
    fmt(v, cur) {
        const e = this.currencies[cur]?.exp ?? (cur === BASE ? 0 : 2);
        const text = v.toLocaleString('id-ID', { minimumFractionDigits: e, maximumFractionDigits: e });
        return (cur === BASE ? 'Rp ' : cur + ' ') + text;
    },
    money(v) {
        return this.fmt(Math.round(v * 10 ** this.exp) / 10 ** this.exp, this.currency);
    },
});
