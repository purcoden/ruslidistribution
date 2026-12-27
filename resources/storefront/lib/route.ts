import { AppView } from '../types/distributor';

const VIEWS: AppView[] = ['home', 'categories', 'about', 'contact', 'product-detail', 'pos', 'cart', 'checkout', 'orders', 'partners', 'wishlist', 'account'];

export interface Route {
  view: AppView;
  productId: string | null;
  reset: { token: string; email: string } | null;
  /** Section of My Account, e.g. "wishlist" in "#account/wishlist". */
  tab: string | null;
}

/** "#product/12", "#cart", "#account/wishlist", "#reset?token=…&email=…" */
export function readRoute(): Route {
  const hash = window.location.hash.replace(/^#\/?/, '');
  const [path, query = ''] = hash.split('?');
  const [head, arg] = path.split('/');

  if (head === 'product' && arg) return { view: 'product-detail', productId: decodeURIComponent(arg), reset: null, tab: null };
  if (head === 'reset') {
    const params = new URLSearchParams(query);
    const token = params.get('token');
    const email = params.get('email');
    return { view: 'account', productId: null, reset: token && email ? { token, email } : null, tab: null };
  }
  const view = VIEWS.includes(head as AppView) && head !== 'product-detail' ? (head as AppView) : 'home';
  return { view, productId: null, reset: null, tab: view === 'account' && arg ? arg : null };
}

export function writeRoute(view: AppView, productId: string | null, tab: string | null = null, replace = false) {
  const hash =
    view === 'product-detail' && productId
      ? `#product/${encodeURIComponent(productId)}`
      : view === 'home'
        ? ''
        : view === 'account' && tab
          ? `#account/${tab}`
          : `#${view}`;
  const current = window.location.hash;
  // A reset link stays in the address bar until it has been used.
  if (current.startsWith('#reset') && view === 'account') return;
  if (current === hash || (hash === '' && current === '')) return;
  const url = hash || window.location.pathname + window.location.search;
  if (replace) history.replaceState(null, '', url);
  else history.pushState(null, '', url);
}
