import { useEffect, useMemo, useState } from 'react';
import { CircleAlert, CircleCheck, Lock, LockKeyhole, Mail, MapPin, Phone, Store, Tag, Truck, UserRound, X } from 'lucide-react';
import { ProductImage } from '../components/ProductImage';
import { OrderDestinations } from '../components/OrderDestinations';
import { PageHeader } from '../components/PageHeader';
import { Button, EmptyState, Field } from '../components/ui';
import { api } from '../lib/api';
import { optionText } from '../lib/catalog';
import { money } from '../lib/format';
import { go } from '../lib/route';
import { useShop } from '../lib/shop';
import { brand } from '../lib/brand';
import { AddressFields } from '../../shared/AddressFields';
import { OrderExtras } from '../../shared/OrderExtras';
import { DeliverTo } from '../../shared/ShipTo';
import { useShipTo } from '../../shared/useShipTo';
import { EarnPoints } from '../../shared/Deals';
import { UsePoints } from '../../shared/Points';
import { PAY_HINTS, PayOptions, goAndPay } from '../../shared/PayOptions';

export function CheckoutPage() {
  const { customer, cart, booted, shop } = useShop();
  const guests = shop?.guestPaymentMethods?.length > 0;
  const [placed, setPlaced] = useState(() => window.history.state?.placed ?? null);

  useEffect(() => {
    if (booted && !customer && !guests && !placed) go('login', null, { next: 'checkout' });
  }, [booted, customer, guests, placed]);

  if (placed) return <OrderPlaced {...placed} />;
  if (!customer && !guests) return null;
  if (!cart.length) {
    return (
      <>
        <PageHeader page="checkout" compact width="max-w-6xl px-4 md:px-6" title="Checkout" fallback="cart" showCart={false} />
        <EmptyState title="Your cart is empty" message="Add something to your cart to check out." action={<Button onClick={() => go('shop')}>{brand.browse}</Button>} />
      </>
    );
  }
  // Signing in on the way starts the form again, with the account's own addresses.
  return <CheckoutForm key={customer?.id ?? 'guest'} onPlaced={setPlaced} />;
}

function CheckoutForm({ onPlaced }) {
  const { customer, cart, shop, refreshCustomer, orderPlaced, notify } = useShop();
  const methods = shop?.deliveryMethods ?? [{ id: 'delivery', label: 'Delivery' }];
  const guest = !customer;
  const payments = (guest ? shop?.guestPaymentMethods : customer.paymentMethods) ?? [];
  const [contact, setContact] = useState({ name: '', email: '', phone: '' });
  const [delivery, setDelivery] = useState(methods[0]?.id ?? 'delivery');
  const lines = useMemo(
    () =>
      cart.map((line) => ({
        ...line,
        key: line.variantId,
        name: line.product.name,
        detail: optionText(line.variant.options),
        image: <ProductImage src={line.variant.images[0]} alt="" name={line.product.name} category={line.product.category} />,
      })),
    [cart]
  );
  const ship = useShipTo(customer ?? { ...contact, guest: true }, lines);
  const [payment, setPayment] = useState(payments[0]?.id ?? '');
  const [extras, setExtras] = useState({ phone: customer?.phone ?? '', date: '', notes: '', reference: '' });
  const [promoInput, setPromoInput] = useState('');
  const [promo, setPromo] = useState('');
  const [points, setPoints] = useState(0);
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
  const places = delivering ? ship.whereabouts : [];
  const placesKey = JSON.stringify(places);

  useEffect(() => {
    const controller = new AbortController();
    setQuoting(true);
    const timer = setTimeout(() => {
      api('/quote', { body: { items, promoCode: promo || null, deliveryMethod: delivery, places, points, guest: guest || undefined }, signal: controller.signal })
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
  }, [itemsKey, promo, delivery, placesKey, points]);

  const promoState = quote?.promo;
  const totals = useMemo(() => {
    const t = quote?.totals;
    if (!t || !shop?.pricesIncludeGst) return t;
    // The API gives the promo discount before GST; where shelf prices include GST, show it the same way.
    const promoDiscountAmount = t.promoDiscountAmount ? Math.max(0, Math.round((t.subtotal + t.shippingFee - t.dealsAmount - t.pointsAmount - t.grandTotal) * 100) / 100) : 0;
    return { ...t, promoDiscountAmount };
  }, [quote, shop]);
  const fees = quoting ? undefined : ship.deliveries.map((_, i) => quote?.deliveries?.find((d) => d.destination === i)?.fee);
  // Why delivery is free, or what would make it so.
  const deliveryNote = !delivering || !totals ? null : totals.shippingFee > 0 ? shop?.freeDelivery : ship.several ? null : quote.deliveries?.[0]?.reason;

  const place = async () => {
    const main = delivering ? ship.placeOf(ship.deliveries[0].place) : null;
    const phone = (guest ? contact.phone.trim() : extras.phone.trim() || main?.phone.trim()) || '';
    const problems = guest ? checkContact(contact) : {};
    const contactWrong = Object.keys(problems).length > 0;
    if (delivering && !main) problems.address = true;
    else if (!guest && !phone) problems.phone = 'Add a phone number so we can reach you.';
    if (!payment) problems.payment = 'Choose how you’ll pay.';
    setErrors(problems);
    if (Object.keys(problems).length) {
      document.getElementById(contactWrong ? 'contact' : problems.address ? 'delivery' : problems.phone ? 'extras' : 'payment')?.scrollIntoView({ behavior: 'smooth', block: contactWrong ? 'start' : 'center' });
      return;
    }

    setPlacing(true);
    try {
      const { order } = await api('/checkout', {
        body: {
          items,
          promoCode: promoState?.valid ? promo : null,
          points: quote?.points?.used ?? 0,
          deliveryMethod: delivery,
          paymentMethod: payment,
          destinations: delivering ? ship.destinations() : null,
          phone,
          guest: guest ? Object.fromEntries(Object.entries(contact).map(([k, v]) => [k, v.trim()])) : undefined,
          deliveryDate: extras.date || null,
          notes: extras.notes.trim() || null,
        },
      });
      orderPlaced();
      if (!guest) refreshCustomer().catch(() => undefined);
      const done = { order, contact: guest ? contact : null, earns: quote?.points?.earns ?? 0 };
      onPlaced(done);
      // Back from the payment page returns here, to the order that still has to be paid.
      window.history.replaceState({ placed: done }, '');
      window.scrollTo({ top: 0 });
      goAndPay(order, payment);
    } catch (error) {
      const { deliveryDate, ...rest } = error.errors ?? {};
      setErrors({ ...rest, date: deliveryDate });
      ship.applyServerErrors(error.errors ?? {});
      notify({ kind: 'error', title: 'Couldn’t place your order', message: error.message });
    } finally {
      setPlacing(false);
    }
  };

  const bindContact = (name) => ({
    value: contact[name],
    onChange: (e) => {
      setContact((prev) => ({ ...prev, [name]: e.target.value }));
      setErrors((prev) => ({ ...prev, [`guest.${name}`]: undefined }));
    },
    error: errors[`guest.${name}`],
  });

  return (
    <div className="pb-8 md:pb-12">
      <PageHeader page="checkout" compact width="max-w-6xl px-4 md:px-6" title="Checkout" subtitle="Check your details and place your order." fallback="cart" showCart={false} />
      <div className="mx-auto max-w-6xl px-4 md:px-6 md:pt-8">
        <div className="mt-4 grid gap-5 md:mt-0 lg:grid-cols-[1fr_400px] lg:items-start">
          <div className="min-w-0 space-y-5">
            {guest ? (
              <Card id="contact" title="Your details" action={<a href="#login?next=checkout" className="-my-2 inline-flex min-h-11 items-center text-sm text-muted">Have an account?&nbsp;<span className="font-semibold text-brand-700">Sign in</span></a>}>
                <div className="grid gap-4 sm:grid-cols-2">
                  <Field className="sm:col-span-2" label="Full name" icon={UserRound} autoComplete="name" maxLength={120} {...bindContact('name')} />
                  <Field label="Email" icon={Mail} type="email" autoComplete="email" inputMode="email" maxLength={190} {...bindContact('email')} />
                  <Field label="Phone" icon={Phone} type="tel" autoComplete="tel" inputMode="tel" maxLength={30} {...bindContact('phone')} />
                </div>
              </Card>
            ) : null}
            <Card id="delivery" title="Delivery" error={errors.destinations}>
              <div className="mb-4 grid grid-cols-2 gap-1 rounded-2xl bg-cream p-1" role="radiogroup" aria-label="Delivery method">
                {methods.map((m) => {
                  const Icon = m.id === 'pickup' ? Store : Truck;
                  const active = delivery === m.id;
                  return (
                    <button key={m.id} type="button" role="radio" aria-checked={active} onClick={() => setDelivery(m.id)} className={`flex min-h-12 items-center justify-center gap-2 rounded-xl px-2 text-sm font-semibold transition ${active ? 'bg-white text-ink shadow-sm ring-1 ring-line' : 'text-muted hover:text-ink'}`}>
                      <Icon className="size-[18px] shrink-0" aria-hidden="true" /> {m.id === 'pickup' ? 'Pick up' : 'Deliver'}
                    </button>
                  );
                })}
              </div>
              {delivering ? (
                <DeliverTo ship={ship} items={lines} money={money} fees={fees} freeRule={shop?.freeDelivery} missing={Boolean(errors.address)} />
              ) : (
                <p className="flex items-start gap-3 text-sm text-muted">
                  <MapPin className="mt-0.5 size-5 shrink-0 text-brand-700" aria-hidden="true" />
                  <span><strong className="block text-[15px] text-ink">Free pick-up from our store</strong> {shop?.address ? `${shop.address}. ` : ''}We’ll tell you when it’s ready.</span>
                </p>
              )}
            </Card>

            <Card id="payment" title="Payment" error={errors.payment || errors.paymentMethod}>
              <div className="divide-y divide-line rounded-2xl ring-1 ring-line" role="radiogroup" aria-label="Payment method">
                {payments.map((p) => (
                  <button key={p.id} type="button" role="radio" aria-checked={payment === p.id} onClick={() => setPayment(p.id)} className="flex min-h-13 w-full items-center gap-3 px-4 text-left text-[15px] font-semibold">
                    <span className={`grid size-5 shrink-0 place-items-center rounded-full ring-2 ${payment === p.id ? 'ring-brand-700' : 'ring-line'}`}>{payment === p.id ? <span className="size-2.5 rounded-full bg-brand-700" /> : null}</span>
                    {p.label}
                  </button>
                ))}
              </div>
              <p className="mt-3 text-[13px] text-muted">{payment === 'cod' && delivering && ship.several ? 'Whoever is at each address pays the driver for the items delivered there.' : PAY_HINTS[payment] ?? 'You pay nothing now. We’ll confirm payment details with your order.'}</p>
            </Card>

            <Card id="extras">
              <OrderExtras values={extras} errors={errors} pickup={!delivering} withPhone={!guest} onChange={(patch) => { setExtras((prev) => ({ ...prev, ...patch })); setErrors((prev) => ({ ...prev, ...Object.fromEntries(Object.keys(patch).map((k) => [k, undefined])) })); }} />
            </Card>
          </div>

          <aside className="rounded-[28px] bg-white p-5 ring-1 ring-line/70 md:p-6 lg:sticky lg:top-28" aria-labelledby="summary">
            <h2 id="summary" className="text-lg font-bold">Order Summary</h2>
            <div className="mt-4 max-h-80 space-y-4 overflow-y-auto pr-1">
              <ul className="space-y-3">{lines.map((line) => <SummaryLine key={line.key} line={line} quantity={line.quantity} />)}</ul>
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
                {promoState.valid ? `${promoState.code} applied · ${promoState.label}${totals?.dealsAmount ? ', on items without a promotion' : ''}` : promoState.error}
                <button type="button" onClick={() => { setPromo(''); setPromoInput(''); }} aria-label="Remove promo code" className="ml-auto grid size-6 place-items-center rounded-full text-muted hover:bg-sand">
                  <X className="size-3.5" aria-hidden="true" />
                </button>
              </p>
            ) : null}

            <div className="mt-4 empty:hidden"><UsePoints account={customer?.points} rules={shop?.points} quoted={quoting ? null : quote?.points} value={points} onChange={setPoints} money={money} /></div>

            <dl className={`mt-5 space-y-3 text-[15px] transition-opacity ${quoting ? 'opacity-50' : ''}`} aria-busy={quoting}>
              <Row label="Subtotal" value={totals ? money(totals.subtotal) : '—'} />
              {totals?.dealsAmount ? <Row label="Promotions" note={[...new Set(quote.lines.map((l) => l.deal).filter(Boolean))].join(', ')} value={`− ${money(totals.dealsAmount)}`} tone="text-red-600" /> : null}
              <Row label={delivering && ship.several ? `Shipping · ${ship.deliveries.length} addresses` : 'Shipping'} value={totals ? (totals.shippingFee ? money(totals.shippingFee) : 'Free') : '—'} note={deliveryNote} />
              {totals?.promoDiscountAmount ? <Row label="Discount" value={`− ${money(totals.promoDiscountAmount)}`} tone="text-red-600" /> : null}
              {totals?.pointsAmount ? <Row label={`Points (${quote.points.used})`} value={`− ${money(totals.pointsAmount)}`} tone="text-red-600" /> : null}
              {totals && !shop?.pricesIncludeGst && totals.ppnAmount ? <Row label="GST" value={money(totals.ppnAmount)} /> : null}
              <div className="flex justify-between border-t border-line pt-4 text-lg">
                <dt className="font-bold">Total</dt>
                <dd className="font-bold tabular-nums">{totals ? money(totals.grandTotal) : '—'}</dd>
              </div>
              {totals && shop?.pricesIncludeGst && totals.ppnAmount ? <p className="text-right text-xs text-muted">Includes GST of {money(totals.ppnAmount)}</p> : null}
              <EarnPoints points={quote?.points?.earns} guest={guest} />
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

function checkContact({ name, email, phone }) {
  const problems = {};
  if (!name.trim()) problems['guest.name'] = 'Enter your name.';
  if (!/^\S+@\S+\.\S+$/.test(email.trim())) problems['guest.email'] = 'Enter a valid email address.';
  if (!/^[0-9 +()-]{8,30}$/.test(phone.trim())) problems['guest.phone'] = 'Enter a valid phone number.';
  return problems;
}

function SummaryLine({ line, quantity }) {
  return (
    <li className="flex items-center gap-3">
      <div className="relative size-14 shrink-0 overflow-hidden rounded-xl bg-sand">
        <ProductImage src={line.variant.images[0]} alt="" name={line.product.name} category={line.product.category} />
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

function Row({ label, value, note, tone = '' }) {
  return (
    <div className="flex justify-between gap-4">
      <dt className="text-muted">{label}{note ? <span className="block text-[13px]">{note}</span> : null}</dt>
      <dd className={`font-semibold tabular-nums ${tone}`}>{value}</dd>
    </div>
  );
}

function Card({ id, title, action, error, children }) {
  return (
    <section id={id} className="min-w-0 scroll-mt-24 rounded-[28px] bg-white p-5 ring-1 ring-line/70 md:p-6" aria-labelledby={title ? `${id}-title` : undefined}>
      {title ? (
        <div className="mb-4 flex flex-wrap items-center justify-between gap-x-4">
          <h2 id={`${id}-title`} className="text-lg font-bold">{title}</h2>
          {action}
        </div>
      ) : null}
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
      <AddressFields values={values} errors={errors} own onChange={(patch) => setValues((v) => ({ ...v, ...patch }))} />
      <div className="mt-4 flex gap-2">
        <Button size="sm" onClick={save} loading={busy}>Save address</Button>
        {onCancel ? <Button size="sm" variant="ghost" onClick={onCancel}>Cancel</Button> : null}
      </div>
    </div>
  );
}

/** The order just placed moves into the account, so all that is missing is a password. */
function KeepOrder({ contact, earns }) {
  const { register } = useShop();
  const [password, setPassword] = useState('');
  const [error, setError] = useState(null);
  const [busy, setBusy] = useState(false);

  const create = async (e) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await register({ ...contact, password, password_confirmation: password });
    } catch (problem) {
      setError(problem.message);
      setBusy(false);
    }
  };

  return (
    <form onSubmit={create} noValidate className="mt-6 rounded-3xl bg-white p-5 text-left ring-1 ring-line">
      <h2 className="font-bold">Follow this order in an account</h2>
      <p className="mt-1 text-sm text-muted">Choose a password and we’ll set it up for {contact.email}.{earns ? ` You’ll also earn ${earns.toLocaleString('en-AU')} ${earns === 1 ? 'point' : 'points'} once this order is paid.` : ''}</p>
      <input type="hidden" name="username" autoComplete="username" value={contact.email} readOnly />
      <Field className="mt-4" label="Password" icon={LockKeyhole} type="password" autoComplete="new-password" hint="At least 10 characters, with letters and numbers." value={password} onChange={(e) => setPassword(e.target.value)} error={error} />
      <Button type="submit" className="mt-4 w-full" loading={busy} disabled={!password}>Create account</Button>
    </form>
  );
}

function OrderPlaced({ order, contact, earns }) {
  const { customer } = useShop();
  return (
    <div className="mx-auto max-w-lg px-5 pb-16 pt-[max(env(safe-area-inset-top),40px)] text-center md:pt-20">
      <div className="mx-auto grid size-24 place-items-center rounded-full bg-[#EEF3E8] text-leaf anim-fade-up">
        <CircleCheck className="size-12" strokeWidth={1.6} aria-hidden="true" />
      </div>
      <h1 className="mt-6 text-[28px] font-bold tracking-tight">Thank you for your order!</h1>
      <p className="mt-2 text-muted">
        Order <strong className="text-ink">{order.orderNumber}</strong> is {order.status === 'Awaiting Approval' ? 'waiting for our team to confirm it' : order.payment?.options?.length ? 'saved. We’ll get it ready once you’ve paid' : 'being prepared'}. We’ll be in touch about {order.payment?.options?.length ? '' : 'payment and '}{order.deliveryMethod === 'Store pick-up' ? 'pick-up' : 'delivery'}{contact ? <> at <span className="break-words">{contact.email}</span></> : null}.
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
      {order.payment ? <PayOptions order={order} className="mt-6" /> : null}
      {customer ? null : <KeepOrder contact={contact} earns={earns} />}
      <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:justify-center">
        {customer ? <Button onClick={() => go('order', order.id)}>Follow your order</Button> : null}
        <Button variant="outline" onClick={() => go('shop')}>Keep shopping</Button>
      </div>
    </div>
  );
}
