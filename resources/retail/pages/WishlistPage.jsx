import { Heart } from 'lucide-react';
import { ProductGrid } from '../components/ProductCard';
import { Button, EmptyState, PageBar, PageTitle } from '../components/ui';
import { plural } from '../lib/format';
import { go } from '../lib/route';
import { useShop } from '../lib/shop';
import { brand } from '../lib/brand';

export function WishlistPage() {
  const { wishlist, customer } = useShop();
  return (
    <div className="pb-10">
      <PageBar title="Wishlist" subtitle={plural(wishlist.length, 'item')} />
      <div className="mx-auto max-w-7xl px-4 md:px-6">
        <PageTitle title="Wishlist" subtitle={`${plural(wishlist.length, brand.item[0])} you’ve saved`} />
        {!customer && wishlist.length ? (
          <p className="mt-4 rounded-2xl bg-brand-50 px-4 py-3 text-sm text-brand-900 md:mt-0 md:mb-5">
            Saved in this browser. <a href="#login?next=wishlist" className="font-semibold underline">Sign in</a> to keep your wishlist on your account.
          </p>
        ) : null}
        {wishlist.length ? (
          <ProductGrid products={wishlist} className="mt-4 md:mt-0 xl:grid-cols-5" />
        ) : (
          <EmptyState icon={Heart} title={brand.emptyWishlist} message="Tap the heart on anything you like to keep it here." action={<Button onClick={() => go('shop')}>{brand.browse}</Button>} />
        )}
      </div>
    </div>
  );
}
