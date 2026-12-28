import { AppView } from '../types/distributor';

const VIEWS: AppView[] = ['home', 'categories', 'about', 'contact', 'articles', 'product-detail', 'pos', 'cart', 'checkout', 'orders', 'partners', 'wishlist', 'account'];

export interface Route {
  view: AppView;
  productId: string | null;
  orderId: string | null;
  articleSlug: string | null;
  reset: { token: string; email: string } | null;
  /** Section of My Account, e.g. "wishlist" in "#account/wishlist". */
  tab: string | null;
}

/** "#product/12", "#order/7", "#article/fried-rice", "#cart", "#account/wishlist", "#reset?token=…&email=…" */
export function readRoute(): Route {
  const hash = window.location.hash.replace(/^#\/?/, '');
  const [path, query = ''] = hash.split('?');
  const [head, arg] = path.split('/');
  const none = { productId: null, orderId: null, articleSlug: null, reset: null, tab: null };

  if (head === 'product' && arg) return { ...none, view: 'product-detail', productId: decodeURIComponent(arg) };
  if (head === 'order' && arg) return { ...none, view: 'order-detail', orderId: decodeURIComponent(arg) };
  if (head === 'article' && arg) return { ...none, view: 'article', articleSlug: decodeURIComponent(arg) };
  if (head === 'reset') {
    const params = new URLSearchParams(query);
    const token = params.get('token');
    const email = params.get('email');
    return { ...none, view: 'account', reset: token && email ? { token, email } : null };
  }
  const view = VIEWS.includes(head as AppView) && head !== 'product-detail' ? (head as AppView) : 'home';
  return { ...none, view, tab: view === 'account' && arg ? arg : null };
}

/** The id is the product's, the order's or the article's, on their own pages. */
export function writeRoute(view: AppView, id: string | null, tab: string | null = null, replace = false) {
  const hash =
    view === 'product-detail' && id
      ? `#product/${encodeURIComponent(id)}`
      : view === 'order-detail' && id
        ? `#order/${encodeURIComponent(id)}`
      : view === 'article' && id
        ? `#article/${encodeURIComponent(id)}`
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
