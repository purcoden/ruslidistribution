import React, { useState } from 'react';
import { api, ApiError } from '../lib/api';
import { deliveryLine, useShop } from '../lib/shop';
import {
  ArrowRight,
  Boxes,
  CheckCircle2,
  ClipboardCheck,
  Laptop,
  PackageCheck,
  Send,
  ShieldCheck,
  Store,
  TrendingUp,
  Truck,
  Wallet,
} from 'lucide-react';
import { AppView } from '../types/distributor';
import {
  validateWholesaleEnquiryForm,
  WholesaleEnquiryInput,
} from '../utils/wholesale';

interface DistributorShowcaseSectionsProps {
  onNavigate: (view: AppView) => void;
  onBrowseCatalogue: () => void;
}

type BuyerTrack = 'retail' | 'wholesaler';

const TRUST_METRICS = [
  {
    value: '100% Own',
    label: 'ANA Foods Signature Range',
    detail: 'Every fish cracker, peppercorn, and shallot pouch carries our own brand & quality seal',
  },
  {
    value: 'Bangka Craft',
    label: 'Mackerel Getes & White Pepper',
    detail: 'Made with 25% mackerel paste & pure Muntok-region white peppercorns',
  },
  {
    value: 'Trade Prices',
    label: 'Reseller & wholesale levels',
    detail: 'Sign in to see your own price level and carton quantity prices',
  },
  {
    value: 'NSW Depot',
    label: 'Local stock & pick-up',
    detail: 'Distributed directly across Sydney & NSW by Rusli Distributions Pty Ltd',
  },
];

const RETAIL_SOLUTIONS = [
  {
    id: 'mixed-orders',
    title: 'Mix & Match Our Signature Lines',
    description:
      'Combine Bangka fish crackers (getes), white peppercorns, fried shallots, and dried shrimp chips in one online cart.',
    metric: 'From 1 Carton · All 4 Categories',
    ctaLabel: 'Browse Product Shop',
    action: 'catalogue' as const,
    icon: PackageCheck,
  },
  {
    id: 'fast-movers',
    title: 'Customer Favourites',
    description:
      'Stock 120g & 250g Long & Fish Ball Getes pouches alongside everyday 200g Bawang Goreng & Keripik Kentang Ebi.',
    metric: 'Retail-Ready Stand-Up Pouches',
    ctaLabel: 'Explore Categories',
    action: 'categories' as const,
    icon: TrendingUp,
  },
  {
    id: 'online-portal',
    title: 'Sign In for Reseller Prices',
    description:
      'Browse our full product catalogue freely like a regular online shop, then sign in to see reseller prices and place orders.',
    metric: 'Your Price Shown Instantly',
    ctaLabel: 'Sign In / Register',
    action: 'account' as const,
    icon: Laptop,
  },
  {
    id: 'warehouse-counter',
    title: 'Local Dispatch or Warehouse Pick-Up',
    description:
      'Order online in minutes for scheduled delivery or pick up directly from our warehouse.',
    metric: 'NSW Dispatch & Pick-Up',
    ctaLabel: 'Ask About Pricing',
    action: 'enquiry' as const,
    icon: Store,
  },
];

const WHOLESALER_SOLUTIONS = [
  {
    id: 'volume-tiers',
    title: 'Unlocked Wholesale Pricing',
    description:
      'Sign in with a wholesale account to see your price level plus automatic carton quantity prices.',
    metric: 'Carton Quantity Prices',
    ctaLabel: 'Shop Carton Deals',
    action: 'catalogue' as const,
    icon: Boxes,
  },
  {
    id: 'fleet-dispatch',
    title: 'Scheduled Delivery',
    description:
      'Order white pepper master boxes and assorted cracker cartons online for scheduled delivery to your store.',
    metric: 'Delivery or Pick-Up',
    ctaLabel: 'Create Wholesaler Account',
    action: 'account' as const,
    icon: Truck,
  },
  {
    id: 'trade-credit',
    title: 'Clear Digital Invoices',
    description:
      'Every online purchase includes an itemised digital invoice and live dispatch tracking inside My Orders.',
    metric: 'Easy Order Tracking',
    ctaLabel: 'Open Account',
    action: 'account' as const,
    icon: Wallet,
  },
  {
    id: 'bulk-allocation',
    title: 'Foodservice & Bulk Pepper Support',
    description:
      'Supplying a restaurant, spice house, or regional grocery chain? Request recurring carton supply directly from Rusli Distributions.',
    metric: 'Direct Importer Team',
    ctaLabel: 'Request Bulk Quote',
    action: 'enquiry' as const,
    icon: ClipboardCheck,
  },
];

const LOGISTICS_PILLARS = [
  {
    title: 'Browse Freely, Sign In for Member Prices',
    description:
      'Inspect ingredients, barcodes, origins, and pack weights openly, then sign in anytime to reveal Reseller or Wholesale carton prices.',
    icon: Laptop,
  },
  {
    title: 'Authentic Taste From Nature',
    description:
      'Prepared from genuine Bangka mackerel, single-origin white pepper, and crisp shallots with moisture-sealed packaging and clear allergen labelling.',
    icon: ShieldCheck,
  },
  {
    title: 'Backed by Rusli Distributions Pty Ltd',
    description:
      'Consistent local stock held in our NSW warehouse, delivered to your store or ready for pick-up.',
    icon: Truck,
  },
];

export const DistributorShowcaseSections: React.FC<
  DistributorShowcaseSectionsProps
> = ({ onNavigate, onBrowseCatalogue }) => {
  const [activeTrack, setActiveTrack] = useState<BuyerTrack>('retail');
  const [formState, setFormState] = useState<WholesaleEnquiryInput>({
    fullName: '',
    businessName: '',
    email: '',
    phone: '',
    notes: '',
  });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [sending, setSending] = useState(false);
  const shop = useShop();
  const [submittedEnquiry, setSubmittedEnquiry] =
    useState<WholesaleEnquiryInput | null>(null);

  const handleSolutionAction = (
    action: 'catalogue' | 'categories' | 'enquiry' | 'account' | 'partners'
  ) => {
    if (action === 'catalogue') {
      onBrowseCatalogue();
      return;
    }
    if (action === 'enquiry') {
      document
        .getElementById('wholesale-enquiry')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }
    onNavigate(action);
  };

  const handleEnquirySubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (sending) return;
    const nextErrors = validateWholesaleEnquiryForm(formState);
    if (Object.keys(nextErrors).length > 0) {
      setErrors(nextErrors);
      return;
    }
    setSending(true);
    try {
      await api('/enquiry', { body: formState });
    } catch (error) {
      const apiError = error as ApiError;
      setErrors(Object.keys(apiError.errors ?? {}).length ? apiError.errors : { form: apiError.message });
      return;
    } finally {
      setSending(false);
    }
    setErrors({});
    setSubmittedEnquiry(formState);
    setFormState({
      fullName: '',
      businessName: '',
      email: '',
      phone: '',
      notes: '',
    });
  };

  const activeSolutions =
    activeTrack === 'retail' ? RETAIL_SOLUTIONS : WHOLESALER_SOLUTIONS;

  return (
    <div className="space-y-8 sm:space-y-12 pt-4">
      {/* 1. Own-Brand Craft & Supply Assurance */}
      <section
        aria-label="ANA Foods quality highlights"
        className="bg-white rounded-[24px] p-5 sm:p-8 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] space-y-6"
      >
        <div className="flex flex-col lg:flex-row lg:items-end justify-between gap-4 border-b border-[#EFECE4] pb-5">
          <div className="space-y-1.5 max-w-2xl">
            <p className="text-xs font-semibold uppercase tracking-wider text-[#3D7B1B]">
              Authentic Taste From Nature
            </p>
            <h2 className="font-display text-xl sm:text-2xl font-bold text-[#0B3E1D] leading-snug">
              Own-Brand Indonesian &amp; Bangka Specialties Direct to You
            </h2>
          </div>
          <p className="text-xs sm:text-sm text-[#5D7064] max-w-md">
            Browse every ANA Foods product freely like a regular online shop,
            then sign in anytime to reveal your reseller or wholesale carton
            pricing.
          </p>
        </div>

        <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
          {TRUST_METRICS.map((metric) => (
            <div
              key={metric.label}
              className="bg-[#F7FAF1] rounded-2xl p-4 sm:p-5 space-y-1.5"
            >
              <p className="font-display text-2xl sm:text-3xl font-bold text-[#0B3E1D] tabular-nums">
                {metric.value}
              </p>
              <p className="text-xs sm:text-sm font-semibold text-[#3D7B1B]">
                {metric.label}
              </p>
              <p className="text-[11px] sm:text-xs text-[#5D7064] leading-relaxed">
                {metric.detail}
              </p>
            </div>
          ))}
        </div>
      </section>

      {/* 2. Tailored Ordering Solutions for Resellers & Wholesalers */}
      <section aria-label="Member shopping tracks" className="space-y-5">
        <div className="flex flex-col md:flex-row md:items-end justify-between gap-4">
          <div className="space-y-1.5 max-w-2xl">
            <p className="text-xs font-semibold uppercase tracking-wider text-[#3D7B1B]">
              Shop Your Way
            </p>
            <h2 className="font-display text-xl sm:text-2xl font-bold text-[#0B3E1D]">
              One Online Shop, Member Prices When You Sign In
            </h2>
            <p className="text-xs sm:text-sm text-[#5D7064]">
              Choose your account type to see how signing in unlocks tailored
              reseller or wholesale prices across all ANA Foods products.
            </p>
          </div>

          <div
            role="tablist"
            aria-label="Select buyer type"
            className="grid grid-cols-2 w-full sm:w-auto sm:min-w-[340px] gap-1 p-1 rounded-full bg-white shadow-[0_6px_18px_-6px_rgba(16,42,28,0.08)]"
          >
            <button
              type="button"
              role="tab"
              aria-selected={activeTrack === 'retail'}
              onClick={() => setActiveTrack('retail')}
              className={`w-full inline-flex items-center justify-center px-3.5 py-2 rounded-full text-xs sm:text-sm font-semibold transition-colors whitespace-nowrap ${
                activeTrack === 'retail'
                  ? 'bg-[#3D7B1B] text-white shadow-sm shadow-[#3D7B1B]/25'
                  : 'text-[#4F6356] hover:text-[#0B3E1D]'
              }`}
            >
              Resellers &amp; Grocers
            </button>
            <button
              type="button"
              role="tab"
              aria-selected={activeTrack === 'wholesaler'}
              onClick={() => setActiveTrack('wholesaler')}
              className={`w-full inline-flex items-center justify-center px-3.5 py-2 rounded-full text-xs sm:text-sm font-semibold transition-colors whitespace-nowrap ${
                activeTrack === 'wholesaler'
                  ? 'bg-[#3D7B1B] text-white shadow-sm shadow-[#3D7B1B]/25'
                  : 'text-[#4F6356] hover:text-[#0B3E1D]'
              }`}
            >
              Wholesalers
            </button>
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
          {activeSolutions.map((item) => {
            const Icon = item.icon;
            return (
              <article
                key={item.id}
                className="bg-white rounded-[20px] p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] flex flex-col justify-between gap-4 hover:shadow-[0_12px_28px_-6px_rgba(16,42,28,0.12)] transition-shadow"
              >
                <div className="space-y-3">
                  <div className="w-11 h-11 rounded-2xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center">
                    <Icon className="w-5 h-5" aria-hidden="true" />
                  </div>
                  <div className="space-y-1.5">
                    <p className="text-[11px] font-semibold text-[#3D7B1B]">
                      {item.metric}
                    </p>
                    <h3 className="font-display text-base font-bold text-[#0B3E1D]">
                      {item.title}
                    </h3>
                    <p className="text-xs text-[#5D7064] leading-relaxed">
                      {item.description}
                    </p>
                  </div>
                </div>

                <button
                  type="button"
                  onClick={() => handleSolutionAction(item.action)}
                  className="inline-flex items-center gap-1.5 text-xs font-semibold text-[#3D7B1B] hover:text-[#2E6113] self-start pt-1"
                >
                  <span>{item.ctaLabel}</span>
                  <ArrowRight className="w-3.5 h-3.5" aria-hidden="true" />
                </button>
              </article>
            );
          })}
        </div>
      </section>

      {/* 3. Quality & Fulfilment */}
      <section
        aria-label="Product standards and fulfilment"
        className="bg-gradient-to-br from-[#EDF6E1] via-[#F7FAF1] to-white rounded-[24px] p-5 sm:p-8 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.06)] space-y-5"
      >
        <div className="space-y-1.5 max-w-2xl">
          <p className="text-xs font-semibold uppercase tracking-wider text-[#3D7B1B]">
            Why Choose ANA Foods
          </p>
          <h2 className="font-display text-xl sm:text-2xl font-bold text-[#0B3E1D]">
            Direct Brand Quality, Honest Ingredients &amp; Local NSW Dispatch
          </h2>
          <p className="text-xs sm:text-sm text-[#5D7064]">
            Imported and distributed exclusively by Rusli Distributions Pty Ltd
            with clear reseller and wholesale rates once signed in.
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-5">
          {LOGISTICS_PILLARS.map((pillar) => {
            const Icon = pillar.icon;
            return (
              <div
                key={pillar.title}
                className="bg-white rounded-[20px] p-5 shadow-[0_6px_18px_-6px_rgba(16,42,28,0.07)] space-y-3"
              >
                <div className="w-10 h-10 rounded-xl bg-[#0B3E1D] text-[#8DBA18] flex items-center justify-center">
                  <Icon className="w-5 h-5" aria-hidden="true" />
                </div>
                <h3 className="font-display text-base font-bold text-[#0B3E1D]">
                  {pillar.title}
                </h3>
                <p className="text-xs text-[#5D7064] leading-relaxed">
                  {pillar.description}
                </p>
              </div>
            );
          })}
        </div>
      </section>


      {/* 5. Wholesale Consultation & Store Registration */}
      <section
        id="wholesale-enquiry"
        aria-label="Wholesale consultation and partner registration"
        className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch"
      >
        <div className="lg:col-span-5 bg-[#0B3E1D] text-white rounded-[24px] p-6 sm:p-8 flex flex-col justify-between gap-6 shadow-[0_12px_30px_-10px_rgba(11,62,29,0.35)]">
          <div className="space-y-3">
            <p className="text-xs font-semibold uppercase tracking-wider text-[#8DBA18]">
              Unlock Member Pricing
            </p>
            <h2 className="font-display text-2xl sm:text-3xl font-bold leading-tight">
              Want Reseller or Wholesale Prices on Every Product?
            </h2>
            <p className="text-xs sm:text-sm text-[#D4E3CB] leading-relaxed">
              Create your customer account in seconds to reveal reseller and
              wholesale rates across our entire product line, or send an
              enquiry for master carton supply.
            </p>
            <ul className="space-y-2 pt-2 text-xs sm:text-sm text-[#EAF3DD]">
              <li className="flex items-center gap-2">
                <CheckCircle2
                  className="w-4 h-4 text-[#8DBA18] shrink-0"
                  aria-hidden="true"
                />
                <span>{deliveryLine(shop)}</span>
              </li>
              <li className="flex items-center gap-2">
                <CheckCircle2
                  className="w-4 h-4 text-[#8DBA18] shrink-0"
                  aria-hidden="true"
                />
                <span>
                  Your own price level and carton quantity prices, applied automatically
                </span>
              </li>
            </ul>
          </div>

          <div className="flex flex-wrap gap-2.5 pt-2">
            <button
              type="button"
              onClick={() => onNavigate('account')}
              className="px-4 py-2.5 rounded-full bg-[#3D7B1B] hover:bg-[#6FA207] text-white text-xs sm:text-sm font-semibold transition-colors inline-flex items-center gap-1.5"
            >
              <span>Create Account</span>
              <ArrowRight className="w-4 h-4" aria-hidden="true" />
            </button>
            <button
              type="button"
              onClick={onBrowseCatalogue}
              className="px-4 py-2.5 rounded-full bg-white/10 hover:bg-white/20 text-white text-xs sm:text-sm font-semibold transition-colors"
            >
              Browse Products
            </button>
          </div>
        </div>

        <div className="lg:col-span-7 bg-white rounded-[24px] p-6 sm:p-8 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]">
          {submittedEnquiry ? (
            <div className="h-full flex flex-col items-start justify-center space-y-4 py-4">
              <div className="w-12 h-12 rounded-2xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center">
                <CheckCircle2 className="w-6 h-6" aria-hidden="true" />
              </div>
              <div className="space-y-1.5">
                <h3 className="font-display text-xl font-bold text-[#0B3E1D]">
                  Wholesale Enquiry Received
                </h3>
                <p className="text-sm text-[#4F6356] max-w-lg">
                  Thanks, {submittedEnquiry.fullName} from{' '}
                  <span className="font-semibold text-[#0B3E1D]">
                    {submittedEnquiry.businessName}
                  </span>
                  . Our team will reach out via{' '}
                  <span className="font-medium text-[#0B3E1D]">
                    {submittedEnquiry.phone}
                  </span>{' '}
                  or{' '}
                  <span className="font-medium text-[#0B3E1D]">
                    {submittedEnquiry.email}
                  </span>
                  .
                </p>
              </div>
              <button
                type="button"
                onClick={() => setSubmittedEnquiry(null)}
                className="px-4 py-2.5 rounded-full bg-[#EAF3DD] hover:bg-[#DCEBC7] text-[#0B3E1D] text-xs font-semibold transition-colors"
              >
                Send Another Enquiry
              </button>
            </div>
          ) : (
            <form
              onSubmit={handleEnquirySubmit}
              noValidate
              className="space-y-4"
            >
              <div className="space-y-1">
                <h3 className="font-display text-lg sm:text-xl font-bold text-[#0B3E1D]">
                  Ask About Reseller &amp; Wholesale Pricing
                </h3>
                <p className="text-xs text-[#5D7064]">
                  Share your store or kitchen needs to receive our tailored
                  reseller or wholesale carton price list.
                </p>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div className="space-y-1">
                  <label
                    htmlFor="enquiry-full-name"
                    className="block text-xs font-semibold text-[#102A1C]"
                  >
                    Full Name
                  </label>
                  <input
                    id="enquiry-full-name"
                    type="text"
                    value={formState.fullName}
                    onChange={(e) =>
                      setFormState((prev) => ({
                        ...prev,
                        fullName: e.target.value,
                      }))
                    }
                    placeholder="e.g. Daniel Hartono"
                    className="w-full px-3.5 py-2.5 rounded-xl bg-[#FAF8F3] border border-[#E2DFD5] text-sm text-[#102A1C] placeholder:text-[#8A9990] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {errors.fullName && (
                    <p className="text-[11px] font-medium text-[#DC2626]">
                      {errors.fullName}
                    </p>
                  )}
                </div>

                <div className="space-y-1">
                  <label
                    htmlFor="enquiry-business-name"
                    className="block text-xs font-semibold text-[#102A1C]"
                  >
                    Store / Wholesaler Name
                  </label>
                  <input
                    id="enquiry-business-name"
                    type="text"
                    value={formState.businessName}
                    onChange={(e) =>
                      setFormState((prev) => ({
                        ...prev,
                        businessName: e.target.value,
                      }))
                    }
                    placeholder="e.g. Hornsby Asian Pantry"
                    className="w-full px-3.5 py-2.5 rounded-xl bg-[#FAF8F3] border border-[#E2DFD5] text-sm text-[#102A1C] placeholder:text-[#8A9990] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {errors.businessName && (
                    <p className="text-[11px] font-medium text-[#DC2626]">
                      {errors.businessName}
                    </p>
                  )}
                </div>

                <div className="space-y-1">
                  <label
                    htmlFor="enquiry-email"
                    className="block text-xs font-semibold text-[#102A1C]"
                  >
                    Business Email
                  </label>
                  <input
                    id="enquiry-email"
                    type="email"
                    value={formState.email}
                    onChange={(e) =>
                      setFormState((prev) => ({
                        ...prev,
                        email: e.target.value,
                      }))
                    }
                    placeholder="orders@yourstore.com.au"
                    className="w-full px-3.5 py-2.5 rounded-xl bg-[#FAF8F3] border border-[#E2DFD5] text-sm text-[#102A1C] placeholder:text-[#8A9990] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {errors.email && (
                    <p className="text-[11px] font-medium text-[#DC2626]">
                      {errors.email}
                    </p>
                  )}
                </div>

                <div className="space-y-1">
                  <label
                    htmlFor="enquiry-phone"
                    className="block text-xs font-semibold text-[#102A1C]"
                  >
                    Mobile / WhatsApp
                  </label>
                  <input
                    id="enquiry-phone"
                    type="tel"
                    value={formState.phone}
                    onChange={(e) =>
                      setFormState((prev) => ({
                        ...prev,
                        phone: e.target.value,
                      }))
                    }
                    placeholder="0412 345 678"
                    className="w-full px-3.5 py-2.5 rounded-xl bg-[#FAF8F3] border border-[#E2DFD5] text-sm text-[#102A1C] placeholder:text-[#8A9990] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {errors.phone && (
                    <p className="text-[11px] font-medium text-[#DC2626]">
                      {errors.phone}
                    </p>
                  )}
                </div>
              </div>

              <div className="space-y-1">
                <label
                  htmlFor="enquiry-notes"
                  className="block text-xs font-semibold text-[#102A1C]"
                >
                  Weekly Carton Needs &amp; Delivery Suburb
                </label>
                <textarea
                  id="enquiry-notes"
                  rows={3}
                  value={formState.notes}
                  onChange={(e) =>
                    setFormState((prev) => ({ ...prev, notes: e.target.value }))
                  }
                  placeholder="Tell us which ANA Foods lines you need (e.g. Fish Crackers, White Peppercorns, Fried Shallots) and your suburb..."
                  className="w-full px-3.5 py-2.5 rounded-xl bg-[#FAF8F3] border border-[#E2DFD5] text-sm text-[#102A1C] placeholder:text-[#8A9990] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                />
                {errors.notes && (
                  <p className="text-[11px] font-medium text-[#DC2626]">
                    {errors.notes}
                  </p>
                )}
              </div>

              {errors.form && <p className="text-xs font-semibold text-[#DC2626]">{errors.form}</p>}
              <button
                type="submit"
                disabled={sending}
                className="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-full bg-[#3D7B1B] hover:bg-[#2E6113] text-white text-sm font-semibold shadow-sm shadow-[#3D7B1B]/25 transition-colors disabled:opacity-60"
              >
                <Send className="w-4 h-4" aria-hidden="true" />
                <span>{sending ? 'Sending…' : 'Submit Wholesale Enquiry'}</span>
              </button>
            </form>
          )}
        </div>
      </section>
    </div>
  );
};
