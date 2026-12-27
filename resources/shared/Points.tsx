import { useEffect, useState } from 'react';
import { Gift } from 'lucide-react';

// Customer points, the same in every shop: given for registering, used as a discount at checkout.

export interface PointsAccount {
  balance: number;
  /** What the balance takes off, in dollars. */
  worth: number;
  history: { id: number; points: number; label: string; order: string | null; date: string }[];
}

export interface PointsRules {
  signup: number;
  /** Points per dollar of goods, once the invoice is paid. 0 when buying earns nothing. */
  earn: number;
  signupWorth: number;
  perDollar: number;
  minRedeem: number;
  maxPercent: number;
}

export interface QuotedPoints {
  /** The most this order can use. */
  usable: number;
  used: number;
  amount: number;
  /** What this order earns once paid. */
  earns: number;
}

type Money = (value: number) => string;

export const NO_CASH = 'Points are a discount only. They can’t be exchanged for cash.';

const number = (n: number) => n.toLocaleString('en-AU');

const earnRate = (earn: number) => `You earn ${number(earn)} ${earn === 1 ? 'point' : 'points'} for every dollar you spend`;

interface UsePointsProps {
  account?: PointsAccount | null;
  rules?: PointsRules | null;
  quoted?: QuotedPoints | null;
  value: number;
  onChange: (points: number) => void;
  money: Money;
}

/** The switch in the order summary. On, it uses as many points as it can; the customer can use fewer. */
export function UsePoints({ account, rules, quoted, value, onChange, money }: UsePointsProps) {
  const [text, setText] = useState(String(value));
  const usable = quoted?.usable ?? 0;

  // A smaller cart can use fewer points than were chosen.
  useEffect(() => {
    if (quoted && value > usable) onChange(usable);
  }, [quoted, usable, value, onChange]);
  useEffect(() => setText(String(value)), [value]);

  if (!account || !rules || account.balance <= 0) return null;
  const on = value > 0;
  const least = Math.max(1, rules.minRedeem);
  const commit = () => {
    const typed = Math.round(Number(text) || 0);
    const next = Math.min(usable, Math.max(least, typed));
    onChange(next);
    setText(String(next));
  };

  return (
    <div className="rounded-2xl p-4 ring-1 ring-line">
      <div className="flex items-start gap-3">
        <Gift className="mt-0.5 size-5 shrink-0 text-brand-700" aria-hidden="true" />
        <div className="min-w-0 flex-1 text-sm">
          <p id="points-label" className="text-[15px] font-semibold text-ink">Use points</p>
          <p className="text-muted">
            You have {number(account.balance)}, worth {money(account.worth)}.
            {quoted && !usable ? (account.balance < least ? ` You can use them from ${number(least)} points.` : ' This order is too small to use them.') : ''}
          </p>
        </div>
        <button
          type="button"
          role="switch"
          aria-checked={on}
          aria-labelledby="points-label"
          disabled={!usable && !on}
          onClick={() => onChange(on ? 0 : usable)}
          className={`relative h-7 w-12 shrink-0 rounded-full transition after:absolute after:-inset-2 disabled:opacity-40 ${on ? 'bg-brand-700' : 'bg-line'}`}
        >
          <span className={`absolute left-0.5 top-0.5 size-6 rounded-full bg-white shadow-sm transition ${on ? 'translate-x-5' : ''}`} />
        </button>
      </div>
      {on ? (
        <div className="mt-3 flex items-center gap-3 pl-8 text-sm">
          <input
            aria-label="Points to use"
            inputMode="numeric"
            value={text}
            onChange={(e) => setText(e.target.value.replace(/\D/g, ''))}
            onBlur={commit}
            onKeyDown={(e) => {
              if (e.key !== 'Enter') return;
              e.preventDefault();
              commit();
            }}
            className="h-11 w-24 rounded-xl border border-line bg-white px-3 text-base tabular-nums focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100"
          />
          <span className="text-muted">of {number(usable)} for this order</span>
        </div>
      ) : null}
      <p className="mt-3 pl-8 text-[13px] text-muted">{NO_CASH}</p>
    </div>
  );
}

/** My points: the balance, how points work here and the latest changes. */
export function PointsPanel({ account, rules, money, titleClass = 'text-xl font-bold' }: { account: PointsAccount; rules: PointsRules; money: Money; titleClass?: string }) {
  const date = (day: string) => new Date(`${day}T00:00:00`).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' });
  const missing = rules.minRedeem - account.balance;
  const how = [
    rules.earn ? ['Earn', `${number(rules.earn)} ${rules.earn === 1 ? 'point' : 'points'} for every dollar you spend, added when your invoice is paid.`] : null,
    ['Use', `${number(rules.perDollar)} points take ${money(1)} off at checkout${rules.maxPercent < 100 ? `, up to ${rules.maxPercent}% of an order` : ''}.`],
    ['Good to know', NO_CASH],
  ].filter((row): row is string[] => row !== null);

  return (
    <section aria-labelledby="my-points">
      <h2 id="my-points" className={titleClass}>My points</h2>

      <div className="mt-4 flex flex-wrap items-end justify-between gap-x-6 gap-y-2 rounded-2xl bg-brand-50 p-5">
        <div>
          <p className="text-[40px] font-bold leading-none tabular-nums text-ink">{number(account.balance)}</p>
          <p className="mt-2 text-sm text-muted">Worth {money(account.worth)} off your next order</p>
        </div>
        <p className="text-sm font-semibold text-brand-800">
          {missing > 0 ? `${number(missing)} more until you can use them` : account.balance > 0 ? 'Ready to use at checkout' : null}
        </p>
      </div>

      <dl className="mt-5 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-3">
        {how.map(([title, text]) => (
          <div key={title}>
            <dt className="font-semibold text-ink">{title}</dt>
            <dd className="mt-0.5 text-muted">{text}</dd>
          </div>
        ))}
      </dl>

      <h3 className="mt-7 font-semibold text-ink">History</h3>
      {account.history.length ? (
        <ul className="mt-2 divide-y divide-line border-t border-line text-sm">
          {account.history.map((entry) => (
            <li key={entry.id} className="flex items-start justify-between gap-4 py-3">
              <span className="min-w-0">
                <span className="block font-medium text-ink">{entry.label}</span>
                <span className="block text-[13px] text-muted">{date(entry.date)}{entry.order ? ` · ${entry.order}` : ''}</span>
              </span>
              <span className={`shrink-0 font-semibold tabular-nums ${entry.points > 0 ? 'text-brand-700' : 'text-ink'}`}>{entry.points > 0 ? '+' : '−'}{number(Math.abs(entry.points))}</span>
            </li>
          ))}
        </ul>
      ) : (
        <p className="mt-2 border-t border-line pt-3 text-sm text-muted">Nothing yet. Points you earn or use show up here.</p>
      )}
    </section>
  );
}

/** "Get 100 points when you register" above a sign-up form. */
export function WelcomePoints({ rules, money }: { rules?: PointsRules | null; money: Money }) {
  if (!rules?.signup) return null;
  return (
    <p className="flex items-start gap-3 rounded-2xl bg-brand-50 p-4 text-sm text-ink">
      <Gift className="mt-0.5 size-5 shrink-0 text-brand-700" aria-hidden="true" />
      <span><strong className="block">Get {number(rules.signup)} points when you register</strong> Worth {money(rules.signupWorth)} off your orders. {rules.earn ? `${earnRate(rules.earn)}. ` : ''}{NO_CASH}</span>
    </p>
  );
}
