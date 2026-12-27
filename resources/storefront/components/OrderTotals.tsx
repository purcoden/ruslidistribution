import React from 'react';
import { Order } from '../types/distributor';
import { formatCurrency } from '../utils/wholesale';

/** From the goods to the grand total, on the receipt and the order's page. */
export const OrderTotals: React.FC<{ order: Order }> = ({ order }) => (
  <div className="space-y-1.5 text-sm">
    <div className="flex justify-between text-[#5D7064]">
      <span>Subtotal</span>
      <span className="tabular-nums">
        {formatCurrency(order.subtotal)}
      </span>
    </div>
    {order.tierSavings > 0 && (
      <div className="flex justify-between text-[#3D7B1B]">
        <span>Your price savings</span>
        <span className="tabular-nums">
          -{formatCurrency(order.tierSavings)}
        </span>
      </div>
    )}
    {(order.dealsAmount ?? 0) > 0 && (
      <div className="flex justify-between gap-4 text-[#3D7B1B]">
        <span>Promotions<span className="block text-xs">{[...new Set(order.items.map((i) => i.deal).filter(Boolean))].join(', ')}</span></span>
        <span className="tabular-nums shrink-0">-{formatCurrency(order.dealsAmount ?? 0)}</span>
      </div>
    )}
    {order.discountAmount > 0 && (
      <div className="flex justify-between text-[#3D7B1B]">
        <span>
          {order.promoCode
            ? `Promo Discount (${order.promoCode})`
            : `Discount (${order.discountPercent}%)`}
        </span>
        <span className="tabular-nums">
          -{formatCurrency(order.discountAmount)}
        </span>
      </div>
    )}
    {(order.pointsAmount ?? 0) > 0 && (
      <div className="flex justify-between text-[#3D7B1B]">
        <span>Points ({order.pointsUsed})</span>
        <span className="tabular-nums">-{formatCurrency(order.pointsAmount ?? 0)}</span>
      </div>
    )}
    {order.ppnAmount - (order.shippingGst ?? 0) > 0.004 && (
      <div className="flex justify-between text-[#5D7064]">
        <span>GST on items</span>
        <span className="tabular-nums">
          {formatCurrency(order.ppnAmount - (order.shippingGst ?? 0))}
        </span>
      </div>
    )}
    {order.shippingFee > 0 && (
      <div className="flex justify-between text-[#5D7064]">
        <span>Delivery{(order.shippingGst ?? 0) > 0 ? ' (incl. GST)' : ''}</span>
        <span className="tabular-nums">
          {formatCurrency(order.shippingFee)}
        </span>
      </div>
    )}
    <div className="flex justify-between items-baseline pt-2.5 border-t border-[#EAE6DC] text-base font-bold text-[#0B3E1D]">
      <span>Grand Total</span>
      <span className="text-lg tabular-nums">
        {formatCurrency(order.grandTotal)}
      </span>
    </div>
    {typeof order.cashPaid === 'number' && order.cashPaid > 0 && (
      <>
        <div className="flex justify-between text-xs text-[#5D7064] pt-1">
          <span>Cash Tendered</span>
          <span className="tabular-nums">
            {formatCurrency(order.cashPaid)}
          </span>
        </div>
        <div className="flex justify-between text-xs font-semibold text-[#102A1C]">
          <span>Change Due</span>
          <span className="tabular-nums">
            {formatCurrency(order.changeAmount ?? 0)}
          </span>
        </div>
      </>
    )}
  </div>
);
