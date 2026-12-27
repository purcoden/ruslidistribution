import { useEffect, useState } from 'react';
import { Check, Heart, ShoppingCart } from 'lucide-react';
import { shortDate } from '../lib/format';
import { href } from '../lib/route';
import { useShop } from '../lib/shop';
import { ProductImage } from './ProductImage';
import { RatingBadge } from './Reviews';
import { Price } from './ui';

function AddButton({ product }) {
  const { quickAdd } = useShop();
  const [added, setAdded] = useState(0);
  const Icon = added ? Check : ShoppingCart;

  useEffect(() => {
    if (!added) return undefined;
    const timer = setTimeout(() => setAdded(0), 1200);
    return () => clearTimeout(timer);
  }, [added]);

  return (
    <button
      type="button"
      disabled={!product.inStock}
      onClick={() => quickAdd(product) && setAdded(Date.now())}
      aria-label={product.inStock ? `Add ${product.name} to cart` : `${product.name} is out of stock`}
      aria-haspopup={product.variants.length > 1 ? 'dialog' : undefined}
      className="relative z-10 grid size-10 shrink-0 place-items-center rounded-full bg-brand-700 text-white transition hover:bg-brand-800 active:scale-90 disabled:bg-sand disabled:text-muted disabled:active:scale-100"
    >
      <Icon className="size-[18px]" aria-hidden="true" />
    </button>
  );
}

export function ProductCard({ product, style }) {
  const { isFavourite, toggleFavourite } = useShop();
  const saved = isFavourite(product);
  const link = href('product', product.id);

  return (
    <article className="group relative flex flex-col overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgb(var(--ink-rgb)/0.05),0_6px_18px_-10px_rgb(var(--ink-rgb)/0.18)] ring-1 ring-line/60 transition duration-300 hover:-translate-y-0.5 hover:shadow-float anim-fade-up" style={style}>
      <div className="relative aspect-[1/0.86] overflow-hidden bg-sand">
        <ProductImage src={product.images[0]} alt="" name={product.name} category={product.category} className="transition duration-500 group-hover:scale-105" />
        {!product.inStock ? (
          <span className="absolute left-2.5 top-2.5 rounded-full bg-ink/85 px-2.5 py-1 text-[11px] font-semibold text-white">Out of stock</span>
        ) : product.onSale ? (
          <span className="absolute left-2.5 top-2.5 rounded-full bg-accent px-2.5 py-1 text-[11px] font-bold text-white">{product.sale ? `−${Math.round(product.sale.percent)}%` : 'Sale'}</span>
        ) : null}
        {product.deals.length ? <span className="absolute inset-x-0 bottom-0 truncate bg-brand-700 px-3 py-1.5 text-[12px] font-semibold text-white">{product.deals[0].label}</span> : null}
        <button
          type="button"
          onClick={() => toggleFavourite(product)}
          aria-label={saved ? `Remove ${product.name} from wishlist` : `Save ${product.name} to wishlist`}
          aria-pressed={saved}
          className={`absolute right-2.5 top-2.5 z-10 grid size-8 place-items-center rounded-full bg-white shadow-sm transition active:scale-90 ${saved ? 'text-brand-700' : 'text-ink hover:text-brand-700'}`}
        >
          <Heart className={`size-[17px] ${saved ? 'fill-current' : ''}`} aria-hidden="true" />
        </button>
      </div>
      <div className="flex flex-1 flex-col px-3 pb-3 pt-2.5">
        <h3 className="line-clamp-2 text-[14px] font-semibold leading-snug md:text-[15px]">
          <a href={link} className="after:absolute after:inset-0 after:rounded-2xl focus:outline-none">
            {product.name}
          </a>
        </h3>
        <RatingBadge rating={product.rating} className="mt-1" />
        <div className="mt-auto flex items-end justify-between gap-2 pt-1">
          <div className="min-w-0">
            {product.size ? <p className="mb-0.5 text-[12px] text-muted">{product.size}</p> : null}
            <Price value={product.price} list={product.onSale ? product.listPrice : null} size="sm" prefix={product.maxPrice > product.price ? 'From ' : ''} />
            {product.unitPrice ? <p className="mt-0.5 text-[11px] text-muted">{product.unitPrice}</p> : null}
            {product.sale?.endsOn ? <p className="mt-0.5 text-[11px] font-semibold text-accent">Sale ends {shortDate(product.sale.endsOn).replace(/ \d{4}$/, '')}</p> : null}
          </div>
          <AddButton product={product} />
        </div>
      </div>
    </article>
  );
}

// Rows are cut to whole ones where there are fewer than five columns: 4 (or 10) on phones, 3 (or 9) on tablets.
const WHOLE_ROWS = {
  5: 'max-md:[&>:nth-child(5)]:hidden md:max-lg:[&>:nth-child(n+4)]:hidden',
  10: 'md:max-lg:[&>:nth-child(10)]:hidden',
};

/**
 * Five columns from 1024px, or three beside a sidebar. Pass preview (5 or 10, the most it shows) for a short selection
 * that links to the full list.
 */
export function ProductGrid({ products, preview, beside = false, className = '' }) {
  return (
    <div className={`grid grid-cols-2 gap-3 sm:gap-4 ${beside ? 'lg:grid-cols-3' : 'md:grid-cols-3 lg:grid-cols-5'} ${WHOLE_ROWS[preview] ?? ''} ${className}`}>
      {products.map((product, i) => (
        <ProductCard key={product.id} product={product} style={{ animationDelay: `${Math.min(i, 8) * 40}ms` }} />
      ))}
    </div>
  );
}
