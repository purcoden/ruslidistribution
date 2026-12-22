import logoUrl from '../assets/logo.png';
import React from 'react';
import { deliveryLine, useShop } from '../lib/shop';
import { MapPin, Phone, Truck } from 'lucide-react';
import { AppView } from '../types/distributor';

interface FooterProps {
  onNavigate: (view: AppView) => void;
}

export const Footer: React.FC<FooterProps> = ({ onNavigate }) => {
  const shop = useShop();
  return (
    <footer className="bg-[#0B3E1D] text-[#E6F0DF] border-t border-[#1C5730]">
      <div className="max-w-[1380px] mx-auto px-5 sm:px-6 pt-10 pb-8 md:py-12">
        <div className="grid grid-cols-2 md:grid-cols-12 gap-x-6 gap-y-8 md:gap-8 pb-8 md:pb-10 border-b border-white/15">
          {/* Brand Summary */}
          <div className="col-span-2 md:col-span-4 space-y-3.5 md:pr-4">
            <div className="flex items-center gap-3">
              <img
                src={logoUrl}
                alt="ANA Food Logo"
                referrerPolicy="no-referrer"
                className="h-14 w-[42px] object-contain"
              />
              <span className="font-display text-xl font-bold text-white">
                ANA Foods
              </span>
            </div>
            <p className="text-sm text-[#D4E3CB] leading-relaxed">
              Official ANA Foods online shop — Authentic Taste From Nature.
              Explore our Bangka fish crackers (getes), white peppercorns,
              fried shallots &amp; dried shrimp potato chips, and sign in to
              unlock reseller or wholesale pricing.
            </p>
          </div>

          {/* Shop & Catalogue */}
          <div className="col-span-1 md:col-span-2 space-y-3">
            <h2 className="font-display text-sm font-bold text-white">
              Online Shop
            </h2>
            <ul className="space-y-2 text-sm text-[#D4E3CB]">
              <li>
                <button
                  type="button"
                  onClick={() => onNavigate('home')}
                  className="py-0.5 text-left hover:text-[#A8D946] transition-colors"
                >
                  Home
                </button>
              </li>
              <li>
                <button
                  type="button"
                  onClick={() => onNavigate('categories')}
                  className="py-0.5 text-left hover:text-[#A8D946] transition-colors"
                >
                  All Categories
                </button>
              </li>
              <li>
                <button
                  type="button"
                  onClick={() => onNavigate('wishlist')}
                  className="py-0.5 text-left hover:text-[#A8D946] transition-colors"
                >
                  Wishlist
                </button>
              </li>
              <li>
                <button
                  type="button"
                  onClick={() => onNavigate('cart')}
                  className="py-0.5 text-left hover:text-[#A8D946] transition-colors"
                >
                  Shopping Cart
                </button>
              </li>
            </ul>
          </div>

          {/* Company & Account */}
          <div className="col-span-1 md:col-span-3 space-y-3">
            <h2 className="font-display text-sm font-bold text-white">
              About &amp; Account
            </h2>
            <ul className="space-y-2 text-sm text-[#D4E3CB]">
              <li>
                <button
                  type="button"
                  onClick={() => onNavigate('about')}
                  className="py-0.5 text-left hover:text-[#A8D946] transition-colors"
                >
                  About Us
                </button>
              </li>
              <li>
                <button
                  type="button"
                  onClick={() => onNavigate('contact')}
                  className="py-0.5 text-left hover:text-[#A8D946] transition-colors"
                >
                  Contact Us
                </button>
              </li>
              <li>
                <button
                  type="button"
                  onClick={() => onNavigate('account')}
                  className="py-0.5 text-left hover:text-[#A8D946] transition-colors"
                >
                  Sign In / Create Account
                </button>
              </li>
              <li>
                <button
                  type="button"
                  onClick={() => onNavigate('orders')}
                  className="py-0.5 text-left hover:text-[#A8D946] transition-colors"
                >
                  My Orders
                </button>
              </li>
            </ul>
          </div>

          {/* Customer Care & Delivery */}
          <div className="col-span-2 md:col-span-3 space-y-3">
            <h2 className="font-display text-sm font-bold text-white">
              {shop?.legalName ?? 'Rusli Distributions Pty Ltd'}
            </h2>
            <div className="space-y-2.5 text-sm text-[#D4E3CB]">
              {shop?.address && (
                <p className="flex items-start gap-2">
                  <MapPin className="w-4 h-4 text-[#8DBA18] shrink-0 mt-0.5" aria-hidden="true" />
                  <span>{shop.address}</span>
                </p>
              )}
              {shop?.phone && (
                <p className="flex items-center gap-2 tabular-nums">
                  <Phone className="w-4 h-4 text-[#8DBA18] shrink-0" aria-hidden="true" />
                  <a href={`tel:${shop.phone.replace(/\s+/g, '')}`} className="hover:text-white">{shop.phone}</a>
                </p>
              )}
              <p className="flex items-start gap-2">
                <Truck className="w-4 h-4 text-[#8DBA18] shrink-0 mt-0.5" aria-hidden="true" />
                <span>{deliveryLine(shop)}</span>
              </p>
            </div>
          </div>
        </div>

        <div className="pt-6 flex flex-col md:flex-row md:items-center md:justify-between gap-1.5 text-xs text-[#B6CBA9]">
          <p>© {new Date().getFullYear()} {shop?.name ?? 'ANA Foods'}{shop?.abn ? ` · ABN ${shop.abn}` : ''}</p>
          <p>Sign in anytime to unlock reseller &amp; wholesale prices</p>
        </div>
      </div>
    </footer>
  );
};
