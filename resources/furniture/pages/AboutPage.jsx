import { ArrowRight, Armchair, MapPin, Store, Truck } from 'lucide-react';
import { banners } from '../lib/demoImages';
import { PageBar } from '../components/ui';
import { assets } from '../lib/api';
import { money } from '../lib/format';
import { useShop } from '../lib/shop';

export function AboutPage() {
  const { shop, categories } = useShop();
  const name = shop?.name ?? 'ANA Furniture';
  return (
    <div className="pb-12">
      <PageBar title="About us" />
      <div className="mx-auto max-w-7xl px-4 md:px-6">
        <section className="mt-4 grid items-center gap-8 overflow-hidden rounded-[32px] bg-brand-100 p-6 md:mt-10 md:grid-cols-2 md:p-14">
          <div className="anim-fade-up">
            <p className="text-sm font-semibold uppercase tracking-[0.14em] text-brand-800">About {name}</p>
            <h1 className="mt-3 text-3xl font-bold leading-tight tracking-tight md:text-5xl">Furniture for the way you live</h1>
            <p className="mt-4 max-w-lg text-[17px] leading-relaxed text-ink/75">
              {name} sells furniture for living rooms, bedrooms, dining and work — in our store and here in our online shop. Come in to see pieces in person, or order online for delivery or pick-up.
            </p>
            <a href="#shop" className="group mt-7 inline-flex h-12 items-center gap-2 rounded-full bg-ink px-6 text-[15px] font-semibold text-white hover:bg-black">
              Browse the range <ArrowRight className="size-4 transition group-hover:translate-x-0.5" aria-hidden="true" />
            </a>
          </div>
          <img src={banners.armchair} alt="" className="aspect-[4/3] w-full rounded-[24px] object-cover object-[72%_50%]" />
        </section>

        <section aria-label="How we work" className="mt-6 grid gap-4 md:mt-10 md:grid-cols-3">
          {[
            { icon: Armchair, title: 'Pieces for every room', text: categories.length ? `Shop ${categories.slice(0, 4).join(', ').toLowerCase()}${categories.length > 4 ? ' and more' : ''}.` : 'Sofas, chairs, tables, beds and storage.' },
            { icon: Store, title: 'See it in store', text: 'Visit us to see and try pieces before you buy, and talk to our team.' },
            { icon: Truck, title: 'Delivery or pick-up', text: shop?.freeDeliveryOver ? `Free delivery on orders over ${money(shop.freeDeliveryOver)}, or collect from our store.` : 'Have it delivered, or collect it from our store.' },
          ].map(({ icon: Icon, title, text }) => (
            <div key={title} className="rounded-[28px] bg-white p-6 ring-1 ring-line/70">
              <span className="grid size-12 place-items-center rounded-2xl bg-brand-50 text-brand-700">
                <Icon className="size-6" aria-hidden="true" />
              </span>
              <h2 className="mt-4 text-lg font-bold">{title}</h2>
              <p className="mt-1.5 text-[15px] leading-relaxed text-muted">{text}</p>
            </div>
          ))}
        </section>

        <section className="mt-6 flex flex-col items-start gap-6 rounded-[32px] bg-[#2B1C12] p-6 text-white md:mt-10 md:flex-row md:items-center md:p-10">
          <img src={assets.logo} alt="" className="h-24 w-auto rounded-2xl" />
          <div className="flex-1">
            <h2 className="text-2xl font-bold">Part of Rusli Distributions</h2>
            <p className="mt-2 max-w-2xl text-[15px] leading-relaxed text-[#D9C9B8]">
              {name} is one of the Rusli Distributions businesses, alongside ANA Shop and ANA Food.
            </p>
          </div>
          {shop?.address ? (
            <p className="flex max-w-xs items-start gap-2 text-sm text-[#E9DCCD]">
              <MapPin className="mt-0.5 size-4 shrink-0 text-brand-400" aria-hidden="true" /> {shop.address}
            </p>
          ) : null}
        </section>
      </div>
    </div>
  );
}
