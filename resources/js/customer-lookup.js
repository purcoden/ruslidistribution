/**
 * Warns while a customer is typed in when the email, phone or ABN already belongs to a customer of the
 * group, and offers to open them or add them to this company instead of creating a duplicate.
 */
export default (url, except = null) => ({
    matches: [],
    timer: null,

    check() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.run(), 350);
    },

    async run() {
        const form = this.$root.closest('form') ?? this.$root;
        const params = new URLSearchParams();
        ['email', 'phone', 'abn'].forEach((name) => {
            const value = form.querySelector(`[name="${name}"]`)?.value.trim();
            if (value) params.set(name, value);
        });
        if (except) params.set('except', except);
        if ([...params.keys()].every((k) => k === 'except')) {
            this.matches = [];
            return;
        }

        try {
            const response = await fetch(`${url}?${params}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (response.ok) this.matches = (await response.json()).matches ?? [];
        } catch {
            // The server still refuses a duplicate email when the form is saved.
        }
    },
});
