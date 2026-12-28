import React, { useEffect, useMemo, useState } from 'react';
import {
  ArrowLeft,
  BadgePercent,
  Check,
  Heart,
  Lock,
  Minus,
  Plus,
  ShieldCheck,
} from 'lucide-react';
import {
  AuthUser,
  CustomerTier,
  Product,
  WholesaleUnit,
} from '../types/distributor';
import {
  canViewWholesalePricing,
  formatCurrency,
  getPriceModeLabel,
  getUnitPrice,
  roundCents,
  stockLabel,
} from '../utils/wholesale';
import { OptionPicker } from '../../shared/OptionPicker';
import { RefundNote } from '../../shared/Refunds';
import { asOptions } from '../utils/variants';
import { CardCartButton } from './CardCartButton';
import { ProductGallery } from './ProductGallery';
import { useShop } from '../lib/shop';
import { SnackArtwork } from './SnackArtwork';

interface ProductDetailViewProps {
  product: Product;
  /** One per product, for the suggestions. */
  allProducts: Product[];
  /** The other flavours and sizes, this one included. */
  variants: Product[];
  onSelectVariant: (productId: string) => void;
  customerTier: CustomerTier;
  currentUser: AuthUser | null;
  isFavorite: boolean;
  onToggleFavorite: (productId: string) => void;
  onSelectProduct: (product: Product) => void;
  onBack: () => void;
  /** False when it could not be added; the app explains why. */
  onAddToCart: (productId: string, unit: WholesaleUnit, quantity: number) => boolean;
  /** From a suggestion's card. */
  onQuickAdd: (productId: string, unit: WholesaleUnit, quantity: number) => boolean;
  onGoToCart: () => void;
  onGoToAccount: () => void;
}

/** The promotions this product is in. */
const ProductDeals: React.FC<{ product: Product }> = ({ product }) => {
  const shop = useShop();
  if (!product.deals?.length) return null;
  return (
    <ul className="space-y-1.5 rounded-2xl bg-[#FCEAD9] px-4 py-3 text-sm text-[#3D2514]">
      {product.deals.map((deal) => {
        const ends = shop?.deals.find((d) => d.id === deal.id)?.endsOn;
        return (
          <li key={deal.id} className="flex items-start gap-2.5">
            <BadgePercent className="mt-0.5 h-[18px] w-[18px] shrink-0 text-[#92400E]" aria-hidden="true" />
            <span>
              <strong className="font-semibold">{deal.label}</strong>
              {ends ? <span className="text-[#6E503B]"> · until {new Date(`${ends}T00:00`).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' })}</span> : null}
            </span>
          </li>
        );
      })}
    </ul>
  );
};

export const ProductDetailView: React.FC<ProductDetailViewProps> = ({
  product,
  allProducts,
  variants,
  onSelectVariant,
  customerTier,
  currentUser,
  isFavorite,
  onToggleFavorite,
  onSelectProduct,
  onBack,
  onAddToCart,
  onQuickAdd,
  onGoToCart,
  onGoToAccount,
}) => {
  const shop = useShop();
  const canSeePrices = canViewWholesalePricing(currentUser);
  const [unit, setUnit] = useState<WholesaleUnit>('carton');
  const [qty, setQty] = useState<number>(1);
  const [addedSuccess, setAddedSuccess] = useState(false);

  useEffect(() => {
    setUnit('carton');
    setQty(1);
    window.scrollTo({ top: 0, behavior: 'instant' });
  }, [product.productId]);

  useEffect(() => setAddedSuccess(false), [product.id]);

  // The other options' photos load ahead, so they show at once when picked.
  useEffect(() => {
    for (const src of new Set(variants.map((v) => v.image))) if (src) new Image().src = src;
  }, [variants]);

  const options = useMemo(() => asOptions(variants), [variants]);
  const optionPicker =
    variants.length > 1 ? (
      <div className="[&>fieldset:first-child]:mt-0">
        <OptionPicker variants={options} variant={options.find((o) => o.id === product.id) ?? options[0]} onChange={(next) => onSelectVariant(next.id)} />
      </div>
    ) : null;

  const activeUnitPrice = getUnitPrice(product, unit, qty, customerTier);
  const comparePrice =
    unit === 'carton'
      ? roundCents(product.pricePerPack * product.packsPerCarton)
      : roundCents(product.pricePerPack * 1.1);
  const discountPct =
    comparePrice > activeUnitPrice
      ? Math.round(((comparePrice - activeUnitPrice) / comparePrice) * 100)
      : 0;

  const soldOut = product.stockPacks <= 0;
  const unavailable = unit === 'carton' ? product.stockCartons <= 0 : soldOut;

  const relatedProducts = allProducts
    .filter((p) => p.productId !== product.productId && p.category === product.category)
    .concat(
      allProducts.filter(
        (p) => p.productId !== product.productId && p.category !== product.category
      )
    )
    .slice(0, 3);

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!onAddToCart(product.id, unit, qty)) return;
    setAddedSuccess(true);
    setTimeout(() => setAddedSuccess(false), 2000);
  };

  return (
    <div className="min-h-screen bg-gradient-to-b from-[#E2F0CF] via-[#F2F8EA] to-[#FAF8F3] md:bg-none md:bg-[#FAF8F3] pb-24 md:pb-12">
      {/* ==================== MOBILE VIEW ==================== */}
      <div className="md:hidden px-5 pt-4 space-y-4">
        <header className="flex items-center justify-between">
          <button
            type="button"
            onClick={onBack}
            aria-label="Back to home"
            className="w-10 h-10 -ml-2 inline-flex items-center justify-center text-[#182B21] rounded-full active:bg-black/5"
          >
            <ArrowLeft className="w-5 h-5" strokeWidth={1.9} aria-hidden="true" />
          </button>

          <h1 className="font-display text-[15px] font-semibold text-[#182B21]">
            Product Details
          </h1>

          <button
            type="button"
            onClick={() => onToggleFavorite(product.id)}
            aria-label={
              isFavorite ? 'Remove from favourites' : 'Save to favourites'
            }
            aria-pressed={isFavorite}
            className="w-10 h-10 -mr-2 inline-flex items-center justify-center text-[#182B21] rounded-full active:bg-black/5"
          >
            <Heart
              className={`w-5 h-5 ${
                isFavorite ? 'fill-[#DC2626] text-[#DC2626]' : 'text-[#182B21]'
              }`}
              strokeWidth={1.8}
              aria-hidden="true"
            />
          </button>
        </header>

        <ProductGallery key={product.images?.join() || product.productId} product={product} />

        <form onSubmit={handleSubmit} className="space-y-4">
          <div className="space-y-0.5">
            <div className="flex items-start justify-between gap-3">
              <h2 className="font-display text-[19px] font-bold text-[#182B21] leading-[1.25]">
                {product.productName}
              </h2>
            </div>
            <p className="text-[12px] text-[#7D8C83] tabular-nums">
              {product.netWeight}
            </p>
          </div>

          <ProductDeals product={product} />

          {optionPicker}

          {canSeePrices ? (
            <div className="space-y-1">
              <div className="flex flex-wrap items-center gap-2.5">
                <span className="text-[22px] font-bold text-[#182B21] tabular-nums tracking-tight">
                  {formatCurrency(activeUnitPrice)}
                </span>
                {discountPct > 0 && (
                  <>
                    <span className="text-[13px] text-[#98A49D] line-through tabular-nums">
                      {formatCurrency(comparePrice)}
                    </span>
                    <span className="px-2.5 py-0.5 rounded-full bg-[#DCEBC7] text-[#3D7B1B] text-[10px] font-bold tracking-wide uppercase tabular-nums">
                      {discountPct}% OFF
                    </span>
                  </>
                )}
              </div>
              <p className="text-[11px] font-semibold text-[#3D7B1B]">
                {getPriceModeLabel(customerTier)}
              </p>
            </div>
          ) : (
            <div className="bg-white/90 rounded-[16px] p-3.5 shadow-[0_6px_18px_-5px_rgba(16,42,28,0.08)] flex items-center gap-3">
              <div className="w-9 h-9 rounded-xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center shrink-0">
                <Lock className="w-4 h-4" aria-hidden="true" />
              </div>
              <div className="min-w-0">
                <p className="text-xs font-bold text-[#0B3E1D]">
                  Reseller &amp; Wholesale Price Locked
                </p>
                <p className="text-[11px] text-[#5D7064]">
                  Sign in with your account to see reseller or wholesale prices.
                </p>
              </div>
            </div>
          )}

          <p className="text-[13px] text-[#6E7D74] leading-[1.55]">
            {product.description}
          </p>

          {(product.ingredients || product.origin) && (
            <div className="bg-white/85 rounded-[16px] p-3 text-xs text-[#4F6356] space-y-1">
              {product.origin && (
                <p>
                  <strong className="text-[#0B3E1D]">Origin:</strong> {product.origin} · Barcode{' '}
                  <span className="font-mono text-[11px]">{product.barcode}</span>
                </p>
              )}
              {product.ingredients && (
                <p>
                  <strong className="text-[#0B3E1D]">Ingredients:</strong> {product.ingredients}
                </p>
              )}
              {product.allergenNote && (
                <p className="font-semibold text-[#B45309]">{product.allergenNote}</p>
              )}
            </div>
          )}

          {canSeePrices ? (
            <>
              <div className="flex items-center gap-3 pt-1">
                <div className="inline-flex items-center gap-2.5 bg-white rounded-[16px] px-2.5 h-[50px] shadow-[0_8px_22px_-6px_rgba(16,42,28,0.1)] shrink-0">
                  <button
                    type="button"
                    onClick={() => setQty((prev) => Math.max(1, prev - 1))}
                    aria-label="Decrease quantity"
                    className="w-7 h-7 rounded-full bg-[#F1F4F1] text-[#182B21] inline-flex items-center justify-center active:scale-95"
                  >
                    <Minus className="w-3.5 h-3.5" aria-hidden="true" />
                  </button>
                  <input
                    type="number"
                    min={1}
                    max={999}
                    value={qty}
                    onChange={(e) =>
                      setQty(
                        Math.max(1, parseInt(e.target.value || '1', 10) || 1)
                      )
                    }
                    aria-label="Purchase quantity"
                    className="w-6 text-center text-[15px] font-bold text-[#182B21] bg-transparent focus:outline-none tabular-nums"
                  />
                  <button
                    type="button"
                    onClick={() => setQty((prev) => prev + 1)}
                    aria-label="Increase quantity"
                    className="w-7 h-7 rounded-full bg-[#F1F4F1] text-[#182B21] inline-flex items-center justify-center active:scale-95"
                  >
                    <Plus className="w-3.5 h-3.5" aria-hidden="true" />
                  </button>
                </div>

                <button
                  type="submit"
                  disabled={unavailable}
                  className="flex-1 min-w-0 h-[50px] px-4 rounded-[16px] bg-[#3D7B1B] hover:bg-[#2E6113] text-white text-[14px] font-semibold shadow-[0_12px_24px_-6px_rgba(61,123,27,0.45)] inline-flex items-center justify-center gap-1.5 disabled:opacity-50 transition-all active:scale-[0.99]"
                >
                  {addedSuccess ? (
                    <>
                      <Check className="w-4 h-4 shrink-0" aria-hidden="true" />
                      <span className="truncate">Added to Cart</span>
                    </>
                  ) : (
                    <span className="truncate">Add to Cart</span>
                  )}
                </button>
              </div>

              {addedSuccess && (
                <div className="flex items-center justify-between bg-[#EAF3DD] rounded-2xl px-3.5 py-2.5 text-xs font-semibold text-[#0B3E1D]">
                  <span>
                    Added to cart ({qty} {unit}).
                  </span>
                  <button
                    type="button"
                    onClick={onGoToCart}
                    className="text-[#3D7B1B] underline ml-2 shrink-0"
                  >
                    View Cart →
                  </button>
                </div>
              )}
            </>
          ) : (
            <button
              type="button"
              onClick={onGoToAccount}
              className="w-full h-[50px] px-4 rounded-[16px] bg-[#3D7B1B] hover:bg-[#2E6113] text-white text-[14px] font-semibold shadow-[0_12px_24px_-6px_rgba(61,123,27,0.45)] inline-flex items-center justify-center gap-2 transition-all"
            >
              <Lock className="w-4 h-4" aria-hidden="true" />
              <span>Sign In to View Price &amp; Order</span>
            </button>
          )}
        </form>

        {/* B2B Wholesale Tier Details */}
        <section className="pt-1">
          <div className="bg-white rounded-[18px] p-4 shadow-[0_6px_18px_-5px_rgba(16,42,28,0.07)] space-y-2.5">
            <div className="flex items-center justify-between gap-2">
              <span className="text-xs font-bold text-[#182B21]">
                Wholesale Tier Pricing
              </span>
              <div className="inline-flex p-0.5 bg-[#EFECE4] rounded-xl shrink-0">
                <button
                  type="button"
                  onClick={() => setUnit('carton')}
                  className={`px-2.5 py-1 text-[11px] font-semibold rounded-lg whitespace-nowrap transition-colors ${
                    unit === 'carton'
                      ? 'bg-white text-[#0B3E1D] shadow-2xs'
                      : 'text-[#5D7064]'
                  }`}
                >
                  Carton ({product.packsPerCarton})
                </button>
                <button
                  type="button"
                  onClick={() => setUnit('pack')}
                  className={`px-2.5 py-1 text-[11px] font-semibold rounded-lg whitespace-nowrap transition-colors ${
                    unit === 'pack'
                      ? 'bg-white text-[#0B3E1D] shadow-2xs'
                      : 'text-[#5D7064]'
                  }`}
                >
                  Pack
                </button>
              </div>
            </div>

            {canSeePrices ? (
              <div className="divide-y divide-[#EFECE4] text-xs">
                {product.tiers.map((tier) => {
                  const discounted = getUnitPrice(
                    product,
                    'carton',
                    tier.minQty,
                    customerTier
                  );
                  const isCurrent =
                    unit === 'carton' &&
                    qty >= tier.minQty &&
                    !product.tiers.some(
                      (t) => t.minQty > tier.minQty && qty >= t.minQty
                    );

                  return (
                    <div
                      key={tier.label}
                      className={`flex items-center justify-between py-2 px-2 rounded-lg ${
                        isCurrent
                          ? 'bg-[#EAF3DD] font-semibold text-[#0B3E1D]'
                          : 'text-[#5D7064]'
                      }`}
                    >
                      <span>{tier.label}</span>
                      <span className="font-semibold tabular-nums">
                        {formatCurrency(discounted)}
                      </span>
                    </div>
                  );
                })}
              </div>
            ) : (
              <p className="text-xs text-[#5D7064] py-2">
                Sign in to unlock 1+, 5+, and 15+ carton reseller &amp; wholesale
                tiers.
              </p>
            )}

            <div className="flex items-center gap-1.5 text-[11px] font-semibold text-[#3D7B1B] pt-1">
              <ShieldCheck className="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
              <span className="tabular-nums">
                {stockLabel(product)} · SKU {product.sku}
              </span>
            </div>
            {shop?.refunds && <RefundNote policy={shop.refunds} refundable={Boolean(product.refundable)} className="text-xs" />}
          </div>
        </section>

        {/* You May Also Like */}
        <section className="pt-2 space-y-2.5">
          <h2 className="font-display text-[13px] font-bold text-[#182B21]">
            You May Also Like
          </h2>

          <div className="grid grid-cols-3 gap-2.5">
            {relatedProducts.map((rel) => {
              const relPrice = getUnitPrice(rel, 'carton', 1, customerTier);
              return (
                <article
                  key={rel.id}
                  className="bg-white rounded-[16px] p-2 shadow-[0_6px_18px_-5px_rgba(16,42,28,0.08)] flex flex-col justify-between gap-1.5"
                >
                  <button
                    type="button"
                    onClick={() => onSelectProduct(rel)}
                    aria-label={`View details for ${rel.name}`}
                    className="text-left space-y-1.5 focus-visible:outline-none"
                  >
                    <SnackArtwork
                      style={rel.packagingStyle}
                      accentColor={rel.accentColor}
                      secondaryColor={rel.secondaryColor}
                      brand={rel.brand}
                      weightLabel={rel.netWeight}
                      imageSrc={rel.image}
                      altText={rel.name}
                      deal={rel.deals?.[0]?.label}
                      className="w-full aspect-square rounded-[12px]"
                    />
                    <h3 className="text-[11px] font-semibold text-[#182B21] truncate leading-tight px-0.5">
                      {rel.name}
                    </h3>
                  </button>

                  <div className="flex items-center justify-between gap-1 px-0.5 pb-0.5">
                    {canSeePrices ? (
                      <span className="text-[11px] font-bold text-[#182B21] tabular-nums whitespace-nowrap">
                        {rel.priceFrom ? <span className="font-medium text-[#73847A]">From </span> : null}
                        {formatCurrency(relPrice)}
                      </span>
                    ) : (
                      <button
                        type="button"
                        onClick={onGoToAccount}
                        className="min-w-0 text-left text-[10px] leading-tight font-semibold text-[#3D7B1B] hover:underline"
                      >
                        Sign in for price
                      </button>
                    )}
                    <CardCartButton product={rel} onAddToCart={onQuickAdd} size="sm" />
                  </div>
                </article>
              );
            })}
          </div>
        </section>
      </div>

      {/* ==================== DESKTOP VIEW (Balanced Full-Height Split) ==================== */}
      <div className="hidden md:block max-w-[1180px] mx-auto px-6 pt-8">
        <div className="flex items-center justify-between mb-6">
          <button
            type="button"
            onClick={onBack}
            className="inline-flex items-center gap-2 text-sm font-semibold text-[#4F6356] hover:text-[#3D7B1B] transition-colors"
          >
            <ArrowLeft className="w-4 h-4" aria-hidden="true" />
            <span>Back to Shop</span>
          </button>

          <button
            type="button"
            onClick={() => onToggleFavorite(product.id)}
            aria-pressed={isFavorite}
            className="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white shadow-[0_4px_16px_-4px_rgba(16,42,28,0.08)] text-xs font-semibold text-[#102A1C] hover:bg-[#FAF8F3]"
          >
            <Heart
              className={`w-4 h-4 ${
                isFavorite ? 'fill-[#DC2626] text-[#DC2626]' : 'text-[#4F6356]'
              }`}
              aria-hidden="true"
            />
            <span>{isFavorite ? 'Saved to Favourites' : 'Save Favourite'}</span>
          </button>
        </div>

        <div className="grid grid-cols-12 gap-8 lg:gap-10 items-stretch">
          {/* Left Stage Column: Matches full height of right card */}
          <div className="col-span-5 bg-gradient-to-b from-[#E2F0CF] via-[#EDF6E1] to-[#F7FAF1] rounded-[28px] p-6 flex flex-col justify-between gap-4 shadow-[0_10px_30px_-10px_rgba(16,42,28,0.08)]">
            <div className="flex items-center justify-between text-xs text-[#234730]">
              <span className="font-semibold">{product.category}</span>
              <span className="font-mono text-[#3D7B1B]">{product.sku}</span>
            </div>

            <ProductGallery key={product.images?.join() || product.productId} product={product} className="aspect-square" />

            <div className="border-t border-[#CBE0B3]/80 pt-3.5 grid grid-cols-2 gap-3 text-xs text-[#234730]">
              <div>
                <p className="text-[10px] uppercase tracking-wider text-[#587846] font-semibold">
                  Carton Format
                </p>
                <p className="font-semibold text-[#0B3E1D] mt-0.5">
                  {product.netWeight}
                </p>
              </div>
              {product.origin && (
                <div className="text-right">
                  <p className="text-[10px] uppercase tracking-wider text-[#587846] font-semibold">
                    Origin
                  </p>
                  <p className="font-semibold text-[#0B3E1D] mt-0.5">
                    {product.origin}
                  </p>
                </div>
              )}
            </div>
          </div>

          <form
            onSubmit={handleSubmit}
            className="col-span-7 min-w-0 bg-white rounded-[28px] p-7 shadow-[0_10px_30px_-10px_rgba(16,42,28,0.08)] space-y-5 flex flex-col justify-between"
          >
            <div className="space-y-5">
              <div className="space-y-1">
                <div className="flex items-start justify-between gap-3">
                  <h2 className="font-display text-3xl font-bold text-[#102A1C] leading-tight">
                    {product.productName}
                  </h2>
                </div>

                <p className="text-sm text-[#73847A] tabular-nums">
                  {product.netWeight} · {stockLabel(product)} ·
                  SKU <span className="font-mono text-xs">{product.sku}</span>
                </p>
              </div>

              <ProductDeals product={product} />

              {optionPicker}

              {canSeePrices ? (
                <div className="space-y-1">
                  <div className="flex flex-wrap items-center gap-3">
                    <span className="text-3xl font-bold text-[#102A1C] tabular-nums">
                      {formatCurrency(activeUnitPrice)}
                    </span>
                    {discountPct > 0 && (
                      <>
                        <span className="text-base text-[#98A49D] line-through tabular-nums">
                          {formatCurrency(comparePrice)}
                        </span>
                        <span className="text-xs font-bold text-[#3D7B1B] bg-[#DCEBC7] px-3 py-1 rounded-full uppercase tabular-nums">
                          {discountPct}% OFF
                        </span>
                      </>
                    )}
                    <span className="text-xs text-[#73847A]">
                      / {unit === 'carton' ? 'carton' : 'pack'}
                    </span>
                  </div>
                  <p className="text-xs font-semibold text-[#3D7B1B]">
                    {getPriceModeLabel(customerTier)}
                  </p>
                </div>
              ) : (
                <div className="bg-[#F4F8EE] rounded-2xl p-4 flex items-center gap-3">
                  <div className="w-10 h-10 rounded-xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center shrink-0">
                    <Lock className="w-5 h-5" aria-hidden="true" />
                  </div>
                  <div>
                    <p className="text-sm font-bold text-[#0B3E1D]">
                      Sign In to View Reseller &amp; Wholesale Prices
                    </p>
                    <p className="text-xs text-[#5D7064]">
                      Reseller and wholesale carton prices appear automatically once
                      you sign in to your account.
                    </p>
                  </div>
                </div>
              )}

              <div className="space-y-2.5">
                <p className="text-sm text-[#5D7064] leading-relaxed">
                  {product.description}
                </p>
                {(product.ingredients || product.origin) && (
                  <div className="rounded-xl bg-[#FAF8F3] border border-[#EFECE4] p-3 text-xs text-[#4F6356] space-y-1">
                    {product.origin && (
                      <p>
                        <strong className="text-[#0B3E1D]">Product of:</strong> {product.origin} ·{' '}
                        <span className="font-mono">Barcode {product.barcode}</span>
                      </p>
                    )}
                    {product.ingredients && (
                      <p>
                        <strong className="text-[#0B3E1D]">Ingredients:</strong> {product.ingredients}
                      </p>
                    )}
                    {product.allergenNote && (
                      <p className="font-semibold text-[#B45309]">{product.allergenNote}</p>
                    )}
                  </div>
                )}
                <div className="flex items-center gap-2 text-xs font-semibold text-[#3D7B1B]">
                  <ShieldCheck className="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>
                    {soldOut ? 'Out of stock' : `${stockLabel(product)} and ready to ship`}
                  </span>
                </div>
                {shop?.refunds && <RefundNote policy={shop.refunds} refundable={Boolean(product.refundable)} className="text-xs" />}
              </div>

              <div className="bg-[#FAF8F3] rounded-2xl p-4 border border-[#EFECE4] space-y-2">
                <div className="flex items-center justify-between gap-2">
                  <span className="text-xs font-semibold text-[#102A1C]">
                    Wholesale Carton Pricing
                  </span>
                  <div className="inline-flex p-0.5 bg-[#EFECE4] rounded-xl shrink-0">
                    <button
                      type="button"
                      onClick={() => setUnit('carton')}
                      className={`px-3 py-1 text-xs font-semibold rounded-lg whitespace-nowrap transition-colors ${
                        unit === 'carton'
                          ? 'bg-white text-[#0B3E1D] shadow-2xs'
                          : 'text-[#5D7064]'
                      }`}
                    >
                      Carton ({product.packsPerCarton})
                    </button>
                    <button
                      type="button"
                      onClick={() => setUnit('pack')}
                      className={`px-3 py-1 text-xs font-semibold rounded-lg whitespace-nowrap transition-colors ${
                        unit === 'pack'
                          ? 'bg-white text-[#0B3E1D] shadow-2xs'
                          : 'text-[#5D7064]'
                      }`}
                    >
                      Pack
                    </button>
                  </div>
                </div>

                {canSeePrices ? (
                  <div className="divide-y divide-[#EFECE4] text-xs">
                    {product.tiers.map((tier) => {
                      const discounted = getUnitPrice(
                        product,
                        'carton',
                        tier.minQty,
                        customerTier
                      );
                      const isCurrent =
                        unit === 'carton' &&
                        qty >= tier.minQty &&
                        !product.tiers.some(
                          (t) => t.minQty > tier.minQty && qty >= t.minQty
                        );

                      return (
                        <div
                          key={tier.label}
                          className={`flex items-center justify-between py-2 px-2.5 rounded-lg ${
                            isCurrent
                              ? 'bg-[#EAF3DD] font-semibold text-[#0B3E1D]'
                              : 'text-[#5D7064]'
                          }`}
                        >
                          <span>{tier.label}</span>
                          <span className="font-semibold tabular-nums">
                            {formatCurrency(discounted)}
                          </span>
                        </div>
                      );
                    })}
                  </div>
                ) : (
                  <p className="text-xs text-[#5D7064] py-2">
                    Volume carton tiers (1–4, 5–14, 15+ cartons) appear after sign
                    in.
                  </p>
                )}
              </div>
            </div>

            {canSeePrices ? (
              <div className="space-y-3 pt-1">
                <div className="flex items-center gap-3">
                  <div className="inline-flex items-center gap-3 bg-white border border-[#EFECE4] rounded-2xl px-3 h-12 shadow-[0_6px_18px_-5px_rgba(16,42,28,0.08)] shrink-0">
                    <button
                      type="button"
                      onClick={() => setQty((prev) => Math.max(1, prev - 1))}
                      aria-label="Decrease quantity"
                      className="w-8 h-8 rounded-full bg-[#F1F4F1] inline-flex items-center justify-center text-[#102A1C] hover:bg-[#EAF3DD]"
                    >
                      <Minus className="w-4 h-4" aria-hidden="true" />
                    </button>
                    <input
                      type="number"
                      min={1}
                      max={999}
                      value={qty}
                      onChange={(e) =>
                        setQty(
                          Math.max(1, parseInt(e.target.value || '1', 10) || 1)
                        )
                      }
                      aria-label="Purchase quantity"
                      className="w-10 text-center text-base font-bold text-[#102A1C] bg-transparent focus:outline-none tabular-nums"
                    />
                    <button
                      type="button"
                      onClick={() => setQty((prev) => prev + 1)}
                      aria-label="Increase quantity"
                      className="w-8 h-8 rounded-full bg-[#F1F4F1] inline-flex items-center justify-center text-[#102A1C] hover:bg-[#EAF3DD]"
                    >
                      <Plus className="w-4 h-4" aria-hidden="true" />
                    </button>
                  </div>

                  <button
                    type="submit"
                    disabled={unavailable}
                    className="flex-1 min-w-0 h-12 px-6 rounded-2xl bg-[#3D7B1B] hover:bg-[#2E6113] text-white font-semibold text-sm shadow-[0_12px_24px_-6px_rgba(61,123,27,0.4)] inline-flex items-center justify-center gap-2 disabled:opacity-50 transition-all"
                  >
                    {addedSuccess ? (
                      <>
                        <Check className="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Added to Cart</span>
                      </>
                    ) : (
                      <span className="tabular-nums truncate">
                        Add to Cart · {formatCurrency(activeUnitPrice * qty)}
                      </span>
                    )}
                  </button>
                </div>

                {addedSuccess && (
                  <div className="flex items-center justify-between bg-[#EAF3DD] rounded-2xl px-4 py-2.5 text-xs font-semibold text-[#0B3E1D]">
                    <span>Product successfully added to your cart.</span>
                    <button
                      type="button"
                      onClick={onGoToCart}
                      className="text-[#3D7B1B] underline ml-2 shrink-0"
                    >
                      View Cart →
                    </button>
                  </div>
                )}
              </div>
            ) : (
              <button
                type="button"
                onClick={onGoToAccount}
                className="w-full h-12 px-6 rounded-2xl bg-[#3D7B1B] hover:bg-[#2E6113] text-white font-semibold text-sm shadow-[0_12px_24px_-6px_rgba(61,123,27,0.4)] inline-flex items-center justify-center gap-2 transition-all"
              >
                <Lock className="w-4 h-4" aria-hidden="true" />
                <span>Sign In to View Price &amp; Order</span>
              </button>
            )}
          </form>
        </div>

        <section className="mt-10 space-y-4">
          <div className="flex items-center justify-between">
            <h2 className="font-display text-lg font-bold text-[#102A1C]">
              You May Also Like
            </h2>
            <button
              type="button"
              onClick={onBack}
              className="text-xs font-semibold text-[#3D7B1B] hover:underline"
            >
              See All
            </button>
          </div>

          <div className="grid grid-cols-4 lg:grid-cols-5 gap-4 max-lg:[&>:nth-child(5)]:hidden">
            {allProducts
              .filter((p) => p.productId !== product.productId)
              .slice(0, 5)
              .map((rel) => {
                const relPrice = getUnitPrice(rel, 'carton', 1, customerTier);
                return (
                  <article
                    key={rel.id}
                    className="bg-white rounded-[20px] p-3.5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] hover:shadow-[0_12px_28px_-6px_rgba(16,42,28,0.12)] transition-shadow flex flex-col justify-between gap-2.5"
                  >
                    <button
                      type="button"
                      onClick={() => onSelectProduct(rel)}
                      aria-label={`View details for ${rel.name}`}
                      className="text-left space-y-2 focus-visible:outline-none"
                    >
                      <SnackArtwork
                        style={rel.packagingStyle}
                        accentColor={rel.accentColor}
                        secondaryColor={rel.secondaryColor}
                        brand={rel.brand}
                        weightLabel={rel.netWeight}
                        imageSrc={rel.image}
                        altText={rel.name}
                        deal={rel.deals?.[0]?.label}
                        className="w-full h-28 sm:h-32"
                      />
                      <div>
                        <h3 className="text-sm font-semibold text-[#132A1E] line-clamp-1 leading-snug">
                          {rel.name}
                        </h3>
                        <p className="text-xs text-[#73847A] mt-0.5 truncate">
                          {rel.netWeight}
                        </p>
                      </div>
                    </button>

                    <div className="flex items-center justify-between gap-2 pt-0.5">
                      {canSeePrices ? (
                        <span className="text-sm font-bold text-[#102A1C] tabular-nums whitespace-nowrap">
                          {rel.priceFrom ? <span className="font-medium text-[#73847A]">From </span> : null}
                        {formatCurrency(relPrice)}
                        </span>
                      ) : (
                        <button
                          type="button"
                          onClick={onGoToAccount}
                          className="flex-1 min-w-0 min-h-8 py-1.5 px-2.5 rounded-xl text-left leading-tight bg-[#F4F8EE] hover:bg-[#EAF3DD] text-[#0B3E1D] text-xs font-semibold inline-flex items-center justify-between gap-1.5"
                        >
                          <span>Sign in for price</span>
                          <Lock className="hidden sm:block w-3.5 h-3.5 text-[#3D7B1B]" aria-hidden="true" />
                        </button>
                      )}
                      <CardCartButton product={rel} onAddToCart={onQuickAdd} size="sm" />
                    </div>
                  </article>
                );
              })}
          </div>
        </section>
      </div>
    </div>
  );
};
