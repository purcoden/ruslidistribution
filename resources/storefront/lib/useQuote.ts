import { useEffect, useMemo, useState } from 'react';
import { api, ApiError } from './api';
import { CartItem, CartTotals, Quote, QuoteLine } from '../types/distributor';

// Several views price the same basket at once (cart page, bottom sheet, checkout): share one request per payload.
const cache = new Map<string, Promise<Quote>>();

function fetchQuote(path: string, body: Record<string, unknown>): Promise<Quote> {
  const key = path + JSON.stringify(body);
  let pending = cache.get(key);
  if (!pending) {
    pending = api<Quote>(path, { body });
    cache.set(key, pending);
    pending.catch(() => cache.delete(key));
    // Prices and stock change: keep a result for a short while only.
    setTimeout(() => cache.delete(key), 30_000);
  }
  return pending;
}

export function clearQuotes() {
  cache.clear();
}

/**
 * Server-priced totals for a basket. The browser never works out prices itself.
 * Pass enabled=false (e.g. signed out) to skip the request.
 */
export function useQuote(path: '/quote' | '/staff/quote', items: CartItem[], extra: Record<string, unknown> = {}, enabled = true) {
  const body = useMemo(
    () => ({ items: items.map(({ productId, unit, quantity, destination }) => ({ productId, unit, quantity, destination })), ...extra }),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [JSON.stringify(items), JSON.stringify(extra)]
  );
  const [state, setState] = useState<{ quote: Quote | null; error: string | null; loading: boolean }>({ quote: null, error: null, loading: false });

  useEffect(() => {
    if (!enabled || items.length === 0) {
      setState({ quote: null, error: null, loading: false });
      return;
    }
    let live = true;
    setState((s) => ({ ...s, loading: true }));
    const timer = setTimeout(() => {
      fetchQuote(path, body).then(
        (quote) => live && setState({ quote, error: null, loading: false }),
        (error: ApiError) => live && setState({ quote: null, error: error.message, loading: false })
      );
    }, 180);
    return () => {
      live = false;
      clearTimeout(timer);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [path, body, enabled]);

  return state;
}

export const EMPTY_TOTALS: CartTotals = {
  itemCount: 0,
  subtotal: 0,
  baseSubtotal: 0,
  tierSavings: 0,
  discountAmount: 0,
  promoDiscountAmount: 0,
  dealsAmount: 0,
  pointsAmount: 0,
  taxableBase: 0,
  ppnAmount: 0,
  shippingFee: 0,
  shippingGst: 0,
  grandTotal: 0,
};

/** Names of the promotions in a quote, for the total's label. */
export const dealNames = (quote: Quote | null) => [...new Set((quote?.lines ?? []).map((l) => l.deal).filter(Boolean))].join(', ');

/** What a promotion still needs, shown under the last of the items that can complete it. */
export function dealHint(quote: Quote | null, item: CartItem) {
  const line = quotedLine(quote, item);
  return line ? quote?.dealHints?.find((h) => h.productIds.at(-1) === item.productId) : undefined;
}

/** The quoted line for a basket item, if the quote has it. */
export function quotedLine(quote: Quote | null, item: CartItem): QuoteLine | undefined {
  return quote?.lines.find((l) => l.productId === item.productId && l.unit === item.unit);
}
