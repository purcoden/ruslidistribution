/** Checkpoint "kembali ke kantor" untuk kunjungan sales. Lokasi wajib; tanpa sinyal, disimpan dan dikirim otomatis. */
export default (config) => ({
    done: config.done,
    busy: false,

    position() {
        return new Promise((resolve, reject) => {
            if (!('geolocation' in navigator)) return reject(new Error('Perangkat ini tidak mendukung GPS.'));
            navigator.geolocation.getCurrentPosition(
                (p) => resolve({ lat: p.coords.latitude, lng: p.coords.longitude, accuracy: Math.round(p.coords.accuracy) }),
                (e) => reject(new Error(e.code === 1 ? 'Izin lokasi ditolak. Aktifkan izin lokasi untuk situs ini.' : 'Lokasi belum terbaca. Aktifkan GPS dan coba lagi.')),
                { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
            );
        });
    },

    async submit() {
        if (this.busy) return;
        this.busy = true;
        let queued = false;

        const outcome = await window.CrmDialog.run({
            confirm: { title: 'Sudah kembali ke kantor?', message: 'Waktu dan lokasi Anda dicatat.', confirmText: 'Sudah kembali' },
            loadingText: 'Mencatat…',
            task: async () => {
                let pos;
                try {
                    pos = await this.position();
                } catch (e) {
                    return { ok: false, message: e.message };
                }

                const fields = { lat: pos.lat, lng: pos.lng, accuracy_m: pos.accuracy, occurred_at: new Date().toISOString(), offline: 1 };
                const data = new FormData();
                Object.entries(fields).forEach(([k, v]) => data.append(k, v));

                try {
                    if (!navigator.onLine) throw new TypeError('offline');
                    const res = await fetch(config.url, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' } });
                    const json = await res.json().catch(() => ({}));
                    if (res.ok) return { ok: true, message: json.message };
                    if (res.status === 422) return { ok: false, message: json.message || 'Ditolak server.' };
                    throw new TypeError('server');
                } catch (e) {
                    if (!(e instanceof TypeError)) throw e;
                    await window.ErpOffline.enqueue({ url: config.url, label: 'Kembali ke kantor', fields: { ...fields }, files: [] });
                    queued = true;

                    return { ok: true, queued: true, title: 'Tersimpan di perangkat', message: 'Tidak ada sinyal. Data dikirim otomatis begitu online lagi.' };
                }
            },
        });

        this.busy = false;
        if (outcome?.ok) {
            this.done = true;
            if (!queued) window.location.reload();
        }
    },
});
