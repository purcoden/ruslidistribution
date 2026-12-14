import { showErrorIos } from './ios-alert';

/**
 * "Load more" for card lists on small screens. Fetches the next page and appends its cards, which are
 * rendered by the same <x-mobile-card> markup as the first page. The next page's URL is read from data-next.
 */
export default () => ({
    next: null,
    loading: false,

    init() {
        this.next = this.$el.dataset.next || null;
    },

    async more() {
        if (!this.next || this.loading) return;
        this.loading = true;

        try {
            const response = await fetch(this.next, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
            if (!response.ok) throw new Error(String(response.status));

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const list = page.getElementById(this.$refs.list.id);
            this.$refs.list.append(...(list ? [...list.children] : []));
            this.next = list?.closest('[data-next]')?.dataset.next || null;
        } catch {
            showErrorIos("Couldn't load more", 'Check your connection and try again.');
        } finally {
            this.loading = false;
        }
    },
});
