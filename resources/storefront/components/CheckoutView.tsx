import React, { useEffect, useMemo, useState } from 'react';
import {
  ArrowLeft,
  ArrowRight,
  Building2,
  Truck,
  Wallet,
} from 'lucide-react';
import { AuthUser, CartItem, Product, ShopInfo } from '../types/distributor';
import { formatCurrency, unitLabel } from '../utils/wholesale';
import { EMPTY_TOTALS, useQuote } from '../lib/useQuote';
import { useShipTo } from '../../shared/useShipTo';
import { ShipLine, ShipToSection } from './ShipToSection';
import { ApiError } from '../lib/api';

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
  account: 'Pay later on your agreed account terms',
  bank_transfer: 'EFT to our business account; details on the invoice',
  payid: 'Instant transfer with PayID; details on the invoice',
  cod: 'Pay when the stock arrives',
};

const tomorrow = () => {
  const d = new Date();
  d.setDate(d.getDate() + 1);
  return d.toISOString().slice(0, 10);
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
  const lines = useMemo<ShipLine[]>(
    () => items.map((item) => ({ ...item, key: `${item.productId}-${item.unit}`, product: products.find((p) => p.id === item.productId) })),
    [items, products]
  );
  const ship = useShipTo({ name: currentUser.storeName, phone: currentUser.phone, email: currentUser.email, addresses: currentUser.addresses }, lines);
  const [phone, setPhone] = useState(currentUser.phone ?? '');
  const [deliveryMethod, setDeliveryMethod] = useState('delivery');
  const [paymentMethod, setPaymentMethod] = useState(payments[0]?.id ?? 'bank_transfer');
  const [deliveryDate, setDeliveryDate] = useState('');
  const [reference, setReference] = useState('');
  const [notes, setNotes] = useState('');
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
  });
  const totals = quote?.totals ?? EMPTY_TOTALS;
  const itemCount = items.reduce((sum, i) => sum + i.quantity, 0);
  const pickupAddress = shop?.address ?? '';
  const freeOver = shop?.freeDeliveryOver;
  const fee = shop?.deliveryFee ?? 0;

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (submitting) return;
    const errs: Record<string, string> = {};
    if (delivering && ship.validate()) errs.address = ship.several ? 'Check the addresses above.' : 'Fill in the delivery address.';
    if (phone.replace(/[^\d+]/g, '').length < 8) errs.phone = 'Add a phone number we can reach you on.';
    if (Object.keys(errs).length) {
      setErrors(errs);
      document.getElementById(errs.address ? 'co-ship-to' : 'co-phone')?.scrollIntoView({ behavior: 'smooth', block: errs.address ? 'start' : 'center' });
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
        phone: phone.trim(),
        deliveryDate,
        reference: reference.trim(),
        notes: notes.trim(),
        promoCode: quote?.promo?.valid ? quote.promo.code : null,
      });
    } catch (error) {
      if (error instanceof ApiError) ship.applyServerErrors(error.errors);
      setErrors({ form: (error as Error).message });
    } finally {
      setSubmitting(false);
    }
  };

  const cardClass = (on: boolean) =>
    `p-3.5 rounded-2xl border text-left transition-colors flex items-start gap-3 ${
      on ? 'border-[#3D7B1B] bg-[#EFF7E5]' : 'border-[#EAE6DC] bg-white'
    }`;

  return (
    <div className="max-w-5xl mx-auto px-4 sm:px-6 pt-4 pb-24 md:pb-8 space-y-6">
      <div className="flex items-center justify-between gap-3">
        <button
          type="button"
          onClick={onBackToCart}
          aria-label="Back to cart"
          className="w-10 h-10 rounded-full bg-white shadow-[0_4px_14px_-4px_rgba(16,42,28,0.1)] inline-flex items-center justify-center text-[#102A1C] hover:bg-[#F2F5F0]"
        >
          <ArrowLeft className="w-4 h-4" aria-hidden="true" />
        </button>
        <h1 className="font-display text-lg sm:text-2xl font-bold text-[#102A1C] text-center">
          Checkout
        </h1>
        <div className="w-10 h-10" aria-hidden="true" />
      </div>

      <form onSubmit={handleSubmit} noValidate className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <div className="lg:col-span-7 min-w-0 space-y-4">
          {/* Delivery method */}
          <section className="bg-white rounded-[22px] p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] space-y-3">
            <h2 className="font-display text-base font-bold text-[#102A1C]">Delivery Options</h2>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <button type="button" onClick={() => setDeliveryMethod('delivery')} className={cardClass(deliveryMethod === 'delivery')} aria-pressed={deliveryMethod === 'delivery'}>
                <Truck className="w-5 h-5 text-[#3D7B1B] shrink-0 mt-0.5" aria-hidden="true" />
                <div>
                  <p className="text-sm font-bold text-[#102A1C]">Delivery</p>
                  <p className="text-xs text-[#73847A] mt-0.5">
                    {fee > 0
                      ? `${formatCurrency(fee)} fee${freeOver ? ` · free over ${formatCurrency(freeOver)}` : ''}`
                      : 'No delivery fee'}
                  </p>
                </div>
              </button>
              <button type="button" onClick={() => setDeliveryMethod('pickup')} className={cardClass(deliveryMethod === 'pickup')} aria-pressed={deliveryMethod === 'pickup'}>
                <Building2 className="w-5 h-5 text-[#3D7B1B] shrink-0 mt-0.5" aria-hidden="true" />
                <div>
                  <p className="text-sm font-bold text-[#102A1C]">Warehouse pick-up</p>
                  <p className="text-xs text-[#73847A] mt-0.5">{pickupAddress || 'We’ll tell you when it’s ready'}</p>
                </div>
              </button>
            </div>
          </section>

          {delivering && <ShipToSection ship={ship} lines={lines} freeOver={freeOver} error={Object.values(ship.errors).some((e) => Object.keys(e).length) ? errors.address : undefined} />}

          <section className="bg-white rounded-[22px] p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] space-y-3">
            <h2 className="font-display text-base font-bold text-[#102A1C]">Contact and Timing</h2>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label htmlFor="co-phone" className="block text-xs font-semibold text-[#102A1C] mb-1">
                  Your phone
                </label>
                <input
                  id="co-phone"
                  type="tel"
                  value={phone}
                  onChange={(e) => {
                    setPhone(e.target.value);
                    if (errors.phone) setErrors({ ...errors, phone: '' });
                  }}
                  autoComplete="tel"
                  className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6]"
                />
                {errors.phone && <p className="text-xs text-[#DC2626] mt-1">{errors.phone}</p>}
              </div>
              <div>
                <label htmlFor="co-date" className="block text-xs font-semibold text-[#102A1C] mb-1">
                  {delivering ? 'Preferred delivery date' : 'Preferred pick-up date'}
                </label>
                <input
                  id="co-date"
                  type="date"
                  min={tomorrow()}
                  value={deliveryDate}
                  onChange={(e) => setDeliveryDate(e.target.value)}
                  className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white"
                />
              </div>
            </div>
          </section>

          {/* Payment */}
          <section className="bg-white rounded-[22px] p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] space-y-3">
            <h2 className="font-display text-base font-bold text-[#102A1C]">Payment Method</h2>
            <div className="space-y-2" role="radiogroup" aria-label="Payment method">
              {payments.map((opt) => {
                const on = paymentMethod === opt.id;
                return (
                  <button
                    key={opt.id}
                    type="button"
                    role="radio"
                    aria-checked={on}
                    onClick={() => setPaymentMethod(opt.id)}
                    className={`w-full p-3.5 rounded-2xl border flex items-center justify-between gap-3 text-left transition-colors ${
                      on ? 'border-[#3D7B1B] bg-[#EFF7E5]' : 'border-[#EAE6DC] bg-white'
                    }`}
                  >
                    <div className="flex items-center gap-3">
                      <Wallet className="w-4 h-4 text-[#3D7B1B] shrink-0" aria-hidden="true" />
                      <div>
                        <p className="text-sm font-bold text-[#102A1C]">{opt.label}</p>
                        <p className="text-xs text-[#73847A]">{PAYMENT_HINTS[opt.id] ?? ''}</p>
                      </div>
                    </div>
                    <span className={`w-5 h-5 rounded-full border-2 flex items-center justify-center shrink-0 ${on ? 'border-[#3D7B1B]' : 'border-[#CBD5CE]'}`}>
                      {on && <span className="w-2.5 h-2.5 rounded-full bg-[#3D7B1B]" />}
                    </span>
                  </button>
                );
              })}
            </div>

            {paymentMethod === 'cod' && delivering && ship.several && (
              <p className="text-xs text-[#73847A]">Whoever is at each address pays the driver for the items delivered there.</p>
            )}

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
              <div>
                <label htmlFor="co-ref" className="block text-xs font-semibold text-[#102A1C] mb-1">
                  Your PO / reference (optional)
                </label>
                <input
                  id="co-ref"
                  type="text"
                  maxLength={60}
                  value={reference}
                  onChange={(e) => setReference(e.target.value)}
                  className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6]"
                />
              </div>
              <div>
                <label htmlFor="co-notes" className="block text-xs font-semibold text-[#102A1C] mb-1">
                  Order notes (optional)
                </label>
                <input
                  id="co-notes"
                  type="text"
                  maxLength={500}
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  placeholder="e.g. Morning delivery before 11:00 am"
                  className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6]"
                />
              </div>
            </div>
          </section>
        </div>

        {/* Summary */}
        <div className="lg:col-span-5 bg-white rounded-[24px] p-5 sm:p-6 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] space-y-5 lg:sticky lg:top-20">
          <h2 className="font-display text-lg font-bold text-[#102A1C]">Order Summary</h2>

          <div className="space-y-4 text-sm max-h-72 overflow-y-auto pr-1">
            {(delivering && ship.several ? ship.stops : [null]).map((stop, at) => {
              const fee = quote?.deliveries?.find((d) => d.destination === at)?.fee;
              const here = shipped.map((item, i) => ({ item, line: quote?.lines[i] })).filter(({ item }) => stop === null || item.destination === at);
              return (
                <div key={stop?.key ?? 'all'} className="space-y-2">
                  {stop && (
                    <div className="flex items-baseline justify-between gap-3 text-xs">
                      <h3 className="font-bold text-[#0B3E1D] truncate min-w-0">{at + 1}. {ship.describe(stop).title}</h3>
                      <span className="text-[#73847A] shrink-0">
                        {here.length === 0 ? 'No items yet' : fee === undefined ? '' : fee ? `Delivery ${formatCurrency(fee)}` : 'Free delivery'}
                      </span>
                    </div>
                  )}
                  <ul className="space-y-2">
                    {here.map(({ item, line }) => (
                      <li key={item.key} className="flex justify-between gap-3">
                        <span className="text-[#4F6356] min-w-0">
                          <span className="block truncate text-[#102A1C] font-medium">{item.product?.name ?? 'Item'}</span>
                          <span className="text-xs tabular-nums">
                            {item.quantity} × {unitLabel(item.product, item.unit)}
                            {line ? ` @ ${formatCurrency(line.unitPrice)}` : ''}
                          </span>
                        </span>
                        <span className="font-semibold text-[#102A1C] tabular-nums shrink-0">
                          {line ? formatCurrency(line.lineTotal) : '—'}
                        </span>
                      </li>
                    ))}
                  </ul>
                </div>
              );
            })}
          </div>

          <div className={`space-y-2 text-sm pt-3 border-t border-[#EFECE4] transition-opacity ${loading ? 'opacity-60' : ''}`} aria-busy={loading}>
            <div className="flex justify-between text-[#73847A]">
              <span>
                Subtotal ({itemCount} {itemCount === 1 ? 'item' : 'items'})
              </span>
              <span className="font-semibold text-[#102A1C] tabular-nums">{formatCurrency(totals.subtotal)}</span>
            </div>
            {totals.promoDiscountAmount > 0 && (
              <div className="flex justify-between text-[#3D7B1B]">
                <span>Promo ({quote?.promo?.code})</span>
                <span className="font-semibold tabular-nums">-{formatCurrency(totals.promoDiscountAmount)}</span>
              </div>
            )}
            <div className="flex justify-between text-[#73847A]">
              <span>Delivery</span>
              <span className="font-semibold text-[#102A1C] tabular-nums">
                {totals.shippingFee === 0 ? 'Free' : formatCurrency(totals.shippingFee)}
              </span>
            </div>
            {totals.ppnAmount > 0 && (
              <div className="flex justify-between text-[#73847A]">
                <span>GST</span>
                <span className="font-semibold text-[#102A1C] tabular-nums">{formatCurrency(totals.ppnAmount)}</span>
              </div>
            )}
            <div className="flex justify-between items-baseline pt-3 border-t border-[#EFECE4]">
              <span className="text-sm font-semibold text-[#73847A]">Total</span>
              <span className="text-2xl font-bold text-[#0B3E1D] tabular-nums">{formatCurrency(totals.grandTotal)}</span>
            </div>
          </div>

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
            disabled={items.length === 0 || !quote || Boolean(quote.refuse) || submitting || payments.length === 0}
            className="w-full inline-flex items-center justify-center gap-2 py-3.5 px-5 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/25 disabled:opacity-40 transition-colors min-h-[48px]"
          >
            <span>{submitting ? 'Placing order…' : 'Place Order'}</span>
            <ArrowRight className="w-4 h-4" aria-hidden="true" />
          </button>
          <p className="text-[11px] text-center text-[#73847A]">
            Prices and stock are checked again when you place the order.
          </p>
        </div>
      </form>
    </div>
  );
};
