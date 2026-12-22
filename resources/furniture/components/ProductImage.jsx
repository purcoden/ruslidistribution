import { useState } from 'react';
import { CategoryIcon } from './CategoryIcon';

/** The product photo, or a calm placeholder drawn from its category when there is none. */
export function ProductImage({ src, alt = '', category, className = '', fit = 'cover', iconClass = 'size-1/3' }) {
  const [failed, setFailed] = useState(false);
  if (src && !failed) {
    return <img src={src} alt={alt} loading="lazy" decoding="async" onError={() => setFailed(true)} className={`h-full w-full ${fit === 'contain' ? 'object-contain' : 'object-cover'} ${className}`} />;
  }
  return (
    <div className={`grid h-full w-full place-items-center bg-[radial-gradient(circle_at_50%_40%,#fff_0%,#f3e8db_70%)] text-brand-300 ${className}`} role={alt ? 'img' : undefined} aria-label={alt || undefined}>
      <CategoryIcon category={category} className={iconClass} strokeWidth={1.25} />
    </div>
  );
}
