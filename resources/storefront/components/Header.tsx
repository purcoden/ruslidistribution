import logoUrl from '../assets/logo.png';
import React, { useState } from 'react';
import {
  ChevronRight,
  Heart,
  Home,
  Info,
  LayoutGrid,
  Menu,
  MonitorSmartphone,
  PauseCircle,
  Phone,
  ShoppingBag,
  ShoppingCart,
  User,
  X,
} from 'lucide-react';
import { AppView, AuthUser } from '../types/distributor';

interface HeaderProps {
  activeView: AppView;
  onNavigate: (view: AppView) => void;
  onOpenCartSheet: () => void;
  onlineCartCount: number;
  wishlistCount: number;
  heldOrdersCount: number;
  /** The signed-in customer. Staff signed in to the admin panel still see Login / Register. */
  currentUser: AuthUser | null;
  onOpenHeldOrders: () => void;
  /** Staff signed in: show the cashier and partner links. */
  isStaff: boolean;
}

const DESKTOP_NAV: { id: AppView; label: string }[] = [
  { id: 'home', label: 'Home' },
  { id: 'about', label: 'About' },
  { id: 'categories', label: 'Categories' },
  { id: 'contact', label: 'Contact' },
  { id: 'pos', label: 'POS Kasir' },
];

export const Header: React.FC<HeaderProps> = ({
  activeView,
  onNavigate,
  onOpenCartSheet,
  onlineCartCount,
  wishlistCount,
  heldOrdersCount,
  currentUser,
  onOpenHeldOrders,
  isStaff,
}) => {
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  const isProfileActive =
    activeView === 'account' ||
    activeView === 'orders' ||
    activeView === 'partners';
  const visibleNav = isStaff ? DESKTOP_NAV : DESKTOP_NAV.filter((item) => item.id !== 'pos');

  const handleMobileNav = (view: AppView) => {
    setMobileMenuOpen(false);
    onNavigate(view);
  };

  const mobileDrawerLinks: {
    id: AppView;
    label: string;
    subtitle: string;
    icon: React.ReactNode;
    badge?: number;
  }[] = [
    {
      id: 'home',
      label: 'Home',
      subtitle: 'Featured products & active promos',
      icon: <Home className="w-4 h-4" aria-hidden="true" />,
    },
    {
      id: 'about',
      label: 'About Us',
      subtitle: 'Our Bangka heritage & Hornsby depot',
      icon: <Info className="w-4 h-4" aria-hidden="true" />,
    },
    {
      id: 'categories',
      label: 'Categories',
      subtitle: 'Fish crackers, white pepper & shallots',
      icon: <LayoutGrid className="w-4 h-4" aria-hidden="true" />,
    },
    {
      id: 'contact',
      label: 'Contact Us',
      subtitle: 'Wholesale price list & support',
      icon: <Phone className="w-4 h-4" aria-hidden="true" />,
    },
    {
      id: 'wishlist',
      label: 'Wishlist',
      subtitle: 'Saved ANA Foods favourites',
      icon: <Heart className="w-4 h-4" aria-hidden="true" />,
      badge: wishlistCount > 0 ? wishlistCount : undefined,
    },
    ...(isStaff
      ? [
          {
            id: 'pos' as AppView,
            label: 'POS Kasir',
            subtitle: 'Warehouse counter & quick billing',
            icon: <MonitorSmartphone className="w-4 h-4" aria-hidden="true" />,
          },
          {
            id: 'partners' as AppView,
            label: 'Partners',
            subtitle: 'Trade customers & account balances',
            icon: <MonitorSmartphone className="w-4 h-4" aria-hidden="true" />,
          },
        ]
      : []),
  ];

  return (
    <>
      {/* Mobile Top Brand Header (Home) */}
      {activeView === 'home' && (
        <header className="md:hidden sticky top-0 z-40 bg-[#FAF8F3]/95 backdrop-blur-md border-t-[3px] border-t-[#0B3E1D] border-b border-[#E3DFD3] shadow-[0_6px_22px_-10px_rgba(11,62,29,0.16)]">
          <div className="px-4 h-[58px] flex items-center justify-between gap-2">
            <button
              type="button"
              onClick={() => handleMobileNav('home')}
              className="flex items-center gap-2.5 text-left whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#3D7B1B] rounded-xl pr-1"
            >
              <img
                src={logoUrl}
                alt="ANA Food Logo"
                referrerPolicy="no-referrer"
                width={38}
                height={50}
                className="h-[50px] w-[38px] object-contain shrink-0"
              />
              <span className="font-display text-lg font-bold tracking-tight text-[#0B3E1D] whitespace-nowrap">
                ANA Foods
              </span>
            </button>

            <div className="flex items-center gap-2 shrink-0">
              <button
                type="button"
                onClick={() => {
                  setMobileMenuOpen(false);
                  onOpenCartSheet();
                }}
                aria-label={`Shopping cart (${onlineCartCount} items)`}
                className="relative w-10 h-10 rounded-xl bg-white border border-[#E3DFD3] text-[#0B3E1D] hover:bg-[#EAF3DD] hover:text-[#3D7B1B] inline-flex items-center justify-center transition-colors shadow-2xs"
              >
                <ShoppingCart className="w-4.5 h-4.5" aria-hidden="true" />
                {onlineCartCount > 0 && (
                  <span className="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-[#3D7B1B] text-white ring-2 ring-[#FAF8F3] text-[10px] font-bold flex items-center justify-center tabular-nums">
                    {onlineCartCount}
                  </span>
                )}
              </button>

              <button
                type="button"
                onClick={() => setMobileMenuOpen((prev) => !prev)}
                aria-label={mobileMenuOpen ? 'Close menu' : 'Open menu'}
                aria-expanded={mobileMenuOpen}
                className={`w-10 h-10 rounded-xl border inline-flex items-center justify-center transition-colors shadow-2xs ${
                  mobileMenuOpen
                    ? 'bg-[#0B3E1D] border-[#0B3E1D] text-white'
                    : 'bg-white border-[#E3DFD3] text-[#0B3E1D] hover:bg-[#EAF3DD] hover:text-[#3D7B1B]'
                }`}
              >
                {mobileMenuOpen ? (
                  <X className="w-4.5 h-4.5" aria-hidden="true" />
                ) : (
                  <Menu className="w-4.5 h-4.5" aria-hidden="true" />
                )}
              </button>
            </div>
          </div>

          {mobileMenuOpen && (
            <>
              <div
                aria-hidden="true"
                onClick={() => setMobileMenuOpen(false)}
                className="fixed inset-x-0 top-[61px] bottom-0 bg-[#071D0F]/35 backdrop-blur-[1px] z-30"
              />
              <div className="absolute inset-x-3 top-[64px] z-40 rounded-[24px] bg-white border border-[#E2DFD5] shadow-[0_22px_48px_-12px_rgba(11,62,29,0.28)] overflow-hidden">
                <div className="p-2.5 space-y-1">
                  {mobileDrawerLinks.map((item) => {
                    const isItemActive = item.id === activeView;

                    return (
                      <button
                        key={item.id}
                        type="button"
                        onClick={() => handleMobileNav(item.id)}
                        className={`w-full px-3 py-2.5 rounded-2xl flex items-center justify-between gap-3 text-left transition-colors ${
                          isItemActive
                            ? 'bg-[#0B3E1D] text-white'
                            : 'hover:bg-[#F5F7F2] text-[#102A1C]'
                        }`}
                      >
                        <div className="flex items-center gap-3 min-w-0">
                          <span
                            className={`w-9 h-9 rounded-xl inline-flex items-center justify-center shrink-0 ${
                              isItemActive
                                ? 'bg-[#3D7B1B] text-[#C8F26B]'
                                : 'bg-[#EAF3DD] text-[#3D7B1B]'
                            }`}
                          >
                            {item.icon}
                          </span>
                          <div className="min-w-0">
                            <p className="font-display text-sm font-bold leading-tight">
                              {item.label}
                            </p>
                            <p
                              className={`text-[11px] truncate mt-0.5 ${
                                isItemActive ? 'text-[#CBE2BD]' : 'text-[#6A7B71]'
                              }`}
                            >
                              {item.subtitle}
                            </p>
                          </div>
                        </div>

                        <div className="flex items-center gap-2 shrink-0">
                          {typeof item.badge === 'number' && (
                            <span className="min-w-[20px] h-5 px-1.5 rounded-full bg-[#DC2626] text-white text-[10px] font-bold inline-flex items-center justify-center tabular-nums">
                              {item.badge}
                            </span>
                          )}
                          <ChevronRight
                            className={`w-4 h-4 ${
                              isItemActive ? 'text-[#C8F26B]' : 'text-[#8A9990]'
                            }`}
                            aria-hidden="true"
                          />
                        </div>
                      </button>
                    );
                  })}
                </div>

                {/* Member Account Action Bar */}
                <div className="bg-[#F6F8F2] border-t border-[#E6ECE0] px-4 py-3 flex items-center justify-between gap-3">
                  <div className="min-w-0">
                    <p className="text-xs font-bold text-[#0B3E1D] truncate">
                      {currentUser ? currentUser.storeName : 'Member Pricing'}
                    </p>
                    <p className="text-[11px] text-[#5D7064] truncate">
                      {currentUser
                        ? 'Reseller & wholesale portal active'
                        : 'Sign in for reseller & wholesale rates'}
                    </p>
                  </div>
                  <button
                    type="button"
                    onClick={() => handleMobileNav('account')}
                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-[#3D7B1B] hover:bg-[#2E6113] text-white text-xs font-semibold shrink-0 shadow-xs transition-colors whitespace-nowrap"
                  >
                    <User className="w-3.5 h-3.5" aria-hidden="true" />
                    <span>{currentUser ? 'My Account' : 'Login / Register'}</span>
                  </button>
                </div>
              </div>
            </>
          )}
        </header>
      )}

      {/* Desktop Sticky Architectural 3-Zone Header */}
      <header className="hidden md:block sticky top-0 z-40 bg-[#FAF8F3]/95 backdrop-blur-md border-t-[3px] border-t-[#0B3E1D] border-b border-[#E3DFD3] shadow-[0_8px_26px_-14px_rgba(11,62,29,0.16)]">
        <div className="max-w-[1380px] mx-auto px-6 h-[72px] flex items-center justify-between gap-8">
          {/* Zone 1: Brand Lockup */}
          <button
            type="button"
            onClick={() => onNavigate('home')}
            className="flex items-center gap-3 text-left whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#3D7B1B] rounded-xl pr-2 group"
          >
            <img
              src={logoUrl}
              alt="ANA Food Logo"
              referrerPolicy="no-referrer"
              width={48}
              height={64}
              className="h-16 w-12 object-contain shrink-0 transition-transform group-hover:scale-105"
            />
            <span className="font-display text-[21px] font-bold tracking-tight text-[#0B3E1D] whitespace-nowrap">
              ANA Foods
            </span>
          </button>

          {/* Zone 2: Clean Editorial Center Navigation with Bottom Active Underline */}
          <nav
            aria-label="Primary navigation"
            className="flex items-center gap-8 h-full text-[15px]"
          >
            {visibleNav.map((item) => {
              const isActive =
                activeView === item.id ||
                (item.id === 'home' && activeView === 'product-detail');

              return (
                <button
                  key={item.id}
                  type="button"
                  onClick={() => onNavigate(item.id)}
                  className={`relative h-full inline-flex items-center whitespace-nowrap shrink-0 px-1 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#3D7B1B] rounded-md ${
                    isActive
                      ? 'text-[#0B3E1D] font-semibold'
                      : 'text-[#526559] font-medium hover:text-[#0B3E1D]'
                  }`}
                >
                  <span>{item.label}</span>
                  {isActive && (
                    <span
                      aria-hidden="true"
                      className="absolute left-0 right-0 bottom-0 h-[3px] rounded-t-full bg-[#3D7B1B]"
                    />
                  )}
                </button>
              );
            })}
          </nav>

          {/* Zone 3: Wishlist, Cart, and Account Controls */}
          <div className="flex items-center gap-2.5 shrink-0">
            {activeView === 'pos' && (
              <button
                type="button"
                onClick={onOpenHeldOrders}
                className="inline-flex items-center gap-1.5 px-3.5 h-10 text-xs font-semibold rounded-xl bg-[#EAF3DD] border border-[#CFE0B9] text-[#0B3E1D] hover:bg-[#DCEBC7] transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#3D7B1B]"
              >
                <PauseCircle className="w-4 h-4 shrink-0" aria-hidden="true" />
                <span className="tabular-nums">Hold ({heldOrdersCount})</span>
              </button>
            )}

            <button
              type="button"
              onClick={() => onNavigate('wishlist')}
              aria-label={`Wishlist (${wishlistCount} saved)`}
              title="Wishlist"
              className={`relative w-10 h-10 rounded-xl border inline-flex items-center justify-center transition-colors shadow-[0_2px_8px_-3px_rgba(16,42,28,0.08)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#3D7B1B] ${
                activeView === 'wishlist'
                  ? 'bg-[#EAF3DD] border-[#B7D294] text-[#3D7B1B]'
                  : 'bg-white border-[#E3DFD3] text-[#102A1C] hover:bg-[#F3F8EB] hover:border-[#C5D8AE] hover:text-[#3D7B1B]'
              }`}
            >
              <Heart
                className={`w-4.5 h-4.5 ${
                  activeView === 'wishlist' ? 'fill-[#3D7B1B]' : ''
                }`}
                aria-hidden="true"
              />
              {wishlistCount > 0 && (
                <span className="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-[#DC2626] text-white text-[10px] font-bold flex items-center justify-center tabular-nums ring-2 ring-[#FAF8F3]">
                  {wishlistCount}
                </span>
              )}
            </button>

            <button
              type="button"
              onClick={() => onNavigate('cart')}
              aria-label={`Cart (${onlineCartCount} items)`}
              title="Shopping Cart"
              className={`relative w-10 h-10 rounded-xl border inline-flex items-center justify-center transition-colors shadow-[0_2px_8px_-3px_rgba(16,42,28,0.08)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#3D7B1B] ${
                activeView === 'cart' || activeView === 'checkout'
                  ? 'bg-[#3D7B1B] border-[#3D7B1B] text-white shadow-sm shadow-[#3D7B1B]/25'
                  : 'bg-white border-[#E3DFD3] text-[#102A1C] hover:bg-[#F3F8EB] hover:border-[#C5D8AE] hover:text-[#3D7B1B]'
              }`}
            >
              <ShoppingCart className="w-4.5 h-4.5" aria-hidden="true" />
              {onlineCartCount > 0 && (
                <span className="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-[#3D7B1B] text-white ring-2 ring-[#FAF8F3] text-[10px] font-bold flex items-center justify-center tabular-nums">
                  {onlineCartCount}
                </span>
              )}
            </button>

            <span aria-hidden="true" className="h-5 w-px bg-[#DFDBD0] mx-0.5" />

            {currentUser ? (
              <button
                type="button"
                onClick={() => onNavigate('account')}
                aria-label={`My Account (${currentUser.storeName})`}
                title={currentUser.storeName}
                className={`inline-flex items-center gap-2 px-4 h-10 rounded-xl border text-xs font-semibold transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#3D7B1B] ${
                  isProfileActive
                    ? 'bg-[#0B3E1D] border-[#0B3E1D] text-white shadow-sm shadow-[#0B3E1D]/20'
                    : 'bg-white border-[#D6E3C3] text-[#0B3E1D] hover:bg-[#EAF3DD]'
                }`}
              >
                <User className="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>My Account</span>
              </button>
            ) : (
              <button
                type="button"
                onClick={() => onNavigate('account')}
                aria-label="Login or register"
                className={`inline-flex items-center gap-1.5 px-4 h-10 rounded-xl text-xs font-semibold transition-colors whitespace-nowrap shrink-0 shadow-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#3D7B1B] ${
                  isProfileActive
                    ? 'bg-[#3D7B1B] text-white'
                    : 'bg-[#0B3E1D] hover:bg-[#13562B] text-white'
                }`}
              >
                <User className="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>Login / Register</span>
              </button>
            )}
          </div>
        </div>
      </header>

      {/* Mobile Floating Inset 5-Slot Green Bottom Tab Bar (Shown on ALL Pages) */}
      {/* Checkout has its own bar with the total and Place Order. */}
      {activeView === 'checkout' ? null : (
      <nav
        aria-label="Mobile navigation"
        className="md:hidden fixed bottom-3 left-3 right-3 max-w-[430px] mx-auto z-40 rounded-[26px] bg-gradient-to-r from-[#0B3E1D] via-[#13562B] to-[#0B3E1D] text-white border border-[#2C7947]/70 h-[62px] px-2 grid grid-cols-5 items-center shadow-[0_14px_34px_-4px_rgba(9,45,21,0.58),0_4px_12px_-2px_rgba(0,0,0,0.28)]"
      >
        <button
          type="button"
          onClick={() => onNavigate('home')}
          className={`flex flex-col items-center justify-center min-h-[44px] text-[11px] font-medium transition-colors ${
            activeView === 'home' || activeView === 'product-detail'
              ? 'text-[#C8F26B] font-semibold'
              : 'text-white/75 hover:text-white'
          }`}
        >
          <Home className="w-5 h-5" aria-hidden="true" />
          <span className="mt-0.5">Home</span>
        </button>

        <button
          type="button"
          onClick={() => onNavigate('categories')}
          className={`flex flex-col items-center justify-center min-h-[44px] text-[11px] font-medium transition-colors ${
            activeView === 'categories'
              ? 'text-[#C8F26B] font-semibold'
              : 'text-white/75 hover:text-white'
          }`}
        >
          <LayoutGrid className="w-5 h-5" aria-hidden="true" />
          <span className="mt-0.5">Categories</span>
        </button>

        {/* Center Elevated Circular Cart FAB -> Opens Swipe-Up Cart Sheet */}
        <div className="flex items-center justify-center">
          <button
            type="button"
            onClick={onOpenCartSheet}
            aria-label={`Shopping cart (${onlineCartCount} items)`}
            className="relative -mt-6 w-[54px] h-[54px] rounded-full bg-[#6FA207] hover:bg-[#5E8D05] text-white shadow-[0_10px_24px_-4px_rgba(0,0,0,0.45)] flex items-center justify-center ring-4 ring-[#0E4823] active:scale-95 transition-transform"
          >
            <ShoppingBag className="w-5 h-5" aria-hidden="true" />
            {onlineCartCount > 0 && (
              <span className="absolute -top-0.5 -right-0.5 min-w-[20px] h-5 px-1 rounded-full bg-[#DC2626] text-white text-[10px] font-bold flex items-center justify-center tabular-nums">
                {onlineCartCount}
              </span>
            )}
          </button>
        </div>

        <button
          type="button"
          onClick={() => onNavigate('wishlist')}
          className={`relative flex flex-col items-center justify-center min-h-[44px] text-[11px] font-medium transition-colors ${
            activeView === 'wishlist'
              ? 'text-[#C8F26B] font-semibold'
              : 'text-white/75 hover:text-white'
          }`}
        >
          <span className="relative inline-flex">
            <Heart
              className={`w-5 h-5 ${
                activeView === 'wishlist' ? 'fill-[#C8F26B]' : ''
              }`}
              aria-hidden="true"
            />
            {wishlistCount > 0 && (
              <span className="absolute -top-1 -right-2 min-w-[15px] h-[15px] px-1 rounded-full bg-[#DC2626] text-white text-[9px] font-bold flex items-center justify-center tabular-nums">
                {wishlistCount}
              </span>
            )}
          </span>
          <span className="mt-0.5">Wishlist</span>
        </button>

        <button
          type="button"
          onClick={() => onNavigate('account')}
          className={`flex flex-col items-center justify-center min-h-[44px] text-[10.5px] font-medium whitespace-nowrap transition-colors ${
            activeView === 'account' ||
            activeView === 'orders' ||
            activeView === 'partners'
              ? 'text-[#C8F26B] font-semibold'
              : 'text-white/75 hover:text-white'
          }`}
        >
          <User className="w-5 h-5" aria-hidden="true" />
          <span className="mt-0.5">
            {currentUser ? 'Account' : 'Login'}
          </span>
        </button>
      </nav>
      )}
    </>
  );
};
