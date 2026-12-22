import bannerLiving from '../assets/images/banner-living.jpg';
import bannerRoom from '../assets/images/banner-room.jpg';
import armchair from '../assets/images/stand-in-armchair.jpg';
import bed from '../assets/images/stand-in-bed.jpg';
import chair from '../assets/images/stand-in-chair.jpg';
import lamp from '../assets/images/stand-in-lamp.jpg';
import lounge from '../assets/images/stand-in-lounge.jpg';
import sofa from '../assets/images/stand-in-sofa.jpg';
import storage from '../assets/images/stand-in-storage.jpg';
import table from '../assets/images/stand-in-table.jpg';

export const banners = { main: bannerLiving, second: bannerRoom };

// Stand-in photos for products that have none yet, matched on the product or category name.
const STAND_INS = [
  [/sofa|couch|sectional/, sofa],
  [/arm ?chair|recliner/, armchair],
  [/lounge|accent/, lounge],
  [/chair|stool|seat|bench/, chair],
  [/table|desk|console/, table],
  [/bed|mattress|bedroom/, bed],
  [/storage|cabinet|shel|drawer|sideboard|bookcase|wardrobe/, storage],
  [/lamp|light|pendant/, lamp],
];

export function standInImage(...names) {
  const text = names.filter(Boolean).join(' ').toLowerCase();
  return STAND_INS.find(([pattern]) => pattern.test(text))?.[1] ?? lounge;
}
