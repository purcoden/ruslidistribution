import React from 'react';
import { useShop } from '../lib/shop';
import {
  ArrowRight,
  CheckCircle2,
  
} from 'lucide-react';
import shrimpPotatoChipsImg from '../assets/images/shrimp_chips.jpg';
import { AppView, AuthUser } from '../types/distributor';
import { PageHeader } from './PageHeader';

interface AboutViewProps {
  currentUser: AuthUser | null;
  onNavigate: (view: AppView) => void;
  onBackHome: () => void;
}

const STORY_CHAPTERS = [
  {
    step: '01',
    year: 'What we do',
    title: 'Food People Cook and Share',
    summary:
      'We bring together snacks, spices and pantry food that work in any kitchen, whatever is on the menu.',
  },
  {
    step: '02',
    year: 'Our range',
    title: 'Growing With Our Customers',
    summary:
      'We keep adding new products and categories. Tell us what your customers ask for and we’ll look into it.',
  },
  {
    step: '03',
    year: 'Distributed in Australia',
    title: 'Handled by Rusli Distributions Pty Ltd',
    summary:
      'Our products are stocked at and sent from our Hornsby, NSW facility, delivered to you or ready for pick-up.',
  },
  {
    step: '04',
    year: '2026 · Member Storefront',
    title: 'Browse Like an Online Shop, Unlock Member Pricing',
    summary:
      'Anyone can look through products, ingredients and pack sizes online, then sign in with a trade account for your own carton prices.',
  },
];

const CURATION_PROMISES = [
  {
    index: '01',
    title: 'Know What You’re Buying',
    copy: 'Product pages show ingredients, allergens, origin and pack size wherever we have them, so you can decide before you order.',
  },
  {
    index: '02',
    title: 'Local Stock',
    copy: 'Orders are packed at our NSW warehouse. You can see what’s in stock before you order, and follow your order in your account.',
  },
  {
    index: '03',
    title: 'Flexible Cartons for Stores & Kitchens',
    copy: 'Order single cartons from any category. Your trade price applies automatically, with delivery or warehouse pick-up.',
  },
];

export const AboutView: React.FC<AboutViewProps> = ({
  currentUser,
  onNavigate,
  onBackHome,
}) => {
  const shop = useShop();
  return (
    <>
    <PageHeader page="about" eyebrow="Our story" title="Good Food for Every Kitchen" onBack={onBackHome} backLabel="Back to home" />
    <div className="max-w-[1380px] mx-auto px-4 sm:px-6 pt-5 pb-24 md:py-10 space-y-10 sm:space-y-14">
      {/* 1. Editorial Split Story Header */}
      <section className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10 items-stretch">
        <div className="lg:col-span-7 bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_10px_30px_-10px_rgba(16,42,28,0.08)] flex flex-col justify-between gap-6">
          <div className="space-y-4">
            <h2 className="font-display text-xl sm:text-3xl font-bold text-[#0B3E1D] leading-snug">
              Food for Homes, Shops and Restaurants
            </h2>
            <p className="text-sm sm:text-base text-[#4B6356] leading-relaxed max-w-2xl">
              ANA Foods supplies snacks, spices and pantry food to homes, grocers,
              restaurants and wholesalers. We’re part of Rusli Distributions Pty
              Ltd, and our range keeps growing.
            </p>
          </div>

          <div className="space-y-5 pt-2 border-t border-[#EFECE4]">
            <div className="flex flex-wrap items-center gap-3">
              <button
                type="button"
                onClick={() => onNavigate('categories')}
                className="inline-flex items-center gap-2 px-5 py-3 rounded-full bg-[#3D7B1B] hover:bg-[#2E6113] text-white text-sm font-semibold shadow-sm shadow-[#3D7B1B]/25 transition-colors min-h-[44px]"
              >
                <span>Explore Our Products</span>
                <ArrowRight className="w-4 h-4" aria-hidden="true" />
              </button>
              <button
                type="button"
                onClick={() => onNavigate('contact')}
                className="inline-flex items-center gap-1.5 px-5 py-3 rounded-full bg-[#FAF8F3] hover:bg-[#EAF3DD] text-[#0B3E1D] text-sm font-semibold transition-colors min-h-[44px]"
              >
                <span>Speak With Our Team</span>
              </button>
            </div>
          </div>
        </div>

        <div className="lg:col-span-5 bg-[#E2F0CF] rounded-[28px] p-4 sm:p-5 flex flex-col justify-between gap-3 shadow-[0_10px_30px_-10px_rgba(16,42,28,0.08)]">
          <div className="w-full aspect-[4/3] lg:h-full min-h-[240px] rounded-2xl overflow-hidden bg-[#144B27]">
            <img
              src={shrimpPotatoChipsImg}
              alt="ANA Foods potato chips"
              referrerPolicy="no-referrer"
              className="w-full h-full object-cover"
            />
          </div>
          <div className="flex items-center justify-between text-xs text-[#2B4A38] px-1">
            <span className="font-semibold">Rusli Distributions Pty Ltd · Hornsby NSW</span>
            <span className="tabular-nums">Mon–Sat · Dispatch</span>
          </div>
        </div>
      </section>

      {/* 2. Clean Editorial Proof Strip */}
      <section
        aria-label="Key milestones"
        className="border-y border-[#E6E2D8] py-6 grid grid-cols-2 lg:grid-cols-4 gap-6"
      >
        {[
          { value: 'Open Shop', label: 'Browse every product without an account' },
          { value: 'Mix & Match', label: 'Any products together in one order' },
          { value: 'Trade Prices', label: 'Your own price level once you sign in' },
          { value: 'NSW', label: 'Local stock, delivery or warehouse pick-up' },
        ].map((item) => (
          <div key={item.value} className="space-y-1">
            <p className="font-display text-2xl sm:text-3xl font-bold text-[#0B3E1D] tabular-nums">
              {item.value}
            </p>
            <p className="text-xs sm:text-sm text-[#5D7064]">{item.label}</p>
          </div>
        ))}
      </section>

      {/* 3. Asymmetric Bento Grid: Freshness Craft + Tier Transparency */}
      <section aria-label="How ANA Foods works" className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
        <article className="lg:col-span-7 bg-[#0B3E1D] text-white rounded-[26px] p-6 sm:p-9 shadow-[0_12px_30px_-10px_rgba(11,62,29,0.3)] flex flex-col justify-between gap-6">
          <div className="space-y-3">
            <p className="text-xs font-semibold uppercase tracking-wider text-[#A8D946]">
              The ANA Foods Promise
            </p>
            <h2 className="font-display text-2xl sm:text-3xl font-bold leading-snug">
              Simple to Choose, Simple to Order
            </h2>
            <p className="text-sm text-[#DCEAD2] leading-relaxed max-w-xl">
              See what’s in each product and what’s in stock, order by the pack or
              carton, and follow it to your door. If something isn’t right, talk
              to our team.
            </p>
          </div>

          <div className="grid grid-cols-3 gap-3 pt-4 border-t border-white/15">
            <div>
              <p className="font-display text-lg sm:text-2xl font-bold text-[#A8D946] tabular-nums">
                Pack or Carton
              </p>
              <p className="text-[11px] sm:text-xs text-[#DCEAD2]">
                Order the size you need
              </p>
            </div>
            <div>
              <p className="font-display text-lg sm:text-2xl font-bold text-[#A8D946] tabular-nums">
                Live Stock
              </p>
              <p className="text-[11px] sm:text-xs text-[#DCEAD2]">
                Shown on every product
              </p>
            </div>
            <div>
              <p className="font-display text-lg sm:text-2xl font-bold text-[#A8D946] tabular-nums">
                NSW Depot
              </p>
              <p className="text-[11px] sm:text-xs text-[#DCEAD2]">
                Delivery &amp; warehouse pick-up
              </p>
            </div>
          </div>
        </article>

        <div className="lg:col-span-5 flex flex-col gap-5">
          <article className="flex-1 bg-[#EAF3DD] rounded-[24px] p-6 space-y-2.5">
            <p className="text-xs font-semibold uppercase tracking-wider text-[#3D7B1B]">
              Open Shop · Member Rates
            </p>
            <h3 className="font-display text-xl font-bold text-[#0B3E1D]">
              Shop Freely, Unlock Reseller &amp; Wholesale Prices
            </h3>
            <p className="text-xs sm:text-sm text-[#395746] leading-relaxed">
              Every customer can explore product weights, ingredient lists, and
              pack counts openly online. Once signed in, your reseller or
              wholesale price level and carton quantity prices apply
              automatically.
            </p>
          </article>

          <article className="flex-1 bg-white rounded-[24px] p-6 border border-[#E6E2D8] space-y-2.5">
            <p className="text-xs font-semibold uppercase tracking-wider text-[#3D7B1B]">
              Direct Support
            </p>
            <h3 className="font-display text-xl font-bold text-[#0B3E1D]">
              Direct Supply From One Carton to Master Boxes
            </h3>
            <p className="text-xs sm:text-sm text-[#5D7064] leading-relaxed">
              Mix snacks, spices and pantry food in one order, from a single
              carton to bulk supply.
            </p>
          </article>
        </div>
      </section>

      {/* 4. Numbered Growth Timeline */}
      <section aria-label="Our growth story" className="space-y-5">
        <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-2">
          <div>
            <p className="text-xs font-semibold uppercase tracking-wider text-[#3D7B1B]">
              How We Work
            </p>
            <h2 className="font-display text-xl sm:text-2xl font-bold text-[#0B3E1D]">
              Four Pillars Behind ANA Foods
            </h2>
          </div>
          <p className="text-xs sm:text-sm text-[#5D7064] max-w-md">
            What you can expect from us, whatever you order.
          </p>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          {STORY_CHAPTERS.map((chapter) => (
            <article
              key={chapter.step}
              className="bg-white rounded-[22px] p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.07)] flex flex-col justify-between gap-4"
            >
              <div className="space-y-2">
                <div className="flex items-center justify-between text-xs font-semibold">
                  <span className="font-mono text-[#3D7B1B] tabular-nums">
                    {chapter.step}
                  </span>
                  <span className="text-[#73847A]">{chapter.year}</span>
                </div>
                <h3 className="font-display text-base font-bold text-[#0B3E1D]">
                  {chapter.title}
                </h3>
                <p className="text-xs text-[#5D7064] leading-relaxed">
                  {chapter.summary}
                </p>
              </div>
            </article>
          ))}
        </div>
      </section>

      {/* 5. Curation Team Note + Quality Commitments */}
      <section className="bg-white rounded-[26px] p-6 sm:p-9 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        <div className="lg:col-span-5 space-y-4">
          
          <p className="font-display text-lg sm:text-xl font-bold text-[#0B3E1D] leading-snug">
            Good food should be easy to find, clear about what’s in it, and
            simple to order.
          </p>
          <div className="text-xs text-[#5D7064]">
            <p className="font-bold text-[#0B3E1D]">{shop?.legalName ?? 'Rusli Distributions Pty Ltd'}</p>
            {shop?.address && <p>{shop.address}</p>}
          </div>

          {!currentUser && (
            <div className="pt-2">
              <button
                type="button"
                onClick={() => onNavigate('account')}
                className="inline-flex items-center gap-2 text-xs sm:text-sm font-semibold text-[#3D7B1B] hover:underline"
              >
                <span>Open a Reseller or Wholesale account</span>
                <ArrowRight className="w-4 h-4" aria-hidden="true" />
              </button>
            </div>
          )}
        </div>

        <div className="lg:col-span-7 divide-y divide-[#EFECE4]">
          {CURATION_PROMISES.map((promise) => (
            <div
              key={promise.index}
              className="py-4 first:pt-0 last:pb-0 flex items-start gap-4"
            >
              <span className="font-mono text-xs font-bold text-[#3D7B1B] pt-1 tabular-nums shrink-0">
                {promise.index}.
              </span>
              <div className="space-y-1">
                <h3 className="font-display text-base font-bold text-[#0B3E1D] flex items-center gap-2">
                  <span>{promise.title}</span>
                  <CheckCircle2
                    className="w-4 h-4 text-[#3D7B1B] shrink-0"
                    aria-hidden="true"
                  />
                </h3>
                <p className="text-xs sm:text-sm text-[#5D7064] leading-relaxed">
                  {promise.copy}
                </p>
              </div>
            </div>
          ))}
        </div>
      </section>
    </div>
    </>
  );
};
