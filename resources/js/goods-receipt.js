import { showErrorIos } from './ios-alert';

/**
 * Receiving against an order: type quantities or scan barcodes to count them in. "Receive all" fills
 * every line with what's still to come.
 */
export default (config) => ({
    lines: config.lines,
    query: '',

    get count() {
        return this.lines.filter((l) => Number(l.quantity) > 0).length;
    },

    fillAll() {
        this.lines.forEach((l) => (l.quantity = l.remaining));
    },

    clearAll() {
        this.lines.forEach((l) => (l.quantity = ''));
    },

    scan(code) {
        code = String(code).trim();
        if (!code) return;
        const line = this.lines.find((l) => l.barcodes[code] !== undefined) ?? this.lines.find((l) => l.sku.toLowerCase() === code.toLowerCase());
        this.query = '';
        if (!line) {
            showErrorIos('Not on this order', `“${code}” doesn't match any item still to receive.`);
            return;
        }
        const step = line.barcodes[code] ?? 1;
        const next = Math.round((Number(line.quantity || 0) + step) * 1000) / 1000;
        if (next > line.remaining) {
            showErrorIos('More than ordered', `Only ${line.remaining} ${line.unit} of ${line.sku} left to receive.`);
            return;
        }
        line.quantity = next;
        navigator.vibrate?.(20);
        this.$nextTick(() => document.getElementById(`line-${line.id}`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
    },
});
