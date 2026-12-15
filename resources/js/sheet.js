/**
 * Bottom sheet (action sheets, mobile filters): locks page scroll while open,
 * moves focus into the panel and gives it back to the button that opened it.
 */
export default () => ({
    open: false,
    opener: null,

    show(event) {
        this.opener = event?.currentTarget ?? document.activeElement;
        this.open = true;
        document.documentElement.classList.add('overflow-hidden');
        this.$nextTick(() => this.$refs.panel?.querySelector('a[href], button:not([disabled]), input:not([type="hidden"]), select')?.focus());
    },

    hide() {
        if (!this.open) return;
        this.open = false;
        document.documentElement.classList.remove('overflow-hidden');
        this.opener?.focus?.();
    },
});
