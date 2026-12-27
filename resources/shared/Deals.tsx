import { BadgePercent, Gift } from 'lucide-react';

// Promotions that apply by themselves ("Buy 1, get 1 free"), the same in every shop. The server works out the amounts.

export interface Deal {
  id: number;
  label: string;
}

export interface DealHintInfo {
  label: string;
  /** How many more of the item to add. */
  missing: number;
  productIds: string[];
}

/** Under an item in the cart: the deal it got, or what is still missing for one. */
export function LineDeal({ deal, amount, hint, money, className = '' }: { deal?: string | null; amount?: number; hint?: DealHintInfo | null; money: (value: number) => string; className?: string }) {
  if (!deal && !hint) return null;
  return (
    <div className={`space-y-0.5 text-[13px] leading-snug ${className}`}>
      {deal && amount ? (
        <p className="flex items-start gap-1.5 font-semibold text-brand-700">
          <BadgePercent className="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
          <span>{deal} <span className="whitespace-nowrap tabular-nums">−{money(amount)}</span></span>
        </p>
      ) : null}
      {hint ? <p className="text-muted">{deal ? 'Add' : `${hint.label}: add`} {hint.missing} more{deal ? ' to get it again' : ''}</p> : null}
    </div>
  );
}

/** "You'll earn 45 points" under a total. Guests earn them only with an account. */
export function EarnPoints({ points, guest = false, className = '' }: { points?: number | null; guest?: boolean; className?: string }) {
  if (!points) return null;
  const amount = `${points.toLocaleString('en-AU')} ${points === 1 ? 'point' : 'points'}`;
  return (
    <p className={`flex items-center gap-1.5 text-[13px] text-muted ${className}`}>
      <Gift className="size-3.5 shrink-0" aria-hidden="true" />
      {guest ? `Earn ${amount} on this order with an account.` : `You’ll earn ${amount} once this order is paid.`}
    </p>
  );
}

/** Asking to email about new products. Never ticked beforehand: ticking it is the permission. */
export function NewsCheckbox({ checked, onChange, disabled = false, className = '' }: { checked: boolean; onChange: (checked: boolean) => void; disabled?: boolean; className?: string }) {
  return (
    <label className={`flex min-h-11 cursor-pointer items-start gap-3 py-1.5 text-sm ${className}`}>
      <input type="checkbox" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} className="mt-0.5 size-5 shrink-0 rounded accent-brand-700" />
      <span className="text-ink">
        Email me about new products
        <span className="block text-[13px] text-muted">You can unsubscribe any time.</span>
      </span>
    </label>
  );
}
