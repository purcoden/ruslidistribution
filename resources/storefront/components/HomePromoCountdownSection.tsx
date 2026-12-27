import React, { useEffect, useMemo, useState } from 'react';
import {
  ArrowRight,
  Check,
  Clock,
  Copy,
  Lock,
  Plus,
  Tag,
} from 'lucide-react';
import { FeaturedPromo, Product, WholesaleUnit } from '../types/distributor';
import {
  formatCurrency,
  getPromoTimeRemaining,
  getUnitPrice,
  roundCents,
} from '../utils/wholesale';

interface HomePromoCountdownSectionProps {
  promo: FeaturedPromo;
  promoProducts: Product[];
  canSeePrices: boolean;
  onSelectProduct: (product: Product) => void;
  /** False when it could not be added; the app explains why. */
  onAddToCart: (productId: string, unit: WholesaleUnit, quantity: number) => boolean;
  onSignIn: () => void;
}

export const HomePromoCountdownSection: React.FC<
  HomePromoCountdownSectionProps
> = ({
  promo,
  promoProducts,
  canSeePrices,
  onSelectProduct,
  onAddToCart,
  onSignIn,
}) => {
  const targetTimestamp = useMemo(() => new Date(promo.endsAt).getTime(), [promo.endsAt]);
  const [countdown, setCountdown] = useState(() =>
    getPromoTimeRemaining(targetTimestamp, Date.now())
  );
  const [copiedCode, setCopiedCode] = useState(false);
  const [addedId, setAddedId] = useState<string | null>(null);

  useEffect(() => {
    const intervalId = window.setInterval(() => {
      setCountdown(getPromoTimeRemaining(targetTimestamp, Date.now()));
    }, 1000);
    return () => window.clearInterval(intervalId);
  }, [targetTimestamp]);

  const handleCopyCode = async () => {
    try {
      if (navigator.clipboard?.writeText) {
        await navigator.clipboard.writeText(promo.code);
      }
    } catch {
      // ignore clipboard restrictions in headless browsers
    }
    setCopiedCode(true);
    setTimeout(() => setCopiedCode(false), 1800);
  };

  const handleQuickAdd = (product: Product) => {
    if (!onAddToCart(product.id, 'carton', 1)) return;
    setAddedId(product.id);
    setTimeout(() => {
      setAddedId((curr) => (curr === product.id ? null : curr));
    }, 1000);
  };

  if (promoProducts.length === 0 || countdown.expired) return null;

  const timerUnits = [
    { value: countdown.days, label: 'Days' },
    { value: countdown.hours, label: 'Hours' },
    { value: countdown.minutes, label: 'Mins' },
    { value: countdown.seconds, label: 'Secs' },
  ];

  return (
    <section
      aria-label="Limited-time promo products with countdown"
      className="rounded-[28px] bg-gradient-to-br from-[#FFF6EB] via-[#FDF0DF] to-[#FAF8F3] border border-[#EFE1CC] p-5 sm:p-7 lg:p-8 shadow-[0_10px_28px_-10px_rgba(61,37,20,0.1)] space-y-6"
    >
      {/* Top Header + Live Countdown Row */}
      <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-5 pb-5 border-b border-[#EADBC5]">
        <div className="space-y-1.5 max-w-2xl">
          <p className="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-[#B45309]">
            <Tag className="w-3.5 h-3.5" aria-hidden="true" />
            <span>Limited-Time Promo · {promo.label}</span>
          </p>
          <h2
            className="font-display text-xl sm:text-2xl lg:text-3xl font-bold text-[#3D2514] leading-snug"
            style={{ textWrap: 'balance' }}
          >
            {promoProducts.map((p) => p.name).join(' & ')}
          </h2>
          <p className="text-xs sm:text-sm text-[#6E503B]">
            Apply promo code <strong className="font-bold">{promo.code}</strong> at
            checkout for {promo.percent}% off your order
            {promo.minSubtotal ? ` over ${formatCurrency(promo.minSubtotal)}` : ''} until
            the timer ends.
          </p>
        </div>

        <div className="flex flex-col sm:flex-row sm:items-center gap-3 shrink-0">
          <div
            aria-label="Promo countdown timer"
            className="flex items-center gap-2"
          >
            <span className="hidden sm:inline-flex items-center justify-center w-9 h-9 rounded-xl bg-[#B45309]/10 text-[#B45309]">
              <Clock className="w-4 h-4" aria-hidden="true" />
            </span>
            <div className="grid grid-cols-4 gap-2">
              {timerUnits.map((unit) => (
                <div
                  key={unit.label}
                  className="bg-white rounded-xl border border-[#EADBC5] px-3 py-2 text-center min-w-[58px] shadow-2xs"
                >
                  <p className="font-mono text-lg sm:text-xl font-bold text-[#3D2514] leading-none tabular-nums">
                    {unit.value}
                  </p>
                  <p className="text-[10px] font-semibold uppercase tracking-wider text-[#8C6447] mt-1">
                    {unit.label}
                  </p>
                </div>
              ))}
            </div>
          </div>

          <button
            type="button"
            onClick={handleCopyCode}
            aria-label={`Copy promo code ${promo.code}`}
            className="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-full bg-[#3D2514] hover:bg-[#2B190D] text-white text-xs font-semibold transition-colors min-h-[42px] whitespace-nowrap shrink-0"
          >
            {copiedCode ? (
              <>
                <Check className="w-3.5 h-3.5 text-[#A8D946]" aria-hidden="true" />
                <span>Code {promo.code} Copied</span>
              </>
            ) : (
              <>
                <Copy className="w-3.5 h-3.5" aria-hidden="true" />
                <span>Copy {promo.code}</span>
              </>
            )}
          </button>
        </div>
      </div>

      {/* Promo Product Cards */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-6">
        {promoProducts.map((product) => {
          const regularMemberPrice = getUnitPrice(product, 'carton', 1);
          const promoNetPrice = roundCents(regularMemberPrice * (1 - promo.percent / 100));
          const isAdded = addedId === product.id;

          return (
            <article
              key={`promo-${product.id}`}
              className="bg-white rounded-[22px] p-4 sm:p-5 shadow-[0_8px_24px_-8px_rgba(61,37,20,0.1)] grid grid-cols-12 gap-4 items-center"
            >
              <button
                type="button"
                onClick={() => onSelectProduct(product)}
                aria-label={`View promo details for ${product.name}`}
                className="col-span-5 aspect-[4/3] rounded-2xl bg-[#EAF3DD] overflow-hidden focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#B45309] group"
              >
                {product.image ? (
                  <img
                    src={product.image}
                    alt={`${product.name} ANA Foods studio packaging`}
                    referrerPolicy="no-referrer"
                    className="w-full h-full object-cover transition-transform duration-200 group-hover:scale-[1.03]"
                  />
                ) : null}
              </button>

              <div className="col-span-7 flex flex-col justify-between gap-3 min-w-0">
                <div className="space-y-1">
                  <p className="text-[11px] font-semibold text-[#B45309]">
                    Promo Code {promo.code} · {promo.percent}% Off
                  </p>
                  <h3 className="font-display text-base sm:text-lg font-bold text-[#102A1C] leading-snug">
                    {product.name}
                  </h3>
                  <p className="text-xs text-[#6E503B] tabular-nums">
                    {[product.netWeight, product.origin].filter(Boolean).join(' · ')}
                  </p>
                  <p className="text-xs text-[#5D7064] line-clamp-2 pt-0.5">
                    {product.description}
                  </p>
                </div>

                {canSeePrices ? (
                  <div className="space-y-2.5 pt-1">
                    <div className="flex flex-wrap items-baseline gap-2">
                      <span className="text-lg sm:text-xl font-bold text-[#0B3E1D] tabular-nums">
                        {formatCurrency(promoNetPrice)}
                      </span>
                      <span className="text-xs text-[#8A9990] line-through tabular-nums">
                        {formatCurrency(regularMemberPrice)}
                      </span>
                      <span className="text-[11px] font-semibold text-[#B45309]">
                        with {promo.code}
                      </span>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                      <button
                        type="button"
                        onClick={() => handleQuickAdd(product)}
                        className="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-full bg-[#3D7B1B] hover:bg-[#2E6113] text-white text-xs font-semibold transition-colors min-h-[38px] whitespace-nowrap"
                      >
                        {isAdded ? (
                          <>
                            <Check className="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Added</span>
                          </>
                        ) : (
                          <>
                            <Plus className="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Add Carton</span>
                          </>
                        )}
                      </button>

                      <button
                        type="button"
                        onClick={() => onSelectProduct(product)}
                        className="inline-flex items-center gap-1 text-xs font-semibold text-[#3D2514] hover:text-[#3D7B1B] px-2 py-2 whitespace-nowrap"
                      >
                        <span>Details</span>
                        <ArrowRight className="w-3.5 h-3.5" aria-hidden="true" />
                      </button>
                    </div>
                  </div>
                ) : (
                  <div className="space-y-2 pt-1">
                    <p className="text-[11px] text-[#6E503B]">
                      Sign in to see your trade price with this promo.
                    </p>
                    <div className="flex flex-wrap items-center gap-2">
                      <button
                        type="button"
                        onClick={onSignIn}
                        className="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-full bg-[#3D7B1B] hover:bg-[#2E6113] text-white text-xs font-semibold transition-colors min-h-[38px] whitespace-nowrap"
                      >
                        <Lock className="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Sign In for Promo Price</span>
                      </button>
                      <button
                        type="button"
                        onClick={() => onSelectProduct(product)}
                        className="inline-flex items-center gap-1 text-xs font-semibold text-[#3D2514] hover:text-[#3D7B1B] px-2 py-2 whitespace-nowrap"
                      >
                        <span>Details</span>
                        <ArrowRight className="w-3.5 h-3.5" aria-hidden="true" />
                      </button>
                    </div>
                  </div>
                )}
              </div>
            </article>
          );
        })}
      </div>
    </section>
  );
};
