import React, { useMemo, useState } from 'react';
import {
  ArrowRight,
  Award,
  CheckCircle2,
  ChevronRight,
  Fish,
  Flame,
  Lock,
  MessageCircle,
  Sparkles,
  Search,
  Store,
  Wheat,
  } from 'lucide-react';
import heroAnaBasketImg from '../assets/images/hero_ana_basket_closeup.jpg';
import {
  AppView,
  Article,
  AuthUser,
  CustomerTier,
  FeaturedPromo,
  Product,
  ProductCategory,
  WholesaleUnit,
} from '../types/distributor';
import {
  canViewWholesalePricing,
  formatCurrency,
  getPriceModeLabel,
  getUnitPrice,
} from '../utils/wholesale';
import { JournalSection } from './ArticlesView';
import { DistributorShowcaseSections } from './DistributorShowcaseSections';
import { HomePromoCountdownSection } from './HomePromoCountdownSection';
import { HomeTopProductSection } from './HomeTopProductSection';
import { useShop } from '../lib/shop';
import { PROMOTIONS } from './CategoriesView';
import { CardCartButton } from './CardCartButton';
import { SnackArtwork } from './SnackArtwork';

interface HomeStorefrontViewProps {
  products: Product[];
  articles: Article[];
  promo: FeaturedPromo | null;
  customerTier: CustomerTier;
  currentUser: AuthUser | null;
  /** False when it could not be added; the app explains why. */
  onAddToCart: (productId: string, unit: WholesaleUnit, quantity: number) => boolean;
  onSelectProduct: (product: Product) => void;
  onOpenCategories: (category?: 'All' | ProductCategory, searchQuery?: string) => void;
  onNavigate: (view: AppView) => void;
}

const QUICK_CATEGORIES: {
  id: 'All' | ProductCategory;
  label: string;
  bg: string;
  iconColor: string;
  icon: 'all' | 'fish' | 'spice' | 'chips' | 'shallot';
}[] = [
  {
    id: 'Fish Crackers',
    label: 'Fish Crackers',
    bg: 'bg-[#FFF5E5]',
    iconColor: 'text-[#B45309]',
    icon: 'fish',
  },
  {
    id: 'Spices & Peppercorns',
    label: 'Spices',
    bg: 'bg-[#EAF3DD]',
    iconColor: 'text-[#3D7B1B]',
    icon: 'spice',
  },
  {
    id: 'Potato Chips & Snacks',
    label: 'Chips & Snacks',
    bg: 'bg-[#FFF0E5]',
    iconColor: 'text-[#C2410C]',
    icon: 'chips',
  },
  {
    id: 'Crispy Shallots & Pantry',
    label: 'Pantry',
    bg: 'bg-[#FEF5E1]',
    iconColor: 'text-[#9A3412]',
    icon: 'shallot',
  },
  {
    id: 'All',
    label: 'All Products',
    bg: 'bg-[#EDF2EE]',
    iconColor: 'text-[#0B3E1D]',
    icon: 'all',
  },
];

export const HomeStorefrontView: React.FC<HomeStorefrontViewProps> = ({
  products,
  articles,
  promo,
  customerTier,
  currentUser,
  onAddToCart,
  onSelectProduct,
  onOpenCategories,
  onNavigate,
}) => {
  const [searchQuery, setSearchQuery] = useState('');

  const canSeePrices = canViewWholesalePricing(currentUser);

  // Only promotions with something to buy.
  const deals = (useShop()?.deals ?? []).filter((d) => products.some((p) => p.deals?.some((x) => x.id === d.id)));

  const quickCategories = useMemo(() => {
    const sizes = new Map<string, number>();
    products.forEach((p) => sizes.set(p.category, (sizes.get(p.category) ?? 0) + 1));
    // The biggest categories of the catalogue; ones without a look of their own get a plain tile.
    const tiles = [...sizes].sort((a, b) => b[1] - a[1]).slice(0, 4).map(([name]) =>
      QUICK_CATEGORIES.find((c) => c.id === name) ?? { id: name, label: name, bg: 'bg-[#F3F1EA]', iconColor: 'text-[#5D7064]', icon: 'all' as const });
    return [...tiles, ...QUICK_CATEGORIES.filter((c) => c.id === 'All')];
  }, [products]);

  // A full row of five, topped up from the range when fewer are marked as featured.
  const featuredProducts = useMemo(
    () => [...products.filter((p) => p.bestSeller), ...products.filter((p) => !p.bestSeller)].slice(0, 5),
    [products]
  );

  const topProduct = useMemo(() => products.find((p) => p.bestSeller) ?? products[0], [products]);

  const promoProducts = useMemo(
    () => products.filter((p) => p.bestSeller && p.id !== topProduct?.id).slice(0, 2),
    [products, topProduct]
  );

  const handleSearchSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    onOpenCategories('All', searchQuery.trim());
  };

  const renderCategoryIcon = (
    type: 'all' | 'fish' | 'spice' | 'chips' | 'shallot',
    colorClass: string
  ) => {
    switch (type) {
      case 'fish':
        return <Fish className={`w-5 h-5 ${colorClass}`} aria-hidden="true" />;
      case 'spice':
        return <Wheat className={`w-5 h-5 ${colorClass}`} aria-hidden="true" />;
      case 'chips':
        return <Sparkles className={`w-5 h-5 ${colorClass}`} aria-hidden="true" />;
      case 'shallot':
        return <Flame className={`w-5 h-5 ${colorClass}`} aria-hidden="true" />;
      case 'all':
      default:
        return <Store className={`w-5 h-5 ${colorClass}`} aria-hidden="true" />;
    }
  };

  return (
    <div className="max-w-[1380px] mx-auto px-4 sm:px-6 pt-4 pb-24 md:pb-10 space-y-6 sm:space-y-8">
      {/* Top Hero + Search Wrapper: Hero first, Search below Hero on mobile and desktop */}
      <div className="flex flex-col gap-5 sm:gap-6">
        {/* Search Bar Routing to Product Categories (Below Hero on mobile & desktop) */}
        <form
          onSubmit={handleSearchSubmit}
          className="order-2 flex items-center gap-2.5"
        >
          <div className="relative flex-1">
            <Search
              className="w-4 h-4 text-[#73847A] absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none"
              aria-hidden="true"
            />
            <input
              type="search"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder="Search products, categories, or SKU..."
              aria-label="Search ANA Foods products"
              className="w-full pl-11 pr-4 py-2.5 text-sm rounded-full bg-white shadow-[0_6px_20px_-6px_rgba(16,42,28,0.08)] text-[#102A1C] placeholder:text-[#8A9990] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B] min-h-[46px]"
            />
          </div>
          <button
            type="submit"
            className="px-5 h-[46px] rounded-full bg-[#3D7B1B] text-white text-xs sm:text-sm font-semibold inline-flex items-center justify-center shrink-0 hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/20 transition-colors whitespace-nowrap"
          >
            Search
          </button>
        </form>

        {/* Mint-to-Cream Promo Hero Banner with ANA Foods Shopping Basket */}
        <section
          aria-label="ANA Foods showcase hero"
          className="order-1 relative overflow-hidden bg-gradient-to-b md:bg-gradient-to-r from-[#CBEAD8] via-[#F2F3DC] to-[#F9DFBA] rounded-[24px] sm:rounded-[28px] shadow-[0_12px_34px_-12px_rgba(16,42,28,0.12)] px-5 py-6 sm:px-8 sm:py-8 lg:px-10 lg:py-8 grid grid-cols-1 md:grid-cols-12 gap-4 sm:gap-6 items-center"
        >
          <div className="md:col-span-6 space-y-3 sm:space-y-4 z-10">
            <p className="text-xs font-semibold text-[#0D6E48]">
              {currentUser
                ? [`Welcome back, ${currentUser.storeName}`, canSeePrices && (currentUser.tierLabel || getPriceModeLabel(customerTier))].filter(Boolean).join(' · ')
                : 'Snacks, spices & pantry food'}
            </p>
            <h1
              className="font-display text-2xl sm:text-3xl lg:text-[2.45rem] font-bold text-[#0B3E1D] leading-tight"
              style={{ textWrap: 'balance' }}
            >
              Fill Your Shelves With Flavour
            </h1>
            <p className="text-xs sm:text-sm lg:text-[15px] text-[#32523F] max-w-xl leading-relaxed">
              {canSeePrices
                ? 'Top up your best sellers or try something new. Your own prices are already on every product.'
                : 'Crunchy snacks to share, spices to cook with and pantry favourites to keep on hand. Grab a pack for home, or cartons for your shop, café or restaurant.'}
            </p>
            <div className="flex flex-wrap items-center gap-2.5 pt-1">
              <button
                type="button"
                onClick={() => onOpenCategories('All', '')}
                className="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-[#098055] text-white text-xs sm:text-sm font-semibold hover:bg-[#076643] shadow-sm shadow-[#098055]/25 transition-colors min-h-[42px] sm:min-h-[46px] whitespace-nowrap"
              >
                <span>Shop All Products</span>
                <ArrowRight
                  className="w-4 h-4"
                  aria-hidden="true"
                />
              </button>
              <button
                type="button"
                onClick={() => onNavigate('contact')}
                className="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-white/95 text-[#0B3E1D] text-xs sm:text-sm font-semibold hover:bg-white shadow-2xs transition-colors min-h-[42px] sm:min-h-[46px] whitespace-nowrap"
              >
                <MessageCircle
                  className="w-4 h-4 text-[#098055]"
                  aria-hidden="true"
                />
                <span>Contact Us</span>
              </button>
            </div>
          </div>

          <div className="md:col-span-6 flex items-end justify-center md:justify-end -mb-6 sm:-mb-8 lg:-mb-8 self-end">
            <div className="w-full max-w-[460px] md:max-w-[590px] aspect-[4/3] overflow-hidden flex items-end justify-center [mask-image:radial-gradient(ellipse_49%_78%_at_52%_68%,black_58%,transparent_99%)]">
              <img
                src={heroAnaBasketImg}
                alt="Shopping basket filled with ANA Foods products"
                referrerPolicy="no-referrer"
                className="w-full h-full object-cover object-bottom"
              />
            </div>
          </div>
        </section>
      </div>

      {/* #1 TOP Product Spotlight */}
      {topProduct && (
        <HomeTopProductSection
          product={topProduct}
          customerTier={customerTier}
          canSeePrices={canSeePrices}
          onSelectProduct={onSelectProduct}
          onAddToCart={onAddToCart}
          onSignIn={() => onNavigate('account')}
        />
      )}

      {/* Promo Products with Live Countdown */}
      {promo && (
      <HomePromoCountdownSection
        promo={promo}
        promoProducts={promoProducts}
        canSeePrices={canSeePrices}
        onSelectProduct={onSelectProduct}
        onAddToCart={onAddToCart}
        onSignIn={() => onNavigate('account')}
      />
      )}

      {deals.length > 0 && (
        <section aria-labelledby="home-promotions" className="rounded-[24px] bg-[#FCEAD9] p-5 sm:p-7 md:flex md:items-center md:justify-between md:gap-8">
          <div>
            <h2 id="home-promotions" className="font-display text-lg sm:text-2xl font-bold text-[#3D2514]">Promotions</h2>
            <ul className="mt-2 space-y-1 text-sm sm:text-base text-[#3D2514]">
              {deals.slice(0, 4).map((d) => (
                <li key={d.id}><strong className="font-semibold">{d.label}</strong> <span className="text-[#6E503B]">{d.name}</span></li>
              ))}
            </ul>
            <p className="mt-2 text-[13px] text-[#6E503B]">Taken off in your cart, no code needed.</p>
          </div>
          <button type="button" onClick={() => onOpenCategories(PROMOTIONS, '')} className="mt-4 inline-flex min-h-[46px] shrink-0 items-center gap-2 rounded-full bg-[#0B3E1D] px-6 text-sm font-semibold text-white transition-colors hover:bg-[#124926] md:mt-0">
            See the products <ArrowRight className="w-4 h-4" aria-hidden="true" />
          </button>
        </section>
      )}

      {/* Category Shortcuts (Route to Dedicated Product Categories Page) */}
      <section aria-label="Quick categories" className="space-y-3">
        <div className="flex items-center justify-between">
          <h2 className="font-display text-base sm:text-lg font-bold text-[#102A1C]">
            Shop by Category
          </h2>
          <button
            type="button"
            onClick={() => onOpenCategories('All', '')}
            className="inline-flex items-center gap-0.5 text-xs font-semibold text-[#3D7B1B] hover:underline"
          >
            <span>Open Categories Page</span>
            <ChevronRight className="w-4 h-4" aria-hidden="true" />
          </button>
        </div>

        <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-2.5">
          {quickCategories.map((cat) => (
            <button
              key={cat.id}
              type="button"
              onClick={() => onOpenCategories(cat.id, '')}
              className="flex flex-col sm:flex-row items-center justify-center gap-2 py-2.5 px-3 rounded-2xl bg-white shadow-[0_6px_18px_-6px_rgba(16,42,28,0.07)] hover:shadow-[0_10px_22px_-6px_rgba(16,42,28,0.12)] hover:-translate-y-0.5 transition-all"
            >
              <span
                className={`w-8 h-8 rounded-lg ${cat.bg} flex items-center justify-center shrink-0`}
              >
                {renderCategoryIcon(cat.icon, cat.iconColor)}
              </span>
              <span className="text-xs font-semibold text-[#102A1C] leading-tight">
                {cat.label}
              </span>
            </button>
          ))}
        </div>
      </section>

      {/* Signature ANA Foods Products */}
      {featuredProducts.length > 0 && (
        <section className="space-y-3">
          <div className="flex items-center justify-between gap-2">
            <div>
              <h2 className="font-display text-base sm:text-lg font-bold text-[#102A1C]">
                Featured Products
              </h2>
              <p className="text-xs text-[#73847A]">
                A few picks from across our range
              </p>
            </div>
            <button
              type="button"
              onClick={() => onOpenCategories('All', '')}
              className="text-xs font-semibold text-[#3D7B1B] hover:underline whitespace-nowrap"
            >
              View Full Range →
            </button>
          </div>

          <div className="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4 max-lg:[&>:nth-child(5)]:hidden">
            {featuredProducts.map((product) => {
              const price = getUnitPrice(product, 'carton', 1, customerTier);

              return (
                <article
                  key={`feat-${product.id}`}
                  className="bg-white rounded-[20px] p-3.5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] hover:shadow-[0_12px_28px_-6px_rgba(16,42,28,0.12)] hover:-translate-y-0.5 transition-all flex flex-col justify-between gap-3"
                >
                  <button
                    type="button"
                    onClick={() => onSelectProduct(product)}
                    aria-label={`View details for ${product.name}`}
                    className="text-left space-y-2.5 focus-visible:outline-none"
                  >
                    <SnackArtwork
                      style={product.packagingStyle}
                      accentColor={product.accentColor}
                      secondaryColor={product.secondaryColor}
                      brand={product.brand}
                      weightLabel={product.netWeight}
                      imageSrc={product.image}
                      altText={product.name}
                      deal={product.deals?.[0]?.label}
                      className="w-full h-36 sm:h-44"
                    />
                    <div>
                      <h3 className="text-[13px] sm:text-[15px] font-semibold text-[#132A1E] line-clamp-2 leading-snug">
                        {product.name}
                      </h3>
                      <p className="text-[11px] sm:text-xs text-[#73847A] mt-0.5">
                        {product.netWeight}
                      </p>
                    </div>
                  </button>

                  <div className="flex items-center justify-between gap-2 pt-0.5">
                    {canSeePrices ? (
                      <div>
                        <p className="text-[15px] sm:text-base font-bold text-[#102A1C] tabular-nums">
                          {product.priceFrom ? <span className="text-xs font-medium text-[#73847A]">From </span> : null}
                          {formatCurrency(price)}
                        </p>
                        <p className="text-[11px] text-[#3D7B1B] font-medium">
                          {customerTier === 'grosir'
                            ? 'Wholesale / carton'
                            : 'Reseller / carton'}
                        </p>
                      </div>
                    ) : (
                      <button
                        type="button"
                        onClick={() => onNavigate('account')}
                        className="flex-1 min-w-0 min-h-10 py-1.5 px-3 rounded-xl text-left leading-tight bg-[#F4F8EE] hover:bg-[#EAF3DD] text-[#0B3E1D] text-[11px] sm:text-xs font-semibold inline-flex items-center justify-between gap-2 transition-colors"
                      >
                        <span>Sign in for price</span>
                        <Lock
                          className="hidden sm:block w-3.5 h-3.5 text-[#3D7B1B] shrink-0"
                          aria-hidden="true"
                        />
                      </button>
                    )}
                    <CardCartButton product={product} onAddToCart={onAddToCart} />
                  </div>
                </article>
              );
            })}
          </div>
        </section>
      )}

      {/* Reseller & Wholesale Discount Tier Benefits */}
      <section
        aria-label="Reseller and wholesale discount tier benefits"
        className="bg-white rounded-[24px] p-5 sm:p-7 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] space-y-5"
      >
        <div className="flex flex-col md:flex-row md:items-end justify-between gap-3 border-b border-[#EFECE4] pb-4">
          <div className="space-y-1">
            <p className="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-[#3D7B1B]">
              <Award className="w-3.5 h-3.5" aria-hidden="true" />
              <span>Reseller &amp; Wholesale Tier Benefits</span>
            </p>
            <h2 className="font-display text-lg sm:text-2xl font-bold text-[#0B3E1D]">
              Bigger Discounts Automatically Applied When You Sign In
            </h2>
            <p className="text-xs sm:text-sm text-[#5D7064] max-w-2xl">
              Your account's price level is applied to every product once you
              sign in, together with any carton quantity prices.
            </p>
          </div>

          {!canSeePrices ? (
            <button
              type="button"
              onClick={() => onNavigate('account')}
              className="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-full bg-[#3D7B1B] hover:bg-[#2E6113] text-white text-xs sm:text-sm font-semibold shadow-sm shadow-[#3D7B1B]/25 transition-colors whitespace-nowrap shrink-0 self-start md:self-auto min-h-[42px]"
            >
              <Lock className="w-3.5 h-3.5" aria-hidden="true" />
              <span>Sign In to Unlock Tier Prices</span>
            </button>
          ) : (
            <span className="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-xs font-semibold whitespace-nowrap shrink-0 self-start md:self-auto">
              <CheckCircle2
                className="w-4 h-4 text-[#3D7B1B]"
                aria-hidden="true"
              />
              <span>Active: {getPriceModeLabel(customerTier)}</span>
            </span>
          )}
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {/* Reseller Tier Card */}
          <article
            className={`rounded-[20px] p-5 border transition-colors space-y-3.5 ${
              canSeePrices && customerTier !== 'grosir'
                ? 'bg-[#F4F8EE] border-[#3D7B1B]'
                : 'bg-[#FAF8F3] border-[#EAE6DC]'
            }`}
          >
            <div className="flex items-start justify-between gap-3">
              <div>
                <p className="text-[11px] font-semibold uppercase tracking-wider text-[#3D7B1B]">
                  Reseller Tier
                </p>
                <h3 className="font-display text-lg font-bold text-[#0B3E1D]">
                  Reseller &amp; Specialty Grocers
                </h3>
                <p className="text-xs text-[#5D7064] mt-0.5">
                  Ideal for grocers, local delis, and online pantry sellers
                </p>
              </div>
              <span className="px-3 py-1 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-xs font-bold shrink-0">
                Trade price
              </span>
            </div>

            <ul className="space-y-2 text-xs sm:text-sm text-[#1F3A2A]">
              <li className="flex items-start gap-2">
                <CheckCircle2
                  className="w-4 h-4 text-[#3D7B1B] shrink-0 mt-0.5"
                  aria-hidden="true"
                />
                <span>
                  Reseller prices on every carton &amp; pack once signed in
                </span>
              </li>
              <li className="flex items-start gap-2">
                <CheckCircle2
                  className="w-4 h-4 text-[#3D7B1B] shrink-0 mt-0.5"
                  aria-hidden="true"
                />
                <span>
                  Carton quantity prices shown on each product
                </span>
              </li>
              <li className="flex items-start gap-2">
                <CheckCircle2
                  className="w-4 h-4 text-[#3D7B1B] shrink-0 mt-0.5"
                  aria-hidden="true"
                />
                <span>
                  Mix any products from 1 carton
                </span>
              </li>
            </ul>
          </article>

          {/* Wholesale Tier Card */}
          <article
            className={`rounded-[20px] p-5 border space-y-3.5 ${
              canSeePrices && customerTier === 'grosir'
                ? 'bg-[#0B3E1D] text-white border-[#0B3E1D] ring-2 ring-[#8DBA18]'
                : 'bg-[#0B3E1D] text-white border-[#0B3E1D]'
            }`}
          >
            <div className="flex items-start justify-between gap-3">
              <div>
                <p className="text-[11px] font-semibold uppercase tracking-wider text-[#A8D946]">
                  Wholesale Tier · Best Value
                </p>
                <h3 className="font-display text-lg font-bold text-white">
                  Wholesalers &amp; Bulk Stockists
                </h3>
                <p className="text-xs text-[#D4E3CB] mt-0.5">
                  Built for supermarkets, restaurants, and bulk hospitality buyers
                </p>
              </div>
              <span className="px-3 py-1 rounded-full bg-[#3D7B1B] text-white text-xs font-bold shrink-0">
                Best price
              </span>
            </div>

            <ul className="space-y-2 text-xs sm:text-sm text-[#EAF3DD]">
              <li className="flex items-start gap-2">
                <CheckCircle2
                  className="w-4 h-4 text-[#8DBA18] shrink-0 mt-0.5"
                  aria-hidden="true"
                />
                <span>
                  Our lowest price level on every carton &amp; pack
                </span>
              </li>
              <li className="flex items-start gap-2">
                <CheckCircle2
                  className="w-4 h-4 text-[#8DBA18] shrink-0 mt-0.5"
                  aria-hidden="true"
                />
                <span>
                  Trade terms and credit limit set with our sales team
                </span>
              </li>
              <li className="flex items-start gap-2">
                <CheckCircle2
                  className="w-4 h-4 text-[#8DBA18] shrink-0 mt-0.5"
                  aria-hidden="true"
                />
                <span>
                  Master-carton supply, delivered or picked up from our warehouse
                </span>
              </li>
            </ul>
          </article>
        </div>
      </section>

      <DistributorShowcaseSections
        onNavigate={onNavigate}
        onBrowseCatalogue={() => onOpenCategories('All', '')}
      >
        <JournalSection articles={articles} />
      </DistributorShowcaseSections>
    </div>
  );
};
