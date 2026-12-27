/** Items of a placed order under the person they go to. */
export function OrderDestinations({ order, money }) {
  return (
    <ul className="space-y-3">
      {order.destinations.map((to) => (
        <li key={to.id} className="rounded-2xl bg-white p-4 text-left text-sm ring-1 ring-line">
          <div className="flex items-start justify-between gap-3">
            <p className="font-semibold">{to.recipient}</p>
            {to.status ? <span className="shrink-0 rounded-full bg-cream px-2.5 py-0.5 text-[11px] font-semibold text-muted">{to.status}</span> : null}
          </div>
          <p className="text-muted">{to.line}</p>
          {to.phone || to.email ? <p className="break-words text-muted">{[to.phone, to.email].filter(Boolean).join(' · ')}</p> : null}
          <ul className="mt-2.5 space-y-1 border-t border-line pt-2.5">
            {order.items.filter((i) => i.destinationId === to.id).map((item) => (
              <li key={item.productId} className="flex justify-between gap-4">
                <span>{item.quantity} × {item.name}</span>
                <span className="font-semibold tabular-nums">{money(item.lineTotal)}</span>
              </li>
            ))}
          </ul>
        </li>
      ))}
    </ul>
  );
}
