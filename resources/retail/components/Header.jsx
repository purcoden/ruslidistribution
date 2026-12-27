import { useEffect, useState } from 'react';
import { Heart, Search, UserRound } from 'lucide-react';
import { ShopLogo } from '../../shared/ShopLogo';
import { assets } from '../lib/api';
import { firstName } from '../lib/format';
import { go } from '../lib/route';
import { useShop } from '../lib/shop';
import { CartButton } from './ui';
import { brand, SHOP_KEY } from '../lib/brand';

const LINKS = [
  { page: 'home', label: 'Home' },
  { page: 'about', label: 'About' },
  { page: 'shop', label: 'Shop' },
  { page: 'articles', label: 'Articles' },
  { page: 'contact', label: 'Contact' },
];

/** The shop's own logo, or the one set for the company with the name next to it. */
export function Logo({ onClick, light = false }) {
  const { shop } = useShop();
  const name = shop?.name ?? brand.name;
  return (
    <a href="#home" onClick={onClick} className="flex min-w-0 items-center gap-3 rounded-xl md:shrink-0" aria-label={`${name} home`}>
      {assets.ownLogo ? (
        <>
          <img src={assets.logo} alt="" className="h-14 w-auto max-w-40 shrink-0 rounded-lg object-contain md:h-16" />
          <span className="truncate text-lg font-extrabold tracking-tight">{name}</span>
        </>
      ) : (
        <ShopLogo shop={SHOP_KEY} light={light} />
      )}
    </a>
  );
}

/** Desktop and tablet header. Phones use MobileHeader (home), PageBar and the bottom navigation instead. */
export function Header({ page }) {
  const { customer, cartCount, wishlist } = useShop();
  const [query, setQuery] = useState('');
  const [scrolled, setScrolled] = useState(false);

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 8);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    return () => window.removeEventListener('scroll', onScroll);
  }, []);

  const submit = (event) => {
    event.preventDefault();
    go('shop', null, { q: query.trim() });
  };

  return (
    <header className={`sticky top-0 z-40 hidden border-b bg-white/95 backdrop-blur transition-shadow md:block ${scrolled ? 'border-line shadow-[0_6px_24px_-18px_rgb(var(--ink-rgb)/0.4)]' : 'border-transparent'}`}>
      <div className="mx-auto flex h-20 max-w-7xl items-center gap-3 px-6 lg:gap-5 xl:gap-10">
        <Logo />
        <nav aria-label="Main" className="flex items-center gap-1">
          {LINKS.map((link) => {
            const active = page === link.page || (link.page === 'shop' && page === 'product') || (link.page === 'articles' && page === 'article');
            return (
              <a
                key={link.page}
                href={`#${link.page}`}
                aria-current={active ? 'page' : undefined}
                className={`rounded-full px-2.5 py-2 lg:px-4 text-[15px] font-semibold transition ${active ? 'bg-white text-brand-800 shadow-sm ring-1 ring-line' : 'text-muted hover:text-ink'}`}
              >
                {link.label}
              </a>
            );
          })}
        </nav>
        <form onSubmit={submit} role="search" className="relative ml-auto hidden max-w-xs flex-1 lg:block">
          <Search className="pointer-events-none absolute left-4 top-1/2 size-[18px] -translate-y-1/2 text-muted" aria-hidden="true" />
          <input
            type="search"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder={`${brand.search}…`}
            aria-label={brand.search}
            className="h-11 w-full rounded-full border border-line bg-white pl-11 pr-4 text-sm placeholder:text-muted/80 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100"
          />
        </form>
        <div className="ml-auto flex items-center gap-2 lg:ml-0">
          <a href="#wishlist" aria-label={`Wishlist, ${wishlist.length} items`} className="relative inline-flex size-11 items-center justify-center rounded-full bg-white text-ink ring-1 ring-line transition hover:text-brand-700">
            <Heart className="size-5" aria-hidden="true" />
            {wishlist.length ? <span className="absolute -right-0.5 -top-0.5 grid min-w-5 place-items-center rounded-full bg-accent px-1 text-[11px] font-bold leading-5 text-white ring-2 ring-white">{wishlist.length}</span> : null}
          </a>
          <CartButton count={cartCount} />
          <a href={customer ? '#account' : '#login'} className="ml-1 inline-flex h-11 items-center gap-2 rounded-full bg-ink px-2 text-sm lg:pr-5 font-semibold text-white transition hover:bg-black">
            <span className="grid size-7 place-items-center rounded-full bg-white/15">
              <UserRound className="size-4" aria-hidden="true" />
            </span>
            <span className="sr-only lg:not-sr-only">{customer ? firstName(customer.name) : 'Sign in'}</span>
          </a>
        </div>
      </div>
    </header>
  );
}
