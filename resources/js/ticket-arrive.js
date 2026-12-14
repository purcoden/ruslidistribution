/**
 * Tombol "Tiba di cabang" untuk staf IT di HP: lokasi wajib, dicatat dengan dialog konfirmasi,
 * dan bila tidak ada sinyal disimpan di perangkat lalu dikirim otomatis saat online (offline-queue.js).
 * Pencatatan di server idempoten, jadi kirim ulang aman.
 */
export default (config) => ({
    url: config.url,
    label: config.label,
    arrived: config.arrived,
    queued: false,
    position: null,
    gpsError: null,
    watchId: null,

    init() {
        if (!('geolocation' in navigator)) {
            this.gpsError = 'Perangkat ini tidak mendukung GPS.';

            return;
        }

        this.watchId = navigator.geolocation.watchPosition(
            (p) => {
                this.gpsError = null;
                this.position = { lat: p.coords.latitude, lng: p.coords.longitude, accuracy: p.coords.accuracy };
            },
            (e) => {
                this.gpsError = e.code === 1 ? 'Izin lokasi ditolak. Aktifkan izin lokasi untuk situs ini di pengaturan browser.' : 'Lokasi belum terbaca. Aktifkan GPS dan coba di tempat terbuka.';
            },
            { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 },
        );
        window.addEventListener('erp-offline-changed', (e) => {
            if (this.queued && e.detail?.left === 0) window.location.reload();
        });
    },

    destroy() {
        if (this.watchId !== null) navigator.geolocation.clearWatch(this.watchId);
    },

    async arrive() {
        if (!this.position) {
            await window.CrmDialog.run({ task: async () => ({ ok: false, title: 'Lokasi belum terbaca', message: this.gpsError || 'Aktifkan GPS dan tunggu sebentar.' }) });

            return;
        }

        const outcome = await window.CrmDialog.run({
            confirm: { title: `Tiba di ${this.label}?`, message: 'Waktu dan lokasi Anda dicatat.', confirmText: 'Tiba' },
            loadingText: 'Mencatat kedatangan…',
            task: () => this.send(),
        });

        if (outcome?.ok && !this.queued) window.location.reload();
    },

    async send() {
        const fields = { uuid: crypto.randomUUID(), occurred_at: new Date().toISOString(), offline: navigator.onLine ? '' : '1', lat: this.position.lat, lng: this.position.lng, accuracy_m: Math.round(this.position.accuracy) };
        const form = () => {
            const data = new FormData();
            for (const [k, v] of Object.entries(fields)) if (v !== '' && v !== null && v !== undefined) data.append(k, v);

            return data;
        };
        const token = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
        const post = () => fetch(this.url, { method: 'POST', body: form(), credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token() } });

        try {
            if (!navigator.onLine) throw new TypeError('offline');
            let res = await post();

            if (res.status === 419) {
                await fetch('/csrf-token', { credentials: 'same-origin' }).then((r) => r.json()).then((j) => document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', j.token)).catch(() => {});
                res = await post();
            }

            const json = await res.json().catch(() => ({}));

            if (res.ok) {
                this.arrived = true;

                return { ok: true, message: json.message };
            }

            if (res.status === 422) return { ok: false, message: json.message || 'Ditolak server.' };

            throw new TypeError('server');
        } catch (e) {
            if (!(e instanceof TypeError)) throw e;

            await window.ErpOffline.enqueue({ url: this.url, label: `Tiba di ${this.label}`, fields: { ...fields, offline: '1' }, files: [] });
            this.queued = true;
            this.arrived = true;

            return { ok: true, title: 'Tersimpan di perangkat', message: 'Tidak ada sinyal. Data dikirim otomatis begitu online lagi.' };
        }
    },
});
