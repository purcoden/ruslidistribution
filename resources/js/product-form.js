import { confirmIos, showErrorIos } from './ios-alert';
import { shrinkImage } from './shrink-image';

const MAX_SIDE = 1600;
const MAX_VARIANTS = 100;
const MEASURES = ['content_quantity', 'content_unit', 'weight_kg', 'length_cm', 'width_cm', 'height_cm'];
let seq = 0;
const key = (prefix) => `${prefix}n${Date.now().toString(36)}${++seq}`;

const blankVariant = (from = {}) => ({
    key: key('v'),
    id: null,
    sku: '',
    options: {},
    photo: '',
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
    // The variant whose photo is being chosen.
    picking: null,
    newSupplier: false,
    hadSupplier: Boolean(initial.supplierId),
    // Variants whose option value was taken out, so putting it back brings back the same SKU.
    retired: [],

    init() {
        this.attributes = (this.attributes ?? []).map((a) => ({ ...a, key: key('a'), was: a.name, known: [...a.values], text: a.values.join(', ') }));
        if (this.variants.length <= 3) this.variants.forEach((v) => (this.open[v.key] = true));
        this.$watch('type', (type) => type === 'service' && (this.trackExpiry = false));
    },

    /** New stock items need a supplier; older products may still have none. */
    get supplierNeeded() {
        return this.type === 'stock' && (!this.editing || this.hadSupplier);
    },

    toggleSupplier() {
        this.newSupplier = !this.newSupplier;
        this.$nextTick(() => this.$refs[this.newSupplier ? 'supplierName' : 'supplier'].focus());
    },

    get baseUnit() {
        return this.units[0];
    },

    get photoCount() {
        return this.existingPhotos.length - this.removePhotos.length + this.newPhotos.length;
    },

    /** Photos that stay on the product. "ref" is what a variant remembers: the id, or the key of a photo not saved yet. */
    get keptPhotos() {
        return [
            ...this.existingPhotos.filter((p) => !this.removePhotos.includes(p.id)).map((p) => ({ ref: String(p.id), url: p.url })),
            ...this.newPhotos.map((p) => ({ ref: p.key, url: p.url })),
        ];
    },

    photoOf(variant) {
        return variant.photo ? this.keptPhotos.find((p) => p.ref === variant.photo) : undefined;
    },

    /** What the server gets: a saved photo's id, "new:0" for the first upload, or nothing. */
    photoField(variant) {
        if (!this.photoOf(variant)) return '';
        const upload = this.newPhotos.findIndex((p) => p.key === variant.photo);
        return upload === -1 ? variant.photo : `new:${upload}`;
    },

    choosePhoto(variant, ref) {
        variant.photo = variant.photo === ref ? '' : ref;
    },

    /** Options that other variants have in common with this one, such as the same colour in another size. */
    sharedOptions(variant) {
        const names = Object.keys(variant.options);
        return names.length < 2 ? [] : names.filter((name) => this.variants.some((v) => v.key !== variant.key && v.options[name] === variant.options[name]));
    },

    copyPhoto(variant, name) {
        this.variants.filter((v) => v.options[name] === variant.options[name]).forEach((v) => (v.photo = variant.photo));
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
                this.$refs.variable.checked = true;
                return;
            }
        }

        this.hasVariants = false;
        this.attributes = [];
        this.retired = [];
        this.variants = [{ ...this.variants[0], options: {} }];
        this.open[this.variants[0].key] = true;
    },

    addAttribute() {
        if (this.attributes.length >= 3) return;
        this.attributes.push({ key: key('a'), name: '', was: '', values: [], known: [], text: '' });
    },

    removeAttribute(index) {
        this.attributes.splice(index, 1);
        this.syncVariants();
    },

    parseValues(attribute) {
        const seen = new Set();
        attribute.values = attribute.text
            .split(',')
            .map((v) => v.trim())
            .filter((v) => v && !seen.has(v.toLowerCase()) && seen.add(v.toLowerCase()));
    },

    /** The variants keep their SKU, price and stock when an option gets another name. */
    renameAttribute(attribute) {
        const name = attribute.name.trim();
        const { was } = attribute;
        if (was && name && was !== name) {
            const rename = (v) => ({ ...v, options: Object.fromEntries(Object.entries(v.options).map(([k, value]) => [k === was ? name : k, value])) });
            this.variants = this.variants.map(rename);
            this.retired = this.retired.map(rename);
        }
        if (name) attribute.was = name;
        this.syncVariants();
    },

    /** Options that have a name and values; a repeated name counts once. */
    get usableAttributes() {
        const names = new Set();
        return this.attributes.filter((a) => {
            const name = a.name.trim().toLowerCase();
            return name && a.values.length && !names.has(name) && names.add(name);
        });
    },

    get combinations() {
        return this.usableAttributes.reduce((total, a) => total * a.values.length, 1);
    },

    /** Combinations that were removed, or that an import never had. */
    get missingVariants() {
        return this.waitingForOptions || this.combinations > MAX_VARIANTS ? 0 : Math.max(0, this.combinations - this.variants.length);
    },

    get waitingForOptions() {
        return this.hasVariants && this.usableAttributes.length === 0;
    },

    /**
     * Brings the variants in line with the options: one per combination, keeping those that already match.
     * Combinations removed by hand stay away unless "everything" is asked for.
     */
    syncVariants(everything = false) {
        this.attributes.forEach((a) => this.parseValues(a));
        const attrs = this.usableAttributes;
        if (attrs.length === 0) return;
        if (this.combinations > MAX_VARIANTS) {
            showErrorIos('Too many variants', `That makes ${this.combinations} combinations. The limit is ${MAX_VARIANTS} per product.`);
            return;
        }

        const combos = attrs.reduce(
            (list, a) => list.flatMap((combo) => a.values.map((value) => ({ ...combo, [a.name.trim()]: value }))),
            [{}],
        );
        const size = (options) => Object.keys(options).length;
        const within = (a, b) => Object.entries(a).every(([k, v]) => b[k] === v);
        const pool = [...this.variants, ...this.retired];
        const used = new Set();
        const take = (test) => {
            const found = pool.find((v) => !used.has(v.key) && test(v.options));
            if (found) used.add(found.key);
            return found;
        };

        const exact = combos.map((options) => take((o) => size(o) === size(options) && within(o, options)));
        const template = this.variants[0] ?? {};
        const next = combos
            .map((options, i) => {
                // After adding or removing a whole option, a variant goes on as the first combination it fits.
                const match = exact[i] ?? take((o) => size(o) !== size(options) && (within(o, options) || within(options, o)));
                if (match) return { ...match, options };
                const removedByHand = !everything && attrs.every((a) => a.known.includes(options[a.name.trim()]));
                return removedByHand ? null : { ...blankVariant(template), options };
            })
            .filter(Boolean);

        const dropped = this.variants.filter((v) => v.id && !next.some((n) => n.key === v.key));
        this.retired = pool.filter((v) => size(v.options) && !next.some((n) => n.key === v.key));
        this.variants = next;
        this.attributes.forEach((a) => (a.known = [...a.values]));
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

    canCopyMeasures(variant) {
        return this.hasVariants && MEASURES.some((f) => variant[f] !== '') && this.variants.some((v) => MEASURES.some((f) => v[f] !== variant[f]));
    },

    copyMeasuresToAll(variant) {
        this.variants.forEach((v) => MEASURES.forEach((f) => (v[f] = variant[f])));
    },

    async addPhotos(event, variant = null) {
        const files = [...event.target.files];
        event.target.value = '';
        const room = this.maxPhotos - this.photoCount;
        if (files.length > room) {
            showErrorIos('Too many photos', `A product can have ${this.maxPhotos} photos.`);
        }
        for (const file of files.slice(0, Math.max(0, room))) {
            const shrunk = await shrinkImage(file, MAX_SIDE);
            this.newPhotos.push({ key: key('p'), file: shrunk, url: URL.createObjectURL(shrunk) });
            if (variant) variant.photo = this.newPhotos.at(-1).key;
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
