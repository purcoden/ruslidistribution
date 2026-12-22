import React, { useEffect, useMemo, useState } from 'react';
import {
  ArrowLeft,
  ChevronLeft,
  ChevronRight,
  Lock,
  Plus,
  Search,
  SlidersHorizontal,
} from 'lucide-react';
import whitePeppercornsImg from '../assets/images/white_peppercorns.jpg';
import {
  AppView,
  AuthUser,
  CustomerTier,
  Product,
  ProductCategory,
  WholesaleUnit,
} from '../types/distributor';
import {
  canViewWholesalePricing,
  formatCurrency,
  getUnitPrice,
  paginateItems,
  ProductSortOption,
  sortProducts,
  stockLabel,
} from '../utils/wholesale';
import { SnackArtwork } from './SnackArtwork';

interface CategoriesViewProps {
  products: Product[];
  selectedCategory: 'All' | ProductCategory;
  showProducts: boolean;
  initialSearchQuery?: string;
  customerTier: CustomerTier;
  currentUser: AuthUser | null;
  onOpenCategoryProducts: (
    category: 'All' | ProductCategory,
    searchQuery?: string
  ) => void;
  onBackToCategories: () => void;
  onSelectProduct: (product: Product) => void;
  /** False when it could not be added; the app explains why. */
  onAddToCart: (productId: string, unit: WholesaleUnit, quantity: number) => boolean;
  onNavigate: (view: AppView) => void;
  onBackHome: () => void;
}

const PRODUCTS_PER_PAGE = 20;

const KNOWN_CATEGORIES: {
  id: ProductCategory;
  shortLabel: string;
  subtitle: string;
  bgTint: string;
}[] = [
  {
    id: 'Fish Crackers (Getes)',
    shortLabel: 'Fish Crackers (Getes)',
    subtitle: 'Bangka Long Fish Crackers & Fish Ball Crackers (120g & 250g)',
    bgTint: 'bg-[#FFF5E8]',
  },
  {
    id: 'Spices & Peppercorns',
    shortLabel: 'Spices & Peppercorns',
    subtitle: '100% Bangka White Peppercorns 600g, 6kg Box & Ground Pepper 75g',
    bgTint: 'bg-[#EEF6E1]',
  },
  {
    id: 'Potato Chips & Snacks',
    shortLabel: 'Potato Chips & Snacks',
    subtitle: 'Crispy Dried Shrimp Potato Chips (Keripik Kentang Ebi) 200g',
    bgTint: 'bg-[#FFF0E5]',
  },
  {
    id: 'Crispy Shallots & Pantry',
    shortLabel: 'Crispy Shallots & Pantry',
    subtitle: 'Golden Indonesian Fried Shallots (Bawang Goreng) 200g',
    bgTint: 'bg-[#FEF7E8]',
  },
];

export const CategoriesView: React.FC<CategoriesViewProps> = ({
  products,
  selectedCategory,
  showProducts,
  initialSearchQuery = '',
  customerTier,
  currentUser,
  onOpenCategoryProducts,
  onBackToCategories,
  onSelectProduct,
  onAddToCart,
  onNavigate,
  onBackHome,
}) => {
  const [directorySearch, setDirectorySearch] = useState(initialSearchQuery);
  const [searchQuery, setSearchQuery] = useState(initialSearchQuery);
  const [sortBy, setSortBy] = useState<ProductSortOption>('featured');
  const [showSortOptions, setShowSortOptions] = useState(false);
  const [currentPage, setCurrentPage] = useState(1);
  const [justAddedId, setJustAddedId] = useState<string | null>(null);

  const canSeePrices = canViewWholesalePricing(currentUser);

  useEffect(() => {
    setCurrentPage(1);
  }, [selectedCategory, searchQuery, sortBy]);

  const filteredProducts = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    const list = products.filter((p) => {
      const catOk =
        selectedCategory === 'All' || p.category === selectedCategory;
      const qOk =
        !q ||
        p.name.toLowerCase().includes(q) ||
        p.sku.toLowerCase().includes(q) ||
        p.brand.toLowerCase().includes(q) ||
        p.category.toLowerCase().includes(q) ||
        (p.ingredients?.toLowerCase().includes(q) ?? false);
      return catOk && qOk;
    });
    return sortProducts(list, sortBy, customerTier);
  }, [products, searchQuery, selectedCategory, sortBy, customerTier]);

  const pagination = useMemo(
    () => paginateItems(filteredProducts, currentPage, PRODUCTS_PER_PAGE),
    [filteredProducts, currentPage]
  );

  // Categories come from the catalogue; the four house ranges keep their own wording and tint.
  const CATEGORY_META = useMemo(() => {
    const names = [...new Set(products.map((p) => p.category))];
    return names.map(
      (name) =>
        KNOWN_CATEGORIES.find((c) => c.id === name) ?? {
          id: name,
          shortLabel: name,
          subtitle: `${products.filter((p) => p.category === name).length} products`,
          bgTint: 'bg-[#F3F1EA]',
        }
    );
  }, [products]);

  const activeCategoryMeta = CATEGORY_META.find(
    (c) => c.id === selectedCategory
  );

  const handleQuickAdd = (product: Product) => {
    if (!onAddToCart(product.id, 'carton', 1)) return;
    setJustAddedId(product.id);
    setTimeout(() => {
      setJustAddedId((curr) => (curr === product.id ? null : curr));
    }, 800);
  };

  const handleDirectorySearchSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    onOpenCategoryProducts('All', directorySearch.trim());
  };

  const handlePageChange = (page: number) => {
    setCurrentPage(page);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  /* ==================== STEP 1: CATEGORY DIRECTORY ONLY (NO PRODUCT LIST) ==================== */
  if (!showProducts) {
    return (
      <div className="max-w-[1380px] mx-auto px-4 sm:px-6 pt-4 pb-24 md:py-8 space-y-6">
        {/* Top Bar */}
        <div className="flex items-center justify-between gap-3">
          <button
            type="button"
            onClick={onBackHome}
            aria-label="Back to home"
            className="w-10 h-10 rounded-full bg-white shadow-[0_4px_14px_-4px_rgba(16,42,28,0.1)] inline-flex items-center justify-center text-[#102A1C] hover:bg-[#F2F5F0]"
          >
            <ArrowLeft className="w-4 h-4" aria-hidden="true" />
          </button>

          <div className="text-center">
            <h1 className="font-display text-lg sm:text-2xl font-bold text-[#102A1C]">
              Product Categories
            </h1>
            <p className="hidden sm:block text-xs text-[#5D7064]">
              Select a category below to open its full ANA Foods product list
            </p>
          </div>

          <div className="w-10 h-10" aria-hidden="true" />
        </div>

        {/* Warm Cream Promo Banner */}
        <div className="bg-gradient-to-r from-[#FCEAD9] via-[#FDF2E7] to-[#FFF9F3] rounded-[24px] shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] p-5 sm:p-6 grid grid-cols-12 items-center gap-4">
          <div className="col-span-7 space-y-1.5">
            <p className="text-xs font-semibold text-[#B45309]">
              Direct From Our Range
            </p>
            <h2 className="font-display text-lg sm:text-2xl font-bold text-[#3D2514] leading-snug">
              Mix &amp; Match Bangka Crackers, Spices &amp; Pantry Packs
            </h2>
            <p className="text-xs sm:text-sm text-[#6E503B]">
              Mix any products in one order. Sign in to see your reseller or
              wholesale price and carton quantity prices.
            </p>
          </div>

          <div className="col-span-5 flex justify-end">
            <div className="w-full max-w-[200px] sm:max-w-[250px] aspect-[4/3] rounded-2xl overflow-hidden shadow-[0_10px_24px_-8px_rgba(61,37,20,0.22)] bg-[#144B27]">
              <img
                src={whitePeppercornsImg}
                alt="ANA Foods 100% Bangka White Peppercorns 600g"
                referrerPolicy="no-referrer"
                className="w-full h-full object-cover"
              />
            </div>
          </div>
        </div>

        {/* Search shortcut directly into filtered products */}
        <form
          onSubmit={handleDirectorySearchSubmit}
          className="flex items-center gap-2.5"
        >
          <div className="relative flex-1">
            <Search
              className="w-4 h-4 text-[#73847A] absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none"
              aria-hidden="true"
            />
            <input
              type="search"
              value={directorySearch}
              onChange={(e) => setDirectorySearch(e.target.value)}
              placeholder="Search product name, ingredient, or SKU across all categories..."
              aria-label="Search across categories"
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

        {/* Category Cards Grid ONLY */}
        <section aria-label="Browse categories" className="space-y-3.5">
          <div className="flex items-center justify-between gap-2">
            <h2 className="font-display text-base sm:text-lg font-bold text-[#102A1C]">
              Choose a Category
            </h2>
            <span className="text-xs font-medium text-[#5D7064] tabular-nums">
              {CATEGORY_META.length} Categories · {products.length} Total SKUs
            </span>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {/* All Products Entry Card */}
            <button
              type="button"
              onClick={() => onOpenCategoryProducts('All', '')}
              className="w-full text-left rounded-[22px] p-5 bg-[#0B3E1D] text-white shadow-[0_10px_26px_-8px_rgba(11,62,29,0.35)] hover:bg-[#0F4D25] transition-all flex items-center justify-between gap-4 min-h-[124px]"
            >
              <div className="min-w-0 space-y-1.5">
                <p className="text-[11px] font-semibold uppercase tracking-wider text-[#A8D946]">
                  Full Range
                </p>
                <h3 className="font-display text-lg font-bold">
                  All ANA Foods Products
                </h3>
                <p className="text-xs text-[#DCEAD2] line-clamp-2">
                  View every Bangka fish cracker, spice, fried shallot, and
                  shrimp chip SKU in one list.
                </p>
                <p className="text-xs font-semibold text-[#C8F26B] pt-0.5 tabular-nums">
                  View {products.length} products →
                </p>
              </div>
              <ChevronRight
                className="w-5 h-5 shrink-0 text-[#A8D946]"
                aria-hidden="true"
              />
            </button>

            {CATEGORY_META.map((cat) => {
              const catProducts = products.filter((p) => p.category === cat.id);
              const sample = catProducts[0];
              const totalStock = catProducts.reduce(
                (sum, p) => sum + p.stockCartons,
                0
              );

              return (
                <button
                  key={cat.id}
                  type="button"
                  onClick={() => onOpenCategoryProducts(cat.id, '')}
                  className="w-full text-left bg-white rounded-[22px] p-4 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] hover:shadow-[0_14px_30px_-6px_rgba(16,42,28,0.14)] hover:-translate-y-0.5 transition-all flex items-center justify-between gap-4 min-h-[124px] group"
                >
                  <div className="flex items-center gap-4 min-w-0">
                    {sample && (
                      <SnackArtwork
                        style={sample.packagingStyle}
                        accentColor={sample.accentColor}
                        secondaryColor={sample.secondaryColor}
                        brand={sample.brand}
                        weightLabel={sample.netWeight}
                        imageSrc={sample.image}
                        altText={sample.name}
                        className={`w-22 h-22 shrink-0 rounded-2xl ${cat.bgTint}`}
                      />
                    )}
                    <div className="min-w-0 space-y-1">
                      <h3 className="font-display text-base font-bold text-[#0B3E1D] group-hover:text-[#3D7B1B] transition-colors">
                        {cat.id}
                      </h3>
                      <p className="text-xs text-[#5D7064] line-clamp-2 leading-relaxed">
                        {cat.subtitle}
                      </p>
                      <p className="text-xs text-[#3D7B1B] font-semibold pt-0.5 tabular-nums">
                        {catProducts.length}{' '}
                        {catProducts.length === 1 ? 'SKU' : 'SKUs'} ·{' '}
                        {totalStock} cartons ready
                      </p>
                    </div>
                  </div>

                  <ChevronRight
                    className="w-5 h-5 shrink-0 text-[#73847A] group-hover:text-[#3D7B1B] group-hover:translate-x-0.5 transition-all"
                    aria-hidden="true"
                  />
                </button>
              );
            })}
          </div>
        </section>
      </div>
    );
  }

  /* ==================== STEP 2: SELECTED CATEGORY PRODUCT LISTING ==================== */
  return (
    <div className="max-w-[1380px] mx-auto px-4 sm:px-6 pt-4 pb-24 md:py-8 space-y-6">
      {/* Top Bar returning to Category Directory */}
      <div className="flex items-center justify-between gap-3">
        <button
          type="button"
          onClick={onBackToCategories}
          aria-label="Back to categories"
          className="inline-flex items-center gap-1.5 px-3.5 h-10 rounded-full bg-white shadow-[0_4px_14px_-4px_rgba(16,42,28,0.1)] text-xs font-semibold text-[#102A1C] hover:bg-[#EAF3DD] hover:text-[#0B3E1D] transition-colors shrink-0 whitespace-nowrap"
        >
          <ArrowLeft className="w-4 h-4" aria-hidden="true" />
          <span>Categories</span>
        </button>

        <div className="text-center min-w-0">
          <h1 className="font-display text-base sm:text-2xl font-bold text-[#102A1C] truncate">
            {selectedCategory === 'All'
              ? 'All ANA Foods Products'
              : selectedCategory}
          </h1>
          <p className="hidden sm:block text-xs text-[#5D7064] truncate">
            {activeCategoryMeta
              ? activeCategoryMeta.subtitle
              : 'Complete range of ANA Foods Bangka snacks, spices, and pantry items'}
          </p>
        </div>

        <span className="text-xs font-semibold text-[#3D7B1B] tabular-nums shrink-0 whitespace-nowrap">
          {filteredProducts.length} SKUs
        </span>
      </div>

      {/* Filter & Sort Controls for the Selected Category */}
      <section aria-label="Filter category products" className="space-y-3">
        <div className="flex items-center gap-2.5">
          <div className="relative flex-1">
            <Search
              className="w-4 h-4 text-[#73847A] absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none"
              aria-hidden="true"
            />
            <input
              type="search"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder={`Search inside ${
                selectedCategory === 'All' ? 'all products' : selectedCategory
              }...`}
              aria-label="Filter category products"
              className="w-full pl-11 pr-4 py-2.5 text-sm rounded-full bg-white shadow-[0_6px_20px_-6px_rgba(16,42,28,0.08)] text-[#102A1C] placeholder:text-[#8A9990] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B] min-h-[46px]"
            />
          </div>
          <button
            type="button"
            onClick={() => setShowSortOptions((prev) => !prev)}
            aria-label="Sort category products"
            aria-expanded={showSortOptions}
            className="w-12 h-[46px] rounded-2xl bg-[#3D7B1B] text-white inline-flex items-center justify-center shrink-0 hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/20 transition-colors"
          >
            <SlidersHorizontal className="w-4 h-4" aria-hidden="true" />
          </button>
        </div>

        {showSortOptions && (
          <div className="bg-white rounded-2xl p-4 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] flex flex-wrap items-center justify-between gap-3">
            <div className="flex flex-wrap items-center gap-2">
              <span className="text-xs font-semibold text-[#5D7064]">
                Sort Products:
              </span>
              {[
                { id: 'featured', label: 'Featured' },
                { id: 'price-asc', label: 'Price: Low to High' },
                { id: 'price-desc', label: 'Price: High to Low' },
                { id: 'stock', label: 'Most Stock' },
                { id: 'name', label: 'Name A–Z' },
              ].map((opt) => (
                <button
                  key={opt.id}
                  type="button"
                  onClick={() => setSortBy(opt.id as ProductSortOption)}
                  className={`px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors whitespace-nowrap ${
                    sortBy === opt.id
                      ? 'bg-[#3D7B1B] text-white'
                      : 'bg-[#F2F5F0] text-[#4F6356] hover:bg-[#EAF3DD] hover:text-[#0B3E1D]'
                  }`}
                >
                  {opt.label}
                </button>
              ))}
            </div>

            {!canSeePrices && (
              <button
                type="button"
                onClick={() => onNavigate('account')}
                className="text-xs font-semibold text-[#3D7B1B] hover:underline"
              >
                Sign in to unlock reseller &amp; wholesale pricing →
              </button>
            )}
          </div>
        )}
      </section>

      {/* Product Grid for ONLY the Clicked Category */}
      <section aria-label="Category products" className="space-y-5">
        {filteredProducts.length === 0 ? (
          <div className="bg-white rounded-[20px] p-8 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] text-center space-y-3">
            <p className="font-display font-bold text-[#102A1C]">
              No matching products in this category
            </p>
            <div className="flex flex-wrap items-center justify-center gap-2">
              <button
                type="button"
                onClick={() => setSearchQuery('')}
                className="px-4 py-2 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-xs font-semibold"
              >
                Clear Search Filter
              </button>
              <button
                type="button"
                onClick={onBackToCategories}
                className="px-4 py-2 rounded-full bg-[#0B3E1D] text-white text-xs font-semibold"
              >
                Back to All Categories
              </button>
            </div>
          </div>
        ) : (
          <>
            <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-3.5 sm:gap-4">
              {pagination.pageItems.map((product) => {
                const price = getUnitPrice(product, 'carton', 1, customerTier);
                const nextBreak = product.tiers.find((t) => t.minQty > 1);
                const added = justAddedId === product.id;

                return (
                  <article
                    key={product.id}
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
                        className="w-full h-40 sm:h-48"
                      />
                      <div className="space-y-0.5">
                        <p className="text-[11px] font-medium text-[#3D7B1B] truncate">
                          {product.category}
                        </p>
                        <h3 className="text-[13px] sm:text-[15px] font-semibold text-[#132A1E] line-clamp-2 leading-snug">
                          {product.name}
                        </h3>
                        <p className="text-[11px] sm:text-xs text-[#73847A] tabular-nums">
                          {product.netWeight} · {stockLabel(product)}
                        </p>
                      </div>
                    </button>

                    <div className="flex items-center justify-between gap-2 pt-0.5">
                      {canSeePrices ? (
                        <>
                          <div className="min-w-0">
                            <p className="text-[15px] sm:text-base font-bold text-[#102A1C] tabular-nums">
                              {formatCurrency(price)}
                            </p>
                            {nextBreak && (
                              <p className="text-[11px] text-[#3D7B1B] font-medium truncate tabular-nums">
                                {nextBreak.minQty}+ {formatCurrency(nextBreak.pricePerCarton)}
                              </p>
                            )}
                          </div>
                          <button
                            type="button"
                            onClick={() => handleQuickAdd(product)}
                            aria-label={`Add ${product.name} to cart`}
                            className={`w-9 h-9 rounded-full inline-flex items-center justify-center text-white shadow-sm shadow-[#3D7B1B]/25 transition-colors shrink-0 ${
                              added
                                ? 'bg-[#6FA207]'
                                : 'bg-[#3D7B1B] hover:bg-[#2E6113]'
                            }`}
                          >
                            <Plus className="w-4 h-4" aria-hidden="true" />
                          </button>
                        </>
                      ) : (
                        <button
                          type="button"
                          onClick={() => onNavigate('account')}
                          className="w-full py-2 px-3 rounded-xl bg-[#F4F8EE] hover:bg-[#EAF3DD] text-[#0B3E1D] text-[11px] sm:text-xs font-semibold inline-flex items-center justify-between gap-2 transition-colors"
                        >
                          <span className="truncate">Sign in for price</span>
                          <Lock
                            className="w-3.5 h-3.5 text-[#3D7B1B] shrink-0"
                            aria-hidden="true"
                          />
                        </button>
                      )}
                    </div>
                  </article>
                );
              })}
            </div>

            {/* Product Pagination Bar */}
            <nav
              aria-label="Product list pagination"
              className="bg-white rounded-[20px] px-4 py-3.5 shadow-[0_6px_20px_-6px_rgba(16,42,28,0.07)] flex flex-col sm:flex-row items-center justify-between gap-3"
            >
              <p className="text-xs font-medium text-[#5D7064] tabular-nums">
                Showing {pagination.startIndex}–{pagination.endIndex} of{' '}
                {pagination.totalItems} products
              </p>

              <div className="flex items-center gap-1.5">
                <button
                  type="button"
                  disabled={pagination.currentPage <= 1}
                  onClick={() => handlePageChange(pagination.currentPage - 1)}
                  aria-label="Previous page"
                  className="inline-flex items-center gap-1 px-3 h-9 rounded-xl border border-[#DFDBD0] bg-[#FAF8F3] text-xs font-semibold text-[#102A1C] hover:bg-[#EAF3DD] disabled:opacity-40 disabled:pointer-events-none transition-colors"
                >
                  <ChevronLeft className="w-3.5 h-3.5" aria-hidden="true" />
                  <span>Prev</span>
                </button>

                {Array.from(
                  { length: pagination.totalPages },
                  (_, idx) => idx + 1
                ).map((pageNum) => {
                  const isCurrent = pageNum === pagination.currentPage;
                  return (
                    <button
                      key={pageNum}
                      type="button"
                      onClick={() => handlePageChange(pageNum)}
                      aria-label={`Page ${pageNum}`}
                      aria-current={isCurrent ? 'page' : undefined}
                      className={`w-9 h-9 rounded-xl text-xs font-bold tabular-nums transition-colors ${
                        isCurrent
                          ? 'bg-[#0B3E1D] text-white shadow-xs'
                          : 'bg-[#FAF8F3] border border-[#DFDBD0] text-[#102A1C] hover:bg-[#EAF3DD]'
                      }`}
                    >
                      {pageNum}
                    </button>
                  );
                })}

                <button
                  type="button"
                  disabled={pagination.currentPage >= pagination.totalPages}
                  onClick={() => handlePageChange(pagination.currentPage + 1)}
                  aria-label="Next page"
                  className="inline-flex items-center gap-1 px-3 h-9 rounded-xl border border-[#DFDBD0] bg-[#FAF8F3] text-xs font-semibold text-[#102A1C] hover:bg-[#EAF3DD] disabled:opacity-40 disabled:pointer-events-none transition-colors"
                >
                  <span>Next</span>
                  <ChevronRight className="w-3.5 h-3.5" aria-hidden="true" />
                </button>
              </div>
            </nav>
          </>
        )}
      </section>
    </div>
  );
};
