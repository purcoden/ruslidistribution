import { useEffect, useMemo, useState } from 'react';
import { CircleAlert, CircleCheck, Lock, MapPin, Store, Tag, Truck, X } from 'lucide-react';
import { ProductImage } from '../components/ProductImage';
import { AddressFields, OrderDestinations, ShipTo } from '../components/ShipTo';
import { Button, EmptyState, Field, PageBar, PageTitle } from '../components/ui';
import { api } from '../lib/api';
import { optionText } from '../lib/catalog';
import { money } from '../lib/format';
import { go } from '../lib/route';
import { useShop } from '../lib/shop';
import { brand } from '../lib/brand';
import { useShipTo } from '../../shared/useShipTo';

const tomorrow = () => {
  const d = new Date();
  d.setDate(d.getDate() + 1);
  return d.toISOString().slice(0, 10);
};

export function CheckoutPage() {
  const { customer, cart, booted } = useShop();
  const [placed, setPlaced] = useState(null);

  useEffect(() => {
    if (booted && !customer && !placed) go('login', null, { next: 'checkout' });
  }, [booted, customer, placed]);

  if (placed) return <OrderPlaced order={placed} />;
  if (!customer) return null;
  if (!cart.length) {
    return (
      <>
        <PageBar title="Checkout" fallback="cart" showCart={false} />
        <EmptyState title="Your cart is empty" message="Add something to your cart to check out." action={<Button onClick={() => go('shop')}>{brand.browse}</Button>} />
      </>
    );
  }
  return <CheckoutForm onPlaced={setPlaced} />;
}

function CheckoutForm({ onPlaced }) {
  const { customer, cart, shop, refreshCustomer, orderPlaced, notify } = useShop();
  const methods = shop?.deliveryMethods ?? [{ id: 'delivery', label: 'Delivery' }];
  const payments = customer.paymentMethods ?? [];
  const [delivery, setDelivery] = useState(methods[0]?.id ?? 'delivery');
  const lines = useMemo(() => cart.map((line) => ({ ...line, key: line.variantId })), [cart]);
  const ship = useShipTo(customer, lines);
  const [payment, setPayment] = useState(payments[0]?.id ?? '');
  const [phone, setPhone] = useState(customer.phone ?? '');
  const [date, setDate] = useState('');
  const [notes, setNotes] = useState('');
  const [promoInput, setPromoInput] = useState('');
  const [promo, setPromo] = useState('');
  const [quote, setQuote] = useState(null);
  const [quoting, setQuoting] = useState(true);
  const [errors, setErrors] = useState({});
  const [placing, setPlacing] = useState(false);

  const delivering = delivery === 'delivery';
  const items = useMemo(
    () => (delivering ? ship.assigned : lines.map((l) => ({ line: l.key, quantity: l.quantity, destination: 0 }))).map((p) => ({ productId: Number(p.line), unit: 'pack', quantity: p.quantity, destination: p.destination })),
    [delivering, ship.assigned, lines]
  );
  const itemsKey = JSON.stringify(items);

  useEffect(() => {
    const controller = new AbortController();
    setQuoting(true);
    const timer = setTimeout(() => {
      api('/quote', { body: { items, promoCode: promo || null, deliveryMethod: delivery }, signal: controller.signal })
        .then((data) => {
          setQuote(data);
          setQuoting(false);
        })
        .catch((error) => {
          if (error.name === 'AbortError') return;
          setQuote(null);
          setQuoting(false);
          setErrors((e) => ({ ...e, quote: error.message }));
        });
    }, 250);
    return () => {
      clearTimeout(timer);
      controller.abort();
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [itemsKey, promo, delivery]);

  const promoState = quote?.promo;
  // The API gives the fee and discount before GST; where shelf prices include GST, show them the same way.
  const shownFee = (fee) => (shop?.pricesIncludeGst ? Math.round(fee * (1 + (shop.gstRate ?? 0) / 100) * 100) / 100 : fee);
  const totals = useMemo(() => {
    const t = quote?.totals;
    if (!t || !shop?.pricesIncludeGst) return t;
    const shippingFee = shownFee(t.shippingFee);
    const promoDiscountAmount = t.promoDiscountAmount ? Math.max(0, Math.round((t.subtotal + shippingFee - t.grandTotal) * 100) / 100) : 0;
    return { ...t, shippingFee, promoDiscountAmount };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [quote, shop]);

  const place = async () => {
    const problems = {};
    const wrongAddress = delivering ? ship.validate() : null;
    if (wrongAddress) problems.address = ship.several ? 'Check the addresses above.' : 'Fill in the delivery address.';
    if (!payment) problems.payment = 'Choose how you’ll pay.';
    if (!phone.trim()) problems.phone = 'Add a phone number for delivery updates.';
    setErrors(problems);
    if (Object.keys(problems).length) {
      document.getElementById(wrongAddress ? 'step-2' : 'step-1')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }

    setPlacing(true);
    try {
      const { order } = await api('/checkout', {
        body: {
          items,
          promoCode: promoState?.valid ? promo : null,
          deliveryMethod: delivery,
          paymentMethod: payment,
          destinations: delivering ? ship.destinations() : null,
          phone: phone.trim(),
          deliveryDate: date || null,
          notes: notes.trim() || null,
        },
      });
      orderPlaced();
      refreshCustomer().catch(() => undefined);
      onPlaced(order);
      window.scrollTo({ top: 0 });
    } catch (error) {
      setErrors(error.errors ?? {});
      ship.applyServerErrors(error.errors ?? {});
      notify({ kind: 'error', title: 'Couldn’t place your order', message: error.message });
    } finally {
      setPlacing(false);
    }
  };

  return (
    <div className="pb-8 md:pb-12">
      <PageBar title="Checkout" fallback="cart" showCart={false} />
      <div className="mx-auto max-w-6xl px-4 md:px-6">
        <PageTitle title="Checkout" subtitle="Check your details and place your order." />
        <div className="mt-4 grid gap-5 md:mt-0 lg:grid-cols-[1fr_400px] lg:items-start">
          <div className="min-w-0 space-y-5">
            <Card step="1" title="Delivery">
              <div className="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Delivery method">
                {methods.map((m) => {
                  const Icon = m.id === 'pickup' ? Store : Truck;
                  const active = delivery === m.id;
                  return (
                    <button key={m.id} type="button" role="radio" aria-checked={active} onClick={() => setDelivery(m.id)} className={`flex items-center gap-3 rounded-2xl p-4 text-left ring-2 transition ${active ? 'bg-brand-50 ring-brand-600' : 'bg-white ring-line hover:ring-brand-200'}`}>
                      <span className={`grid size-11 shrink-0 place-items-center rounded-xl ${active ? 'bg-brand-700 text-white' : 'bg-cream text-brand-700'}`}>
                        <Icon className="size-5" aria-hidden="true" />
                      </span>
                      <span>
                        <span className="block font-semibold">{m.label}</span>
                        <span className="block text-[13px] text-muted">{m.id === 'pickup' ? 'Free · we’ll tell you when it’s ready' : shop?.freeDeliveryOver ? `Free over ${money(shop.freeDeliveryOver)}` : shop?.deliveryFee ? money(shop.deliveryFee) : 'To your address'}</span>
                      </span>
                    </button>
                  );
                })}
              </div>
              {delivery === 'pickup' && shop?.address ? (
                <p className="mt-3 flex items-start gap-2 rounded-2xl bg-cream px-4 py-3 text-sm">
                  <MapPin className="mt-0.5 size-4 shrink-0 text-brand-700" aria-hidden="true" /> Pick up from {shop.address}
                </p>
              ) : null}
            </Card>

            {delivering ? (
              <Card step="2" title={ship.several ? 'Delivery addresses' : 'Delivery address'} error={(errors.address && Object.values(ship.errors).some((e) => Object.keys(e).length) ? errors.address : null) || errors.destinations}>
                <ShipTo ship={ship} cart={lines} freeOver={shop?.freeDeliveryOver ? money(shop.freeDeliveryOver) : null} />
              </Card>
            ) : null}

            <Card step={delivery === 'delivery' ? '3' : '2'} title="Contact and timing">
              <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Your phone" type="tel" autoComplete="tel" value={phone} onChange={(e) => setPhone(e.target.value)} error={errors.phone} />
                <Field label={delivery === 'pickup' ? 'Preferred pick-up date' : 'Preferred delivery date'} type="date" min={tomorrow()} value={date} onChange={(e) => setDate(e.target.value)} error={errors.deliveryDate} hint="Optional. We’ll confirm the day with you." />
              </div>
              <Field className="mt-4" label="Notes" textarea placeholder="Gate code, stairs, where to leave it…" value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={500} error={errors.notes} />
            </Card>

            <Card step={delivery === 'delivery' ? '4' : '3'} title="Payment" error={errors.payment || errors.paymentMethod}>
              <div className="grid gap-2.5 sm:grid-cols-2" role="radiogroup" aria-label="Payment method">
                {payments.map((p) => (
                  <button key={p.id} type="button" role="radio" aria-checked={payment === p.id} onClick={() => setPayment(p.id)} className={`flex items-center gap-3 rounded-2xl p-4 text-left font-semibold ring-2 transition ${payment === p.id ? 'bg-brand-50 ring-brand-600' : 'bg-white ring-line hover:ring-brand-200'}`}>
                    <span className={`grid size-5 shrink-0 place-items-center rounded-full ring-2 ${payment === p.id ? 'ring-brand-700' : 'ring-line'}`}>{payment === p.id ? <span className="size-2.5 rounded-full bg-brand-700" /> : null}</span>
                    {p.label}
                  </button>
                ))}
              </div>
              <p className="mt-3 text-[13px] text-muted">{payment === 'cod' && delivering && ship.several ? 'Cash on delivery: whoever is at each address pays the driver for the items delivered there.' : 'No card is charged online. We’ll confirm payment details with your order.'}</p>
            </Card>
          </div>

          <aside className="rounded-[28px] bg-white p-5 ring-1 ring-line/70 md:p-6 lg:sticky lg:top-28" aria-labelledby="summary">
            <h2 id="summary" className="text-lg font-bold">Order Summary</h2>
            <div className="mt-4 max-h-80 space-y-4 overflow-y-auto pr-1">
              {delivering && ship.several ? (
                ship.stops.map((stop, i) => {
                  const fee = quote?.deliveries?.find((d) => d.destination === i)?.fee;
                  const here = ship.assigned.filter((p) => p.destination === i);
                  return (
                    <section key={stop.key} aria-label={`Address ${i + 1}`}>
                      <div className="mb-2 flex items-baseline justify-between gap-3 text-[13px]">
                        <h3 className="min-w-0 truncate font-semibold">{i + 1}. {ship.describe(stop).title}</h3>
                        {here.length && fee !== undefined ? <span className="shrink-0 text-muted">{fee ? `Delivery ${money(shownFee(fee))}` : 'Free delivery'}</span> : null}
                      </div>
                      {here.length ? (
                        <ul className="space-y-3">{here.map((p) => <SummaryLine key={p.line} line={lines.find((l) => l.key === p.line)} quantity={p.quantity} />)}</ul>
                      ) : (
                        <p className="text-[13px] text-muted">No items yet</p>
                      )}
                    </section>
                  );
                })
              ) : (
                <ul className="space-y-3">{lines.map((line) => <SummaryLine key={line.key} line={line} quantity={line.quantity} />)}</ul>
              )}
            </div>

            <form
              className="mt-5 flex gap-2"
              onSubmit={(e) => {
                e.preventDefault();
                setPromo(promoInput.trim().toUpperCase());
              }}
            >
              <label className="relative flex-1">
                <span className="sr-only">Promo code</span>
                <Tag className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
                <input value={promoInput} onChange={(e) => setPromoInput(e.target.value)} placeholder={shop?.promo ? `Try ${shop.promo.code}` : 'Promo code'} className="h-11 w-full rounded-full border border-line bg-cream pl-10 pr-3 text-sm uppercase placeholder:normal-case focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100" />
              </label>
              <Button type="submit" variant="dark" size="sm" disabled={!promoInput.trim()}>Apply</Button>
            </form>
            {promoState ? (
              <p className={`mt-2 flex items-center gap-1.5 text-sm ${promoState.valid ? 'text-leaf' : 'text-red-600'}`}>
                {promoState.valid ? <CircleCheck className="size-4" aria-hidden="true" /> : <CircleAlert className="size-4" aria-hidden="true" />}
                {promoState.valid ? `${promoState.code} applied · ${promoState.label}` : promoState.error}
                <button type="button" onClick={() => { setPromo(''); setPromoInput(''); }} aria-label="Remove promo code" className="ml-auto grid size-6 place-items-center rounded-full text-muted hover:bg-sand">
                  <X className="size-3.5" aria-hidden="true" />
                </button>
              </p>
            ) : null}

            <dl className={`mt-5 space-y-3 text-[15px] transition-opacity ${quoting ? 'opacity-50' : ''}`} aria-busy={quoting}>
              <Row label="Subtotal" value={totals ? money(totals.subtotal) : '—'} />
              <Row label="Shipping" value={totals ? (totals.shippingFee ? money(totals.shippingFee) : 'Free') : '—'} />
              {totals?.promoDiscountAmount ? <Row label="Discount" value={`− ${money(totals.promoDiscountAmount)}`} tone="text-red-600" /> : null}
              {totals && !shop?.pricesIncludeGst && totals.ppnAmount ? <Row label="GST" value={money(totals.ppnAmount)} /> : null}
              <div className="flex justify-between border-t border-line pt-4 text-lg">
                <dt className="font-bold">Total</dt>
                <dd className="font-bold tabular-nums">{totals ? money(totals.grandTotal) : '—'}</dd>
              </div>
              {totals && shop?.pricesIncludeGst && totals.ppnAmount ? <p className="text-right text-xs text-muted">Includes GST of {money(totals.ppnAmount)}</p> : null}
            </dl>

            {quote?.refuse ? <p className="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700">{quote.refuse}</p> : null}
            {errors.quote && !quote ? <p className="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700">{errors.quote}</p> : null}
            {errors.items ? <p className="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700">{errors.items}</p> : null}

            <div className="mt-5 hidden md:block">
              <Button size="lg" className="w-full" onClick={place} loading={placing} disabled={quoting || !quote || Boolean(quote.refuse)}>
                <Lock className="size-[18px]" aria-hidden="true" /> Place order
              </Button>
            </div>
          </aside>
        </div>
      </div>

      <div className="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white/95 px-4 pt-3 backdrop-blur pb-[max(env(safe-area-inset-bottom),12px)] md:hidden">
        <div className="flex items-center gap-4">
          <div>
            <p className="text-xs text-muted">Total</p>
            <p className="text-lg font-bold tabular-nums">{totals ? money(totals.grandTotal) : '—'}</p>
          </div>
          <Button className="flex-1" onClick={place} loading={placing} disabled={quoting || !quote || Boolean(quote?.refuse)}>
            <Lock className="size-[18px]" aria-hidden="true" /> Place order
          </Button>
        </div>
      </div>
    </div>
  );
}

function SummaryLine({ line, quantity }) {
  return (
    <li className="flex items-center gap-3">
      <div className="relative size-14 shrink-0 overflow-hidden rounded-xl bg-sand">
        <ProductImage src={line.product.images[0]} alt="" name={line.product.name} category={line.product.category} />
        <span className="absolute right-0.5 top-0.5 grid min-w-5 place-items-center rounded-full bg-ink px-1 text-[10px] font-bold leading-5 text-white">{quantity}</span>
      </div>
      <div className="min-w-0 flex-1">
        <p className="truncate text-sm font-semibold">{line.product.name}</p>
        <p className="truncate text-xs text-muted">{optionText(line.variant.options)}</p>
      </div>
      <span className="text-sm font-semibold tabular-nums">{money(line.variant.price * quantity)}</span>
    </li>
  );
}

function Row({ label, value, tone = '' }) {
  return (
    <div className="flex justify-between">
      <dt className="text-muted">{label}</dt>
      <dd className={`font-semibold tabular-nums ${tone}`}>{value}</dd>
    </div>
  );
}

function Card({ step, title, error, children }) {
  return (
    <section className="min-w-0 rounded-[28px] bg-white p-5 ring-1 ring-line/70 md:p-6" aria-labelledby={`step-${step}`}>
      <h2 id={`step-${step}`} className="mb-4 scroll-mt-24 flex items-center gap-3 text-[17px] font-bold">
        <span className="grid size-7 place-items-center rounded-full bg-ink text-xs font-bold text-white">{step}</span>
        {title}
      </h2>
      {children}
      {error ? (
        <p role="alert" className="mt-3 text-sm text-red-600">
          {error}
        </p>
      ) : null}
    </section>
  );
}

/** Adds an address to the customer's address book. */
export function AddressForm({ onSaved, onCancel }) {
  const { customer } = useShop();
  const [values, setValues] = useState({ label: 'Home', recipient: customer?.name ?? '', phone: customer?.phone ?? '', email: '', address: '', suburb: '', state: 'NSW', postcode: '' });
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);

  const save = async () => {
    setBusy(true);
    setErrors({});
    try {
      const address = await api('/account/addresses', { body: values });
      await onSaved(address);
    } catch (error) {
      setErrors(error.errors && Object.keys(error.errors).length ? error.errors : { address: error.message });
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="mt-3 rounded-2xl bg-cream p-4">
      <Field className="mb-3" label="Label" placeholder="Home, Work, Mum’s place…" maxLength={40} value={values.label} onChange={(e) => setValues((v) => ({ ...v, label: e.target.value }))} error={errors.label} />
      <AddressFields values={values} errors={errors} instructions={false} onChange={(patch) => setValues((v) => ({ ...v, ...patch }))} />
      <div className="mt-4 flex gap-2">
        <Button size="sm" onClick={save} loading={busy}>Save address</Button>
        {onCancel ? <Button size="sm" variant="ghost" onClick={onCancel}>Cancel</Button> : null}
      </div>
    </div>
  );
}

function OrderPlaced({ order }) {
  return (
    <div className="mx-auto max-w-lg px-5 pb-16 pt-[max(env(safe-area-inset-top),40px)] text-center md:pt-20">
      <div className="mx-auto grid size-24 place-items-center rounded-full bg-[#EEF3E8] text-leaf anim-fade-up">
        <CircleCheck className="size-12" strokeWidth={1.6} aria-hidden="true" />
      </div>
      <h1 className="mt-6 text-[28px] font-bold tracking-tight">Thank you for your order!</h1>
      <p className="mt-2 text-muted">
        Order <strong className="text-ink">{order.orderNumber}</strong> is {order.status === 'Awaiting Approval' ? 'waiting for our team to confirm it' : 'being prepared'}. We’ll be in touch about payment and {order.deliveryMethod === 'Store pick-up' ? 'pick-up' : 'delivery'}.
      </p>
      <dl className="mt-8 divide-y divide-line rounded-3xl bg-white text-left ring-1 ring-line">
        {[
          ['Total', money(order.grandTotal)],
          ['Payment', order.paymentMethod],
          [order.deliveryMethod, order.destinations.length > 1 ? `${order.destinations.length} addresses` : order.deliveryAddress],
        ].map(([label, value]) => (
          <div key={label} className="flex justify-between gap-6 px-5 py-4 text-sm">
            <dt className="text-muted">{label}</dt>
            <dd className="text-right font-semibold">{value}</dd>
          </div>
        ))}
      </dl>
      {order.destinations.length > 1 ? <div className="mt-4"><OrderDestinations order={order} money={money} /></div> : null}
      <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:justify-center">
        <Button onClick={() => go('account', 'orders')}>View my orders</Button>
        <Button variant="outline" onClick={() => go('shop')}>Keep shopping</Button>
      </div>
    </div>
  );
}
