/* Service worker ERP BINAGROUP.
 * Menyimpan aset statis bawaan build dan halaman offline. Halaman lain tidak di-cache karena isinya per
 * perusahaan dan per pengguna, KECUALI layar lapangan (tugas messenger, tugas IT, check-in/out, laporan kunjungan) yang
 * harus tetap terbuka tanpa sinyal: network-first, salinan terakhir dipakai saat offline, dan dibuang saat keluar.
 * Naikkan VERSION bila daftar PRECACHE berubah. */
const VERSION = 'v3';
const PAGES = 'erp-pages-v1';
const FIELD_PAGE = /^\/(messenger\/(my|work\/\d+)|tickets\/(my|work\/\d+)|visits\/\d+\/(check-in|check-out))$/;
const STATIC = `crm-static-${VERSION}`;
const OFFLINE = '/offline.html';
const PRECACHE = [OFFLINE, '/images/pwa/icon-192.png', '/images/pwa/icon-512.png', '/images/logos/bgt.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k.startsWith('crm-static-') && k !== STATIC).map((k) => caches.delete(k))))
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

    // Layar lapangan: jaringan dulu, simpan salinan; offline memakai salinan terakhir.
    if (request.mode === 'navigate' && FIELD_PAGE.test(url.pathname)) {
        event.respondWith(
            fetch(request).then((res) => {
                if (res.ok && !res.redirected) {
                    const copy = res.clone();
                    caches.open(PAGES).then((c) => c.put(url.pathname, copy));
                }
                return res;
            }).catch(() => caches.open(PAGES).then((c) => c.match(url.pathname)).then((hit) => hit || caches.match(OFFLINE))),
        );
        return;
    }

    // Navigasi lain: selalu jaringan; saat offline tampilkan halaman offline.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE)));
    }
});
