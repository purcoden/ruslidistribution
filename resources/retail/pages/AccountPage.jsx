import { useEffect, useState } from 'react';
import { ChevronRight, Gift, Heart, KeyRound, LogOut, MapPin, Package, Plus, UserRound, Users } from 'lucide-react';
import { ProductImage } from '../components/ProductImage';
import { PageHeader } from '../components/PageHeader';
import { Button, EmptyState, Field, Spinner } from '../components/ui';
import { api } from '../lib/api';
import { initials, money, shortDate } from '../lib/format';
import { go, href } from '../lib/route';
import { useShop } from '../lib/shop';
import { OrderStatus, useOrders } from '../lib/orders';
import { AddressForm } from './CheckoutPage';
import { WishlistItems } from './WishlistPage';
import { NewsCheckbox } from '../../shared/Deals';
import { PointsPanel } from '../../shared/Points';
import { ReferralPanel } from '../../shared/Referral';

const TABS = [
  { id: 'orders', label: 'My orders', icon: Package },
  { id: 'points', label: 'My points', icon: Gift },
  { id: 'referrals', label: 'Refer friends', icon: Users },
  { id: 'wishlist', label: 'Wishlist', icon: Heart },
  { id: 'addresses', label: 'Addresses', icon: MapPin },
  { id: 'details', label: 'Account details', icon: UserRound },
  { id: 'password', label: 'Password', icon: KeyRound },
];

export function AccountPage({ tab }) {
  const { customer, booted, logout, wishlist, shop } = useShop();

  useEffect(() => {
    if (booted && !customer) go('login', null, { next: 'account' });
  }, [booted, customer]);
  if (!customer) return null;

  const hasPoints = Boolean(customer.points && shop?.points);
  const tabs = TABS.filter((t) => (t.id !== 'points' || hasPoints) && (t.id !== 'referrals' || shop?.referrals));
  const current = tabs.find((t) => t.id === tab);
  const counts = { points: customer.points?.balance, wishlist: wishlist.length };

  return (
    <div className="pb-10">
      <PageHeader page="account" compact width="max-w-6xl px-4 md:px-6" title="My Account" subtitle={current?.label} barTitle={current?.label ?? 'My Account'} fallback={current ? 'account' : 'home'} />
      <div className="mx-auto max-w-6xl px-4 md:px-6 md:pt-8">
        <div className={`${current ? 'hidden md:flex' : 'flex'} mt-4 items-center gap-4 rounded-[28px] bg-ink p-5 text-white md:mt-0 md:p-7`}>
          <span className="grid size-16 shrink-0 place-items-center rounded-full bg-brand-500 text-xl font-bold">{initials(customer.name)}</span>
          <div className="min-w-0">
            <p className="truncate text-xl font-bold">{customer.name}</p>
            <p className="truncate text-sm text-night-200">{customer.email}</p>
            <p className="mt-1 text-xs text-night-400">Customer no. {customer.customerCode}</p>
          </div>
        </div>

        <div className="mt-5 grid grid-cols-[minmax(0,1fr)] gap-6 md:grid-cols-[260px_minmax(0,1fr)] md:items-start">
          <nav aria-label="My account" className={`${current ? 'hidden md:block' : ''} overflow-hidden rounded-[28px] bg-white ring-1 ring-line/70`}>
            <ul className="divide-y divide-line">
              {tabs.map(({ id, label, icon: Icon }) => {
                const active = (current?.id ?? 'orders') === id;
                return (
                  <li key={id}>
                    <a href={id === 'wishlist' ? '#wishlist' : href('account', id)} aria-current={active ? 'page' : undefined} className={`flex items-center gap-3 px-5 py-4 text-[15px] font-semibold transition ${active ? 'md:bg-brand-50 md:text-brand-800' : 'hover:bg-cream'}`}>
                      <Icon className="size-5 text-brand-700" aria-hidden="true" />
                      <span className="flex-1">{label}</span>
                      {id in counts ? <span className="text-sm tabular-nums text-muted">{counts[id].toLocaleString('en-AU')}</span> : null}
                      <ChevronRight className="size-4 text-muted md:hidden" aria-hidden="true" />
                    </a>
                  </li>
                );
              })}
              <li>
                <button type="button" onClick={logout} className="flex w-full items-center gap-3 px-5 py-4 text-left text-[15px] font-semibold text-red-600 hover:bg-red-50">
                  <LogOut className="size-5" aria-hidden="true" /> Log out
                </button>
              </li>
            </ul>
          </nav>

          <div className={current ? '' : 'hidden md:block'}>
            {(current?.id ?? 'orders') === 'orders' ? <Orders /> : null}
            {current?.id === 'points' ? <div className="rounded-[28px] bg-white p-5 ring-1 ring-line/70 md:p-6"><PointsPanel account={customer.points} rules={shop.points} money={money} /></div> : null}
            {current?.id === 'referrals' ? <div className="rounded-[28px] bg-white p-5 ring-1 ring-line/70 md:p-6"><ReferralPanel load={() => api('/account/referrals')} rules={shop.points} money={money} /></div> : null}
            {current?.id === 'wishlist' ? (
              <section aria-label="Wishlist">
                <h2 className="mb-3 hidden text-xl font-bold md:block">Wishlist</h2>
                <WishlistItems beside />
              </section>
            ) : null}
            {current?.id === 'addresses' ? <Addresses /> : null}
            {current?.id === 'details' ? <Details /> : null}
            {current?.id === 'password' ? <Password /> : null}
          </div>
        </div>
      </div>
    </div>
  );
}

function Orders() {
  const { variants } = useShop();
  const { orders, error } = useOrders();

  if (error) return <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>;
  if (!orders) return <Spinner label="Loading orders" />;
  if (!orders.length) return <EmptyState icon={Package} title="No orders yet" message="When you place an order, you can follow it here." action={<Button onClick={() => go('shop')}>Start shopping</Button>} />;

  return (
    <section aria-label="My orders">
      <h2 className="mb-3 hidden text-xl font-bold md:block">My orders</h2>
      <ul className="divide-y divide-line overflow-hidden rounded-[24px] bg-white ring-1 ring-line/70">
        {orders.map((order) => {
          const found = variants.get(order.items[0]?.productId);
          return (
            <li key={order.id}>
              <a href={href('order', order.id)} className="flex items-center gap-4 p-4 transition hover:bg-cream md:px-5">
                <span className="size-14 shrink-0 overflow-hidden rounded-xl bg-sand">
                  <ProductImage src={order.photos[0] ?? found?.variant.images[0]} name={found?.product.name} category={found?.product.category} />
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-semibold">{order.items[0]?.name}{order.items.length > 1 ? ` + ${order.items.length - 1} more` : ''}</span>
                  <span className="block text-[13px] text-muted">{shortDate(order.createdAt)} · {order.orderNumber}</span>
                  <OrderStatus order={order} className="mt-1.5 sm:hidden" />
                </span>
                <OrderStatus order={order} className="hidden sm:inline-block" />
                <span className="shrink-0 text-right font-bold tabular-nums sm:w-24">{money(order.grandTotal)}</span>
                <ChevronRight className="size-5 shrink-0 text-muted max-sm:hidden" aria-hidden="true" />
              </a>
            </li>
          );
        })}
      </ul>
    </section>
  );
}

function Addresses() {
  const { customer, refreshCustomer, notify } = useShop();
  const [adding, setAdding] = useState(false);
  const makeDefault = async (address) => {
    try {
      await api(`/account/addresses/${address.id}/default`, { method: 'PUT' });
      await refreshCustomer();
      notify({ kind: 'success', title: 'Default address changed', message: 'Your next orders go here.' });
    } catch (error) {
      notify({ kind: 'error', title: 'Not changed', message: error.message });
    }
  };
  return (
    <section aria-label="Addresses" className="rounded-[28px] bg-white p-5 ring-1 ring-line/70 md:p-6">
      <h2 className="text-xl font-bold">Addresses</h2>
      <p className="mt-1 text-sm text-muted">Everything in your cart goes to your default address, unless you change it at checkout.</p>
      {customer.addresses?.length ? (
        <ul className="mt-4 grid gap-3 sm:grid-cols-2">
          {customer.addresses.map((a) => (
            <li key={a.id} className="rounded-2xl bg-cream p-4">
              <p className="flex items-center gap-2 font-semibold">
                <MapPin className="size-4 text-brand-700" aria-hidden="true" /> {a.label}
                {a.default ? <span className="rounded-full bg-white px-2 py-0.5 text-[11px] text-muted">Default</span> : null}
              </p>
              <p className="mt-1 text-sm">{a.recipient}</p>
              <p className="text-sm text-muted">{a.line}</p>
              <p className="break-words text-sm text-muted">{[a.phone, a.email].filter(Boolean).join(' · ')}</p>
              {a.default ? null : (
                <button type="button" onClick={() => makeDefault(a)} aria-label={`Make default, ${a.recipient}, ${a.line}`} className="-mb-2 mt-1 min-h-11 text-sm font-semibold text-brand-700 hover:text-brand-900">Make default</button>
              )}
            </li>
          ))}
        </ul>
      ) : (
        <p className="mt-2 text-sm text-muted">No saved addresses yet. Add one to check out faster.</p>
      )}
      {adding ? (
        <AddressForm
          onCancel={() => setAdding(false)}
          onSaved={async () => {
            await refreshCustomer();
            setAdding(false);
            notify({ kind: 'success', title: 'Address saved' });
          }}
        />
      ) : (
        <Button variant="soft" size="sm" className="mt-4" onClick={() => setAdding(true)}>
          <Plus className="size-4" aria-hidden="true" /> Add address
        </Button>
      )}
    </section>
  );
}

function Details() {
  const { customer, refreshCustomer, notify } = useShop();
  const [values, setValues] = useState({ name: customer.name, phone: customer.phone ?? '', news: Boolean(customer.news) });
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const save = async (e) => {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    try {
      const { news, ...details } = values;
      await api('/account', { method: 'PATCH', body: details });
      if (news !== Boolean(customer.news)) await api('/account/news', { method: 'PUT', body: { news } });
      await refreshCustomer();
      notify({ kind: 'success', title: 'Details saved' });
    } catch (error) {
      setErrors(error.errors ?? {});
      notify({ kind: 'error', title: 'Couldn’t save', message: error.message });
    } finally {
      setBusy(false);
    }
  };
  return (
    <form onSubmit={save} className="rounded-[28px] bg-white p-5 ring-1 ring-line/70 md:p-6" noValidate>
      <h2 className="text-xl font-bold">Account details</h2>
      <div className="mt-5 grid gap-4 sm:grid-cols-2">
        <Field label="Full name" autoComplete="name" value={values.name} onChange={(e) => setValues((v) => ({ ...v, name: e.target.value }))} error={errors.name} />
        <Field label="Mobile number" type="tel" autoComplete="tel" value={values.phone} onChange={(e) => setValues((v) => ({ ...v, phone: e.target.value }))} error={errors.phone} />
        <Field label="Email" type="email" value={customer.email} disabled hint="Contact us to change your email." inputClassName="bg-cream text-muted" />
      </div>
      <NewsCheckbox checked={values.news} onChange={(news) => setValues((v) => ({ ...v, news }))} className="mt-4" />
      <Button type="submit" className="mt-4" loading={busy}>Save changes</Button>
    </form>
  );
}

function Password() {
  const { notify } = useShop();
  const empty = { current_password: '', password: '', password_confirmation: '' };
  const [values, setValues] = useState(empty);
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const bind = (name) => ({ value: values[name], onChange: (e) => setValues((v) => ({ ...v, [name]: e.target.value })), error: errors[name] });
  const save = async (e) => {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    try {
      await api('/account/password', { method: 'PUT', body: values });
      setValues(empty);
      notify({ kind: 'success', title: 'Password changed' });
    } catch (error) {
      setErrors(error.errors ?? {});
      if (!Object.keys(error.errors ?? {}).length) notify({ kind: 'error', title: 'Couldn’t change password', message: error.message });
    } finally {
      setBusy(false);
    }
  };
  return (
    <form onSubmit={save} className="rounded-[28px] bg-white p-5 ring-1 ring-line/70 md:p-6" noValidate>
      <h2 className="text-xl font-bold">Change password</h2>
      <div className="mt-5 grid max-w-md gap-4">
        <Field label="Current password" type="password" autoComplete="current-password" {...bind('current_password')} />
        <Field label="New password" type="password" autoComplete="new-password" hint="At least 10 characters, with letters and numbers." {...bind('password')} />
        <Field label="Confirm new password" type="password" autoComplete="new-password" {...bind('password_confirmation')} />
      </div>
      <Button type="submit" className="mt-6" loading={busy}>Update password</Button>
    </form>
  );
}
