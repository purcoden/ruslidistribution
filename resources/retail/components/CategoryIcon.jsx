import { LayoutGrid } from 'lucide-react';
import { brand } from '../lib/brand';

export function iconFor(category = '') {
  const name = category.toLowerCase();
  return brand.icons.find(([pattern]) => pattern.test(name))?.[1] ?? brand.icon;
}

export function CategoryIcon({ category, all = false, ...props }) {
  const Icon = all ? LayoutGrid : iconFor(category);
  return <Icon aria-hidden="true" {...props} />;
}
