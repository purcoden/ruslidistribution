import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Star, X } from 'lucide-react';
import { api } from '../lib/api';
import { useShop } from '../lib/shop';
import { Button, Field } from './ui';

const WORDS = ['', 'Poor', 'Fair', 'Good', 'Very good', 'Excellent'];

/** Sheet where a signed-in shopper writes a review; staff check it before it shows. */
export function ReviewSheet({ open, onClose }) {
  const { products, notify } = useShop();
  const [rating, setRating] = useState(5);
  const [quote, setQuote] = useState('');
  const [location, setLocation] = useState('');
  const [productId, setProductId] = useState('');
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const panel = useRef(null);

  useEffect(() => {
    if (!open) return undefined;
    const previous = document.activeElement;
    panel.current?.querySelector('textarea')?.focus();
    const onKey = (e) => e.key === 'Escape' && onClose();
    document.addEventListener('keydown', onKey);
    document.body.style.overflow = 'hidden';
    return () => {
      document.removeEventListener('keydown', onKey);
      document.body.style.overflow = '';
      previous?.focus?.();
    };
  }, [open, onClose]);

  if (!open) return null;

  const submit = async (event) => {
    event.preventDefault();
    setBusy(true);
    setErrors({});
    try {
      const data = await api('/testimonials', { body: { rating, quote, location, product_id: productId || null } });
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

  return createPortal(
    <div className="fixed inset-0 z-[70] flex items-end justify-center bg-ink/50 md:items-center md:p-6" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div ref={panel} role="dialog" aria-modal="true" aria-labelledby="review-title" className="max-h-[92dvh] w-full max-w-lg overflow-y-auto rounded-t-[28px] bg-white p-5 pb-[max(env(safe-area-inset-bottom),20px)] shadow-float anim-sheet md:rounded-[28px] md:p-7">
        <div className="flex items-start justify-between gap-4">
          <div>
            <h2 id="review-title" className="text-xl font-bold tracking-tight">Share your experience</h2>
            <p className="mt-1 text-sm text-muted">Our team reads every review before it appears on the shop.</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Close" className="grid size-10 shrink-0 place-items-center rounded-full bg-cream hover:bg-sand">
            <X className="size-5" aria-hidden="true" />
          </button>
        </div>
        <form onSubmit={submit} className="mt-5 space-y-4" noValidate>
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
          <Field label="Your review" textarea rows={4} maxLength={600} value={quote} onChange={(e) => setQuote(e.target.value)} error={errors.quote} hint={`${quote.length}/600 · What did you buy, and how has it been?`} placeholder="The sofa arrived on time and…" required />
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Suburb or city (optional)" maxLength={80} value={location} onChange={(e) => setLocation(e.target.value)} error={errors.location} placeholder="e.g. Hornsby NSW" />
            <div>
              <label htmlFor="review-product" className="mb-1.5 block text-sm font-semibold">Product (optional)</label>
              <select id="review-product" value={productId} onChange={(e) => setProductId(e.target.value)} className="h-12 w-full rounded-xl border border-line bg-white px-3 text-[15px] focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100">
                <option value="">None</option>
                {[...products].sort((a, b) => a.name.localeCompare(b.name)).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
              </select>
              {errors.product_id ? <p className="mt-1.5 text-sm text-red-600">{errors.product_id}</p> : null}
            </div>
          </div>
          <p className="text-xs text-muted">We show your first name and last initial.</p>
          <Button type="submit" loading={busy} className="w-full">Send review</Button>
        </form>
      </div>
    </div>,
    document.body,
  );
}
