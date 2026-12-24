import { useEffect, useState } from 'react';
import { ChevronRight, Heart, House, Info, LayoutGrid, Menu, Newspaper, Phone, ShoppingCart, UserRound, X } from 'lucide-react';
import { assets } from '../lib/api';
import { brand } from '../lib/brand';
import { useShop } from '../lib/shop';

const SQUARE = 'relative inline-flex size-11 shrink-0 items-center justify-center rounded-xl border transition active:scale-95';
const PLAIN = 'border-line bg-white text-brand-800';

/** Phone header on the home page, laid out like ANA Food's: logo, cart and menu. Other pages use PageBar. */
export function MobileHeader() {
  const { shop, customer, categories, cartCount, wishlist } = useShop();
  const [open, setOpen] = useState(false);
  const close = () => setOpen(false);
  const name = shop?.name ?? brand.name;

  useEffect(() => {
    if (!open) return undefined;
    const onKey = (e) => { if (e.key === 'Escape') setOpen(false); };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [open]);

  const links = [
    { page: 'home', label: 'Home', text: brand.tagline, icon: House },
    { page: 'about', label: 'About', text: 'Who we are and where to find us', icon: Info },
    { page: 'shop', label: 'Shop', text: categories.slice(0, 3).join(', ') || brand.all, icon: LayoutGrid },
    { page: 'articles', label: 'Articles', text: 'Tips and ideas from our journal', icon: Newspaper },
    { page: 'contact', label: 'Contact', text: 'Questions, delivery and orders', icon: Phone },
    { page: 'wishlist', label: 'Wishlist', text: 'Everything you’ve saved', icon: Heart, badge: wishlist.length },
  ];

  return (
    <>
      <header className="sticky top-0 z-40 border-b border-t-[3px] border-b-line border-t-brand-800 bg-white/95 pt-[env(safe-area-inset-top)] shadow-[0_6px_22px_-12px_rgb(var(--ink-rgb)/0.25)] backdrop-blur md:hidden">
        <div className="flex h-[60px] items-center justify-between gap-2 px-4">
          <a href="#home" onClick={close} className="flex min-w-0 items-center gap-2.5 rounded-xl pr-1" aria-label={`${name} home`}>
            <img src={assets.logo} alt="" className="h-[50px] w-auto shrink-0 rounded-lg" />
            <span className="truncate text-lg font-bold tracking-tight text-brand-800">{name}</span>
          </a>
          <div className="flex shrink-0 items-center gap-2">
            <a href="#cart" aria-label={`Cart, ${cartCount} items`} className={`${SQUARE} ${PLAIN}`}>
              <ShoppingCart className="size-[19px]" aria-hidden="true" />
              {cartCount ? <span className="absolute -right-1 -top-1 grid min-w-5 place-items-center rounded-full bg-accent px-1 text-[11px] font-bold leading-5 text-white ring-2 ring-white">{cartCount > 99 ? '99+' : cartCount}</span> : null}
            </a>
            <button type="button" onClick={() => setOpen((v) => !v)} aria-label={open ? 'Close menu' : 'Open menu'} aria-expanded={open} aria-controls="phone-menu" className={`${SQUARE} ${open ? 'border-brand-800 bg-brand-800 text-white' : PLAIN}`}>
              {open ? <X className="size-[19px]" aria-hidden="true" /> : <Menu className="size-[19px]" aria-hidden="true" />}
            </button>
          </div>
        </div>

        {open ? (
          <div id="phone-menu" className="absolute inset-x-3 top-[calc(100%+6px)] max-h-[calc(100dvh-9.5rem)] overflow-y-auto rounded-3xl border border-line bg-white shadow-[0_22px_48px_-12px_rgb(var(--ink-rgb)/0.35)] anim-fade-up">
            <nav aria-label="Menu" className="space-y-1 p-2.5">
              {links.map(({ page, label, text, icon: Icon, badge }) => {
                const active = page === 'home';
                return (
                  <a key={page} href={`#${page}`} onClick={close} aria-current={active ? 'page' : undefined} className={`flex items-center gap-3 rounded-2xl px-3 py-2.5 transition ${active ? 'bg-brand-800 text-white' : 'hover:bg-brand-50'}`}>
                    <span className={`grid size-9 shrink-0 place-items-center rounded-xl ${active ? 'bg-white/15' : 'bg-brand-50 text-brand-700'}`}>
                      <Icon className="size-[17px]" aria-hidden="true" />
                    </span>
                    <span className="min-w-0 flex-1">
                      <span className="block text-sm font-bold leading-tight">{label}</span>
                      <span className={`mt-0.5 block truncate text-xs ${active ? 'text-white/80' : 'text-muted'}`}>{text}</span>
                    </span>
                    {badge ? <span className="grid min-w-5 place-items-center rounded-full bg-accent px-1.5 text-[11px] font-bold leading-5 text-white">{badge}</span> : null}
                    <ChevronRight className={`size-4 shrink-0 ${active ? 'text-white/80' : 'text-muted'}`} aria-hidden="true" />
                  </a>
                );
              })}
            </nav>
            <div className="flex items-center justify-between gap-3 border-t border-line bg-brand-50 px-4 py-3">
              <div className="min-w-0">
                <p className="truncate text-[13px] font-bold">{customer ? customer.name : 'Your account'}</p>
                <p className="truncate text-xs text-muted">{customer ? 'Orders, addresses and details' : 'Track orders, check out faster'}</p>
              </div>
              <a href={customer ? '#account' : '#login'} onClick={close} className="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-full bg-brand-700 px-4 text-[13px] font-semibold text-white">
                <UserRound className="size-3.5" aria-hidden="true" /> {customer ? 'My account' : 'Sign in'}
              </a>
            </div>
          </div>
        ) : null}
      </header>
      {/* Outside the header: its blur would otherwise trap this fixed layer inside it. */}
      {open ? <div onClick={close} aria-hidden="true" className="fixed inset-0 z-30 bg-ink/35 md:hidden" /> : null}
    </>
  );
}
