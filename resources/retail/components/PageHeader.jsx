import { useEffect, useRef, useState } from 'react';
import { PageHero } from '../../shared/PageHero';
import { back } from '../lib/route';
import { useShop } from '../lib/shop';
import { CartButton, PageBar } from './ui';

/**
 * A page's title over its slideshow (Settings, Web content in the admin panel). On phones a slim bar with Back and
 * the cart takes over once the title scrolls away.
 */
export function PageHeader({ page, title, barTitle = title, fallback = 'home', right, showCart = true, ...hero }) {
  const { shop, cartCount } = useShop();
  const mark = useRef(null);
  const [past, setPast] = useState(false);

  useEffect(() => {
    const view = new IntersectionObserver(([entry]) => setPast(!entry.isIntersecting && entry.boundingClientRect.top < 0), { rootMargin: '-60px 0px 0px' });
    view.observe(mark.current);
    return () => view.disconnect();
  }, []);

  const corner = right ?? (showCart ? <CartButton count={cartCount} /> : null);
  return (
    <>
      {past ? <PageBar floating title={barTitle} fallback={fallback} right={right} showCart={showCart} /> : null}
      <PageHero images={shop?.pageImages?.[page] ?? []} title={title} onBack={() => back(fallback)} corner={corner} {...hero} />
      <div ref={mark} aria-hidden="true" />
    </>
  );
}
