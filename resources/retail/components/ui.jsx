import { useId, useState } from 'react';
import { ArrowLeft, Eye, EyeOff, LoaderCircle, Minus, Plus, ShoppingBag } from 'lucide-react';
import { back } from '../lib/route';
import { money } from '../lib/format';
import { useShop } from '../lib/shop';

const BUTTON = {
  primary: 'bg-brand-700 text-white hover:bg-brand-800 shadow-[0_8px_20px_-10px_rgb(var(--brand-rgb)/0.7)]',
  dark: 'bg-ink text-white hover:bg-black',
  soft: 'bg-brand-50 text-brand-800 hover:bg-brand-100',
  outline: 'bg-white text-ink ring-1 ring-line hover:ring-brand-300 hover:text-brand-800',
  ghost: 'text-ink hover:bg-sand',
  danger: 'bg-red-600 text-white hover:bg-red-700',
};

export function Button({ variant = 'primary', size = 'md', loading = false, className = '', children, disabled, ...props }) {
  const sizes = { sm: 'h-10 px-4 text-sm', md: 'h-12 px-6 text-[15px]', lg: 'h-14 px-7 text-base' };
  return (
    <button
      type="button"
      disabled={disabled || loading}
      className={`inline-flex items-center justify-center gap-2 rounded-xl font-semibold transition active:scale-[0.98] disabled:opacity-60 disabled:active:scale-100 ${sizes[size]} ${BUTTON[variant]} ${className}`}
      {...props}
    >
      {loading ? <LoaderCircle className="size-5 animate-spin" aria-hidden="true" /> : null}
      {children}
    </button>
  );
}

export function IconButton({ label, className = '', children, badge, ...props }) {
  return (
    <button
      type="button"
      aria-label={label}
      title={label}
      className={`relative inline-flex size-11 shrink-0 items-center justify-center rounded-full bg-white text-ink ring-1 ring-line transition hover:text-brand-700 hover:ring-brand-200 active:scale-95 ${className}`}
      {...props}
    >
      {children}
      {badge ? (
        <span className="absolute -right-0.5 -top-0.5 grid min-w-5 place-items-center rounded-full bg-accent px-1 text-[11px] font-bold leading-5 text-white ring-2 ring-white">
          {badge > 99 ? '99+' : badge}
        </span>
      ) : null}
    </button>
  );
}

export function Stepper({ value, onChange, min = 1, max = 99, size = 'md', label = 'Quantity' }) {
  if (size === 'sm') {
    const box = 'grid size-7 place-items-center rounded-md border border-line text-ink transition hover:border-brand-300 hover:text-brand-700 disabled:opacity-35';
    return (
      <div className="inline-flex items-center gap-3" role="group" aria-label={label}>
        <button type="button" aria-label="Decrease" disabled={value <= min} onClick={() => onChange(value - 1)} className={box}>
          <Minus className="size-3.5" aria-hidden="true" />
        </button>
        <span className="min-w-4 text-center text-sm font-semibold tabular-nums" aria-live="polite">
          {value}
        </span>
        <button type="button" aria-label="Increase" disabled={value >= max} onClick={() => onChange(value + 1)} className={box}>
          <Plus className="size-3.5" aria-hidden="true" />
        </button>
      </div>
    );
  }
  const s = 'h-12 w-[124px]';
  return (
    <div className={`inline-flex items-center justify-between rounded-xl bg-white px-1 ring-1 ring-line ${s}`} role="group" aria-label={label}>
      <button type="button" aria-label="Decrease" disabled={value <= min} onClick={() => onChange(value - 1)} className="grid size-9 place-items-center rounded-lg text-ink transition hover:bg-sand disabled:opacity-35">
        <Minus className="size-4" aria-hidden="true" />
      </button>
      <span className="min-w-6 text-center text-sm font-semibold tabular-nums" aria-live="polite">
        {value}
      </span>
      <button type="button" aria-label="Increase" disabled={value >= max} onClick={() => onChange(value + 1)} className="grid size-9 place-items-center rounded-lg text-ink transition hover:bg-sand disabled:opacity-35">
        <Plus className="size-4" aria-hidden="true" />
      </button>
    </div>
  );
}

export function Field({ label, error, hint, icon: Icon, type = 'text', className = '', inputClassName = '', textarea = false, ...props }) {
  const id = useId();
  const [shown, setShown] = useState(false);
  const isPassword = type === 'password';
  const Input = textarea ? 'textarea' : 'input';
  return (
    <div className={className}>
      <label htmlFor={id} className="mb-1.5 block text-sm font-semibold text-ink">
        {label}
      </label>
      <div className="relative">
        {Icon ? <Icon className="pointer-events-none absolute left-4 top-1/2 size-[18px] -translate-y-1/2 text-muted" aria-hidden="true" /> : null}
        <Input
          id={id}
          type={isPassword && shown ? 'text' : type}
          aria-invalid={error ? 'true' : undefined}
          aria-describedby={error ? `${id}-error` : hint ? `${id}-hint` : undefined}
          className={`w-full rounded-xl border bg-white px-4 text-[15px] text-ink placeholder:text-muted/70 transition focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100 ${textarea ? 'min-h-28 py-3' : 'h-12'} ${Icon ? 'pl-11' : ''} ${isPassword ? 'pr-12' : ''} ${error ? 'border-red-400' : 'border-line'} ${inputClassName}`}
          {...props}
        />
        {isPassword ? (
          <button type="button" onClick={() => setShown((v) => !v)} aria-label={shown ? 'Hide password' : 'Show password'} className="absolute inset-y-0 right-1 grid w-11 place-items-center text-muted hover:text-ink">
            {shown ? <EyeOff className="size-[18px]" aria-hidden="true" /> : <Eye className="size-[18px]" aria-hidden="true" />}
          </button>
        ) : null}
      </div>
      {error ? (
        <p id={`${id}-error`} className="mt-1.5 text-sm text-red-600">
          {error}
        </p>
      ) : hint ? (
        <p id={`${id}-hint`} className="mt-1.5 text-xs text-muted">
          {hint}
        </p>
      ) : null}
    </div>
  );
}

export function Price({ value, list, className = '', size = 'md', prefix = '' }) {
  const sizes = { sm: 'text-[15px]', md: 'text-lg', lg: 'text-[24px] md:text-[28px]' };
  return (
    <span className={`inline-flex flex-wrap items-baseline gap-x-2 ${className}`}>
      <span className={`font-bold text-brand-700 tabular-nums ${sizes[size]}`}>
        {prefix ? <span className="text-xs font-medium text-muted">{prefix}</span> : null}
        {money(value)}
      </span>
      {list && list > value + 0.004 ? <span className="text-sm text-muted line-through tabular-nums"><span className="sr-only">Was </span>{money(list)}</span> : null}
    </span>
  );
}

export function Spinner({ label = 'Loading' }) {
  return (
    <div className="grid place-items-center py-16" role="status">
      <LoaderCircle className="size-8 animate-spin text-brand-600" aria-hidden="true" />
      <span className="sr-only">{label}</span>
    </div>
  );
}

export function EmptyState({ icon: Icon = ShoppingBag, title, message, action }) {
  return (
    <div className="mx-auto flex max-w-sm flex-col items-center px-6 py-16 text-center anim-fade-up">
      <div className="grid size-20 place-items-center rounded-full bg-brand-50 text-brand-600">
        <Icon className="size-9" strokeWidth={1.6} aria-hidden="true" />
      </div>
      <h2 className="mt-5 text-lg font-bold">{title}</h2>
      {message ? <p className="mt-1.5 text-[15px] leading-relaxed text-muted">{message}</p> : null}
      {action ? <div className="mt-6">{action}</div> : null}
    </div>
  );
}

export function SectionHeader({ title, action, onAction, id }) {
  return (
    <div className="mb-4 flex items-end justify-between gap-4">
      <h2 id={id} className="text-lg font-bold tracking-tight md:text-2xl">
        {title}
      </h2>
      {action ? (
        <button type="button" onClick={onAction} className="shrink-0 text-sm font-semibold text-brand-700 hover:text-brand-900">
          {action}
        </button>
      ) : null}
    </div>
  );
}

/** Title bar on phones (back, title, cart); desktop uses the site header. */
export function PageBar({ title, subtitle, fallback = 'home', right, showCart = true }) {
  const { cartCount } = useShop();
  return (
    <div className="sticky top-0 z-30 bg-white/95 px-3 pb-2 pt-[max(env(safe-area-inset-top),10px)] backdrop-blur md:hidden">
      <div className="flex items-center gap-2">
        <IconButton label="Back" onClick={() => back(fallback)} className="bg-transparent! ring-0!">
          <ArrowLeft className="size-[22px]" aria-hidden="true" />
        </IconButton>
        <div className="min-w-0 flex-1 text-center">
          <h1 className="truncate text-[18px] font-bold">{title}</h1>
          {subtitle ? <p className="truncate text-xs text-muted">{subtitle}</p> : null}
        </div>
        {right ?? (showCart ? <CartButton count={cartCount} /> : <span className="size-11" aria-hidden="true" />)}
      </div>
    </div>
  );
}

export function CartButton({ count }) {
  return (
    <a href="#cart" aria-label={`Cart, ${count} items`} className="relative inline-flex size-11 shrink-0 items-center justify-center rounded-full bg-white text-ink ring-1 ring-line transition hover:text-brand-700 active:scale-95">
      <ShoppingBag className="size-5" aria-hidden="true" />
      {count ? (
        <span className="absolute -right-0.5 -top-0.5 grid min-w-5 place-items-center rounded-full bg-accent px-1 text-[11px] font-bold leading-5 text-white ring-2 ring-white">{count > 99 ? '99+' : count}</span>
      ) : null}
    </a>
  );
}

/** Page heading on desktop, hidden on phones where PageBar shows the title. */
export function PageTitle({ title, subtitle, children }) {
  return (
    <div className="hidden items-end justify-between gap-6 pb-6 pt-10 md:flex">
      <div>
        <h1 className="text-3xl font-bold tracking-tight">{title}</h1>
        {subtitle ? <p className="mt-1.5 text-muted">{subtitle}</p> : null}
      </div>
      {children}
    </div>
  );
}
