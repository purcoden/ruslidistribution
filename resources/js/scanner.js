/**
 * Camera barcode scanner. Uses the browser's BarcodeDetector where it exists (Chrome on Android) and
 * falls back to ZXing, loaded only when needed (iPhone Safari). Emits `scanned` with the code.
 * USB/Bluetooth scanners need nothing: they type into the focused field like a keyboard.
 */
const FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf', 'qr_code'];

export default () => ({
    open: false,
    error: null,
    stream: null,
    controls: null,
    timer: null,

    async start() {
        this.open = true;
        this.error = null;
        await this.$nextTick();

        if (!navigator.mediaDevices?.getUserMedia) {
            this.error = 'The camera needs a secure (https) connection and a browser that allows camera access.';
            return;
        }

        try {
            if (await this.nativeSupported()) await this.startNative();
            else await this.startZxing();
        } catch (e) {
            this.error = e?.name === 'NotAllowedError'
                ? 'Camera access was blocked. Allow the camera for this site in your browser settings.'
                : "Couldn't start the camera. Type the code or use a barcode scanner instead.";
        }
    },

    async nativeSupported() {
        if (!('BarcodeDetector' in window)) return false;
        const formats = await window.BarcodeDetector.getSupportedFormats();
        return formats.includes('ean_13');
    },

    async startNative() {
        const video = this.$refs.video;
        this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        video.srcObject = this.stream;
        await video.play();
        const formats = (await window.BarcodeDetector.getSupportedFormats()).filter((f) => FORMATS.includes(f));
        const detector = new window.BarcodeDetector({ formats });

        const tick = async () => {
            if (!this.open) return;
            try {
                const [code] = await detector.detect(video);
                if (code?.rawValue) return this.found(code.rawValue);
            } catch {
                // Frame not ready yet.
            }
            this.timer = setTimeout(tick, 120);
        };
        tick();
    },

    async startZxing() {
        const { BrowserMultiFormatReader } = await import('@zxing/browser');
        const reader = new BrowserMultiFormatReader();
        this.controls = await reader.decodeFromConstraints(
            { video: { facingMode: { ideal: 'environment' } }, audio: false },
            this.$refs.video,
            (result) => result && this.found(result.getText()),
        );
    },

    found(code) {
        this.stop();
        navigator.vibrate?.(40);
        this.$root.dispatchEvent(new CustomEvent('scanned', { detail: String(code).trim(), bubbles: true }));
    },

    stop() {
        clearTimeout(this.timer);
        this.controls?.stop();
        this.stream?.getTracks().forEach((t) => t.stop());
        Object.assign(this, { controls: null, stream: null, open: false });
    },

    destroy() {
        this.stop();
    },
});
