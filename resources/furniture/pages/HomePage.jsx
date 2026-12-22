import { useEffect, useMemo, useRef, useState } from 'react';
import { ArrowRight, Check, Copy, MapPin, Search, SlidersHorizontal, Store, Tag, Truck } from 'lucide-react';
import { CategoryIcon } from '../components/CategoryIcon';
import { HeroArt } from '../components/HeroArt';
import { ProductGrid } from '../components/ProductCard';
import { ProductImage } from '../components/ProductImage';
import { CartButton, EmptyState, SectionHeader } from '../components/ui';
import { assets } from '../lib/api';
import { firstName, money } from '../lib/format';
import { go, href } from '../lib/route';
import { useShop } from '../lib/shop';

export function HomePage() {
  const { customer, products, categories, cartCount, shop } = useShop();
  const [query, setQuery] = useState('');

  const popular = useMemo(() => {
    const featured = products.filter((p) => p.featured);
    return (featured.length ? featured : products).slice(0, 8);
  }, [products]);
  const newest = useMemo(() => [...products].filter((p) => !popular.includes(p)).sort((a, b) => (b.addedAt ?? '').localeCompare(a.addedAt ?? '')).slice(0, 4), [products, popular]);

  const search = (event) => {
    event.preventDefault();
    go('shop', null, { q: query.trim() });
  };

  return (
    <div className="pb-6">
      {/* Phone greeting */}
      <div className="px-4 pt-[max(env(safe-area-inset-top),16px)] md:hidden">
        <div className="flex items-center gap-3">
          <img src={assets.logo} alt="" className="h-12 w-auto rounded-lg shadow-sm" />
          <div className="min-w-0 flex-1">
            <p className="text-[22px] font-bold leading-tight tracking-tight">
              Hello{customer ? `, ${firstName(customer.name)}` : ''} <span aria-hidden="true">👋</span>
            </p>
            <p className="text-sm text-muted">Find the best furniture for your space</p>
          </div>
          <CartButton count={cartCount} />
        </div>
        <form onSubmit={search} role="search" className="mt-5 flex gap-2.5">
          <label className="relative flex-1">
            <span className="sr-only">Search furniture</span>
            <Search className="pointer-events-none absolute left-4 top-1/2 size-[18px] -translate-y-1/2 text-muted" aria-hidden="true" />
            <input
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Search furniture..."
              className="h-12 w-full rounded-2xl border border-line bg-white pl-11 pr-4 text-[15px] placeholder:text-muted/80 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100"
            />
          </label>
          <a href="#shop?filters=1" aria-label="Filter and sort" className="grid size-12 shrink-0 place-items-center rounded-2xl border border-line bg-white text-ink hover:text-brand-700">
            <SlidersHorizontal className="size-5" aria-hidden="true" />
          </a>
        </form>
      </div>

      <div className="mx-auto max-w-7xl md:px-6">
        {/* Categories */}
        {categories.length ? (
          <nav aria-label="Categories" className="no-scrollbar mt-5 flex gap-4 overflow-x-auto px-4 md:mt-8 md:gap-5 md:px-0 lg:justify-center">
            <CategoryChip label="All" all link={href('shop')} />
            {categories.map((c) => (
              <CategoryChip key={c} label={c} link={href('shop', null, { c })} />
            ))}
          </nav>
        ) : null}

        <HeroCarousel />

        {popular.length ? (
          <section aria-labelledby="popular" className="mt-8 px-4 md:mt-14 md:px-0">
            <SectionHeader id="popular" title="Popular Products" action="View all" onAction={() => go('shop')} />
            <ProductGrid products={popular} />
          </section>
        ) : (
          <EmptyState title="New pieces are on their way" message={`We’re adding our range to the online shop. In the meantime, ${shop?.phone ? `call us on ${shop.phone} or ` : ''}visit our store.`} action={<a href="#contact" className="font-semibold text-brand-700">Contact us</a>} />
        )}

        <PromoSection />

        {newest.length ? (
          <section aria-labelledby="new-in" className="mt-10 px-4 md:mt-16 md:px-0">
            <SectionHeader id="new-in" title="New in" action="Shop all" onAction={() => go('shop', null, { sort: 'newest' })} />
            <ProductGrid products={newest} />
          </section>
        ) : null}

        <Promises />
      </div>
    </div>
  );
}

function CategoryChip({ label, link, all = false }) {
  return (
    <a href={link} className="group flex w-[68px] shrink-0 flex-col items-center gap-2 md:w-24">
      <span className={`grid size-16 place-items-center rounded-full transition duration-300 group-hover:-translate-y-0.5 md:size-20 ${all ? 'bg-brand-700 text-white shadow-[0_10px_20px_-10px_rgb(184_77_4/0.8)]' : 'bg-white text-brand-700 ring-1 ring-line group-hover:ring-brand-300'}`}>
        <CategoryIcon category={label} all={all} className="size-7 md:size-8" strokeWidth={1.7} />
      </span>
      <span className="line-clamp-1 text-center text-[13px] font-semibold text-ink md:text-sm">{label}</span>
    </a>
  );
}

function HeroCarousel() {
  const { products, shop } = useShop();
  const track = useRef(null);
  const [index, setIndex] = useState(0);

  const withPhotos = products.filter((p) => p.images.length);
  const lead = withPhotos.find((p) => p.featured) ?? withPhotos[0];
  const second = withPhotos.find((p) => p !== lead && p.onSale) ?? withPhotos.find((p) => p !== lead);

  const slides = [
    { key: 'new', eyebrow: 'New Collection', title: 'Make Your Home Beautiful', text: 'Sofas, chairs, tables and beds chosen for real homes.', cta: 'Explore Now', link: href('shop', null, { sort: 'newest' }), product: lead, tone: 'bg-[#EAD9C6]' },
  ];
  if (shop?.promo) {
    slides.push({ key: 'promo', eyebrow: `Use code ${shop.promo.code}`, title: `${Math.round(shop.promo.percent)}% off your order`, text: shop.promo.minSubtotal ? `On orders over ${money(shop.promo.minSubtotal)}. Ends soon.` : 'Ends soon — add it at checkout.', cta: 'Shop the offer', link: href('shop'), product: second, tone: 'bg-brand-100' });
  }
  if (shop?.freeDeliveryOver) {
    slides.push({ key: 'delivery', eyebrow: 'Free delivery', title: `On orders over ${money(shop.freeDeliveryOver)}`, text: 'Or pick up from our store at no cost.', cta: 'Start shopping', link: href('shop'), product: second ?? lead, tone: 'bg-[#E4E6D6]' });
  } else {
    slides.push({ key: 'store', eyebrow: 'Delivery or pick-up', title: 'Collect from our store', text: shop?.address ? `Choose pick-up at checkout and collect from ${shop.address.split(',').slice(-2).join(',').trim()}.` : 'Choose pick-up at checkout.', cta: 'Start shopping', link: href('shop'), product: second ?? lead, tone: 'bg-[#E4E6D6]' });
  }

  // Auto-advance unless the person prefers less motion.
  useEffect(() => {
    if (slides.length < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined;
    const timer = setInterval(() => {
      const el = track.current;
      if (!el || el.matches(':hover')) return;
      const next = (Math.round(el.scrollLeft / el.clientWidth) + 1) % slides.length;
      el.scrollTo({ left: next * el.clientWidth, behavior: 'smooth' });
    }, 5500);
    return () => clearInterval(timer);
  }, [slides.length]);

  const onScroll = () => {
    const el = track.current;
    if (el) setIndex(Math.round(el.scrollLeft / el.clientWidth));
  };

  return (
    <section aria-roledescription="carousel" aria-label="Highlights" className="relative mt-6 px-4 md:mt-8 md:px-0">
      <div ref={track} onScroll={onScroll} className="no-scrollbar flex snap-x snap-mandatory overflow-x-auto rounded-[28px] md:rounded-[36px]">
        {slides.map((slide, i) => (
          <div key={slide.key} className={`relative w-full shrink-0 snap-center overflow-hidden ${slide.tone}`} aria-roledescription="slide" aria-label={`${i + 1} of ${slides.length}`}>
            <div className="grid min-h-[196px] grid-cols-[1.1fr_1fr] items-center md:min-h-[420px] md:grid-cols-2">
              <div className="relative z-10 py-7 pl-6 pr-2 md:py-12 md:pl-16">
                <p className="text-xs font-semibold uppercase tracking-[0.14em] text-brand-800 md:text-sm">{slide.eyebrow}</p>
                <h2 className="mt-2 text-[22px] font-bold leading-[1.15] tracking-tight md:mt-4 md:text-5xl md:leading-[1.08]">{slide.title}</h2>
                <p className="mt-3 hidden max-w-sm text-[17px] leading-relaxed text-ink/70 md:block">{slide.text}</p>
                <a href={slide.link} className="group mt-4 inline-flex items-center gap-1.5 text-sm font-semibold text-ink md:mt-8 md:h-13 md:gap-2 md:rounded-full md:bg-ink md:px-7 md:text-[15px] md:text-white md:hover:bg-black">
                  {slide.cta}
                  <ArrowRight className="size-4 transition group-hover:translate-x-0.5" aria-hidden="true" />
                </a>
              </div>
              <div className="relative h-full min-h-[196px] md:min-h-[420px]">
                {slide.product ? (
                  <a href={href('product', slide.product.id)} className="absolute inset-0" tabIndex={-1} aria-hidden="true">
                    <ProductImage src={slide.product.images[0]} alt="" category={slide.product.category} className="mix-blend-multiply" />
                  </a>
                ) : (
                  <HeroArt className="absolute bottom-0 right-0 h-full w-full p-2 md:p-8" />
                )}
              </div>
            </div>
          </div>
        ))}
      </div>
      {slides.length > 1 ? (
        <div className="absolute bottom-3.5 left-10 flex gap-1.5 md:bottom-6 md:left-16">
          {slides.map((slide, i) => (
            <button
              key={slide.key}
              type="button"
              aria-label={`Show slide ${i + 1}`}
              aria-current={index === i}
              onClick={() => track.current?.scrollTo({ left: i * track.current.clientWidth, behavior: 'smooth' })}
              className={`h-1.5 rounded-full transition-all ${index === i ? 'w-6 bg-ink' : 'w-1.5 bg-ink/25'}`}
            />
          ))}
        </div>
      ) : null}
    </section>
  );
}

function useCountdown(endsAt) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    if (!endsAt) return undefined;
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, [endsAt]);
  const left = Math.max(0, new Date(endsAt).getTime() - now);
  return { days: Math.floor(left / 86400000), hours: Math.floor(left / 3600000) % 24, minutes: Math.floor(left / 60000) % 60, seconds: Math.floor(left / 1000) % 60, over: left === 0 };
}

function PromoSection() {
  const { shop } = useShop();
  const promo = shop?.promo;
  const time = useCountdown(promo?.endsAt);
  const [copied, setCopied] = useState(false);

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(promo.code);
      setCopied(true);
      setTimeout(() => setCopied(false), 2000);
    } catch {
      // Clipboard blocked: the code is on screen to type.
    }
  };

  return (
    <section aria-labelledby="offers" className="mt-10 grid gap-3 px-4 md:mt-16 md:grid-cols-5 md:gap-5 md:px-0">
      <h2 id="offers" className="sr-only">Offers</h2>
      {promo && !time.over ? (
        <div className="relative overflow-hidden rounded-[28px] bg-[#2B1C12] p-6 text-white md:col-span-3 md:p-10">
          <div className="absolute -right-16 -top-16 size-56 rounded-full bg-brand-500/25" aria-hidden="true" />
          <div className="absolute -bottom-20 right-20 size-40 rounded-full bg-brand-500/15" aria-hidden="true" />
          <div className="relative">
            <span className="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-brand-200">
              <Tag className="size-3.5" aria-hidden="true" /> Limited-time offer
            </span>
            <p className="mt-4 text-4xl font-extrabold tracking-tight md:text-6xl">
              {Math.round(promo.percent)}% <span className="text-brand-400">off</span>
            </p>
            <p className="mt-2 max-w-md text-[15px] text-[#D9C9B8]">
              {promo.minSubtotal ? `On orders over ${money(promo.minSubtotal)}. ` : 'On your whole order. '}Enter the code at checkout.
            </p>
            <div className="mt-6 flex flex-wrap items-center gap-3">
              <button type="button" onClick={copy} className="inline-flex h-12 items-center gap-2.5 rounded-full border border-dashed border-brand-300/70 bg-white/5 px-5 font-mono text-[15px] font-bold tracking-widest text-white hover:bg-white/10">
                {promo.code}
                {copied ? <Check className="size-4 text-brand-300" aria-hidden="true" /> : <Copy className="size-4 text-brand-300" aria-hidden="true" />}
                <span className="sr-only">{copied ? 'Copied' : 'Copy code'}</span>
              </button>
              <a href="#shop" className="inline-flex h-12 items-center rounded-full bg-brand-500 px-6 text-[15px] font-semibold text-white hover:bg-brand-600">
                Shop now
              </a>
            </div>
            <dl className="mt-7 flex gap-2.5" aria-label="Offer ends in">
              {[
                ['Days', time.days],
                ['Hours', time.hours],
                ['Mins', time.minutes],
                ['Secs', time.seconds],
              ].map(([label, value]) => (
                <div key={label} className="w-16 rounded-2xl bg-white/10 py-2.5 text-center">
                  <dd className="text-xl font-bold tabular-nums">{String(value).padStart(2, '0')}</dd>
                  <dt className="text-[11px] text-[#C4AF9B]">{label}</dt>
                </div>
              ))}
            </dl>
          </div>
        </div>
      ) : (
        <div className="relative overflow-hidden rounded-[28px] bg-[#2B1C12] p-6 text-white md:col-span-3 md:p-10">
          <div className="absolute -right-16 -top-16 size-56 rounded-full bg-brand-500/25" aria-hidden="true" />
          <div className="relative max-w-md">
            <span className="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-brand-200">
              <Truck className="size-3.5" aria-hidden="true" /> Delivery
            </span>
            <p className="mt-4 text-3xl font-extrabold tracking-tight md:text-5xl">{shop?.freeDeliveryOver ? <>Free delivery over <span className="text-brand-400">{money(shop.freeDeliveryOver)}</span></> : <>Delivered to <span className="text-brand-400">your door</span></>}</p>
            <p className="mt-3 text-[15px] text-[#D9C9B8]">{shop?.deliveryFee ? `Delivery is ${money(shop.deliveryFee)}${shop.freeDeliveryOver ? ` under ${money(shop.freeDeliveryOver)}` : ''}, or pick up from our store for free.` : 'Choose delivery or pick-up from our store at checkout.'}</p>
            <a href="#shop" className="mt-6 inline-flex h-12 items-center rounded-full bg-brand-500 px-6 text-[15px] font-semibold text-white hover:bg-brand-600">Shop now</a>
          </div>
        </div>
      )}
      <a href="#contact" className="group relative flex flex-col justify-between overflow-hidden rounded-[28px] bg-brand-100 p-6 md:col-span-2 md:p-8">
        <div>
          <span className="grid size-12 place-items-center rounded-2xl bg-white text-brand-700">
            <Store className="size-6" aria-hidden="true" />
          </span>
          <p className="mt-5 text-2xl font-bold tracking-tight">Visit our store</p>
          <p className="mt-2 text-[15px] leading-relaxed text-ink/70">See and sit on pieces before you buy, or collect your online order.</p>
        </div>
        {shop?.address ? (
          <p className="mt-6 flex items-start gap-2 text-sm font-semibold text-brand-900">
            <MapPin className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>{shop.address}</span>
          </p>
        ) : null}
        <ArrowRight className="absolute right-6 top-6 size-5 text-brand-800 transition group-hover:translate-x-1" aria-hidden="true" />
      </a>
    </section>
  );
}

function Promises() {
  const { shop } = useShop();
  const items = [
    { icon: Truck, title: 'Delivery or pick-up', text: shop?.freeDeliveryOver ? `Free delivery over ${money(shop.freeDeliveryOver)}.` : 'Choose what suits you at checkout.' },
    { icon: Tag, title: 'Clear prices', text: shop?.pricesIncludeGst ? 'Every price includes GST.' : 'GST shown at checkout.' },
    { icon: Store, title: 'A real store', text: 'Talk to our team in store or by phone.' },
  ];
  return (
    <section aria-label="Why shop with us" className="mt-10 grid gap-3 px-4 sm:grid-cols-3 md:mt-16 md:gap-5 md:px-0">
      {items.map(({ icon: Icon, title, text }) => (
        <div key={title} className="flex items-center gap-4 rounded-3xl bg-white p-5 ring-1 ring-line/70">
          <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-brand-50 text-brand-700">
            <Icon className="size-[22px]" aria-hidden="true" />
          </span>
          <div>
            <p className="font-semibold">{title}</p>
            <p className="text-sm text-muted">{text}</p>
          </div>
        </div>
      ))}
    </section>
  );
}
