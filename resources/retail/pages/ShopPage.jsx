import { useEffect, useMemo, useState } from 'react';
import { Search, SlidersHorizontal, X } from 'lucide-react';
import { CategoryIcon } from '../components/CategoryIcon';
import { Pagination, paginate } from '../components/Pagination';
import { ProductGrid } from '../components/ProductCard';
import { Button, EmptyState, PageBar } from '../components/ui';
import { SORTS, searchProducts, sortProducts } from '../lib/catalog';
import { plural } from '../lib/format';
import { go } from '../lib/route';
import { useShop } from '../lib/shop';
import { brand } from '../lib/brand';

const PAGE_SIZE = 20;

export function ShopPage({ query }) {
  const { products, categories } = useShop();
  const category = query.c ?? '';
  const sort = SORTS.some((s) => s.id === query.sort) ? query.sort : 'featured';
  const inStockOnly = query.stock === '1';
  const saleOnly = query.sale === '1';
  const [text, setText] = useState(query.q ?? '');
  const [filtersOpen, setFiltersOpen] = useState(query.filters === '1');

  useEffect(() => setText(query.q ?? ''), [query.q]);

  const update = (changes) => go('shop', null, { c: category, q: query.q, sort: sort === 'featured' ? '' : sort, stock: inStockOnly ? '1' : '', sale: saleOnly ? '1' : '', p: '', ...changes });

  const results = useMemo(() => {
    let list = category ? products.filter((p) => p.category === category) : products;
    if (inStockOnly) list = list.filter((p) => p.inStock);
    if (saleOnly) list = list.filter((p) => p.onSale);
    return sortProducts(searchProducts(list, query.q ?? ''), sort);
  }, [products, category, inStockOnly, saleOnly, query.q, sort]);

  const paged = paginate(results, query.p, PAGE_SIZE);

  const submit = (event) => {
    event.preventDefault();
    update({ q: text.trim() });
  };

  const title = category || (query.q ? `“${query.q}”` : saleOnly ? 'On sale' : brand.all);

  return (
    <div className="pb-8">
      <PageBar title={category || 'Categories'} subtitle={plural(results.length, 'product')} />
      <div className="mx-auto max-w-7xl px-4 md:px-6">
        <div className="hidden pb-2 pt-10 md:block">
          <p className="text-sm font-semibold text-brand-700">Shop</p>
          <h1 className="mt-1 text-4xl font-bold tracking-tight">{title}</h1>
          <p className="mt-2 text-muted">{plural(results.length, 'product')}</p>
        </div>

        <form onSubmit={submit} role="search" className="mt-4 flex gap-2.5 md:mt-6">
          <label className="relative flex-1">
            <span className="sr-only">{brand.search}</span>
            <Search className="pointer-events-none absolute left-4 top-1/2 size-[18px] -translate-y-1/2 text-muted" aria-hidden="true" />
            <input
              type="search"
              value={text}
              onChange={(e) => setText(e.target.value)}
              placeholder={brand.searchHint}
              className="h-12 w-full rounded-2xl border border-line bg-white pl-11 pr-4 text-[15px] placeholder:text-muted/80 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100"
            />
          </label>
          <button
            type="button"
            onClick={() => setFiltersOpen((v) => !v)}
            aria-expanded={filtersOpen}
            className={`inline-flex h-12 shrink-0 items-center gap-2 rounded-2xl border px-4 text-sm font-semibold transition ${filtersOpen ? 'border-brand-300 bg-brand-50 text-brand-800' : 'border-line bg-white text-ink'}`}
          >
            <SlidersHorizontal className="size-[18px]" aria-hidden="true" />
            <span className="hidden sm:inline">Sort &amp; filter</span>
          </button>
        </form>

        {filtersOpen ? (
          <div className="mt-3 flex flex-col gap-4 rounded-3xl bg-white p-4 ring-1 ring-line anim-fade-up sm:flex-row sm:items-center sm:justify-between">
            <div>
              <p className="mb-2 text-xs font-semibold uppercase tracking-wider text-muted">Sort by</p>
              <div className="flex flex-wrap gap-2">
                {SORTS.map((s) => (
                  <button key={s.id} type="button" onClick={() => update({ sort: s.id === 'featured' ? '' : s.id })} aria-pressed={sort === s.id} className={`rounded-full px-3.5 py-2 text-sm font-semibold transition ${sort === s.id ? 'bg-ink text-white' : 'bg-cream text-ink hover:bg-sand'}`}>
                    {s.label}
                  </button>
                ))}
              </div>
            </div>
            <label className="flex cursor-pointer items-center gap-3 text-sm font-semibold">
              <input type="checkbox" checked={inStockOnly} onChange={(e) => update({ stock: e.target.checked ? '1' : '' })} className="size-5 accent-brand-700" />
              In stock only
            </label>
          </div>
        ) : null}

        <nav aria-label="Categories" className="no-scrollbar -mx-4 mt-4 flex gap-2 overflow-x-auto px-4 md:mx-0 md:flex-wrap md:px-0">
          {['', ...categories].map((c) => {
            const active = c === category;
            return (
              <button
                key={c || 'all'}
                type="button"
                onClick={() => update({ c })}
                aria-pressed={active}
                className={`inline-flex h-11 shrink-0 items-center gap-2 rounded-full pl-1.5 pr-4 text-sm font-semibold transition ${active ? 'bg-brand-700 text-white' : 'bg-white text-ink ring-1 ring-line hover:ring-brand-300'}`}
              >
                <span className={`grid size-8 place-items-center rounded-full ${active ? 'bg-white/15' : 'bg-brand-50 text-brand-700'}`}>
                  <CategoryIcon category={c} all={!c} className="size-[17px]" strokeWidth={1.8} />
                </span>
                {c || 'All'}
              </button>
            );
          })}
        </nav>

        {query.q ? (
          <p className="mt-4 flex items-center gap-2 text-sm text-muted">
            Results for <strong className="text-ink">“{query.q}”</strong>
            <button type="button" onClick={() => update({ q: '' })} className="inline-flex items-center gap-1 rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-ink ring-1 ring-line">
              <X className="size-3" aria-hidden="true" /> Clear
            </button>
          </p>
        ) : null}

        {results.length ? (
          <>
            {paged.total > 1 ? <p className="mt-5 text-sm text-muted">Showing {paged.from}–{paged.to} of {results.length}</p> : null}
            <ProductGrid key={paged.page} products={paged.items} className={`${paged.total > 1 ? 'mt-3' : 'mt-5'} xl:grid-cols-5`} />
            <Pagination page={paged.page} total={paged.total} onChange={(p) => { update({ p: p > 1 ? String(p) : '' }); window.scrollTo({ top: 0, behavior: 'smooth' }); }} label="Product pages" />
          </>
        ) : (
          <EmptyState
            icon={Search}
            title="Nothing matches yet"
            message={products.length ? 'Try another word or category.' : 'Our range is being added to the online shop. Please check back soon.'}
            action={products.length ? <Button variant="soft" onClick={() => go('shop')}>Clear filters</Button> : null}
          />
        )}
      </div>
    </div>
  );
}
