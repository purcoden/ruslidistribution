import food1 from './logos/ana-food-64.png';
import food2 from './logos/ana-food-128.png';
import food3 from './logos/ana-food-192.png';
import foodLight1 from './logos/ana-food-light-64.png';
import foodLight2 from './logos/ana-food-light-128.png';
import foodLight3 from './logos/ana-food-light-192.png';
import furniture1 from './logos/ana-furniture-64.png';
import furniture2 from './logos/ana-furniture-128.png';
import furniture3 from './logos/ana-furniture-192.png';
import furnitureLight1 from './logos/ana-furniture-light-64.png';
import furnitureLight2 from './logos/ana-furniture-light-128.png';
import furnitureLight3 from './logos/ana-furniture-light-192.png';
import shop1 from './logos/ana-shop-64.png';
import shop2 from './logos/ana-shop-128.png';
import shop3 from './logos/ana-shop-192.png';
import shopLight1 from './logos/ana-shop-light-64.png';
import shopLight2 from './logos/ana-shop-light-128.png';
import shopLight3 from './logos/ana-shop-light-192.png';

// The portrait logos in public/images/brand laid out sideways, so the name stays readable in a header or footer.
// Drawn at the exact size for 1x, 2x and 3x screens: browsers blur a large picture scaled down this far.
const LOGOS = {
  food: { width: 134, files: [food1, food2, food3], light: [foodLight1, foodLight2, foodLight3] },
  furniture: { width: 152, files: [furniture1, furniture2, furniture3], light: [furnitureLight1, furnitureLight2, furnitureLight3] },
  grocery: { width: 126, files: [shop1, shop2, shop3], light: [shopLight1, shopLight2, shopLight3] },
};

/** "light" has white and bright lettering, for dark backgrounds. */
export function ShopLogo({ shop, light = false, size = 'h-14 md:h-16' }: { shop: keyof typeof LOGOS; light?: boolean; size?: string }) {
  const logo = LOGOS[shop];
  const files = light ? logo.light : logo.files;
  return <img src={files[1]} srcSet={files.map((file, i) => `${file} ${i + 1}x`).join(', ')} width={logo.width} height={64} alt="" className={`w-auto shrink-0 ${size}`} />;
}
