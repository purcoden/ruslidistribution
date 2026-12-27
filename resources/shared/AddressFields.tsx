import { useId, useState, type InputHTMLAttributes } from 'react';
import { Plus } from 'lucide-react';
import { STATES, stateOf, type AddressErrors, type NewAddress } from './useShipTo';

const INPUT = 'h-12 w-full rounded-xl border bg-white px-4 text-[16px] text-ink placeholder:text-muted/70 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100';

export function TextField({ label, error, className = '', ...props }: { label: string; error?: string; className?: string } & InputHTMLAttributes<HTMLInputElement>) {
  const id = useId();
  return (
    <div className={className}>
      <label htmlFor={id} className="mb-1.5 block text-sm font-semibold text-ink">{label}</label>
      <input id={id} aria-invalid={error ? true : undefined} aria-describedby={error ? `${id}-error` : undefined} className={`${INPUT} ${error ? 'border-red-400' : 'border-line'}`} {...props} />
      {error ? <p id={`${id}-error`} className="mt-1.5 text-sm text-red-600">{error}</p> : null}
    </div>
  );
}

type Values = Omit<NewAddress, 'instructions' | 'save'> & { instructions?: string };

interface AddressFieldsProps {
  values: Values;
  errors?: AddressErrors;
  onChange: (patch: Partial<NewAddress>) => void;
  /** The customer's own address: lets the browser fill it in. */
  own?: boolean;
}

/** Who receives it and where. The two optional fields stay out of the way until asked for. */
export function AddressFields({ values, errors = {}, onChange, own = false }: AddressFieldsProps) {
  const stateId = useId();
  const withNote = values.instructions !== undefined;
  const [asked, setAsked] = useState(Boolean(values.instructions || (values.email && !own)));
  const more = asked || Boolean(errors.email || errors.instructions);
  const bind = (name: Exclude<keyof NewAddress, 'save'>, fill: string) => ({
    value: values[name] ?? '',
    onChange: (e: { target: { value: string } }) => onChange({ [name]: e.target.value }),
    error: errors[name],
    autoComplete: own ? fill : 'off',
  });
  const setPostcode = (postcode: string) => onChange({ postcode, ...(stateOf(postcode) ? { state: stateOf(postcode)! } : {}) });

  return (
    <div className="grid grid-cols-2 gap-x-3 gap-y-4">
      <TextField className="col-span-2 sm:col-span-1" label="Full name" maxLength={120} {...bind('recipient', 'name')} />
      <TextField className="col-span-2 sm:col-span-1" label="Phone" type="tel" maxLength={30} {...bind('phone', 'tel')} />
      <TextField className="col-span-2" label="Street address" maxLength={190} {...bind('address', 'street-address')} />
      <TextField className="col-span-2" label="Suburb" maxLength={80} {...bind('suburb', 'address-level2')} />
      <TextField label="Postcode" inputMode="numeric" maxLength={4} {...bind('postcode', 'postal-code')} onChange={(e) => setPostcode(e.target.value)} />
      <div>
        <label className="mb-1.5 block text-sm font-semibold text-ink" htmlFor={stateId}>State</label>
        <select id={stateId} value={values.state} onChange={(e) => onChange({ state: e.target.value })} className={`${INPUT} border-line`}>
          {STATES.map((s) => <option key={s}>{s}</option>)}
        </select>
      </div>
      {more ? (
        <>
          <TextField className="col-span-2" label="Email (optional)" type="email" maxLength={190} {...bind('email', 'email')} />
          {withNote ? <TextField className="col-span-2" label="Note for the driver (optional)" placeholder="Gate code, where to leave it…" maxLength={255} {...bind('instructions', 'off')} /> : null}
        </>
      ) : (
        <button type="button" onClick={() => setAsked(true)} className="col-span-2 inline-flex min-h-11 items-center gap-2 justify-self-start text-sm font-semibold text-brand-700 hover:text-brand-900">
          <Plus className="size-4" aria-hidden="true" /> {`${values.email ? 'Change' : 'Add'} email${withNote ? ' or add a note for the driver' : ''}`.replace('Add email or add', 'Add email or')}
        </button>
      )}
    </div>
  );
}
