import { useEffect, useMemo, useRef, useState } from 'react';
import { ArrowLeft, Check, Heart, MoveDiagonal, MoveHorizontal, MoveVertical, PackageCheck, ShoppingBag, Store, Truck, Weight } from 'lucide-react';
import { ProductGrid } from '../components/ProductCard';
import { ProductImage } from '../components/ProductImage';
import { Button, EmptyState, IconButton, Price, Stepper } from '../components/ui';
import { colourOf, isColourOption } from '../lib/catalog';
import { money } from '../lib/format';
import { back, go } from '../lib/route';
import { useShop } from '../lib/shop';

export function ProductPage({ id, query }) {
  const { products, booted } = useShop();
  const product = products.find((p) => p.id === id) ?? products.find((p) => p.variants.some((v) => v.id === id));
  if (!product) {
    return booted ? <EmptyState title="This product isn’t available" message="It may have sold out or been taken off the shop." action={<Button onClick={() => go('shop')}>Browse furniture</Button>} /> : null;
  }
  return <ProductDetail key={product.id} product={product} initialVariant={query.v} />;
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

function ProductDetail({ product, initialVariant }) {
  const { addToCart, isFavourite, toggleFavourite, products, cart, cartCount, shop } = useShop();
  const groups = useMemo(() => optionGroups(product.variants), [product]);
  const [variant, setVariant] = useState(() => product.variants.find((v) => v.id === initialVariant) ?? product.variants.find((v) => v.stock > 0) ?? product.variants[0]);
  const [quantity, setQuantity] = useState(1);
  const [slide, setSlide] = useState(0);
  const gallery = useRef(null);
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

  const images = product.images.length ? product.images : [null];
  const dims = variant.dimensions ?? {};
  const related = products.filter((p) => p.category === product.category && p.id !== product.id).slice(0, 4);

  const scrollTo = (i) => {
    const el = gallery.current;
    if (el) el.scrollTo({ left: i * el.clientWidth, behavior: 'smooth' });
    setSlide(i);
  };

  return (
    <div className="pb-8 md:pb-12">
      <div className="mx-auto max-w-7xl md:grid md:grid-cols-2 md:gap-12 md:px-6 md:pt-10 lg:gap-16">
        {/* Gallery */}
        <div className="relative md:sticky md:top-28 md:self-start">
          <div ref={gallery} onScroll={(e) => setSlide(Math.round(e.currentTarget.scrollLeft / e.currentTarget.clientWidth))} className="no-scrollbar flex aspect-[4/4.2] snap-x snap-mandatory overflow-x-auto bg-sand md:aspect-square md:rounded-[36px]">
            {images.map((src, i) => (
              <div key={src ?? i} className="relative h-full w-full shrink-0 snap-center">
                <ProductImage src={src} alt={i === 0 ? product.name : `${product.name}, photo ${i + 1}`} category={product.category} />
              </div>
            ))}
          </div>
          <div className="absolute inset-x-0 top-0 flex items-center justify-between px-4 pt-[max(env(safe-area-inset-top),14px)] md:hidden">
            <IconButton label="Back" onClick={() => back('shop')} className="ring-0 shadow-sm">
              <ArrowLeft className="size-5" aria-hidden="true" />
            </IconButton>
            <div className="flex gap-2">
              <a href="#cart" aria-label={`Cart, ${cartCount} items`} className="relative grid size-11 place-items-center rounded-full bg-white shadow-sm">
                <ShoppingBag className="size-5" aria-hidden="true" />
                {cartCount ? <span className="absolute -right-0.5 -top-0.5 grid min-w-5 place-items-center rounded-full bg-brand-500 px-1 text-[11px] font-bold leading-5 text-white ring-2 ring-white">{cartCount}</span> : null}
              </a>
              <IconButton label={saved ? 'Remove from wishlist' : 'Save to wishlist'} aria-pressed={saved} onClick={() => toggleFavourite(product)} className={`ring-0 shadow-sm ${saved ? 'text-brand-600' : ''}`}>
                <Heart className={`size-5 ${saved ? 'fill-current' : ''}`} aria-hidden="true" />
              </IconButton>
            </div>
          </div>
          {images.length > 1 ? (
            <>
              <div className="absolute inset-x-0 bottom-12 flex justify-center gap-1.5 md:bottom-5">
                {images.map((_, i) => (
                  <button key={i} type="button" aria-label={`Photo ${i + 1}`} aria-current={slide === i} onClick={() => scrollTo(i)} className={`h-1.5 rounded-full transition-all ${slide === i ? 'w-6 bg-ink' : 'w-1.5 bg-ink/30'}`} />
                ))}
              </div>
              <div className="mt-4 hidden gap-3 md:flex">
                {images.slice(0, 6).map((src, i) => (
                  <button key={src} type="button" onClick={() => scrollTo(i)} aria-label={`Show photo ${i + 1}`} className={`size-20 overflow-hidden rounded-2xl bg-sand ring-2 transition ${slide === i ? 'ring-brand-600' : 'ring-transparent hover:ring-line'}`}>
                    <ProductImage src={src} alt="" category={product.category} />
                  </button>
                ))}
              </div>
            </>
          ) : null}
        </div>

        {/* Details */}
        <div className="relative -mt-8 rounded-t-[32px] bg-white px-5 pb-6 pt-6 md:mt-0 md:rounded-[36px] md:p-10 md:ring-1 md:ring-line/70">
          <nav aria-label="Breadcrumb" className="hidden text-sm text-muted md:block">
            <a href="#shop" className="hover:text-ink">Shop</a> <span aria-hidden="true">/</span>{' '}
            <a href={`#shop?c=${encodeURIComponent(product.category)}`} className="hover:text-ink">{product.category}</a>
          </nav>
          <div className="flex items-start justify-between gap-4 md:mt-3">
            <div>
              <p className="text-xs font-semibold uppercase tracking-wider text-brand-700 md:hidden">{product.category}</p>
              <h1 className="mt-1 text-[22px] font-bold leading-tight tracking-tight md:mt-0 md:text-4xl">{product.name}</h1>
            </div>
            <div className="hidden md:block">
              <IconButton label={saved ? 'Remove from wishlist' : 'Save to wishlist'} aria-pressed={saved} onClick={() => toggleFavourite(product)} className={`${saved ? 'text-brand-600' : ''}`}>
              <Heart className={`size-5 ${saved ? 'fill-current' : ''}`} aria-hidden="true" />
            </IconButton>
            </div>
          </div>
          <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1">
            <Price value={variant.price} list={variant.listPrice} size="lg" />
            <StockNote stock={variant.stock} />
          </div>
          {shop?.pricesIncludeGst ? <p className="mt-1 text-xs text-muted">Price includes GST</p> : null}

          {groups.map((group) => (
            <fieldset key={group.name} className="mt-6">
              <legend className="text-[15px] font-bold">
                {group.name}: <span className="font-medium text-muted">{variant.options[group.name]}</span>
              </legend>
              <div className="mt-3 flex flex-wrap gap-2.5">
                {group.values.map((value) => {
                  const active = variant.options[group.name] === value;
                  const hex = group.colour ? colourOf(value) : null;
                  const soldOut = !available(group.name, value);
                  return hex ? (
                    <button key={value} type="button" onClick={() => choose(group.name, value)} aria-pressed={active} aria-label={`${value}${soldOut ? ', out of stock' : ''}`} title={value} className={`relative grid size-11 place-items-center rounded-full ring-2 ring-offset-2 transition ${active ? 'ring-ink' : 'ring-transparent hover:ring-line'}`}>
                      <span className={`size-9 rounded-full ring-1 ring-black/10 ${soldOut ? 'opacity-40' : ''}`} style={{ background: hex }} />
                      {active ? <Check className={`absolute size-4 ${['#FAFAF7', '#F4EEDF', '#EFE4CF', '#E3D9C6', '#D9C6A5', '#D8C3A0', '#C9CACB'].includes(hex) ? 'text-ink' : 'text-white'}`} aria-hidden="true" /> : null}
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
              <ShoppingBag className="size-5" aria-hidden="true" />
              {variant.stock <= 0 ? 'Out of stock' : room <= 0 ? 'All in your cart' : 'Add to Cart'}
            </Button>
          </div>

          {product.description ? (
            <section className="mt-7">
              <h2 className="text-[15px] font-bold">Description</h2>
              <p className="mt-2 whitespace-pre-line text-[15px] leading-relaxed text-ink/75">{product.description}</p>
            </section>
          ) : null}

          {dims.width || dims.height || dims.depth || variant.weightKg ? (
            <section className="mt-7">
              <h2 className="text-[15px] font-bold">Dimensions</h2>
              <dl className="mt-3 grid grid-cols-3 gap-2.5">
                {[
                  ['Width', dims.width, MoveHorizontal, 'cm'],
                  ['Height', dims.height, MoveVertical, 'cm'],
                  ['Depth', dims.depth, MoveDiagonal, 'cm'],
                  ['Weight', variant.weightKg, Weight, 'kg'],
                ]
                  .filter(([, value]) => value)
                  .map(([label, value, Icon, unit]) => (
                    <div key={label} className="flex items-center gap-2.5 rounded-2xl bg-cream p-3">
                      <Icon className="size-5 shrink-0 text-brand-700" aria-hidden="true" />
                      <div>
                        <dt className="text-xs text-muted">{label}</dt>
                        <dd className="text-sm font-bold tabular-nums">
                          {Number(value).toLocaleString('en-AU')} {unit}
                        </dd>
                      </div>
                    </div>
                  ))}
              </dl>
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

      {related.length ? (
        <section aria-labelledby="related" className="mx-auto mt-10 max-w-7xl px-4 md:mt-16 md:px-6">
          <h2 id="related" className="mb-4 text-lg font-bold md:text-2xl">You may also like</h2>
          <ProductGrid products={related} />
        </section>
      ) : null}

      {/* Phone buy bar */}
      <div className="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white/95 px-4 pt-3 backdrop-blur pb-[max(env(safe-area-inset-bottom),12px)] md:hidden">
        <div className="flex items-center gap-3">
          <Stepper value={quantity} onChange={setQuantity} max={Math.max(1, room)} />
          <Button size="md" className="flex-1" onClick={add} disabled={room <= 0}>
            <ShoppingBag className="size-[18px]" aria-hidden="true" />
            {variant.stock <= 0 ? 'Out of stock' : room <= 0 ? 'All in cart' : 'Add to Cart'}
          </Button>
        </div>
      </div>
    </div>
  );
}

function StockNote({ stock }) {
  if (stock <= 0) return <span className="rounded-full bg-ink/5 px-2.5 py-1 text-xs font-semibold text-muted">Out of stock</span>;
  if (stock <= 3) return <span className="rounded-full bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-800">Only {stock} left</span>;
  return <span className="rounded-full bg-[#EEF3E8] px-2.5 py-1 text-xs font-semibold text-leaf">In stock</span>;
}
