import { BadgeCheck, Star } from 'lucide-react';
import { initials, shortDate } from '../lib/format';
import { href } from '../lib/route';
import { ProductImage } from './ProductImage';

export function Stars({ rating, className = 'size-4' }) {
  const rounded = Math.round(rating ?? 0);
  return (
    <span className="flex gap-0.5" role="img" aria-label={`${rating} out of 5 stars`}>
      {[1, 2, 3, 4, 5].map((n) => (
        <Star key={n} className={`${className} ${n <= rounded ? 'fill-[#F5A524] text-[#F5A524]' : 'fill-line text-line'}`} aria-hidden="true" />
      ))}
    </span>
  );
}

/** "★ 4.7 (12)" for product cards. */
export function RatingBadge({ rating, className = '' }) {
  if (!rating?.count) return null;
  return (
    <p className={`flex items-center gap-1 text-[12px] text-muted ${className}`}>
      <Star className="size-3.5 fill-[#F5A524] text-[#F5A524]" aria-hidden="true" />
      <span className="font-semibold text-ink">{rating.average ?? '–'}</span>
      <span>({rating.count})</span>
      <span className="sr-only">{rating.count === 1 ? 'review' : 'reviews'}</span>
    </p>
  );
}

/** One review. With withProduct, the product it is about leads the card and links to it. A copy skips the tab order. */
export function ReviewCard({ review, withProduct = false, copy = false, className = '' }) {
  return (
    <article className={`group relative flex flex-col rounded-3xl bg-white p-5 shadow-card ring-1 ring-line/60 transition duration-300 ease-out hover:shadow-[0_18px_32px_-18px_rgb(var(--ink-rgb)/0.35)] hover:ring-brand-300 motion-safe:hover:-translate-y-1.5 ${className}`}>
      {withProduct && review.productId ? (
        <a href={href('product', review.productId)} tabIndex={copy ? -1 : undefined} className="mb-4 flex items-center gap-3 rounded-2xl after:absolute after:inset-0 after:rounded-3xl">
          <span className="size-14 shrink-0 overflow-hidden rounded-xl bg-sand [&_img]:transition-transform [&_img]:duration-500 motion-safe:group-hover:[&_img]:scale-110">
            <ProductImage src={review.productImage} name={review.productName} alt="" />
          </span>
          <span className="min-w-0">
            <span className="block text-xs text-muted">Review of</span>
            <span className="line-clamp-1 text-[15px] font-semibold transition-colors group-hover:text-brand-700">{review.productName}</span>
          </span>
        </a>
      ) : null}
      <div className="flex items-center justify-between gap-3">
        {review.rating ? <Stars rating={review.rating} /> : <span />}
        {review.date ? <time dateTime={review.date} className="text-xs text-muted">{shortDate(review.date)}</time> : null}
      </div>
      <blockquote className="mt-3 flex-1 text-[15px] leading-relaxed text-ink/85">“{review.quote}”</blockquote>
      <footer className="mt-5 flex items-center gap-3">
        <span className="grid size-9 shrink-0 place-items-center rounded-full bg-brand-100 text-[13px] font-bold text-brand-800" aria-hidden="true">{initials(review.name)}</span>
        <div className="min-w-0">
          <p className="flex flex-wrap items-center gap-x-1.5 text-sm font-semibold">
            {review.name}
            {review.verified ? (
              <span className="inline-flex items-center gap-0.5 text-xs font-medium text-leaf">
                <BadgeCheck className="size-3.5" aria-hidden="true" /> Verified buyer
              </span>
            ) : null}
          </p>
          {review.location ? <p className="truncate text-xs text-muted">{review.location}</p> : null}
        </div>
      </footer>
    </article>
  );
}
