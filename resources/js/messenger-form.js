/** Form permintaan pengantaran: daftar tujuan yang bisa ditambah, dihapus, dan digeser. */
export default (config) => ({
    stops: (config.stops?.length ? config.stops : [{}]).map((s) => ({ name: s.name ?? '', customer_id: s.customer_id ?? '', address: s.address ?? '', pic_name: s.pic_name ?? '', pic_phone: s.pic_phone ?? '', items: s.items ?? '', note: s.note ?? '' })),
    customers: config.customers,
    max: 8,

    add() {
        if (this.stops.length < this.max) this.stops.push({ name: '', customer_id: '', address: '', pic_name: '', pic_phone: '', items: '', note: '' });
    },

    remove(i) {
        if (this.stops.length > 1) this.stops.splice(i, 1);
    },

    move(i, by) {
        const j = i + by;
        if (j < 0 || j >= this.stops.length) return;
        [this.stops[i], this.stops[j]] = [this.stops[j], this.stops[i]];
    },

    pick(stop) {
        const c = this.customers.find((x) => String(x.id) === String(stop.customer_id));
        if (!c) return;
        if (!stop.name) stop.name = c.name;
        if (!stop.address && c.address) stop.address = c.address;
    },
});
