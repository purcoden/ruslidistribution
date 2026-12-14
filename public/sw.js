/* Service worker Rusli Distributions.
 * Menyimpan aset statis hasil build dan halaman offline. Halaman aplikasi tidak pernah di-cache karena isinya
 * per perusahaan dan per pengguna. Naikkan VERSION bila daftar PRECACHE berubah. */
const VERSION = 'v4';
const STATIC = `app-static-${VERSION}`;
const OFFLINE = '/offline.html';
const PRECACHE = [OFFLINE, '/images/pwa/icon-192.png', '/images/pwa/icon-512.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    // Hapus semua cache lain, termasuk cache halaman lapangan dari versi lama aplikasi.
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== STATIC).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    // Aset berversi hasil build dan gambar: cache dulu, jaringan bila belum ada.
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/images/')) {
        event.respondWith(
            caches.match(request).then((hit) => hit || fetch(request).then((res) => {
                if (res.ok) {
                    const copy = res.clone();
                    caches.open(STATIC).then((c) => c.put(request, copy));
                }
                return res;
            })),
        );
        return;
    }

    // Navigasi: selalu jaringan; saat offline tampilkan halaman offline.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE)));
    }
});
