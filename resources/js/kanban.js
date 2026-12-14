import Sortable from 'sortablejs';

/**
 * Kanban pipeline. Seret kartu antar kolom; server memvalidasi aturan tahap.
 * Tahap yang butuh isian tambahan (Lost, Visit, Won) membuka dialog lebih dulu.
 * Bila server menolak, kartu dikembalikan ke tempat semula.
 */
export default (config) => ({
    error: '',
    dialogError: '',
    pending: null,
    form: { lost_reason_id: '', next_visit_at: '', est_value_idr: '' },
    labels: {
        new: 'New Lead', contacted: 'Contacted / Qualified', visit_scheduled: 'Field Visit Scheduled',
        quotation_sent: 'Quotation Sent', negotiation: 'Negotiation', won: 'Closed Won', lost: 'Closed Lost',
    },

    init() {
        if (!config.canMove) return;

        this.$el.querySelectorAll('[data-stage]').forEach((column) => {
            Sortable.create(column, {
                group: 'pipeline',
                animation: 150,
                draggable: 'article',
                ghostClass: 'opacity-40',
                // Berbasis pointer agar sama di desktop dan layar sentuh. Di sentuhan, tahan sebentar
                // sebelum menyeret supaya papan masih bisa di-scroll dengan jari.
                forceFallback: true,
                fallbackTolerance: 4,
                delay: 150,
                delayOnTouchOnly: true,
                onEnd: (evt) => this.moved(evt),
            });
        });
    },

    moved(evt) {
        const from = evt.from.dataset.stage;
        const to = evt.to.dataset.stage;
        this.refreshCounts();

        if (from === to) return;

        const move = { id: evt.item.dataset.id, stage: to, label: this.labels[to], item: evt.item, fromColumn: evt.from, oldIndex: evt.oldIndex };

        if (['lost', 'visit_scheduled', 'won'].includes(to)) {
            this.form = { lost_reason_id: '', next_visit_at: '', est_value_idr: '' };
            this.dialogError = '';
            this.pending = move;

            return;
        }

        this.send(move, {});
    },

    /** Pindah tahap dari daftar ponsel (tanpa kartu DOM): tahap yang butuh isian membuka dialog dulu. */
    mobileMove(id, stage) {
        const move = { id, stage, label: this.labels[stage], item: null, fromColumn: null, oldIndex: 0, reload: true };

        if (['lost', 'visit_scheduled', 'won'].includes(stage)) {
            this.form = { lost_reason_id: '', next_visit_at: '', est_value_idr: '' };
            this.dialogError = '';
            this.pending = move;

            return;
        }

        this.send(move, {});
    },

    cancel() {
        if (this.pending) this.revert(this.pending);
        this.pending = null;
    },

    confirm() {
        this.send(this.pending, this.form, true);
    },

    async send(move, extra, fromDialog = false) {
        this.error = '';

        const outcome = await window.CrmDialog.run({
            // Dialog tahap (alasan kalah, jadwal kunjungan, nilai) sudah berfungsi sebagai konfirmasi.
            confirm: fromDialog ? null : { title: `Pindahkan ke ${move.label}?`, message: 'Tahap opportunity akan diperbarui.', confirmText: 'Pindahkan' },
            loadingText: 'Memindahkan…',
            task: async () => {
                const response = await fetch(`${config.url}/${move.id}/transition`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.token },
                    body: JSON.stringify({ stage: move.stage, ...this.clean(extra) }),
                });

                if (response.ok) return { ok: true, message: `Opportunity dipindahkan ke ${move.label}.` };

                const body = await response.json().catch(() => ({}));

                return { ok: false, message: body.message || (response.status === 403 ? 'Anda tidak boleh memindahkan opportunity ini.' : 'Gagal memindahkan tahap.') };
            },
        });

        if (outcome === null) {
            this.revert(move);

            return;
        }

        if (outcome.ok) {
            this.pending = null;
            if (move.reload) window.location.reload();

            return;
        }

        if (fromDialog) {
            this.dialogError = outcome.message;

            return;
        }

        this.revert(move);
        this.error = outcome.message;
    },

    clean(extra) {
        const out = Object.fromEntries(Object.entries(extra).filter(([, value]) => value !== '' && value !== null));
        if (out.est_value_idr !== undefined) out.est_value_idr = String(out.est_value_idr).replace(/\D/g, '');

        return out;
    },

    revert(move) {
        if (!move.item) return;

        const reference = move.fromColumn.children[move.oldIndex] || null;
        move.fromColumn.insertBefore(move.item, reference);
        this.refreshCounts();
    },

    refreshCounts() {
        this.$el.querySelectorAll('[data-stage]').forEach((column) => {
            const badge = column.closest('section').querySelector('[data-count]');
            if (badge) badge.textContent = column.querySelectorAll('article').length;
        });
    },
});
