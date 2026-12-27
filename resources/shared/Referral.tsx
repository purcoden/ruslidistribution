import { useEffect, useId, useState } from 'react';
import { Check, Copy, Share2 } from 'lucide-react';
import { NO_CASH, type PointsRules } from './Points';

// Customers bring in customers: the link they share, the code field when signing up, and their page in My Account.

interface Referrals {
  code: string;
  link: string;
  levels: { level: number; rate: number; people: number; points: number }[];
  friends: { id: number; name: string; joined: string | null; bought: boolean }[];
}

// The three shops share one address, so each keeps its own code.
const KEY = `referral:${window.location.pathname.split('/')[1]}`;
const DAYS_30 = 30 * 24 * 60 * 60 * 1000;

/** Remembers the code of a shared link ("?ref=ABC2345") for 30 days and takes it out of the address bar. Call once at start. */
export function rememberReferral() {
  const params = new URLSearchParams(window.location.search);
  const code = params.get('ref');
  if (code === null) return;
  if (/^[a-z0-9]{4,12}$/i.test(code)) {
    try {
      localStorage.setItem(KEY, JSON.stringify({ code: code.toUpperCase(), at: Date.now() }));
    } catch {
      // Private browsing: they can still type the code.
    }
  }
  params.delete('ref');
  const rest = params.toString();
  window.history.replaceState(null, '', `${window.location.pathname}${rest ? `?${rest}` : ''}${window.location.hash}`);
}

export function savedReferral(): string {
  try {
    const { code, at } = JSON.parse(localStorage.getItem(KEY) ?? '{}');
    return code && Date.now() - at < DAYS_30 ? code : '';
  } catch {
    return '';
  }
}

export function forgetReferral() {
  try {
    localStorage.removeItem(KEY);
  } catch {
    // Nothing was kept.
  }
}

/** On the sign-up form. One line until someone has a code; open straight away for people who came through a link. */
export function ReferralField({ value, onChange, error }: { value: string; onChange: (code: string) => void; error?: string }) {
  const [open, setOpen] = useState(Boolean(value));
  const id = useId();
  if (!open) {
    return (
      <button type="button" onClick={() => setOpen(true)} className="min-h-11 text-sm font-semibold text-brand-700 hover:text-brand-900">
        Have a referral code?
      </button>
    );
  }
  return (
    <div>
      <label htmlFor={id} className="block text-[13px] font-semibold text-ink">Referral code (optional)</label>
      <input
        id={id}
        value={value}
        maxLength={12}
        autoComplete="off"
        autoCapitalize="characters"
        spellCheck={false}
        aria-invalid={Boolean(error)}
        aria-describedby={`${id}-note`}
        onChange={(e) => onChange(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, ''))}
        className={`mt-1.5 h-12 w-full rounded-xl border bg-white px-4 text-base font-semibold tracking-wider focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100 ${error ? 'border-red-500' : 'border-line'}`}
      />
      {error ? <p role="alert" className="mt-1 text-[13px] text-red-700">{error}</p> : null}
      <p id={`${id}-note`} className="mt-1.5 text-[13px] text-muted">The person who gave it to you gets points when you buy. They see your first name, not your orders.</p>
    </div>
  );
}

const number = (n: number) => n.toLocaleString('en-AU');
const people = (n: number) => `${number(n)} ${n === 1 ? 'person' : 'people'}`;
const WHO = ['Friends you refer', 'People they refer'];

/** Refer friends: the link to share, what it gives and who joined. */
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

  const link = data ? `${data.link}#register` : '';
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(link);
      setCopied(true);
    } catch {
      setError('Copying didn’t work here. Select the link and copy it yourself.');
    }
  };

  return (
    <section aria-labelledby="refer-friends">
      <h2 id="refer-friends" className={titleClass}>Refer friends</h2>
      <p className="mt-1 text-sm text-muted">Share your link. When someone who joins with it shops with us, you get points, every time they buy.</p>
      {error ? <p role="alert" className="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p> : null}
      {!data && !error ? <p role="status" className="py-10 text-center text-sm text-muted">Loading your link…</p> : null}

      {data ? (
        <>
          <div className="mt-4 rounded-2xl bg-brand-50 p-4 sm:p-5">
            <label htmlFor="referral-link" className="text-[13px] font-semibold text-ink">Your link</label>
            <div className="mt-1.5 flex flex-wrap gap-2">
              <input id="referral-link" readOnly value={link} onFocus={(e) => e.target.select()} className="h-11 min-w-0 flex-1 basis-56 rounded-xl border border-line bg-white px-3 text-sm text-ink" />
              <button type="button" onClick={copy} className="inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800 sm:flex-none">
                {copied ? <Check className="size-4" aria-hidden="true" /> : <Copy className="size-4" aria-hidden="true" />} <span aria-live="polite">{copied ? 'Copied' : 'Copy link'}</span>
              </button>
              {'share' in navigator ? (
                <button type="button" onClick={() => navigator.share({ url: link }).catch(() => {})} className="inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-xl border border-line bg-white px-4 text-sm font-semibold text-ink hover:bg-brand-50 sm:flex-none">
                  <Share2 className="size-4" aria-hidden="true" /> Share
                </button>
              ) : null}
            </div>
            <p className="mt-3 text-sm text-muted">Or give them your code: <strong className="tracking-wider text-ink">{data.code}</strong></p>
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
            <p className="mt-2 border-t border-line pt-3 text-sm text-muted">Nobody yet. Send your link to a friend to start.</p>
          )}
        </>
      ) : null}
    </section>
  );
}
