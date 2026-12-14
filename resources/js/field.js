/**
 * Layar lapangan: GPS + kamera langsung (tanpa unggah dari galeri).
 * Server tetap yang memutuskan; angka di layar hanya membantu pengguna.
 */

/**
 * Lampiran draf laporan disimpan di IndexedDB terpisah (localStorage tidak muat berkas), dengan kunci yang sama
 * dengan draf teksnya. Semua fungsi menelan galat: tanpa penyimpanan, draf tetap jalan hanya dengan teks.
 */
const DRAFT_DB = 'erp-drafts';
const DRAFT_STORE = 'files';

function draftDb() {
    return new Promise((resolve, reject) => {
        const req = indexedDB.open(DRAFT_DB, 1);
        req.onupgradeneeded = () => req.result.createObjectStore(DRAFT_STORE);
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}

async function draftFiles(mode, key, value) {
    try {
        const db = await draftDb();

        return await new Promise((resolve) => {
            const tx = db.transaction(DRAFT_STORE, mode === 'get' ? 'readonly' : 'readwrite');
            const store = tx.objectStore(DRAFT_STORE);
            const req = mode === 'get' ? store.get(key) : mode === 'put' ? store.put(value, key) : store.delete(key);
            req.onsuccess = () => resolve(req.result ?? null);
            req.onerror = () => resolve(null);
        });
    } catch {
        return null;
    }
}

export default (config) => ({
    mode: config.mode,
    target: config.target,
    radius: config.radius,

    position: null,
    gpsError: null,
    watchId: null,

    stream: null,
    cameraError: null,
    photo: null,
    photoUrl: null,

    busy: false,
    error: null,
    fieldErrors: {},

    aiNotes: '',
    aiBusy: false,
    aiNotice: '',
    aiError: '',

    draftKey: null,
    draftSaved: false,
    draftFilesRestored: 0,

    init() {
        this.startGps();
        if (this.mode === 'in') this.startCamera();
        else this.setupDraft();
    },

    /**
     * Draf laporan tersimpan otomatis di perangkat (teks dan lampiran) supaya tidak hilang
     * saat sinyal putus atau halaman tertutup. Dibuang setelah check-out berhasil.
     */
    setupDraft() {
        const form = this.$root.querySelector('form');
        if (!form) return;

        this.draftKey = `crm_report_draft:${config.url}`;

        try {
            const saved = JSON.parse(localStorage.getItem(this.draftKey) || 'null');

            if (saved) {
                for (const el of form.elements) {
                    if (!el.name || !(el.name in saved) || el.type === 'file' || el.type === 'hidden') continue;
                    const value = saved[el.name];

                    if (el.type === 'checkbox') el.checked = Array.isArray(value) ? value.includes(el.value) : Boolean(value);
                    else if (typeof value === 'string') el.value = value;
                }
                this.draftSaved = true;
            }
        } catch {
            // penyimpanan tidak tersedia: abaikan
        }

        const save = () => {
            const data = {};

            for (const el of form.elements) {
                if (!el.name || el.type === 'file' || el.type === 'hidden' || el.name === '_token') continue;

                if (el.type === 'checkbox') {
                    if (el.name.endsWith('[]')) (data[el.name] ||= []).push(...(el.checked ? [el.value] : []));
                    else data[el.name] = el.checked;
                } else {
                    data[el.name] = el.value;
                }
            }

            try {
                localStorage.setItem(this.draftKey, JSON.stringify(data));
                this.draftSaved = true;
            } catch {
                // penuh atau diblokir: abaikan
            }
        };

        form.addEventListener('input', save);
        form.addEventListener('change', save);
        this.setupDraftFiles(form);
    },

    /** Pulihkan lampiran draf ke kolom berkas, dan simpan ulang setiap kali pilihan berkas berubah. */
    async setupDraftFiles(form) {
        const input = form.querySelector('input[type=file][name="attachments[]"]');
        if (!input) return;

        const stored = await draftFiles('get', this.draftKey);

        if (Array.isArray(stored) && stored.length && typeof DataTransfer !== 'undefined') {
            const transfer = new DataTransfer();
            stored.forEach((f) => transfer.items.add(new File([f.blob], f.name, { type: f.type })));
            input.files = transfer.files;
            this.draftFilesRestored = stored.length;
            this.draftSaved = true;
        }

        input.addEventListener('change', async () => {
            this.draftFilesRestored = 0;
            const files = Array.from(input.files || []);

            if (files.length === 0) await draftFiles('delete', this.draftKey);
            else await draftFiles('put', this.draftKey, files.map((f) => ({ name: f.name, type: f.type, blob: f })));
            this.draftSaved = true;
        });
    },

    clearDraft() {
        try {
            if (this.draftKey) localStorage.removeItem(this.draftKey);
        } catch {
            // abaikan
        }

        if (this.draftKey) draftFiles('delete', this.draftKey);
    },

    destroy() {
        if (this.watchId !== null) navigator.geolocation.clearWatch(this.watchId);
        this.stopCamera();
    },

    startGps() {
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
                this.gpsError = e.code === 1
                    ? 'Izin lokasi ditolak. Aktifkan izin lokasi untuk situs ini di pengaturan browser.'
                    : 'Lokasi belum terbaca. Pastikan GPS aktif dan coba di tempat terbuka.';
            },
            { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 },
        );
    },

    async startCamera() {
        if (!navigator.mediaDevices?.getUserMedia) {
            this.cameraError = 'Browser ini tidak mendukung kamera.';
            return;
        }
        try {
            this.stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1600 }, height: { ideal: 1200 } },
                audio: false,
            });
            this.$refs.video.srcObject = this.stream;
        } catch {
            this.cameraError = 'Kamera tidak bisa dibuka. Izinkan akses kamera untuk situs ini.';
        }
    },

    stopCamera() {
        this.stream?.getTracks().forEach((t) => t.stop());
        this.stream = null;
    },

    get distance() {
        if (!this.position || !this.target) return null;
        return Math.round(haversine(this.position.lat, this.position.lng, this.target.lat, this.target.lng));
    },

    get accuracyText() {
        return this.position ? `±${Math.round(this.position.accuracy)} m` : '—';
    },

    get inRadius() {
        return this.distance !== null && this.distance <= this.radius;
    },

    get ready() {
        if (!this.position) return false;
        return this.mode === 'out' || this.inRadius;
    },

    capture() {
        const video = this.$refs.video;
        if (!video.videoWidth) return;
        const canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        canvas.getContext('2d').drawImage(video, 0, 0);
        canvas.toBlob((blob) => {
            this.photo = blob;
            this.photoUrl = URL.createObjectURL(blob);
        }, 'image/jpeg', 0.85);
    },

    retake() {
        if (this.photoUrl) URL.revokeObjectURL(this.photoUrl);
        this.photo = null;
        this.photoUrl = null;
    },

    deviceId() {
        try {
            let id = localStorage.getItem('crm_device');
            if (!id) {
                id = crypto.randomUUID();
                localStorage.setItem('crm_device', id);
            }
            return id;
        } catch {
            return null;
        }
    },

    /** Minta draf laporan dari catatan, lalu isikan ke form (masih bisa diubah sebelum dikirim). */
    async aiDraft(url) {
        if (this.aiBusy) return;
        this.aiBusy = true;
        this.aiNotice = '';
        this.aiError = '';

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                body: JSON.stringify({ notes: this.aiNotes }),
            });
            const body = await response.json().catch(() => ({}));

            if (!response.ok) {
                this.aiError = body.errors?.notes?.[0] || body.message || 'Draf AI gagal dibuat. Isi laporan secara manual.';
                return;
            }

            const form = this.$root.querySelector('form');
            const d = body.draft;
            const setValue = (name, value) => {
                const el = form.elements[name];
                if (!el || value === '' || value === null) return;
                el.value = value;
                el.dispatchEvent(new Event('input', { bubbles: true }));
            };
            const setChecked = (el, checked) => {
                el.checked = checked;
                el.dispatchEvent(new Event('change', { bubbles: true }));
            };

            setValue('outcome', d.outcome);
            setValue('summary', d.summary);
            setValue('obstacles', d.obstacles);
            form.querySelectorAll('input[name="services[]"]').forEach((el) => setChecked(el, d.services.includes(el.value)));
            const quotation = form.elements.wants_quotation;
            const special = form.elements.needs_special_rate;
            if (quotation && d.wants_quotation) setChecked(quotation, true);
            if (special && d.needs_special_rate) setChecked(special, true);

            this.aiNotice = 'Draf terisi di bawah. Periksa dan perbaiki sebelum check-out.';
        } catch {
            this.aiError = 'Tidak ada koneksi. Isi laporan secara manual.';
        } finally {
            this.aiBusy = false;
        }
    },

    async submit(event) {
        if (this.busy || !this.position) return;
        this.busy = true;
        this.error = null;
        this.fieldErrors = {};

        const data = new FormData(event.target);
        data.set('lat', this.position.lat);
        data.set('lng', this.position.lng);
        data.set('accuracy_m', this.position.accuracy);
        data.set('client_time', new Date().toISOString());
        data.set('occurred_at', new Date().toISOString());
        data.set('offline', '1');
        const device = this.deviceId();
        if (device) data.set('device_id', device);
        if (this.mode === 'in' && this.photo) data.set('photo', this.photo, 'check-in.jpg');

        const checkIn = this.mode === 'in';
        let redirect = null;

        const outcome = await window.CrmDialog.run({
            confirm: {
                title: checkIn ? 'Check-in sekarang?' : 'Check-out sekarang?',
                message: 'Lokasi GPS dan waktu server akan dicatat sebagai bukti kunjungan.',
                confirmText: checkIn ? 'Check-in' : 'Check-out',
            },
            loadingText: checkIn ? 'Mengirim check-in…' : 'Mengirim check-out…',
            task: async () => {
                let res;

                try {
                    if (!navigator.onLine) throw new TypeError('offline');
                    res = await fetch(config.url, {
                        method: 'POST',
                        body: data,
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf },
                        credentials: 'same-origin',
                    });
                } catch (e) {
                    if (!(e instanceof TypeError)) throw e;

                    // Tanpa sinyal: simpan di perangkat (termasuk foto), kirim otomatis nanti.
                    const fields = {};
                    const files = [];
                    for (const [k, v] of data.entries()) {
                        if (v instanceof Blob) files.push({ field: k, blob: v, filename: v.name || 'foto.jpg' });
                        else if (k !== '_token') fields[k] = v;
                    }
                    await window.ErpOffline.enqueue({ url: config.url, label: checkIn ? 'Check-in kunjungan' : 'Check-out kunjungan', fields, files });
                    redirect = config.showUrl;

                    return { ok: true, title: 'Tersimpan di perangkat', message: 'Tidak ada sinyal. Data dikirim otomatis begitu online lagi, lalu supervisor dapat memeriksanya.' };
                }

                const body = await res.json().catch(() => ({}));

                if (res.ok) {
                    redirect = body.redirect;

                    return { ok: true, message: checkIn ? 'Check-in tercatat.' : 'Check-out dan laporan tersimpan.' };
                }

                this.fieldErrors = body.errors || {};
                const lines = Object.values(this.fieldErrors).flat();

                return { ok: false, message: body.message || 'Gagal menyimpan. Coba lagi.', lines: lines.filter((l) => l !== body.message) };
            },
        });

        this.busy = false;
        if (outcome === null) return;

        if (outcome.ok) {
            this.clearDraft();
            this.stopCamera();
            window.location.href = redirect;

            return;
        }

        this.error = outcome.message;
    },
});

function haversine(lat1, lng1, lat2, lng2) {
    const rad = (d) => (d * Math.PI) / 180;
    const a = Math.sin(rad(lat2 - lat1) / 2) ** 2
        + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(rad(lng2 - lng1) / 2) ** 2;
    return 2 * 6371008.8 * Math.asin(Math.min(1, Math.sqrt(a)));
}
