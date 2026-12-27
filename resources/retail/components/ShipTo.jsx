import { useEffect, useId, useState } from 'react';
import { MapPin, Pencil, Plus, Split, Trash2, User, Users } from 'lucide-react';
import { ProductImage } from './ProductImage';
import { Button, Field, Stepper } from './ui';
import { optionText } from '../lib/catalog';
import { plural } from '../lib/format';
import { MAX_STOPS, STATES } from '../../shared/useShipTo';

const SELECT = 'h-12 w-full rounded-xl border border-line bg-white px-3 text-[15px] focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100';

/** Recipient, contact and address. Used at checkout and for the address book. */
export function AddressFields({ values, errors = {}, onChange, instructions = true }) {
  const stateId = useId();
  const bind = (name) => ({ value: values[name], onChange: (e) => onChange({ [name]: e.target.value }), error: errors[name] });
  return (
    <div className="grid grid-cols-6 gap-3">
      <Field className="col-span-6" label="Recipient’s name" autoComplete="off" maxLength={120} {...bind('recipient')} />
      <Field className="col-span-6 sm:col-span-3" label="Phone" type="tel" autoComplete="off" maxLength={30} {...bind('phone')} />
      <Field className="col-span-6 sm:col-span-3" label="Email (optional)" type="email" autoComplete="off" maxLength={190} {...bind('email')} />
      <Field className="col-span-6" label="Street address" autoComplete="off" maxLength={190} {...bind('address')} />
      <Field className="col-span-6 sm:col-span-3" label="Suburb" autoComplete="off" maxLength={80} {...bind('suburb')} />
      <div className="col-span-3 sm:col-span-1">
        <label className="mb-1.5 block text-sm font-semibold" htmlFor={stateId}>State</label>
        <select id={stateId} value={values.state} onChange={(e) => onChange({ state: e.target.value })} className={SELECT}>
          {STATES.map((s) => <option key={s}>{s}</option>)}
        </select>
      </div>
      <Field className="col-span-3 sm:col-span-2" label="Postcode" inputMode="numeric" maxLength={4} autoComplete="off" {...bind('postcode')} />
      {instructions ? <Field className="col-span-6" label="Delivery instructions (optional)" placeholder="Gate code, where to leave it…" maxLength={255} {...bind('instructions')} /> : null}
    </div>
  );
}

function NewRecipient({ ship, stop }) {
  return (
    <div className="rounded-2xl bg-cream p-4">
      <AddressFields values={stop} errors={ship.errors[stop.key]} onChange={(patch) => ship.updateStop(stop.key, patch)} />
      <label className="mt-4 flex items-center gap-3 text-sm font-medium">
        <input type="checkbox" checked={stop.save} onChange={(e) => ship.updateStop(stop.key, { save: e.target.checked })} className="size-5 rounded accent-brand-700" />
        Save to my addresses
      </label>
    </div>
  );
}

function Choice({ active, onClick, title, tag, lines }) {
  return (
    <button type="button" role="radio" aria-checked={active} onClick={onClick} className={`flex w-full items-start gap-3 rounded-2xl p-4 text-left ring-2 transition ${active ? 'bg-brand-50 ring-brand-600' : 'bg-white ring-line hover:ring-brand-200'}`}>
      <span className={`mt-0.5 grid size-5 shrink-0 place-items-center rounded-full ring-2 ${active ? 'ring-brand-700' : 'ring-line'}`}>{active ? <span className="size-2.5 rounded-full bg-brand-700" /> : null}</span>
      <span className="min-w-0">
        <span className="block font-semibold">
          {title} {tag ? <span className="font-normal text-muted">· {tag}</span> : null}
        </span>
        {lines.filter(Boolean).map((line) => <span key={line} className="block break-words text-sm text-muted">{line}</span>)}
      </span>
    </button>
  );
}

function OneAddress({ ship }) {
  const [stop] = ship.stops;
  if (!ship.saved.length) return <NewRecipient ship={ship} stop={stop} />;
  return (
    <>
      <div className="space-y-2.5" role="radiogroup" aria-label="Deliver to">
        {ship.saved.map((a) => (
          <Choice key={a.id} active={stop.addressId === a.id} onClick={() => ship.updateStop(stop.key, { addressId: a.id })} title={a.recipient} tag={a.label !== a.recipient ? a.label : null} lines={[a.line, [a.phone, a.email].filter(Boolean).join(' · ')]} />
        ))}
        <Choice active={stop.addressId === null} onClick={() => ship.updateStop(stop.key, { addressId: null })} title="Someone else or another address" lines={['A gift, the office, a friend’s place']} />
      </div>
      {stop.addressId === null ? <div className="mt-3"><NewRecipient ship={ship} stop={stop} /></div> : null}
    </>
  );
}

function StopCard({ ship, stop, open, setOpen }) {
  const number = ship.indexOf(stop.key) + 1;
  const errors = ship.errors[stop.key] ?? {};
  const about = ship.describe(stop);
  const typed = stop.addressId === null;
  const count = ship.countAt(stop.key);
  return (
    <li className={`rounded-2xl p-4 ring-1 ${Object.keys(errors).length ? 'ring-red-300' : 'ring-line'}`}>
      <div className="flex items-start gap-3">
        <span className="grid size-7 shrink-0 place-items-center rounded-full bg-brand-700 text-xs font-bold text-white">{number}</span>
        <div className="min-w-0 flex-1">
          <p className="font-semibold">{about.title}</p>
          {about.line ? <p className="break-words text-sm text-muted">{about.line}</p> : null}
          {about.contact ? <p className="break-words text-sm text-muted">{about.contact}</p> : null}
          <p className={`mt-1 text-[13px] font-medium ${count ? 'text-brand-700' : 'text-muted'}`}>{count ? plural(count, 'item') : 'No items yet'}</p>
        </div>
        <div className="-mr-2 -mt-2 flex">
          <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} aria-label={`Edit address ${number}`} className="grid size-11 place-items-center rounded-full text-muted hover:bg-sand hover:text-ink">
            <Pencil className="size-[18px]" aria-hidden="true" />
          </button>
          {ship.stops.length > 1 ? (
            <button type="button" onClick={() => ship.removeStop(stop.key)} aria-label={`Remove address ${number}`} className="grid size-11 place-items-center rounded-full text-muted hover:bg-red-50 hover:text-red-600">
              <Trash2 className="size-[18px]" aria-hidden="true" />
            </button>
          ) : null}
        </div>
      </div>
      {open ? (
        <div className="mt-3 space-y-3">
          {ship.saved.length ? (
            <label className="block">
              <span className="mb-1.5 block text-sm font-semibold">Deliver to</span>
              <select value={stop.addressId ?? ''} onChange={(e) => ship.updateStop(stop.key, { addressId: e.target.value ? Number(e.target.value) : null })} className={SELECT}>
                {ship.saved.map((a) => <option key={a.id} value={a.id}>{a.recipient}, {a.line}</option>)}
                <option value="">Someone else…</option>
              </select>
            </label>
          ) : null}
          {typed ? <NewRecipient ship={ship} stop={stop} /> : null}
          <Button size="sm" variant="soft" onClick={() => setOpen(false)}>Done</Button>
        </div>
      ) : null}
      {errors.items ? <p role="alert" className="mt-3 text-sm text-red-600">{errors.items}</p> : null}
    </li>
  );
}

function Assign({ ship, cart }) {
  const name = (s, i) => {
    const about = ship.describe(s);
    return `${i + 1}. ${about.title}${about.line ? `, ${about.line}` : ''}`;
  };
  return (
    <ul className="divide-y divide-line rounded-2xl ring-1 ring-line">
      {cart.map((line) => {
        const own = ship.parcels[line.key];
        return (
          <li key={line.key} className="p-4">
            <div className="flex items-center gap-3">
              <div className="size-12 shrink-0 overflow-hidden rounded-xl bg-sand">
                <ProductImage src={line.product.images[0]} alt="" name={line.product.name} category={line.product.category} />
              </div>
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-semibold">{line.product.name}</p>
                <p className="truncate text-[13px] text-muted">{[optionText(line.variant.options), plural(line.quantity, 'item')].filter(Boolean).join(' · ')}</p>
              </div>
            </div>
            <div className="mt-3 space-y-2">
              {own.map((parcel, i) => (
                <div key={parcel.stop} className="flex items-center gap-2">
                  <select aria-label={`Address for ${line.product.name}${own.length > 1 ? `, part ${i + 1}` : ''}`} value={parcel.stop} onChange={(e) => ship.move(line.key, i, e.target.value)} className={`${SELECT} min-w-0 flex-1 text-sm!`}>
                    {ship.stops.map((s, n) => <option key={s.key} value={s.key}>{name(s, n)}</option>)}
                  </select>
                  {own.length > 1 ? (
                    <Stepper value={parcel.quantity} max={line.quantity - own.length + 1} onChange={(next) => ship.shift(line.key, i, next > parcel.quantity ? 1 : -1)} label={`Quantity for address ${ship.indexOf(parcel.stop) + 1}`} />
                  ) : null}
                </div>
              ))}
            </div>
            {ship.canSplit(line) ? (
              <button type="button" onClick={() => ship.splitLine(line)} className="mt-2 inline-flex min-h-9 items-center gap-2 text-sm font-semibold text-brand-700 hover:text-brand-900">
                <Split className="size-4" aria-hidden="true" /> {own.length > 1 ? 'Split to one more address' : 'Split between addresses'}
              </button>
            ) : null}
          </li>
        );
      })}
    </ul>
  );
}

export function ShipTo({ ship, cart, freeOver }) {
  const [open, setOpen] = useState({});
  const units = cart.reduce((sum, line) => sum + line.quantity, 0);
  // A new recipient starts open, and one with something missing opens again.
  const isOpen = (stop) => open[stop.key] ?? stop.addressId === null;
  useEffect(() => {
    const wrong = Object.entries(ship.errors).filter(([, e]) => Object.keys(e).some((field) => field !== 'items')).map(([key]) => [key, true]);
    if (wrong.length) setOpen((prev) => ({ ...prev, ...Object.fromEntries(wrong) }));
  }, [ship.errors]);

  return (
    <>
      {units > 1 ? (
        <div className="mb-4 grid grid-cols-2 gap-1 rounded-2xl bg-cream p-1" role="radiogroup" aria-label="How many addresses">
          {[
            [false, User, 'One address'],
            [true, Users, 'Several addresses'],
          ].map(([value, Icon, label]) => (
            <button key={label} type="button" role="radio" aria-checked={ship.several === value} onClick={() => ship.setSeveral(value)} className={`flex h-11 items-center justify-center gap-2 rounded-xl text-sm font-semibold transition ${ship.several === value ? 'bg-white text-ink shadow-sm ring-1 ring-line' : 'text-muted hover:text-ink'}`}>
              <Icon className="size-4 max-sm:hidden" aria-hidden="true" /> {label}
            </button>
          ))}
        </div>
      ) : null}

      {ship.several && units > 1 ? (
        <>
          <ul className="space-y-3" aria-label="Delivery addresses">
            {ship.stops.map((stop) => <StopCard key={stop.key} ship={ship} stop={stop} open={isOpen(stop)} setOpen={(value) => setOpen((prev) => ({ ...prev, [stop.key]: value }))} />)}
          </ul>
          {ship.stops.length < Math.min(MAX_STOPS, units) ? (
            <button type="button" onClick={ship.addStop} className="mt-3 inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-brand-700 hover:text-brand-900">
              <Plus className="size-4" aria-hidden="true" /> Add another address
            </button>
          ) : null}
          <h3 className="mb-3 mt-4 font-bold">Which item goes where?</h3>
          <Assign ship={ship} cart={cart} />
          <p className="mt-3 flex gap-2 text-[13px] text-muted">
            <MapPin className="mt-0.5 size-4 shrink-0" aria-hidden="true" /> Each address is its own delivery, with its own delivery fee and invoice.{freeOver ? ` Delivery is free to an address that gets ${freeOver} or more.` : ''}
          </p>
        </>
      ) : (
        <OneAddress ship={ship} />
      )}
    </>
  );
}

/** Items of a placed order under the person they go to. */
export function OrderDestinations({ order, money }) {
  return (
    <ul className="space-y-3">
      {order.destinations.map((to) => (
        <li key={to.id} className="rounded-2xl bg-white p-4 text-left text-sm ring-1 ring-line">
          <div className="flex items-start justify-between gap-3">
            <p className="font-semibold">{to.recipient}</p>
            {to.status ? <span className="shrink-0 rounded-full bg-cream px-2.5 py-0.5 text-[11px] font-semibold text-muted">{to.status}</span> : null}
          </div>
          <p className="text-muted">{to.line}</p>
          {to.phone || to.email ? <p className="break-words text-muted">{[to.phone, to.email].filter(Boolean).join(' · ')}</p> : null}
          <ul className="mt-2.5 space-y-1 border-t border-line pt-2.5">
            {order.items.filter((i) => i.destinationId === to.id).map((item) => (
              <li key={item.productId} className="flex justify-between gap-4">
                <span>{item.quantity} × {item.name}</span>
                <span className="font-semibold tabular-nums">{money(item.lineTotal)}</span>
              </li>
            ))}
          </ul>
        </li>
      ))}
    </ul>
  );
}
