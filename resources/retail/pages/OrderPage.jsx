import { useEffect } from 'react';
import { FileText, Package } from 'lucide-react';
import { OrderDestinations } from '../components/OrderDestinations';
import { PageHeader } from '../components/PageHeader';
import { ProductImage } from '../components/ProductImage';
import { Button, EmptyState, Spinner } from '../components/ui';
import { api } from '../lib/api';
import { money, shortDate } from '../lib/format';
import { OrderStatus, useOrders } from '../lib/orders';
import { go, href } from '../lib/route';
import { useShop } from '../lib/shop';
import { OrderProgress } from '../../shared/OrderProgress';
import { PayOptions } from '../../shared/PayOptions';
import { OrderRefunds } from '../../shared/Refunds';

const CARD = 'rounded-[24px] bg-white p-5 ring-1 ring-line/70 md:p-6';

/** One order: where it is, what is in it and what it cost. */
export function OrderPage({ id }) {
  const { customer, booted } = useShop();

  useEffect(() => {
    if (booted && !customer) go('login', null, { next: `order-${id}` });
  }, [booted, customer, id]);

  return customer ? <Order id={id} /> : null;
}

function Order({ id }) {
  const { orders, error } = useOrders(id);
  const order = orders?.find((o) => o.id === id);

  return (
    <div className="pb-10">
      <PageHeader page="account" compact width="max-w-4xl px-4 md:px-6" title={order?.orderNumber ?? 'My order'} subtitle={order ? `Placed ${shortDate(order.createdAt)}` : null} fallback="account" />
      <div className="mx-auto max-w-4xl space-y-4 px-4 pt-5 md:px-6 md:pt-8">
        <a href={href('account', 'orders')} className="hidden min-h-11 w-fit items-center text-sm font-semibold text-brand-700 hover:text-brand-900 md:flex">← My orders</a>
        {error ? <p className="rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p> : null}
        {!orders && !error ? <Spinner label="Loading your order" /> : null}
        {orders && !order ? <EmptyState icon={Package} title="We can’t find this order" message="It may belong to another account." action={<Button onClick={() => go('account', 'orders')}>My orders</Button>} /> : null}
        {order ? <Details order={order} /> : null}
      </div>
    </div>
  );
}

function Details({ order }) {
  const { variants, shop } = useShop();
  const several = order.destinations.length > 1;
  const totals = [
    ['Items', money(order.subtotal)],
    order.dealsAmount ? ['Promotions', `− ${money(order.dealsAmount)}`] : null,
    order.discountAmount ? [`Discount${order.promoCode ? ` (${order.promoCode})` : ''}`, `− ${money(order.discountAmount)}`] : null,
    order.pointsAmount ? [`${order.pointsUsed} points`, `− ${money(order.pointsAmount)}`] : null,
    order.shippingFee ? ['Delivery', money(order.shippingFee)] : null,
  ].filter(Boolean);

  return (
    <>
      <section aria-label="Order progress" className={CARD}>
        {order.progress ? <OrderProgress progress={order.progress} photos={order.photos} /> : <OrderStatus order={order} />}
      </section>

      <div className="grid grid-cols-[minmax(0,1fr)] gap-4 md:grid-cols-[minmax(0,1fr)_300px] md:items-start">
        <div className="space-y-4">
        <section aria-labelledby="order-items" className={CARD}>
          <h2 id="order-items" className="text-lg font-bold">Items</h2>
          {several ? (
            <div className="mt-4"><OrderDestinations order={order} money={money} /></div>
          ) : (
            <ul className="mt-2 divide-y divide-line">
              {order.items.map((item) => {
                const found = variants.get(item.productId);
                return (
                  <li key={`${item.productId}-${item.unit}`} className="flex items-center gap-4 py-3">
                    <span className="size-16 shrink-0 overflow-hidden rounded-xl bg-sand">
                      <ProductImage src={found?.variant.images[0]} name={item.name} category={found?.product.category} />
                    </span>
                    <span className="min-w-0 flex-1">
                      {found ? <a href={href('product', found.product.id, { v: item.productId })} className="font-semibold hover:text-brand-700">{item.name}</a> : <span className="font-semibold">{item.name}</span>}
                      <span className="block text-[13px] text-muted">{item.quantity} × {money(item.unitPrice)}</span>
                    </span>
                    <span className="font-semibold tabular-nums">{money(item.lineTotal)}</span>
                  </li>
                );
              })}
            </ul>
          )}
        </section>
        <OrderRefunds orderId={order.id} progress={order.status} policy={shop?.refunds} api={api} money={money} className={CARD} />
        </div>

        <section aria-labelledby="order-summary" className={`${CARD} text-sm`}>
          <h2 id="order-summary" className="text-lg font-bold">Summary</h2>
          <dl className="mt-3 space-y-2">
            {totals.map(([label, value]) => (
              <div key={label} className="flex justify-between gap-4">
                <dt className="text-muted">{label}</dt>
                <dd className="tabular-nums">{value}</dd>
              </div>
            ))}
            <div className="flex items-baseline justify-between gap-4 border-t border-line pt-3">
              <dt className="font-semibold">Total</dt>
              <dd className="text-xl font-bold tabular-nums">{money(order.grandTotal)}</dd>
            </div>
          </dl>
          <dl className="mt-4 space-y-3 border-t border-line pt-4">
            <div><dt className="text-muted">{order.deliveryMethod}</dt><dd className="font-medium">{several ? `${order.destinations.length} addresses` : order.deliveryAddress || 'No address yet'}</dd></div>
            <div><dt className="text-muted">Payment</dt><dd className="font-medium">{order.paymentMethod}</dd></div>
          </dl>
          {order.payment ? (
            <div className="mt-4 rounded-2xl bg-cream p-4">
              <p className="flex justify-between gap-4 font-semibold"><span>To pay</span><span className="tabular-nums">{money(order.payment.amount)}</span></p>
              {order.payment.details.length ? (
                <dl className="mt-2 space-y-1">
                  {[...order.payment.details, { label: 'Reference', value: order.orderNumber }].map((d) => (
                    <div key={d.label} className="flex justify-between gap-4"><dt className="text-muted">{d.label}</dt><dd className="break-all text-right font-medium">{d.value}</dd></div>
                  ))}
                </dl>
              ) : order.payment.options?.length ? null : <p className="mt-1 text-muted">We’ll contact you with our bank details.</p>}
              <PayOptions order={order} className="mt-3" />
            </div>
          ) : null}
          {order.invoices.map((inv) => (
            <a key={inv.number} href={inv.url} target="_blank" rel="noopener" className="mt-4 flex min-h-11 items-center gap-2 rounded-full px-4 py-2 font-semibold ring-1 ring-line hover:ring-brand-300">
              <FileText className="size-4 shrink-0 text-brand-700" aria-hidden="true" />
              <span className="min-w-0">Invoice {inv.number}{inv.balance > 0 ? <span className="block text-xs font-normal text-muted">{money(inv.balance)} to pay</span> : null}</span>
            </a>
          ))}
        </section>
      </div>
    </>
  );
}
