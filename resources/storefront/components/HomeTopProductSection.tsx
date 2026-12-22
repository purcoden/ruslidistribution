import React, { useState } from 'react';
import {
  ArrowRight,
  Award,
  Check,
  Lock,
  Plus,
  Star,
} from 'lucide-react';
import { CustomerTier, Product, WholesaleUnit } from '../types/distributor';
import {
  formatCurrency,
  getPriceModeLabel,
  getUnitPrice,
} from '../utils/wholesale';

interface HomeTopProductSectionProps {
  product: Product;
  customerTier: CustomerTier;
  canSeePrices: boolean;
  onSelectProduct: (product: Product) => void;
  /** False when it could not be added; the app explains why. */
  onAddToCart: (productId: string, unit: WholesaleUnit, quantity: number) => boolean;
  onSignIn: () => void;
}

export const HomeTopProductSection: React.FC<HomeTopProductSectionProps> = ({
  product,
  customerTier,
  canSeePrices,
  onSelectProduct,
  onAddToCart,
  onSignIn,
}) => {
  const [added, setAdded] = useState(false);

  const memberCartonPrice = getUnitPrice(product, 'carton', 1, customerTier);
  const tier15Price = getUnitPrice(product, 'carton', 15, customerTier);

  const handleAdd = () => {
    if (!onAddToCart(product.id, 'carton', 1)) return;
    setAdded(true);
    setTimeout(() => setAdded(false), 1200);
  };

  return (
    <section
      aria-label="ANA Foods top featured product"
      className="relative overflow-hidden rounded-[28px] bg-gradient-to-br from-[#0B3E1D] via-[#124926] to-[#195830] text-white p-5 sm:p-8 lg:p-10 shadow-[0_16px_38px_-14px_rgba(11,62,29,0.4)]"
    >
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-10 items-stretch">
        {/* Left: Full-Bleed Studio Tabletop Product Stage */}
        <div className="lg:col-span-5 flex flex-col justify-between bg-[#144B27] rounded-[22px] overflow-hidden border border-white/15 shadow-[0_14px_30px_-10px_rgba(0,0,0,0.35)]">
          <div className="flex items-center justify-between text-xs text-[#DCEAD2] px-4 py-3 bg-[#0E391D]/90 border-b border-white/10">
            <span className="font-semibold text-[#A8D946]">
              Best Seller · {product.brand}
            </span>
            <span className="inline-flex items-center gap-1 font-semibold text-white">
              <Star className="w-3.5 h-3.5 fill-[#A8D946] text-[#A8D946]" aria-hidden="true" />
              {product.origin ?? product.category}
            </span>
          </div>

          <button
            type="button"
            onClick={() => onSelectProduct(product)}
            aria-label={`Inspect ${product.name}`}
            className="w-full flex-1 aspect-[4/3] min-h-[260px] overflow-hidden focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#A8D946] group"
          >
            {product.image ? (
              <img
                src={product.image}
                alt={`${product.name} ANA Foods studio packaging`}
                referrerPolicy="no-referrer"
                className="w-full h-full object-cover transition-transform duration-300 group-hover:scale-[1.03]"
              />
            ) : null}
          </button>

          <div className="flex items-center justify-between text-[11px] sm:text-xs text-[#DCEAD2] px-4 py-3 bg-[#0E391D]/90 border-t border-white/10 tabular-nums">
            <span>{product.origin ?? 'Bangka, Indonesia'}</span>
            <span className="font-mono text-[#A8D946]">SKU {product.sku}</span>
          </div>
        </div>

        {/* Right: Editorial Story, Key Specs & Member Pricing / Actions */}
        <div className="lg:col-span-7 flex flex-col justify-between gap-6 py-1">
          <div className="space-y-3.5">
            <p className="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-[#A8D946]">
              <Award className="w-4 h-4" aria-hidden="true" />
              <span>Featured Best Seller</span>
            </p>

            <h2
              className="font-display text-2xl sm:text-3xl lg:text-4xl font-bold text-white leading-[1.18]"
              style={{ textWrap: 'balance' }}
            >
              {product.name}
            </h2>

            <p className="text-sm sm:text-base text-[#DCEAD2] leading-relaxed max-w-2xl">
              {product.description} Packed fresh in moisture-sealed pouches so
              every elongated fish cracker keeps its light, crispy Bangka crunch
              from our Hornsby depot straight to your shelves.
            </p>
          </div>

          {/* Highlight Metrics Strip */}
          <div className="grid grid-cols-3 gap-3 sm:gap-4 border-y border-white/15 py-4">
            <div>
              <p className="font-display text-lg sm:text-2xl font-bold text-[#A8D946] tabular-nums">
                25% Fish
              </p>
              <p className="text-[11px] sm:text-xs text-[#DCEAD2]">
                Real mackerel paste
              </p>
            </div>
            <div>
              <p className="font-display text-lg sm:text-2xl font-bold text-white tabular-nums">
                {product.packsPerCarton} Packs
              </p>
              <p className="text-[11px] sm:text-xs text-[#DCEAD2]">
                120g sealed pouches / ctn
              </p>
            </div>
            <div>
              <p className="font-display text-lg sm:text-2xl font-bold text-white tabular-nums">
                {product.stockCartons} Ctns
              </p>
              <p className="text-[11px] sm:text-xs text-[#DCEAD2]">
                Ready in NSW stock
              </p>
            </div>
          </div>

          {/* Ingredients & Allergen Summary */}
          <div className="text-xs text-[#D4E3CB] space-y-1">
            {product.ingredients && (
              <p className="leading-relaxed">
                <strong className="text-white">Ingredients:</strong>{' '}
                {product.ingredients}
              </p>
            )}
            {product.allergenNote && (
              <p className="font-semibold text-[#FCD34D]">
                {product.allergenNote}
              </p>
            )}
          </div>

          {/* Pricing + Primary CTA */}
          <div className="bg-white/10 rounded-[20px] p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border border-white/15">
            {canSeePrices ? (
              <div>
                <p className="text-[11px] font-semibold uppercase tracking-wider text-[#A8D946]">
                  {getPriceModeLabel(customerTier)}
                </p>
                <div className="flex items-baseline gap-2 mt-0.5">
                  <span className="text-2xl font-bold text-white tabular-nums">
                    {formatCurrency(memberCartonPrice)}
                  </span>
                  <span className="text-xs text-[#DCEAD2]">/ carton</span>
                </div>
                <p className="text-xs text-[#DCEAD2] mt-0.5 tabular-nums">
                  15+ cartons volume rate: {formatCurrency(tier15Price)}
                </p>
              </div>
            ) : (
              <div className="flex items-center gap-3">
                <span className="w-10 h-10 rounded-xl bg-white/15 text-[#A8D946] flex items-center justify-center shrink-0">
                  <Lock className="w-4 h-4" aria-hidden="true" />
                </span>
                <div>
                  <p className="text-sm font-bold text-white">
                    Reseller &amp; Wholesale Rate Locked
                  </p>
                  <p className="text-xs text-[#DCEAD2]">
                    Sign in to see your reseller or wholesale carton price.
                  </p>
                </div>
              </div>
            )}

            <div className="flex flex-wrap items-center gap-2.5 shrink-0">
              {canSeePrices ? (
                <button
                  type="button"
                  onClick={handleAdd}
                  className="inline-flex items-center justify-center gap-1.5 px-5 py-2.5 rounded-full bg-[#8DBA18] hover:bg-[#7EA814] text-[#0B3E1D] text-xs sm:text-sm font-bold transition-colors min-h-[42px] whitespace-nowrap"
                >
                  {added ? (
                    <>
                      <Check className="w-4 h-4" aria-hidden="true" />
                      <span>Added 1 Carton</span>
                    </>
                  ) : (
                    <>
                      <Plus className="w-4 h-4" aria-hidden="true" />
                      <span>Add 1 Carton</span>
                    </>
                  )}
                </button>
              ) : (
                <button
                  type="button"
                  onClick={onSignIn}
                  className="inline-flex items-center justify-center gap-1.5 px-5 py-2.5 rounded-full bg-[#8DBA18] hover:bg-[#7EA814] text-[#0B3E1D] text-xs sm:text-sm font-bold transition-colors min-h-[42px] whitespace-nowrap"
                >
                  <Lock className="w-3.5 h-3.5" aria-hidden="true" />
                  <span>Sign In for Price</span>
                </button>
              )}

              <button
                type="button"
                onClick={() => onSelectProduct(product)}
                className="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-full bg-white/15 hover:bg-white/25 text-white text-xs sm:text-sm font-semibold transition-colors min-h-[42px] whitespace-nowrap"
              >
                <span>View Details</span>
                <ArrowRight className="w-4 h-4" aria-hidden="true" />
              </button>
            </div>
          </div>
        </div>
      </div>
    </section>
  );
};
