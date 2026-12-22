import { Archive, Armchair, Baby, BedDouble, Flower2, LampFloor, LampDesk, LayoutGrid, Sofa, Sparkles, Tv } from 'lucide-react';

function TableIcon(props) {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={props.strokeWidth ?? 2} strokeLinecap="round" strokeLinejoin="round" {...props}>
      <path d="M3 8h18" />
      <path d="M4.5 8 3.5 19" />
      <path d="M19.5 8l1 11" />
      <path d="M7 8v5h10V8" />
    </svg>
  );
}

const MATCHES = [
  [/sofa|couch|lounge|sectional/, Sofa],
  [/arm ?chair|chair|stool|seat|bench/, Armchair],
  [/bed|mattress|bedroom/, BedDouble],
  [/table|dining/, TableIcon],
  [/desk|office|study/, LampDesk],
  [/lamp|light/, LampFloor],
  [/cabinet|storage|drawer|wardrobe|shel|book|chest|sideboard/, Archive],
  [/tv|entertainment|media/, Tv],
  [/kid|baby|nursery/, Baby],
  [/plant|outdoor|garden|patio/, Flower2],
  [/decor|accessor|mirror|rug|cushion/, Sparkles],
];

export function iconFor(category = '') {
  const name = category.toLowerCase();
  return MATCHES.find(([pattern]) => pattern.test(name))?.[1] ?? Armchair;
}

export function CategoryIcon({ category, all = false, ...props }) {
  const Icon = all ? LayoutGrid : iconFor(category);
  return <Icon aria-hidden="true" {...props} />;
}
