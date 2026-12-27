import React, { useMemo, useState } from 'react';
import { Minus, Plus, ShoppingCart, SlidersHorizontal } from 'lucide-react';
import { OptionPicker } from '../../shared/OptionPicker';
import { Sheet } from '../../shared/Sheet';
import { Product, WholesaleUnit } from '../types/distributor';
import { formatCurrency, getUnitPrice, stockLabel } from '../utils/wholesale';
import { asOptions } from '../utils/variants';
import { SnackArtwork } from './SnackArtwork';

interface VariantSheetProps {
  product: Product;
  variants: Product[];
  /** False when it could not be added; the app explains why. */
  onAddToCart: (productId: string, unit: WholesaleUnit, quantity: number) => boolean;
  onOpenProduct: (product: Product) => void;
  onClose: () => void;
}

/** Asks for the flavour or size when a product with options is added from its card. */
export const VariantSheet: React.FC<VariantSheetProps> = ({ product, variants, onAddToCart, onOpenProduct, onClose }) => {
  const [chosenId, setChosenId] = useState(product.id);
  const [quantity, setQuantity] = useState(1);
  const options = useMemo(() => asOptions(variants), [variants]);
  const chosen = variants.find((v) => v.id === chosenId) ?? variants[0];
  // Sold per pack when there is less than a full carton left.
  const unit: WholesaleUnit = chosen.stockCartons > 0 ? 'carton' : 'pack';
  const unitName = (unit === 'carton' ? chosen.cartonUnitName : chosen.packUnitName).toLowerCase();
  const room = Math.max(1, unit === 'carton' ? chosen.stockCartons : chosen.stockPacks);
  const amount = Math.min(quantity, room);
  const step = 'grid size-9 place-items-center rounded-full bg-sand text-ink disabled:opacity-40';

  return (
    <Sheet
      id="variant-title"
      icon={SlidersHorizontal}
      title="Choose your options"
      onClose={onClose}
      focus="fieldset button[aria-pressed=true]"
      footer={
        <div className="flex items-center gap-3">
          <div className="flex h-12 shrink-0 items-center gap-2 rounded-2xl px-2 ring-1 ring-line">
            <button type="button" aria-label="Decrease quantity" disabled={amount <= 1} onClick={() => setQuantity(amount - 1)} className={step}>
              <Minus className="size-4" aria-hidden="true" />
            </button>
            <span aria-live="polite" className="w-7 text-center font-bold tabular-nums">{amount}</span>
            <button type="button" aria-label="Increase quantity" disabled={amount >= room} onClick={() => setQuantity(amount + 1)} className={step}>
              <Plus className="size-4" aria-hidden="true" />
            </button>
          </div>
          <button
            type="button"
            disabled={chosen.stockPacks <= 0}
            onClick={() => {
              onAddToCart(chosen.id, unit, amount);
              onClose();
            }}
            className="inline-flex h-12 min-w-0 flex-1 items-center justify-center gap-2 rounded-2xl bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800 disabled:bg-sand disabled:text-muted"
          >
            <ShoppingCart className="size-[18px]" aria-hidden="true" />
            {chosen.stockPacks > 0 ? 'Add to cart' : 'Out of stock'}
          </button>
        </div>
      }
    >
      <div className="flex items-center gap-3">
        <SnackArtwork style={product.packagingStyle} accentColor={product.accentColor} secondaryColor={product.secondaryColor} brand={product.brand} weightLabel="" imageSrc={product.image} altText="" className="size-16 shrink-0 rounded-2xl" />
        <div className="min-w-0">
          <p className="font-semibold leading-snug">{product.productName}</p>
          <p className="mt-0.5 text-sm">
            <strong className="tabular-nums">{formatCurrency(getUnitPrice(chosen, unit, amount))}</strong> <span className="text-muted">/ {unitName}</span>
          </p>
          <p className="text-[13px] text-muted tabular-nums">{chosen.netWeight} · {stockLabel(chosen)}</p>
        </div>
      </div>
      <OptionPicker variants={options} variant={options.find((o) => o.id === chosen.id) ?? options[0]} onChange={(next) => setChosenId(next.id)} />
      <button
        type="button"
        onClick={() => {
          onClose();
          onOpenProduct(chosen);
        }}
        className="mx-auto mt-5 block min-h-11 px-3 text-sm font-semibold text-brand-700 hover:text-brand-900"
      >
        View product details
      </button>
    </Sheet>
  );
};
