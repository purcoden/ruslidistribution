/**
 * Tombol "Pasang aplikasi": memakai beforeinstallprompt (Chrome/Edge/Android) dan memberi petunjuk di iOS Safari.
 * Disembunyikan bila aplikasi sudah berjalan sebagai aplikasi terpasang.
 */
export default () => ({
    deferred: null,
    ios: false,
    installed: false,

    init() {
        this.installed = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        this.ios = /iphone|ipad|ipod/i.test(navigator.userAgent) && !this.installed;

        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            this.deferred = e;
        });
        window.addEventListener('appinstalled', () => {
            this.installed = true;
            this.deferred = null;
        });
    },

    get canInstall() {
        return !this.installed && this.deferred !== null;
    },

    async install() {
        if (!this.deferred) return;
        this.deferred.prompt();
        await this.deferred.userChoice;
        this.deferred = null;
    },
});
