import { useEffect, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { ArrowLeft, X } from 'lucide-react';

interface SheetProps {
  id: string;
  title: string;
  subtitle?: ReactNode;
  onClose: () => void;
  onBack?: () => void;
  /** Selector of what gets the focus when the sheet opens or moves to another step. */
  focus?: string;
  step?: string;
  children: ReactNode;
}

/** Bottom sheet on phones, centred dialog from 768px. Mount it to open it. */
export function Sheet({ id, title, subtitle, onClose, onBack, focus, step, children }: SheetProps) {
  const panel = useRef<HTMLDivElement>(null);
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
    panel.current?.scrollTo({ top: 0 });
    ((focus && panel.current?.querySelector<HTMLElement>(focus)) || panel.current)?.focus();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [step]);

  const round = 'grid size-10 shrink-0 place-items-center rounded-full bg-cream text-ink hover:bg-sand';

  return createPortal(
    <div className="fixed inset-0 z-[70] flex items-end justify-center bg-ink/50 md:items-center md:p-6" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div ref={panel} tabIndex={-1} role="dialog" aria-modal="true" aria-labelledby={id} className="max-h-[92dvh] w-full max-w-lg overflow-y-auto rounded-t-[28px] bg-white p-5 pb-[max(env(safe-area-inset-bottom),20px)] text-ink shadow-float outline-none anim-sheet md:rounded-[28px] md:p-7">
        <div className="flex items-start gap-3">
          {onBack ? (
            <button type="button" onClick={onBack} aria-label="Back" className={round}>
              <ArrowLeft className="size-5" aria-hidden="true" />
            </button>
          ) : null}
          <div className="min-w-0 flex-1 self-center">
            <h2 id={id} className="text-xl font-bold tracking-tight">{title}</h2>
            {subtitle ? <p className="mt-1 text-sm text-muted">{subtitle}</p> : null}
          </div>
          <button type="button" onClick={onClose} aria-label="Close" className={round}>
            <X className="size-5" aria-hidden="true" />
          </button>
        </div>
        {children}
      </div>
    </div>,
    document.body,
  );
}
