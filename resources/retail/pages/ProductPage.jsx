import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { ArrowLeft, Check, Heart, MoveDiagonal, MoveVertical, PackageCheck, ShoppingCart, Star, Store, Truck, Weight } from 'lucide-react';
import { ProductGrid } from '../components/ProductCard';
import { Gallery } from '../components/Gallery';
import { ReviewSheet } from '../components/ReviewForm';
import { ReviewCard, Stars } from '../components/Reviews';
import { Button, EmptyState, IconButton, Price, Stepper } from '../components/ui';
import { api } from '../lib/api';
import { colourOf, isColourOption } from '../lib/catalog';
import { money, shortDate } from '../lib/format';
import { back, go } from '../lib/route';
import { useShop } from '../lib/shop';
import { brand } from '../lib/brand';

export function ProductPage({ id, query }) {
  const { products, booted } = useShop();
  const product = products.find((p) => p.id === id) ?? products.find((p) => p.variants.some((v) => v.id === id));
  if (!product) {
    return booted ? <EmptyState title="This product isn’t available" message="It may have sold out or been taken off the shop." action={<Button onClick={() => go('shop')}>{brand.browse}</Button>} /> : null;
  }
  return <ProductDetail key={product.id} product={product} initialVariant={query.v} reviewRequested={query.review === '1'} />;
}

function optionGroups(variants) {
  const groups = new Map();
  for (const variant of variants) {
    for (const [name, value] of Object.entries(variant.options)) {
      if (!groups.has(name)) groups.set(name, []);
      if (!groups.get(name).includes(value)) groups.get(name).push(value);
    }
  }
  return [...groups.entries()].map(([name, values]) => ({ name, values, colour: isColourOption(name) }));
}

function ProductDetail({ product, initialVariant, reviewRequested }) {
  const { addToCart, isFavourite, toggleFavourite, products, cart, shop } = useShop();
  const groups = useMemo(() => optionGroups(product.variants), [product]);
  const [variant, setVariant] = useState(() => product.variants.find((v) => v.id === initialVariant) ?? product.variants.find((v) => v.stock > 0) ?? product.variants[0]);
  const [quantity, setQuantity] = useState(1);
  const saved = isFavourite(product);
  const inCart = cart.find((line) => line.variantId === variant.id)?.quantity ?? 0;
  const room = Math.max(0, variant.stock - inCart);

  useEffect(() => setQuantity((q) => Math.max(1, Math.min(q, room || 1))), [room]);

  const choose = (name, value) => {
    const wanted = { ...variant.options, [name]: value };
    const score = (v) => Object.entries(wanted).filter(([k, val]) => v.options[k] === val).length + (v.stock > 0 ? 0.5 : 0);
    const next = product.variants.filter((v) => v.options[name] === value).sort((a, b) => score(b) - score(a))[0];
    if (next) setVariant(next);
  };

  const available = (name, value) => product.variants.some((v) => v.options[name] === value && v.stock > 0);

  const add = () => {
    if (addToCart(variant.id, quantity)) setQuantity(1);
  };

  const dims = variant.dimensions ?? {};
  const related = products.filter((p) => p.category === product.category && p.id !== product.id).slice(0, 5);

  return (
    <div className="pb-8 md:pb-12">
      <div className="mx-auto max-w-7xl md:grid md:grid-cols-2 md:gap-12 md:px-6 md:pt-10 lg:gap-16">
        <Gallery
          images={product.images}
          product={product}
          overlay={
            <div className="pointer-events-none absolute inset-x-0 top-0 flex items-center justify-between px-4 pt-[max(env(safe-area-inset-top),14px)] md:hidden">
              <IconButton label="Back" onClick={() => back('shop')} className="pointer-events-auto ring-0 shadow-sm">
                <ArrowLeft className="size-5" aria-hidden="true" />
              </IconButton>
              <IconButton label={saved ? 'Remove from wishlist' : 'Save to wishlist'} aria-pressed={saved} onClick={() => toggleFavourite(product)} className={`pointer-events-auto ring-0 shadow-sm ${saved ? 'text-brand-700' : ''}`}>
                <Heart className={`size-5 ${saved ? 'fill-current' : ''}`} aria-hidden="true" />
              </IconButton>
            </div>
          }
        />

        {/* Details */}
        <div className="relative -mt-6 rounded-t-[28px] bg-white px-5 pb-6 pt-6 shadow-[0_-8px_24px_-16px_rgb(var(--ink-rgb)/0.25)] md:mt-0 md:rounded-[32px] md:p-10 md:shadow-none md:ring-1 md:ring-line/70">
          <nav aria-label="Breadcrumb" className="hidden text-sm text-muted md:block">
            <a href="#shop" className="hover:text-ink">Shop</a> <span aria-hidden="true">/</span>{' '}
            <a href={`#shop?c=${encodeURIComponent(product.category)}`} className="hover:text-ink">{product.category}</a>
          </nav>
          <div className="flex items-start justify-between gap-4 md:mt-3">
            <div>
              <h1 className="text-[22px] font-bold leading-tight tracking-tight md:text-4xl">{product.name}</h1>
            </div>
            <div className="hidden md:block">
              <IconButton label={saved ? 'Remove from wishlist' : 'Save to wishlist'} aria-pressed={saved} onClick={() => toggleFavourite(product)} className={`${saved ? 'text-brand-600' : ''}`}>
              <Heart className={`size-5 ${saved ? 'fill-current' : ''}`} aria-hidden="true" />
            </IconButton>
            </div>
          </div>
          <div className="mt-2 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 md:justify-start">
            <Price value={variant.price} list={variant.listPrice} size="lg" />
            <StockNote stock={variant.stock} />
          </div>
          {variant.listPrice > variant.price + 0.004 ? (
            <p className="mt-2 inline-flex flex-wrap items-center gap-2 text-sm">
              <span className="rounded-full bg-accent px-2.5 py-0.5 text-xs font-bold text-white">{product.sale ? `−${Math.round(product.sale.percent)}%` : 'Sale'}</span>
              <span className="font-semibold text-accent">You save {money(variant.listPrice - variant.price)}</span>
              {product.sale?.endsOn ? <span className="text-muted">· Sale ends {shortDate(product.sale.endsOn)}</span> : null}
            </p>
          ) : null}
          {product.rating?.count ? (
            <a href="#reviews" onClick={(e) => { e.preventDefault(); document.getElementById('reviews')?.scrollIntoView({ behavior: 'smooth' }); }} className="mt-2 inline-flex items-center gap-2 text-sm hover:text-brand-700">
              <Stars rating={product.rating.average ?? 0} className="size-4" />
              <span className="font-semibold">{product.rating.average ?? '–'}</span>
              <span className="text-muted underline-offset-2 hover:underline">{product.rating.count} {product.rating.count === 1 ? 'review' : 'reviews'}</span>
            </a>
          ) : null}
          {variant.unitPrice || shop?.pricesIncludeGst ? (
            <p className="mt-1 text-xs text-muted">{[variant.size, variant.unitPrice, shop?.pricesIncludeGst ? 'Price includes GST' : null].filter(Boolean).join(' · ')}</p>
          ) : null}

          {groups.map((group) => (
            <fieldset key={group.name} className="mt-5">
              <legend className="text-[15px] font-bold">
                {group.name} <span className="font-normal text-muted">· {variant.options[group.name]}</span>
              </legend>
              <div className="mt-3 flex flex-wrap gap-2">
                {group.values.map((value) => {
                  const active = variant.options[group.name] === value;
                  const hex = group.colour ? colourOf(value) : null;
                  const soldOut = !available(group.name, value);
                  return hex ? (
                    <button key={value} type="button" onClick={() => choose(group.name, value)} aria-pressed={active} aria-label={`${value}${soldOut ? ', out of stock' : ''}`} title={value} className={`relative grid size-10 place-items-center rounded-full ring-2 transition ${active ? 'ring-brand-700' : 'ring-transparent hover:ring-line'}`}>
                      <span className={`size-8 rounded-full ring-1 ring-black/10 ${soldOut ? 'opacity-40' : ''}`} style={{ background: hex }} />
                      {active ? <Check className={`absolute size-4 ${['#FAFAF7', '#F4EEDF', '#EFE4CF', '#E3D9C6', '#D4BC9C', '#D8C3A0', '#C9CACB'].includes(hex) ? 'text-ink' : 'text-white'}`} aria-hidden="true" /> : null}
                    </button>
                  ) : (
                    <button key={value} type="button" onClick={() => choose(group.name, value)} aria-pressed={active} className={`h-11 rounded-full px-4 text-sm font-semibold transition ${active ? 'bg-ink text-white' : 'bg-cream text-ink ring-1 ring-line hover:ring-brand-300'} ${soldOut ? 'line-through decoration-1 opacity-60' : ''}`}>
                      {value}
                    </button>
                  );
                })}
              </div>
            </fieldset>
          ))}

          {/* Desktop buy box */}
          <div className="mt-8 hidden items-center gap-3 md:flex">
            <Stepper value={quantity} onChange={setQuantity} max={Math.max(1, room)} />
            <Button size="lg" className="flex-1" onClick={add} disabled={room <= 0}>
              <ShoppingCart className="size-5" aria-hidden="true" />
              {variant.stock <= 0 ? 'Out of stock' : room <= 0 ? 'All in your cart' : 'Add to Cart'}
            </Button>
          </div>

          {product.description ? (
            <section className="mt-6">
              <h2 className="text-[15px] font-bold">Description</h2>
              <p className="mt-2 whitespace-pre-line text-[14px] leading-relaxed text-ink/80 md:text-[15px]">{product.description}</p>
            </section>
          ) : null}

          {dims.width || dims.height || dims.depth || variant.weightKg ? (
            <section className="mt-6">
              <h2 className="text-[15px] font-bold">Dimensions</h2>
              <dl className="mt-3 grid grid-cols-3 gap-2">
                {[
                  ['Width', dims.width, WidthIcon, 'cm'],
                  ['Height', dims.height, MoveVertical, 'cm'],
                  ['Depth', dims.depth, MoveDiagonal, 'cm'],
                  ['Weight', variant.weightKg, Weight, 'kg'],
                ]
                  .filter(([, value]) => value)
                  .map(([label, value, Icon, unit]) => (
                    <div key={label} className="flex items-center gap-2.5 py-1">
                      <Icon className="size-[22px] shrink-0 text-ink/70" strokeWidth={1.6} aria-hidden="true" />
                      <div>
                        <dt className="text-xs text-muted">{label}</dt>
                        <dd className="text-[13px] font-semibold tabular-nums">
                          {Number(value).toLocaleString('en-AU')} {unit}
                        </dd>
                      </div>
                    </div>
                  ))}
              </dl>
            </section>
          ) : null}

          {product.origin || product.ingredients || product.allergens ? (
            <section className="mt-6">
              <h2 className="text-[15px] font-bold">Product details</h2>
              <dl className="mt-2 divide-y divide-line text-[14px]">
                {[
                  ['Size', variant.size],
                  ['Origin', product.origin],
                  ['Ingredients', product.ingredients],
                  ['Allergens', product.allergens],
                ]
                  .filter(([, value]) => value)
                  .map(([label, value]) => (
                    <div key={label} className="grid grid-cols-[96px_1fr] gap-3 py-2.5">
                      <dt className="text-muted">{label}</dt>
                      <dd className="leading-relaxed text-ink/85">{value}</dd>
                    </div>
                  ))}
              </dl>
              <p className="mt-2 text-xs text-muted">Always check the label on the product for the latest ingredients and allergens.</p>
            </section>
          ) : null}

          <ul className="mt-7 divide-y divide-line rounded-3xl ring-1 ring-line">
            <li className="flex items-center gap-3 p-4 text-sm">
              <Truck className="size-5 shrink-0 text-brand-700" aria-hidden="true" />
              <span>
                <strong className="font-semibold">Delivery</strong>
                <span className="text-muted"> · {shop?.freeDeliveryOver ? `free over ${money(shop.freeDeliveryOver)}` : shop?.deliveryFee ? `${money(shop.deliveryFee)} per order` : 'cost shown at checkout'}</span>
              </span>
            </li>
            <li className="flex items-center gap-3 p-4 text-sm">
              <Store className="size-5 shrink-0 text-brand-700" aria-hidden="true" />
              <span>
                <strong className="font-semibold">Pick up</strong>
                <span className="text-muted"> · free from our store</span>
              </span>
            </li>
            <li className="flex items-center gap-3 p-4 text-sm">
              <PackageCheck className="size-5 shrink-0 text-brand-700" aria-hidden="true" />
              <span className="text-muted">SKU {variant.sku}</span>
            </li>
          </ul>
        </div>
      </div>

      <ProductReviews product={product} reviewRequested={reviewRequested} />

      {related.length ? (
        <section aria-labelledby="related" className="mx-auto mt-10 max-w-7xl px-4 md:mt-16 md:px-6">
          <h2 id="related" className="mb-4 text-lg font-bold md:text-2xl">You may also like</h2>
          <ProductGrid products={related} preview={5} />
        </section>
      ) : null}

      {/* Phone buy bar */}
      <div className="fixed inset-x-0 bottom-0 z-40 bg-white/95 px-5 pt-3 shadow-[0_-10px_30px_-18px_rgb(var(--ink-rgb)/0.35)] backdrop-blur pb-[max(env(safe-area-inset-bottom),14px)] md:hidden">
        <div className="flex items-center gap-3">
          <Stepper value={quantity} onChange={setQuantity} max={Math.max(1, room)} />
          <Button size="md" className="flex-1" onClick={add} disabled={room <= 0}>
            <ShoppingCart className="size-[18px]" aria-hidden="true" />
            {variant.stock <= 0 ? 'Out of stock' : room <= 0 ? 'All in cart' : 'Add to Cart'}
          </Button>
        </div>
      </div>
    </div>
  );
}

/** Width drawn as a framed span, as in the design (a box with arrows across). */
function WidthIcon(props) {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={props.strokeWidth ?? 2} strokeLinecap="round" strokeLinejoin="round" {...props}>
      <rect x="3" y="5" width="18" height="14" rx="2" />
      <path d="M7 12h10M9 10l-2 2 2 2M15 10l2 2-2 2" />
    </svg>
  );
}

function StockNote({ stock }) {
  if (stock <= 0) return <span className="rounded-full bg-ink/5 px-2.5 py-1 text-xs font-semibold text-muted">Out of stock</span>;
  if (stock <= 3) return <span className="rounded-full bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-800">Only {stock} left</span>;
  return <span className="rounded-full bg-[#EEF3E8] px-2.5 py-1 text-xs font-semibold text-leaf">In stock</span>;
}

/** Published reviews of this product, with a form for signed-in shoppers. */
function ProductReviews({ product, reviewRequested }) {
  const { customer } = useShop();
  const [data, setData] = useState(null);
  const [writing, setWriting] = useState(false);
  const section = useRef(null);
  const close = useCallback(() => setWriting(false), []);

  useEffect(() => {
    let live = true;
    api(`/products/${product.id}/reviews`).then((d) => live && setData(d)).catch(() => live && setData({ reviews: [], count: 0, average: null }));
    return () => { live = false; };
  }, [product.id]);

  useEffect(() => {
    if (!reviewRequested || !customer) return;
    section.current?.scrollIntoView({ block: 'start' });
    setWriting(true);
    window.history.replaceState(null, '', `#product/${product.id}`);
  }, [reviewRequested, customer, product.id]);

  const write = () => (customer ? setWriting(true) : go('login', null, { next: `review-${product.id}` }));
  const reviews = data?.reviews ?? [];

  return (
    <section id="reviews" ref={section} aria-labelledby="reviews-title" className="mx-auto mt-10 max-w-7xl scroll-mt-24 px-4 md:mt-16 md:px-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h2 id="reviews-title" className="text-lg font-bold md:text-2xl">Reviews</h2>
          {data?.count ? (
            <p className="mt-1 flex items-center gap-2 text-sm text-muted">
              <Stars rating={data.average ?? 0} className="size-4" />
              <span><span className="font-semibold text-ink">{data.average ?? '–'}</span> out of 5 · {data.count} {data.count === 1 ? 'review' : 'reviews'}</span>
            </p>
          ) : null}
        </div>
        <button type="button" onClick={write} className="inline-flex h-11 items-center gap-2 rounded-xl bg-white px-5 text-[15px] font-semibold text-ink ring-1 ring-line hover:ring-brand-300">
          <Star className="size-4 text-brand-700" aria-hidden="true" /> {customer ? 'Write a review' : 'Sign in to review'}
        </button>
      </div>
      {reviews.length ? (
        <ul className="mt-5 grid gap-3 sm:grid-cols-2 md:gap-5 lg:grid-cols-4">
          {reviews.map((r) => <li key={r.id} className="flex"><ReviewCard review={r} className="w-full" /></li>)}
        </ul>
      ) : data ? (
        <p className="mt-4 rounded-3xl bg-cream p-6 text-[15px] text-muted">No reviews for this product yet. Bought it? Tell other shoppers how it is.</p>
      ) : null}
      <ReviewSheet open={writing} onClose={close} product={product} />
    </section>
  );
}
