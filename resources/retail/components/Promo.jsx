import { useEffect, useState } from 'react';
import { ArrowRight, Check, Copy, Tag, Truck } from 'lucide-react';
import { money } from '../lib/format';

export function useCountdown(endsAt) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    if (!endsAt) return undefined;
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, [endsAt]);
  const left = endsAt ? Math.max(0, new Date(endsAt).getTime() - now) : 0;
  return { days: Math.floor(left / 86400000), hours: Math.floor(left / 3600000) % 24, minutes: Math.floor(left / 60000) % 60, seconds: Math.floor(left / 1000) % 60, over: left === 0 };
}

export function CopyCode({ code, className = '' }) {
  const [copied, setCopied] = useState(false);
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(code);
      setCopied(true);
      setTimeout(() => setCopied(false), 2000);
    } catch {
      // Clipboard blocked: the code is on screen to type.
    }
  };
  return (
    <button type="button" onClick={copy} className={`inline-flex h-12 items-center gap-2.5 rounded-xl border border-dashed border-brand-300/70 bg-white/5 px-5 font-mono text-[15px] font-bold tracking-widest text-white hover:bg-white/10 ${className}`}>
      {code}
      {copied ? <Check className="size-4 text-brand-300" aria-hidden="true" /> : <Copy className="size-4 text-brand-300" aria-hidden="true" />}
      <span className="sr-only">{copied ? 'Copied' : 'Copy code'}</span>
      <span className="sr-only" aria-live="polite">{copied ? 'Code copied' : ''}</span>
    </button>
  );
}

export function Countdown({ time }) {
  return (
    <dl className="flex gap-2.5" aria-label="Offer ends in">
      {[
        ['Days', time.days],
        ['Hours', time.hours],
        ['Mins', time.minutes],
        ['Secs', time.seconds],
      ].map(([label, value]) => (
        <div key={label} className="w-16 rounded-2xl bg-white/10 py-2.5 text-center">
          <dd className="text-xl font-bold tabular-nums">{String(value).padStart(2, '0')}</dd>
          <dt className="text-[11px] text-night-300">{label}</dt>
        </div>
      ))}
    </dl>
  );
}

/** The dark promo card: % off, the code to copy and a countdown. */
export function PromoCard({ promo, time, details = true, className = '' }) {
  return (
    <div className={`relative overflow-hidden rounded-[28px] bg-ink p-6 text-white md:p-10 ${className}`}>
      <div className="absolute -right-16 -top-16 size-56 rounded-full bg-glow/25" aria-hidden="true" />
      <div className="absolute -bottom-20 right-20 size-40 rounded-full bg-glow/15" aria-hidden="true" />
      <div className="relative">
        <span className="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-brand-200">
          <Tag className="size-3.5" aria-hidden="true" /> Limited-time offer
        </span>
        <p className="mt-4 text-4xl font-extrabold tracking-tight md:text-6xl">
          {Math.round(promo.percent)}% <span className="text-brand-400">off</span>
        </p>
        <p className="mt-2 max-w-md text-[15px] text-night-200">
          {promo.minSubtotal ? `On orders over ${money(promo.minSubtotal)}. ` : 'On your whole order. '}Enter the code at checkout.
        </p>
        <div className="mt-6 flex flex-wrap items-center gap-3">
          <CopyCode code={promo.code} />
          <a href="#shop" className="inline-flex h-12 items-center rounded-xl bg-white px-6 text-[15px] font-semibold text-ink hover:bg-brand-50">
            Shop now
          </a>
        </div>
        <div className="mt-7 flex flex-wrap items-end justify-between gap-4">
          <Countdown time={time} />
          {details ? (
            <a href="#promo" className="group inline-flex items-center gap-1.5 text-sm font-semibold text-brand-200 hover:text-white">
              Offer details <ArrowRight className="size-4 transition group-hover:translate-x-0.5" aria-hidden="true" />
            </a>
          ) : null}
        </div>
      </div>
    </div>
  );
}

export function DeliveryCard({ shop, className = '' }) {
  return (
    <div className={`relative overflow-hidden rounded-[28px] bg-ink p-6 text-white md:p-10 ${className}`}>
      <div className="absolute -right-16 -top-16 size-56 rounded-full bg-glow/25" aria-hidden="true" />
      <div className="relative max-w-md">
        <span className="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-brand-200">
          <Truck className="size-3.5" aria-hidden="true" /> Delivery
        </span>
        <p className="mt-4 text-3xl font-extrabold tracking-tight md:text-5xl">{shop?.freeDeliveryOver ? <>Free delivery over <span className="text-brand-400">{money(shop.freeDeliveryOver)}</span></> : <>Delivered to <span className="text-brand-400">your door</span></>}</p>
        <p className="mt-3 text-[15px] text-night-200">{shop?.deliveryFee ? `Delivery is ${money(shop.deliveryFee)}${shop.freeDeliveryOver ? ` under ${money(shop.freeDeliveryOver)}` : ''}, or pick up from our store for free.${shop.freeDelivery && !shop.freeDeliveryOver ? ` ${shop.freeDelivery}.` : ''}` : 'Choose delivery or pick-up from our store at checkout.'}</p>
        <a href="#shop" className="mt-6 inline-flex h-12 items-center rounded-xl bg-white px-6 text-[15px] font-semibold text-ink hover:bg-brand-50">Shop now</a>
      </div>
    </div>
  );
}
