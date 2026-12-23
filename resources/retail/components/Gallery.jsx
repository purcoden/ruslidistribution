import { useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { ChevronLeft, ChevronRight, Expand, X } from 'lucide-react';
import { ProductImage } from './ProductImage';

function useSlides(count) {
  const track = useRef(null);
  const [index, setIndex] = useState(0);
  const goTo = useCallback((i, smooth = true) => {
    const el = track.current;
    const next = (i + count) % count;
    if (el) el.scrollTo({ left: next * el.clientWidth, behavior: smooth ? 'smooth' : 'instant' });
    setIndex(next);
  }, [count]);
  const onScroll = (e) => setIndex(Math.round(e.currentTarget.scrollLeft / e.currentTarget.clientWidth));
  return { track, index, goTo, onScroll };
}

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
      {viewer !== null ? <Lightbox images={list} start={viewer} product={product} onClose={(i) => { setViewer(null); goTo(i, false); }} /> : null}
    </div>
  );
}

function Lightbox({ images, start, product, onClose }) {
  const { track, index, goTo, onScroll } = useSlides(images.length);
  const closeButton = useRef(null);
  const many = images.length > 1;

  useEffect(() => {
    const el = track.current;
    if (el) el.scrollLeft = start * el.clientWidth;
    const previous = document.activeElement;
    closeButton.current?.focus();
    document.body.style.overflow = 'hidden';
    return () => {
      document.body.style.overflow = '';
      previous?.focus?.();
    };
  }, [start, track]);

  useEffect(() => {
    const onKey = (e) => {
      if (e.key === 'Escape') onClose(index);
      if (e.key === 'ArrowRight' && many) goTo(index + 1);
      if (e.key === 'ArrowLeft' && many) goTo(index - 1);
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [index, many, goTo, onClose]);

  // Rendered on <body>: the sticky gallery column would otherwise keep it under the page.
  return createPortal(
    <div role="dialog" aria-modal="true" aria-label={`${product.name} photos`} className="fixed inset-0 z-[90] flex flex-col bg-night-950 text-white anim-fade-up">
      <div className="flex items-center justify-between px-4 pt-[max(env(safe-area-inset-top),14px)] md:px-6 md:pt-5">
        <p className="min-w-0 truncate text-sm font-semibold">
          {product.name} {many ? <span className="ml-2 font-normal text-white/60">{index + 1} / {images.length}</span> : null}
        </p>
        <button ref={closeButton} type="button" onClick={() => onClose(index)} aria-label="Close" className="grid size-11 shrink-0 place-items-center rounded-full bg-white/10 hover:bg-white/20">
          <X className="size-5" aria-hidden="true" />
        </button>
      </div>
      <div className="relative min-h-0 flex-1">
        <div ref={track} onScroll={onScroll} className="no-scrollbar flex h-full snap-x snap-mandatory overflow-x-auto">
          {images.map((src, i) => (
            <div key={src ?? i} className="flex h-full w-full shrink-0 snap-center items-center justify-center p-3 md:p-10">
              <ProductImage src={src} alt={i === 0 ? product.name : `${product.name}, close-up ${i}`} name={product.name} category={product.category} fit="contain" className="max-h-full rounded-xl" />
            </div>
          ))}
        </div>
        {many ? (
          <>
            <button type="button" onClick={() => goTo(index - 1)} aria-label="Previous photo" className="absolute left-3 top-1/2 hidden size-12 -translate-y-1/2 place-items-center rounded-full bg-white/10 hover:bg-white/20 md:left-6 md:grid">
              <ChevronLeft className="size-6" aria-hidden="true" />
            </button>
            <button type="button" onClick={() => goTo(index + 1)} aria-label="Next photo" className="absolute right-3 top-1/2 hidden size-12 -translate-y-1/2 place-items-center rounded-full bg-white/10 hover:bg-white/20 md:right-6 md:grid">
              <ChevronRight className="size-6" aria-hidden="true" />
            </button>
          </>
        ) : null}
      </div>
      {many ? (
        <div className="flex justify-center gap-2.5 px-4 pb-[max(env(safe-area-inset-bottom),18px)] pt-3">
          {images.map((src, i) => (
            <button key={src ?? i} type="button" onClick={() => goTo(i)} aria-label={`Photo ${i + 1}`} aria-current={index === i} className={`size-14 overflow-hidden rounded-xl ring-2 transition md:size-16 ${index === i ? 'ring-white' : 'opacity-50 ring-transparent hover:opacity-80'}`}>
              <ProductImage src={src} name={product.name} category={product.category} />
            </button>
          ))}
        </div>
      ) : null}
    </div>,
    document.body,
  );
}
