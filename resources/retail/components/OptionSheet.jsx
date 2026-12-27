import { useState } from 'react';
import { ShoppingCart, SlidersHorizontal } from 'lucide-react';
import { firstVariant } from '../lib/catalog';
import { href } from '../lib/route';
import { useShop } from '../lib/shop';
import { OptionPicker } from './OptionPicker';
import { ProductImage } from './ProductImage';
import { Sheet } from '../../shared/Sheet';
import { Button, Price, Stepper } from './ui';

/** Asks for the colour or size when a product with options is added from its card. */
export function OptionSheet() {
  const { picking, closePicker } = useShop();
  return picking ? <Options key={picking.id} product={picking} onClose={closePicker} /> : null;
}

function Options({ product, onClose }) {
  const { cart, addToCart } = useShop();
  const [variant, setVariant] = useState(() => firstVariant(product));
  const [wanted, setWanted] = useState(1);
  const inCart = cart.find((line) => line.variantId === variant.id)?.quantity ?? 0;
  const room = Math.max(0, variant.stock - inCart);
  const quantity = Math.max(1, Math.min(wanted, room));

  return (
    <Sheet
      id="options-title"
      icon={SlidersHorizontal}
      title="Choose your options"
      onClose={onClose}
      focus="fieldset button[aria-pressed=true]"
      footer={
        <div className="flex items-center gap-3">
          <Stepper value={quantity} onChange={setWanted} max={Math.max(1, room)} />
          <Button className="flex-1" disabled={room <= 0} onClick={() => addToCart(variant.id, quantity) && onClose()}>
            <ShoppingCart className="size-[18px]" aria-hidden="true" />
            {variant.stock <= 0 ? 'Out of stock' : room <= 0 ? 'All in cart' : 'Add to Cart'}
          </Button>
        </div>
      }
    >
      <div className="flex items-center gap-3">
        <span className="size-16 shrink-0 overflow-hidden rounded-2xl bg-sand">
          <ProductImage src={variant.images[0]} name={product.name} category={product.category} alt="" />
        </span>
        <div className="min-w-0">
          <p className="text-[15px] font-semibold leading-snug">{product.name}</p>
          <Price value={variant.price} list={variant.listPrice} size="sm" className="mt-0.5" />
          {product.deals.length ? <p className="mt-0.5 text-[13px] font-semibold text-brand-700">{product.deals[0].label}</p> : null}
        </div>
      </div>
      <OptionPicker product={product} variant={variant} onChange={setVariant} />
      <a href={href('product', product.id, { v: variant.id })} onClick={onClose} className="mt-5 block py-1 text-center text-sm font-semibold text-brand-700 hover:text-brand-900">
        View product details
      </a>
    </Sheet>
  );
}
