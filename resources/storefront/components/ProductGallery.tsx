import React, { useState } from 'react';
import { ChevronLeft, ChevronRight, Expand } from 'lucide-react';
import { Lightbox, useSlides } from '../../shared/Lightbox';
import { Product } from '../types/distributor';
import { SnackArtwork } from './SnackArtwork';

/** Product photos: swipe or arrows, thumbnails below, tap to see one full screen. Mount with key={product.id}. */
export const ProductGallery: React.FC<{ product: Product; className?: string }> = ({ product, className = 'aspect-[4/3]' }) => {
  const images = product.images?.length ? product.images : product.image ? [product.image] : [];
  const { track, index, goTo, onScroll } = useSlides(Math.max(1, images.length));
  const [viewer, setViewer] = useState<number | null>(null);
  const many = images.length > 1;
  const alt = (i: number) => (i === 0 ? product.name : `${product.name}, photo ${i + 1}`);

  if (!images.length) {
    return (
      <SnackArtwork
        style={product.packagingStyle}
        accentColor={product.accentColor}
        secondaryColor={product.secondaryColor}
        brand={product.brand}
        weightLabel={product.netWeight}
        altText={product.name}
        transparent
        className={`w-full rounded-2xl ${className}`}
      />
    );
  }

  const arrow = 'absolute top-1/2 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/95 text-ink opacity-0 shadow-sm transition group-hover:opacity-100 focus-visible:opacity-100 md:grid';

  return (
    <div className="flex w-full flex-col gap-3">
      <div className={`group relative overflow-hidden rounded-2xl shadow-sm ${className}`}>
        <div ref={track} onScroll={onScroll} role="group" aria-roledescription="carousel" aria-label={`${product.name} photos`} className="flex h-full snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
          {images.map((src, i) => (
            <button key={src} type="button" onClick={() => setViewer(i)} aria-label={`Open photo ${i + 1} of ${images.length} full screen`} className="h-full w-full shrink-0 cursor-zoom-in snap-center">
              <img src={src} alt={alt(i)} loading={i ? 'lazy' : 'eager'} decoding="async" className="h-full w-full object-cover" />
            </button>
          ))}
        </div>
        {many && (
          <>
            <button type="button" onClick={() => goTo(index - 1)} aria-label="Previous photo" className={`left-3 ${arrow}`}>
              <ChevronLeft className="size-5" aria-hidden="true" />
            </button>
            <button type="button" onClick={() => goTo(index + 1)} aria-label="Next photo" className={`right-3 ${arrow}`}>
              <ChevronRight className="size-5" aria-hidden="true" />
            </button>
          </>
        )}
        <span className="pointer-events-none absolute bottom-3 right-3 inline-flex items-center gap-1.5 rounded-full bg-ink/60 px-2.5 py-1 text-xs font-semibold text-white tabular-nums">
          <Expand className="size-3.5" aria-hidden="true" /> {many ? `${index + 1} / ${images.length}` : 'Zoom'}
        </span>
      </div>
      {many && (
        <div className="flex gap-2.5">
          {images.slice(0, 5).map((src, i) => (
            <button key={src} type="button" onClick={() => goTo(i)} aria-label={`Show photo ${i + 1}`} aria-current={index === i} className={`aspect-[4/3] w-16 overflow-hidden rounded-xl ring-2 transition md:w-20 ${index === i ? 'ring-brand-700' : 'opacity-75 ring-transparent hover:opacity-100'}`}>
              <img src={src} alt="" loading="lazy" decoding="async" className="h-full w-full object-cover" />
            </button>
          ))}
        </div>
      )}
      {viewer !== null && (
        <Lightbox
          title={product.name}
          images={images}
          start={viewer}
          renderImage={(src, i, thumb) => <img src={src!} alt={thumb ? '' : alt(i)} className={thumb ? 'h-full w-full object-cover' : 'max-h-full max-w-full rounded-xl object-contain'} />}
          onClose={(i) => {
            setViewer(null);
            goTo(i, false);
          }}
        />
      )}
    </div>
  );
};
