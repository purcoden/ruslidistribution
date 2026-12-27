import food1 from './logos/ana-food-64.png';
import food2 from './logos/ana-food-128.png';
import food3 from './logos/ana-food-192.png';
import furniture1 from './logos/ana-furniture-64.png';
import furniture2 from './logos/ana-furniture-128.png';
import furniture3 from './logos/ana-furniture-192.png';
import shop1 from './logos/ana-shop-64.png';
import shop2 from './logos/ana-shop-128.png';
import shop3 from './logos/ana-shop-192.png';

// The portrait logos in public/images/brand laid out sideways, so the name stays readable in a header.
// Drawn at the exact size for 1x, 2x and 3x screens: browsers blur a large picture scaled down this far.
const LOGOS = {
  food: { files: [food1, food2, food3], width: 134 },
  furniture: { files: [furniture1, furniture2, furniture3], width: 152 },
  grocery: { files: [shop1, shop2, shop3], width: 126 },
};

export function HeaderLogo({ shop, className = '' }: { shop: keyof typeof LOGOS; className?: string }) {
  const { files, width } = LOGOS[shop];
  return <img src={files[1]} srcSet={files.map((file, i) => `${file} ${i + 1}x`).join(', ')} width={width} height={64} alt="" className={`h-14 w-auto shrink-0 md:h-16 ${className}`} />;
}
