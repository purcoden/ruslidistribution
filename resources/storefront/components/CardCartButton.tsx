import React, { useEffect, useState } from 'react';
import { Check, ShoppingCart } from 'lucide-react';
import type { Product, WholesaleUnit } from '../types/distributor';

interface CardCartButtonProps {
  product: Product;
  onAddToCart: (productId: string, unit: WholesaleUnit, quantity: number) => boolean;
  size?: 'sm' | 'md';
}

/** Adds one carton straight from a product card; onAddToCart asks which one when there are options. Guests are asked to sign in by onAddToCart. */
export const CardCartButton: React.FC<CardCartButtonProps> = ({ product, onAddToCart, size = 'md' }) => {
  const [addedAt, setAddedAt] = useState(0);
  const pick = Boolean(product.variants);
  const soldOut = product.stockPacks <= 0;
  const Icon = addedAt ? Check : ShoppingCart;

  useEffect(() => {
    if (!addedAt) return undefined;
    const timer = setTimeout(() => setAddedAt(0), 1200);
    return () => clearTimeout(timer);
  }, [addedAt]);

  return (
    <button
      type="button"
      disabled={soldOut}
      onClick={() => {
        if (onAddToCart(product.id, 'carton', 1)) setAddedAt(Date.now());
      }}
      aria-label={soldOut ? `${product.name} is out of stock` : pick ? `Choose options for ${product.name}` : `Add ${product.name} to cart`}
      aria-haspopup={pick ? 'dialog' : undefined}
      className={`${size === 'sm' ? 'w-8 h-8' : 'w-10 h-10'} rounded-full inline-flex items-center justify-center shrink-0 text-white bg-[#3D7B1B] hover:bg-[#2E6113] active:scale-90 transition disabled:bg-[#EFECE4] disabled:text-[#73847A] disabled:active:scale-100`}
    >
      <Icon className={size === 'sm' ? 'w-3.5 h-3.5' : 'w-[18px] h-[18px]'} aria-hidden="true" />
    </button>
  );
};
