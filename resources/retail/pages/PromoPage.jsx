import { useMemo } from 'react';
import { BadgePercent, CalendarClock, ReceiptText, ShoppingBag, Tag, Truck } from 'lucide-react';
import { Pagination, paginate } from '../components/Pagination';
import { ProductGrid } from '../components/ProductCard';
import { DeliveryCard, PromoCard, useCountdown } from '../components/Promo';
import { PageHeader } from '../components/PageHeader';
import { EmptyState } from '../components/ui';
import { sortCategories } from '../lib/catalog';
import { money, shortDate } from '../lib/format';
import { go } from '../lib/route';
import { useShop } from '../lib/shop';
import { brand } from '../lib/brand';

const PAGE_SIZE = 20;
const SORTS = [
  { id: 'saving', label: 'Biggest saving' },
  { id: 'price-asc', label: 'Price: low to high' },
  { id: 'ending', label: 'Ending soon' },
];

export function PromoPage({ query }) {
  const { shop, products } = useShop();
  const promo = shop?.promo;
  const time = useCountdown(promo?.endsAt);
  const live = promo && !time.over;

  // Promotions with products in the shop; ?d= shows one of them.
  const deals = useMemo(() => (shop?.deals ?? []).filter((d) => products.some((p) => p.deals.some((x) => x.id === d.id))), [shop, products]);
  const deal = deals.find((d) => String(d.id) === query.d) ?? deals[0];
  const dealProducts = useMemo(() => (deal ? products.filter((p) => p.deals.some((x) => x.id === deal.id)) : []), [products, deal]);
  const dealPaged = paginate(dealProducts, query.dp, PAGE_SIZE);
  const dealUpdate = (changes) => go('promo', null, { ...query, dp: '', ...changes });

  const onSale = useMemo(() => products.filter((p) => p.onSale), [products]);
  const categories = useMemo(() => sortCategories([...new Set(onSale.map((p) => p.category))]), [onSale]);
  const category = categories.includes(query.c) ? query.c : '';
  const sort = SORTS.some((s) => s.id === query.sort) ? query.sort : 'saving';
  const list = useMemo(() => {
    const rows = category ? onSale.filter((p) => p.category === category) : [...onSale];
    const ends = (p) => p.sale?.endsOn ?? '9999';
    return rows.sort((a, b) => (sort === 'price-asc' ? a.price - b.price : sort === 'ending' ? ends(a).localeCompare(ends(b)) : b.saving / b.listPrice - a.saving / a.listPrice));
  }, [onSale, category, sort]);
  const paged = paginate(list, query.p, PAGE_SIZE);
  const update = (changes) => go('promo', null, { d: query.d, dp: query.dp, c: category, sort: sort === 'saving' ? '' : sort, p: '', ...changes });
  const biggest = onSale.reduce((max, p) => Math.max(max, p.sale?.percent ?? (p.listPrice ? Math.round((p.saving / p.listPrice) * 100) : 0)), 0);

  return (
    <div className="pb-12">
      <PageHeader page="promo" eyebrow="Offers" title="Promo & sale" subtitle={<>{live ? `Code ${promo.code} and ` : ''}{onSale.length ? `${onSale.length} ${brand.item[1]} at sale prices` : live ? 'our current offers' : 'Our current offers'}.</>} />
      <div className="mx-auto max-w-7xl px-4 md:px-6">
        {live || !deal ? <section aria-labelledby="promo-code" className="mt-4 grid gap-4 md:mt-6 md:grid-cols-5 md:gap-6">
          <h2 id="promo-code" className="sr-only">Promo code</h2>
          {live ? <PromoCard promo={promo} time={time} details={false} className="md:col-span-3" /> : <DeliveryCard shop={shop} className="md:col-span-3" />}
          <div className="rounded-[28px] bg-cream p-6 ring-1 ring-line/70 md:col-span-2 md:p-8">
            {live ? (
              <>
                <h3 className="text-lg font-bold">How to use it</h3>
                <ol className="mt-4 space-y-4">
                  {[
                    [ShoppingBag, `Add ${brand.item[1]} to your cart`, promo.minSubtotal ? `Spend ${money(promo.minSubtotal)} or more before GST.` : 'Any amount, sale items included.'],
                    [Tag, `Enter ${promo.code} at checkout`, 'Type or paste it in the promo code box.'],
                    [BadgePercent, `${Math.round(promo.percent)}% comes off`, 'Taken off the goods in your order, on top of sale prices.'],
                  ].map(([Icon, title, text], i) => (
                    <li key={title} className="flex gap-3.5">
                      <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-white text-brand-700 ring-1 ring-line"><Icon className="size-5" aria-hidden="true" /></span>
                      <div>
                        <p className="text-[15px] font-semibold"><span className="sr-only">Step {i + 1}: </span>{title}</p>
                        <p className="text-sm text-muted">{text}</p>
                      </div>
                    </li>
                  ))}
                </ol>
                <h3 className="mt-6 text-sm font-bold uppercase tracking-wider text-muted">Good to know</h3>
                <ul className="mt-2 space-y-1.5 text-sm text-ink/80">
                  <li className="flex gap-2"><CalendarClock className="mt-0.5 size-4 shrink-0 text-brand-700" aria-hidden="true" />Valid until the end of {shortDate(promo.validUntil)}.</li>
                  <li className="flex gap-2"><Truck className="mt-0.5 size-4 shrink-0 text-brand-700" aria-hidden="true" />The delivery fee isn’t discounted.</li>
                  {deals.length ? <li className="flex gap-2"><BadgePercent className="mt-0.5 size-4 shrink-0 text-brand-700" aria-hidden="true" />Items already in a promotion don’t get the code as well.</li> : null}
                  <li className="flex gap-2"><ReceiptText className="mt-0.5 size-4 shrink-0 text-brand-700" aria-hidden="true" />One promo code per order{promo.limited ? ', while uses last' : ''}.</li>
                </ul>
              </>
            ) : (
              <>
                <h3 className="text-lg font-bold">No promo code right now</h3>
                <p className="mt-2 text-[15px] leading-relaxed text-muted">Sale prices below are already taken off — no code needed. New codes appear here and on our home page.</p>
              </>
            )}
          </div>
        </section> : null}

        {deal ? (
          <section aria-labelledby="deals-title" className="mt-10 md:mt-14">
            <h2 id="deals-title" className="text-xl font-bold tracking-tight md:text-2xl">Promotions</h2>
            <p className="mt-1 text-sm text-muted">Taken off in your cart. No code needed, one promotion per item.</p>
            {deals.length > 1 ? (
              <nav aria-label="Promotions" className="no-scrollbar -mx-4 mt-4 flex gap-2 overflow-x-auto px-4 md:mx-0 md:flex-wrap md:px-0">
                {deals.map((d) => (
                  <button key={d.id} type="button" onClick={() => dealUpdate({ d: d.id })} aria-pressed={d.id === deal.id}
                    className={`h-11 shrink-0 rounded-full px-4 text-sm font-semibold transition ${d.id === deal.id ? 'bg-brand-700 text-white' : 'bg-white text-ink ring-1 ring-inset ring-line hover:bg-cream'}`}>
                    {d.label}
                  </button>
                ))}
              </nav>
            ) : null}
            <p className="mt-4 text-[15px]"><strong className="font-semibold">{deal.name}</strong><span className="text-muted">{deals.length > 1 ? '' : ` · ${deal.label}`}{deal.endsOn ? ` · until ${shortDate(deal.endsOn)}` : ''}</span></p>
            <ProductGrid key={`${deal.id}-${dealPaged.page}`} products={dealPaged.items} className="mt-4" />
            <Pagination page={dealPaged.page} total={dealPaged.total} onChange={(p) => { dealUpdate({ dp: p > 1 ? String(p) : '' }); document.getElementById('deals-title')?.scrollIntoView({ behavior: 'smooth' }); }} label="Promotion pages" />
          </section>
        ) : null}

        <section aria-labelledby="sale-title" className="mt-10 md:mt-14">
          <div className="flex flex-wrap items-end justify-between gap-3">
            <div>
              <h2 id="sale-title" className="text-xl font-bold tracking-tight md:text-2xl">On sale now</h2>
              <p className="mt-1 text-sm text-muted">{onSale.length ? `${onSale.length} ${onSale.length === 1 ? brand.item[0] : brand.item[1]}${biggest ? `, up to ${Math.round(biggest)}% off` : ''}. Prices already reduced.` : 'Nothing on sale at the moment.'}</p>
            </div>
            {onSale.length > 1 ? (
              <label className="flex items-center gap-2 text-sm">
                <span className="text-muted">Sort</span>
                <select value={sort} onChange={(e) => update({ sort: e.target.value === 'saving' ? '' : e.target.value })} className="h-11 rounded-xl border border-line bg-white px-3 text-sm font-semibold focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                  {SORTS.map((s) => <option key={s.id} value={s.id}>{s.label}</option>)}
                </select>
              </label>
            ) : null}
          </div>

          {categories.length > 1 ? (
            <nav aria-label="Sale categories" className="no-scrollbar -mx-4 mt-4 flex gap-2 overflow-x-auto px-4 md:mx-0 md:px-0">
              {['', ...categories].map((c) => (
                <button key={c || 'all'} type="button" onClick={() => update({ c })} aria-pressed={category === c}
                  className={`h-10 shrink-0 rounded-full px-4 text-sm font-semibold transition ${category === c ? 'bg-brand-700 text-white' : 'bg-white text-ink ring-1 ring-inset ring-line hover:bg-cream'}`}>
                  {c || 'All'} <span className={category === c ? 'text-white/70' : 'text-muted'}>{c ? onSale.filter((p) => p.category === c).length : onSale.length}</span>
                </button>
              ))}
            </nav>
          ) : null}

          {list.length ? (
            <>
              <ProductGrid key={`${category}-${sort}-${paged.page}`} products={paged.items} className="mt-5" />
              <Pagination page={paged.page} total={paged.total} onChange={(p) => { update({ p: p > 1 ? String(p) : '' }); window.scrollTo({ top: 0, behavior: 'smooth' }); }} label="Sale pages" />
            </>
          ) : (
            <EmptyState icon={BadgePercent} title="No sale items right now" message="Check back soon, or browse the full range." action={<a href="#shop" className="font-semibold text-brand-700">{brand.browse}</a>} />
          )}
        </section>
      </div>
    </div>
  );
}
