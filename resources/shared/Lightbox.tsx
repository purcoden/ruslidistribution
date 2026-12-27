import { useCallback, useEffect, useRef, useState, type ReactNode, type UIEvent } from 'react';
import { createPortal } from 'react-dom';
import { ChevronLeft, ChevronRight, X } from 'lucide-react';

/** A scroll-snap strip of slides: which one shows, and moving to another. */
export function useSlides(count: number) {
  const track = useRef<HTMLDivElement>(null);
  const [index, setIndex] = useState(0);
  const goTo = useCallback((i: number, smooth = true) => {
    const el = track.current;
    const next = (i + count) % count;
    if (el) el.scrollTo({ left: next * el.clientWidth, behavior: smooth ? 'smooth' : 'instant' });
    setIndex(next);
  }, [count]);
  const onScroll = (e: UIEvent<HTMLDivElement>) => setIndex(Math.round(e.currentTarget.scrollLeft / e.currentTarget.clientWidth));
  return { track, index, goTo, onScroll };
}

interface LightboxProps {
  title: string;
  images: (string | null)[];
  start: number;
  /** The photo at a position: the large one, or its thumbnail. */
  renderImage: (src: string | null, i: number, thumb: boolean) => ReactNode;
  onClose: (index: number) => void;
}

/** Product photos full screen: swipe, arrows, arrow keys and thumbnails. */
export function Lightbox({ title, images, start, renderImage, onClose }: LightboxProps) {
  const { track, index, goTo, onScroll } = useSlides(images.length);
  const closeButton = useRef<HTMLButtonElement>(null);
  const many = images.length > 1;

  useEffect(() => {
    const el = track.current;
    if (el) el.scrollLeft = start * el.clientWidth;
    const previous = document.activeElement as HTMLElement | null;
    closeButton.current?.focus();
    document.body.style.overflow = 'hidden';
    return () => {
      document.body.style.overflow = '';
      previous?.focus?.();
    };
  }, [start, track]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose(index);
      if (e.key === 'ArrowRight' && many) goTo(index + 1);
      if (e.key === 'ArrowLeft' && many) goTo(index - 1);
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [index, many, goTo, onClose]);

  // Rendered on <body>: a sticky gallery column would otherwise keep it under the page.
  return createPortal(
    <div role="dialog" aria-modal="true" aria-label={`${title} photos`} className="fixed inset-0 z-[90] flex flex-col bg-[var(--color-night-950,#0b1a12)] text-white">
      <div className="flex items-center justify-between px-4 pt-[max(env(safe-area-inset-top),14px)] md:px-6 md:pt-5">
        <p className="min-w-0 truncate text-sm font-semibold">
          {title} {many ? <span className="ml-2 font-normal text-white/60">{index + 1} / {images.length}</span> : null}
        </p>
        <button ref={closeButton} type="button" onClick={() => onClose(index)} aria-label="Close" className="grid size-11 shrink-0 place-items-center rounded-full bg-white/10 hover:bg-white/20">
          <X className="size-5" aria-hidden="true" />
        </button>
      </div>
      <div className="relative min-h-0 flex-1">
        <div ref={track} onScroll={onScroll} className="flex h-full snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
          {images.map((src, i) => (
            <div key={src ?? i} className="flex h-full w-full shrink-0 snap-center items-center justify-center p-3 md:p-10">{renderImage(src, i, false)}</div>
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
              {renderImage(src, i, true)}
            </button>
          ))}
        </div>
      ) : null}
    </div>,
    document.body,
  );
}
