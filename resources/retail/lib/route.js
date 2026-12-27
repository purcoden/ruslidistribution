import { useEffect, useState } from 'react';

// Hash routes: #home, #shop?c=Sofas&q=oak, #product/12?v=34, #cart, #wishlist, #checkout,
// #account/orders, #account/points, #order/12, #login, #register, #forgot, #reset?token=…&email=…, #about, #contact.

export function parseHash(hash = window.location.hash) {
  const raw = hash.replace(/^#\/?/, '');
  const [path, query = ''] = raw.split('?');
  const parts = path.split('/').filter(Boolean).map(decodeURIComponent);
  return { page: parts[0] || 'home', param: parts[1] ?? null, query: Object.fromEntries(new URLSearchParams(query)) };
}

export function href(page, param = null, query = null) {
  const params = query ? new URLSearchParams(Object.entries(query).filter(([, v]) => v !== '' && v !== null && v !== undefined)).toString() : '';
  return `#${page}${param ? `/${encodeURIComponent(param)}` : ''}${params ? `?${params}` : ''}`;
}

export function go(page, param = null, query = null) {
  const next = href(page, param, query);
  if (window.location.hash === next) return;
  window.location.hash = next;
}

// Pages opened inside the shop this visit, so "back" never leaves the site.
let depth = 0;
window.addEventListener('hashchange', () => {
  depth += 1;
});

export function back(fallback = 'home') {
  if (depth > 0) {
    depth -= 2; // the history step back fires hashchange too
    window.history.back();
  } else {
    go(fallback);
  }
}

export function useRoute() {
  const [route, setRoute] = useState(parseHash);
  useEffect(() => {
    const onChange = () => {
      const next = parseHash();
      setRoute((prev) => {
        // Filters on the shop page change the query only; keep the scroll position for those.
        if (prev.page !== next.page || prev.param !== next.param) window.scrollTo({ top: 0, behavior: 'instant' });
        return next;
      });
    };
    window.addEventListener('hashchange', onChange);
    return () => window.removeEventListener('hashchange', onChange);
  }, []);
  return route;
}
