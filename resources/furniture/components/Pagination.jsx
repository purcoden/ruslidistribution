import { ChevronLeft, ChevronRight } from 'lucide-react';

/** Page numbers with the first, last and two around the current one; gaps shown as "…". */
function pages(current, total) {
  const set = new Set([1, total, current - 1, current, current + 1].filter((n) => n >= 1 && n <= total));
  const list = [...set].sort((a, b) => a - b);
  const out = [];
  list.forEach((n, i) => {
    if (i && n - list[i - 1] > 1) out.push(`gap-${n}`);
    out.push(n);
  });
  return out;
}

export function Pagination({ page, total, onChange, label = 'Pages' }) {
  if (total <= 1) return null;
  const go = (n) => onChange(Math.min(total, Math.max(1, n)));
  const arrow = 'grid size-11 place-items-center rounded-xl ring-1 ring-line transition disabled:opacity-40 enabled:hover:bg-cream';
  return (
    <nav aria-label={label} className="mt-8 flex items-center justify-center gap-1.5 md:mt-10">
      <button type="button" onClick={() => go(page - 1)} disabled={page === 1} aria-label="Previous page" className={arrow}>
        <ChevronLeft className="size-5" aria-hidden="true" />
      </button>
      <p className="px-3 text-sm font-semibold sm:hidden">
        Page {page} of {total}
      </p>
      <ul className="hidden items-center gap-1.5 sm:flex">
        {pages(page, total).map((n) =>
          typeof n === 'string' ? (
            <li key={n} className="w-6 text-center text-muted" aria-hidden="true">…</li>
          ) : (
            <li key={n}>
              <button
                type="button"
                onClick={() => go(n)}
                aria-current={n === page ? 'page' : undefined}
                aria-label={`Page ${n}`}
                className={`grid size-11 place-items-center rounded-xl text-sm font-semibold tabular-nums transition ${n === page ? 'bg-brand-700 text-white' : 'ring-1 ring-line hover:bg-cream'}`}
              >
                {n}
              </button>
            </li>
          ),
        )}
      </ul>
      <button type="button" onClick={() => go(page + 1)} disabled={page === total} aria-label="Next page" className={arrow}>
        <ChevronRight className="size-5" aria-hidden="true" />
      </button>
    </nav>
  );
}

/** Slice of a list for a 1-based page, with the page clamped to what exists. */
export function paginate(list, page, size) {
  const total = Math.max(1, Math.ceil(list.length / size));
  const current = Math.min(total, Math.max(1, Number.parseInt(page, 10) || 1));
  return { items: list.slice((current - 1) * size, current * size), page: current, total, from: list.length ? (current - 1) * size + 1 : 0, to: Math.min(list.length, current * size) };
}
