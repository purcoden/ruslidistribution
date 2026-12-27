import { useState } from 'react';
import { Star } from 'lucide-react';
import { api } from '../lib/api';
import { useShop } from '../lib/shop';
import { ProductImage } from './ProductImage';
import { Sheet } from '../../shared/Sheet';
import { Button, Field } from './ui';

const WORDS = ['', 'Poor', 'Fair', 'Good', 'Very good', 'Excellent'];

/**
 * Sheet where a signed-in shopper reviews a product; staff check it before it shows. On a product page the product is
 * fixed; from the home page the shopper picks it.
 */
export function ReviewSheet({ open, onClose, product = null }) {
  const { products, notify } = useShop();
  const [rating, setRating] = useState(5);
  const [quote, setQuote] = useState('');
  const [location, setLocation] = useState('');
  const [productId, setProductId] = useState('');
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);

  if (!open) return null;

  const submit = async (event) => {
    event.preventDefault();
    setBusy(true);
    setErrors({});
    try {
      const data = await api('/testimonials', { body: { rating, quote, location, product_id: product?.id ?? (productId || null) } });
      notify({ kind: 'success', title: 'Review sent', message: data.message });
      setQuote('');
      setLocation('');
      setProductId('');
      onClose();
    } catch (error) {
      setErrors(Object.keys(error.errors ?? {}).length ? error.errors : { quote: error.message });
    } finally {
      setBusy(false);
    }
  };

  return (
    <Sheet id="review-title" title={product ? 'Review this product' : 'Review a product'} subtitle="Our team reads every review before it appears on the shop." icon={Star} onClose={onClose} focus="textarea" footer={<Button type="submit" form="review-form" loading={busy} className="w-full">Send review</Button>}>
      <form id="review-form" onSubmit={submit} className="space-y-4" noValidate>
        <fieldset>
          <legend className="mb-1.5 text-sm font-semibold">Your rating</legend>
          <div className="flex items-center gap-3">
            <div className="flex gap-1" role="radiogroup" aria-label="Rating">
              {[1, 2, 3, 4, 5].map((n) => (
                <button key={n} type="button" role="radio" aria-checked={rating === n} aria-label={`${n} ${n === 1 ? 'star' : 'stars'}`} onClick={() => setRating(n)} className="grid size-10 place-items-center rounded-lg hover:bg-cream">
                  <Star className={`size-7 ${n <= rating ? 'fill-[#F5A524] text-[#F5A524]' : 'fill-line text-line'}`} aria-hidden="true" />
                </button>
              ))}
            </div>
            <span className="text-sm font-semibold text-muted">{WORDS[rating]}</span>
          </div>
        </fieldset>
        {product ? (
          <div className="flex items-center gap-3 rounded-2xl bg-cream p-2.5">
            <span className="size-12 shrink-0 overflow-hidden rounded-xl bg-sand">
              <ProductImage src={product.images[0]} name={product.name} category={product.category} alt="" />
            </span>
            <p className="min-w-0 text-[15px] font-semibold">{product.name}</p>
          </div>
        ) : (
          <div>
            <label htmlFor="review-product" className="mb-1.5 block text-sm font-semibold">Product</label>
            <select id="review-product" value={productId} onChange={(e) => setProductId(e.target.value)} required aria-invalid={Boolean(errors.product_id)} className="h-12 w-full rounded-xl border border-line bg-white px-3 text-[15px] focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100">
              <option value="">Choose what you bought</option>
              {[...products].sort((a, b) => a.name.localeCompare(b.name)).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
          </div>
        )}
        {errors.product_id ? <p className="-mt-2 text-sm text-red-600">{errors.product_id}</p> : null}
        <Field label="Your review" textarea rows={4} maxLength={600} value={quote} onChange={(e) => setQuote(e.target.value)} error={errors.quote} hint={`${quote.length}/600 · How is it, and how did delivery go?`} placeholder="It arrived on time and…" required />
        <Field label="Suburb or city (optional)" maxLength={80} value={location} onChange={(e) => setLocation(e.target.value)} error={errors.location} placeholder="e.g. Hornsby NSW" />
        <p className="text-xs text-muted">We show your first name and last initial.</p>
      </form>
    </Sheet>
  );
}
