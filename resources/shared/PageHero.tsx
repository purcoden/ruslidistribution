import React, { useEffect, useRef, useState } from 'react';
import { ArrowLeft, Pause, Play } from 'lucide-react';

const EVERY = 5500;

interface PageHeroProps {
  /** Pictures behind the title. Two or more fade from one to the next. */
  images: string[];
  title: string;
  eyebrow?: string;
  subtitle?: React.ReactNode;
  /** Lower, for pages where people come to do something (cart, checkout, account). */
  compact?: boolean;
  /** Lines the title up with the page below. */
  width?: string;
  onBack: () => void;
  backLabel?: string;
  /** Next to Back at the top, on phones. */
  corner?: React.ReactNode;
  /** Buttons, under the title on phones and beside it on larger screens. */
  children?: React.ReactNode;
}

/** A page's title over a slow slideshow. The pictures are decoration: nothing in them is needed to use the page. */
export const PageHero: React.FC<PageHeroProps> = ({ images, title, eyebrow, subtitle, compact = false, width = 'max-w-7xl px-4 md:px-6', onBack, backLabel = 'Back', corner, children }) => {
  const root = useRef<HTMLElement>(null);
  const visible = useRef(true);
  const [current, setCurrent] = useState(0);
  const [loaded, setLoaded] = useState<Record<string, boolean>>({});
  const [failed, setFailed] = useState<Record<string, boolean>>({});
  const [playing, setPlaying] = useState(() => !window.matchMedia('(prefers-reduced-motion: reduce)').matches);

  const slides = images.filter((src) => !failed[src]);
  const index = slides.length ? current % slides.length : 0;
  const next = slides.length ? (index + 1) % slides.length : 0;
  const ready = Boolean(loaded[slides[next]]);

  useEffect(() => {
    const view = new IntersectionObserver(([entry]) => { visible.current = entry.isIntersecting; });
    if (root.current) view.observe(root.current);
    return () => view.disconnect();
  }, []);

  // Waits for the next picture to arrive, so a slow connection never fades to an empty background.
  useEffect(() => {
    if (!playing || slides.length < 2 || !ready) return undefined;
    const timer = setInterval(() => {
      if (visible.current && !document.hidden) setCurrent(next);
    }, EVERY);
    return () => clearInterval(timer);
  }, [playing, slides.length, ready, next]);

  return (
    <section ref={root} aria-label={title} className="relative isolate overflow-hidden bg-[#26302a] text-white">
      <div aria-hidden="true" className="absolute inset-0 -z-10">
        {slides.map((src, i) =>
          // The first picture loads on its own; each of the others just before its turn.
          i === index || loaded[src] || (i === next && loaded[slides[index]]) ? (
            <img
              key={src}
              src={src}
              alt=""
              onLoad={() => setLoaded((all) => ({ ...all, [src]: true }))}
              onError={() => setFailed((all) => ({ ...all, [src]: true }))}
              className={`absolute inset-0 size-full object-cover transition-opacity duration-1000 motion-reduce:transition-none ${i === index && loaded[src] ? 'opacity-100' : 'opacity-0'}`}
            />
          ) : null,
        )}
        <div className="absolute inset-0 bg-gradient-to-t from-black/75 via-black/60 to-black/40 md:bg-gradient-to-r md:from-black/75 md:via-black/60 md:to-black/15" />
      </div>

      <div className={`mx-auto flex flex-col ${width} ${compact ? 'min-h-[172px] md:min-h-[190px]' : 'min-h-[232px] md:min-h-[300px]'}`}>
        <div className="flex items-center justify-between pt-[max(env(safe-area-inset-top),12px)] md:hidden">
          <button type="button" onClick={onBack} aria-label={backLabel} className="grid size-11 place-items-center rounded-full bg-white text-ink shadow-sm transition active:scale-95">
            <ArrowLeft className="size-5" aria-hidden="true" />
          </button>
          {corner}
        </div>
        <div className={`mt-auto flex flex-col gap-4 pt-6 md:flex-row md:items-end md:justify-between md:gap-8 ${compact ? 'pb-5 md:pb-8' : 'pb-6 md:pb-11'}`}>
          <div className={`min-w-0 max-w-2xl ${slides.length > 1 ? 'max-md:pr-12' : ''}`}>
            {eyebrow ? <p className="text-[13px] font-semibold text-white/90 md:text-sm">{eyebrow}</p> : null}
            <h1 className={`font-display mt-1 text-balance font-bold leading-[1.15] tracking-tight ${compact ? 'text-[26px] md:text-4xl' : 'text-[28px] md:text-[44px]'}`}>{title}</h1>
            {subtitle ? <p className="mt-2 text-[15px] leading-relaxed text-white/90 md:text-base">{subtitle}</p> : null}
          </div>
          {children ? <div className="flex shrink-0 flex-wrap gap-3 md:pb-1">{children}</div> : null}
        </div>
      </div>

      {slides.length > 1 ? (
        <button
          type="button"
          onClick={() => setPlaying((v) => !v)}
          aria-label={playing ? 'Pause the background pictures' : 'Play the background pictures'}
          className="absolute bottom-3 right-3 z-10 grid size-11 place-items-center rounded-full text-white/90 transition hover:text-white md:bottom-auto md:right-4 md:top-4"
        >
          <span className="grid size-8 place-items-center rounded-full bg-black/45">
            {playing ? <Pause className="size-3.5 fill-current" aria-hidden="true" /> : <Play className="ml-0.5 size-3.5 fill-current" aria-hidden="true" />}
          </span>
        </button>
      ) : null}
    </section>
  );
};
