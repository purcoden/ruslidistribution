import { useEffect, useId, useState } from 'react';
import { Check, Copy } from 'lucide-react';
import { NO_CASH, type PointsRules } from './Points';

// Customers bring in customers: the code field when signing up, and their page in My Account.

interface Referrals {
  code: string;
  levels: { level: number; rate: number; people: number; points: number }[];
  friends: { id: number; name: string; joined: string | null; bought: boolean }[];
}

/** On the sign-up form. */
export function ReferralField({ value, onChange, error }: { value: string; onChange: (code: string) => void; error?: string }) {
  const id = useId();
  return (
    <div>
      <label htmlFor={id} className="block text-[13px] font-semibold text-ink">Referral code (optional)</label>
      <input
        id={id}
        value={value}
        maxLength={12}
        placeholder="e.g. ABC2345"
        autoComplete="off"
        autoCapitalize="characters"
        spellCheck={false}
        aria-invalid={Boolean(error)}
        aria-describedby={`${id}-note`}
        onChange={(e) => onChange(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, ''))}
        className={`mt-1.5 h-12 w-full rounded-xl border bg-white px-4 text-base tracking-wider placeholder:tracking-normal placeholder:text-muted/70 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100 ${error ? 'border-red-500' : 'border-line'}`}
      />
      {error ? <p role="alert" className="mt-1 text-[13px] text-red-700">{error}</p> : null}
      <p id={`${id}-note`} className="mt-1.5 text-[13px] text-muted">Got one from a friend? They get points when you buy. They see your first name, not your orders.</p>
    </div>
  );
}

const number = (n: number) => n.toLocaleString('en-AU');
const people = (n: number) => `${number(n)} ${n === 1 ? 'person' : 'people'}`;
const WHO = ['Friends you refer', 'People they refer'];

/** Refer friends: the code to share, what it gives and who joined. */
export function ReferralPanel({ load, rules, money, titleClass = 'text-xl font-bold' }: { load: () => Promise<Referrals>; rules: PointsRules; money: (value: number) => string; titleClass?: string }) {
  const [data, setData] = useState<Referrals | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    let current = true;
    load().then((d) => current && setData(d)).catch((e: Error) => current && setError(e.message));
    return () => {
      current = false;
    };
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    if (!copied) return undefined;
    const timer = setTimeout(() => setCopied(false), 2500);
    return () => clearTimeout(timer);
  }, [copied]);

  const copy = async () => {
    if (!data) return;
    try {
      await navigator.clipboard.writeText(data.code);
      setCopied(true);
    } catch {
      setError('Copying didn’t work here. Select the code and copy it yourself.');
    }
  };

  return (
    <section aria-labelledby="refer-friends">
      <h2 id="refer-friends" className={titleClass}>Refer friends</h2>
      <p className="mt-1 text-sm text-muted">Share your code. When someone who joins with it shops with us, you get points, every time they buy.</p>
      {error ? <p role="alert" className="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p> : null}
      {!data && !error ? <p role="status" className="py-10 text-center text-sm text-muted">Loading your code…</p> : null}

      {data ? (
        <>
          <div className="mt-4 rounded-2xl bg-brand-50 p-4 sm:p-5">
            <p id="referral-code-label" className="text-[13px] font-semibold text-ink">Your referral code</p>
            <div className="mt-1.5 flex flex-wrap items-center justify-between gap-3">
              <p aria-labelledby="referral-code-label" className="select-all text-3xl font-bold tracking-[0.12em] text-ink">{data.code}</p>
              <button type="button" onClick={copy} className="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">
                {copied ? <Check className="size-4" aria-hidden="true" /> : <Copy className="size-4" aria-hidden="true" />} <span aria-live="polite">{copied ? 'Copied' : 'Copy code'}</span>
              </button>
            </div>
            <p className="mt-3 text-sm text-muted">Friends type it in when they create an account.</p>
          </div>

          <table className="mt-6 w-full text-left text-sm">
            <caption className="sr-only">Points for each level</caption>
            <thead className="text-[13px] text-muted">
              <tr className="border-b border-line">
                <th scope="col" className="pb-2 font-medium">When they spend $100</th>
                <th scope="col" className="pb-2 pl-3 text-right font-medium">You get</th>
                <th scope="col" className="pb-2 pl-3 text-right font-medium">Earned</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {data.levels.map(({ level, rate, people: joined, points }) => (
                <tr key={level}>
                  <th scope="row" className="py-3 font-normal">
                    <span className="block font-medium text-ink">{WHO[level - 1] ?? `Level ${level}`}</span>
                    <span className="text-[13px] text-muted">{people(joined)}</span>
                  </th>
                  <td className="py-3 pl-3 text-right tabular-nums">
                    <span className="block text-ink">{number(Math.floor(rate * 100 + 0.0001))} points</span>
                    <span className="text-[13px] text-muted">{money((rate * 100) / rules.perDollar)} off</span>
                  </td>
                  <td className="py-3 pl-3 text-right font-semibold tabular-nums text-ink">{number(points)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <p className="mt-3 text-[13px] text-muted">Points arrive once their order is paid, and go back if goods are returned. You don’t have to buy anything to take part. {NO_CASH}</p>

          <h3 className="mt-7 font-semibold text-ink">Friends who joined</h3>
          {data.friends.length ? (
            <ul className="mt-2 divide-y divide-line border-t border-line text-sm">
              {data.friends.map((friend) => (
                <li key={friend.id} className="flex items-center justify-between gap-4 py-3">
                  <span className="font-medium text-ink">{friend.name}</span>
                  <span className="text-[13px] text-muted">{friend.bought ? 'Has ordered' : 'No paid order yet'}</span>
                </li>
              ))}
            </ul>
          ) : (
            <p className="mt-2 border-t border-line pt-3 text-sm text-muted">Nobody yet. Give your code to a friend to start.</p>
          )}
        </>
      ) : null}
    </section>
  );
}
