import React from 'react';
import { Order } from '../types/distributor';
import { formatCurrency } from '../utils/wholesale';

/** The receipt's items under the person they go to. */
export const ReceiptDestinations: React.FC<{ order: Order }> = ({ order }) => (
  <div className="border-t border-b border-dashed border-[#D8E0D6] divide-y divide-dashed divide-[#D8E0D6]">
    {(order.destinations ?? []).map((to) => (
      <div key={to.id} className="py-3 space-y-2">
        <div className="text-xs text-[#5D7064]">
          <div className="flex items-baseline justify-between gap-3">
            <p className="text-sm font-semibold text-[#102A1C]">{to.recipient}</p>
            {to.status && <span className="font-semibold text-[#3D7B1B] shrink-0">{to.status}</span>}
          </div>
          <p>{to.line}</p>
          {(to.phone || to.email) && <p className="break-words">{[to.phone, to.email].filter(Boolean).join(' · ')}</p>}
        </div>
        {order.items.filter((i) => i.destinationId === to.id).map((item) => (
          <div key={`${item.productId}-${item.unit}`} className="flex items-start justify-between gap-4 text-sm">
            <p className="min-w-0 text-[#102A1C]">{item.name} <span className="text-xs text-[#5D7064] tabular-nums">{item.quantity} {item.unitName ?? item.unit}</span></p>
            <p className="font-semibold text-[#102A1C] tabular-nums whitespace-nowrap">{formatCurrency(item.lineTotal)}</p>
          </div>
        ))}
      </div>
    ))}
  </div>
);
