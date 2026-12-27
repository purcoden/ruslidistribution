import type { NextTier } from '../types/distributor';
import { formatCurrency } from '../utils/wholesale';

/** The customer's price tier and how far the next one is. Nothing when no tier is reached by buying. */
export function TierCard({ label, next }: { label: string; next?: NextTier | null }) {
  if (!next) return null;
  const amount = (value: number) => (next.by === 'spend' ? formatCurrency(value) : value.toLocaleString('en-AU'));
  const left = Math.max(0, next.need - next.have);
  const unit = next.by === 'spend' ? 'paid' : 'paid orders';

  return (
    <section aria-labelledby="my-tier" className="rounded-2xl border border-[#EFECE4] p-4 sm:p-5">
      <div className="flex items-baseline justify-between gap-4">
        <h2 id="my-tier" className="text-lg font-bold text-[#102A1C]">{label}</h2>
        <p className="shrink-0 text-sm text-[#5D7064] tabular-nums">{amount(Math.min(next.have, next.need))} of {amount(next.need)} {unit}</p>
      </div>
      <div
        role="progressbar"
        aria-label={`Progress to ${next.level}`}
        aria-valuemin={0}
        aria-valuemax={next.need}
        aria-valuenow={Math.min(next.have, next.need)}
        className="mt-3 h-2 overflow-hidden rounded-full bg-[#EFECE4]"
      >
        <div className="h-full rounded-full bg-[#3D7B1B]" style={{ width: `${Math.min(100, (next.have / next.need) * 100)}%` }} />
      </div>
      <p className="mt-3 text-sm text-[#5D7064]">
        {left > 0
          ? `${next.by === 'spend' ? `${amount(left)} more` : `${amount(left)} more paid ${left === 1 ? 'order' : 'orders'}`} to reach ${next.level}`
          : `You move up to ${next.level} with your next payment`}
        {next.percent > 0 ? `, with ${next.percent}% off base prices` : ''}.
      </p>
    </section>
  );
}
