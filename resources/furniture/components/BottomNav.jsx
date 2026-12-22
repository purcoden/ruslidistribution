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
    <nav aria-label="Shop" className="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white/95 backdrop-blur pb-safe md:hidden">
      <ul className="mx-auto grid max-w-md grid-cols-4">
        {TABS.map(({ page: target, label, icon: Icon }) => {
          const active = current === target;
          const link = target === 'account' && !customer ? '#login' : `#${target}`;
          return (
            <li key={target}>
              <a href={link} aria-current={active ? 'page' : undefined} className={`relative flex h-16 flex-col items-center justify-center gap-1 text-[11px] font-semibold transition ${active ? 'text-brand-700' : 'text-muted'}`}>
                <span className={`grid h-8 w-12 place-items-center rounded-full transition ${active ? 'bg-brand-50' : ''}`}>
                  <Icon className={`size-[21px] ${active && target === 'wishlist' ? 'fill-current' : ''}`} strokeWidth={active ? 2.2 : 1.9} aria-hidden="true" />
                </span>
                {label}
                {target === 'wishlist' && wishlist.length ? (
                  <span className="absolute right-[calc(50%-22px)] top-2 grid min-w-4 place-items-center rounded-full bg-brand-500 px-1 text-[10px] font-bold leading-4 text-white">{wishlist.length}</span>
                ) : null}
              </a>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}
