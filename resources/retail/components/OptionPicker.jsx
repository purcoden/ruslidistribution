import { useMemo } from 'react';
import { Check } from 'lucide-react';
import { colourOf, isColourOption } from '../lib/catalog';

function optionGroups(variants) {
  const groups = new Map();
  for (const variant of variants) {
    for (const [name, value] of Object.entries(variant.options)) {
      if (!groups.has(name)) groups.set(name, []);
      if (!groups.get(name).includes(value)) groups.get(name).push(value);
    }
  }
  return [...groups.entries()].map(([name, values]) => ({ name, values, colour: isColourOption(name) }));
}

/** Colour swatches and size buttons of a product; hands back the item that fits best. */
export function OptionPicker({ product, variant, onChange }) {
  const groups = useMemo(() => optionGroups(product.variants), [product]);

  const choose = (name, value) => {
    const wanted = { ...variant.options, [name]: value };
    const score = (v) => Object.entries(wanted).filter(([k, val]) => v.options[k] === val).length + (v.stock > 0 ? 0.5 : 0);
    const next = product.variants.filter((v) => v.options[name] === value).sort((a, b) => score(b) - score(a))[0];
    if (next) onChange(next);
  };

  const available = (name, value) => product.variants.some((v) => v.options[name] === value && v.stock > 0);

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
              const hex = group.colour ? colourOf(value) : null;
              const soldOut = !available(group.name, value);
              return hex ? (
                <button key={value} type="button" onClick={() => choose(group.name, value)} aria-pressed={active} aria-label={`${value}${soldOut ? ', out of stock' : ''}`} title={value} className={`relative grid size-10 place-items-center rounded-full ring-2 transition ${active ? 'ring-brand-700' : 'ring-transparent hover:ring-line'}`}>
                  <span className={`size-8 rounded-full ring-1 ring-black/10 ${soldOut ? 'opacity-40' : ''}`} style={{ background: hex }} />
                  {active ? <Check className={`absolute size-4 ${['#FAFAF7', '#F4EEDF', '#EFE4CF', '#E3D9C6', '#D4BC9C', '#D8C3A0', '#C9CACB'].includes(hex) ? 'text-ink' : 'text-white'}`} aria-hidden="true" /> : null}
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
