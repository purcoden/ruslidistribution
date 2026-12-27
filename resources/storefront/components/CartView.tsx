import React, { useEffect, useState } from 'react';
import {
  ArrowRight,
  Lock,
  Minus,
  Plus,
  ShoppingBag,
  Tag,
  Trash2,
} from 'lucide-react';
import {
  AuthUser,
  CartItem,
  Product,
  WholesaleUnit,
} from '../types/distributor';
import {
  canViewWholesalePricing,
  formatCurrency,
  getUnitPrice,
  unitLabel,
} from '../utils/wholesale';
import { EMPTY_TOTALS, dealHint, dealNames, quotedLine, useQuote } from '../lib/useQuote';
import { LineDeal, EarnPoints } from '../../shared/Deals';
import { SnackArtwork } from './SnackArtwork';
import { PageHeader } from './PageHeader';

interface CartViewProps {
  items: CartItem[];
  products: Product[];
  currentUser: AuthUser | null;
  promoCode: string;
  onApplyPromoCode: (code: string) => void;
  onUpdateQty: (productId: string, unit: WholesaleUnit, delta: number) => void;
  onRemoveItem: (productId: string, unit: WholesaleUnit) => void;
  onClearCart: () => void;
  onBackHome: () => void;
  onProceedToCheckout: () => void;
  onGoToAccount: () => void;
}

export const CartView: React.FC<CartViewProps> = ({
  items,
  products,
  currentUser,
  promoCode,
  onApplyPromoCode,
  onUpdateQty,
  onRemoveItem,
  onClearCart,
  onBackHome,
  onProceedToCheckout,
  onGoToAccount,
}) => {
  const canSeePrices = canViewWholesalePricing(currentUser);
  const [promoInput, setPromoInput] = useState(promoCode);
  const [promoFeedback, setPromoFeedback] = useState<{
    ok: boolean;
    message: string;
  } | null>(null);

  const { quote, error: quoteError, loading } = useQuote(
    '/quote',
    items,
    { promoCode: promoCode || null, deliveryMethod: 'delivery' },
    canSeePrices
  );
  const totals = quote?.totals ?? EMPTY_TOTALS;
  const itemCount = items.reduce((sum, i) => sum + i.quantity, 0);

  // The server decides whether a code is valid; show its answer once the quote comes back.
  useEffect(() => {
    if (!promoCode || !quote?.promo) return;
    if (quote.promo.valid) {
      setPromoFeedback({ ok: true, message: `${quote.promo.label} applied (-${formatCurrency(quote.promo.discountAmount)})` });
    } else {
      setPromoFeedback({ ok: false, message: quote.promo.error ?? 'This code can’t be used.' });
      onApplyPromoCode('');
    }
  }, [quote, promoCode, onApplyPromoCode]);

  const handlePromoSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const code = promoInput.trim().toUpperCase();
    if (!code) {
      setPromoFeedback({ ok: false, message: 'Please enter a promo code first.' });
      return;
    }
    setPromoFeedback(null);
    onApplyPromoCode(code);
  };

  return (
    <>
    <PageHeader
        page="cart"
        compact
        width="max-w-5xl px-4 sm:px-6"
        title="My Cart"
        subtitle={`${itemCount} ${itemCount === 1 ? 'item' : 'items'}${currentUser?.tierLabel ? ` · ${currentUser.tierLabel}` : ''}`}
        onBack={onBackHome} backLabel="Back to home"
        corner={
          items.length > 0 ? (
            <button type="button" onClick={onClearCart} aria-label="Clear cart" className="grid size-11 place-items-center rounded-full bg-white text-ink shadow-sm hover:text-[#DC2626]">
              <Trash2 className="w-4 h-4" aria-hidden="true" />
            </button>
          ) : null
        }
      >
        {items.length > 0 ? (
          <button type="button" onClick={onClearCart} className="hidden min-h-[44px] items-center gap-2 rounded-full bg-white px-5 text-sm font-semibold text-ink transition-colors hover:text-[#DC2626] md:inline-flex">
            <Trash2 className="w-4 h-4" aria-hidden="true" /> Clear cart
          </button>
        ) : null}
      </PageHeader>
    <div className="max-w-5xl mx-auto px-4 sm:px-6 pt-5 pb-24 md:py-8 space-y-6">
      {!canSeePrices ? (
        <div className="bg-white rounded-[24px] p-10 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] text-center space-y-4">
          <div className="w-14 h-14 mx-auto rounded-2xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center">
            <Lock className="w-7 h-7" aria-hidden="true" />
          </div>
          <div>
            <h2 className="font-display text-lg font-bold text-[#102A1C]">
              Sign In to View Prices &amp; Shop Online
            </h2>
            <p className="text-sm text-[#73847A] mt-1 max-w-md mx-auto">
              Sign in with your customer account to reveal reseller or wholesale
              product prices and check out your ANA Foods cart.
            </p>
          </div>
          <div className="flex flex-wrap items-center justify-center gap-3">
            <button
              type="button"
              onClick={onGoToAccount}
              className="px-6 py-3 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/20"
            >
              Sign In / Register
            </button>
            <button
              type="button"
              onClick={onBackHome}
              className="px-6 py-3 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-sm font-semibold hover:bg-[#DCEBC7]"
            >
              Browse Products
            </button>
          </div>
        </div>
      ) : items.length === 0 ? (
        <div className="bg-white rounded-[24px] p-10 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] text-center space-y-4">
          <div className="w-14 h-14 mx-auto rounded-2xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center">
            <ShoppingBag className="w-7 h-7" aria-hidden="true" />
          </div>
          <div>
            <h2 className="font-display text-lg font-bold text-[#102A1C]">
              Your Shopping Cart is Empty
            </h2>
            <p className="text-sm text-[#73847A] mt-1">
              Add ANA Foods cartons or packs from the shop to proceed to
              checkout.
            </p>
          </div>
          <button
            type="button"
            onClick={onBackHome}
            className="px-6 py-3 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/20"
          >
            Start Shopping
          </button>
        </div>
      ) : (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
          {/* Cart Items List (Screen 5 soft-shadow cards) */}
          <div className="lg:col-span-7 space-y-3">
            {items.map((item) => {
              const product = products.find((p) => p.id === item.productId);
              if (!product) return null;
              const line = quotedLine(quote, item);
              const unitPrice = line?.unitPrice ?? getUnitPrice(product, item.unit, item.quantity);
              const short = line?.available != null && line.available < item.quantity;

              return (
                <div
                  key={`${item.productId}-${item.unit}`}
                  className="bg-white rounded-[20px] p-3.5 sm:p-4 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] flex items-center justify-between gap-3"
                >
                  <div className="flex items-center gap-3 min-w-0 flex-1">
                    <SnackArtwork
                      style={product.packagingStyle}
                      accentColor={product.accentColor}
                      secondaryColor={product.secondaryColor}
                      brand={product.brand}
                      weightLabel={product.netWeight}
                      imageSrc={product.image}
                      altText={product.name}
                      className="w-18 h-16 shrink-0"
                    />
                    <div className="min-w-0">
                      <p className="text-sm sm:text-[15px] font-semibold text-[#132A1E] truncate">
                        {product.name}
                      </p>
                      <p className="text-xs text-[#73847A] mt-0.5 tabular-nums">
                        {unitLabel(product, item.unit)} ·{' '}
                        {formatCurrency(unitPrice)}
                        {line?.priceNote ? ` · ${line.priceNote}` : ''}
                      </p>
                      <p className="text-sm font-bold text-[#102A1C] tabular-nums mt-1">
                        {formatCurrency(line?.lineTotal ?? unitPrice * item.quantity)}
                      </p>
                      <LineDeal deal={line?.deal} amount={line?.dealAmount} hint={dealHint(quote, item)} money={formatCurrency} className="mt-1" />
                      {short && (
                        <p className="text-xs font-semibold text-[#B45309] mt-0.5">
                          Only {line?.available} in stock now — we’ll confirm the rest.
                        </p>
                      )}
                    </div>
                  </div>

                  <div className="flex flex-col items-end gap-2 shrink-0">
                    <button
                      type="button"
                      onClick={() => onRemoveItem(item.productId, item.unit)}
                      aria-label={`Remove ${product.name}`}
                      className="p-1.5 rounded-lg text-[#8A9990] hover:text-[#DC2626]"
                    >
                      <Trash2 className="w-4 h-4" aria-hidden="true" />
                    </button>

                    <div className="inline-flex items-center bg-[#F4F3EE] rounded-full p-0.5">
                      <button
                        type="button"
                        onClick={() =>
                          onUpdateQty(item.productId, item.unit, -1)
                        }
                        aria-label={`Decrease ${product.name}`}
                        className="w-8 h-8 inline-flex items-center justify-center rounded-full bg-white text-[#102A1C] shadow-2xs"
                      >
                        <Minus className="w-3.5 h-3.5" aria-hidden="true" />
                      </button>
                      <span className="w-8 text-center text-xs font-bold tabular-nums">
                        {item.quantity}
                      </span>
                      <button
                        type="button"
                        onClick={() => onUpdateQty(item.productId, item.unit, 1)}
                        aria-label={`Increase ${product.name}`}
                        className="w-8 h-8 inline-flex items-center justify-center rounded-full bg-white text-[#102A1C] shadow-2xs"
                      >
                        <Plus className="w-3.5 h-3.5" aria-hidden="true" />
                      </button>
                    </div>
                  </div>
                </div>
              );
            })}
          </div>

          {/* Promo & Summary Card */}
          <div className="lg:col-span-5 bg-white rounded-[24px] p-5 sm:p-6 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] space-y-5 lg:sticky lg:top-20">
            <form onSubmit={handlePromoSubmit} className="space-y-2">
              <label
                htmlFor="cart-promo-input"
                className="text-xs font-semibold text-[#102A1C] flex items-center gap-1.5"
              >
                <Tag className="w-3.5 h-3.5 text-[#3D7B1B]" aria-hidden="true" />
                <span>Have a promo code?</span>
              </label>
              <div className="flex gap-2">
                <input
                  id="cart-promo-input"
                  type="text"
                  value={promoInput}
                  onChange={(e) => setPromoInput(e.target.value)}
                  placeholder="Enter promo code"
                  className="min-w-0 flex-1 px-4 py-2.5 text-sm uppercase rounded-full bg-[#FAF8F3] border border-[#E6E3DA] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                />
                <button
                  type="submit"
                  className="px-5 py-2.5 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-xs font-bold hover:bg-[#DCEBC7]"
                >
                  Apply
                </button>
              </div>
              {promoFeedback && (
                <p
                  className={`text-xs font-medium ${
                    promoFeedback.ok ? 'text-[#3D7B1B]' : 'text-[#DC2626]'
                  }`}
                >
                  {promoFeedback.message}
                </p>
              )}
            </form>

            <div className={`space-y-2 text-sm pt-3 border-t border-[#EFECE4] transition-opacity ${loading ? 'opacity-60' : ''}`} aria-busy={loading}>
              {quoteError && (
                <p className="text-xs font-semibold text-[#DC2626]">{quoteError}</p>
              )}
              <div className="flex justify-between text-[#73847A]">
                <span>Subtotal</span>
                <span className="font-semibold text-[#102A1C] tabular-nums">
                  {formatCurrency(totals.tierSavings > 0 ? totals.baseSubtotal : totals.subtotal)}
                </span>
              </div>
              {totals.tierSavings > 0 && (
                <div className="flex justify-between text-[#3D7B1B]">
                  <span>Your price savings</span>
                  <span className="font-semibold tabular-nums">
                    -{formatCurrency(totals.tierSavings)}
                  </span>
                </div>
              )}
              {totals.dealsAmount > 0 && (
                <div className="flex justify-between gap-4 text-[#3D7B1B]">
                  <span>Promotions<span className="block text-xs">{dealNames(quote)}</span></span>
                  <span className="font-semibold tabular-nums shrink-0">-{formatCurrency(totals.dealsAmount)}</span>
                </div>
              )}
              {totals.promoDiscountAmount > 0 && (
                <div className="flex justify-between text-[#3D7B1B]">
                  <span>Promo Discount ({promoCode})</span>
                  <span className="font-semibold tabular-nums">
                    -{formatCurrency(totals.promoDiscountAmount)}
                  </span>
                </div>
              )}
              {totals.ppnAmount - totals.shippingGst > 0.004 && (
                <div className="flex justify-between text-[#73847A]">
                  <span>GST on items</span>
                  <span className="font-semibold text-[#102A1C] tabular-nums">
                    {formatCurrency(totals.ppnAmount - totals.shippingGst)}
                  </span>
                </div>
              )}
              <div className="flex justify-between text-[#73847A]">
                <span>Delivery (estimate{totals.shippingGst > 0 ? ', incl. GST' : ''})</span>
                <span className="font-semibold text-[#102A1C] tabular-nums">
                  {totals.shippingFee === 0
                    ? 'Free'
                    : formatCurrency(totals.shippingFee)}
                </span>
              </div>

              <div className="flex justify-between items-baseline pt-3 border-t border-[#EFECE4] text-base font-bold text-[#102A1C]">
                <span>Total</span>
                <span className="text-xl font-bold text-[#0B3E1D] tabular-nums">
                  {formatCurrency(totals.grandTotal)}
                </span>
              </div>
            </div>

            <EarnPoints points={quote?.points?.earns} />
            {quote?.refuse && (
              <p className="text-xs font-semibold text-[#DC2626] bg-[#FEF2F2] px-3.5 py-2.5 rounded-xl">{quote.refuse}</p>
            )}
            <button
              type="button"
              onClick={onProceedToCheckout}
              disabled={!quote || Boolean(quote.refuse)}
              className="w-full inline-flex items-center justify-center gap-2 py-3.5 px-5 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/25 transition-colors min-h-[48px] disabled:opacity-50 disabled:cursor-not-allowed"
            >
              <span>Proceed to Checkout</span>
              <ArrowRight className="w-4 h-4" aria-hidden="true" />
            </button>
          </div>
        </div>
      )}
    </div>
    </>
  );
};
