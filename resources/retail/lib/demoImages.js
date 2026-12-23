import { brand } from './brand';

export const banners = brand.banners;

// Stand-in photos for products that have none yet, matched on the product or category name.
export function standInImage(...names) {
  const text = names.filter(Boolean).join(' ').toLowerCase();
  return brand.standIns.find(([pattern]) => pattern.test(text))?.[1] ?? brand.standIn;
}
