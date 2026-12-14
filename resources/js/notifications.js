/**
 * Lonceng notifikasi: jumlah belum dibaca dan beberapa terbaru, disegarkan tiap menit.
 */
export default (url) => ({
    open: false,
    unread: 0,
    items: [],
    timer: null,

    init() {
        this.load();
        this.timer = setInterval(() => document.hidden || this.load(), 60000);
    },

    destroy() {
        clearInterval(this.timer);
    },

    async load() {
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) return;
            const data = await res.json();
            this.unread = data.unread;
            this.items = data.latest;
        } catch {
            // Tanpa koneksi: biarkan angka terakhir.
        }
    },
});
