import React, { useEffect, useRef } from 'react';
import { Check, Lock, X } from 'lucide-react';

export interface CartAlertState {
  kind: 'success' | 'error' | 'signin';
  title: string;
  message: string;
  /** Main button, e.g. View cart or Sign in. Without it the pop-up only has OK. */
  action?: { label: string; run: () => void };
}

interface CartAlertProps {
  alert: CartAlertState | null;
  onClose: () => void;
}

const AUTO_CLOSE_MS = 2200;

/** Result pop-up for cart and wishlist. Success closes by itself; a failure waits to be read. */
export const CartAlert: React.FC<CartAlertProps> = ({ alert, onClose }) => {
  const primary = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    if (!alert) return;
    primary.current?.focus();
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
    window.addEventListener('keydown', onKey);
    const timer = alert.kind === 'success' ? window.setTimeout(onClose, AUTO_CLOSE_MS) : undefined;
    return () => {
      window.removeEventListener('keydown', onKey);
      window.clearTimeout(timer);
    };
  }, [alert, onClose]);

  if (!alert) return null;
  const ok = alert.kind === 'success';
  const failed = alert.kind === 'error';
  const Icon = ok ? Check : failed ? X : Lock;

  return (
    <div className="fixed inset-0 z-[80] flex items-center justify-center p-4 bg-[#092412]/45 backdrop-blur-[2px] cart-alert-fade">
      <button type="button" aria-label="Close" tabIndex={-1} onClick={onClose} className="absolute inset-0 w-full h-full cursor-default" />
      <div
        role={ok ? 'status' : 'alertdialog'}
        aria-live={ok ? 'polite' : 'assertive'}
        aria-modal="true"
        aria-labelledby="cart-alert-title"
        aria-describedby="cart-alert-message"
        className="relative z-10 w-full max-w-xs bg-white rounded-[26px] px-6 pt-7 pb-6 text-center shadow-[0_24px_48px_-12px_rgba(9,36,18,0.35)] cart-alert-pop"
      >
        <div
          className={`mx-auto w-16 h-16 rounded-full flex items-center justify-center ring-8 ${
            failed ? 'bg-[#DC2626] text-white ring-[#FEE2E2]' : 'bg-[#3D7B1B] text-white ring-[#E7F2DA]'
          }`}
        >
          <Icon className="w-8 h-8 cart-alert-icon" strokeWidth={ok || failed ? 3 : 2.25} aria-hidden="true" />
        </div>
        <h2 id="cart-alert-title" className="mt-5 font-display text-lg font-bold text-[#102A1C]">
          {alert.title}
        </h2>
        <p id="cart-alert-message" className="mt-1.5 text-sm text-[#5D7064] leading-relaxed">
          {alert.message}
        </p>
        {alert.action ? (
          <div className="mt-5 grid grid-cols-2 gap-2.5">
            <button type="button" onClick={onClose} className="min-h-[44px] rounded-full border border-[#D8E0D6] text-sm font-semibold text-[#102A1C] hover:bg-[#FAF8F3]">
              Keep shopping
            </button>
            <button
              ref={primary}
              type="button"
              onClick={() => {
                onClose();
                alert.action?.run();
              }}
              className="min-h-[44px] rounded-full bg-[#2D6114] text-sm font-semibold text-white hover:bg-[#3D7B1B]"
            >
              {alert.action.label}
            </button>
          </div>
        ) : (
          <button ref={primary} type="button" onClick={onClose} className="mt-5 w-full min-h-[44px] rounded-full bg-[#102A1C] text-sm font-semibold text-white hover:bg-[#0B3E1D]">
            OK
          </button>
        )}
      </div>
    </div>
  );
};
