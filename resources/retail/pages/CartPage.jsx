import { useEffect, useRef, useState } from 'react';
import { EllipsisVertical, Lock, ShieldCheck, ShoppingBag, Trash2 } from 'lucide-react';
import { ProductImage } from '../components/ProductImage';
import { PageHeader } from '../components/PageHeader';
import { Button, EmptyState, Stepper } from '../components/ui';
import { optionText } from '../lib/catalog';
import { money, plural } from '../lib/format';
import { go, href } from '../lib/route';
import { useShop } from '../lib/shop';
import { useBasket } from '../lib/useBasket';
import { EarnPoints, LineDeal } from '../../shared/Deals';

/** The fee when the cart alone decides it; null when the address or another rule can still make it free. */
function deliveryEstimate(shop, subtotal) {
  if (!shop?.deliveryFee || subtotal <= 0) return 0;
  if (shop.freeDeliveryOver && subtotal >= shop.freeDeliveryOver) return 0;
  return shop.feeDependsOnAddress ? null : shop.deliveryFee;
}

export function CartPage() {
  const { cart, cartCount, cartSubtotal, setQuantity, removeFromCart, clearCart, customer, shop } = useShop();
  const basket = useBasket(cart, Boolean(shop?.deals?.length || shop?.points?.earn));
  const deals = basket?.amount ?? 0;
  const goods = cartSubtotal - deals;
  const delivery = deliveryEstimate(shop, goods);
  const toFree = shop?.freeDeliveryOver ? shop.freeDeliveryOver - goods : 0;
  const canCheckOut = customer || shop?.guestPaymentMethods?.length > 0;
  const checkout = () => go(canCheckOut ? 'checkout' : 'login', null, canCheckOut ? null : { next: 'checkout' });

  return (
    <div className="pb-10">
      <PageHeader page="cart" compact width="max-w-6xl px-5 md:px-6" title="My Cart" subtitle={plural(cartCount, 'item')} right={<CartMenu disabled={!cart.length} onEmpty={clearCart} />}>
        {cart.length ? (
          <button type="button" onClick={clearCart} className="hidden h-11 items-center gap-2 rounded-xl bg-white px-4 text-sm font-semibold text-ink transition hover:bg-brand-50 md:inline-flex">
            <Trash2 className="size-4" aria-hidden="true" /> Empty cart
          </button>
        ) : null}
      </PageHeader>
      <div className="mx-auto max-w-6xl px-5 md:px-6 md:pt-8">
        {cart.length === 0 ? (
          <EmptyState title="Your cart is empty" message="Find something you love and it will appear here." action={<Button onClick={() => go('shop')}>Start shopping</Button>} />
        ) : (
          <div className="grid gap-2 md:gap-8 lg:grid-cols-[1fr_380px] lg:items-start">
            <ul className="divide-y divide-line md:rounded-3xl md:bg-white md:px-6 md:ring-1 md:ring-line/70">
              {cart.map((line) => {
                const priced = basket?.lines.find((l) => l.productId === line.variantId);
                const hint = basket?.hints.find((h) => h.productIds.at(-1) === line.variantId);
                const link = href('product', line.product.id, { v: line.variantId });
                return (
                  <li key={line.variantId} className="flex gap-4 py-4 md:py-5">
                    <a href={link} className="size-[88px] shrink-0 overflow-hidden rounded-xl bg-sand md:size-28">
                      <ProductImage src={line.product.images[0]} alt="" name={line.product.name} category={line.product.category} />
                    </a>
                    <div className="flex min-w-0 flex-1 flex-col">
                      <div className="flex items-start justify-between gap-2">
                        <div className="min-w-0">
                          <a href={link} className="line-clamp-2 text-[15px] font-semibold leading-snug hover:text-brand-800">
                            {line.product.name}
                          </a>
                          <p className="mt-0.5 truncate text-[13px] text-muted">{optionText(line.variant.options) || line.product.category}</p>
                        </div>
                        <button type="button" onClick={() => removeFromCart(line.variantId)} aria-label={`Remove ${line.product.name}`} className="-mr-2 -mt-1.5 grid size-9 shrink-0 place-items-center rounded-full text-ink/60 hover:bg-red-50 hover:text-red-600">
                          <Trash2 className="size-[18px]" aria-hidden="true" />
                        </button>
                      </div>
                      <p className="mt-1 text-[15px] font-bold text-brand-700 tabular-nums">{money(line.variant.price)}</p>
                      <LineDeal deal={priced?.deal} amount={priced?.dealAmount} hint={hint} money={money} className="mt-1" />
                      <div className="mt-2 flex items-center justify-between gap-2">
                        <Stepper size="sm" value={line.quantity} max={Math.max(1, line.variant.stock)} onChange={(q) => setQuantity(line.variantId, q)} label={`Quantity of ${line.product.name}`} />
                        {line.quantity > 1 ? <span className="text-[13px] text-muted tabular-nums">{money(line.total)}</span> : null}
                      </div>
                    </div>
                  </li>
                );
              })}
            </ul>

            <aside className="border-t border-line pt-5 md:rounded-3xl md:border-0 md:bg-white md:p-6 md:ring-1 md:ring-line/70 lg:sticky lg:top-28" aria-labelledby="summary">
              <h2 id="summary" className="text-[17px] font-bold">Order Summary</h2>
              {toFree > 0 ? (
                <div className="mt-3 rounded-xl bg-brand-50 p-3">
                  <p className="text-[13px] text-brand-900">
                    Add <strong>{money(toFree)}</strong> more for free delivery
                  </p>
                  <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-white">
                    <div className="h-full rounded-full bg-brand-600 transition-all" style={{ width: `${Math.min(100, (goods / shop.freeDeliveryOver) * 100)}%` }} />
                  </div>
                </div>
              ) : null}
              <dl className="mt-4 space-y-3 text-[15px]">
                <div className="flex justify-between">
                  <dt>Subtotal</dt>
                  <dd className="tabular-nums">{money(cartSubtotal)}</dd>
                </div>
                {deals ? (
                  <div className="flex justify-between">
                    <dt>Promotions</dt>
                    <dd className="font-semibold text-red-600 tabular-nums">− {money(deals)}</dd>
                  </div>
                ) : null}
                <div className="flex justify-between">
                  <dt>Shipping</dt>
                  <dd className={delivery === null ? 'text-sm text-muted' : 'tabular-nums'}>{delivery === null ? `${money(shop.deliveryFee)} or free, at checkout` : delivery ? money(delivery) : 'Free'}</dd>
                </div>
                <div className="flex justify-between">
                  <dt>Discount</dt>
                  <dd className="text-sm text-muted">{shop?.promo ? `Code ${shop.promo.code} at checkout` : 'Codes at checkout'}</dd>
                </div>
                <div className="flex justify-between border-t border-line pt-4 text-[17px]">
                  <dt className="font-bold">{delivery === null ? 'Total before shipping' : 'Total'}</dt>
                  <dd className="font-bold tabular-nums">{money(goods + delivery)}</dd>
                </div>
              </dl>
              <p className="mt-1.5 text-xs text-muted">
                {shop?.pricesIncludeGst ? 'Includes GST. ' : ''}{delivery === null ? `${shop.freeDelivery}. ` : ''}Pick-up from our store is free.
              </p>
              <EarnPoints points={basket?.earns} guest={!customer} className="mt-2" />
              <Button size="lg" className="mt-5 w-full" onClick={checkout}>
                <Lock className="size-[18px]" aria-hidden="true" />
                {canCheckOut ? 'Checkout' : 'Sign in to checkout'}
              </Button>
              {!customer && canCheckOut ? <p className="mt-3 text-center text-sm text-muted">No account needed. <a href="#login?next=checkout" className="inline-block py-1 font-semibold text-brand-700 hover:text-brand-900">Sign in</a> if you have one.</p> : null}
              <p className="mt-3 flex items-center justify-center gap-1.5 text-[13px] text-muted">
                <ShieldCheck className="size-4" aria-hidden="true" /> Secure checkout
              </p>
            </aside>
          </div>
        )}
      </div>
    </div>
  );
}

function CartMenu({ disabled, onEmpty }) {
  const [open, setOpen] = useState(false);
  const box = useRef(null);

  useEffect(() => {
    if (!open) return undefined;
    const close = (event) => {
      if (event.type === 'keydown' ? event.key === 'Escape' : !box.current?.contains(event.target)) setOpen(false);
    };
    document.addEventListener('pointerdown', close);
    document.addEventListener('keydown', close);
    return () => {
      document.removeEventListener('pointerdown', close);
      document.removeEventListener('keydown', close);
    };
  }, [open]);

  return (
    <div ref={box} className="relative">
      <button type="button" onClick={() => setOpen((v) => !v)} aria-label="Cart options" aria-expanded={open} aria-haspopup="menu" className="grid size-11 place-items-center rounded-full text-ink hover:bg-sand">
        <EllipsisVertical className="size-[22px]" aria-hidden="true" />
      </button>
      {open ? (
        <div role="menu" className="absolute right-0 top-12 z-40 w-48 overflow-hidden rounded-2xl bg-white py-1.5 shadow-float ring-1 ring-line anim-sheet">
          <a role="menuitem" href="#shop" className="flex items-center gap-3 px-4 py-2.5 text-sm font-medium hover:bg-sand">
            <ShoppingBag className="size-4 text-muted" aria-hidden="true" /> Continue shopping
          </a>
          <button
            role="menuitem"
            type="button"
            disabled={disabled}
            onClick={() => {
              setOpen(false);
              onEmpty();
            }}
            className="flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm font-medium text-red-600 hover:bg-red-50 disabled:opacity-40"
          >
            <Trash2 className="size-4" aria-hidden="true" /> Empty cart
          </button>
        </div>
      ) : null}
    </div>
  );
}
