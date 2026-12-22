import { useEffect, useMemo, useRef, useState } from 'react';
import { ArrowRight, ArrowUpRight, Bell, Check, ChevronLeft, ChevronRight, Copy, Quote, Search, SlidersHorizontal, Star, Store, Tag, Truck } from 'lucide-react';
import { ArticleCard } from '../components/Articles';
import { CategoryIcon } from '../components/CategoryIcon';
import { ProductGrid } from '../components/ProductCard';
import { EmptyState, SectionHeader } from '../components/ui';
import { sortCategories } from '../lib/catalog';
import { banners } from '../lib/demoImages';
import { firstName, initials, money } from '../lib/format';
import { go, href } from '../lib/route';
import { useShop } from '../lib/shop';

export function HomePage() {
  const { customer, products, categories, shop } = useShop();
  const [query, setQuery] = useState('');

  const popular = useMemo(() => {
    const featured = products.filter((p) => p.featured);
    const order = sortCategories(categories);
    return [...(featured.length ? featured : products)].sort((a, b) => order.indexOf(a.category) - order.indexOf(b.category)).slice(0, 8);
  }, [products, categories]);
  const newest = useMemo(() => [...products].filter((p) => !popular.includes(p)).sort((a, b) => (b.addedAt ?? '').localeCompare(a.addedAt ?? '')).slice(0, 4), [products, popular]);

  const search = (event) => {
    event.preventDefault();
    go('shop', null, { q: query.trim() });
  };

  return (
    <div className="pb-6">
      {/* Phone greeting */}
      <div className="px-5 pt-[max(env(safe-area-inset-top),20px)] md:hidden">
        <div className="flex items-start justify-between gap-3">
          <div className="min-w-0">
            <p className="text-[24px] font-bold leading-tight tracking-tight">
              Hello{customer ? `, ${firstName(customer.name)}` : ''} <span aria-hidden="true">👋</span>
            </p>
            <p className="mt-1 max-w-[220px] text-[15px] leading-snug text-ink/80">Find the best furniture for your space</p>
          </div>
          <a href={customer ? '#account/orders' : '#login?next=account/orders'} aria-label="Your orders" className="grid size-11 shrink-0 place-items-center rounded-full bg-white text-ink ring-1 ring-line">
            <Bell className="size-5" aria-hidden="true" />
          </a>
        </div>
        <form onSubmit={search} role="search" className="mt-5 flex gap-3">
          <label className="relative flex-1">
            <span className="sr-only">Search furniture</span>
            <Search className="pointer-events-none absolute left-4 top-1/2 size-[18px] -translate-y-1/2 text-ink/70" aria-hidden="true" />
            <input
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Search furniture..."
              className="h-12 w-full rounded-xl border border-line bg-white pl-11 pr-4 text-[15px] placeholder:text-muted focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
            />
          </label>
          <a href="#shop?filters=1" aria-label="Filter and sort" className="grid size-12 shrink-0 place-items-center rounded-xl border border-line bg-white text-ink hover:text-brand-700">
            <SlidersHorizontal className="size-5" aria-hidden="true" />
          </a>
        </form>
      </div>

      <div className="mx-auto max-w-7xl md:px-6">
        {/* Categories */}
        <HeroCarousel />

        {categories.length ? (
          <nav aria-label="Categories" className="no-scrollbar mt-6 flex gap-3 overflow-x-auto px-5 md:mt-10 md:gap-5 md:px-0 lg:justify-center">
            <CategoryChip label="All" all link={href('shop')} />
            {categories.map((c) => (
              <CategoryChip key={c} label={c} link={href('shop', null, { c })} />
            ))}
          </nav>
        ) : null}

        {popular.length ? (
          <section aria-labelledby="popular" className="mt-7 px-5 md:mt-14 md:px-0">
            <SectionHeader id="popular" title="Popular Products" action="View all" onAction={() => go('shop')} />
            <ProductGrid products={popular} />
          </section>
        ) : (
          <EmptyState title="New pieces are on their way" message={`We’re adding our range to the online shop. In the meantime, ${shop?.phone ? `call us on ${shop.phone} or ` : ''}visit our store.`} action={<a href="#contact" className="font-semibold text-brand-700">Contact us</a>} />
        )}

        <PromoSection products={products} categories={categories} />

        {newest.length ? (
          <section aria-labelledby="new-in" className="mt-10 px-5 md:mt-16 md:px-0">
            <SectionHeader id="new-in" title="New in" action="Shop all" onAction={() => go('shop', null, { sort: 'newest' })} />
            <ProductGrid products={newest} />
          </section>
        ) : null}

        <Testimonials />

        <Journal />

        <Promises />
      </div>
    </div>
  );
}

function CategoryChip({ label, link, all = false }) {
  return (
    <a href={link} className="group flex w-[60px] shrink-0 flex-col items-center gap-2 md:w-24">
      <span className={`grid size-[54px] place-items-center rounded-full transition duration-300 group-hover:-translate-y-0.5 md:size-20 ${all ? 'bg-brand-700 text-white' : 'bg-brand-50 text-brand-700 group-hover:bg-brand-100'}`}>
        <CategoryIcon category={label} all={all} className="size-6 md:size-8" strokeWidth={1.8} />
      </span>
      <span className="line-clamp-1 text-center text-[13px] font-medium text-ink md:text-sm">{label}</span>
    </a>
  );
}

function HeroCarousel() {
  const { shop } = useShop();
  const track = useRef(null);
  const [index, setIndex] = useState(0);

  const slides = [
    { key: 'new', eyebrow: 'New Collection', title: <>Make Your<br />Home Beautiful</>, cta: 'Explore Now', link: href('shop', null, { sort: 'newest' }), image: banners.main },
  ];
  if (shop?.promo) {
    slides.push({ key: 'promo', eyebrow: `Use code ${shop.promo.code}`, title: <>{Math.round(shop.promo.percent)}% Off<br />Your Order</>, cta: 'Shop the Offer', link: href('shop'), image: banners.second });
  }
  slides.push(
    shop?.freeDeliveryOver
      ? { key: 'delivery', eyebrow: 'Free Delivery', title: <>On Orders Over<br />{money(shop.freeDeliveryOver)}</>, cta: 'Start Shopping', link: href('shop'), image: shop?.promo ? banners.main : banners.second }
      : { key: 'store', eyebrow: 'Delivery or Pick-up', title: <>Collect From<br />Our Store</>, cta: 'Start Shopping', link: href('shop'), image: shop?.promo ? banners.main : banners.second },
  );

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
    <section aria-roledescription="carousel" aria-label="Highlights" className="relative mt-5 px-5 md:mt-8 md:px-0">
      <div ref={track} onScroll={onScroll} className="no-scrollbar flex snap-x snap-mandatory overflow-x-auto rounded-[20px] md:rounded-[32px]">
        {slides.map((slide, i) => (
          <a key={slide.key} href={slide.link} className="group relative block w-full shrink-0 snap-center overflow-hidden bg-brand-800" aria-roledescription="slide" aria-label={`${i + 1} of ${slides.length}`}>
            <img src={slide.image} alt="" className="absolute inset-0 h-full w-full object-cover object-center transition duration-700 group-hover:scale-[1.03]" />
            <div className="absolute inset-0 bg-gradient-to-r from-[#2B1C12]/80 via-[#2B1C12]/45 to-[#2B1C12]/5" aria-hidden="true" />
            <div className="relative flex min-h-[200px] flex-col justify-center px-5 py-6 text-white md:min-h-[420px] md:px-16">
              <p className="text-[13px] font-medium text-white/90 md:text-base">{slide.eyebrow}</p>
              <h2 className="mt-1.5 text-[24px] font-bold leading-[1.2] tracking-tight md:mt-3 md:text-5xl md:leading-[1.1]">{slide.title}</h2>
              <span className="mt-4 inline-flex items-center gap-1.5 text-[13px] font-medium text-white/95 md:mt-8 md:h-12 md:w-fit md:rounded-full md:bg-white md:px-7 md:text-[15px] md:font-semibold md:text-ink">
                {slide.cta}
                <ArrowRight className="size-4 transition group-hover:translate-x-0.5" aria-hidden="true" />
              </span>
            </div>
          </a>
        ))}
      </div>
      {slides.length > 1 ? (
        <div className="absolute bottom-4 left-10 flex gap-1.5 md:bottom-7 md:left-16">
          {slides.map((slide, i) => (
            <button
              key={slide.key}
              type="button"
              aria-label={`Show slide ${i + 1}`}
              aria-current={index === i}
              onClick={() => track.current?.scrollTo({ left: i * track.current.clientWidth, behavior: 'smooth' })}
              className={`size-1.5 rounded-full transition md:size-2 ${index === i ? 'bg-white' : 'bg-white/45'}`}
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

function PromoSection({ products, categories }) {
  const { shop } = useShop();
  const promo = shop?.promo;
  const time = useCountdown(promo?.endsAt);
  const [copied, setCopied] = useState(false);
  const onSale = useMemo(() => products.filter((p) => p.onSale).sort((a, b) => b.listPrice - b.price - (a.listPrice - a.price)).slice(0, 4), [products]);
  // Two rooms with their real starting price and a photo of one of their pieces.
  const rooms = useMemo(
    () =>
      categories.slice(0, 2).map((category) => {
        const items = products.filter((p) => p.category === category);
        const cover = items.find((p) => p.featured && p.images[0]) ?? items.find((p) => p.images[0]);
        return { category, from: Math.min(...items.map((p) => p.price)), count: items.length, image: cover?.images[0] ?? null, name: cover?.name ?? category };
      }).filter((room) => room.count),
    [products, categories],
  );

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
    <section aria-labelledby="offers" className="mt-10 px-5 md:mt-16 md:px-0">
      <SectionHeader id="offers" title="Special Offers" action={onSale.length ? 'See all' : null} onAction={() => go('shop', null, { sale: '1' })} />
      <div className="grid gap-3 md:grid-cols-5 md:grid-rows-2 md:gap-5">
        {promo && !time.over ? (
          <div className="relative overflow-hidden rounded-[28px] bg-[#2B1C12] p-6 text-white md:col-span-3 md:row-span-2 md:p-10">
            <div className="absolute -right-16 -top-16 size-56 rounded-full bg-accent/25" aria-hidden="true" />
            <div className="absolute -bottom-20 right-20 size-40 rounded-full bg-accent/15" aria-hidden="true" />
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
                <button type="button" onClick={copy} className="inline-flex h-12 items-center gap-2.5 rounded-xl border border-dashed border-brand-300/70 bg-white/5 px-5 font-mono text-[15px] font-bold tracking-widest text-white hover:bg-white/10">
                  {promo.code}
                  {copied ? <Check className="size-4 text-brand-300" aria-hidden="true" /> : <Copy className="size-4 text-brand-300" aria-hidden="true" />}
                  <span className="sr-only">{copied ? 'Copied' : 'Copy code'}</span>
                </button>
                <a href="#shop" className="inline-flex h-12 items-center rounded-xl bg-white px-6 text-[15px] font-semibold text-ink hover:bg-brand-50">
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
          <div className="relative overflow-hidden rounded-[28px] bg-[#2B1C12] p-6 text-white md:col-span-3 md:row-span-2 md:p-10">
            <div className="absolute -right-16 -top-16 size-56 rounded-full bg-accent/25" aria-hidden="true" />
            <div className="relative max-w-md">
              <span className="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-brand-200">
                <Truck className="size-3.5" aria-hidden="true" /> Delivery
              </span>
              <p className="mt-4 text-3xl font-extrabold tracking-tight md:text-5xl">{shop?.freeDeliveryOver ? <>Free delivery over <span className="text-brand-400">{money(shop.freeDeliveryOver)}</span></> : <>Delivered to <span className="text-brand-400">your door</span></>}</p>
              <p className="mt-3 text-[15px] text-[#D9C9B8]">{shop?.deliveryFee ? `Delivery is ${money(shop.deliveryFee)}${shop.freeDeliveryOver ? ` under ${money(shop.freeDeliveryOver)}` : ''}, or pick up from our store for free.` : 'Choose delivery or pick-up from our store at checkout.'}</p>
              <a href="#shop" className="mt-6 inline-flex h-12 items-center rounded-xl bg-white px-6 text-[15px] font-semibold text-ink hover:bg-brand-50">Shop now</a>
            </div>
          </div>
        )}
        <div className="grid grid-cols-2 gap-3 md:col-span-2 md:row-span-2 md:grid-cols-1 md:gap-5">
          {rooms.map((room) => (
            <a key={room.category} href={href('shop', null, { c: room.category })} className="group relative flex min-h-[168px] flex-col justify-end overflow-hidden rounded-[24px] bg-sand p-4 text-white md:min-h-0 md:p-6">
              {room.image ? <img src={room.image} alt="" loading="lazy" className="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105" /> : null}
              <span className="absolute inset-0 bg-gradient-to-t from-[#2B1C12]/80 via-[#2B1C12]/25 to-transparent" aria-hidden="true" />
              <span className="relative">
                <span className="block text-[17px] font-bold leading-tight md:text-xl">{room.category}</span>
                <span className="mt-0.5 block text-[13px] text-white/85 md:text-sm">From <span className="font-semibold text-white">{money(room.from)}</span></span>
              </span>
              <ArrowUpRight className="absolute right-3 top-3 size-8 rounded-full bg-white/90 p-2 text-ink transition group-hover:rotate-45 md:right-5 md:top-5" aria-hidden="true" />
            </a>
          ))}
        </div>
      </div>
      {onSale.length ? (
        <div className="mt-5">
          <h3 className="mb-3 text-[15px] font-semibold">On sale now</h3>
          <ProductGrid products={onSale} />
        </div>
      ) : null}
    </section>
  );
}

function Stars({ rating, className = 'size-4' }) {
  return (
    <span className="flex gap-0.5" role="img" aria-label={`${rating} out of 5 stars`}>
      {[1, 2, 3, 4, 5].map((n) => (
        <Star key={n} className={`${className} ${n <= rating ? 'fill-[#F5A524] text-[#F5A524]' : 'fill-line text-line'}`} aria-hidden="true" />
      ))}
    </span>
  );
}

function Testimonials() {
  const { content } = useShop();
  const list = content?.testimonials ?? [];
  const rail = useRef(null);
  if (!list.length) return null;
  const rated = list.filter((t) => t.rating);
  const average = rated.length ? rated.reduce((sum, t) => sum + t.rating, 0) / rated.length : null;
  const scroll = (dir) => rail.current?.scrollBy({ left: dir * rail.current.clientWidth * 0.85, behavior: 'smooth' });

  return (
    <section aria-labelledby="testimonials" className="mt-12 md:mt-20">
      <div className="mb-4 flex items-end justify-between gap-4 px-5 md:mb-6 md:px-0">
        <div>
          <h2 id="testimonials" className="text-lg font-bold tracking-tight md:text-2xl">What our customers say</h2>
          {average ? (
            <p className="mt-1 flex items-center gap-2 text-sm text-muted">
              <Stars rating={Math.round(average)} className="size-3.5" />
              <span><span className="font-semibold text-ink">{average.toFixed(1)}</span> from {rated.length} {rated.length === 1 ? 'review' : 'reviews'}</span>
            </p>
          ) : null}
        </div>
        {list.length > 1 ? (
          <div className="hidden gap-2 md:flex">
            <button type="button" onClick={() => scroll(-1)} aria-label="Previous reviews" className="grid size-10 place-items-center rounded-full bg-white ring-1 ring-line hover:text-brand-700"><ChevronLeft className="size-5" aria-hidden="true" /></button>
            <button type="button" onClick={() => scroll(1)} aria-label="More reviews" className="grid size-10 place-items-center rounded-full bg-white ring-1 ring-line hover:text-brand-700"><ChevronRight className="size-5" aria-hidden="true" /></button>
          </div>
        ) : null}
      </div>
      <ul ref={rail} className="no-scrollbar flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-px-5 px-5 pb-1 md:gap-5 md:scroll-px-0 md:px-0">
        {list.map((t) => (
          <li key={t.id} className="flex w-[84%] shrink-0 snap-start flex-col rounded-3xl bg-cream p-5 ring-1 ring-line/70 sm:w-[48%] md:p-7 lg:w-[calc((100%-2.5rem)/3)]">
            <Quote className="size-7 fill-brand-200 text-brand-200" aria-hidden="true" />
            {t.rating ? <Stars rating={t.rating} className="mt-3 size-4" /> : null}
            <blockquote className="mt-3 flex-1 text-[15px] leading-relaxed text-ink/85">“{t.quote}”</blockquote>
            <div className="mt-5 flex items-center gap-3 border-t border-line pt-4">
              <span className="grid size-10 shrink-0 place-items-center rounded-full bg-brand-700 text-sm font-bold text-white" aria-hidden="true">{initials(t.name)}</span>
              <div className="min-w-0">
                <p className="truncate text-sm font-semibold">{t.name}</p>
                <p className="truncate text-xs text-muted">
                  {t.location}
                  {t.location && t.productName ? ' · ' : ''}
                  {t.productName ? <a href={href('product', t.productId)} className="text-brand-700 hover:underline">{t.productName}</a> : null}
                </p>
              </div>
            </div>
          </li>
        ))}
      </ul>
    </section>
  );
}

function Journal() {
  const { content } = useShop();
  const list = content?.articles ?? [];
  if (!list.length) return null;
  return (
    <section aria-labelledby="journal" className="mt-12 md:mt-20">
      <div className="px-5 md:px-0">
        <SectionHeader id="journal" title="From our journal" action="All articles" onAction={() => go('articles')} />
      </div>
      <div className="no-scrollbar flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-px-5 px-5 pb-1 md:grid md:grid-cols-3 md:gap-5 md:overflow-visible md:px-0">
        {list.map((article, i) => (
          <ArticleCard key={article.slug} article={article} className="w-[78%] shrink-0 snap-start sm:w-[46%] md:w-auto" style={{ animationDelay: `${i * 60}ms` }} />
        ))}
      </div>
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
    <section aria-label="Why shop with us" className="mt-10 grid gap-3 px-5 sm:grid-cols-3 md:mt-16 md:gap-5 md:px-0">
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
