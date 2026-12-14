const DEFAULTS = {
    heading: { title: '', text: '' },
    text: { text: '' },
    button: { label: '', url: '' },
    image: { url: '', alt: '', link: '' },
    table: { title: '', text: '' },
    callout: { text: '' },
    divider: {},
    signature: {},
};

/**
 * Builder email: daftar blok yang bisa ditambah, dihapus, dan digeser. Pratinjau diperbarui dengan
 * mengirim blok ke endpoint pratinjau (halaman dirender server) ke dalam iframe.
 */
export default (config) => ({
    channel: config.channel,
    blocks: [],
    preheader: config.preheader || '',
    subjects: config.subjects || '',
    device: 'desktop',
    timer: null,

    init() {
        this.blocks = (config.blocks || []).map((b) => ({ ...DEFAULTS[b.type], ...b }));
        this.$watch('blocks', () => this.queuePreview(), { deep: true });
        this.$watch('preheader', () => this.queuePreview());
        this.$watch('subjects', () => this.queuePreview());
        this.$nextTick(() => this.refreshPreview());
    },

    add(type) {
        if (this.blocks.length >= config.max) return;
        this.blocks.push({ type, ...DEFAULTS[type] });
    },

    remove(i) {
        this.blocks.splice(i, 1);
    },

    move(i, by) {
        const j = i + by;
        if (j < 0 || j >= this.blocks.length) return;
        [this.blocks[i], this.blocks[j]] = [this.blocks[j], this.blocks[i]];
    },

    label(type) {
        return config.types[type] || type;
    },

    fields(block) {
        return Object.keys(DEFAULTS[block.type] || {});
    },

    queuePreview() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.refreshPreview(), 700);
    },

    refreshPreview() {
        if (this.channel !== 'email' || !this.$refs.previewForm) return;
        this.$nextTick(() => this.$refs.previewForm.requestSubmit());
    },
});
