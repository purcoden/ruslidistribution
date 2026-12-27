import React from 'react';
import { ArrowLeft, FileText, Package, Printer } from 'lucide-react';
import { OrderProgress } from '../../shared/OrderProgress';
import { OrderRefunds } from '../../shared/Refunds';
import { api } from '../lib/api';
import { useShop } from '../lib/shop';
import { Order, Product } from '../types/distributor';
import { formatCurrency } from '../utils/wholesale';
import { OrderTotals } from './OrderTotals';
import { PageHeader } from './PageHeader';
import { PayUpfront } from './PayUpfront';
import { ReceiptDestinations } from './ReceiptDestinations';
import { SnackArtwork } from './SnackArtwork';

interface OrderDetailViewProps {
  order: Order | null;
  loading: boolean;
  products: Product[];
  onSelectProduct: (product: Product) => void;
  onOpenReceipt: (order: Order) => void;
  onBack: () => void;
}

const CARD = 'rounded-[24px] bg-white p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] sm:p-6';
const BUTTON = 'inline-flex min-h-11 items-center gap-2 rounded-xl border border-line bg-white px-4 py-2 text-sm font-semibold text-ink hover:bg-brand-50';

/** One order: where it is, what is in it and what it cost. */
export const OrderDetailView: React.FC<OrderDetailViewProps> = ({ order, loading, products, onSelectProduct, onOpenReceipt, onBack }) => (
  <>
    <PageHeader
      page="orders"
      compact
      width="max-w-5xl px-4 sm:px-6"
      title={order?.orderNumber ?? 'My order'}
      subtitle={order ? `Placed ${new Date(order.createdAt).toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' })}` : undefined}
      onBack={onBack}
      backLabel="Back to my orders"
    />
    <div className="mx-auto max-w-5xl space-y-4 px-4 pb-24 pt-5 sm:px-6 md:py-8">
      <button type="button" onClick={onBack} className="hidden min-h-11 items-center gap-2 text-sm font-semibold text-brand-700 hover:text-brand-900 md:inline-flex">
        <ArrowLeft className="size-4" aria-hidden="true" /> My orders
      </button>

      {order ? (
        <Details order={order} products={products} onSelectProduct={onSelectProduct} onOpenReceipt={onOpenReceipt} />
      ) : loading ? (
        <p role="status" className="py-16 text-center text-sm text-muted">Loading your order…</p>
      ) : (
        <div className={`${CARD} py-12 text-center`}>
          <Package className="mx-auto size-8 text-brand-600" aria-hidden="true" />
          <p className="mt-3 font-semibold text-ink">We can’t find this order</p>
          <p className="mt-1 text-sm text-muted">It may belong to another account.</p>
        </div>
      )}
    </div>
  </>
);

const Details: React.FC<Pick<OrderDetailViewProps, 'products' | 'onSelectProduct' | 'onOpenReceipt'> & { order: Order }> = ({ order, products, onSelectProduct, onOpenReceipt }) => {
  const shop = useShop();
  const several = (order.destinations?.length ?? 0) > 1;

  return (
    <>
      <section aria-label="Order progress" className={CARD}>
        {order.progress ? <OrderProgress progress={order.progress} photos={order.photos} /> : <p className="font-semibold text-ink">{order.status}</p>}
      </section>

      {order.payment && <PayUpfront order={order} />}

      <div className="grid grid-cols-[minmax(0,1fr)] gap-4 md:grid-cols-[minmax(0,1fr)_320px] md:items-start">
        <div className="space-y-4">
        <section aria-labelledby="order-items" className={CARD}>
          <h2 id="order-items" className="font-display text-lg font-bold text-ink">Items</h2>
          {several ? (
            <div className="mt-3"><ReceiptDestinations order={order} /></div>
          ) : (
            <ul className="mt-2 divide-y divide-line">
              {order.items.map((item) => {
                const product = products.find((p) => p.id === item.productId);
                return (
                  <li key={`${item.productId}-${item.unit}`} className="flex items-center gap-4 py-3">
                    <span className="size-16 shrink-0">
                      {product ? (
                        <SnackArtwork style={product.packagingStyle} accentColor={product.accentColor} secondaryColor={product.secondaryColor} brand={product.brand} weightLabel={product.netWeight} imageSrc={product.image} altText="" className="size-16" />
                      ) : (
                        <span className="grid size-16 place-items-center rounded-xl bg-brand-50 text-brand-600"><Package className="size-6" aria-hidden="true" /></span>
                      )}
                    </span>
                    <span className="min-w-0 flex-1 text-sm">
                      {product ? (
                        <button type="button" onClick={() => onSelectProduct(product)} className="text-left font-semibold text-ink hover:text-brand-700">{item.name}</button>
                      ) : (
                        <span className="font-semibold text-ink">{item.name}</span>
                      )}
                      <span className="block text-[13px] text-muted tabular-nums">{item.quantity} {item.unitName ?? item.unit} × {formatCurrency(item.unitPrice)}</span>
                    </span>
                    <span className="text-sm font-semibold tabular-nums text-ink">{formatCurrency(item.lineTotal)}</span>
                  </li>
                );
              })}
            </ul>
          )}
        </section>
        <OrderRefunds orderId={order.id} progress={order.status} policy={shop?.refunds ?? null} api={api} money={formatCurrency} className={CARD} titleClass="font-display text-lg font-bold text-ink" />
        </div>

        <section aria-labelledby="order-summary" className={CARD}>
          <h2 id="order-summary" className="mb-3 font-display text-lg font-bold text-ink">Summary</h2>
          <OrderTotals order={order} />
          <dl className="mt-4 space-y-3 border-t border-line pt-4 text-sm">
            <div><dt className="text-muted">{order.deliveryMethod}</dt><dd className="font-medium text-ink">{several ? `${order.destinations!.length} addresses` : order.deliveryAddress || 'No address yet'}</dd></div>
            <div><dt className="text-muted">Payment</dt><dd className="font-medium text-ink">{order.paymentMethod}</dd></div>
            {order.customerReference && <div><dt className="text-muted">Your reference</dt><dd className="font-medium text-ink">{order.customerReference}</dd></div>}
          </dl>
          <div className="mt-4 flex flex-wrap gap-2">
            {order.invoices.map((invoice) => (
              <a key={invoice.number} href={invoice.url} target="_blank" rel="noopener" className={BUTTON}><FileText className="size-4" aria-hidden="true" /> Invoice {invoice.number}</a>
            ))}
            <button type="button" onClick={() => onOpenReceipt(order)} className={BUTTON}><Printer className="size-4" aria-hidden="true" /> Order summary</button>
          </div>
        </section>
      </div>
    </>
  );
};
