import { useEffect, useId, useState } from 'react';
import { Camera, Check, RotateCcw, X } from 'lucide-react';
import { Sheet } from './Sheet';

// Refunds: the rules on a product and in the footer, and asking for one on the order page.

export interface RefundPolicy {
  /** Days after delivery to change one's mind. 0: not possible. */
  days: number;
  conditions: string[];
  /** Damaged or wrong goods need a photo. */
  photo: boolean;
}

type Api = <T>(path: string, options?: { method?: string; body?: unknown }) => Promise<T>;

interface Item {
  id: number;
  name: string;
  unit: string;
  left: number;
  each: number;
  changeOfMind: boolean;
  until: string | null;
}

interface RefundState {
  items: Item[];
  requests: {
    id: number;
    number: string;
    status: 'requested' | 'approved' | 'refunded' | 'declined' | 'cancelled';
    label: string;
    reason: string;
    details: string | null;
    date: string;
    note: string | null;
    credited: number;
    paidBack: number;
    method: string;
    items: { id: number; name: string; quantity: number }[];
  }[];
}

const REASONS = [
  { id: 'damaged', label: 'It’s damaged or faulty', photo: true },
  { id: 'wrong', label: 'I got the wrong item', photo: true },
  { id: 'not_as_described', label: 'It’s not as described', photo: true },
  { id: 'missing', label: 'Something is missing', photo: false },
  { id: 'changed_mind', label: 'I changed my mind', photo: false },
  { id: 'other', label: 'Other', photo: false },
] as const;

const TONES = { requested: 'bg-amber-50 text-amber-800', approved: 'bg-sky-50 text-sky-800', refunded: 'bg-emerald-50 text-emerald-800', declined: 'bg-red-50 text-red-700', cancelled: 'bg-ink/5 text-muted' };
const MAX_PHOTOS = 3;
const MAX_MB = 5;

const day = (iso: string) => new Date(`${iso}T00:00`).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' });
const days = (n: number) => `${n} ${n === 1 ? 'day' : 'days'}`;

function Policy({ policy }: { policy: RefundPolicy }) {
  return (
    <div className="space-y-6 text-[15px] leading-relaxed">
      <section>
        <h3 className="font-bold">Something wrong with your order?</h3>
        <p className="mt-1 text-ink/80">If goods arrive damaged or faulty, aren’t what you ordered or aren’t as described, tell us. This goes for every product. Our goods come with guarantees that can’t be excluded under the Australian Consumer Law.</p>
      </section>
      <section>
        <h3 className="font-bold">Changed your mind?</h3>
        {policy.days > 0 ? (
          <>
            <p className="mt-1 text-ink/80">You can send most products back within {days(policy.days)} of delivery. Products that can’t be sent back say so on their page.</p>
            {policy.conditions.length ? (
              <ul className="mt-2 list-disc space-y-1 pl-5 text-ink/80">{policy.conditions.map((c) => <li key={c}>{c}</li>)}</ul>
            ) : null}
          </>
        ) : (
          <p className="mt-1 text-ink/80">We don’t take goods back for a change of mind.</p>
        )}
      </section>
      <section>
        <h3 className="font-bold">How to ask</h3>
        <p className="mt-1 text-ink/80">Open the order under My account and choose “Request a refund”. Ordered without an account? Contact us with your order number.</p>
      </section>
    </div>
  );
}

function PolicySheet({ policy, onClose }: { policy: RefundPolicy; onClose: () => void }) {
  return <Sheet id="refund-policy" title="Refunds" icon={RotateCcw} onClose={onClose}><Policy policy={policy} /></Sheet>;
}

export function RefundPolicyLink({ policy, className = '' }: { policy: RefundPolicy; className?: string }) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <button type="button" onClick={() => setOpen(true)} className={className}>Refunds</button>
      {open ? <PolicySheet policy={policy} onClose={() => setOpen(false)} /> : null}
    </>
  );
}

/** One line on a product: can it be sent back? */
export function RefundNote({ policy, refundable, className = 'text-sm' }: { policy: RefundPolicy; refundable: boolean; className?: string }) {
  const [open, setOpen] = useState(false);
  const can = refundable && policy.days > 0;
  return (
    <div className={`flex items-center gap-3 ${className}`}>
      <RotateCcw className="size-[1.4em] shrink-0 text-brand-700" aria-hidden="true" />
      <span className="min-w-0">
        <strong className="font-semibold">Refunds</strong>
        <span className="text-muted"> · {can ? `${days(policy.days)} to change your mind` : 'not for a change of mind'} · </span>
        <button type="button" onClick={() => setOpen(true)} className="font-semibold text-brand-700 underline underline-offset-2 hover:text-brand-900">Details</button>
      </span>
      {open ? <PolicySheet policy={policy} onClose={() => setOpen(false)} /> : null}
    </div>
  );
}

/** Refunds of one order: what was asked and its answer, and the way to ask. */
export function OrderRefunds({ orderId, progress, policy, api, money, className, titleClass = 'text-lg font-bold' }: { orderId: string; progress: string; policy: RefundPolicy | null; api: Api; money: (value: number) => string; className: string; titleClass?: string }) {
  const [state, setState] = useState<RefundState | null>(null);
  const [asking, setAsking] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const path = `/orders/${orderId}/refunds`;

  // Again when the order moves on: goods can only be refunded once they were sent.
  useEffect(() => {
    let live = true;
    api<RefundState>(path).then((s) => live && setState(s)).catch(() => {});
    return () => {
      live = false;
    };
  }, [path, progress]); // eslint-disable-line react-hooks/exhaustive-deps

  if (!state || (!state.requests.length && !(policy && state.items.length))) return null;

  const withdraw = (id: number) => {
    setError(null);
    api<RefundState>(`${path}/${id}`, { method: 'DELETE' }).then(setState).catch((e: Error) => setError(e.message));
  };

  return (
    <section aria-labelledby="order-refunds" className={className}>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id="order-refunds" className={titleClass}>Refunds</h2>
        {policy && state.items.length ? (
          <button type="button" onClick={() => setAsking(true)} className="inline-flex min-h-11 items-center gap-2 rounded-xl px-4 text-sm font-semibold text-ink ring-1 ring-line hover:ring-brand-300">
            <RotateCcw className="size-4 text-brand-700" aria-hidden="true" /> Request a refund
          </button>
        ) : null}
      </div>
      {error ? <p role="alert" className="mt-3 text-sm text-red-700">{error}</p> : null}
      {state.requests.length ? (
        <ul className="mt-2 divide-y divide-line text-sm">
          {state.requests.map((r) => (
            <li key={r.id} className="py-3">
              <p className="flex flex-wrap items-center justify-between gap-2">
                <span className="font-semibold text-ink">{r.reason}</span>
                <span className={`rounded-full px-2.5 py-0.5 text-[12px] font-semibold ${TONES[r.status]}`}>{r.label}</span>
              </p>
              <p className="mt-0.5 text-[13px] text-muted">{r.number} · {day(r.date)}</p>
              {r.details ? <p className="mt-1.5 whitespace-pre-line break-words">{r.details}</p> : null}
              <ul className="mt-1.5">{r.items.map((i) => <li key={i.id}>{i.quantity} × {i.name}</li>)}</ul>
              {r.status === 'approved' ? <p className="mt-1.5 text-muted">We’ll pay the refund once the goods are back with us.</p> : null}
              {r.note ? <p className="mt-1.5 border-l-2 border-line pl-3">{r.note}</p> : null}
              {r.status === 'refunded' ? <p className="mt-1.5 font-semibold text-ink">{r.paidBack > 0 ? `${money(r.paidBack)} paid back by ${r.method}` : `${money(r.credited)} ${r.method === 'credit on your account' ? 'credited to your account' : 'taken off your invoice'}`}</p> : null}
              {r.status === 'requested' ? <button type="button" onClick={() => withdraw(r.id)} className="min-h-11 text-[13px] font-semibold text-muted underline underline-offset-2 hover:text-ink">Withdraw request</button> : null}
            </li>
          ))}
        </ul>
      ) : (
        <p className="mt-1 text-sm text-muted">Something wrong, or changed your mind? Tell us and we’ll look at it.</p>
      )}
      {asking && policy ? (
        <RequestSheet items={state.items} policy={policy} money={money} send={(form) => api<RefundState>(path, { body: form })} onClose={() => setAsking(false)} onSent={(s) => { setState(s); setAsking(false); }} />
      ) : null}
    </section>
  );
}

/** Phone photos are many megabytes: send at most 1600 px, which also leaves out where they were taken. */
async function shrink(file: File): Promise<File> {
  const image = await createImageBitmap(file);
  const scale = Math.min(1, 1600 / Math.max(image.width, image.height));
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(image.width * scale);
  canvas.height = Math.round(image.height * scale);
  const context = canvas.getContext('2d')!;
  context.fillStyle = '#fff';
  context.fillRect(0, 0, canvas.width, canvas.height);
  context.drawImage(image, 0, 0, canvas.width, canvas.height);
  image.close();
  const blob = await new Promise<Blob | null>((done) => canvas.toBlob(done, 'image/jpeg', 0.85));
  if (!blob) throw new Error('no image');
  return new File([blob], 'photo.jpg', { type: 'image/jpeg' });
}

/** Reason first; the rest of the form follows from it. */
function RequestSheet({ items, policy, money, send, onClose, onSent }: { items: Item[]; policy: RefundPolicy; money: (value: number) => string; send: (form: FormData) => Promise<RefundState>; onClose: () => void; onSent: (state: RefundState) => void }) {
  const id = useId();
  const [reason, setReason] = useState<(typeof REASONS)[number] | null>(null);
  const [chosen, setChosen] = useState<Record<number, number>>({});
  const [details, setDetails] = useState('');
  const [photos, setPhotos] = useState<{ file: File; url: string }[]>([]);
  const [agree, setAgree] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);

  const changedMind = reason?.id === 'changed_mind';
  const open = (item: Item) => !changedMind || item.changeOfMind;
  const picked = items.filter((i) => chosen[i.id] && open(i));
  const total = picked.reduce((sum, i) => sum + i.each * chosen[i.id], 0);

  // A message goes away once its field is changed.
  const clear = (key: string) => setErrors((e) => (e[key] ? { ...e, [key]: '' } : e));
  const choose = (item: Item, quantity: number) => {
    clear('quantities');
    setChosen((c) => ({ ...c, [item.id]: Math.max(0, Math.min(item.left, quantity)) }));
  };

  const addPhotos = async (files: FileList | null) => {
    const all = [...(files ?? [])];
    const wanted = all.filter((f) => f.size <= MAX_MB * 1024 * 1024).slice(0, MAX_PHOTOS - photos.length);
    setErrors((e) => ({ ...e, photos: all.some((f) => f.size > MAX_MB * 1024 * 1024) ? `Each photo can be up to ${MAX_MB} MB.` : '' }));
    try {
      const small = await Promise.all(wanted.map(shrink));
      setPhotos((p) => [...p, ...small.map((file) => ({ file, url: URL.createObjectURL(file) }))].slice(0, MAX_PHOTOS));
    } catch {
      setErrors((e) => ({ ...e, photos: 'We can’t read this photo. Use a JPG or PNG.' }));
    }
  };

  const submit = async () => {
    const found: Record<string, string> = {};
    if (!reason) found.reason = 'Choose a reason.';
    else {
      if (!picked.length) found.quantities = 'Choose at least one item.';
      if (!changedMind && !details.trim()) found.details = reason.id === 'other' ? 'Tell us your reason.' : 'Tell us what is wrong.';
      if (reason.photo && policy.photo && !photos.length) found.photos = 'Add a photo of the item.';
      if (changedMind && policy.conditions.length && !agree) found.agree = 'Please confirm the conditions.';
    }
    setErrors(found);
    if (Object.keys(found).length || !reason) return;

    const form = new FormData();
    form.append('reason', reason.id);
    form.append('details', details.trim());
    picked.forEach((i) => form.append(`quantities[${i.id}]`, String(chosen[i.id])));
    photos.forEach((p) => form.append('photos[]', p.file));
    if (changedMind && agree) form.append('agree', '1');
    setBusy(true);
    try {
      onSent(await send(form));
    } catch (e) {
      const error = e as Error & { errors?: Record<string, string> };
      const known = Object.fromEntries(Object.entries(error.errors ?? {}).map(([key, value]) => [key.split('.')[0], value]));
      setErrors(Object.keys(known).length ? known : { form: error.message });
      setBusy(false);
    }
  };

  const problem = (key: string) => (errors[key] ? <p role="alert" className="mt-2 text-sm text-red-700">{errors[key]}</p> : null);
  const heading = 'text-[15px] font-bold';

  return (
    <Sheet
      id="request-refund"
      title="Request a refund"
      subtitle="We’ll look at it and email you our answer."
      icon={RotateCcw}
      onClose={onClose}
      footer={
        <>
          {errors.form ? <p role="alert" className="mb-3 text-sm text-red-700">{errors.form}</p> : null}
          <div className="flex items-center justify-between gap-4">
            <p className="text-sm text-muted">Refund value<span className="block text-lg font-bold tabular-nums text-ink">{money(total)}</span></p>
            <button type="button" onClick={submit} disabled={busy} className="inline-flex h-12 items-center justify-center rounded-xl bg-brand-700 px-6 text-[15px] font-semibold text-white hover:bg-brand-800 disabled:opacity-60">{busy ? 'Sending…' : 'Send request'}</button>
          </div>
        </>
      }
    >
      <div className="space-y-6">
        <fieldset>
          <legend className={heading}>What’s the reason?</legend>
          <div className="mt-2 divide-y divide-line rounded-2xl ring-1 ring-line">
            {REASONS.map((r) => (
              <label key={r.id} className="flex min-h-12 cursor-pointer items-center gap-3 px-4 text-[15px]">
                <input type="radio" name={`${id}-reason`} checked={reason?.id === r.id} onChange={() => { setReason(r); setErrors({}); }} className="size-5 accent-brand-700" /> {r.label}
              </label>
            ))}
          </div>
          {problem('reason')}
        </fieldset>

        {reason ? (
          <>
            <fieldset>
              <legend className={heading}>Which items?</legend>
              <ul className="mt-1 divide-y divide-line">
                {items.map((item) => {
                  const can = open(item);
                  const quantity = can ? chosen[item.id] ?? 0 : 0;
                  return (
                    <li key={item.id} className="flex items-center gap-3 py-3">
                      <label className={`flex min-h-11 min-w-0 flex-1 items-center gap-3 ${can ? 'cursor-pointer' : 'text-muted'}`}>
                        <input type="checkbox" checked={quantity > 0} disabled={!can} onChange={(e) => choose(item, e.target.checked ? item.left : 0)} className="size-5 shrink-0 accent-brand-700" />
                        <span className="min-w-0 text-[15px]">
                          <span className="block font-medium">{item.name}</span>
                          <span className="block text-[13px] text-muted">
                            {can ? `${item.left} ${item.unit} · ${money(item.each)} each${changedMind && item.until ? ` · until ${day(item.until)}` : ''}` : item.until ? `The time to change your mind ended ${day(item.until)}` : 'Can’t be sent back for a change of mind'}
                          </span>
                        </span>
                      </label>
                      {quantity > 0 && item.left > 1 ? (
                        <span className="flex shrink-0 items-center rounded-xl ring-1 ring-line">
                          <button type="button" aria-label={`One less ${item.name}`} disabled={quantity <= 1} onClick={() => choose(item, quantity - 1)} className="grid size-11 place-items-center text-lg disabled:opacity-30">−</button>
                          <span aria-live="polite" className="min-w-6 text-center text-[15px] font-semibold tabular-nums">{quantity}</span>
                          <button type="button" aria-label={`One more ${item.name}`} disabled={quantity >= item.left} onClick={() => choose(item, quantity + 1)} className="grid size-11 place-items-center text-lg disabled:opacity-30">+</button>
                        </span>
                      ) : null}
                    </li>
                  );
                })}
              </ul>
              {problem('quantities')}
            </fieldset>

            <div>
              <label htmlFor={`${id}-details`} className={heading}>{changedMind ? 'Anything to add?' : reason.id === 'other' ? 'Tell us your reason' : 'What’s wrong?'} {changedMind ? <span className="font-normal text-muted">(optional)</span> : null}</label>
              <textarea id={`${id}-details`} rows={3} maxLength={1000} value={details} onChange={(e) => { setDetails(e.target.value); clear('details'); }} aria-invalid={Boolean(errors.details)} className={`mt-2 w-full rounded-xl border bg-white px-4 py-3 text-[16px] focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-100 ${errors.details ? 'border-red-400' : 'border-line'}`} />
              {problem('details')}
            </div>

              <div>
                <p className={heading}>Photos {reason.photo && policy.photo ? null : <span className="font-normal text-muted">(optional)</span>}</p>
                <p id={`${id}-photos`} className="mt-0.5 text-[13px] text-muted">Up to {MAX_PHOTOS} photos. JPG, PNG or WebP, {MAX_MB} MB each.</p>
                <div className="mt-3 flex flex-wrap gap-3">
                  {photos.map((p, i) => (
                    <span key={p.url} className="relative">
                      <img src={p.url} alt={`Your photo ${i + 1}`} className="size-20 rounded-xl object-cover ring-1 ring-line" />
                      <button type="button" aria-label={`Remove photo ${i + 1}`} onClick={() => setPhotos(photos.filter((x) => x !== p))} className="absolute -right-2 -top-2 grid size-7 place-items-center rounded-full bg-ink text-white"><X className="size-4" aria-hidden="true" /></button>
                    </span>
                  ))}
                  {photos.length < MAX_PHOTOS ? (
                    <label className="grid size-20 cursor-pointer place-items-center rounded-xl border border-dashed border-line text-brand-700 focus-within:ring-4 focus-within:ring-brand-100 hover:border-brand-300">
                      <Camera className="size-6" aria-hidden="true" />
                      <span className="sr-only">Add photos</span>
                      <input type="file" accept="image/jpeg,image/png,image/webp" multiple aria-describedby={`${id}-photos`} className="sr-only" onChange={(e) => { void addPhotos(e.target.files); e.target.value = ''; }} />
                    </label>
                  ) : null}
                </div>
                {problem('photos')}
              </div>

            {changedMind && policy.conditions.length ? (
              <div className="rounded-2xl bg-brand-50 p-4 text-sm">
                <ul className="space-y-1.5">
                  {policy.conditions.map((c) => <li key={c} className="flex gap-2"><Check className="mt-0.5 size-4 shrink-0 text-brand-700" aria-hidden="true" />{c}</li>)}
                </ul>
                <label className="mt-3 flex min-h-11 cursor-pointer items-center gap-3 border-t border-brand-100 pt-3 font-semibold">
                  <input type="checkbox" checked={agree} onChange={(e) => { setAgree(e.target.checked); clear('agree'); }} className="size-5 accent-brand-700" /> My items meet these conditions
                </label>
                {problem('agree')}
              </div>
            ) : null}
          </>
        ) : null}
      </div>
    </Sheet>
  );
}
