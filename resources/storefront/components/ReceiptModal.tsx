import { ShopLogo } from '../../shared/ShopLogo';
import React, { useState } from 'react';
import { Check, Copy, FileText, Printer, X } from 'lucide-react';
import { Order, ShopInfo } from '../types/distributor';
import { formatCurrency } from '../utils/wholesale';
import { PayUpfront } from './PayUpfront';
import { ReceiptDestinations } from './ReceiptDestinations';

interface ReceiptModalProps {
  order: Order | null;
  shop: ShopInfo | null;
  onClose: () => void;
}

export const ReceiptModal: React.FC<ReceiptModalProps> = ({
  order,
  shop,
  onClose,
}) => {
  const [copied, setCopied] = useState(false);

  if (!order) return null;

  const formattedDate = new Date(order.createdAt).toLocaleString('en-AU', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });

  const handleCopySummary = async () => {
    const lines = [
      `${(shop?.name ?? 'ANA Foods').toUpperCase()} ORDER ${order.orderNumber}`,
      ...order.invoices.map((i) => `Invoice: ${i.number}`),
      `Date: ${formattedDate}`,
      `Store: ${order.storeName}`,
      `Payment: ${order.paymentMethod} (${order.status})`,
      `---`,
      ...order.items.map(
        (item) =>
          `${item.name} (${item.quantity} ${item.unitName ?? item.unit}) = ${formatCurrency(
            item.lineTotal
          )}`
      ),
      `---`,
      `Grand Total: ${formatCurrency(order.grandTotal)}`,
      ...(order.payment ? [`To pay now: ${formatCurrency(order.payment.amount)}`, ...order.payment.details.map((d) => `${d.label}: ${d.value}`), `Reference: ${order.orderNumber}`] : []),
    ];
    try {
      await navigator.clipboard.writeText(lines.join('\n'));
      setCopied(true);
      setTimeout(() => setCopied(false), 2000);
    } catch {
      // Clipboard fallback ignored if blocked
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#102A1C]/50 backdrop-blur-[2px]"
      role="dialog"
      aria-modal="true"
      aria-labelledby="receipt-modal-title"
    >
      <div className="bg-white border border-[#EAE6DC] rounded-3xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden shadow-xl">
        <div className="flex items-center justify-between px-6 py-4 border-b border-[#EAE6DC]">
          <div>
            <h2
              id="receipt-modal-title"
              className="font-display text-lg font-bold text-[#102A1C]"
            >
              {order.source === 'pos' ? 'Counter Sale' : 'Order Summary'}
            </h2>
            <p className="text-xs text-[#5D7064] font-mono tabular-nums">
              {order.orderNumber} · {formattedDate}
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close receipt"
            className="w-10 h-10 inline-flex items-center justify-center rounded-xl text-[#5D7064] hover:bg-[#FAF8F3] hover:text-[#102A1C]"
          >
            <X className="w-5 h-5" aria-hidden="true" />
          </button>
        </div>

        <div
          id="printable-receipt"
          className="p-6 overflow-y-auto space-y-5 bg-white"
        >
          {/* Brand Header */}
          <div className="flex items-center justify-between pb-4 border-b border-dashed border-[#D8E0D6]">
            <div className="flex items-center gap-3">
              <ShopLogo shop="food" size="h-14" />
              <div>
                <p className="text-xs font-semibold text-[#0B3E1D]">Authentic Taste From Nature</p>
                <p className="text-xs text-[#5D7064]">
                  {[shop?.legalName, shop?.abn ? `ABN ${shop.abn}` : null].filter(Boolean).join(' · ')}
                </p>
              </div>
            </div>
            <div className="text-right">
              <p className="text-xs font-medium text-[#5D7064]">Status</p>
              <p className="text-xs font-semibold text-[#3D7B1B]">
                {order.status}
              </p>
            </div>
          </div>

          {order.payment && <PayUpfront order={order} />}

          {/* Store Info */}
          <div className="grid grid-cols-2 gap-4 text-xs">
            <div>
              <p className="text-[#5D7064] mb-0.5">Customer / Store</p>
              <p className="font-semibold text-[#102A1C] text-sm">
                {order.storeName}
              </p>
              {order.customerReference && (
                <p className="text-[#5D7064] mt-0.5">Ref: {order.customerReference}</p>
              )}
              {order.customerPhone && (
                <p className="text-[#5D7064] tabular-nums mt-0.5">
                  {order.customerPhone}
                </p>
              )}
            </div>
            <div className="text-right">
              <p className="text-[#5D7064] mb-0.5">Delivery & Payment</p>
              <p className="font-semibold text-[#102A1C]">
                {order.deliveryMethod}
              </p>
              <p className="text-[#5D7064] mt-0.5">{order.paymentMethod}</p>
              <p className="text-[#5D7064] mt-0.5 line-clamp-2">
                {(order.destinations?.length ?? 0) > 1 ? `${order.destinations!.length} addresses` : order.deliveryAddress}
              </p>
            </div>
          </div>

          {/* Items Table */}
          {(order.destinations?.length ?? 0) > 1 ? <ReceiptDestinations order={order} /> : (
          <div className="border-t border-b border-dashed border-[#D8E0D6] py-3 space-y-2.5">
            {order.items.map((item, idx) => (
              <div
                key={`${item.productId}-${item.unit}-${idx}`}
                className="flex items-start justify-between gap-4 text-sm"
              >
                <div className="min-w-0">
                  <p className="font-medium text-[#102A1C]">{item.name}</p>
                  <p className="text-xs text-[#5D7064] tabular-nums">
                    {item.quantity} {item.unitName ?? item.unit} × {formatCurrency(item.unitPrice)}
                  </p>
                </div>
                <p className="font-semibold text-[#102A1C] tabular-nums whitespace-nowrap">
                  {formatCurrency(item.lineTotal)}
                </p>
              </div>
            ))}
          </div>
          )}

          {/* Totals */}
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

          <p className="text-[11px] text-[#73847A]">
            {order.invoices.length
              ? 'The tax invoice is the official record of this order.'
              : 'Not a tax invoice. We issue the tax invoice when the order is dispatched.'}
          </p>

          {order.notes && (
            <div className="p-3 rounded-xl bg-[#FAF8F3] text-xs text-[#5D7064]">
              <span className="font-semibold text-[#102A1C]">Notes: </span>
              {order.notes}
            </div>
          )}
        </div>

        <div className="px-6 py-4 border-t border-[#EAE6DC] bg-[#FAF8F3] flex flex-wrap items-center justify-end gap-3">
          {order.invoices.map((invoice) => (
            <a
              key={invoice.number}
              href={invoice.url}
              target="_blank"
              rel="noopener"
              className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-[#D8E0D6] bg-white text-sm font-semibold text-[#102A1C] hover:bg-[#F2F5F0] min-h-[44px]"
            >
              <FileText className="w-4 h-4" aria-hidden="true" />
              <span>Invoice {invoice.number}</span>
            </a>
          ))}
          {order.receiptUrl && (
            <a
              href={order.receiptUrl}
              target="_blank"
              rel="noopener"
              className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-[#D8E0D6] bg-white text-sm font-semibold text-[#102A1C] hover:bg-[#F2F5F0] min-h-[44px]"
            >
              <Printer className="w-4 h-4" aria-hidden="true" />
              <span>80mm receipt</span>
            </a>
          )}
          <button
            type="button"
            onClick={handleCopySummary}
            className="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl border border-[#D8E0D6] bg-white text-[#102A1C] hover:bg-[#EAF3DD] transition-colors min-h-[42px]"
          >
            {copied ? (
              <Check className="w-4 h-4 text-[#3D7B1B]" aria-hidden="true" />
            ) : (
              <Copy className="w-4 h-4" aria-hidden="true" />
            )}
            <span>{copied ? 'Copied' : 'Copy Summary'}</span>
          </button>
          <button
            type="button"
            onClick={() => window.print()}
            className="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl bg-[#3D7B1B] text-white hover:bg-[#2E6113] transition-colors min-h-[42px]"
          >
            <Printer className="w-4 h-4" aria-hidden="true" />
            <span>Print</span>
          </button>
        </div>
      </div>
    </div>
  );
};
