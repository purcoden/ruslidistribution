import { Heart, Plus } from 'lucide-react';
import { href } from '../lib/route';
import { useShop } from '../lib/shop';
import { ProductImage } from './ProductImage';
import { Price } from './ui';

export function ProductCard({ product, style }) {
  const { isFavourite, toggleFavourite, addToCart } = useShop();
  const saved = isFavourite(product);
  const single = product.variants.length === 1;
  const link = href('product', product.id);

  return (
    <article className="group relative flex flex-col overflow-hidden rounded-3xl bg-white p-2 shadow-card ring-1 ring-line/60 transition duration-300 hover:-translate-y-1 hover:shadow-float anim-fade-up" style={style}>
      <div className="relative aspect-square overflow-hidden rounded-[20px] bg-sand">
        <ProductImage src={product.images[0]} alt="" category={product.category} className="transition duration-500 group-hover:scale-105" />
        {!product.inStock ? (
          <span className="absolute left-2.5 top-2.5 rounded-full bg-ink/85 px-2.5 py-1 text-[11px] font-semibold text-white">Out of stock</span>
        ) : product.onSale ? (
          <span className="absolute left-2.5 top-2.5 rounded-full bg-brand-500 px-2.5 py-1 text-[11px] font-bold text-white">Sale</span>
        ) : null}
        <button
          type="button"
          onClick={() => toggleFavourite(product)}
          aria-label={saved ? `Remove ${product.name} from wishlist` : `Save ${product.name} to wishlist`}
          aria-pressed={saved}
          className={`absolute right-2.5 top-2.5 z-10 grid size-9 place-items-center rounded-full bg-white/95 shadow-sm transition active:scale-90 ${saved ? 'text-brand-600' : 'text-ink hover:text-brand-600'}`}
        >
          <Heart className={`size-[18px] ${saved ? 'fill-current' : ''}`} aria-hidden="true" />
        </button>
      </div>
      <div className="flex flex-1 flex-col px-2 pb-2 pt-3">
        <p className="text-[11px] font-semibold uppercase tracking-wider text-muted">{product.category}</p>
        <h3 className="mt-0.5 line-clamp-2 text-[15px] font-semibold leading-snug">
          <a href={link} className="after:absolute after:inset-0 after:rounded-3xl focus:outline-none">
            {product.name}
          </a>
        </h3>
        {product.colours.length > 1 ? (
          <div className="mt-2 flex items-center gap-1.5" aria-label={`${product.colours.length} colours`}>
            {product.colours.slice(0, 5).map((c) => (
              <span key={c.value} title={c.value} className="size-3.5 rounded-full ring-1 ring-black/10" style={{ background: c.hex ?? '#E8DCCD' }} />
            ))}
            {product.colours.length > 5 ? <span className="text-[11px] text-muted">+{product.colours.length - 5}</span> : null}
          </div>
        ) : null}
        <div className="mt-auto flex items-end justify-between gap-2 pt-2">
          <div>
            {product.maxPrice > product.price ? <span className="block text-[11px] text-muted">From</span> : null}
            <Price value={product.price} list={product.onSale ? product.listPrice : null} size="sm" />
          </div>
          {single && product.inStock ? (
            <button
              type="button"
              onClick={() => addToCart(product.variants[0].id, 1)}
              aria-label={`Add ${product.name} to cart`}
              className="relative z-10 grid size-9 shrink-0 place-items-center rounded-full bg-brand-700 text-white shadow-[0_6px_14px_-6px_rgb(184_77_4/0.8)] transition hover:bg-brand-800 active:scale-90"
            >
              <Plus className="size-[18px]" aria-hidden="true" />
            </button>
          ) : null}
        </div>
      </div>
    </article>
  );
}

export function ProductGrid({ products, className = '' }) {
  return (
    <div className={`grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4 ${className}`}>
      {products.map((product, i) => (
        <ProductCard key={product.id} product={product} style={{ animationDelay: `${Math.min(i, 8) * 40}ms` }} />
      ))}
    </div>
  );
}
