import { useEffect, useId, useState } from 'react';
import { Check, ChevronDown, Copy } from 'lucide-react';
import { NO_CASH, type PointsRules } from './Points';

// Customers bring in customers: the code field when signing up, and their page in My Account.

interface Referrals {
  code: string;
  levels: { level: number; rate: number; people: number; points: number }[];
  members: Member[];
}

/** Someone on this customer's branches. "under" is the member who referred them; null: the customer did. */
interface Member {
  id: number;
  under: number | null;
  level: number;
  name: string;
  joined: string | null;
  bought: boolean;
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
      <p id={`${id}-note`} className="mt-1.5 text-[13px] text-muted">Got one from a friend? They, and whoever referred them, get points when you buy. They see your first name, not your orders.</p>
    </div>
  );
}

const number = (n: number) => n.toLocaleString('en-AU');
const people = (n: number) => `${number(n)} ${n === 1 ? 'person' : 'people'}`;
const WHO = ['Friends you refer', 'People they refer'];

const date = (iso: string) => new Date(`${iso}T00:00`).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' });

/** One person and the people on their branch, who open and close under them. */
function Branch({ member, members }: { member: Member; members: Member[] }) {
  const under = members.filter((m) => m.under === member.id);
  // Short networks show in full; in long ones people open the branch they want.
  const [open, setOpen] = useState(members.length <= 30);
  const id = useId();
  return (
    <li>
      <div className="flex items-center gap-3 py-2.5">
        <span aria-hidden="true" className="grid size-9 shrink-0 place-items-center rounded-full bg-brand-50 text-sm font-bold text-brand-800">{member.name.charAt(0).toUpperCase()}</span>
        <div className="min-w-0 flex-1">
          <p className="truncate font-medium text-ink">{member.name}</p>
          <p className="text-[13px] text-muted">
            Level {member.level}
            {member.joined ? ` · Joined ${date(member.joined)}` : ''}
          </p>
          <p className={`text-[13px] ${member.bought ? 'font-medium text-brand-700' : 'text-muted'}`}>{member.bought ? 'Has ordered' : 'No paid order yet'}</p>
        </div>
        {under.length ? (
          <button type="button" aria-expanded={open} aria-controls={id} aria-label={`${people(under.length)} referred by ${member.name}`} onClick={() => setOpen(!open)} className="inline-flex min-h-11 shrink-0 items-center gap-1 rounded-lg px-2 text-[13px] font-semibold text-ink hover:bg-brand-50">
            {people(under.length)} <ChevronDown className={`size-4 ${open ? 'rotate-180' : ''}`} aria-hidden="true" />
          </button>
        ) : null}
      </div>
      {under.length ? (
        <ul id={id} hidden={!open} className="ml-[17px] border-l-2 border-line pl-4 sm:pl-6">
          {under.map((m) => <Branch key={m.id} member={m} members={members} />)}
        </ul>
      ) : null}
    </li>
  );
}

/** Refer friends: the code to share, everyone on their branches and what it gives. */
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

  const total = data ? data.levels.reduce((sum, l) => sum + l.people, 0) : 0;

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

          <h3 className="mt-6 font-semibold text-ink">Your network{total ? <span className="font-normal text-muted"> · {people(total)}</span> : null}</h3>
          {data.members.length ? (
            <ul className="mt-1 text-sm">
              {data.members.filter((m) => m.under === null).map((m) => <Branch key={m.id} member={m} members={data.members} />)}
            </ul>
          ) : (
            <p className="mt-1 text-sm text-muted">Nobody yet. Give your code to a friend to start. People they refer show up here too.</p>
          )}
          {total > data.members.length ? <p className="mt-2 text-[13px] text-muted">Showing {number(data.members.length)} of {people(total)}.</p> : null}

          <h3 className="mt-7 font-semibold text-ink">Points you get</h3>
          <table className="mt-2 w-full text-left text-sm">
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

        </>
      ) : null}
    </section>
  );
}
