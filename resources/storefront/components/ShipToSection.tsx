import React, { useEffect, useState } from 'react';
import { Minus, Pencil, Plus, Split, Trash2 } from 'lucide-react';
import { CartItem, Order, Product } from '../types/distributor';
import { formatCurrency, unitLabel } from '../utils/wholesale';
import { MAX_STOPS, ShipTo, STATES, Stop } from '../../shared/useShipTo';

const LABEL = 'block text-xs font-semibold text-[#102A1C] mb-1';
const INPUT = 'w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white';
const LINK = 'inline-flex items-center gap-1.5 min-h-9 text-xs font-semibold text-[#3D7B1B] hover:underline';

export interface ShipLine extends CartItem {
  key: string;
  product?: Product;
}

type TextField = 'recipient' | 'phone' | 'email' | 'address' | 'suburb' | 'postcode' | 'instructions';

const NewRecipient: React.FC<{ ship: ShipTo; stop: Stop }> = ({ ship, stop }) => {
  const errors = ship.errors[stop.key] ?? {};
  const field = (name: TextField, label: string, span: string, props: React.InputHTMLAttributes<HTMLInputElement> = {}) => {
    const id = `${stop.key}-${name}`;
    return (
      <div className={span}>
        <label htmlFor={id} className={LABEL}>{label}</label>
        <input
          id={id}
          autoComplete="off"
          value={stop[name]}
          onChange={(e) => ship.updateStop(stop.key, { [name]: e.target.value })}
          aria-invalid={errors[name] ? true : undefined}
          aria-describedby={errors[name] ? `${id}-error` : undefined}
          className={`${INPUT} ${errors[name] ? 'border-[#DC2626]!' : ''}`}
          {...props}
        />
        {errors[name] && <p id={`${id}-error`} className="text-xs text-[#DC2626] mt-1">{errors[name]}</p>}
      </div>
    );
  };

  return (
    <div className="rounded-2xl bg-[#FAF8F3] border border-[#EAE6DC] p-4">
      <div className="grid grid-cols-6 gap-3">
        {field('recipient', 'Recipient’s name', 'col-span-6', { maxLength: 120 })}
        {field('phone', 'Phone', 'col-span-6 sm:col-span-3', { type: 'tel', maxLength: 30 })}
        {field('email', 'Email (optional)', 'col-span-6 sm:col-span-3', { type: 'email', maxLength: 190 })}
        {field('address', 'Street address', 'col-span-6', { maxLength: 190 })}
        {field('suburb', 'Suburb', 'col-span-6 sm:col-span-3', { maxLength: 80 })}
        <div className="col-span-3 sm:col-span-1">
          <label htmlFor={`${stop.key}-state`} className={LABEL}>State</label>
          <select id={`${stop.key}-state`} value={stop.state} onChange={(e) => ship.updateStop(stop.key, { state: e.target.value })} className={`${INPUT} px-2!`}>
            {STATES.map((s) => <option key={s}>{s}</option>)}
          </select>
        </div>
        {field('postcode', 'Postcode', 'col-span-3 sm:col-span-2', { inputMode: 'numeric', maxLength: 4 })}
        {field('instructions', 'Delivery instructions (optional)', 'col-span-6', { maxLength: 255, placeholder: 'Loading dock, opening hours…' })}
      </div>
      <label className="mt-3 flex items-center gap-2.5 text-xs font-semibold text-[#102A1C]">
        <input type="checkbox" checked={stop.save} onChange={(e) => ship.updateStop(stop.key, { save: e.target.checked })} className="w-4 h-4 accent-[#3D7B1B]" />
        Save to my addresses
      </label>
    </div>
  );
};

const OneAddress: React.FC<{ ship: ShipTo }> = ({ ship }) => {
  const [stop] = ship.stops;
  if (!ship.saved.length) return <NewRecipient ship={ship} stop={stop} />;
  const options = [
    ...ship.saved.map((a) => ({ id: a.id as number | null, title: a.recipient, tag: a.label !== a.recipient ? a.label : '', lines: [a.line, [a.phone, a.email].filter(Boolean).join(' · ')] })),
    { id: null as number | null, title: 'Someone else or another address', tag: '', lines: ['Another branch, an event, a customer of yours'] },
  ];
  return (
    <div className="space-y-3">
      <fieldset className="space-y-2">
        <legend className="sr-only">Deliver to</legend>
        {options.map((o) => {
          const on = stop.addressId === o.id;
          return (
            <label key={o.id ?? 'new'} className={`p-3.5 rounded-2xl border flex items-start gap-3 cursor-pointer transition-colors ${on ? 'border-[#3D7B1B] bg-[#EFF7E5]' : 'border-[#EAE6DC] bg-white'}`}>
              <input type="radio" name="co-address" className="mt-1 accent-[#3D7B1B]" checked={on} onChange={() => ship.updateStop(stop.key, { addressId: o.id })} />
              <span className="min-w-0">
                <span className="block text-sm font-semibold text-[#102A1C]">
                  {o.title} {o.tag && <span className="font-normal text-[#73847A]">· {o.tag}</span>}
                </span>
                {o.lines.filter(Boolean).map((line) => <span key={line} className="block text-xs text-[#73847A] break-words">{line}</span>)}
              </span>
            </label>
          );
        })}
      </fieldset>
      {stop.addressId === null && <NewRecipient ship={ship} stop={stop} />}
    </div>
  );
};

const StopCard: React.FC<{ ship: ShipTo; stop: Stop; open: boolean; setOpen: (open: boolean) => void }> = ({ ship, stop, open, setOpen }) => {
  const number = ship.indexOf(stop.key) + 1;
  const errors = ship.errors[stop.key] ?? {};
  const about = ship.describe(stop);
  const count = ship.countAt(stop.key);
  const icon = 'w-10 h-10 rounded-full inline-flex items-center justify-center text-[#73847A]';
  return (
    <li className={`rounded-2xl border p-4 ${Object.keys(errors).length ? 'border-[#FCA5A5]' : 'border-[#EAE6DC]'}`}>
      <div className="flex items-start gap-3">
        <span className="w-7 h-7 rounded-full bg-[#0B3E1D] text-white text-xs font-bold inline-flex items-center justify-center shrink-0">{number}</span>
        <div className="min-w-0 flex-1 text-xs text-[#73847A]">
          <p className="text-sm font-semibold text-[#102A1C]">{about.title}</p>
          {about.line && <p className="mt-0.5 break-words">{about.line}</p>}
          {about.contact && <p className="mt-0.5 break-words">{about.contact}</p>}
          <p className={`mt-1 font-semibold ${count ? 'text-[#3D7B1B]' : ''}`}>{count ? `${count} ${count === 1 ? 'item' : 'items'}` : 'No items yet'}</p>
        </div>
        <div className="flex -mr-2 -mt-1.5">
          <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} aria-label={`Edit address ${number}`} className={`${icon} hover:bg-[#F2F5F0]`}>
            <Pencil className="w-4 h-4" aria-hidden="true" />
          </button>
          {ship.stops.length > 1 && (
            <button type="button" onClick={() => ship.removeStop(stop.key)} aria-label={`Remove address ${number}`} className={`${icon} hover:bg-[#FEF2F2] hover:text-[#DC2626]`}>
              <Trash2 className="w-4 h-4" aria-hidden="true" />
            </button>
          )}
        </div>
      </div>
      {open && (
        <div className="mt-3 space-y-3">
          {ship.saved.length > 0 && (
            <div>
              <label htmlFor={`${stop.key}-saved`} className={LABEL}>Deliver to</label>
              <select id={`${stop.key}-saved`} value={stop.addressId ?? ''} onChange={(e) => ship.updateStop(stop.key, { addressId: e.target.value ? Number(e.target.value) : null })} className={INPUT}>
                {ship.saved.map((a) => <option key={a.id} value={a.id}>{a.recipient}, {a.line}</option>)}
                <option value="">Someone else…</option>
              </select>
            </div>
          )}
          {stop.addressId === null && <NewRecipient ship={ship} stop={stop} />}
          <button type="button" onClick={() => setOpen(false)} className="px-5 py-2.5 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-xs font-semibold hover:bg-[#DDEBCB]">Done</button>
        </div>
      )}
      {errors.items && <p role="alert" className="text-xs text-[#DC2626] mt-2">{errors.items}</p>}
    </li>
  );
};

const Assign: React.FC<{ ship: ShipTo; lines: ShipLine[] }> = ({ ship, lines }) => (
  <ul className="rounded-2xl border border-[#EAE6DC] divide-y divide-[#EFECE4]">
    {lines.map((line) => {
      const own = ship.parcels[line.key];
      const name = line.product?.name ?? 'Item';
      const step = 'w-9 h-9 inline-flex items-center justify-center rounded-full text-[#102A1C] hover:bg-[#F2F5F0] disabled:opacity-35';
      return (
        <li key={line.key} className="p-4">
          <p className="text-sm font-semibold text-[#102A1C]">{name}</p>
          <p className="text-xs text-[#73847A] tabular-nums">{line.quantity} × {unitLabel(line.product, line.unit)}</p>
          <div className="mt-2.5 space-y-2">
            {own.map((parcel, i) => (
              <div key={parcel.stop} className="flex items-center gap-2">
                <select aria-label={`Address for ${name}${own.length > 1 ? `, part ${i + 1}` : ''}`} value={parcel.stop} onChange={(e) => ship.move(line.key, i, e.target.value)} className={`${INPUT} min-w-0 flex-1`}>
                  {ship.stops.map((s, n) => {
                    const about = ship.describe(s);
                    return <option key={s.key} value={s.key}>{n + 1}. {about.title}{about.line ? `, ${about.line}` : ''}</option>;
                  })}
                </select>
                {own.length > 1 && (
                  <div role="group" aria-label={`Quantity for address ${ship.indexOf(parcel.stop) + 1}`} className="inline-flex items-center rounded-full border border-[#D8E0D6] bg-white shrink-0">
                    <button type="button" aria-label="Decrease" disabled={parcel.quantity <= 1} onClick={() => ship.shift(line.key, i, -1)} className={step}><Minus className="w-3.5 h-3.5" aria-hidden="true" /></button>
                    <span className="min-w-6 text-center text-sm font-semibold tabular-nums" aria-live="polite">{parcel.quantity}</span>
                    <button type="button" aria-label="Increase" disabled={parcel.quantity >= line.quantity - own.length + 1} onClick={() => ship.shift(line.key, i, 1)} className={step}><Plus className="w-3.5 h-3.5" aria-hidden="true" /></button>
                  </div>
                )}
              </div>
            ))}
          </div>
          {ship.canSplit(line) && (
            <button type="button" onClick={() => ship.splitLine(line)} className={`${LINK} mt-1.5`}>
              <Split className="w-3.5 h-3.5" aria-hidden="true" /> {own.length > 1 ? 'Split to one more address' : 'Split between addresses'}
            </button>
          )}
        </li>
      );
    })}
  </ul>
);

export const ShipToSection: React.FC<{ ship: ShipTo; lines: ShipLine[]; freeOver?: number | null; error?: string }> = ({ ship, lines, freeOver, error }) => {
  const [open, setOpen] = useState<Record<string, boolean>>({});
  const units = lines.reduce((sum, l) => sum + l.quantity, 0);
  // A new recipient starts open, and one with something missing opens again.
  useEffect(() => {
    const wrong = Object.entries(ship.errors).filter(([, e]) => Object.keys(e).some((f) => f !== 'items'));
    if (wrong.length) setOpen((prev) => ({ ...prev, ...Object.fromEntries(wrong.map(([key]) => [key, true])) }));
  }, [ship.errors]);

  return (
    <section id="co-ship-to" className="scroll-mt-24 bg-white rounded-[22px] p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] space-y-4" aria-labelledby="co-ship-title">
      <h2 id="co-ship-title" className="font-display text-base font-bold text-[#102A1C]">{ship.several ? 'Delivery Addresses' : 'Delivery Address'}</h2>

      {units > 1 && (
        <div className="grid grid-cols-2 gap-1 rounded-full bg-[#F2F5F0] p-1" role="radiogroup" aria-label="How many addresses">
          {([[false, 'One address'], [true, 'Several addresses']] as const).map(([value, label]) => (
            <button
              key={label}
              type="button"
              role="radio"
              aria-checked={ship.several === value}
              onClick={() => ship.setSeveral(value)}
              className={`h-10 rounded-full text-xs sm:text-sm font-semibold transition-colors ${ship.several === value ? 'bg-white text-[#102A1C] shadow-sm' : 'text-[#73847A] hover:text-[#102A1C]'}`}
            >
              {label}
            </button>
          ))}
        </div>
      )}

      {ship.several && units > 1 ? (
        <>
          <ul className="space-y-3" aria-label="Delivery addresses">
            {ship.stops.map((stop) => (
              <StopCard key={stop.key} ship={ship} stop={stop} open={open[stop.key] ?? stop.addressId === null} setOpen={(value) => setOpen((prev) => ({ ...prev, [stop.key]: value }))} />
            ))}
          </ul>
          {ship.stops.length < Math.min(MAX_STOPS, units) && (
            <button type="button" onClick={ship.addStop} className={LINK}>
              <Plus className="w-3.5 h-3.5" aria-hidden="true" /> Add another address
            </button>
          )}
          <div className="space-y-3">
            <h3 className="text-sm font-bold text-[#102A1C]">Which item goes where?</h3>
            <Assign ship={ship} lines={lines} />
            <p className="text-xs text-[#73847A]">Each address is its own delivery, with its own delivery fee and invoice.{freeOver ? ` Delivery is free to an address that gets ${formatCurrency(freeOver)} or more.` : ''}</p>
          </div>
        </>
      ) : (
        <OneAddress ship={ship} />
      )}
      {error && <p role="alert" className="text-xs font-semibold text-[#DC2626]">{error}</p>}
    </section>
  );
};

/** The receipt's items under the person they go to. */
export const ReceiptDestinations: React.FC<{ order: Order }> = ({ order }) => (
  <div className="border-t border-b border-dashed border-[#D8E0D6] divide-y divide-dashed divide-[#D8E0D6]">
    {(order.destinations ?? []).map((to) => (
      <div key={to.id} className="py-3 space-y-2">
        <div className="text-xs text-[#5D7064]">
          <div className="flex items-baseline justify-between gap-3">
            <p className="text-sm font-semibold text-[#102A1C]">{to.recipient}</p>
            {to.status && <span className="font-semibold text-[#3D7B1B] shrink-0">{to.status}</span>}
          </div>
          <p>{to.line}</p>
          {(to.phone || to.email) && <p className="break-words">{[to.phone, to.email].filter(Boolean).join(' · ')}</p>}
        </div>
        {order.items.filter((i) => i.destinationId === to.id).map((item) => (
          <div key={`${item.productId}-${item.unit}`} className="flex items-start justify-between gap-4 text-sm">
            <p className="min-w-0 text-[#102A1C]">{item.name} <span className="text-xs text-[#5D7064] tabular-nums">{item.quantity} {item.unitName ?? item.unit}</span></p>
            <p className="font-semibold text-[#102A1C] tabular-nums whitespace-nowrap">{formatCurrency(item.lineTotal)}</p>
          </div>
        ))}
      </div>
    ))}
  </div>
);
