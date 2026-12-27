import { useMemo } from 'react';
import { Check } from 'lucide-react';

export interface OptionVariant {
  id: string;
  options: Record<string, string>;
  stock: number;
}

interface OptionPickerProps<V extends OptionVariant> {
  variants: V[];
  variant: V;
  onChange: (variant: V) => void;
  /** Colour of a value, for options shown as swatches instead of words. */
  swatch?: (name: string, value: string) => string | null;
}

const PALE = ['#FAFAF7', '#F4EEDF', '#EFE4CF', '#E3D9C6', '#D4BC9C', '#D8C3A0', '#C9CACB'];

function optionGroups(variants: OptionVariant[]) {
  const groups = new Map<string, string[]>();
  for (const variant of variants) {
    for (const [name, value] of Object.entries(variant.options)) {
      const values = groups.get(name) ?? [];
      if (!values.includes(value)) values.push(value);
      groups.set(name, values);
    }
  }
  return [...groups.entries()].map(([name, values]) => ({ name, values }));
}

/** Colour swatches and size buttons of a product; hands back the variant that fits best. */
export function OptionPicker<V extends OptionVariant>({ variants, variant, onChange, swatch }: OptionPickerProps<V>) {
  const groups = useMemo(() => optionGroups(variants), [variants]);

  const choose = (name: string, value: string) => {
    const wanted = { ...variant.options, [name]: value };
    const score = (v: V) => Object.entries(wanted).filter(([k, val]) => v.options[k] === val).length + (v.stock > 0 ? 0.5 : 0);
    const next = variants.filter((v) => v.options[name] === value).sort((a, b) => score(b) - score(a))[0];
    if (next) onChange(next);
  };

  const available = (name: string, value: string) => variants.some((v) => v.options[name] === value && v.stock > 0);

  return (
    <>
      {groups.map((group) => (
        <fieldset key={group.name} className="mt-5">
          <legend className="text-[15px] font-bold">
            {group.name} <span className="font-normal text-muted">· {variant.options[group.name]}</span>
          </legend>
          <div className="mt-3 flex flex-wrap gap-2">
            {group.values.map((value) => {
              const active = variant.options[group.name] === value;
              const hex = swatch?.(group.name, value) ?? null;
              const soldOut = !available(group.name, value);
              return hex ? (
                <button key={value} type="button" onClick={() => choose(group.name, value)} aria-pressed={active} aria-label={`${value}${soldOut ? ', out of stock' : ''}`} title={value} className={`relative grid size-10 place-items-center rounded-full ring-2 transition ${active ? 'ring-brand-700' : 'ring-transparent hover:ring-line'}`}>
                  <span className={`size-8 rounded-full ring-1 ring-black/10 ${soldOut ? 'opacity-40' : ''}`} style={{ background: hex }} />
                  {active ? <Check className={`absolute size-4 ${PALE.includes(hex) ? 'text-ink' : 'text-white'}`} aria-hidden="true" /> : null}
                </button>
              ) : (
                <button key={value} type="button" onClick={() => choose(group.name, value)} aria-pressed={active} className={`h-11 rounded-full px-4 text-sm font-semibold transition ${active ? 'bg-ink text-white' : 'bg-cream text-ink ring-1 ring-line hover:ring-brand-300'} ${soldOut ? 'line-through decoration-1 opacity-60' : ''}`}>
                  {value}
                </button>
              );
            })}
          </div>
        </fieldset>
      ))}
    </>
  );
}
