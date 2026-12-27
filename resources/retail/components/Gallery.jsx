import { useState } from 'react';
import { ChevronLeft, ChevronRight, Expand } from 'lucide-react';
import { Lightbox, useSlides } from '../../shared/Lightbox';
import { ProductImage } from './ProductImage';

/** Product photos: swipe or arrows, thumbnails, and a full-screen viewer. */
export function Gallery({ images, product, overlay }) {
  const list = images.length ? images : [null];
  const { track, index, goTo, onScroll } = useSlides(list.length);
  const [viewer, setViewer] = useState(null);
  const many = list.length > 1;

  return (
    <div className="relative md:sticky md:top-28 md:self-start">
      <div className="group relative">
        <div ref={track} onScroll={onScroll} className="no-scrollbar flex aspect-[1/1.02] snap-x snap-mandatory overflow-x-auto bg-sand md:aspect-square md:rounded-[32px]" aria-roledescription="carousel" aria-label={`${product.name} photos`}>
          {list.map((src, i) => (
            <button key={src ?? i} type="button" onClick={() => setViewer(i)} className="relative h-full w-full shrink-0 snap-center cursor-zoom-in" aria-label={`Open photo ${i + 1} of ${list.length} full screen`}>
              <ProductImage src={src} alt={i === 0 ? product.name : `${product.name}, close-up ${i}`} name={product.name} category={product.category} />
            </button>
          ))}
        </div>
        {many ? (
          <>
            <button type="button" onClick={() => goTo(index - 1)} aria-label="Previous photo" className="absolute left-4 top-1/2 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/95 text-ink opacity-0 shadow-sm transition group-hover:opacity-100 focus-visible:opacity-100 md:grid">
              <ChevronLeft className="size-5" aria-hidden="true" />
            </button>
            <button type="button" onClick={() => goTo(index + 1)} aria-label="Next photo" className="absolute right-4 top-1/2 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/95 text-ink opacity-0 shadow-sm transition group-hover:opacity-100 focus-visible:opacity-100 md:grid">
              <ChevronRight className="size-5" aria-hidden="true" />
            </button>
          </>
        ) : null}
        <span className="pointer-events-none absolute bottom-10 right-4 hidden items-center gap-1.5 rounded-full bg-ink/60 px-2.5 py-1 text-xs font-semibold text-white md:bottom-5 md:right-5 md:inline-flex">
          <Expand className="size-3.5" aria-hidden="true" /> {many ? `${index + 1} / ${list.length}` : 'Zoom'}
        </span>
        {many ? (
          <div className="absolute inset-x-0 bottom-10 flex justify-center gap-2 md:hidden">
            {list.map((src, i) => (
              <button key={src ?? i} type="button" onClick={() => goTo(i)} aria-label={`Photo ${i + 1}`} aria-current={index === i} className={`size-12 overflow-hidden rounded-xl bg-sand shadow-sm ring-2 transition ${index === i ? 'ring-white' : 'opacity-75 ring-white/40'}`}>
                <ProductImage src={src} name={product.name} category={product.category} />
              </button>
            ))}
          </div>
        ) : null}
        {overlay}
      </div>
      {many ? (
        <div className="mt-4 hidden gap-3 md:flex">
          {list.slice(0, 8).map((src, i) => (
            <button key={src ?? i} type="button" onClick={() => goTo(i)} aria-label={`Show photo ${i + 1}`} aria-current={index === i} className={`size-20 overflow-hidden rounded-2xl bg-sand ring-2 transition ${index === i ? 'ring-brand-600' : 'ring-transparent opacity-80 hover:opacity-100 hover:ring-line'}`}>
              <ProductImage src={src} name={product.name} category={product.category} />
            </button>
          ))}
        </div>
      ) : null}
      {viewer !== null ? (
        <Lightbox
          title={product.name}
          images={list}
          start={viewer}
          renderImage={(src, i, thumb) => thumb
            ? <ProductImage src={src} name={product.name} category={product.category} />
            : <ProductImage src={src} alt={i === 0 ? product.name : `${product.name}, close-up ${i}`} name={product.name} category={product.category} fit="contain" className="max-h-full rounded-xl" />}
          onClose={(i) => { setViewer(null); goTo(i, false); }}
        />
      ) : null}
    </div>
  );
}
