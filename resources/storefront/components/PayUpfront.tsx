import React, { useState } from 'react';
import { Check, Copy } from 'lucide-react';
import { Order } from '../types/distributor';
import { formatCurrency } from '../utils/wholesale';
import { PayOptions } from '../../shared/PayOptions';

/** What to transfer for an order paid up front, with each detail ready to copy into a banking app. */
export const PayUpfront: React.FC<{ order: Order }> = ({ order }) => {
  const [copied, setCopied] = useState<string | null>(null);
  if (!order.payment) return null;

  const { amount, first, details, options } = order.payment;
  const copy = async (label: string, value: string) => {
    try {
      await navigator.clipboard.writeText(value);
      setCopied(label);
      setTimeout(() => setCopied(null), 2000);
    } catch {
      // The value stays on screen to copy by hand.
    }
  };

  return (
    <section aria-labelledby="pay-upfront-title" className="rounded-2xl bg-[#F4F8EE] p-4">
      <h3 id="pay-upfront-title" className="flex items-baseline justify-between gap-3 font-semibold text-[#102A1C]">
        <span>To pay now</span>
        <span className="text-lg font-bold tabular-nums">{formatCurrency(amount)}</span>
      </h3>
      <p className="mt-1 text-[13px] text-[#4F6356]">
        {first ? 'We send your order once this payment arrives.' : 'Please transfer it today.'}
        {details.length === 0 && !options?.length && ' We’ll contact you with our bank details.'}
      </p>
      {details.length > 0 && (
        <dl className="mt-3 divide-y divide-[#DCE8CB] border-t border-[#DCE8CB]">
          {[...details, { label: 'Reference', value: order.orderNumber }].map(({ label, value }) => (
            <div key={label} className="flex min-h-11 items-center justify-between gap-1 text-sm">
              <div className="min-w-0 flex-1 py-1.5 sm:flex sm:items-center sm:justify-between sm:gap-3">
                <dt className="text-xs text-[#4F6356] sm:text-sm">{label}</dt>
                <dd className="break-words font-semibold text-[#102A1C] tabular-nums">{value}</dd>
              </div>
              <button type="button" onClick={() => copy(label, value)} aria-label={`Copy ${label}`} className="-mr-2 grid size-11 shrink-0 place-items-center rounded-lg text-[#3D7B1B] hover:bg-white print:hidden">
                {copied === label ? <Check className="size-4" aria-hidden="true" /> : <Copy className="size-4" aria-hidden="true" />}
              </button>
            </div>
          ))}
        </dl>
      )}
      <PayOptions order={order} className="mt-4" />
      <p className="sr-only" role="status">{copied ? `${copied} copied` : ''}</p>
    </section>
  );
};
