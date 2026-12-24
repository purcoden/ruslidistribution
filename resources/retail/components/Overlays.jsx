import { useEffect, useRef } from 'react';
import { CircleCheck, CircleAlert, Info, LogOut, Trash2, X } from 'lucide-react';
import { useShop } from '../lib/shop';
import { SafeImage } from './SafeImage';

const TOAST_ICON = { success: CircleCheck, error: CircleAlert, info: Info };
const TOAST_TINT = { success: 'text-leaf bg-[#EEF3E8]', error: 'text-red-600 bg-red-50', info: 'text-brand-700 bg-brand-50' };

export function Toast() {
  const { toast, closeToast } = useShop();
  if (!toast) return null;
  const Icon = TOAST_ICON[toast.kind] ?? Info;
  return (
    <div className="pointer-events-none fixed inset-x-0 bottom-[calc(max(env(safe-area-inset-bottom),12px)+92px)] z-[60] flex justify-center px-4 md:bottom-auto md:top-24 md:justify-end md:px-6" role="status" aria-live="polite">
      <div key={toast.id} className="pointer-events-auto flex w-full max-w-sm items-center gap-3 rounded-2xl bg-white p-3 shadow-float ring-1 ring-line anim-sheet">
        {toast.image ? (
          <SafeImage src={toast.image} fallback={toast.fallbackImage} className="size-12 shrink-0 rounded-xl object-cover" />
        ) : (
          <span className={`grid size-10 shrink-0 place-items-center rounded-full ${TOAST_TINT[toast.kind] ?? TOAST_TINT.info}`}>
            <Icon className="size-5" aria-hidden="true" />
          </span>
        )}
        <div className="min-w-0 flex-1">
          <p className="text-sm font-bold">{toast.title}</p>
          {toast.message ? <p className="line-clamp-2 text-[13px] text-muted">{toast.message}</p> : null}
        </div>
        {toast.action ? (
          <button
            type="button"
            onClick={() => {
              toast.action.run();
              closeToast();
            }}
            className="shrink-0 rounded-full bg-brand-50 px-3.5 py-2 text-[13px] font-semibold text-brand-800 hover:bg-brand-100"
          >
            {toast.action.label}
          </button>
        ) : null}
        <button type="button" onClick={closeToast} aria-label="Dismiss" className="grid size-8 shrink-0 place-items-center rounded-full text-muted hover:bg-sand">
          <X className="size-4" aria-hidden="true" />
        </button>
      </div>
    </div>
  );
}

const DIALOG_ICON = { trash: Trash2, logout: LogOut };

export function ConfirmDialog() {
  const { dialog, settleDialog } = useShop();
  const confirmRef = useRef(null);

  useEffect(() => {
    if (!dialog) return undefined;
    confirmRef.current?.focus();
    const onKey = (e) => e.key === 'Escape' && settleDialog(false);
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [dialog, settleDialog]);

  if (!dialog) return null;
  const Icon = DIALOG_ICON[dialog.icon] ?? Info;
  const danger = dialog.tone === 'danger';

  return (
    <div className="fixed inset-0 z-[70] flex items-end justify-center p-3 sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-message">
      <button type="button" aria-label="Cancel" onClick={() => settleDialog(false)} className="absolute inset-0 cursor-default bg-ink/50" />
      <div className="relative w-full max-w-sm rounded-[28px] bg-white p-6 shadow-float anim-sheet">
        <span className={`grid size-12 place-items-center rounded-2xl ${danger ? 'bg-red-50 text-red-600' : 'bg-brand-50 text-brand-700'}`}>
          <Icon className="size-[22px]" aria-hidden="true" />
        </span>
        <h2 id="confirm-title" className="mt-4 text-lg font-bold">{dialog.title}</h2>
        <p id="confirm-message" className="mt-1.5 text-[15px] leading-relaxed text-muted">{dialog.message}</p>
        <div className="mt-6 grid grid-cols-2 gap-2.5">
          <button type="button" onClick={() => settleDialog(false)} className="h-12 rounded-full bg-white text-[15px] font-semibold ring-1 ring-line hover:bg-cream">
            Cancel
          </button>
          <button ref={confirmRef} type="button" onClick={() => settleDialog(true)} className={`h-12 rounded-full text-[15px] font-semibold text-white ${danger ? 'bg-red-600 hover:bg-red-700' : 'bg-brand-700 hover:bg-brand-800'}`}>
            {dialog.confirmLabel ?? 'Confirm'}
          </button>
        </div>
      </div>
    </div>
  );
}
