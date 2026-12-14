/**
 * Antrean offline: permintaan POST yang gagal karena tidak ada koneksi disimpan di IndexedDB (termasuk foto),
 * lalu dikirim berurutan saat online lagi. Server idempoten lewat uuid, jadi kirim ulang aman.
 *
 * Hasil 2xx dan 422 menghapus entri (422 dicatat sebagai gagal permanen supaya pengguna tahu);
 * jaringan putus, 5xx, 401, dan 419 membuat entri tetap menunggu.
 */
const DB_NAME = 'erp-offline';
const STORE = 'queue';
const FAILED_KEY = 'erp-offline-failed';

function open() {
    return new Promise((resolve, reject) => {
        const req = indexedDB.open(DB_NAME, 1);
        req.onupgradeneeded = () => req.result.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true });
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}

async function tx(mode, fn) {
    const db = await open();

    return new Promise((resolve, reject) => {
        const t = db.transaction(STORE, mode);
        const result = fn(t.objectStore(STORE));
        t.oncomplete = () => resolve(result?.result ?? result);
        t.onerror = () => reject(t.error);
    });
}

export const all = () => tx('readonly', (s) => s.getAll()).catch(() => []);
const remove = (id) => tx('readwrite', (s) => s.delete(id));
export const enqueue = (entry) => tx('readwrite', (s) => s.add({ ...entry, createdAt: Date.now() }));

export function failed() {
    try {
        return JSON.parse(localStorage.getItem(FAILED_KEY) || '[]');
    } catch {
        return [];
    }
}

export function clearFailed() {
    try {
        localStorage.removeItem(FAILED_KEY);
    } catch {
        // abaikan
    }
}

function recordFailure(entry, message) {
    try {
        localStorage.setItem(FAILED_KEY, JSON.stringify([...failed(), { label: entry.label, message, at: Date.now() }].slice(-20)));
    } catch {
        // abaikan
    }
}

function body(entry) {
    const data = new FormData();
    for (const [k, v] of Object.entries(entry.fields || {})) if (v !== null && v !== undefined) data.append(k, v);
    for (const f of entry.files || []) data.append(f.field, f.blob, f.filename);

    return data;
}

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content;

async function refreshToken() {
    try {
        const res = await fetch('/csrf-token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (res.ok) {
            const { token } = await res.json();
            document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
        }
    } catch {
        // abaikan
    }
}

let flushing = false;

/** @returns {Promise<{sent: number, left: number, failed: number}>} */
export async function flush() {
    if (flushing || !navigator.onLine) return { sent: 0, left: (await all()).length, failed: failed().length };
    flushing = true;
    let sent = 0;

    try {
        await refreshToken();

        for (const entry of await all()) {
            let res;

            try {
                res = await fetch(entry.url, { method: 'POST', body: body(entry), credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() ?? '' } });
            } catch {
                break; // jaringan putus lagi
            }

            if (res.ok) {
                await remove(entry.id);
                sent++;
            } else if (res.status === 422) {
                const json = await res.json().catch(() => ({}));
                await remove(entry.id);
                recordFailure(entry, json.message || 'Ditolak server.');
            } else {
                break; // 401/419/5xx: coba lagi nanti
            }
        }
    } finally {
        flushing = false;
    }

    const left = (await all()).length;
    window.dispatchEvent(new CustomEvent('erp-offline-changed', { detail: { sent, left } }));

    return { sent, left, failed: failed().length };
}

export default function registerOffline(Alpine) {
    Alpine.store('offline', { pending: 0, failed: 0, syncing: false, online: navigator.onLine });

    const refresh = async () => {
        const store = Alpine.store('offline');
        store.pending = (await all()).length;
        store.failed = failed().length;
        store.online = navigator.onLine;
    };

    const sync = async () => {
        const store = Alpine.store('offline');
        store.syncing = true;
        await flush();
        await refresh();
        store.syncing = false;
    };

    window.ErpOffline = { enqueue: async (e) => { await enqueue(e); await refresh(); }, flush: sync, all, refresh, clearFailed: () => { clearFailed(); refresh(); } };
    window.addEventListener('online', sync);
    window.addEventListener('offline', refresh);
    window.addEventListener('erp-offline-changed', refresh);
    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && sync());
    setInterval(() => navigator.onLine && Alpine.store('offline').pending > 0 && sync(), 30000);
    refresh().then(() => Alpine.store('offline').pending > 0 && sync());
}
