import { useCallback, useEffect, useState } from 'react';
import { useOrderUpdates } from '../../shared/OrderProgress';
import { api } from './api';

const TONE = {
  'Awaiting Approval': 'bg-amber-50 text-amber-800',
  Processing: 'bg-brand-50 text-brand-800',
  Dispatched: 'bg-sky-50 text-sky-800',
  Completed: 'bg-[#EEF3E8] text-leaf',
  Cancelled: 'bg-ink/5 text-muted',
  Rejected: 'bg-red-50 text-red-700',
};

export function OrderStatus({ order, className = 'inline-block' }) {
  return <span className={`${className} w-fit shrink-0 rounded-full px-2.5 py-0.5 text-[12px] font-semibold ${TONE[order.status] ?? 'bg-cream'}`}>{order.progress?.label ?? order.status}</span>;
}

/** The shopper's orders, kept up to date. With an id, only that order is watched. */
export function useOrders(id = null) {
  const [orders, setOrders] = useState(null);
  const [error, setError] = useState(null);
  const load = useCallback(() => api('/orders').then((data) => setOrders(data.orders)), []);
  useEffect(() => {
    load().catch((e) => setError(e.message));
  }, [load]);
  useOrderUpdates(id && orders ? orders.filter((o) => o.id === id) : orders, load);
  return { orders, error };
}
