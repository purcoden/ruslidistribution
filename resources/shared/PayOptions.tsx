import { ExternalLink } from 'lucide-react';

export interface PayOption {
  id: string;
  label: string;
  url: string;
  /** Wise: opens beside the shop, and staff confirm the payment by hand. */
  external: boolean;
}

interface Payable {
  orderNumber: string;
  payment?: { options?: PayOption[] } | null;
}

/** What happens after "Place order", for the ways to pay that leave the shop. */
export const PAY_HINTS: Record<string, string> = {
  square: 'Visa, Mastercard, Apple Pay or Google Pay. You pay on Square’s secure page after placing your order.',
  paypal: 'You go to PayPal after placing your order.',
  wise: 'We show our Wise link after you place your order.',
};

/** Goes to the payment page straight after checkout. False when the chosen way to pay has none. */
export function goAndPay(order: Payable, method: string): boolean {
  const option = order.payment?.options?.find((o) => o.id === method && !o.external);
  if (!option) return false;
  window.location.assign(option.url);
  return true;
}

/** Buttons to pay what is still open on an order. */
export function PayOptions({ order, className = '' }: { order: Payable; className?: string }) {
  const options = order.payment?.options ?? [];
  if (!options.length) return null;
  const wise = options.some((o) => o.external);
  return (
    <div className={`grid gap-2 print:hidden ${className}`}>
      {options.map((o, i) => (
        <a
          key={o.id}
          href={o.url}
          {...(o.external ? { target: '_blank', rel: 'noopener' } : {})}
          className={`flex min-h-12 items-center justify-center gap-2 rounded-full px-5 text-[15px] font-semibold transition ${i === 0 ? 'bg-brand-700 text-white hover:bg-brand-800' : 'bg-white text-ink ring-1 ring-line hover:ring-brand-300'}`}
        >
          {o.label}
          {o.external ? <ExternalLink className="size-4" aria-label="opens in a new tab" /> : null}
        </a>
      ))}
      {wise ? (
        <p className="text-[13px] text-muted">
          With Wise, write <strong className="text-ink">{order.orderNumber}</strong> as the reference. We confirm it when the money arrives.
        </p>
      ) : null}
    </div>
  );
}
