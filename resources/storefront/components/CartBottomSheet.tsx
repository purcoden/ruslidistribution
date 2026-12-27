import React, { useEffect, useRef, useState } from 'react';
import {
  ArrowRight,
  Lock,
  Minus,
  Plus,
  ShoppingBag,
  Tag,
  Trash2,
  X,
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
import { LineDeal } from '../../shared/Deals';
import { SnackArtwork } from './SnackArtwork';

interface CartBottomSheetProps {
  isOpen: boolean;
  onClose: () => void;
  items: CartItem[];
  products: Product[];
  currentUser: AuthUser | null;
  promoCode: string;
  onApplyPromoCode: (code: string) => void;
  onUpdateQty: (productId: string, unit: WholesaleUnit, delta: number) => void;
  onRemoveItem: (productId: string, unit: WholesaleUnit) => void;
  onClearCart: () => void;
  onProceedToCheckout: () => void;
  onGoToAccount: () => void;
  onBrowseCategories: () => void;
}

export const CartBottomSheet: React.FC<CartBottomSheetProps> = ({
  isOpen,
  onClose,
  items,
  products,
  currentUser,
  promoCode,
  onApplyPromoCode,
  onUpdateQty,
  onRemoveItem,
  onClearCart,
  onProceedToCheckout,
  onGoToAccount,
  onBrowseCategories,
}) => {
  const canSeePrices = canViewWholesalePricing(currentUser);
  const [promoInput, setPromoInput] = useState(promoCode);
  const [promoFeedback, setPromoFeedback] = useState<{
    ok: boolean;
    message: string;
  } | null>(null);
  const [dragOffsetY, setDragOffsetY] = useState(0);
  const touchStartYRef = useRef<number | null>(null);

  useEffect(() => {
    setPromoInput(promoCode);
  }, [promoCode]);

  useEffect(() => {
    if (!isOpen) {
      setDragOffsetY(0);
      return;
    }
    const handleKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', handleKey);
    return () => window.removeEventListener('keydown', handleKey);
  }, [isOpen, onClose]);

  const { quote, error: quoteError, loading } = useQuote(
    '/quote',
    items,
    { promoCode: promoCode || null, deliveryMethod: 'delivery' },
    canSeePrices && isOpen
  );
  const totals = quote?.totals ?? EMPTY_TOTALS;
  const itemCount = items.reduce((sum, i) => sum + i.quantity, 0);

  useEffect(() => {
    if (!isOpen || !promoCode || !quote?.promo) return;
    if (quote.promo.valid) {
      setPromoFeedback({ ok: true, message: `${quote.promo.label} applied (-${formatCurrency(quote.promo.discountAmount)})` });
    } else {
      setPromoFeedback({ ok: false, message: quote.promo.error ?? 'This code can’t be used.' });
      onApplyPromoCode('');
    }
  }, [isOpen, quote, promoCode, onApplyPromoCode]);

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

  const handleTouchStart = (e: React.TouchEvent) => {
    touchStartYRef.current = e.touches[0]?.clientY ?? null;
  };

  const handleTouchMove = (e: React.TouchEvent) => {
    if (touchStartYRef.current === null) return;
    const delta = (e.touches[0]?.clientY ?? touchStartYRef.current) - touchStartYRef.current;
    if (delta > 0) {
      setDragOffsetY(delta);
    }
  };

  const handleTouchEnd = () => {
    if (dragOffsetY > 72) {
      onClose();
    }
    setDragOffsetY(0);
    touchStartYRef.current = null;
  };

  return (
    <div
      aria-hidden={!isOpen}
      className={`fixed inset-0 z-50 transition-opacity duration-200 ${
        isOpen ? 'pointer-events-auto opacity-100' : 'pointer-events-none opacity-0'
      }`}
    >
      {/* Backdrop */}
      <button
        type="button"
        aria-label="Close cart drawer"
        tabIndex={isOpen ? 0 : -1}
        onClick={onClose}
        className="absolute inset-0 w-full h-full bg-[#092412]/55 backdrop-blur-[2px]"
      />

      {/* Swipe-Up Bottom Sheet */}
      <div
        role="dialog"
        aria-modal="true"
        aria-label="Shopping cart drawer"
        style={
          dragOffsetY > 0
            ? { transform: `translateY(${dragOffsetY}px)` }
            : undefined
        }
        className={`fixed bottom-0 left-0 right-0 md:left-auto md:right-6 md:bottom-4 md:max-w-md bg-[#FAF8F3] rounded-t-[28px] md:rounded-[28px] shadow-[0_-16px_44px_-8px_rgba(9,36,18,0.45)] max-h-[85vh] flex flex-col overflow-hidden transition-transform duration-200 ease-out ${
          isOpen ? 'translate-y-0' : 'translate-y-full'
        }`}
      >
        {/* Drag Handle + Sheet Header */}
        <div
          onTouchStart={handleTouchStart}
          onTouchMove={handleTouchMove}
          onTouchEnd={handleTouchEnd}
          className="bg-white border-b border-[#EAE6DC] px-5 pt-2.5 pb-3.5 shrink-0"
        >
          <div
            aria-hidden="true"
            className="w-11 h-1.5 rounded-full bg-[#D4DCD1] mx-auto mb-3"
          />
          <div className="flex items-center justify-between gap-3">
            <div className="flex items-center gap-2.5">
              <span className="w-9 h-9 rounded-full bg-[#EAF3DD] text-[#0B3E1D] flex items-center justify-center shrink-0">
                <ShoppingBag className="w-4 h-4" aria-hidden="true" />
              </span>
              <div>
                <h2 className="font-display text-base font-bold text-[#0B3E1D]">
                  My Shopping Cart
                </h2>
                <p className="text-[11px] text-[#5D7064] tabular-nums">
                  {itemCount} {itemCount === 1 ? 'item' : 'items'}
                  {currentUser?.tierLabel ? ` · ${currentUser.tierLabel}` : ''}
                </p>
              </div>
            </div>

            <div className="flex items-center gap-1.5">
              {items.length > 0 && canSeePrices && (
                <button
                  type="button"
                  onClick={onClearCart}
                  aria-label="Clear cart"
                  className="w-9 h-9 rounded-full bg-[#F4F3EE] text-[#6A7B71] hover:text-[#DC2626] inline-flex items-center justify-center transition-colors"
                >
                  <Trash2 className="w-4 h-4" aria-hidden="true" />
                </button>
              )}
              <button
                type="button"
                onClick={onClose}
                aria-label="Close cart drawer"
                className="w-9 h-9 rounded-full bg-[#F4F3EE] text-[#0B3E1D] hover:bg-[#EAF3DD] inline-flex items-center justify-center transition-colors"
              >
                <X className="w-4 h-4" aria-hidden="true" />
              </button>
            </div>
          </div>
        </div>

        {/* Scrollable Cart Content */}
        <div className="flex-1 overflow-y-auto px-4 py-4 space-y-3">
          {!canSeePrices ? (
            <div className="bg-white rounded-[22px] p-6 shadow-[0_6px_20px_-6px_rgba(16,42,28,0.08)] text-center space-y-3.5">
              <div className="w-12 h-12 mx-auto rounded-2xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center">
                <Lock className="w-6 h-6" aria-hidden="true" />
              </div>
              <div className="space-y-1">
                <h3 className="font-display text-base font-bold text-[#0B3E1D]">
                  Sign In to View Prices &amp; Shop
                </h3>
                <p className="text-xs text-[#5D7064] leading-relaxed">
                  See your reseller or wholesale prices and check out your
                  ANA Foods cart.
                </p>
              </div>
              <div className="flex flex-col gap-2 pt-1">
                <button
                  type="button"
                  onClick={() => {
                    onClose();
                    onGoToAccount();
                  }}
                  className="w-full py-3 px-4 rounded-full bg-[#3D7B1B] text-white text-xs font-semibold hover:bg-[#2E6113] transition-colors min-h-[44px]"
                >
                  Sign In / Register
                </button>
                <button
                  type="button"
                  onClick={() => {
                    onClose();
                    onBrowseCategories();
                  }}
                  className="w-full py-2.5 px-4 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-xs font-semibold hover:bg-[#DCEBC7] transition-colors min-h-[42px]"
                >
                  Browse Categories
                </button>
              </div>
            </div>
          ) : items.length === 0 ? (
            <div className="bg-white rounded-[22px] p-6 shadow-[0_6px_20px_-6px_rgba(16,42,28,0.08)] text-center space-y-3.5">
              <div className="w-12 h-12 mx-auto rounded-2xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center">
                <ShoppingBag className="w-6 h-6" aria-hidden="true" />
              </div>
              <div className="space-y-1">
                <h3 className="font-display text-base font-bold text-[#0B3E1D]">
                  Your Cart is Empty
                </h3>
                <p className="text-xs text-[#5D7064]">
                  Add ANA Foods cartons or packs to view your live subtotal here.
                </p>
              </div>
              <button
                type="button"
                onClick={() => {
                  onClose();
                  onBrowseCategories();
                }}
                className="w-full py-3 px-4 rounded-full bg-[#3D7B1B] text-white text-xs font-semibold hover:bg-[#2E6113] transition-colors min-h-[44px]"
              >
                Explore Product Categories
              </button>
            </div>
          ) : (
            <>
              <div className="space-y-2.5">
                {items.map((item) => {
                  const product = products.find((p) => p.id === item.productId);
                  if (!product) return null;
                  const line = quotedLine(quote, item);
                  const unitPrice = line?.unitPrice ?? getUnitPrice(product, item.unit, item.quantity);

                  return (
                    <div
                      key={`${item.productId}-${item.unit}`}
                      className="bg-white rounded-[18px] p-3 shadow-[0_6px_18px_-6px_rgba(16,42,28,0.07)] flex items-center justify-between gap-3"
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
                          className="w-14 h-14 shrink-0"
                        />
                        <div className="min-w-0">
                          <p className="text-xs sm:text-sm font-semibold text-[#132A1E] truncate">
                            {product.name}
                          </p>
                          <p className="text-[11px] text-[#73847A] tabular-nums">
                            {unitLabel(product, item.unit)} ·{' '}
                            {formatCurrency(unitPrice)}
                          </p>
                          <p className="text-xs font-bold text-[#0B3E1D] tabular-nums mt-0.5">
                            {formatCurrency(line?.lineTotal ?? unitPrice * item.quantity)}
                          </p>
                          <LineDeal deal={line?.deal} amount={line?.dealAmount} hint={dealHint(quote, item)} money={formatCurrency} className="mt-0.5" />
                        </div>
                      </div>

                      <div className="flex flex-col items-end gap-1.5 shrink-0">
                        <button
                          type="button"
                          onClick={() => onRemoveItem(item.productId, item.unit)}
                          aria-label={`Remove ${product.name}`}
                          className="p-1 text-[#8A9990] hover:text-[#DC2626]"
                        >
                          <Trash2 className="w-3.5 h-3.5" aria-hidden="true" />
                        </button>

                        <div className="inline-flex items-center bg-[#F4F3EE] rounded-full p-0.5">
                          <button
                            type="button"
                            onClick={() =>
                              onUpdateQty(item.productId, item.unit, -1)
                            }
                            aria-label={`Decrease ${product.name}`}
                            className="w-7 h-7 inline-flex items-center justify-center rounded-full bg-white text-[#102A1C] shadow-2xs"
                          >
                            <Minus className="w-3 h-3" aria-hidden="true" />
                          </button>
                          <span className="w-7 text-center text-xs font-bold tabular-nums">
                            {item.quantity}
                          </span>
                          <button
                            type="button"
                            onClick={() =>
                              onUpdateQty(item.productId, item.unit, 1)
                            }
                            aria-label={`Increase ${product.name}`}
                            className="w-7 h-7 inline-flex items-center justify-center rounded-full bg-white text-[#102A1C] shadow-2xs"
                          >
                            <Plus className="w-3 h-3" aria-hidden="true" />
                          </button>
                        </div>
                      </div>
                    </div>
                  );
                })}
              </div>

              {/* Promo Code */}
              <form
                onSubmit={handlePromoSubmit}
                className="bg-white rounded-[18px] p-3.5 shadow-[0_6px_18px_-6px_rgba(16,42,28,0.07)] space-y-2"
              >
                <label
                  htmlFor="sheet-promo-input"
                  className="text-[11px] font-semibold text-[#102A1C] flex items-center gap-1.5"
                >
                  <Tag className="w-3.5 h-3.5 text-[#3D7B1B]" aria-hidden="true" />
                  <span>Promo code</span>
                </label>
                <div className="flex gap-2">
                  <input
                    id="sheet-promo-input"
                    type="text"
                    value={promoInput}
                    onChange={(e) => setPromoInput(e.target.value)}
                    placeholder="Enter promo code"
                    className="flex-1 px-3.5 py-2 text-xs uppercase rounded-full bg-[#FAF8F3] border border-[#E6E3DA] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  <button
                    type="submit"
                    className="px-4 py-2 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-xs font-bold hover:bg-[#DCEBC7]"
                  >
                    Apply
                  </button>
                </div>
                {promoFeedback && (
                  <p
                    className={`text-[11px] font-medium ${
                      promoFeedback.ok ? 'text-[#3D7B1B]' : 'text-[#DC2626]'
                    }`}
                  >
                    {promoFeedback.message}
                  </p>
                )}
              </form>
            </>
          )}
        </div>

        {/* Sticky Sheet Footer Summary + Checkout CTA */}
        {canSeePrices && items.length > 0 && (
          <div className="bg-white border-t border-[#EAE6DC] px-5 py-4 space-y-3 shrink-0">
            <div className={`space-y-1 text-xs transition-opacity ${loading ? 'opacity-60' : ''}`} aria-busy={loading}>
              {(quoteError || quote?.refuse) && (
                <p className="font-semibold text-[#DC2626]">{quoteError ?? quote?.refuse}</p>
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
                  <span>Promo ({promoCode})</span>
                  <span className="font-semibold tabular-nums">
                    -{formatCurrency(totals.promoDiscountAmount)}
                  </span>
                </div>
              )}
              {totals.ppnAmount - totals.shippingGst > 0.004 && (
                <div className="flex justify-between text-[#73847A]">
                  <span>GST on items</span>
                  <span className="font-semibold text-[#102A1C] tabular-nums">{formatCurrency(totals.ppnAmount - totals.shippingGst)}</span>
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
              <div className="flex justify-between items-baseline pt-1.5 border-t border-[#EFECE4]">
                <span className="text-sm font-bold text-[#102A1C]">Total</span>
                <span className="text-lg font-bold text-[#0B3E1D] tabular-nums">
                  {formatCurrency(totals.grandTotal)}
                </span>
              </div>
            </div>

            <button
              type="button"
              onClick={() => {
                onClose();
                onProceedToCheckout();
              }}
              disabled={!quote || Boolean(quote.refuse)}
              className="w-full inline-flex items-center justify-center gap-2 py-3 px-5 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/25 transition-colors min-h-[46px] disabled:opacity-50"
            >
              <span>Proceed to Checkout</span>
              <ArrowRight className="w-4 h-4" aria-hidden="true" />
            </button>
          </div>
        )}
      </div>
    </div>
  );
};
