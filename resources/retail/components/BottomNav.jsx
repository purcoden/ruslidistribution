import { Heart, House, LayoutGrid, UserRound } from 'lucide-react';
import { useShop } from '../lib/shop';

const TABS = [
  { page: 'home', label: 'Home', icon: House },
  { page: 'shop', label: 'Categories', icon: LayoutGrid },
  { page: 'wishlist', label: 'Wishlist', icon: Heart },
  { page: 'account', label: 'Profile', icon: UserRound },
];

export function BottomNav({ page }) {
  const { wishlist, customer } = useShop();
  const current = page === 'product' ? 'shop' : ['login', 'register', 'forgot', 'reset'].includes(page) ? 'account' : page;
  return (
    <nav aria-label="Shop" className="fixed inset-x-0 bottom-0 z-40 bg-white/95 shadow-[0_-6px_24px_-14px_rgb(var(--ink-rgb)/0.3)] backdrop-blur pb-safe md:hidden">
      <ul className="mx-auto grid max-w-md grid-cols-4">
        {TABS.map(({ page: target, label, icon: Icon }) => {
          const active = current === target;
          const link = target === 'account' && !customer ? '#login' : `#${target}`;
          return (
            <li key={target}>
              <a href={link} aria-current={active ? 'page' : undefined} className={`relative flex h-16 flex-col items-center justify-center gap-1 text-[11px] font-medium transition ${active ? 'text-brand-700' : 'text-ink/60'}`}>
                <Icon className={`size-[22px] ${active ? 'fill-brand-700/15' : ''}`} strokeWidth={active ? 2.1 : 1.7} aria-hidden="true" />
                {label}
                {target === 'wishlist' && wishlist.length ? (
                  <span className="absolute right-[calc(50%-20px)] top-2 grid min-w-4 place-items-center rounded-full bg-accent px-1 text-[10px] font-bold leading-4 text-white">{wishlist.length}</span>
                ) : null}
              </a>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}
