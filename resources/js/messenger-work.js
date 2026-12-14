/**
 * Layar kerja messenger: Tiba / Selesai / Gagal per tujuan, lalu Kembali ke kantor.
 * Lokasi wajib; foto (hanya dari kamera langsung) dan tanda tangan sesuai aturan tugas.
 * Tanpa sinyal, checkpoint disimpan di perangkat dan dikirim otomatis saat online (offline-queue.js).
 */
const REASONS = ['Penerima tidak ada', 'Kantor tutup', 'Alamat tidak ditemukan', 'Dokumen ditolak penerima', 'Lainnya'];

export default (config) => ({
    taskId: config.taskId,
    url: config.url,
    proof: config.proof,
    status: config.status,
    readyToReturn: config.readyToReturn,
    stops: config.stops,
    reasons: REASONS,

    position: null,
    gpsError: null,
    watchId: null,

    sheet: null, // { mode: 'finish' | 'fail', stop }
    form: { receiver: '', note: '', reasonPreset: REASONS[0], reason: '', reschedule: '' },
    photo: null,
    photoUrl: null,
    stream: null,
    cameraError: null,
    drawing: false,
    signed: false,

    init() {
        this.startGps();
        this.applyPending();
        window.addEventListener('erp-offline-changed', () => this.reloadIfSynced());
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
                this.gpsError = e.code === 1 ? 'Izin lokasi ditolak. Aktifkan izin lokasi untuk situs ini di pengaturan browser.' : 'Lokasi belum terbaca. Aktifkan GPS dan coba di tempat terbuka.';
            },
            { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 },
        );
    },

    get closed() {
        return this.stops.every((s) => ['done', 'failed'].includes(s.status));
    },

    get canReturn() {
        return this.status === 'in_progress' && this.closed && !this.returned;
    },

    returned: config.returned,

    // ---------- Checkpoint ----------

    async arrive(stop) {
        await this.run({
            confirm: { title: `Tiba di ${stop.name}?`, message: 'Waktu dan lokasi Anda dicatat.', confirmText: 'Tiba' },
            loading: 'Mencatat kedatangan…', type: 'arrive', stop,
        });
    },

    async comeBack() {
        await this.run({
            confirm: { title: 'Sudah kembali ke kantor?', message: 'Waktu dan lokasi Anda dicatat, lalu tugas ditutup.', confirmText: 'Sudah kembali' },
            loading: 'Mencatat kembali ke kantor…', type: 'return',
        });
    },

    openSheet(mode, stop) {
        this.sheet = { mode, stop };
        this.form = { receiver: '', note: '', reasonPreset: REASONS[0], reason: '', reschedule: '' };
        this.retake();
        this.signed = false;
        this.$nextTick(() => {
            if (mode === 'finish') {
                this.clearSignature();
                if (this.proof.photo) this.startCamera();
            }
        });
    },

    closeSheet() {
        this.stopCamera();
        this.sheet = null;
    },

    async submitSheet() {
        const { mode, stop } = this.sheet;
        const fields = { note: this.form.note };
        let photo = null;

        if (mode === 'finish') {
            if (this.proof.receiver && !this.form.receiver.trim()) return this.sheetError('Isi nama penerima.');
            if (this.proof.signature && !this.signed) return this.sheetError('Minta penerima menandatangani dulu.');
            fields.receiver_name = this.form.receiver.trim();
            if (this.signed) fields.signature = this.$refs.pad.toDataURL('image/png');
            photo = this.photo;
        } else {
            const reason = this.form.reasonPreset === 'Lainnya' ? this.form.reason.trim() : this.form.reasonPreset + (this.form.reason.trim() ? ` — ${this.form.reason.trim()}` : '');
            if (!reason) return this.sheetError('Tulis alasan gagal.');
            fields.reason = reason;
            if (this.form.reschedule) fields.reschedule_at = new Date(this.form.reschedule).toISOString();
        }

        const done = await this.run({
            confirm: mode === 'finish'
                ? { title: `Selesaikan ${stop.name}?`, message: 'Bukti serah terima dikirim.', confirmText: 'Selesai' }
                : { title: `Tandai gagal di ${stop.name}?`, message: fields.reschedule_at ? 'Tujuan ini dijadwalkan ulang.' : 'Tujuan ini ditutup sebagai gagal.', confirmText: 'Tandai gagal', destructive: true },
            loading: 'Mengirim…', type: mode === 'finish' ? 'finish' : 'fail', stop, fields, photo,
        });

        if (done) this.closeSheet();
    },

    sheetError(message) {
        return window.CrmDialog.run({ task: async () => ({ ok: false, title: 'Belum lengkap', message }) });
    },

    /** @returns {Promise<boolean>} true bila tercatat (online maupun antre) */
    async run({ confirm, loading, type, stop = null, fields = {}, photo = null }) {
        if (!this.position) {
            await this.sheetError(this.gpsError || 'Lokasi belum terbaca. Aktifkan GPS dan tunggu sebentar.');

            return false;
        }

        let queued = false;
        const outcome = await window.CrmDialog.run({
            confirm, loadingText: loading,
            task: async () => {
                const result = await this.send(type, stop, fields, photo);
                queued = result.queued === true;

                return result;
            },
        });

        if (outcome?.ok && !queued) this.reloadSoon();

        return Boolean(outcome?.ok);
    },

    async send(type, stop, fields, photo) {
        const uuid = crypto.randomUUID();
        const base = {
            type, uuid, occurred_at: new Date().toISOString(), lat: this.position.lat, lng: this.position.lng, accuracy_m: Math.round(this.position.accuracy),
            ...(stop ? { stop_id: stop.id } : {}), ...fields,
        };
        const files = photo ? [{ field: 'photo', blob: photo, filename: 'bukti.jpg' }] : [];

        const form = () => {
            const data = new FormData();
            for (const [k, v] of Object.entries(base)) if (v !== '' && v !== null && v !== undefined) data.append(k, v);
            files.forEach((f) => data.append(f.field, f.blob, f.filename));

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
                this.status = json.status ?? this.status;
                json.stops?.forEach((s) => { const local = this.stops.find((x) => x.id === s.id); if (local) local.status = s.status; });
                if (type === 'return') this.returned = true;

                return { ok: true, message: json.message };
            }

            if (res.status === 422) return { ok: false, message: json.message || 'Ditolak server.' };
            if (res.status === 401) throw new TypeError('auth');

            throw new TypeError('server');
        } catch (e) {
            if (!(e instanceof TypeError)) throw e;

            await window.ErpOffline.enqueue({ url: this.url, label: this.label(type, stop), taskId: this.taskId, type, stopId: stop?.id ?? null, fields: base, files });
            this.applyLocal(type, stop);

            return { ok: true, queued: true, title: 'Tersimpan di perangkat', message: 'Tidak ada sinyal. Data dikirim otomatis begitu online lagi.' };
        }
    },

    label(type, stop) {
        return ({ arrive: 'Tiba', finish: 'Selesai', fail: 'Gagal', return: 'Kembali ke kantor' })[type] + (stop ? ` · ${stop.name}` : '');
    },

    applyLocal(type, stop) {
        if (type === 'return') {
            this.returned = true;
            this.status = 'completed';

            return;
        }

        const local = this.stops.find((s) => s.id === stop.id);
        if (!local) return;
        local.status = { arrive: 'arrived', finish: 'done', fail: 'failed' }[type];
        local.queued = true;
        if (this.status === 'assigned') this.status = 'in_progress';
    },

    async applyPending() {
        for (const entry of await window.ErpOffline.all()) {
            if (entry.taskId !== this.taskId) continue;
            this.applyLocal(entry.type, entry.stopId ? { id: entry.stopId } : null);
        }
    },

    reloadSoon() {
        setTimeout(() => window.location.reload(), 300);
    },

    async reloadIfSynced() {
        if ((await window.ErpOffline.all()).filter((e) => e.taskId === this.taskId).length === 0 && this.stops.some((s) => s.queued)) window.location.reload();
    },

    // ---------- Kamera (hanya kamera langsung, bukan galeri) ----------

    async startCamera() {
        this.cameraError = null;

        if (!navigator.mediaDevices?.getUserMedia) {
            this.cameraError = 'Browser ini tidak mendukung kamera. Foto bersifat opsional, Anda bisa melanjutkan tanpa foto.';

            return;
        }

        try {
            this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1600 }, height: { ideal: 1200 } }, audio: false });
            this.$refs.video.srcObject = this.stream;
        } catch {
            this.cameraError = 'Kamera tidak bisa dibuka. Foto bersifat opsional, Anda bisa melanjutkan tanpa foto.';
        }
    },

    stopCamera() {
        this.stream?.getTracks().forEach((t) => t.stop());
        this.stream = null;
    },

    capture() {
        const video = this.$refs.video;
        if (!video.videoWidth) return;

        const scale = Math.min(1, 1600 / Math.max(video.videoWidth, video.videoHeight));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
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

    // ---------- Tanda tangan ----------

    clearSignature() {
        const pad = this.$refs.pad;
        if (!pad) return;
        const ctx = pad.getContext('2d');
        ctx.clearRect(0, 0, pad.width, pad.height);
        ctx.lineWidth = 2.5;
        ctx.lineCap = 'round';
        ctx.strokeStyle = '#101828';
        this.signed = false;
    },

    point(e) {
        const r = this.$refs.pad.getBoundingClientRect();

        return { x: (e.clientX - r.left) * (this.$refs.pad.width / r.width), y: (e.clientY - r.top) * (this.$refs.pad.height / r.height) };
    },

    padDown(e) {
        this.drawing = true;
        this.$refs.pad.setPointerCapture(e.pointerId);
        const ctx = this.$refs.pad.getContext('2d');
        const p = this.point(e);
        ctx.beginPath();
        ctx.moveTo(p.x, p.y);
    },

    padMove(e) {
        if (!this.drawing) return;
        const ctx = this.$refs.pad.getContext('2d');
        const p = this.point(e);
        ctx.lineTo(p.x, p.y);
        ctx.stroke();
        this.signed = true;
    },

    padUp() {
        this.drawing = false;
    },
});
