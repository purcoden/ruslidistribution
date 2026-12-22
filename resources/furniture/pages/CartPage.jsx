import { Lock, ShoppingBag, Trash2 } from 'lucide-react';
import { ProductImage } from '../components/ProductImage';
import { Button, EmptyState, PageBar, PageTitle, Stepper } from '../components/ui';
import { optionText } from '../lib/catalog';
import { money, plural } from '../lib/format';
import { go, href } from '../lib/route';
import { useShop } from '../lib/shop';

export function deliveryEstimate(shop, subtotal) {
  if (!shop?.deliveryFee || subtotal <= 0) return 0;
  if (shop.freeDeliveryOver && subtotal >= shop.freeDeliveryOver) return 0;
  return shop.deliveryFee;
}

export function CartPage() {
  const { cart, cartCount, cartSubtotal, setQuantity, removeFromCart, clearCart, customer, shop } = useShop();
  const delivery = deliveryEstimate(shop, cartSubtotal);
  const toFree = shop?.freeDeliveryOver ? shop.freeDeliveryOver - cartSubtotal : 0;

  const menu = cart.length ? (
    <button type="button" onClick={clearCart} aria-label="Empty cart" className="grid size-11 place-items-center rounded-full bg-white text-ink ring-1 ring-line hover:text-red-600">
      <Trash2 className="size-5" aria-hidden="true" />
    </button>
  ) : (
    <span className="size-11" aria-hidden="true" />
  );

  return (
    <div className="pb-10">
      <PageBar title="My Cart" subtitle={plural(cartCount, 'item')} right={menu} />
      <div className="mx-auto max-w-6xl px-4 md:px-6">
        <PageTitle title="My Cart" subtitle={plural(cartCount, 'item')}>
          {cart.length ? (
            <Button variant="ghost" size="sm" onClick={clearCart}>
              <Trash2 className="size-4" aria-hidden="true" /> Empty cart
            </Button>
          ) : null}
        </PageTitle>

        {cart.length === 0 ? (
          <EmptyState title="Your cart is empty" message="Find something you love and it will appear here." action={<Button onClick={() => go('shop')}>Start shopping</Button>} />
        ) : (
          <div className="mt-4 grid gap-6 md:mt-0 lg:grid-cols-[1fr_380px] lg:items-start">
            <ul className="divide-y divide-line rounded-[28px] bg-white px-4 ring-1 ring-line/70 md:px-6">
              {cart.map((line) => (
                <li key={line.variantId} className="flex gap-4 py-4 md:py-5">
                  <a href={href('product', line.product.id, { v: line.variantId })} className="size-24 shrink-0 overflow-hidden rounded-2xl bg-sand md:size-28">
                    <ProductImage src={line.product.images[0]} alt="" category={line.product.category} />
                  </a>
                  <div className="flex min-w-0 flex-1 flex-col">
                    <div className="flex items-start justify-between gap-2">
                      <div className="min-w-0">
                        <a href={href('product', line.product.id, { v: line.variantId })} className="line-clamp-2 font-semibold leading-snug hover:text-brand-800">
                          {line.product.name}
                        </a>
                        <p className="mt-0.5 truncate text-[13px] text-muted">{optionText(line.variant.options) || line.product.category}</p>
                      </div>
                      <button type="button" onClick={() => removeFromCart(line.variantId)} aria-label={`Remove ${line.product.name}`} className="-mr-2 -mt-1 grid size-9 shrink-0 place-items-center rounded-full text-muted hover:bg-red-50 hover:text-red-600">
                        <Trash2 className="size-[18px]" aria-hidden="true" />
                      </button>
                    </div>
                    <p className="mt-1 font-bold text-brand-700 tabular-nums">{money(line.variant.price)}</p>
                    <div className="mt-auto flex items-center justify-between gap-2 pt-2">
                      <Stepper size="sm" value={line.quantity} max={Math.max(1, line.variant.stock)} onChange={(q) => setQuantity(line.variantId, q)} label={`Quantity of ${line.product.name}`} />
                      <span className="text-sm font-semibold tabular-nums">{money(line.total)}</span>
                    </div>
                  </div>
                </li>
              ))}
            </ul>

            <aside className="rounded-[28px] bg-white p-5 ring-1 ring-line/70 md:p-6 lg:sticky lg:top-28" aria-labelledby="summary">
              <h2 id="summary" className="text-lg font-bold">Order Summary</h2>
              {toFree > 0 ? (
                <div className="mt-4 rounded-2xl bg-brand-50 p-3.5">
                  <p className="text-sm text-brand-900">
                    Add <strong>{money(toFree)}</strong> more for free delivery
                  </p>
                  <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-white">
                    <div className="h-full rounded-full bg-brand-500 transition-all" style={{ width: `${Math.min(100, (cartSubtotal / shop.freeDeliveryOver) * 100)}%` }} />
                  </div>
                </div>
              ) : null}
              <dl className="mt-4 space-y-3 text-[15px]">
                <div className="flex justify-between">
                  <dt className="text-muted">Subtotal</dt>
                  <dd className="font-semibold tabular-nums">{money(cartSubtotal)}</dd>
                </div>
                <div className="flex justify-between">
                  <dt className="text-muted">Shipping</dt>
                  <dd className="font-semibold tabular-nums">{delivery ? money(delivery) : 'Free'}</dd>
                </div>
                <div className="flex justify-between">
                  <dt className="text-muted">Discount</dt>
                  <dd className="text-muted">Promo codes at checkout</dd>
                </div>
                <div className="flex justify-between border-t border-line pt-4 text-lg">
                  <dt className="font-bold">Total</dt>
                  <dd className="font-bold tabular-nums">{money(cartSubtotal + delivery)}</dd>
                </div>
              </dl>
              <p className="mt-1 text-xs text-muted">
                {shop?.pricesIncludeGst ? 'Includes GST. ' : ''}Shipping shown for delivery; pick-up from our store is free.
              </p>
              <Button size="lg" className="mt-5 w-full" onClick={() => go(customer ? 'checkout' : 'login', null, customer ? null : { next: 'checkout' })}>
                <Lock className="size-[18px]" aria-hidden="true" />
                {customer ? 'Checkout' : 'Sign in to checkout'}
              </Button>
              <a href="#shop" className="mt-3 flex items-center justify-center gap-2 text-sm font-semibold text-muted hover:text-ink">
                <ShoppingBag className="size-4" aria-hidden="true" /> Continue shopping
              </a>
            </aside>
          </div>
        )}
      </div>
    </div>
  );
}
