import { useState } from 'react';
import { ArrowLeft, MailCheck } from 'lucide-react';
import { banners } from '../lib/demoImages';
import { Button, Field } from '../components/ui';
import { api, assets } from '../lib/api';
import { back, go } from '../lib/route';
import { useShop } from '../lib/shop';

const COPY = {
  login: { title: 'Welcome back', subtitle: 'Sign in to check out faster, follow your orders and keep your wishlist.' },
  register: { title: 'Create your account', subtitle: 'It takes a minute. You can shop straight away.' },
  forgot: { title: 'Forgot your password?', subtitle: 'Enter your email and we’ll send you a link to choose a new one.' },
  reset: { title: 'Choose a new password', subtitle: 'Use at least 10 characters with letters and numbers.' },
};

export function AuthPage({ mode, query }) {
  const { shop } = useShop();
  const copy = COPY[mode];
  return (
    <div className="min-h-[calc(100dvh-5rem)] md:grid md:grid-cols-2">
      <div className="relative hidden overflow-hidden bg-brand-800 p-12 text-white md:flex md:flex-col lg:p-16">
        <img src={banners.armchair} alt="" className="absolute inset-0 h-full w-full object-cover object-[70%_50%]" />
        <div className="absolute inset-0 bg-gradient-to-b from-black/35 via-black/5 to-transparent" aria-hidden="true" />
        <div className="relative">
          <p className="text-sm font-semibold uppercase tracking-[0.14em] text-white/80">{shop?.name ?? 'ANA Furniture'}</p>
          <p className="mt-4 max-w-md text-4xl font-bold leading-tight tracking-tight lg:text-5xl">Furniture that makes a house feel like home.</p>
        </div>
      </div>
      <div className="flex flex-col px-5 pb-12 pt-[max(env(safe-area-inset-top),16px)] md:justify-center md:px-12 md:py-16 lg:px-20">
        <div className="md:hidden">
          <button type="button" onClick={() => back('home')} aria-label="Back" className="grid size-11 place-items-center rounded-full bg-white ring-1 ring-line">
            <ArrowLeft className="size-5" aria-hidden="true" />
          </button>
        </div>
        <div className="mx-auto mt-6 w-full max-w-md md:mt-0">
          <img src={assets.logo} alt="" className="h-20 w-auto rounded-2xl shadow-sm" />
          <h1 className="mt-6 text-[28px] font-bold leading-tight tracking-tight">{copy.title}</h1>
          <p className="mt-2 text-[15px] text-muted">{copy.subtitle}</p>
          <div className="mt-8">
            {mode === 'login' ? <LoginForm next={query.next} /> : null}
            {mode === 'register' ? <RegisterForm next={query.next} /> : null}
            {mode === 'forgot' ? <ForgotForm /> : null}
            {mode === 'reset' ? <ResetForm token={query.token} email={query.email} /> : null}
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
  return { values, bind, busy, run, message, setMessage };
}

function FormError({ message }) {
  return message ? (
    <p role="alert" className="rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700">
      {message}
    </p>
  ) : null;
}

const destination = (next) => (['checkout', 'wishlist', 'cart'].includes(next) ? next : 'account');

function LoginForm({ next }) {
  const { login } = useShop();
  const form = useForm({ email: '', password: '' });
  const submit = (e) => {
    e.preventDefault();
    form.run(async (v) => {
      await login(v.email, v.password);
      go(destination(next));
    });
  };
  return (
    <form onSubmit={submit} className="space-y-4" noValidate>
      <FormError message={form.message} />
      <Field label="Email" type="email" autoComplete="email" inputMode="email" required {...form.bind('email')} />
      <Field label="Password" type="password" autoComplete="current-password" required {...form.bind('password')} />
      <div className="text-right">
        <a href="#forgot" className="text-sm font-semibold text-brand-700 hover:text-brand-900">Forgot password?</a>
      </div>
      <Button type="submit" size="lg" className="w-full" loading={form.busy}>Sign in</Button>
      <p className="pt-2 text-center text-[15px] text-muted">
        New here?{' '}
        <a href={`#register${next ? `?next=${next}` : ''}`} className="font-semibold text-brand-700 hover:text-brand-900">Create an account</a>
      </p>
    </form>
  );
}

function RegisterForm({ next }) {
  const { register } = useShop();
  const form = useForm({ name: '', email: '', phone: '', password: '', password_confirmation: '' });
  const submit = (e) => {
    e.preventDefault();
    form.run(async (v) => {
      await register(v);
      go(destination(next));
    });
  };
  return (
    <form onSubmit={submit} className="space-y-4" noValidate>
      <FormError message={form.message} />
      <Field label="Full name" autoComplete="name" required {...form.bind('name')} />
      <Field label="Email" type="email" autoComplete="email" inputMode="email" required {...form.bind('email')} />
      <Field label="Mobile number" type="tel" autoComplete="tel" inputMode="tel" placeholder="04xx xxx xxx" required hint="For delivery updates." {...form.bind('phone')} />
      <div className="grid gap-4 sm:grid-cols-2">
        <Field label="Password" type="password" autoComplete="new-password" required {...form.bind('password')} />
        <Field label="Confirm password" type="password" autoComplete="new-password" required {...form.bind('password_confirmation')} />
      </div>
      <p className="text-xs text-muted">At least 10 characters, with letters and numbers.</p>
      <Button type="submit" size="lg" className="w-full" loading={form.busy}>Create account</Button>
      <p className="pt-2 text-center text-[15px] text-muted">
        Already have an account?{' '}
        <a href={`#login${next ? `?next=${next}` : ''}`} className="font-semibold text-brand-700 hover:text-brand-900">Sign in</a>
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
      <div className="rounded-3xl bg-white p-6 ring-1 ring-line anim-fade-up">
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
      <Field label="Email" type="email" autoComplete="email" inputMode="email" required {...form.bind('email')} />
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
      <Field label="Email" type="email" autoComplete="email" required {...form.bind('email')} />
      <Field label="New password" type="password" autoComplete="new-password" required {...form.bind('password')} />
      <Field label="Confirm new password" type="password" autoComplete="new-password" required {...form.bind('password_confirmation')} />
      <Button type="submit" size="lg" className="w-full" loading={form.busy}>Save new password</Button>
    </form>
  );
}
