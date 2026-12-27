import { useEffect, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { ArrowLeft, X, type LucideIcon } from 'lucide-react';

interface SheetProps {
  id: string;
  title: string;
  subtitle?: ReactNode;
  icon: LucideIcon;
  onClose: () => void;
  onBack?: () => void;
  /** Buttons that stay in view under the content. */
  footer?: ReactNode;
  /** Selector of what gets the focus when the sheet opens or moves to another step. */
  focus?: string;
  step?: string;
  children: ReactNode;
}

/** Bottom sheet on phones, centred dialog from 768px. Only the content scrolls. Mount it to open it. */
export function Sheet({ id, title, subtitle, icon: Icon, onClose, onBack, footer, focus, step, children }: SheetProps) {
  const panel = useRef<HTMLDivElement>(null);
  const body = useRef<HTMLDivElement>(null);
  const close = useRef(onClose);
  close.current = onClose;

  useEffect(() => {
    const previous = document.activeElement as HTMLElement | null;
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && close.current();
    document.addEventListener('keydown', onKey);
    document.body.style.overflow = 'hidden';
    return () => {
      document.removeEventListener('keydown', onKey);
      document.body.style.overflow = '';
      previous?.focus?.();
    };
  }, []);

  useEffect(() => {
    body.current?.scrollTo({ top: 0 });
    ((focus && panel.current?.querySelector<HTMLElement>(focus)) || panel.current)?.focus();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [step]);

  const round = 'grid size-10 shrink-0 place-items-center rounded-full bg-white text-ink ring-1 ring-brand-100 transition hover:text-brand-700 hover:ring-brand-300';

  return createPortal(
    <div className="fixed inset-0 z-[70] flex items-end justify-center bg-ink/50 md:items-center md:p-6" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div ref={panel} tabIndex={-1} role="dialog" aria-modal="true" aria-labelledby={id} className="flex max-h-[92dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-[28px] bg-white text-ink shadow-float outline-none anim-sheet md:rounded-[28px]">
        <header className="flex shrink-0 items-center gap-3 border-b border-brand-100 bg-brand-50 px-5 py-4 md:px-7">
          {onBack ? (
            <button type="button" onClick={onBack} aria-label="Back" className={round}>
              <ArrowLeft className="size-5" aria-hidden="true" />
            </button>
          ) : (
            <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-brand-700 text-white">
              <Icon className="size-[22px]" aria-hidden="true" />
            </span>
          )}
          <div className="min-w-0 flex-1">
            <h2 id={id} className="text-lg font-bold leading-tight tracking-tight">{title}</h2>
            {subtitle ? <p className="mt-0.5 text-[13px] leading-snug text-muted">{subtitle}</p> : null}
          </div>
          <button type="button" onClick={onClose} aria-label="Close" className={round}>
            <X className="size-5" aria-hidden="true" />
          </button>
        </header>
        <div ref={body} className={`min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 py-5 md:px-7 ${footer ? '' : 'pb-[max(env(safe-area-inset-bottom),20px)]'}`}>{children}</div>
        {footer ? <footer className="shrink-0 border-t border-line bg-white px-5 pb-[max(env(safe-area-inset-bottom),16px)] pt-4 md:px-7">{footer}</footer> : null}
      </div>
    </div>,
    document.body,
  );
}
