import { useState } from 'react';
import { standInImage } from '../lib/demoImages';

/** The product photo, or a stand-in picture of the same kind of product while it has none. */
export function ProductImage({ src, alt = '', category, name, className = '', fit = 'cover' }) {
  const [failed, setFailed] = useState(null);
  const url = src && failed !== src ? src : standInImage(name, category);
  return <img src={url} alt={alt} loading="lazy" decoding="async" onError={() => setFailed(src)} className={`h-full w-full ${fit === 'contain' ? 'object-contain' : 'object-cover'} ${className}`} />;
}
