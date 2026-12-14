/**
 * Global iOS-style alerts (UIAlertController look) for the whole app.
 *
 *   showLoadingIos('Saving…')            dark HUD with an activity indicator
 *   hideLoadingIos()
 *   showSuccessIos('Saved', 'Details')   alert with an animated check, closes itself
 *   showErrorIos('Failed', 'Why', [...]) alert with a list of problems, waits for OK
 *   confirmIos({ title, message, confirmText, destructive }) -> Promise<boolean>
 *   IosAlert.run({ confirm, loadingText, task }) for JS-driven actions
 *
 * Every non-GET form goes through confirm -> loading -> result automatically (see intercept()).
 * Form options: data-no-dialog (plain submit), data-no-confirm, data-dialog="confirm" (confirm, then
 * a normal full-page submit), data-confirm-title / -message / -ok, data-danger, data-loading-text,
 * data-error-title, data-success-timer (ms) and data-quiet-success (no alert when it worked).
 */
const MIN_LOADING_MS = 450;
const SUCCESS_AUTO_CLOSE_MS = 1600;
const GET_LOADING_DELAY_MS = 250;
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

const HTTP_MESSAGES = {
    403: "You don't have permission to do this.",
    404: 'Not found, or it has already been deleted.',
    413: 'The file is too large.',
    419: 'This page has expired. Reload it and try again.',
    422: 'Some fields are missing or invalid.',
    429: 'Too many attempts. Please wait a moment and try again.',
};

function alertStore() {
    return {
        kind: null, // 'confirm' | 'loading' | 'alert'
        icon: null, // 'success' | 'error' | 'warning' | null
        title: '',
        message: '',
        lines: [],
        confirmText: 'OK',
        cancelText: 'Cancel',
        destructive: false,
        closing: false,
        _resolve: null,
        _timer: null,

        _open(kind, data) {
            clearTimeout(this._timer);
            Object.assign(this, { icon: null, title: '', message: '', lines: [], destructive: false, closing: false }, data, { kind });
            setTimeout(() => document.querySelector('[data-ios-primary]:not([hidden])')?.focus({ preventScroll: true }), 40);
        },

        _settle(value) {
            const resolve = this._resolve;
            this._resolve = null;
            resolve?.(value);
        },

        _close(value) {
            clearTimeout(this._timer);
            this.closing = true;
            setTimeout(() => {
                if (this.closing) Object.assign(this, { kind: null, closing: false });
            }, 180);
            this._settle(value);
        },

        confirm(opts = {}) {
            this._settle(false);
            return new Promise((resolve) => {
                this._resolve = resolve;
                this._open('confirm', { confirmText: 'Continue', cancelText: 'Cancel', ...opts });
            });
        },

        alert(opts = {}) {
            this._settle(false);
            return new Promise((resolve) => {
                this._resolve = resolve;
                this._open('alert', { confirmText: 'OK', ...opts });
                if (opts.timer) this._timer = setTimeout(() => this._close(true), opts.timer);
            });
        },

        loading(text = 'Loading…') {
            this._settle(false);
            this._open('loading', { title: text });
        },

        hideLoading() {
            if (this.kind === 'loading') this._close(true);
        },

        answer(value) {
            this._close(value);
        },

        onKey(event) {
            if (!this.kind || this.kind === 'loading') return;
            if (event.key === 'Escape') this._close(this.kind === 'alert');
            if (event.key === 'Tab') {
                const buttons = [...document.querySelectorAll('[data-ios-button]')].filter((b) => b.offsetParent !== null);
                event.preventDefault();
                if (buttons.length === 0) return;
                const index = buttons.indexOf(document.activeElement);
                buttons[(index + (event.shiftKey ? -1 : 1) + buttons.length) % buttons.length].focus();
            }
        },
    };
}

const store = () => window.Alpine.store('iosAlert');

export const showLoadingIos = (text) => store().loading(text);
export const hideLoadingIos = () => store().hideLoading();
export const confirmIos = (opts) => store().confirm(opts);
export const showSuccessIos = (title = 'Done', message = '', opts = {}) =>
    store().alert({ icon: 'success', title, message, timer: SUCCESS_AUTO_CLOSE_MS, ...opts });
export const showErrorIos = (title = 'Something went wrong', message = '', lines = [], opts = {}) =>
    store().alert({ icon: 'error', title, message, lines, ...opts });
export const showAlertIos = (opts) => store().alert(opts);

/**
 * Run one action: confirm (optional) -> loading -> success or error alert.
 *
 * @param {{confirm?: object|null, loadingText?: string, quietSuccess?: boolean,
 *          task: () => Promise<{ok: boolean, title?: string, message?: string, lines?: string[]}>}} options
 * @returns {Promise<object|null>} the task outcome, or null if cancelled
 */
export async function run({ confirm, loadingText, quietSuccess = false, errorTitle = null, successTimer = SUCCESS_AUTO_CLOSE_MS, task }) {
    if (confirm && !(await confirmIos(confirm))) return null;

    showLoadingIos(loadingText);
    const started = Date.now();
    let outcome;

    try {
        outcome = await task();
    } catch {
        outcome = { ok: false, title: 'No connection', message: "Can't reach the server. Check your connection and try again." };
    }

    await sleep(Math.max(0, MIN_LOADING_MS - (Date.now() - started)));

    if (outcome.ok) {
        if (quietSuccess && !outcome.message) hideLoadingIos();
        else await showSuccessIos(outcome.title || 'Done', outcome.message || 'The action was completed.', { timer: successTimer });
    } else {
        await showErrorIos(outcome.title || errorTitle || 'Something went wrong', outcome.message || "The action couldn't be completed.", outcome.lines || []);
    }

    return outcome;
}

function describe(form, submitter) {
    const data = (key) => submitter?.dataset[key] ?? form.dataset[key];
    const label = (submitter?.textContent || '').replace(/\s+/g, ' ').trim();
    const override = form.querySelector('input[name="_method"]')?.value?.toUpperCase();
    const destructive = data('danger') !== undefined || override === 'DELETE' || /^(Reject|Delete|Remove|Deactivate|Sign out|Reset|Revoke|Turn off)/i.test(label);
    const short = label && label.length <= 22;

    return {
        confirm: data('noConfirm') !== undefined ? null : {
            title: data('confirmTitle') || (short ? `${label}?` : 'Continue with this action?'),
            message: data('confirmMessage') || (destructive ? "This can't be undone." : ''),
            confirmText: data('confirmOk') || (label && label.length <= 16 ? label : destructive ? 'Delete' : 'Continue'),
            destructive,
        },
        loadingText: data('loadingText') || 'Please wait…',
        quietSuccess: data('quietSuccess') !== undefined,
        errorTitle: data('errorTitle') || null,
        successTimer: Number(data('successTimer')) || SUCCESS_AUTO_CLOSE_MS,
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
            title: body.title || null,
            message: body.ok ? body.message : (body.message || (body.errors?.length ? 'Please check the following:' : '')),
            lines: body.ok ? [] : body.errors || [],
            redirect: body.redirect,
        };
    }

    if (response.ok) return { ok: true, message: '', redirect: null };

    return { ok: false, message: HTTP_MESSAGES[response.status] || 'Something went wrong on the server. Please try again shortly.' };
}

function intercept(event) {
    const form = event.target;

    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.dataset.noDialog !== undefined || form.target) return;
    if (!document.querySelector('[data-ios-alert]')) return;

    // GET forms (search, filters): show the loading HUD if the next page takes a moment.
    if ((form.getAttribute('method') || 'get').toLowerCase() === 'get') {
        setTimeout(() => showLoadingIos(form.dataset.loadingText || 'Loading…'), GET_LOADING_DELAY_MS);
        return;
    }

    event.preventDefault();
    const submitter = event.submitter ?? null;
    const info = describe(form, submitter);

    // Sign out and similar: confirm, then a normal submit (the whole page changes).
    if (form.dataset.dialog === 'confirm') {
        (info.confirm ? confirmIos(info.confirm) : Promise.resolve(true)).then((yes) => {
            if (!yes) return;
            showLoadingIos(info.loadingText);
            HTMLFormElement.prototype.submit.call(form);
        });
        return;
    }

    if (form.dataset.busy) return;
    form.dataset.busy = '1';

    let outcome = null;
    run({
        confirm: info.confirm,
        loadingText: info.loadingText,
        quietSuccess: info.quietSuccess,
        errorTitle: info.errorTitle,
        successTimer: info.successTimer,
        task: async () => (outcome = await submitViaFetch(form, submitter)),
    }).then((result) => {
        delete form.dataset.busy;
        if (!result || !outcome?.redirect) return;
        showLoadingIos('Loading…');
        window.location.assign(outcome.redirect);
    });
}

/**
 * Flash messages from a normal (non-fetch) redirect are shown as alerts on page load.
 */
function showFlash() {
    const el = document.querySelector('[data-ios-flash]');
    if (!el) return;

    try {
        const flash = JSON.parse(el.textContent || '{}');
        if (flash.error) showErrorIos(flash.title || 'Please check the following', flash.error === true ? '' : flash.error, flash.lines || []);
        else if (flash.status) showSuccessIos(flash.title || 'Done', flash.status);
    } catch {
        // Malformed payload: nothing to show.
    }
}

export default function registerIosAlert(Alpine) {
    Alpine.store('iosAlert', alertStore());

    Object.assign(window, { showLoadingIos, hideLoadingIos, showSuccessIos, showErrorIos, showAlertIos, confirmIos });
    window.IosAlert = { loading: showLoadingIos, hide: hideLoadingIos, success: showSuccessIos, error: showErrorIos, alert: showAlertIos, confirm: confirmIos, run };

    document.addEventListener('submit', intercept);
    document.addEventListener('keydown', (event) => Alpine.store('iosAlert').onKey(event));
    // Coming back with the browser's back button must not leave a spinner on screen.
    window.addEventListener('pageshow', () => Alpine.store('iosAlert').hideLoading());
    document.addEventListener('alpine:initialized', showFlash);
}
