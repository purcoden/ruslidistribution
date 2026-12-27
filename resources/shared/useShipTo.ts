import { useMemo, useState } from 'react';

// Who gets what: shared by the checkouts of ANA Food, ANA Furniture and ANA Shop.
// Everything goes to the first address; the customer moves items to other addresses from there.

export const STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];
export const MAX_ADDRESSES = 20;

export interface SavedAddress {
  id: number;
  label: string;
  line: string;
  default: boolean;
  /** Delivered to the account holder, not to someone else. */
  own: boolean;
  recipient: string;
  phone: string;
  email: string;
}

/** An address typed at checkout. */
export interface NewAddress {
  recipient: string;
  phone: string;
  email: string;
  address: string;
  suburb: string;
  state: string;
  postcode: string;
  instructions: string;
  save: boolean;
}

export type RecentAddress = Omit<NewAddress, 'save'> & { own: boolean };

export type AddressErrors = Partial<Record<keyof NewAddress, string>>;

/** A saved or typed address as the customer reads it. */
export interface Place {
  id: string;
  title: string;
  tag: string;
  line: string;
  phone: string;
  email: string;
  typed: NewAddress | null;
}

/** Quantity per cart line. */
export type Picks = Record<string, number>;

export interface Delivery {
  place: string | null;
  items: Picks;
}

interface CartLine {
  key: string;
  quantity: number;
}

interface Person {
  name?: string;
  phone?: string;
  email?: string;
  /** No account, so no address book to save to. */
  guest?: boolean;
  addresses?: SavedAddress[];
  /** Where earlier orders went, when not saved. Latest first. */
  recentAddresses?: RecentAddress[];
}

const count = (items: Picks) => Object.values(items).reduce((sum, q) => sum + q, 0);

/** Drops empty deliveries. The first one left is the main address. */
const settle = (deliveries: Delivery[]) => {
  const used = deliveries.filter((d) => count(d.items) > 0);
  return used.length ? used : deliveries.slice(0, 1);
};

/** Takes units for one delivery: from the main address first, then from the last one added. */
export function moveItems(deliveries: Delivery[], to: number, picks: Picks): Delivery[] {
  const next = deliveries.map((d) => ({ ...d, items: { ...d.items } }));
  const sources = [0, ...next.map((_, i) => i).slice(1).reverse()].filter((i) => i !== to);
  for (const [line, wanted] of Object.entries(picks)) {
    let left = wanted;
    for (const from of sources) {
      const taken = Math.min(left, next[from].items[line] ?? 0);
      next[from].items[line] = (next[from].items[line] ?? 0) - taken;
      next[to].items[line] = (next[to].items[line] ?? 0) + taken;
      left -= taken;
    }
  }
  return settle(next);
}

/** Sets what an extra delivery holds; what it no longer holds goes back to the main address. */
export function setItems(deliveries: Delivery[], index: number, picks: Picks): Delivery[] {
  const extra: Picks = {};
  const next = deliveries.map((d) => ({ ...d, items: { ...d.items } }));
  for (const line of new Set([...Object.keys(next[index].items), ...Object.keys(picks)])) {
    const now = next[index].items[line] ?? 0;
    const wanted = picks[line] ?? 0;
    if (wanted > now) extra[line] = wanted - now;
    else {
      next[index].items[line] = wanted;
      next[0].items[line] = (next[0].items[line] ?? 0) + now - wanted;
    }
  }
  return moveItems(next, index, extra);
}

/** Two deliveries to one address become one. */
export function setPlace(deliveries: Delivery[], index: number, place: string): Delivery[] {
  const same = deliveries.findIndex((d, i) => i !== index && d.place === place);
  if (same === -1) return deliveries.map((d, i) => (i === index ? { ...d, place } : d));
  const [keep, drop] = [Math.min(index, same), Math.max(index, same)];
  const next = moveItems(deliveries, keep, deliveries[drop].items);
  return next.map((d, i) => (i === keep ? { ...d, place } : d));
}

export function checkAddress(a: NewAddress): AddressErrors {
  const e: AddressErrors = {};
  if (!a.recipient.trim()) e.recipient = 'Who receives the delivery?';
  if (!/^[0-9 +()-]{8,30}$/.test(a.phone.trim())) e.phone = 'Add a phone number for the driver.';
  if (a.email.trim() && !/^\S+@\S+\.\S+$/.test(a.email.trim())) e.email = 'Enter a valid email address.';
  if (!a.address.trim()) e.address = 'Enter the street address.';
  if (!a.suburb.trim()) e.suburb = 'Enter the suburb.';
  if (!/^\d{4}$/.test(a.postcode.trim())) e.postcode = 'Enter 4 digits.';
  return e;
}

/** The state most addresses with this postcode are in, or null. A few postcodes cross a border, so it stays editable. */
export function stateOf(postcode: string): string | null {
  if (!/^\d{4}$/.test(postcode)) return null;
  const n = Number(postcode);
  if ((n >= 200 && n < 300) || (n >= 2600 && n <= 2618) || (n >= 2900 && n <= 2920)) return 'ACT';
  if (n >= 800 && n < 1000) return 'NT';
  return { 1: 'NSW', 2: 'NSW', 3: 'VIC', 8: 'VIC', 4: 'QLD', 9: 'QLD', 5: 'SA', 6: 'WA', 7: 'TAS' }[Math.floor(n / 1000)] ?? null;
}

export function useShipTo(person: Person, lines: CartLine[]) {
  const saved = person.addresses ?? [];
  const recent = person.recentAddresses ?? [];
  const [typed, setTyped] = useState<Record<string, NewAddress>>(() => Object.fromEntries(recent.map(({ own: _, ...a }, i) => [`used-${i + 1}`, { ...a, save: false }])));
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [plan, setPlan] = useState<Delivery[]>(() => {
    // The account's own address. Someone else's is never assumed: the customer picks it.
    const mine = saved.find((a) => a.default) ?? saved.find((a) => a.own);
    const used = recent.findIndex((a) => a.own);
    return [{ place: mine ? `saved-${mine.id}` : used >= 0 ? `used-${used + 1}` : null, items: {} }];
  });

  const places = useMemo<Place[]>(
    () => [
      ...saved.map((a) => ({ id: `saved-${a.id}`, title: a.recipient, tag: a.label !== a.recipient ? a.label : '', line: a.line, phone: a.phone, email: a.email, typed: null })),
      ...Object.entries(typed).map(([id, a]) => ({ id, title: a.recipient, tag: id.startsWith('used-') ? 'Used before' : '', line: `${a.address}, ${a.suburb} ${a.state} ${a.postcode}`, phone: a.phone, email: a.email, typed: a })),
    ],
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [person.addresses, typed]
  );
  const placeOf = (id: string | null) => places.find((p) => p.id === id) ?? null;

  // The cart decides the quantities: the main address holds whatever isn't sent elsewhere.
  const deliveries = useMemo(() => {
    const main: Picks = Object.fromEntries(lines.map((l) => [l.key, l.quantity]));
    const others = plan.slice(1).map((d) => {
      const items: Picks = {};
      for (const { key } of lines) {
        items[key] = Math.min(d.items[key] ?? 0, main[key]);
        main[key] -= items[key];
      }
      return { ...d, items };
    });
    return settle([{ place: plan[0].place, items: main }, ...others]);
  }, [plan, lines]);

  const update = (next: Delivery[]) => {
    setPlan(next);
    setErrors({});
  };

  /** Moves items to an address, which joins the order if it isn't in it yet. */
  const send = (place: string, picks: Picks) => {
    const at = deliveries.findIndex((d) => d.place === place);
    update(at === -1 ? moveItems([...deliveries, { place, items: {} }], deliveries.length, picks) : moveItems(deliveries, at, picks));
  };

  const saveTyped = (values: NewAddress, id: string | null = null) => {
    const key = id ?? `typed-${Object.keys(typed).length + 1}`;
    setTyped((prev) => ({ ...prev, [key]: values }));
    setErrors({});
    return key;
  };

  /** Cart lines as the API wants them: one entry per line and address, with the position of that address. */
  const assigned = useMemo(
    () => lines.flatMap(({ key }) => deliveries.flatMap((d, destination) => (d.items[key] ? [{ line: key, quantity: d.items[key], destination }] : []))),
    [lines, deliveries]
  );

  const destinations = () =>
    deliveries.map(({ place }) => {
      const at = placeOf(place);
      if (!at?.typed) return { addressId: Number(place?.replace('saved-', '')) };
      const { save, state, email, instructions, ...rest } = at.typed;
      return { ...Object.fromEntries(Object.entries(rest).map(([k, v]) => [k, v.trim()])), state, save, email: email.trim() || null, instructions: instructions.trim() || null };
    });

  /** Where each delivery goes, as far as the delivery fee cares. */
  const whereabouts = deliveries.map(({ place }) => {
    const at = placeOf(place);
    if (!at) return null;
    return at.typed ? { suburb: at.typed.suburb.trim(), postcode: at.typed.postcode.trim() } : { addressId: Number(at.id.replace('saved-', '')) };
  });

  /** Puts "destinations.1.phone" from the server on that delivery's card. */
  const applyServerErrors = (fromServer: Record<string, string>) => {
    const found: Record<string, string> = {};
    for (const [key, message] of Object.entries(fromServer)) {
      const place = deliveries[Number(key.match(/^destinations\.(\d+)\./)?.[1])]?.place;
      if (place) found[place] ??= message;
    }
    setErrors(found);
  };

  return {
    person,
    places,
    placeOf,
    deliveries,
    several: deliveries.length > 1,
    units: lines.reduce((sum, l) => sum + l.quantity, 0),
    errors,
    send,
    setItems: (index: number, picks: Picks) => update(setItems(deliveries, index, picks)),
    setPlace: (index: number, place: string) => update(setPlace(deliveries, index, place)),
    remove: (index: number) => update(setItems(deliveries, index, {})),
    saveTyped,
    assigned,
    destinations,
    whereabouts,
    applyServerErrors,
  };
}

export type ShipTo = ReturnType<typeof useShipTo>;
