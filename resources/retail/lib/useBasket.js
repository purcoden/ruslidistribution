import { useEffect, useMemo, useState } from 'react';
import { api } from './api';

/**
 * Promotions on the cart, worked out by the server: { lines, hints, amount, earns }. Null while loading or when there is nothing to work out.
 * Pass active=false in a shop without promotions or points for purchases.
 */
export function useBasket(cart, active) {
  const items = useMemo(() => cart.map((line) => ({ productId: Number(line.variantId), unit: 'pack', quantity: line.quantity })), [cart]);
  const key = JSON.stringify(items);
  const [basket, setBasket] = useState(null);

  useEffect(() => {
    if (!active || !items.length) {
      setBasket(null);
      return undefined;
    }
    const controller = new AbortController();
    const timer = setTimeout(() => {
      api('/basket', { body: { items }, signal: controller.signal })
        .then((data) => setBasket({ key, lines: data.lines, hints: data.dealHints, amount: data.totals.dealsAmount, earns: data.earns }))
        // The checkout prices the order again: without an answer the cart simply shows no deals.
        .catch((error) => error.name !== 'AbortError' && setBasket(null));
    }, 200);
    return () => {
      clearTimeout(timer);
      controller.abort();
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key, active]);

  return basket?.key === key ? basket : null;
}
