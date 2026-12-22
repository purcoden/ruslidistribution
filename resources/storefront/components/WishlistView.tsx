import React from 'react';
import { ArrowLeft, Heart, Lock, Plus, ShoppingBag, Trash2 } from 'lucide-react';
import {
  AuthUser,
  CustomerTier,
  Product,
  WholesaleUnit,
} from '../types/distributor';
import {
  canViewWholesalePricing,
  formatCurrency,
  getUnitPrice,
} from '../utils/wholesale';
import { SnackArtwork } from './SnackArtwork';

interface WishlistViewProps {
  products: Product[];
  favoriteIds: string[];
  customerTier: CustomerTier;
  currentUser: AuthUser | null;
  onToggleFavorite: (productId: string) => void;
  onSelectProduct: (product: Product) => void;
  /** False when it could not be added; the app explains why. */
  onAddToCart: (productId: string, unit: WholesaleUnit, quantity: number) => boolean;
  onBackHome: () => void;
  onGoToAccount: () => void;
  /** Inside My Account: no page header, fewer columns. */
  embedded?: boolean;
}

export const WishlistView: React.FC<WishlistViewProps> = ({
  products,
  favoriteIds,
  customerTier,
  currentUser,
  onToggleFavorite,
  onSelectProduct,
  onAddToCart,
  onBackHome,
  onGoToAccount,
  embedded = false,
}) => {
  const canSeePrices = canViewWholesalePricing(currentUser);
  const wishlistProducts = products.filter((p) => favoriteIds.includes(p.id));

  return (
    <div className={embedded ? 'space-y-5' : 'max-w-[1380px] mx-auto px-4 sm:px-6 pt-4 md:py-8 pb-24 md:pb-12 space-y-6'}>
      {embedded ? (
        <div>
          <h2 className="font-display text-xl font-bold text-[#102A1C]">Wishlist</h2>
          <p className="text-sm text-[#5D7064] tabular-nums">
            {wishlistProducts.length} {wishlistProducts.length === 1 ? 'saved product' : 'saved products'}
          </p>
        </div>
      ) : (
      <div className="flex items-center justify-between gap-3">
        <button
          type="button"
          onClick={onBackHome}
          aria-label="Back to home"
          className="md:hidden w-10 h-10 rounded-full bg-white shadow-[0_4px_14px_-4px_rgba(16,42,28,0.1)] inline-flex items-center justify-center text-[#102A1C]"
        >
          <ArrowLeft className="w-4 h-4" aria-hidden="true" />
        </button>

        <div className="text-center md:text-left flex-1 md:flex-none">
          <h1 className="font-display text-lg sm:text-2xl font-bold text-[#102A1C]">
            My Wishlist
          </h1>
          <p className="text-xs text-[#73847A] tabular-nums">
            {wishlistProducts.length}{' '}
            {wishlistProducts.length === 1 ? 'saved product' : 'saved products'}
          </p>
        </div>

        <div className="w-10 h-10 md:hidden" aria-hidden="true" />
      </div>
      )}

      {wishlistProducts.length === 0 ? (
        <div className={`bg-white rounded-[24px] p-10 text-center space-y-4 max-w-xl mx-auto ${embedded ? 'border border-[#EFECE4]' : 'shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]'}`}>
          <div className="w-14 h-14 mx-auto rounded-2xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center">
            <Heart className="w-7 h-7" aria-hidden="true" />
          </div>
          <div>
            <h2 className="font-display text-lg font-bold text-[#102A1C]">
              Your Wishlist is Empty
            </h2>
            <p className="text-sm text-[#73847A] mt-1">
              Tap the heart icon on any ANA Foods product to save your
              favourites for quick shopping later.
            </p>
          </div>
          <button
            type="button"
            onClick={onBackHome}
            className="inline-flex items-center gap-2 px-6 py-3 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/20"
          >
            <ShoppingBag className="w-4 h-4" aria-hidden="true" />
            <span>Browse Products</span>
          </button>
        </div>
      ) : (
        <div className={`grid grid-cols-2 gap-3 sm:gap-5 ${embedded ? 'md:grid-cols-3' : 'md:grid-cols-3 lg:grid-cols-4'}`}>
          {wishlistProducts.map((product) => {
            const price = getUnitPrice(product, 'carton', 1, customerTier);
            return (
              <article
                key={product.id}
                className="bg-white rounded-[20px] p-3.5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] hover:shadow-[0_12px_28px_-6px_rgba(16,42,28,0.12)] transition-all flex flex-col justify-between gap-3 relative"
              >
                <button
                  type="button"
                  onClick={() => onToggleFavorite(product.id)}
                  aria-label={`Remove ${product.name} from wishlist`}
                  className="absolute top-3 right-3 z-10 w-8 h-8 rounded-full bg-white/90 shadow-xs text-[#DC2626] hover:bg-[#FEF2F2] inline-flex items-center justify-center"
                >
                  <Trash2 className="w-3.5 h-3.5" aria-hidden="true" />
                </button>

                <button
                  type="button"
                  onClick={() => onSelectProduct(product)}
                  aria-label={`View details for ${product.name}`}
                  className="text-left space-y-2.5 focus-visible:outline-none"
                >
                  <SnackArtwork
                    style={product.packagingStyle}
                    accentColor={product.accentColor}
                    secondaryColor={product.secondaryColor}
                    brand={product.brand}
                    weightLabel={product.netWeight}
                    imageSrc={product.image}
                    altText={product.name}
                    className="w-full h-28 sm:h-36"
                  />
                  <div>
                    <h2 className="text-[13px] sm:text-[15px] font-semibold text-[#132A1E] line-clamp-2 leading-snug">
                      {product.name}
                    </h2>
                    <p className="text-[11px] sm:text-xs text-[#73847A] mt-0.5 tabular-nums">
                      {product.netWeight}
                    </p>
                  </div>
                </button>

                <div className="flex items-center justify-between gap-2 pt-0.5">
                  {canSeePrices ? (
                    <>
                      <div>
                        <p className="text-[15px] sm:text-base font-bold text-[#102A1C] tabular-nums">
                          {formatCurrency(price)}
                        </p>
                        <p className="text-[11px] text-[#73847A]">/ carton</p>
                      </div>
                      <button
                        type="button"
                        onClick={() => onAddToCart(product.id, 'carton', 1)}
                        aria-label={`Add ${product.name} to cart`}
                        className="w-9 h-9 rounded-full bg-[#3D7B1B] hover:bg-[#2E6113] text-white inline-flex items-center justify-center shadow-sm shadow-[#3D7B1B]/25 shrink-0"
                      >
                        <Plus className="w-4 h-4" aria-hidden="true" />
                      </button>
                    </>
                  ) : (
                    <button
                      type="button"
                      onClick={onGoToAccount}
                      className="w-full py-2 px-3 rounded-xl bg-[#F4F8EE] hover:bg-[#EAF3DD] text-[#0B3E1D] text-xs font-semibold inline-flex items-center justify-between gap-2 transition-colors"
                    >
                      <span>Sign in for price</span>
                      <Lock
                        className="w-3.5 h-3.5 text-[#3D7B1B] shrink-0"
                        aria-hidden="true"
                      />
                    </button>
                  )}
                </div>
              </article>
            );
          })}
        </div>
      )}
    </div>
  );
};
