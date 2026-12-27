import { useState } from 'react';
import { ArrowLeft, LockKeyhole, Mail, MailCheck, Phone, ShieldCheck, UserRound } from 'lucide-react';
import { banners } from '../lib/demoImages';
import { Button, Field } from '../components/ui';
import { api, assets } from '../lib/api';
import { back, go } from '../lib/route';
import { useShop } from '../lib/shop';
import { brand, SHOP_KEY } from '../lib/brand';
import { NewsCheckbox } from '../../shared/Deals';
import { WelcomePoints } from '../../shared/Points';
import { ReferralField, forgetReferral, savedReferral } from '../../shared/Referral';
import { ShopLogo } from '../../shared/ShopLogo';
import { money } from '../lib/format';

const COPY = {
  login: { title: <>Welcome Back <span aria-hidden="true">👋</span></>, subtitle: 'Sign in to check out faster, follow your orders and keep your wishlist.' },
  register: { title: 'Create Account', subtitle: brand.register },
  forgot: { title: 'Forgot Password?', subtitle: 'Enter your email and we’ll send you a link to choose a new one.' },
  reset: { title: 'New Password', subtitle: 'Use at least 10 characters with letters and numbers.' },
};

function AuthForm({ mode, query }) {
  if (mode === 'login') return <LoginForm next={query.next} />;
  if (mode === 'register') return <RegisterForm next={query.next} />;
  if (mode === 'forgot') return <ForgotForm />;
  return <ResetForm token={query.token} email={query.email} />;
}

export function AuthPage(props) {
  return brand.auth ? <ShelfAuth {...props} /> : <PhotoAuth {...props} />;
}

// ANA Shop: the form on a plain page, next to a wall of shop goods.
function ShelfAuth({ mode, query }) {
  const copy = brand.auth[mode];
  const shelf = brand.auth.shelf;

  return (
    <div className="min-h-dvh bg-white md:grid md:min-h-[calc(100dvh-5rem)] md:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
      {/* Phones: the same blue panel as on desktop, as a short banner */}
      <div className="p-3 pt-[max(env(safe-area-inset-top),12px)] md:hidden">
        <div className="overflow-hidden rounded-3xl bg-brand-800">
          <div className="flex items-center justify-between px-4 pt-4">
            <button type="button" onClick={() => back('home')} aria-label="Back" className="grid size-11 place-items-center rounded-full bg-white/15 text-white transition active:bg-white/25">
              <ArrowLeft className="size-5" aria-hidden="true" />
            </button>
            <LogoBadge />
          </div>
          <p className="px-5 pt-3 text-[clamp(22px,6.7vw,30px)] font-bold leading-[1.15] tracking-tight text-white">
            {copy.panel.map((line) => (
              <span key={line} className="block">{line}</span>
            ))}
          </p>
          <div className="mt-4 grid h-20 grid-cols-3 gap-2.5 px-5" aria-hidden="true">
            {[shelf[0][0], shelf[1][1], shelf[2][0]].map((src, i) => (
              <img key={src} src={src} alt="" className={`h-28 w-full rounded-2xl object-cover ${['', 'mt-4', 'mt-2'][i]}`} />
            ))}
          </div>
        </div>
      </div>

      <div className="px-5 pb-12 pt-5 md:flex md:flex-col md:justify-center md:px-10 md:py-14 lg:px-16">
        <div className="mx-auto w-full max-w-[400px]">
          <h1 className="text-[22px] font-bold leading-tight tracking-tight md:text-[30px] lg:text-[34px]">{copy.title}</h1>
          <p className="mt-1 text-[14px] leading-relaxed text-muted md:mt-2 md:text-[15px]">{copy.subtitle}</p>
          <div className="mt-5 md:mt-7">
            <AuthForm mode={mode} query={query} />
          </div>
        </div>
      </div>

      <div className="hidden pb-6 pr-6 pt-2 md:block">
        <div className="sticky top-24 flex h-[calc(100dvh-7.5rem)] min-h-[520px] flex-col overflow-hidden rounded-[28px] bg-brand-800">
          <p className="px-8 pb-8 pt-9 text-[28px] font-bold leading-[1.15] tracking-tight text-white lg:px-11 lg:pb-10 lg:pt-11 lg:text-[42px]">
            {copy.panel.map((line) => (
              <span key={line} className="block">{line}</span>
            ))}
          </p>
          <div className="grid min-h-0 flex-1 grid-cols-2 gap-3 lg:grid-cols-3 px-8 lg:gap-4 lg:px-11" aria-hidden="true">
            {shelf.map((column, i) => (
              <div key={column[0]} className={`h-[calc(100%+1.5rem)] flex-col gap-3 lg:gap-4 ${['flex', 'flex pt-12', 'hidden pt-5 lg:flex'][i]}`}>
                {column.map((src) => (
                  <img key={src} src={src} alt="" className="aspect-square w-full shrink-0 grow rounded-2xl object-cover" />
                ))}
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}

/** On a photo or the brand colour the logo needs its own white background. */
function LogoBadge() {
  return (
    <a href="#home" aria-label={`${brand.name} home`} className="flex h-15 items-center rounded-2xl bg-white px-3 shadow-sm">
      {assets.ownLogo ? <img src={assets.logo} alt="" className="h-12 w-auto max-w-40 object-contain" /> : <ShopLogo shop={SHOP_KEY} size="h-12" />}
    </a>
  );
}

function PhotoAuth({ mode, query }) {
  const { shop } = useShop();
  const copy = COPY[mode];
  const next = query.next ? `?next=${query.next}` : '';
  const tabs = mode === 'login' || mode === 'register';

  return (
    <div className="min-h-dvh bg-white md:grid md:min-h-[calc(100dvh-5rem)] md:grid-cols-2 md:bg-cream">
      {/* Photo: top of the screen on phones, the left half on desktop */}
      <div className="relative h-[34vh] min-h-[230px] overflow-hidden bg-brand-800 md:h-auto">
        <img src={mode === 'register' ? banners.second : banners.main} alt="" className="absolute inset-0 h-full w-full object-cover object-center" />
        <div className="absolute inset-0 bg-gradient-to-b from-night-900/50 via-night-900/30 to-night-900/80 md:from-night-900/60 md:to-transparent" aria-hidden="true" />
        <div className="absolute inset-x-0 top-0 flex items-center justify-between px-5 pt-[max(env(safe-area-inset-top),14px)] md:hidden">
          <button type="button" onClick={() => back('home')} aria-label="Back" className="grid size-11 place-items-center rounded-full bg-white text-ink shadow-sm">
            <ArrowLeft className="size-5" aria-hidden="true" />
          </button>
          <LogoBadge />
        </div>
        <div className="absolute bottom-12 left-5 right-5 text-white md:bottom-auto md:left-14 md:right-14 md:top-14 lg:left-16 lg:top-16">
          <p className="text-[13px] font-medium text-white/90 md:text-sm md:uppercase md:tracking-[0.14em]">{shop?.name ?? brand.name}</p>
          <p className="mt-1 text-[22px] font-bold leading-tight tracking-tight md:mt-4 md:max-w-md md:text-5xl">Make Your Home Beautiful</p>
        </div>
      </div>

      {/* Form sheet */}
      <div className="relative -mt-7 rounded-t-[28px] bg-white px-5 pb-10 pt-6 md:mt-0 md:flex md:flex-col md:justify-center md:rounded-none md:bg-cream md:px-12 md:py-16 lg:px-20">
        <div className="mx-auto w-full max-w-md md:rounded-[28px] md:bg-white md:p-9 md:shadow-card md:ring-1 md:ring-line/60">
          {tabs ? (
            <div className="grid grid-cols-2 rounded-xl bg-sand p-1" role="tablist" aria-label="Account">
              {[
                ['login', 'Sign In'],
                ['register', 'Sign Up'],
              ].map(([key, label]) => (
                <a key={key} href={`#${key}${next}`} role="tab" aria-selected={mode === key} className={`grid h-10 place-items-center rounded-lg text-sm font-semibold transition ${mode === key ? 'bg-white text-ink shadow-sm' : 'text-muted hover:text-ink'}`}>
                  {label}
                </a>
              ))}
            </div>
          ) : null}
          <h1 className={`${tabs ? 'mt-6' : ''} text-[24px] font-bold leading-tight tracking-tight`}>{copy.title}</h1>
          <p className="mt-1.5 text-[14px] leading-relaxed text-muted">{copy.subtitle}</p>
          <div className="mt-6">
            <AuthForm mode={mode} query={query} />
          </div>
        </div>
      </div>
    </div>
  );
}

function useForm(initial) {
  const [values, setValues] = useState(initial);
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState(null);
  const bind = (name) => ({
    name,
    value: values[name],
    onChange: (e) => setValues((v) => ({ ...v, [name]: e.target.value })),
    error: errors[name],
  });
  const run = async (task) => {
    setBusy(true);
    setErrors({});
    setMessage(null);
    try {
      await task(values);
    } catch (error) {
      setErrors(error.errors ?? {});
      if (!Object.keys(error.errors ?? {}).length) setMessage(error.message);
    } finally {
      setBusy(false);
    }
  };
  const set = (name) => (value) => setValues((v) => ({ ...v, [name]: value }));
  return { values, bind, set, busy, run, message, setMessage };
}

function FormError({ message }) {
  return message ? (
    <p role="alert" className="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">
      {message}
    </p>
  ) : null;
}

const destination = (next) => (['checkout', 'wishlist', 'cart'].includes(next) ? next : 'account');
// After signing in, go where the shopper was heading; "review" reopens the review form on the home page,
// "review-12" on product 12's page.
const goNext = (next) => {
  const product = /^review-(\d+)$/.exec(next ?? '')?.[1];
  if (product) return go('product', product, { review: '1' });
  const order = /^order-(\d+)$/.exec(next ?? '')?.[1];
  if (order) return go('order', order);
  return next === 'review' ? go('home', null, { review: '1' }) : go(destination(next));
};

function LoginForm({ next }) {
  const { login, shop, cartCount } = useShop();
  const form = useForm({ email: '', password: '' });
  const submit = (e) => {
    e.preventDefault();
    form.run(async (v) => {
      await login(v.email, v.password);
      goNext(next);
    });
  };
  return (
    <form onSubmit={submit} className="space-y-4" noValidate>
      <FormError message={form.message} />
      <Field label="Email" icon={Mail} type="email" autoComplete="email" inputMode="email" placeholder="you@example.com" required {...form.bind('email')} />
      <Field label="Password" icon={LockKeyhole} type="password" autoComplete="current-password" placeholder="Your password" required {...form.bind('password')} />
      <div className="text-right">
        <a href="#forgot" className="text-sm font-semibold text-brand-700 hover:text-brand-900">Forgot password?</a>
      </div>
      <Button type="submit" size="lg" className="w-full" loading={form.busy}>{brand.auth?.login.submit ?? 'Sign In'}</Button>
      {next === 'checkout' && cartCount > 0 && shop?.guestPaymentMethods?.length ? <Button variant="outline" size="lg" className="w-full" onClick={() => go('checkout')}>Check out as a guest</Button> : null}
      <p className="pt-1 text-center text-[14px] text-muted">
        {brand.auth ? `New to ${brand.name}?` : 'Don’t have an account?'}{' '}
        <a href={`#register${next ? `?next=${next}` : ''}`} className="font-semibold text-brand-700 hover:text-brand-900">{brand.auth ? 'Create an account' : 'Sign Up'}</a>
      </p>
    </form>
  );
}

function RegisterForm({ next }) {
  const { register, shop } = useShop();
  const form = useForm({ name: '', email: '', phone: '', password: '', password_confirmation: '', news: false, referral: savedReferral() });
  const submit = (e) => {
    e.preventDefault();
    form.run(async (v) => {
      await register(v);
      forgetReferral();
      goNext(next);
    });
  };
  return (
    <form onSubmit={submit} className="space-y-4" noValidate>
      <FormError message={form.message} />
      <WelcomePoints rules={shop?.points} money={money} />
      <Field label="Full name" icon={UserRound} autoComplete="name" placeholder="Alex Lee" required {...form.bind('name')} />
      <Field label="Email" icon={Mail} type="email" autoComplete="email" inputMode="email" placeholder="you@example.com" required {...form.bind('email')} />
      <Field label="Mobile number" icon={Phone} type="tel" autoComplete="tel" inputMode="tel" placeholder="04xx xxx xxx" required {...form.bind('phone')} />
      <Field label="Password" icon={LockKeyhole} type="password" autoComplete="new-password" placeholder="At least 10 characters" hint="Use letters and numbers." required {...form.bind('password')} />
      <Field label="Confirm password" icon={LockKeyhole} type="password" autoComplete="new-password" placeholder="Type it again" required {...form.bind('password_confirmation')} />
      {shop?.referrals ? <ReferralField value={form.values.referral} onChange={form.set('referral')} error={form.bind('referral').error} /> : null}
      <NewsCheckbox checked={form.values.news} onChange={form.set('news')} />
      <Button type="submit" size="lg" className="w-full" loading={form.busy}>{brand.auth?.register.submit ?? 'Create Account'}</Button>
      <p className="flex items-center justify-center gap-1.5 text-[13px] text-muted">
        <ShieldCheck className="size-4" aria-hidden="true" /> Your details stay private
      </p>
      <p className="text-center text-[14px] text-muted">
        Already have an account?{' '}
        <a href={`#login${next ? `?next=${next}` : ''}`} className="font-semibold text-brand-700 hover:text-brand-900">{brand.auth ? 'Sign in' : 'Sign In'}</a>
      </p>
    </form>
  );
}

function ForgotForm() {
  const form = useForm({ email: '' });
  const [sent, setSent] = useState(false);
  const submit = (e) => {
    e.preventDefault();
    form.run(async (v) => {
      await api('/password/forgot', { body: v });
      setSent(true);
    });
  };
  if (sent) {
    return (
      <div className="rounded-2xl bg-cream p-6 ring-1 ring-line anim-fade-up">
        <MailCheck className="size-8 text-leaf" aria-hidden="true" />
        <p className="mt-3 font-semibold">Check your inbox</p>
        <p className="mt-1 text-sm text-muted">If {form.values.email} has an account with us, a reset link is on its way. It works for 60 minutes.</p>
        <a href="#login" className="mt-5 inline-block text-sm font-semibold text-brand-700">Back to sign in</a>
      </div>
    );
  }
  return (
    <form onSubmit={submit} className="space-y-4" noValidate>
      <FormError message={form.message} />
      <Field label="Email" icon={Mail} type="email" autoComplete="email" inputMode="email" placeholder="you@example.com" required {...form.bind('email')} />
      <Button type="submit" size="lg" className="w-full" loading={form.busy}>Send reset link</Button>
      <p className="text-center">
        <a href="#login" className="text-sm font-semibold text-brand-700">Back to sign in</a>
      </p>
    </form>
  );
}

function ResetForm({ token, email }) {
  const { notify } = useShop();
  const form = useForm({ email: email ?? '', password: '', password_confirmation: '' });
  if (!token) {
    return <FormError message="This reset link is incomplete. Ask for a new one from the sign-in page." />;
  }
  const submit = (e) => {
    e.preventDefault();
    form.run(async (v) => {
      await api('/password/reset', { body: { ...v, token } });
      notify({ kind: 'success', title: 'Password changed', message: 'Sign in with your new password.' });
      go('login');
    });
  };
  return (
    <form onSubmit={submit} className="space-y-4" noValidate>
      <FormError message={form.message} />
      <Field label="Email" icon={Mail} type="email" autoComplete="email" required {...form.bind('email')} />
      <Field label="New password" icon={LockKeyhole} type="password" autoComplete="new-password" required {...form.bind('password')} />
      <Field label="Confirm new password" icon={LockKeyhole} type="password" autoComplete="new-password" required {...form.bind('password_confirmation')} />
      <Button type="submit" size="lg" className="w-full" loading={form.busy}>Save new password</Button>
    </form>
  );
}
