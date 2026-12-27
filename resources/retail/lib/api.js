// Talks to the Laravel store API (/ana-furniture/api or /ana-shop/api, from data-api) with the session cookie and CSRF token.

const root = document.getElementById('root');
const base = root?.dataset.api ?? '/ana-furniture/api';
let csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export const assets = {
  logo: root?.dataset.logo ?? '/images/brand/ana-furniture.png',
  /** The company has a logo of its own instead of the shop's standard logo. */
  ownLogo: root?.dataset.ownLogo === '1',
  group: root?.dataset.group ?? '/',
};

export class ApiError extends Error {
  constructor(message, status, errors = {}) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

export function setCsrfToken(token) {
  csrf = token;
  document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
}

export async function api(path, { method, body, signal } = {}) {
  // A form with files goes as it is; the browser sets its content type.
  const form = body instanceof FormData;
  const verb = method ?? (body === undefined ? 'GET' : 'POST');
  let response;
  try {
    response = await fetch(base + path, {
      method: verb,
      credentials: 'same-origin',
      signal,
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(verb !== 'GET' ? { ...(form ? {} : { 'Content-Type': 'application/json' }), 'X-CSRF-TOKEN': csrf } : {}),
      },
      body: body === undefined || form ? body : JSON.stringify(body),
    });
  } catch (error) {
    if (error.name === 'AbortError') throw error;
    throw new ApiError('Can’t reach the shop right now. Check your connection and try again.', 0);
  }

  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const errors = {};
    for (const [key, value] of Object.entries(data.errors ?? {})) {
      errors[key] = Array.isArray(value) ? value[0] : String(value);
    }
    const message =
      response.status === 419
        ? 'Your session expired. Refresh the page and try again.'
        : response.status === 429
          ? 'Too many attempts. Please wait a minute and try again.'
          : Object.values(errors)[0] ?? data.message ?? 'Something went wrong. Please try again.';
    throw new ApiError(message, response.status, errors);
  }
  return data;
}

export const storage = {
  get(key, fallback) {
    try {
      const raw = localStorage.getItem(key);
      return raw === null ? fallback : JSON.parse(raw);
    } catch {
      return fallback;
    }
  },
  set(key, value) {
    try {
      localStorage.setItem(key, JSON.stringify(value));
    } catch {
      // Storage full or blocked: the basket just won't survive a reload.
    }
  },
};
