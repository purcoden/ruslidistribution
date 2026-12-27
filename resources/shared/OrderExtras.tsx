import { useId, useState } from 'react';
import { CalendarDays, ChevronDown } from 'lucide-react';
import { TextField } from './AddressFields';

export interface Extras {
  phone: string;
  date: string;
  notes: string;
  reference: string;
}

interface OrderExtrasProps {
  values: Extras;
  onChange: (patch: Partial<Extras>) => void;
  errors?: Partial<Record<keyof Extras, string>>;
  pickup: boolean;
  /** Trade customers can add their own order number. */
  withReference?: boolean;
  /** Off when the checkout asks for it elsewhere. */
  withPhone?: boolean;
}

const tomorrow = () => {
  const d = new Date();
  d.setDate(d.getDate() + 1);
  return d.toISOString().slice(0, 10);
};

const day = (iso: string) => new Date(`${iso}T00:00`).toLocaleDateString('en-AU', { weekday: 'short', day: 'numeric', month: 'short' });

/** What few orders need, folded into one line. It opens by itself when the phone number is missing. */
export function OrderExtras({ values, onChange, errors = {}, pickup, withReference = false, withPhone = true }: OrderExtrasProps) {
  const id = useId();
  const [asked, setAsked] = useState(false);
  // The checkout passes all its errors: only the ones shown here open it.
  const open = asked || Boolean(errors.date || errors.notes || errors.reference || (withPhone && errors.phone));
  const filled = [values.date && day(values.date), withReference && values.reference && `PO ${values.reference}`, values.notes].filter(Boolean).join(' · ');
  const field = (name: keyof Extras) => ({ value: values[name], onChange: (e: { target: { value: string } }) => onChange({ [name]: e.target.value }), error: errors[name] });

  return (
    <>
      <button type="button" onClick={() => setAsked(!open)} aria-expanded={open} aria-controls={id} className="flex w-full items-center gap-3 text-left">
        <CalendarDays className="size-5 shrink-0 text-brand-700" aria-hidden="true" />
        <span className="min-w-0 flex-1">
          <span className="block text-[15px] font-semibold">{withReference ? 'Date, PO number or note' : 'Date or note'} <span className="font-normal text-muted">(optional)</span></span>
          <span className="block truncate text-sm text-muted">{filled || (values.phone ? `We’ll call ${values.phone} if needed` : `Choose a ${pickup ? 'pick-up' : 'delivery'} day`)}</span>
        </span>
        <ChevronDown className={`size-5 shrink-0 text-muted transition ${open ? 'rotate-180' : ''}`} aria-hidden="true" />
      </button>
      {open ? (
        <div id={id} className="mt-4 grid gap-4 sm:grid-cols-2">
          <TextField label={pickup ? 'Preferred pick-up date' : 'Preferred delivery date'} type="date" min={tomorrow()} {...field('date')} />
          {withPhone ? <TextField label="Your phone" type="tel" autoComplete="tel" maxLength={30} {...field('phone')} /> : null}
          {withReference ? <TextField label="Your PO number" maxLength={60} {...field('reference')} /> : null}
          <TextField className={withReference ? '' : 'sm:col-span-2'} label="Note about this order" maxLength={500} {...field('notes')} />
        </div>
      ) : null}
    </>
  );
}
