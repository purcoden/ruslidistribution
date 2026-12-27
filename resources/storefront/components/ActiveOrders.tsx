import React, { useState } from 'react';
import { OrderProgress, isFollowed } from '../../shared/OrderProgress';
import type { Order } from '../types/distributor';
import { formatCurrency } from '../utils/wholesale';

interface ActiveOrdersProps {
  orders: Order[];
  /** How many show before "Show all". */
  limit?: number;
  onInspectOrder: (order: Order) => void;
}

/** Orders under way or just arrived, each with where it is now. Nothing when there are none. */
export const ActiveOrders: React.FC<ActiveOrdersProps> = ({ orders, limit = 10, onInspectOrder }) => {
  const [all, setAll] = useState(false);
  const active = orders.filter((o) => isFollowed(o.progress));
  if (!active.length) return null;

  return (
    <section aria-label="Follow your orders" className="space-y-3">
      {(all ? active : active.slice(0, limit)).map((order) => (
        <article key={order.id} className="rounded-[20px] border border-line bg-white p-4 sm:p-5">
          <div className="mb-4 flex items-center justify-between gap-3 text-sm">
            <p className="min-w-0 truncate text-muted">
              <span className="font-mono text-[13px] font-semibold text-ink">{order.orderNumber}</span>
              <span className="tabular-nums"> · {formatCurrency(order.grandTotal)}</span>
            </p>
            <button type="button" onClick={() => onInspectOrder(order)} className="-my-2 min-h-11 shrink-0 font-semibold text-brand-700 hover:text-brand-900">
              View order
            </button>
          </div>
          <OrderProgress progress={order.progress!} />
        </article>
      ))}
      {!all && active.length > limit && (
        <button type="button" onClick={() => setAll(true)} className="min-h-11 text-sm font-semibold text-brand-700 hover:text-brand-900">
          Show all {active.length} orders
        </button>
      )}
    </section>
  );
};
