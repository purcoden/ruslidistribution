/**
 * Bell in the header: unread badge plus a dropdown of the latest notifications.
 * Polls while the tab is visible and the user is active, so an idle session can still expire.
 */
const POLL_MS = 60_000;
const IDLE_MS = 15 * 60_000;

let lastInteraction = Date.now();
['pointerdown', 'keydown'].forEach((type) => window.addEventListener(type, () => { lastInteraction = Date.now(); }, { passive: true }));

export default function notificationBell() {
    return {
        open: false,
        loading: false,
        loaded: false,
        unread: 0,
        items: [],
        timer: null,
        feedUrl: '',
        readAllUrl: '',

        init() {
            // $el is the root only here; inside event handlers it is the clicked element.
            this.feedUrl = this.$el.dataset.feed;
            this.readAllUrl = this.$el.dataset.readAll;
            this.unread = Number(this.$el.dataset.unread || 0);
            this.timer = setInterval(() => this.poll(), POLL_MS);
        },

        destroy() {
            clearInterval(this.timer);
        },

        get badge() {
            return this.unread > 9 ? '9+' : String(this.unread);
        },

        visible() {
            return this.$root.offsetParent !== null;
        },

        poll() {
            if (document.visibilityState !== 'visible' || !this.visible() || Date.now() - lastInteraction > IDLE_MS) return;
            this.refresh();
        },

        async toggle() {
            this.open = !this.open;
            if (this.open) await this.refresh();
        },

        async refresh() {
            this.loading = !this.loaded;
            try {
                const response = await fetch(this.feedUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok || !response.headers.get('content-type')?.includes('json')) return;
                const data = await response.json();
                this.unread = data.unread;
                this.items = data.items;
                this.loaded = true;
            } catch {
                // Offline or signed out: keep what is shown.
            } finally {
                this.loading = false;
            }
        },

        async markAllRead() {
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            const response = await fetch(this.readAllUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token ?? '' },
                credentials: 'same-origin',
            }).catch(() => null);

            if (response?.ok) {
                this.unread = 0;
                this.items = this.items.map((item) => ({ ...item, read: true }));
            }
        },
    };
}
