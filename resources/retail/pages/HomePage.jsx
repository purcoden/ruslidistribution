import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { ArrowRight, ArrowUpRight, Bell, Check, ChevronLeft, ChevronRight, Pause, Play, Search, SlidersHorizontal, Star, Store, Tag, Truck } from 'lucide-react';
import { ArticleCard } from '../components/Articles';
import { ReviewSheet } from '../components/ReviewForm';
import { ReviewCard, Stars } from '../components/Reviews';
import { DeliveryCard, PromoCard, useCountdown } from '../components/Promo';
import { SafeImage } from '../components/SafeImage';
import { CategoryIcon } from '../components/CategoryIcon';
import { ProductGrid } from '../components/ProductCard';
import { EmptyState, SectionHeader } from '../components/ui';
import { sortCategories } from '../lib/catalog';
import { banners, standInImage } from '../lib/demoImages';
import { firstName, money } from '../lib/format';
import { go, href } from '../lib/route';
import { useShop } from '../lib/shop';
import { brand } from '../lib/brand';
import { useAutoSlider } from '../lib/useAutoSlider';

export function HomePage({ query: route = {} }) {
  const { customer, products, categories, shop } = useShop();
  const [query, setQuery] = useState('');

  const popular = useMemo(() => {
    const featured = products.filter((p) => p.featured);
    const order = sortCategories(categories);
    const byCategory = (list) => [...list].sort((a, b) => order.indexOf(a.category) - order.indexOf(b.category));
    // Featured products first, topped up with others so both rows are full.
    return [...byCategory(featured), ...byCategory(products.filter((p) => !featured.includes(p)))].slice(0, 10);
  }, [products, categories]);
  const newest = useMemo(() => [...products].filter((p) => !popular.includes(p)).sort((a, b) => (b.addedAt ?? '').localeCompare(a.addedAt ?? '')).slice(0, 5), [products, popular]);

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
            <p className="mt-1 max-w-[220px] text-[15px] leading-snug text-ink/80">{brand.greeting}</p>
          </div>
          <a href={customer ? '#account/orders' : '#login?next=account/orders'} aria-label="Your orders" className="grid size-11 shrink-0 place-items-center rounded-full bg-white text-ink ring-1 ring-line">
            <Bell className="size-5" aria-hidden="true" />
          </a>
        </div>
        <form onSubmit={search} role="search" className="mt-5 flex gap-3">
          <label className="relative flex-1">
            <span className="sr-only">{brand.search}</span>
            <Search className="pointer-events-none absolute left-4 top-1/2 size-[18px] -translate-y-1/2 text-ink/70" aria-hidden="true" />
            <input
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder={`${brand.search}…`}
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
          <nav aria-labelledby="categories" className="mt-8 md:mt-14">
            <h2 id="categories" className="px-5 text-[20px] font-bold tracking-tight md:px-0 md:text-3xl lg:text-center">Start with what you need.</h2>
            <div className="no-scrollbar mt-4 flex gap-3 overflow-x-auto px-5 pt-1 md:mt-7 md:gap-5 md:px-0 lg:justify-center">
              <CategoryChip label="All" all link={href('shop')} />
              {categories.map((c) => (
                <CategoryChip key={c} label={c} link={href('shop', null, { c })} />
              ))}
            </div>
          </nav>
        ) : null}

        {popular.length ? (
          <section aria-labelledby="popular" className="mt-7 px-5 md:mt-14 md:px-0">
            <SectionHeader id="popular" title="Popular Products" action="View all" onAction={() => go('shop')} />
            <ProductGrid products={popular} preview={10} />
          </section>
        ) : (
          <EmptyState title={brand.emptyRange} message={`We’re adding our range to the online shop. In the meantime, ${shop?.phone ? `call us on ${shop.phone} or ` : ''}visit our store.`} action={<a href="#contact" className="font-semibold text-brand-700">Contact us</a>} />
        )}

        <PromoSection products={products} categories={categories} />
      </div>

      <ProjectBand />

      <div className="mx-auto max-w-7xl md:px-6">
        {newest.length ? (
          <section aria-labelledby="new-in" className="mt-10 px-5 md:mt-16 md:px-0">
            <SectionHeader id="new-in" title="New in" action="Shop all" onAction={() => go('shop', null, { sort: 'newest' })} />
            <ProductGrid products={newest} preview={5} />
          </section>
        ) : null}

        <Testimonials reviewRequested={route.review === '1'} />

        <Journal />

        <Promises />
      </div>
    </div>
  );
}

function CategoryChip({ label, link, all = false }) {
  return (
    <a href={link} className="group flex w-[68px] shrink-0 flex-col items-center gap-2 md:w-24">
      <span className={`grid size-[54px] place-items-center rounded-full transition duration-300 group-hover:-translate-y-0.5 md:size-20 ${all ? 'bg-brand-700 text-white' : 'bg-brand-50 text-brand-700 group-hover:bg-brand-100'}`}>
        <CategoryIcon category={label} all={all} className="size-6 md:size-8" strokeWidth={1.8} />
      </span>
      <span className="line-clamp-2 text-center text-[13px] font-medium leading-tight text-ink md:text-sm">{label}</span>
    </a>
  );
}

function HeroCarousel() {
  const { shop } = useShop();
  const track = useRef(null);
  const [index, setIndex] = useState(0);

  const slides = [
    { key: 'new', eyebrow: brand.hero.eyebrow, title: <>{brand.hero.title[0]}<br />{brand.hero.title[1]}</>, cta: 'Explore Now', link: href('shop', null, { sort: 'newest' }), image: banners.main },
  ];
  if (shop?.promo) {
    slides.push({ key: 'promo', eyebrow: `Use code ${shop.promo.code}`, title: <>{Math.round(shop.promo.percent)}% Off<br />Your Order</>, cta: 'See the Offer', link: href('promo'), image: banners.second });
  }
  slides.push(
    shop?.freeDeliveryOver
      ? { key: 'delivery', eyebrow: 'Free Delivery', title: <>On Orders Over<br />{money(shop.freeDeliveryOver)}</>, cta: 'Start Shopping', link: href('shop'), image: shop?.promo ? banners.main : banners.second }
      : { key: 'store', eyebrow: 'Delivery or Pick-up', title: <>Collect From<br />Our Store</>, cta: 'Start Shopping', link: href('shop'), image: shop?.promo ? banners.main : banners.second },
  );

  const isLight = (slide) => slide?.image === brand.lightBanner;
  const onLight = isLight(slides[index]);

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
            <img src={slide.image} alt="" className={`absolute inset-y-0 left-0 h-full max-w-none object-cover transition duration-700 group-hover:scale-[1.03] ${isLight(slide) ? 'w-[150%] object-left lg:w-full lg:object-center' : 'w-full object-center'}`} />
            {isLight(slide) ? null : <div className="absolute inset-0 bg-gradient-to-r from-ink/80 via-ink/45 to-ink/5" aria-hidden="true" />}
            <div className={`relative flex min-h-[200px] flex-col justify-center px-5 py-6 md:min-h-[420px] md:px-16 ${isLight(slide) ? 'text-ink' : 'text-white'}`}>
              <p className="text-[13px] font-medium opacity-90 md:text-base">{slide.eyebrow}</p>
              <h2 className="mt-1.5 text-[24px] font-bold leading-[1.2] tracking-tight md:mt-3 md:text-5xl md:leading-[1.1]">{slide.title}</h2>
              <span className={`mt-4 inline-flex items-center gap-1.5 text-[13px] font-medium md:mt-8 md:h-12 md:w-fit md:rounded-full md:px-7 md:text-[15px] md:font-semibold ${isLight(slide) ? 'md:bg-ink md:text-white' : 'md:bg-white md:text-ink'}`}>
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
              className={`size-1.5 rounded-full transition md:size-2 ${onLight ? (index === i ? 'bg-ink' : 'bg-ink/30') : index === i ? 'bg-white' : 'bg-white/45'}`}
            />
          ))}
        </div>
      ) : null}
    </section>
  );
}

function PromoSection({ products, categories }) {
  const { shop } = useShop();
  const promo = shop?.promo;
  const time = useCountdown(promo?.endsAt);
  const onSale = useMemo(() => products.filter((p) => p.onSale).sort((a, b) => b.listPrice - b.price - (a.listPrice - a.price)).slice(0, 5), [products]);
  // Two rooms with their real starting price and a photo of one of their pieces.
  const rooms = useMemo(
    () =>
      categories.slice(0, 2).map((category) => {
        const items = products.filter((p) => p.category === category);
        const cover = items.find((p) => p.featured && p.images[0]) ?? items.find((p) => p.images[0]);
        return { category, from: Math.min(...items.map((p) => p.price)), count: items.length, image: cover?.images[0] ?? null, fallback: standInImage(cover?.name ?? category, category) };
      }).filter((room) => room.count),
    [products, categories],
  );

  return (
    <section aria-labelledby="offers" className="mt-10 px-5 md:mt-16 md:px-0">
      <SectionHeader id="offers" title="Special Offers" action={onSale.length || promo ? 'See all offers' : null} onAction={() => go('promo')} />
      <div className="grid gap-3 md:grid-cols-5 md:grid-rows-2 md:gap-5">
        {promo && !time.over ? <PromoCard promo={promo} time={time} className="md:col-span-3 md:row-span-2" /> : <DeliveryCard shop={shop} className="md:col-span-3 md:row-span-2" />}
        <div className="grid grid-cols-2 gap-3 md:col-span-2 md:row-span-2 md:grid-cols-1 md:gap-5">
          {rooms.map((room) => (
            <a key={room.category} href={href('shop', null, { c: room.category })} className="group relative flex min-h-[168px] flex-col justify-end overflow-hidden rounded-[24px] bg-sand p-4 text-white md:min-h-0 md:p-6">
              {room.image ? <SafeImage src={room.image} fallback={room.fallback} loading="lazy" className="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105" /> : null}
              <span className="absolute inset-0 bg-gradient-to-t from-ink/80 via-ink/25 to-transparent" aria-hidden="true" />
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
          <div className="mb-3 flex items-center justify-between"><h3 className="text-[15px] font-semibold">On sale now</h3><a href="#promo" className="text-sm font-semibold text-brand-700 hover:text-brand-900">See all</a></div>
          <ProductGrid products={onSale} preview={5} />
        </div>
      ) : null}
    </section>
  );
}

/** Full-width invitation to ask for a quote on a larger order; opens the contact form ready for it. */
function ProjectBand() {
  const { eyebrow, title, points, cta, image } = brand.project;
  return (
    <section aria-labelledby="project" className="mt-12 bg-project text-white md:mt-20">
      <div className="mx-auto grid max-w-7xl gap-8 px-5 py-10 md:grid-cols-[5fr_7fr] md:items-center md:gap-10 md:px-6 md:py-6 lg:gap-16">
        <div className="md:py-8">
          <p className="text-xs font-medium uppercase tracking-[0.08em] text-white/85 md:text-[13px]">{eyebrow}</p>
          <h2 id="project" className="mt-4 text-[30px] font-semibold leading-[1.12] tracking-tight lg:text-[42px]">{title[0]}<br />{title[1]}</h2>
          <ul className="mt-7 space-y-4 md:mt-9 md:space-y-5">
            {points.map((point) => (
              <li key={point} className="flex items-start gap-3 text-[15px] text-white/80 lg:text-[17px]">
                <Check className="mt-0.5 size-5 shrink-0 text-white/70" strokeWidth={1.6} aria-hidden="true" /> {point}
              </li>
            ))}
          </ul>
          <a href={href('contact', null, { topic: 'project' })} className="group mt-8 inline-flex items-center gap-5 rounded-full text-[15px] font-semibold focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white md:mt-10">
            {cta}
            <span className="grid size-12 place-items-center rounded-full bg-white/10 ring-1 ring-white/25 transition duration-300 group-hover:bg-white group-hover:text-project">
              <ArrowUpRight className="size-5 transition duration-300 motion-safe:group-hover:rotate-45" strokeWidth={1.8} aria-hidden="true" />
            </span>
          </a>
        </div>
        <img src={image} alt="" loading="lazy" width="1400" height="1040" className="aspect-[4/3] w-full rounded-[24px] object-cover md:aspect-auto md:h-[440px] md:rounded-[32px] lg:h-[520px]" />
      </div>
    </section>
  );
}

function Testimonials({ reviewRequested }) {
  const { content, customer } = useShop();
  const list = content?.testimonials ?? [];
  const rail = useRef(null);
  const section = useRef(null);
  const [writing, setWriting] = useState(false);
  const close = useCallback(() => setWriting(false), []);
  useEffect(() => {
    if (!reviewRequested || !customer) return;
    section.current?.scrollIntoView({ block: 'start' });
    setWriting(true);
    window.history.replaceState(null, '', '#home');
  }, [reviewRequested, customer]);
  const { average = null, count = 0 } = content?.reviewSummary ?? {};
  const slider = useAutoSlider(rail, list.length, writing);
  const railButton = 'size-11 shrink-0 place-items-center rounded-full bg-white ring-1 ring-line hover:text-brand-700';
  const write = () => (customer ? setWriting(true) : go('login', null, { next: 'review' }));

  const writeButton = (
    <button type="button" onClick={write} className="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-brand-700 px-5 text-[15px] font-semibold text-white shadow-[0_8px_20px_-10px_rgb(var(--brand-rgb)/0.7)] hover:bg-brand-800">
      <Star className="size-4" aria-hidden="true" /> {customer ? 'Write a review' : 'Sign in to review'}
    </button>
  );

  return (
    <section ref={section} aria-labelledby="testimonials" className="mt-12 scroll-mt-24 md:mt-20">
      <div className="relative overflow-hidden bg-brand-50 py-8 md:rounded-[32px] md:px-10 md:py-12">
        <div className="relative flex flex-col gap-4 px-5 md:flex-row md:items-end md:justify-between md:px-0">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.14em] text-brand-700">Product reviews</p>
            <h2 id="testimonials" className="mt-1.5 text-2xl font-bold tracking-tight md:text-3xl">What our customers say</h2>
            {average ? (
              <p className="mt-2 flex items-center gap-2 text-sm text-muted">
                <Stars rating={average} className="size-4" />
                <span><span className="font-semibold text-ink">{average.toFixed(1)}</span> out of 5 · {count} {count === 1 ? 'review' : 'reviews'}</span>
              </p>
            ) : (
              <p className="mt-2 max-w-md text-[15px] leading-relaxed text-muted">No reviews yet, so be the first. {brand.reviewText}</p>
            )}
          </div>
          <div className="flex items-center gap-2">
            {slider.loop ? (
              <div className="flex gap-2 max-md:order-last">
                <button type="button" onClick={() => slider.move(-1)} aria-label="Previous review" className={`${railButton} hidden md:grid`}><ChevronLeft className="size-5" aria-hidden="true" /></button>
                <button type="button" onClick={slider.toggle} aria-label={slider.playing ? 'Pause the reviews' : 'Play the reviews'} className={`${railButton} grid`}>
                  {slider.playing ? <Pause className="size-[18px]" aria-hidden="true" /> : <Play className="size-[18px]" aria-hidden="true" />}
                </button>
                <button type="button" onClick={() => slider.move(1)} aria-label="Next review" className={`${railButton} hidden md:grid`}><ChevronRight className="size-5" aria-hidden="true" /></button>
              </div>
            ) : null}
            {writeButton}
          </div>
        </div>

        {list.length ? (
          <ul ref={rail} className="no-scrollbar relative mt-6 flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-px-5 px-5 pb-6 pt-2 md:-mx-4 md:mt-6 md:gap-5 md:scroll-px-4 md:px-4">
            {(slider.loop ? [...list, ...list] : list).map((t, i) => (
              <li key={`${t.id}-${i}`} aria-hidden={i >= list.length || undefined} className="flex w-[84%] shrink-0 snap-start sm:w-[48%] lg:w-[calc((100%-3.75rem)/4)]">
                <ReviewCard review={t} withProduct copy={i >= list.length} className="w-full" />
              </li>
            ))}
          </ul>
        ) : (
          <div className="relative mt-6 grid gap-3 px-5 sm:grid-cols-2 md:mt-8 md:gap-5 md:px-0 lg:grid-cols-4" aria-hidden="true">
            {[0, 1, 2, 3].map((i) => (
              <div key={i} className={`rounded-3xl bg-white/70 p-5 ring-1 ring-line/60 ${['', 'hidden sm:block', 'hidden lg:block', 'hidden lg:block'][i]}`}>
                <div className="flex items-center gap-3">
                  <span className="size-12 rounded-xl bg-sand" />
                  <span className="h-2.5 w-28 rounded-full bg-line" />
                </div>
                <div className="mt-4"><Stars rating={0} className="size-3.5" /></div>
                <div className="mt-3 h-2 rounded-full bg-line" />
                <div className="mt-2 h-2 w-4/5 rounded-full bg-line/80" />
                <div className="mt-2 h-2 w-3/5 rounded-full bg-line/60" />
              </div>
            ))}
          </div>
        )}
      </div>
      <ReviewSheet open={writing} onClose={close} />
    </section>
  );
}

function Journal() {
  const { content } = useShop();
  const list = content?.articles ?? [];
  if (!list.length) return null;
  return (
    <section aria-labelledby="journal" className="mt-12 px-5 md:mt-20 md:px-0">
      <SectionHeader id="journal" title="From our journal" action="All articles" onAction={() => go('articles')} />
      <div className="grid gap-3 md:grid-cols-3 md:gap-5">
        {list.map((article, i) => (
          <ArticleCard key={article.slug} article={article} row={i > 0} style={{ animationDelay: `${i * 60}ms` }} />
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
