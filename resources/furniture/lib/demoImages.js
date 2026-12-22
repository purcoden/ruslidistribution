import bannerArmchair from '../assets/images/banner-armchair.jpg';
import bannerSofa from '../assets/images/banner-sofa.jpg';
import bedFrame from '../assets/images/bed-frame.jpg';
import coffeeTable from '../assets/images/coffee-table.jpg';
import diningChair from '../assets/images/dining-chair.jpg';
import loungeChair from '../assets/images/lounge-chair.jpg';
import modernArmchair from '../assets/images/modern-armchair.jpg';
import modernSofa from '../assets/images/modern-sofa.jpg';

export const banners = { armchair: bannerArmchair, sofa: bannerSofa };

// Stand-in photos for products that have none yet, matched on the product or category name.
const STAND_INS = [
  [/sofa|couch|sectional/, modernSofa],
  [/arm ?chair|lounge|recliner/, modernArmchair],
  [/chair|stool|seat|bench/, diningChair],
  [/table|desk|console/, coffeeTable],
  [/bed|mattress|bedroom/, bedFrame],
];

export function standInImage(...names) {
  const text = names.filter(Boolean).join(' ').toLowerCase();
  return STAND_INS.find(([pattern]) => pattern.test(text))?.[1] ?? loungeChair;
}
