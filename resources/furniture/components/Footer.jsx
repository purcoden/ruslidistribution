import { Mail, MapPin, Phone } from 'lucide-react';
import { assets } from '../lib/api';
import { useShop } from '../lib/shop';

export function Footer() {
  const { shop, categories } = useShop();
  const year = new Date().getFullYear();
  return (
    <footer className="bg-[#2B1C12] text-[#E9DCCD]">
      <div className="mx-auto grid max-w-7xl grid-cols-2 gap-8 px-5 pb-10 pt-12 md:grid-cols-12 md:px-6 md:pb-12">
        <div className="col-span-2 md:col-span-4">
          <div className="flex items-center gap-3">
            <img src={assets.logo} alt="" className="h-14 w-auto rounded-xl" />
            <div>
              <p className="text-lg font-bold text-white">{shop?.name ?? 'ANA Furniture'}</p>
              <p className="text-sm text-[#C4AF9B]">In store and online</p>
            </div>
          </div>
          <p className="mt-4 max-w-sm text-sm leading-relaxed text-[#C4AF9B]">Furniture for living rooms, bedrooms, dining and work, sold in our store and here in our online shop.</p>
        </div>
        <div className="md:col-span-2">
          <h2 className="text-sm font-semibold text-white">Shop</h2>
          <ul className="mt-3 space-y-2 text-sm">
            <li><a href="#shop" className="hover:text-white">All furniture</a></li>
            {categories.slice(0, 4).map((c) => (
              <li key={c}><a href={`#shop?c=${encodeURIComponent(c)}`} className="hover:text-white">{c}</a></li>
            ))}
          </ul>
        </div>
        <div className="md:col-span-2">
          <h2 className="text-sm font-semibold text-white">Help</h2>
          <ul className="mt-3 space-y-2 text-sm">
            <li><a href="#account" className="hover:text-white">My account</a></li>
            <li><a href="#account/orders" className="hover:text-white">Orders</a></li>
            <li><a href="#wishlist" className="hover:text-white">Wishlist</a></li>
            <li><a href="#articles" className="hover:text-white">Articles</a></li>
            <li><a href="#about" className="hover:text-white">About us</a></li>
            <li><a href="#contact" className="hover:text-white">Contact</a></li>
          </ul>
        </div>
        <div className="col-span-2 md:col-span-4">
          <h2 className="text-sm font-semibold text-white">Get in touch</h2>
          <ul className="mt-3 space-y-3 text-sm">
            {shop?.address ? <li className="flex gap-3"><MapPin className="mt-0.5 size-4 shrink-0 text-brand-400" aria-hidden="true" />{shop.address}</li> : null}
            {shop?.phone ? <li className="flex gap-3"><Phone className="mt-0.5 size-4 shrink-0 text-brand-400" aria-hidden="true" /><a href={`tel:${shop.phone.replace(/[^+\d]/g, '')}`} className="hover:text-white">{shop.phone}</a></li> : null}
            {shop?.email ? <li className="flex gap-3"><Mail className="mt-0.5 size-4 shrink-0 text-brand-400" aria-hidden="true" /><a href={`mailto:${shop.email}`} className="break-all hover:text-white">{shop.email}</a></li> : null}
          </ul>
        </div>
      </div>
      <div className="border-t border-white/10">
        <div className={`mx-auto flex max-w-7xl flex-col gap-1 px-5 py-5 pb-24 text-xs text-[#A8927E] md:flex-row md:justify-between md:px-6 md:pb-5`}>
          <p>© {year} {shop?.legalName || shop?.name}{shop?.abn ? ` · ABN ${shop.abn}` : ''}</p>
          <a href={assets.group} className="hover:text-white">Part of Rusli Distributions</a>
        </div>
      </div>
    </footer>
  );
}
