import React, { useEffect } from 'react';
import { LogOut, Trash2, X } from 'lucide-react';

export interface DeleteConfirmationRequest {
  title: string;
  message: string;
  confirmLabel?: string;
  /** Icon in the corner; defaults to a bin. */
  icon?: 'delete' | 'logout';
  onConfirm: () => void;
}

interface ConfirmDeleteModalProps {
  request: DeleteConfirmationRequest | null;
  onCancel: () => void;
}

export const ConfirmDeleteModal: React.FC<ConfirmDeleteModalProps> = ({
  request,
  onCancel,
}) => {
  useEffect(() => {
    if (!request) return;
    const handleKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onCancel();
    };
    window.addEventListener('keydown', handleKey);
    return () => window.removeEventListener('keydown', handleKey);
  }, [request, onCancel]);

  if (!request) return null;

  return (
    <div
      className="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-[#092412]/55 backdrop-blur-[2px]"
      role="dialog"
      aria-modal="true"
      aria-labelledby="confirm-delete-title"
    >
      <button
        type="button"
        aria-label="Close confirmation dialog"
        onClick={onCancel}
        className="absolute inset-0 w-full h-full cursor-default"
      />

      <div className="relative z-10 w-full max-w-sm bg-white border border-[#EAE6DC] rounded-[26px] p-6 shadow-[0_24px_48px_-12px_rgba(9,36,18,0.35)] space-y-5">
        <div className="flex items-start justify-between gap-3">
          <div className="w-11 h-11 rounded-2xl bg-[#FEF2F2] text-[#DC2626] flex items-center justify-center shrink-0">
            {request.icon === 'logout' ? (
              <LogOut className="w-5 h-5" aria-hidden="true" />
            ) : (
              <Trash2 className="w-5 h-5" aria-hidden="true" />
            )}
          </div>

          <button
            type="button"
            onClick={onCancel}
            aria-label="Cancel"
            className="w-9 h-9 rounded-full text-[#73847A] hover:bg-[#FAF8F3] hover:text-[#102A1C] inline-flex items-center justify-center transition-colors"
          >
            <X className="w-4 h-4" aria-hidden="true" />
          </button>
        </div>

        <div className="space-y-1.5">
          <h2
            id="confirm-delete-title"
            className="font-display text-lg font-bold text-[#102A1C]"
          >
            {request.title}
          </h2>
          <p className="text-sm text-[#5D7064] leading-relaxed">
            {request.message}
          </p>
        </div>

        <div className="grid grid-cols-2 gap-2.5 pt-1">
          <button
            type="button"
            onClick={onCancel}
            className="px-4 py-2.5 rounded-full border border-[#D8E0D6] bg-white hover:bg-[#FAF8F3] text-sm font-semibold text-[#102A1C] transition-colors min-h-[44px]"
          >
            Cancel
          </button>
          <button
            type="button"
            onClick={() => {
              request.onConfirm();
              onCancel();
            }}
            className="px-4 py-2.5 rounded-full bg-[#DC2626] hover:bg-[#B91C1C] text-white text-sm font-semibold shadow-sm shadow-[#DC2626]/25 transition-colors min-h-[44px]"
          >
            {request.confirmLabel ?? 'Delete'}
          </button>
        </div>
      </div>
    </div>
  );
};
