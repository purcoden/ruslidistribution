/**
 * Input nominal berformat Indonesia: 9.000.000 (titik ribuan), 1.250,5 (koma desimal).
 * Pakai x-money (bilangan bulat) atau x-money.decimal. Saat form dikirim, nilai dikembalikan ke angka polos
 * (9000000 / 1250.5) agar server menerima format yang sama seperti sebelumnya. Aman dipakai bersama x-model.
 */
const digits = (s) => s.replace(/\D/g, '');

/** Nilai dari server/model ("9500000", "42000.00", "16000.0000") ke teks tampilan. */
function normalize(raw, decimal) {
    let s = String(raw ?? '').trim();
    if (s === '') return '';

    // Titik tunggal bukan ribuan (bukan tepat 3 digit di belakangnya, atau bagian bulat "0") = desimal dari server.
    const m = s.match(/^(\d+)\.(\d+)$/);
    if (m && (m[2].length !== 3 || m[1] === '0')) {
        s = decimal ? `${m[1]},${m[2].replace(/0+$/, '')}` : m[1];
        s = s.replace(/,$/, '');
    }

    return display(s, decimal);
}

/** Rapikan teks yang sedang diketik: hanya angka, satu koma (mode desimal), titik ribuan. */
function display(text, decimal) {
    const comma = decimal ? text.indexOf(',') : -1;
    const int = digits(comma >= 0 ? text.slice(0, comma) : text).replace(/^0+(?=\d)/, '');
    const grouped = int.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return comma >= 0 ? `${grouped},${digits(text.slice(comma + 1))}` : grouped;
}

const toRaw = (text) => text.replace(/\./g, '').replace(',', '.');

export default (Alpine) => {
    Alpine.directive('money', (el, { modifiers }, { cleanup }) => {
        if (el.type === 'number') el.type = 'text';
        const decimal = modifiers.includes('decimal');
        const proto = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
        const write = (v) => proto.set.call(el, v);

        // Alpine (x-model) dan kode lain menulis el.value langsung: tampilkan selalu berformat.
        Object.defineProperty(el, 'value', {
            configurable: true,
            get: () => proto.get.call(el),
            set: (v) => write(normalize(v, decimal)),
        });
        write(normalize(proto.get.call(el), decimal));

        const onInput = () => {
            const before = proto.get.call(el);
            const caret = el.selectionStart ?? before.length;
            const significant = before.slice(0, caret).replace(/[^\d,]/g, '').length;
            const next = display(before, decimal);
            if (next === before) return;

            write(next);
            let seen = 0;
            let pos = 0;
            while (pos < next.length && seen < significant) {
                if (/[\d,]/.test(next[pos])) seen++;
                pos++;
            }
            el.setSelectionRange?.(pos, pos);
        };

        // Sebelum Alpine membaca nilai di event input yang sama, supaya model ikut berformat konsisten.
        el.addEventListener('input', onInput, { capture: true });

        const form = el.form;
        const onSubmit = () => {
            const shown = proto.get.call(el);
            write(toRaw(shown));
            setTimeout(() => write(shown), 0);
        };
        form?.addEventListener('submit', onSubmit, { capture: true });

        cleanup(() => {
            el.removeEventListener('input', onInput, { capture: true });
            form?.removeEventListener('submit', onSubmit, { capture: true });
        });
    });
};
