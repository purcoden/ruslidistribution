import { useId, useState, type FormEvent, type ReactNode } from 'react';
import { Check, ChevronRight, House, MapPin, MapPinPlus, Minus, PackageOpen, Plus, Split } from 'lucide-react';
import { AddressFields } from './AddressFields';
import { Sheet } from './Sheet';
import { checkAddress, MAX_ADDRESSES, type AddressErrors, type NewAddress, type Picks, type Place, type ShipTo } from './useShipTo';

export interface ShipItem {
  key: string;
  quantity: number;
  name: string;
  detail: string;
  image: ReactNode;
}

/**
 * The open sheet. "delivery" is the position of the delivery being changed, or null when "picks" go to an address of
 * their own.
 */
type Open =
  | { step: 'items'; delivery: number | null }
  | { step: 'address'; delivery: number | null; picks: Picks }
  | { step: 'form'; delivery: number | null; picks: Picks; typed?: Place };

const PRIMARY = 'inline-flex h-12 w-full items-center justify-center gap-2 rounded-action bg-brand-700 px-6 text-[15px] font-semibold text-white transition hover:bg-brand-800 disabled:opacity-50';
const TEXT = 'inline-flex min-h-11 items-center rounded-lg text-sm font-semibold text-brand-700 hover:text-brand-900';

const total = (picks: Picks) => Object.values(picks).reduce((sum, q) => sum + q, 0);
const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;

interface DeliverToProps {
  ship: ShipTo;
  items: ShipItem[];
  money: (value: number) => string;
  /** Delivery fee per delivery, in their order; undefined while it is worked out. */
  fees?: (number | undefined)[];
  /** What makes a delivery free, in one sentence. */
  freeRule?: string | null;
  /** Set when the order was placed without an address. */
  missing?: boolean;
}

/** One card per person who receives something. Everything else happens in a sheet, one question at a time. */
export function DeliverTo({ ship, items, money, fees, freeRule, missing }: DeliverToProps) {
  const [open, setOpen] = useState<Open | null>(null);
  const [first] = ship.deliveries;
  const main = ship.placeOf(first.place);
  const chooseAddress = (delivery: number | null, picks: Picks = {}) => {
    // Nothing to choose from yet: go straight to the form.
    const others = ship.places.filter((p) => delivery !== null || p.id !== first.place);
    setOpen({ step: others.length ? 'address' : 'form', delivery, picks });
  };

  if (!main) {
    return (
      <>
        <button type="button" id="add-address" onClick={() => chooseAddress(0)} className={`flex w-full items-center gap-3 rounded-2xl border-2 border-dashed p-4 text-left transition hover:border-brand-500 ${missing ? 'border-red-400' : 'border-line'}`}>
          <span className="grid size-10 shrink-0 place-items-center rounded-full bg-brand-50 text-brand-700"><Plus className="size-5" aria-hidden="true" /></span>
          <span>
            <span className="block font-semibold">Add delivery address</span>
            <span className="block text-sm text-muted">Yours, or the person you’re sending it to</span>
          </span>
        </button>
        {missing ? <p role="alert" className="mt-2 text-sm text-red-600">Add an address so we know where to deliver.</p> : null}
        {open ? <AddressSheet ship={ship} items={items} open={open} setOpen={setOpen} freeRule={freeRule} /> : null}
      </>
    );
  }

  return (
    <>
      <ul className="space-y-3" aria-label="Deliver to">
        {ship.deliveries.map((delivery, i) => {
          const place = ship.placeOf(delivery.place);
          const fee = fees?.[i];
          if (!place) return null;
          return (
            <li key={place.id} className={`rounded-2xl p-4 ring-1 ${ship.errors[place.id] ? 'ring-red-300' : 'ring-line'}`}>
              <div className="flex items-start gap-3">
                <MapPin className="mt-0.5 size-5 shrink-0 text-brand-700" aria-hidden="true" />
                <PlaceText place={place} />
                <button type="button" onClick={() => chooseAddress(i)} aria-label={`Change address, ${place.title}`} className={`${TEXT} -my-2.5 shrink-0 px-1`}>Change</button>
              </div>
              {ship.errors[place.id] ? <p role="alert" className="mt-2 text-sm text-red-600">{ship.errors[place.id]}</p> : null}
              {ship.several ? (
                <>
                  <ul className="mt-3 space-y-2.5 border-t border-line pt-3">
                    {items.filter((item) => delivery.items[item.key]).map((item) => (
                      <li key={item.key} className="flex items-center gap-3">
                        <span className="size-10 shrink-0 overflow-hidden rounded-lg bg-sand">{item.image}</span>
                        <span className="min-w-0 flex-1 text-sm">
                          <span className="block truncate font-medium">{item.name}</span>
                          {item.detail ? <span className="block truncate text-[13px] text-muted">{item.detail}</span> : null}
                        </span>
                        <span className="shrink-0 text-sm font-semibold tabular-nums">× {delivery.items[item.key]}</span>
                      </li>
                    ))}
                  </ul>
                  <div className="mt-2 flex min-h-8 flex-wrap items-center justify-between gap-x-2">
                    <span className="text-[13px] text-muted">{fee === undefined ? ' ' : fee ? `Delivery ${money(fee)}` : 'Free delivery'}</span>
                    {i > 0 ? (
                      <span className="-mb-2 flex gap-4">
                        <button type="button" onClick={() => setOpen({ step: 'items', delivery: i })} className={TEXT}>Change items</button>
                        <button type="button" onClick={() => ship.remove(i)} aria-label={`Remove, and send these items to ${main.title}`} className={`${TEXT} text-muted! hover:text-red-600!`}>Remove</button>
                      </span>
                    ) : null}
                  </div>
                </>
              ) : null}
            </li>
          );
        })}
      </ul>
      {ship.deliveries.length < Math.min(MAX_ADDRESSES, ship.units) ? (
        <button type="button" onClick={() => setOpen({ step: 'items', delivery: null })} className="mt-3 flex min-h-14 w-full items-center gap-3 rounded-2xl bg-cream px-4 py-2.5 text-left transition hover:bg-sand">
          <Split className="size-5 shrink-0 text-brand-700" aria-hidden="true" />
          <span className="flex-1 text-sm font-semibold">{ship.several ? 'Send items to one more address' : 'Send some items to another address'}</span>
          <ChevronRight className="size-5 shrink-0 text-muted" aria-hidden="true" />
        </button>
      ) : null}
      {open ? <AddressSheet ship={ship} items={items} open={open} setOpen={setOpen} freeRule={freeRule} /> : null}
    </>
  );
}

function PlaceText({ place }: { place: Place }) {
  return (
    <span className="min-w-0 flex-1 text-sm text-muted">
      <span className="block text-[15px] font-semibold text-ink">
        {place.title} {place.tag ? <span className="font-normal text-muted">· {place.tag}</span> : null}
      </span>
      <span className="block break-words">{place.line}</span>
      {place.phone ? <span className="block">{place.phone}</span> : null}
    </span>
  );
}

interface AddressSheetProps {
  ship: ShipTo;
  items: ShipItem[];
  open: Open;
  setOpen: (open: Open | null) => void;
  freeRule?: string | null;
}

function AddressSheet({ ship, items, open, setOpen, freeRule }: AddressSheetProps) {
  const main = ship.placeOf(ship.deliveries[0].place);
  const [picks, setPicks] = useState<Picks>(open.step === 'items' && open.delivery !== null ? ship.deliveries[open.delivery].items : {});
  const close = () => setOpen(null);

  const use = (place: string) => {
    if (open.step === 'items') return;
    if (open.delivery === null) ship.send(place, open.picks);
    else ship.setPlace(open.delivery, place);
    close();
  };

  if (open.step === 'items') {
    const chosen = total(picks);
    const adding = open.delivery === null;
    const others = ship.places.filter((p) => p.id !== main?.id);
    const next = () => {
      if (adding) return setOpen({ step: others.length ? 'address' : 'form', delivery: null, picks });
      ship.setItems(open.delivery!, picks);
      close();
    };
    return (
      <Sheet
        id="ship-sheet"
        step="items"
        icon={PackageOpen}
        title={adding ? 'Which items?' : 'Change items'}
        subtitle={adding ? `Step 1 of 2 · The rest stays with ${main?.title}` : `Going to ${ship.placeOf(ship.deliveries[open.delivery!].place)?.title}`}
        onClose={close}
        footer={
          <>
            {adding ? <p className="mb-3 text-[13px] text-muted">Each address has its own delivery fee and invoice.{freeRule ? ` ${freeRule}, for each address.` : ''}</p> : null}
            <button type="button" disabled={!chosen} onClick={next} className={PRIMARY}>{!chosen ? 'Choose an item' : adding ? `Next: address for ${plural(chosen, 'item')}` : 'Save'}</button>
          </>
        }
      >
        <ul className="-my-3 divide-y divide-line">
          {items.map((item) => <PickRow key={item.key} ship={ship} item={item} delivery={open.delivery} value={picks[item.key] ?? 0} onChange={(q) => setPicks((prev) => ({ ...prev, [item.key]: q }))} />)}
        </ul>
      </Sheet>
    );
  }

  const back = open.delivery === null ? () => setOpen({ step: 'items', delivery: null }) : undefined;

  if (open.step === 'address') {
    const current = open.delivery === null ? null : ship.deliveries[open.delivery].place;
    const options = ship.places.filter((p) => open.delivery !== null || p.id !== main?.id);
    return (
      <Sheet id="ship-sheet" step="address" icon={MapPin} title="Deliver to" subtitle={open.delivery === null ? `Step 2 of 2 · ${plural(total(open.picks), 'item')} to send` : 'Choose an address or add a new one'} onClose={close} onBack={back}>
        <ul className="space-y-2.5">
          {options.map((place) => (
            <li key={place.id} className={`flex items-stretch rounded-2xl ring-1 transition ${place.id === current ? 'bg-brand-50 ring-brand-600' : 'ring-line hover:ring-brand-300'}`}>
              <button type="button" onClick={() => use(place.id)} aria-current={place.id === current || undefined} className="flex min-w-0 flex-1 items-start gap-3 rounded-2xl p-4 text-left">
                <PlaceText place={place} />
                {place.id === current ? <Check className="mt-0.5 size-5 shrink-0 text-brand-700" aria-hidden="true" /> : null}
              </button>
              {place.typed ? <button type="button" onClick={() => setOpen({ ...open, step: 'form', typed: place })} aria-label={`Edit ${place.title}`} className={`${TEXT} px-4`}>Edit</button> : null}
            </li>
          ))}
          <li>
            <button type="button" onClick={() => setOpen({ ...open, step: 'form' })} className="flex min-h-14 w-full items-center gap-3 rounded-2xl bg-cream px-4 text-left font-semibold text-brand-700 hover:bg-sand">
              <Plus className="size-5" aria-hidden="true" /> Add a new address
            </button>
          </li>
        </ul>
      </Sheet>
    );
  }

  return <AddressForm ship={ship} typed={open.typed} own={!main} items={open.delivery === null ? total(open.picks) : 0} onClose={close} onBack={ship.places.some((p) => open.delivery !== null || p.id !== main?.id) ? () => setOpen({ step: 'address', delivery: open.delivery, picks: open.picks }) : back} onSaved={use} />;
}

/** Tick an item; with more than one of it, say how many. */
function PickRow({ ship, item, delivery, value, onChange }: { ship: ShipTo; item: ShipItem; delivery: number | null; value: number; onChange: (quantity: number) => void }) {
  const free = (ship.deliveries[0].items[item.key] ?? 0) + (delivery ? ship.deliveries[delivery].items[item.key] ?? 0 : 0);
  // Units that already go to someone else can still be chosen; say who has them now.
  const elsewhere = ship.deliveries.flatMap((d, i) => (i > 0 && i !== delivery && d.items[item.key] ? [`${d.items[item.key]} to ${ship.placeOf(d.place)?.title}`] : []));
  const step = 'grid size-11 place-items-center rounded-full text-ink hover:bg-sand disabled:opacity-30';
  return (
    <li className="flex items-center gap-2 py-3">
      <label className="flex min-w-0 flex-1 cursor-pointer items-center gap-3">
        <input type="checkbox" checked={value > 0} onChange={(e) => onChange(e.target.checked ? free || item.quantity : 0)} className="size-5 shrink-0 accent-brand-700" />
        <span className="size-12 shrink-0 overflow-hidden rounded-xl bg-sand">{item.image}</span>
        <span className="min-w-0 text-sm">
          <span className="line-clamp-2 font-semibold leading-snug">{item.name}</span>
          <span className="block text-[13px] text-muted">{[item.detail, `${item.quantity} in cart`, ...elsewhere].filter(Boolean).join(' · ')}</span>
        </span>
      </label>
      {value > 0 && item.quantity > 1 ? (
        <div role="group" aria-label={`How many ${item.name}`} className="flex shrink-0 items-center rounded-full ring-1 ring-line">
          <button type="button" aria-label="Fewer" disabled={value <= 1} onClick={() => onChange(value - 1)} className={step}><Minus className="size-4" aria-hidden="true" /></button>
          <span className="min-w-5 text-center text-sm font-semibold tabular-nums" aria-live="polite">{value}</span>
          <button type="button" aria-label="More" disabled={value >= item.quantity} onClick={() => onChange(value + 1)} className={step}><Plus className="size-4" aria-hidden="true" /></button>
        </div>
      ) : null}
    </li>
  );
}

function AddressForm({ ship, typed, own, items, onClose, onBack, onSaved }: { ship: ShipTo; typed?: Place; own: boolean; items: number; onClose: () => void; onBack?: () => void; onSaved: (place: string) => void }) {
  const { name = '', phone = '', email = '' } = own ? ship.person : {};
  const [values, setValues] = useState<NewAddress>(typed?.typed ?? { recipient: name, phone, email, address: '', suburb: '', state: 'NSW', postcode: '', instructions: '', save: own && !ship.person.guest });
  const [errors, setErrors] = useState<AddressErrors>({});
  const formId = useId();

  const change = (patch: Partial<NewAddress>) => {
    setValues((prev) => ({ ...prev, ...patch }));
    setErrors((prev) => Object.fromEntries(Object.entries(prev).filter(([field]) => !(field in patch))));
  };
  const submit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    e.stopPropagation(); // ANA Food's checkout is a form too
    const wrong = checkAddress(values);
    setErrors(wrong);
    const form = e.currentTarget;
    if (Object.keys(wrong).length) return void setTimeout(() => form.querySelector<HTMLElement>('[aria-invalid=true]')?.focus());
    onSaved(ship.saveTyped(values, typed?.id));
  };

  return (
    <Sheet
      id="ship-sheet"
      step="form"
      icon={own ? House : MapPinPlus}
      focus={own ? undefined : 'input'}
      title={typed ? 'Edit address' : own ? 'Delivery address' : 'New address'}
      subtitle={items ? `Step 2 of 2 · ${plural(items, 'item')} to send` : own ? 'Yours, or the person you’re sending it to' : 'Where we bring the order'}
      onClose={onClose}
      onBack={onBack}
      footer={<button type="submit" form={formId} className={PRIMARY}>Deliver here</button>}
    >
      <form id={formId} onSubmit={submit} noValidate>
        <AddressFields values={values} errors={errors} onChange={change} own={own} />
        {ship.person.guest ? null : (
          <label className="mt-5 flex min-h-12 items-center gap-3 rounded-xl bg-cream px-4 text-sm font-medium">
            <input type="checkbox" checked={values.save} onChange={(e) => change({ save: e.target.checked })} className="size-5 accent-brand-700" />
            Save to my address book
          </label>
        )}
      </form>
    </Sheet>
  );
}
