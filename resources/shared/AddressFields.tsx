import { useId, type InputHTMLAttributes } from 'react';
import { Mail, MapPin, MessageSquareText, Phone, User, type LucideIcon } from 'lucide-react';
import { STATES, stateOf, type AddressErrors, type NewAddress } from './useShipTo';

const INPUT = 'h-12 w-full rounded-xl border bg-white text-[16px] text-ink placeholder:text-muted/60 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100';

interface TextFieldProps extends InputHTMLAttributes<HTMLInputElement> {
  label: string;
  optional?: boolean;
  icon?: LucideIcon;
  error?: string;
}

export function TextField({ label, optional, icon: Icon, error, className = '', ...props }: TextFieldProps) {
  const id = useId();
  return (
    <div className={className}>
      <label htmlFor={id} className="mb-1.5 block text-sm font-semibold text-ink">
        {label} {optional ? <span className="font-normal text-muted">(optional)</span> : null}
      </label>
      <div className="relative">
        {Icon ? <Icon className="pointer-events-none absolute left-3.5 top-1/2 size-[18px] -translate-y-1/2 text-muted" aria-hidden="true" /> : null}
        <input id={id} aria-invalid={error ? true : undefined} aria-describedby={error ? `${id}-error` : undefined} className={`${INPUT} ${Icon ? 'pl-10.5' : 'pl-4'} pr-4 ${error ? 'border-red-400' : 'border-line'}`} {...props} />
      </div>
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

/** Who receives it, then where. Without "instructions" in the values there is no note for the driver. */
export function AddressFields({ values, errors = {}, onChange, own = false }: AddressFieldsProps) {
  const stateId = useId();
  const bind = (name: Exclude<keyof NewAddress, 'save'>, fill: string) => ({
    value: values[name] ?? '',
    onChange: (e: { target: { value: string } }) => onChange({ [name]: e.target.value }),
    error: errors[name],
    autoComplete: own ? fill : 'off',
  });
  const setPostcode = (postcode: string) => onChange({ postcode, ...(stateOf(postcode) ? { state: stateOf(postcode)! } : {}) });
  const heading = 'mb-3 text-[13px] font-bold text-brand-700';

  return (
    <div className="space-y-6">
      <section role="group" aria-label="Recipient">
        <h3 className={heading}>Who receives it?</h3>
        <div className="grid grid-cols-2 gap-x-3 gap-y-4">
          <TextField className="col-span-2 sm:col-span-1" label="Full name" icon={User} maxLength={120} {...bind('recipient', 'name')} />
          <TextField className="col-span-2 sm:col-span-1" label="Phone" icon={Phone} type="tel" maxLength={30} {...bind('phone', 'tel')} />
          <TextField className="col-span-2" label="Email" optional icon={Mail} type="email" maxLength={190} {...bind('email', 'email')} />
        </div>
      </section>
      <section role="group" aria-label="Address">
        <h3 className={heading}>Where to?</h3>
        <div className="grid grid-cols-2 gap-x-3 gap-y-4">
          <TextField className="col-span-2" label="Street address" icon={MapPin} placeholder="Unit, number and street" maxLength={190} {...bind('address', 'street-address')} />
          <TextField className="col-span-2" label="Suburb" maxLength={80} {...bind('suburb', 'address-level2')} />
          <TextField label="Postcode" inputMode="numeric" maxLength={4} {...bind('postcode', 'postal-code')} onChange={(e) => setPostcode(e.target.value)} />
          <div>
            <label className="mb-1.5 block text-sm font-semibold text-ink" htmlFor={stateId}>State</label>
            <select id={stateId} value={values.state} onChange={(e) => onChange({ state: e.target.value })} className={`${INPUT} border-line px-3.5`}>
              {STATES.map((s) => <option key={s}>{s}</option>)}
            </select>
          </div>
          {values.instructions === undefined ? null : (
            <TextField className="col-span-2" label="Note for the driver" optional icon={MessageSquareText} placeholder="Gate code, where to leave it…" maxLength={255} {...bind('instructions', 'off')} />
          )}
        </div>
      </section>
    </div>
  );
}
