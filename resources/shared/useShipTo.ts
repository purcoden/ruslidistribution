import { useMemo, useState } from 'react';

// Who gets what: shared by the checkouts of ANA Food, ANA Furniture and ANA Shop.
// A "stop" is one delivery address (saved, or typed here); a "parcel" is the part of a cart line that goes to a stop.

export const STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];
export const MAX_STOPS = 20;

export interface SavedAddress {
  id: number;
  label: string;
  line: string;
  default: boolean;
  recipient: string;
  phone: string;
  email: string;
}

export interface Stop {
  key: string;
  /** A saved address, or null when the recipient is typed in the fields below. */
  addressId: number | null;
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

export interface Parcel {
  stop: string;
  quantity: number;
}

interface CartLine {
  key: string;
  quantity: number;
}

interface Person {
  name?: string;
  phone?: string;
  email?: string;
  addresses?: SavedAddress[];
}

/** Errors per stop: { [stopKey]: { field: message } } */
export type StopErrors = Record<string, Record<string, string>>;

let sequence = 0;

const blankStop = (values: Partial<Stop> = {}): Stop => ({
  key: `stop-${++sequence}`,
  addressId: null,
  recipient: '',
  phone: '',
  email: '',
  address: '',
  suburb: '',
  state: 'NSW',
  postcode: '',
  instructions: '',
  save: false,
  ...values,
});

export function useShipTo(person: Person, lines: CartLine[]) {
  const saved = person.addresses ?? [];

  const [several, setSeveralState] = useState(false);
  const [allStops, setStops] = useState<Stop[]>(() => {
    const first = saved.find((a) => a.default) ?? saved[0];
    // Without a saved address the first delivery is most likely for the customer: fill in what we know and keep it.
    return [first ? blankStop({ addressId: first.id }) : blankStop({ recipient: person.name ?? '', phone: person.phone ?? '', email: person.email ?? '', save: true })];
  });
  const [split, setSplit] = useState<Record<string, Parcel[]>>({});
  const [errors, setErrors] = useState<StopErrors>({});

  const stops = several ? allStops : allStops.slice(0, 1);
  const indexOf = (key: string) => stops.findIndex((s) => s.key === key);

  const parcels = useMemo(() => {
    const result: Record<string, Parcel[]> = {};
    for (const line of lines) {
      const own = several ? (split[line.key] ?? []).filter((p) => stops.some((s) => s.key === p.stop)) : [];
      const total = own.reduce((sum, p) => sum + p.quantity, 0);
      result[line.key] = own.length && total === line.quantity ? own : [{ stop: own[0]?.stop ?? stops[0].key, quantity: line.quantity }];
    }
    return result;
  }, [lines, split, several, stops]);

  const write = (lineKey: string, next: Parcel[]) => {
    // One parcel per stop, in the order of the stops.
    const merged = new Map<string, number>();
    for (const p of next) if (p.quantity > 0) merged.set(p.stop, (merged.get(p.stop) ?? 0) + p.quantity);
    setSplit((prev) => ({ ...prev, [lineKey]: [...merged].map(([stop, quantity]) => ({ stop, quantity })) }));
    setErrors({});
  };

  const setSeveral = (on: boolean) => {
    if (on && allStops.length < 2) {
      const other = saved.find((a) => a.id !== allStops[0].addressId);
      setStops([...allStops, blankStop(allStops[0].addressId !== null && other ? { addressId: other.id } : {})]);
    }
    setSeveralState(on);
    setErrors({});
  };

  const updateStop = (key: string, patch: Partial<Stop>) => {
    setStops((prev) => prev.map((s) => (s.key === key ? { ...s, ...patch } : s)));
    setErrors((prev) => {
      if (!prev[key]) return prev;
      const left = { ...prev[key] };
      for (const field of Object.keys(patch)) delete left[field];
      return { ...prev, [key]: 'addressId' in patch ? {} : left };
    });
  };

  const addStop = () => {
    const stop = blankStop();
    setStops((prev) => [...prev, stop]);
    return stop.key;
  };

  /** Its items go back to the first address that is left. */
  const removeStop = (key: string) => {
    const left = allStops.filter((s) => s.key !== key);
    for (const line of lines) {
      const own = parcels[line.key];
      if (own.some((p) => p.stop === key)) write(line.key, own.map((p) => (p.stop === key ? { ...p, stop: left[0].key } : p)));
    }
    setStops(left);
    if (left.length < 2) setSeveralState(false);
  };

  const move = (lineKey: string, index: number, stop: string) => write(lineKey, parcels[lineKey].map((p, i) => (i === index ? { ...p, stop } : p)));

  /** The next address this line doesn't go to yet, when there is enough to share. */
  const canSplit = (line: CartLine) => several && line.quantity > parcels[line.key].length && parcels[line.key].length < stops.length;

  const splitLine = (line: CartLine) => {
    const own = parcels[line.key];
    const free = stops.find((s) => !own.some((p) => p.stop === s.key));
    const from = own.reduce((best, p, i) => (p.quantity > own[best].quantity ? i : best), 0);
    if (!free || own[from].quantity < 2) return;
    write(line.key, [...own.map((p, i) => (i === from ? { ...p, quantity: p.quantity - 1 } : p)), { stop: free.key, quantity: 1 }]);
  };

  /** One more or one less here is one less or one more at another address: the line's total never changes. */
  const shift = (lineKey: string, index: number, delta: 1 | -1) => {
    const own = parcels[lineKey];
    const others = own.map((_, i) => i).filter((i) => i !== index);
    const other = delta > 0 ? others.find((i) => own[i].quantity > 1) ?? others[0] : others[0];
    if (other === undefined) return;
    write(lineKey, own.map((p, i) => (i === index ? { ...p, quantity: p.quantity + delta } : i === other ? { ...p, quantity: p.quantity - delta } : p)));
  };

  const countAt = (stopKey: string) => lines.reduce((sum, l) => sum + (parcels[l.key].find((p) => p.stop === stopKey)?.quantity ?? 0), 0);

  /** Cart lines as the API wants them: one entry per parcel with the position of its address. */
  const assigned = useMemo(
    () => lines.flatMap((line) => parcels[line.key].map((p) => ({ line: line.key, quantity: p.quantity, destination: Math.max(0, stops.findIndex((s) => s.key === p.stop)) }))),
    [lines, parcels, stops]
  );

  const destinations = () =>
    stops.map((s) =>
      s.addressId !== null
        ? { addressId: s.addressId }
        : {
            recipient: s.recipient.trim(),
            phone: s.phone.trim(),
            email: s.email.trim() || null,
            address: s.address.trim(),
            suburb: s.suburb.trim(),
            state: s.state,
            postcode: s.postcode.trim(),
            instructions: s.instructions.trim() || null,
            save: s.save,
          }
    );

  /** Marks what is missing and returns the first problem, or null when every address is complete. */
  const validate = (): string | null => {
    const found: StopErrors = {};
    for (const s of stops) {
      const e: Record<string, string> = {};
      if (s.addressId === null) {
        if (!s.recipient.trim()) e.recipient = 'Who receives the delivery?';
        if (s.phone.replace(/\D/g, '').length < 8) e.phone = 'Add a phone number for the driver.';
        if (s.email.trim() && !/^\S+@\S+\.\S+$/.test(s.email.trim())) e.email = 'Enter a valid email address.';
        if (!s.address.trim()) e.address = 'Enter the street address.';
        if (!s.suburb.trim()) e.suburb = 'Enter the suburb.';
        if (!/^\d{4}$/.test(s.postcode.trim())) e.postcode = 'Enter a 4-digit postcode.';
      }
      if (several && countAt(s.key) === 0) e.items = 'No items go to this address yet. Assign one below, or remove the address.';
      if (Object.keys(e).length) found[s.key] = e;
    }
    setErrors(found);
    const first = stops.find((s) => found[s.key]);
    return first ? Object.values(found[first.key])[0] : null;
  };

  /** Puts "destinations.1.phone" from the server next to the right field. */
  const applyServerErrors = (fromServer: Record<string, string>) => {
    const found: StopErrors = {};
    for (const [key, message] of Object.entries(fromServer)) {
      const [, index, field] = key.match(/^destinations\.(\d+)\.(\w+)$/) ?? [];
      const stop = index === undefined ? undefined : stops[Number(index)];
      if (stop) found[stop.key] = { ...found[stop.key], [field === 'addressId' ? 'items' : field]: message };
    }
    setErrors(found);
  };

  /** How a stop reads in a list: who and where. */
  const describe = (stop: Stop): { title: string; line: string; contact: string } => {
    const address = saved.find((a) => a.id === stop.addressId);
    if (address) return { title: address.recipient, line: address.line, contact: [address.phone, address.email].filter(Boolean).join(' · ') };
    const place = [stop.suburb, stop.state, stop.postcode].filter((v, i) => v.trim() && (i !== 1 || stop.suburb.trim())).join(' ');
    return {
      title: stop.recipient.trim() || 'New recipient',
      line: [stop.address.trim(), place].filter(Boolean).join(', '),
      contact: [stop.phone, stop.email].map((v) => v.trim()).filter(Boolean).join(' · '),
    };
  };

  return { saved, several, setSeveral, stops, indexOf, updateStop, addStop, removeStop, parcels, move, canSplit, splitLine, shift, countAt, assigned, destinations, validate, applyServerErrors, errors, describe };
}

export type ShipTo = ReturnType<typeof useShipTo>;
