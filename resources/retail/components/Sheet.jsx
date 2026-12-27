import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { X } from 'lucide-react';

/** Bottom sheet on phones, centred dialog from 768px. Mount it to open it; focus goes to the first match of `focus`. */
export function Sheet({ id, title, subtitle, onClose, focus, children }) {
  const panel = useRef(null);

  useEffect(() => {
    const previous = document.activeElement;
    (panel.current?.querySelector(focus) ?? panel.current)?.focus();
    const onKey = (e) => e.key === 'Escape' && onClose();
    document.addEventListener('keydown', onKey);
    document.body.style.overflow = 'hidden';
    return () => {
      document.removeEventListener('keydown', onKey);
      document.body.style.overflow = '';
      previous?.focus?.();
    };
  }, [onClose, focus]);

  return createPortal(
    <div className="fixed inset-0 z-[70] flex items-end justify-center bg-ink/50 md:items-center md:p-6" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div ref={panel} tabIndex={-1} role="dialog" aria-modal="true" aria-labelledby={id} className="max-h-[92dvh] w-full max-w-lg overflow-y-auto rounded-t-[28px] bg-white p-5 pb-[max(env(safe-area-inset-bottom),20px)] shadow-float outline-none anim-sheet md:rounded-[28px] md:p-7">
        <div className="flex items-start justify-between gap-4">
          <div>
            <h2 id={id} className="text-xl font-bold tracking-tight">{title}</h2>
            {subtitle ? <p className="mt-1 text-sm text-muted">{subtitle}</p> : null}
          </div>
          <button type="button" onClick={onClose} aria-label="Close" className="grid size-10 shrink-0 place-items-center rounded-full bg-cream hover:bg-sand">
            <X className="size-5" aria-hidden="true" />
          </button>
        </div>
        {children}
      </div>
    </div>,
    document.body,
  );
}
