/**
 * iOS-style action dialog: confirm -> loading -> success/failure.
 * Every non-GET form in the app goes through this flow; JS-driven actions use window.CrmDialog.run().
 */
const MIN_LOADING_MS = 450;
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

const HTTP_MESSAGES = {
    403: "You don't have permission to do this.",
    404: 'Not found, or it has already been deleted.',
    413: 'The file is too large.',
    419: 'This page has expired. Reload it and try again.',
    422: 'Some fields are missing or invalid.',
    429: 'Too many requests. Please wait a moment and try again.',
};

export function dialogStore() {
    return {
        kind: null, // 'confirm' | 'loading' | 'result'
        title: '',
        message: '',
        lines: [],
        ok: true,
        confirmText: 'Continue',
        cancelText: 'Cancel',
        destructive: false,
        _resolve: null,

        _open(kind, data) {
            Object.assign(this, { lines: [], message: '', destructive: false, ok: true }, data, { kind });
            this._focusSoon();
        },

        _focusSoon() {
            setTimeout(() => document.querySelector('[data-dialog-primary]')?.focus({ preventScroll: true }), 30);
        },

        confirm(opts) {
            return new Promise((resolve) => {
                this._resolve = resolve;
                this._open('confirm', { confirmText: 'Continue', cancelText: 'Cancel', ...opts });
            });
        },

        answer(value) {
            const resolve = this._resolve;
            this._resolve = null;
            if (!value) this.kind = null;
            resolve?.(value);
        },

        loading(text = 'Memproses…') {
            this._open('loading', { title: text });
        },

        result(opts) {
            return new Promise((resolve) => {
                this._resolve = resolve;
                this._open('result', opts);
            });
        },

        dismiss() {
            this.kind = null;
            const resolve = this._resolve;
            this._resolve = null;
            resolve?.(true);
        },

        onKey(event) {
            if (!this.kind) return;
            if (event.key === 'Escape' && this.kind === 'confirm') this.answer(false);
            if (event.key === 'Escape' && this.kind === 'result') this.dismiss();
            if (event.key === 'Tab') {
                const buttons = [...document.querySelectorAll('[data-dialog-button]')].filter((b) => b.offsetParent !== null);
                if (buttons.length === 0) return event.preventDefault();
                const index = buttons.indexOf(document.activeElement);
                const next = event.shiftKey ? index - 1 : index + 1;
                event.preventDefault();
                buttons[(next + buttons.length) % buttons.length].focus();
            }
        },
    };
}

/**
 * Run one action: confirm (if any) -> loading -> result.
 *
 * @param {{confirm?: object, loadingText?: string, task: () => Promise<{ok: boolean, title?: string, message?: string, lines?: string[]}>}} options
 * @returns {Promise<{ok: boolean}|null>} null if cancelled
 */
export async function run({ confirm, loadingText, task }) {
    const store = window.Alpine.store('dialog');

    if (confirm && !(await store.confirm(confirm))) return null;

    store.loading(loadingText);
    const started = Date.now();
    let outcome;

    try {
        outcome = await task();
    } catch {
        outcome = { ok: false, message: "Can't reach the server. Check your connection and try again." };
    }

    await sleep(Math.max(0, MIN_LOADING_MS - (Date.now() - started)));
    await store.result({
        ok: outcome.ok,
        title: outcome.title || (outcome.ok ? 'Done' : 'Something went wrong'),
        message: outcome.message || (outcome.ok ? 'The action was completed.' : "The action couldn't be completed."),
        lines: outcome.lines || [],
    });

    return outcome;
}

function describe(form, submitter) {
    const data = (key) => submitter?.dataset[key] ?? form.dataset[key];
    const label = (submitter?.textContent || '').replace(/\s+/g, ' ').trim();
    const override = form.querySelector('input[name="_method"]')?.value?.toUpperCase();
    const destructive = data('danger') !== undefined || override === 'DELETE' || /^(Reject|Cancel|Delete|Remove|Deactivate|Sign out|Reset)/i.test(label);
    const short = label && label.length <= 22;

    return {
        title: data('confirmTitle') || (short ? `${label}?` : 'Continue with this action?'),
        message: data('confirmMessage') || (destructive ? "This can't be undone." : 'This will run straight away.'),
        confirmText: data('confirmOk') || (label && label.length <= 16 ? label : destructive ? 'Delete' : 'Continue'),
        destructive,
        loadingText: data('loadingText') || 'Memproses…',
    };
}

async function submitViaFetch(form, submitter) {
    const response = await fetch(submitter?.hasAttribute('formaction') ? submitter.formAction : form.action, {
        method: 'POST',
        body: new FormData(form, submitter),
        headers: { 'X-Action-Dialog': '1', 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html,application/json' },
        credentials: 'same-origin',
    });

    if (response.headers.get('content-type')?.includes('application/json')) {
        const body = await response.json();
        return {
            ok: Boolean(body.ok),
            message: body.ok ? body.message : (body.errors?.length ? 'Please check the following:' : body.message),
            lines: body.ok ? [] : body.errors || [],
            redirect: body.redirect,
        };
    }

    if (response.ok) return { ok: true, message: '', redirect: null };

    return { ok: false, message: HTTP_MESSAGES[response.status] || 'Something went wrong on the server. Please try again shortly.' };
}

function intercept(event) {
    const form = event.target;

    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.dataset.noDialog !== undefined) return;
    if ((form.getAttribute('method') || 'get').toLowerCase() === 'get' || form.target) return;
    if (!document.querySelector('[data-crm-dialog]')) return;

    event.preventDefault();
    const submitter = event.submitter ?? null;
    const info = describe(form, submitter);
    const confirm = { title: info.title, message: info.message, confirmText: info.confirmText, destructive: info.destructive };

    // Sign out etc.: confirm only, then submit normally (full page change).
    if (form.dataset.dialog === 'confirm') {
        window.Alpine.store('dialog').confirm(confirm).then((yes) => {
            if (!yes) return;
            window.Alpine.store('dialog').loading(info.loadingText);
            HTMLFormElement.prototype.submit.call(form);
        });
        return;
    }

    if (form.dataset.busy) return;
    form.dataset.busy = '1';

    let outcome = null;
    run({
        confirm,
        loadingText: info.loadingText,
        task: async () => (outcome = await submitViaFetch(form, submitter)),
    }).then((result) => {
        delete form.dataset.busy;
        if (!result || !outcome?.redirect) return;
        window.location.assign(outcome.redirect);
    });
}

export default function registerDialog(Alpine) {
    Alpine.store('dialog', dialogStore());
    window.CrmDialog = { run };
    document.addEventListener('submit', intercept);
    document.addEventListener('keydown', (event) => Alpine.store('dialog').onKey(event));
}
