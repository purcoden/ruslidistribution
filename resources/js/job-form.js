/**
 * Pembangun pertanyaan penyaring pada form lowongan. Tiap pertanyaan punya tipe (Ya/Tidak, angka, pilihan, teks)
 * dan syarat wajib opsional. Pemeriksaan resmi dan normalisasi dilakukan di server.
 */
const blank = () => ({ key: '', label: '', type: 'yes_no', required: true, options: '', rule_answer: '', rule_min: '', rule_max: '', rule_accept: '' });

export default (config) => ({
    questions: (config.questions ?? []).map((q) => ({ ...blank(), ...q })),
    add() {
        if (this.questions.length < 15) this.questions.push(blank());
    },
    remove(i) {
        this.questions.splice(i, 1);
    },
    move(i, dir) {
        const j = i + dir;
        if (j < 0 || j >= this.questions.length) return;
        [this.questions[i], this.questions[j]] = [this.questions[j], this.questions[i]];
    },
});
