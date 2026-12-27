import React, { useEffect, useMemo, useState } from 'react';
import {
  ArrowRight,
  Building2,
  MapPin,
  Truck,
} from 'lucide-react';
import { AuthUser, CartItem, Product, ShopInfo } from '../types/distributor';
import { formatCurrency, unitLabel } from '../utils/wholesale';
import { EMPTY_TOTALS, useQuote, dealNames } from '../lib/useQuote';
import { OrderExtras, type Extras } from '../../shared/OrderExtras';
import { DeliverTo, type ShipItem } from '../../shared/ShipTo';
import { useShipTo } from '../../shared/useShipTo';
import { EarnPoints } from '../../shared/Deals';
import { UsePoints } from '../../shared/Points';
import { PAY_HINTS } from '../../shared/PayOptions';
import { ApiError } from '../lib/api';
import { PageHeader } from './PageHeader';

export interface CheckoutPayload {
  deliveryMethod: string;
  paymentMethod: string;
  items: { productId: number; unit: string; quantity: number; destination: number }[];
  destinations: Record<string, unknown>[] | null;
  phone: string;
  deliveryDate: string;
  reference: string;
  notes: string;
  promoCode: string | null;
  points: number;
}

interface CheckoutViewProps {
  items: CartItem[];
  products: Product[];
  promoCode: string;
  currentUser: AuthUser;
  shop: ShopInfo | null;
  onBackToCart: () => void;
  onPlaceOrder: (payload: CheckoutPayload) => Promise<void>;
}

const PAYMENT_HINTS: Record<string, string> = {
  account: 'We invoice you when the goods leave, due on your agreed term.',
  pay_now: 'Transfer the total as soon as you order. We show the account details next.',
  prepaid: 'We hold your order and send it once your payment arrives.',
  bank_transfer: 'EFT to our business account; details on the invoice',
  payid: 'Instant transfer with PayID; details on the invoice',
  cod: 'Pay when the stock arrives',
  ...PAY_HINTS,
};

export const CheckoutView: React.FC<CheckoutViewProps> = ({
  items,
  products,
  promoCode,
  currentUser,
  shop,
  onBackToCart,
  onPlaceOrder,
}) => {
  const payments = currentUser.paymentMethods ?? [];
  const lines = useMemo<(ShipItem & CartItem & { product?: Product })[]>(
    () =>
      items.map((item) => {
        const product = products.find((p) => p.id === item.productId);
        return {
          ...item,
          key: `${item.productId}-${item.unit}`,
          product,
          name: product?.name ?? 'Item',
          detail: unitLabel(product, item.unit),
          image: product?.image ? <img src={product.image} alt="" className="w-full h-full object-cover" /> : null,
        };
      }),
    [items, products]
  );
  const ship = useShipTo({ name: currentUser.storeName, phone: currentUser.phone, email: currentUser.email, addresses: currentUser.addresses, recentAddresses: currentUser.recentAddresses }, lines);
  const [extras, setExtras] = useState<Extras>({ phone: currentUser.phone ?? '', date: '', notes: '', reference: '' });
  const [deliveryMethod, setDeliveryMethod] = useState('delivery');
  const [paymentMethod, setPaymentMethod] = useState(payments[0]?.id ?? 'bank_transfer');
  const [points, setPoints] = useState(0);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    if (!payments.some((p) => p.id === paymentMethod) && payments[0]) setPaymentMethod(payments[0].id);
  }, [payments, paymentMethod]);

  const delivering = deliveryMethod === 'delivery';
  // One entry per product and address, in the order the quote prices them.
  const shipped = (delivering ? ship.assigned : lines.map((l) => ({ line: l.key, quantity: l.quantity, destination: 0 }))).map((p) => ({
    ...lines.find((l) => l.key === p.line)!,
    quantity: p.quantity,
    destination: p.destination,
  }));
  const quoted: CartItem[] = shipped.map(({ productId, unit, quantity, destination }) => ({ productId, unit, quantity, destination }));
  const { quote, error: quoteError, loading } = useQuote('/quote', quoted, {
    promoCode: promoCode || null,
    deliveryMethod,
    paymentMethod,
    places: delivering ? ship.whereabouts : [],
    points,
  });
  const totals = quote?.totals ?? EMPTY_TOTALS;
  // Why delivery is free, or what would make it so.
  const deliveryNote = !delivering || !quote ? null : totals.shippingFee > 0 ? shop?.freeDelivery : ship.several ? null : quote.deliveries?.[0]?.reason;
  const itemCount = items.reduce((sum, i) => sum + i.quantity, 0);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (submitting) return;
    const errs: Record<string, string> = {};
    const main = delivering ? ship.placeOf(ship.deliveries[0].place) : null;
    const phone = extras.phone.trim() || main?.phone.trim() || '';
    if (delivering && !main) errs.address = 'missing';
    else if (phone.replace(/[^\d+]/g, '').length < 8) errs.phone = 'Add a phone number we can reach you on.';
    if (Object.keys(errs).length) {
      setErrors(errs);
      document.getElementById(errs.address ? 'co-delivery' : 'co-extras')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    setSubmitting(true);
    setErrors({});
    try {
      await onPlaceOrder({
        deliveryMethod,
        paymentMethod,
        items: quoted.map(({ productId, unit, quantity, destination }) => ({ productId: Number(productId), unit, quantity, destination: destination ?? 0 })),
        destinations: delivering ? ship.destinations() : null,
        phone,
        deliveryDate: extras.date,
        reference: extras.reference.trim(),
        notes: extras.notes.trim(),
        promoCode: quote?.promo?.valid ? quote.promo.code : null,
        points: quote?.points?.used ?? 0,
      });
    } catch (error) {
      if (error instanceof ApiError) ship.applyServerErrors(error.errors);
      setErrors({ form: (error as Error).message });
    } finally {
      setSubmitting(false);
    }
  };

  const blocked = items.length === 0 || !quote || loading || Boolean(quote.refuse) || submitting || payments.length === 0;

  return (
    <>
    <PageHeader page="checkout" compact width="max-w-5xl px-4 sm:px-6" title="Checkout" subtitle="Check your details and place your order." onBack={onBackToCart} backLabel="Back to cart" />
    <div className="max-w-5xl mx-auto px-4 sm:px-6 pt-5 pb-24 md:py-8 space-y-6">
      <form onSubmit={handleSubmit} noValidate className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <div className="lg:col-span-7 min-w-0 space-y-4">
          <section id="co-delivery" className="scroll-mt-24 bg-white rounded-[22px] p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]" aria-labelledby="co-delivery-title">
            <h2 id="co-delivery-title" className="font-display text-lg font-bold text-ink mb-4">Delivery</h2>
            <div className="mb-4 grid grid-cols-2 gap-1 rounded-full bg-cream p-1" role="radiogroup" aria-label="Delivery method">
              {([['delivery', 'Deliver', Truck], ['pickup', 'Pick up', Building2]] as const).map(([id, label, Icon]) => (
                <button
                  key={id}
                  type="button"
                  role="radio"
                  aria-checked={deliveryMethod === id}
                  onClick={() => setDeliveryMethod(id)}
                  className={`flex min-h-12 items-center justify-center gap-2 rounded-full px-2 text-sm font-semibold transition ${deliveryMethod === id ? 'bg-white text-ink shadow-sm ring-1 ring-line' : 'text-muted hover:text-ink'}`}
                >
                  <Icon className="w-[18px] h-[18px] shrink-0" aria-hidden="true" /> {label}
                </button>
              ))}
            </div>
            {delivering ? (
              <DeliverTo
                ship={ship}
                items={lines}
                money={formatCurrency}
                fees={loading ? undefined : ship.deliveries.map((_, i) => quote?.deliveries?.find((d) => d.destination === i)?.fee)}
                freeRule={shop?.freeDelivery}
                missing={Boolean(errors.address)}
              />
            ) : (
              <p className="flex items-start gap-3 text-sm text-muted">
                <MapPin className="mt-0.5 w-5 h-5 shrink-0 text-brand-700" aria-hidden="true" />
                <span>
                  <strong className="block text-[15px] text-ink">Free pick-up from our warehouse</strong> {shop?.address ? `${shop.address}. ` : ''}We’ll tell you when it’s ready.
                </span>
              </p>
            )}
          </section>

          <section className="bg-white rounded-[22px] p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]" aria-labelledby="co-payment-title">
            <h2 id="co-payment-title" className="font-display text-lg font-bold text-ink mb-4">Payment</h2>
            <div className="divide-y divide-line rounded-2xl ring-1 ring-line" role="radiogroup" aria-label="Payment method">
              {payments.map((opt) => {
                const on = paymentMethod === opt.id;
                return (
                  <button key={opt.id} type="button" role="radio" aria-checked={on} onClick={() => setPaymentMethod(opt.id)} className="flex min-h-14 w-full items-center gap-3 px-4 py-2.5 text-left">
                    <span className={`w-5 h-5 rounded-full ring-2 flex items-center justify-center shrink-0 ${on ? 'ring-brand-700' : 'ring-line'}`}>
                      {on && <span className="w-2.5 h-2.5 rounded-full bg-brand-700" />}
                    </span>
                    <span>
                      <span className="block text-[15px] font-semibold text-ink">{opt.label}</span>
                      {PAYMENT_HINTS[opt.id] && <span className="block text-[13px] text-muted">{PAYMENT_HINTS[opt.id]}</span>}
                    </span>
                  </button>
                );
              })}
            </div>
            {paymentMethod === 'cod' && delivering && ship.several && (
              <p className="mt-3 text-[13px] text-muted">Whoever is at each address pays the driver for the items delivered there.</p>
            )}
          </section>

          <section id="co-extras" className="bg-white rounded-[22px] p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]" aria-label="Date, PO number or note">
            <OrderExtras
              values={extras}
              errors={errors}
              pickup={!delivering}
              withReference
              onChange={(patch) => {
                setExtras((prev) => ({ ...prev, ...patch }));
                setErrors((prev) => Object.fromEntries(Object.entries(prev).filter(([field]) => !(field in patch))));
              }}
            />
          </section>
        </div>

        {/* Summary */}
        <div className="lg:col-span-5 bg-white rounded-[24px] p-5 sm:p-6 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] space-y-5 lg:sticky lg:top-20">
          <h2 className="font-display text-lg font-bold text-[#102A1C]">Order Summary</h2>

          <div className="space-y-4 text-sm max-h-72 overflow-y-auto pr-1">
            <ul className="space-y-2">
              {lines.map((item) => {
                // An item sent to several addresses is quoted once per address, at the same price.
                const priced = shipped.flatMap((s, i) => (s.key === item.key && quote?.lines[i] ? [quote.lines[i]] : []));
                return (
                  <li key={item.key} className="flex justify-between gap-3">
                    <span className="text-[#4F6356] min-w-0">
                      <span className="block truncate text-[#102A1C] font-medium">{item.name}</span>
                      <span className="text-xs tabular-nums">
                        {item.quantity} × {item.detail}
                        {priced.length ? ` @ ${formatCurrency(priced[0].unitPrice)}` : ''}
                      </span>
                    </span>
                    <span className="font-semibold text-[#102A1C] tabular-nums shrink-0">
                      {priced.length ? formatCurrency(priced.reduce((sum, l) => sum + l.lineTotal, 0)) : '—'}
                    </span>
                  </li>
                );
              })}
            </ul>
          </div>

          <UsePoints account={currentUser.points} rules={shop?.points} quoted={loading ? null : quote?.points} value={points} onChange={setPoints} money={formatCurrency} />

          <div className={`space-y-2 text-sm pt-3 border-t border-[#EFECE4] transition-opacity ${loading ? 'opacity-60' : ''}`} aria-busy={loading}>
            <div className="flex justify-between text-[#73847A]">
              <span>
                Subtotal ({itemCount} {itemCount === 1 ? 'item' : 'items'})
              </span>
              <span className="font-semibold text-[#102A1C] tabular-nums">{formatCurrency(totals.subtotal)}</span>
            </div>
            {totals.dealsAmount > 0 && (
              <div className="flex justify-between gap-4 text-[#3D7B1B]">
                <span>Promotions<span className="block text-xs">{dealNames(quote)}</span></span>
                <span className="font-semibold tabular-nums shrink-0">-{formatCurrency(totals.dealsAmount)}</span>
              </div>
            )}
            {totals.promoDiscountAmount > 0 && (
              <div className="flex justify-between text-[#3D7B1B]">
                <span>Promo ({quote?.promo?.code})</span>
                <span className="font-semibold tabular-nums">-{formatCurrency(totals.promoDiscountAmount)}</span>
              </div>
            )}
            {totals.pointsAmount > 0 && (
              <div className="flex justify-between text-[#3D7B1B]">
                <span>Points ({quote?.points?.used})</span>
                <span className="font-semibold tabular-nums">-{formatCurrency(totals.pointsAmount)}</span>
              </div>
            )}
            {totals.ppnAmount - totals.shippingGst > 0.004 && (
              <div className="flex justify-between text-[#73847A]">
                <span>GST on items</span>
                <span className="font-semibold text-[#102A1C] tabular-nums">{formatCurrency(totals.ppnAmount - totals.shippingGst)}</span>
              </div>
            )}
            <div className="flex justify-between gap-4 text-[#73847A]">
              <span>
                {!delivering ? 'Pick-up' : ship.several ? `Delivery · ${ship.deliveries.length} addresses` : 'Delivery'}
                {totals.shippingGst > 0 ? ' (incl. GST)' : ''}
                {deliveryNote ? <span className="block text-xs">{deliveryNote}</span> : null}
              </span>
              <span className="font-semibold text-[#102A1C] tabular-nums">
                {totals.shippingFee === 0 ? 'Free' : formatCurrency(totals.shippingFee)}
              </span>
            </div>
            <div className="flex justify-between items-baseline pt-3 border-t border-[#EFECE4]">
              <span className="text-sm font-semibold text-[#73847A]">Total</span>
              <span className="text-2xl font-bold text-[#0B3E1D] tabular-nums">{formatCurrency(totals.grandTotal)}</span>
            </div>
          </div>

          <EarnPoints points={quote?.points?.earns} />

          {quote?.needsApproval && !quote.refuse && (
            <p className="text-xs text-[#92400E] bg-[#FEF3C7] px-3.5 py-2.5 rounded-xl">
              We’ll check this order before confirming it. You’ll see it in your orders straight away.
            </p>
          )}
          {(quoteError || quote?.refuse || errors.form) && (
            <p className="text-xs font-semibold text-[#DC2626] bg-[#FEF2F2] px-3.5 py-2.5 rounded-xl" role="alert">
              {errors.form ?? quote?.refuse ?? quoteError}
            </p>
          )}

          <button
            type="submit"
            disabled={blocked}
            className="hidden w-full md:inline-flex items-center justify-center gap-2 py-3.5 px-5 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/25 disabled:opacity-40 transition-colors min-h-[48px]"
          >
            <span>{submitting ? 'Placing order…' : 'Place Order'}</span>
            <ArrowRight className="w-4 h-4" aria-hidden="true" />
          </button>
          <p className="text-[11px] text-center text-[#73847A]">
            Prices and stock are checked again when you place the order.
          </p>
        </div>

        <div className="fixed inset-x-0 bottom-0 z-40 flex items-center gap-4 border-t border-line bg-white/95 px-4 pt-3 backdrop-blur pb-[max(env(safe-area-inset-bottom),12px)] md:hidden">
          <div>
            <p className="text-xs text-muted">Total</p>
            <p className="text-lg font-bold text-ink tabular-nums">{formatCurrency(totals.grandTotal)}</p>
          </div>
          <button type="submit" disabled={blocked} className="min-h-12 flex-1 rounded-full bg-brand-700 px-5 text-[15px] font-semibold text-white transition hover:bg-brand-800 disabled:opacity-40">
            {submitting ? 'Placing order…' : 'Place order'}
          </button>
        </div>
      </form>
    </div>
    </>
  );
};
