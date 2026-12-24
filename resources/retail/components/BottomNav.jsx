import { Heart, House, LayoutGrid, ShoppingBag, UserRound } from 'lucide-react';
import { useShop } from '../lib/shop';

const BADGE = 'absolute grid place-items-center rounded-full bg-red-600 font-bold tabular-nums text-white';

function Tab({ link, label, icon: Icon, active, badge = 0 }) {
  return (
    <li>
      <a href={link} aria-current={active ? 'page' : undefined} className={`flex h-[60px] flex-col items-center justify-center gap-0.5 whitespace-nowrap rounded-2xl text-[11px] transition-colors ${active ? 'font-semibold text-bar-active' : 'font-medium text-white/80'}`}>
        <span className="relative">
          <Icon className={`size-5 ${active && Icon === Heart ? 'fill-current' : ''}`} aria-hidden="true" />
          {badge ? <span className={`${BADGE} -right-2.5 -top-1.5 min-w-4 px-1 text-[10px] leading-4`}>{badge > 99 ? '99+' : badge}</span> : null}
        </span>
        {label}
      </a>
    </li>
  );
}

/** Floating phone navigation, laid out like ANA Food's: a rounded bar with the cart raised in the middle. */
export function BottomNav({ page }) {
  const { wishlist, customer, cartCount } = useShop();
  return (
    <nav aria-label="Shop" className="fixed inset-x-3 bottom-[max(env(safe-area-inset-bottom),12px)] z-40 mx-auto max-w-[430px] rounded-[26px] border border-white/15 bg-gradient-to-r from-brand-900 via-brand-800 to-brand-900 px-2 shadow-[0_14px_34px_-4px_rgb(var(--ink-rgb)/0.55),0_4px_12px_-2px_rgb(var(--ink-rgb)/0.3)] md:hidden">
      <ul className="grid grid-cols-5 items-center">
        <Tab link="#home" label="Home" icon={House} active={page === 'home'} />
        <Tab link="#shop" label="Categories" icon={LayoutGrid} active={page === 'shop'} />
        <li className="flex justify-center">
          <a href="#cart" aria-label={`Cart, ${cartCount} items`} aria-current={page === 'cart' ? 'page' : undefined} className="relative -mt-6 grid size-[54px] place-items-center rounded-full bg-bar-cart text-white shadow-[0_10px_24px_-4px_rgba(0,0,0,0.45)] ring-4 ring-brand-800 transition-transform active:scale-95">
            <ShoppingBag className="size-[22px]" aria-hidden="true" />
            {cartCount ? <span className={`${BADGE} -right-1 -top-1 min-w-5 px-1 text-[11px] leading-5`}>{cartCount > 99 ? '99+' : cartCount}</span> : null}
          </a>
        </li>
        <Tab link="#wishlist" label="Wishlist" icon={Heart} active={page === 'wishlist'} badge={wishlist.length} />
        <Tab link={customer ? '#account' : '#login'} label={customer ? 'Account' : 'Login'} icon={UserRound} active={page === 'account'} />
      </ul>
    </nav>
  );
}
