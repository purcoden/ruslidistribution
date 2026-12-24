import { useState } from 'react';
import { CircleCheck, Mail, MapPin, Phone } from 'lucide-react';
import { Button, Field, PageBar } from '../components/ui';
import { api } from '../lib/api';
import { useShop } from '../lib/shop';
import { brand } from '../lib/brand';

/** With project set (from the home page), the form asks for a quote and offers a business name. */
export function ContactPage({ project = false }) {
  const { shop, customer } = useShop();
  const [values, setValues] = useState({ fullName: customer?.name ?? '', email: customer?.email ?? '', phone: customer?.phone ?? '', businessName: '', notes: project ? brand.project.message : '' });
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState(null);
  const bind = (name) => ({ value: values[name], onChange: (e) => setValues((v) => ({ ...v, [name]: e.target.value })), error: errors[name] });

  const submit = async (e) => {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    try {
      const result = await api('/enquiry', { body: values });
      setSent(result.message);
    } catch (error) {
      setErrors(Object.keys(error.errors ?? {}).length ? error.errors : { form: error.message });
    } finally {
      setBusy(false);
    }
  };

  const cards = [
    shop?.phone && { icon: Phone, label: 'Call us', value: shop.phone, href: `tel:${shop.phone.replace(/[^+\d]/g, '')}` },
    shop?.email && { icon: Mail, label: 'Email', value: shop.email, href: `mailto:${shop.email}` },
    shop?.address && { icon: MapPin, label: 'Visit our store', value: shop.address, href: `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(shop.address)}` },
  ].filter(Boolean);

  return (
    <div className="pb-12">
      <PageBar title="Contact" />
      <div className="mx-auto max-w-6xl px-4 md:px-6">
        <div className="hidden pb-8 pt-10 md:block">
          <p className="text-sm font-semibold text-brand-700">Contact</p>
          <h1 className="mt-1 text-4xl font-bold tracking-tight">We’d love to help</h1>
          <p className="mt-2 max-w-xl text-muted">{project ? brand.project.contactText : brand.contactText}</p>
        </div>
        <div className="mt-4 grid grid-cols-[minmax(0,1fr)] gap-5 md:mt-0 lg:grid-cols-[380px_1fr] lg:items-start">
          <ul className={`space-y-3 ${project ? 'max-lg:order-last' : ''}`}>
            {cards.map(({ icon: Icon, label, value, href }) => (
              <li key={label}>
                <a href={href} target={href.startsWith('http') ? '_blank' : undefined} rel="noopener" className="group flex items-start gap-4 rounded-[24px] bg-white p-5 ring-1 ring-line/70 transition hover:-translate-y-0.5 hover:ring-brand-300">
                  <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-brand-50 text-brand-700 transition group-hover:bg-brand-700 group-hover:text-white">
                    <Icon className="size-5" aria-hidden="true" />
                  </span>
                  <span className="min-w-0">
                    <span className="block text-sm text-muted">{label}</span>
                    <span className="block break-words font-semibold">{value}</span>
                  </span>
                </a>
              </li>
            ))}
          </ul>

          <section aria-labelledby="message-title" className="rounded-[28px] bg-white p-5 ring-1 ring-line/70 md:p-8">
            <h2 id="message-title" className="text-xl font-bold">{project ? 'Ask for a quote' : 'Send a message'}</h2>
            {project && !sent ? <p className="mt-1 text-sm text-muted md:hidden">{brand.project.contactText}</p> : null}
            {sent ? (
              <div className="mt-6 flex items-start gap-3 rounded-2xl bg-[#EEF3E8] p-5 text-leaf anim-fade-up" role="status">
                <CircleCheck className="size-6 shrink-0" aria-hidden="true" />
                <div>
                  <p className="font-semibold text-ink">Message sent</p>
                  <p className="text-sm text-ink/70">{sent}</p>
                </div>
              </div>
            ) : (
              <form onSubmit={submit} className="mt-5 grid gap-4 sm:grid-cols-2" noValidate>
                {errors.form ? <p role="alert" className="rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700 sm:col-span-2">{errors.form}</p> : null}
                <Field className={project ? '' : 'sm:col-span-2'} label="Your name" autoComplete="name" {...bind('fullName')} />
                {project ? <Field label="Business (optional)" autoComplete="organization" maxLength={160} {...bind('businessName')} /> : null}
                <Field label="Email" type="email" autoComplete="email" {...bind('email')} />
                <Field label="Phone" type="tel" autoComplete="tel" {...bind('phone')} />
                <Field className="sm:col-span-2" label={project ? 'What do you need?' : 'How can we help?'} textarea rows={project ? 6 : 4} maxLength={1000} placeholder={brand.contactHint} {...bind('notes')} />
                <div className="sm:col-span-2">
                  <Button type="submit" loading={busy} className="w-full sm:w-auto">Send message</Button>
                </div>
              </form>
            )}
          </section>
        </div>
      </div>
    </div>
  );
}
