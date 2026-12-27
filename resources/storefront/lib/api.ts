// Talks to the Laravel store API (/ana-food/api) with the session cookie and CSRF token.

const root = document.getElementById('root');
const base = root?.dataset.api ?? '/ana-food/api';

let csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export const urls = {
  staffLogin: root?.dataset.staffLogin ?? '/ana-food/staff',
  panel: root?.dataset.panel ?? '/admin-panel',
};

export class ApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
    readonly errors: Record<string, string> = {}
  ) {
    super(message);
  }
}

export function setCsrfToken(token: string) {
  csrf = token;
  document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.setAttribute('content', token);
}

export async function api<T>(path: string, options: { method?: string; body?: unknown; signal?: AbortSignal } = {}): Promise<T> {
  // A form with files goes as it is; the browser sets its content type.
  const form = options.body instanceof FormData;
  const method = options.method ?? (options.body === undefined ? 'GET' : 'POST');
  let response: Response;
  try {
    response = await fetch(base + path, {
      method,
      credentials: 'same-origin',
      signal: options.signal,
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(method !== 'GET' ? { ...(form ? {} : { 'Content-Type': 'application/json' }), 'X-CSRF-TOKEN': csrf } : {}),
      },
      body: options.body === undefined ? undefined : form ? (options.body as FormData) : JSON.stringify(options.body),
    });
  } catch (error) {
    if ((error as Error).name === 'AbortError') throw error;
    throw new ApiError('Can’t reach the shop right now. Check your connection and try again.', 0);
  }

  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const errors: Record<string, string> = {};
    for (const [key, value] of Object.entries((data.errors ?? {}) as Record<string, string[]>)) {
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

  return data as T;
}
