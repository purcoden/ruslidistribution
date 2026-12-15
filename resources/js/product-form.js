import { confirmIos, showErrorIos } from './ios-alert';

const MAX_SIDE = 1600;
let seq = 0;
const key = (prefix) => `${prefix}n${Date.now().toString(36)}${++seq}`;

const blankVariant = (from = {}) => ({
    key: key('v'),
    id: null,
    sku: '',
    options: {},
    price: from.price ?? '',
    initial_cost: from.initial_cost ?? '',
    content_quantity: from.content_quantity ?? '',
    content_unit: from.content_unit ?? '',
    weight_kg: from.weight_kg ?? '',
    length_cm: from.length_cm ?? '',
    width_cm: from.width_cm ?? '',
    height_cm: from.height_cm ?? '',
    barcodes: {},
    internal: null,
});

/**
 * Shrinks a photo taken with a phone camera before upload, so it fits the server's upload limit
 * and loads quickly. Files that are already small, or can't be decoded, are sent as they are.
 */
async function shrink(file) {
    if (!file.type.startsWith('image/') || file.size < 600_000) return file;

    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close?.();

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));
        if (!blob || blob.size >= file.size) return file;

        return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
    } catch {
        return file;
    }
}

/**
 * Product form: units, attributes → variants, barcodes per unit, and photos. All rows are rendered
 * from this state with x-for, so the field names follow the order on screen.
 */
export default (initial = {}) => ({
    ...initial,
    existingPhotos: initial.existingPhotos ?? [],
    removePhotos: [],
    mainPhoto: initial.existingPhotos?.[0]?.id ?? null,
    newPhotos: [],
    maxPhotos: initial.maxPhotos ?? 8,
    open: {},

    init() {
        this.attributes = (this.attributes ?? []).map((a) => ({ ...a, text: a.values.join(', ') }));
        if (this.variants.length <= 3) this.variants.forEach((v) => (this.open[v.key] = true));
        this.$watch('type', (type) => type === 'service' && (this.trackExpiry = false));
    },

    get baseUnit() {
        return this.units[0];
    },

    get photoCount() {
        return this.existingPhotos.length - this.removePhotos.length + this.newPhotos.length;
    },

    addUnit() {
        if (this.units.length >= 6) return;
        this.units.push({ key: key('u'), id: null, name: '', factor: '' });
        this.$nextTick(() => this.$refs.units?.querySelector('li:last-child input')?.focus());
    },

    removeUnit(index) {
        const [unit] = this.units.splice(index, 1);
        this.variants.forEach((v) => delete v.barcodes[unit.key]);
    },

    async setHasVariants(on) {
        if (on) {
            this.hasVariants = true;
            if (this.attributes.length === 0) this.addAttribute();
            return;
        }

        if (this.variants.length > 1) {
            const ok = await confirmIos({
                title: 'Remove the variants?',
                message: `Only the first SKU (${this.variants[0].sku || 'new'}) is kept. The others are deleted when you save.`,
                confirmText: 'Remove',
                destructive: true,
            });
            if (!ok) {
                this.$refs.variantSwitch.checked = true;
                return;
            }
        }

        this.hasVariants = false;
        this.attributes = [];
        this.variants = [{ ...this.variants[0], options: {} }];
        this.open[this.variants[0].key] = true;
    },

    addAttribute() {
        if (this.attributes.length >= 3) return;
        this.attributes.push({ name: '', values: [], text: '' });
    },

    removeAttribute(index) {
        this.attributes.splice(index, 1);
        this.generate();
    },

    parseValues(attribute) {
        const seen = new Set();
        attribute.values = attribute.text
            .split(',')
            .map((v) => v.trim())
            .filter((v) => v && !seen.has(v.toLowerCase()) && seen.add(v.toLowerCase()));
    },

    /** Builds one variant per combination of values; variants that already match a combination are kept. */
    generate() {
        this.attributes.forEach((a) => this.parseValues(a));
        const attrs = this.attributes.filter((a) => a.name.trim() && a.values.length);
        if (attrs.length === 0) return;

        const combos = attrs.reduce(
            (list, a) => list.flatMap((combo) => a.values.map((value) => ({ ...combo, [a.name.trim()]: value }))),
            [{}],
        );

        if (combos.length > 100) {
            showErrorIos('Too many variants', `That makes ${combos.length} combinations. The limit is 100 per product.`);
            return;
        }

        const same = (a, b) => Object.keys(a).length === Object.keys(b).length && Object.entries(a).every(([k, v]) => b[k] === v);
        const template = this.variants[0] ?? {};
        const next = combos.map((options) => {
            const match = this.variants.find((v) => same(v.options, options)) ?? this.variants.find((v) => Object.keys(v.options).length === 0 && !v._taken);
            if (match) {
                match._taken = true;
                return { ...match, options };
            }
            return { ...blankVariant(template), options };
        });
        next.forEach((v) => delete v._taken);

        const dropped = this.variants.filter((v) => v.id && !next.some((n) => n.key === v.key));
        this.variants = next;
        if (dropped.length) {
            showErrorIos('Some variants will be removed', `${dropped.map((v) => v.sku).join(', ')} no longer match the options and are deleted when you save.`);
        }
    },

    removeVariant(index) {
        this.variants.splice(index, 1);
    },

    optionLabel(variant) {
        return Object.values(variant.options).join(' / ') || 'New variant';
    },

    copyPriceToAll(variant) {
        this.variants.forEach((v) => (v.price = variant.price));
    },

    async addPhotos(event) {
        const files = [...event.target.files];
        event.target.value = '';
        const room = this.maxPhotos - this.photoCount;
        if (files.length > room) {
            showErrorIos('Too many photos', `A product can have ${this.maxPhotos} photos.`);
        }
        for (const file of files.slice(0, Math.max(0, room))) {
            const shrunk = await shrink(file);
            this.newPhotos.push({ key: key('p'), file: shrunk, url: URL.createObjectURL(shrunk) });
        }
        this.syncFiles();
    },

    removeNewPhoto(index) {
        const [photo] = this.newPhotos.splice(index, 1);
        URL.revokeObjectURL(photo.url);
        this.syncFiles();
    },

    toggleRemove(id) {
        this.removePhotos = this.removePhotos.includes(id) ? this.removePhotos.filter((p) => p !== id) : [...this.removePhotos, id];
        if (this.removePhotos.includes(this.mainPhoto)) {
            this.mainPhoto = this.existingPhotos.find((p) => !this.removePhotos.includes(p.id))?.id ?? null;
        }
    },

    syncFiles() {
        const transfer = new DataTransfer();
        this.newPhotos.forEach((p) => transfer.items.add(p.file));
        this.$refs.photoFiles.files = transfer.files;
    },
});
