import { useEffect, useState } from 'react';

/** An <img> that swaps to a fallback picture when its file can't be loaded (moved, deleted or not linked yet). */
export function SafeImage({ src, fallback, alt = '', ...props }) {
  const [failed, setFailed] = useState(false);
  useEffect(() => setFailed(false), [src]);
  const url = src && !failed ? src : fallback;
  if (!url) return null;
  return <img src={url} alt={alt} onError={() => (url === fallback ? undefined : setFailed(true))} {...props} />;
}
