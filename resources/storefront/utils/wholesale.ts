import {
  AuthUser,
  CheckoutFormInput,
  CustomerTier,
  PartnerFormInput,
  Product,
  ProductCategory,
  WholesaleUnit,
} from '../types/distributor';

export function roundCents(amount: number): number {
  const safe = Number.isFinite(amount) ? amount : 0;
  return Math.round((safe + Number.EPSILON) * 100) / 100;
}

export function formatCurrency(amount: number): string {
  const safe = roundCents(amount);
  return `A$${safe.toLocaleString('en-AU', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`;
}

export const formatRupiah = formatCurrency;

export interface PaginatedResult<T> {
  pageItems: T[];
  currentPage: number;
  totalPages: number;
  startIndex: number;
  endIndex: number;
  totalItems: number;
}

export function paginateItems<T>(
  items: T[],
  page: number,
  pageSize: number
): PaginatedResult<T> {
  const safeSize = Math.max(1, Math.floor(pageSize));
  const totalItems = items.length;
  const totalPages = Math.max(1, Math.ceil(totalItems / safeSize));
  const currentPage = Math.min(Math.max(1, Math.floor(page)), totalPages);
  const start = (currentPage - 1) * safeSize;
  const pageItems = items.slice(start, start + safeSize);

  return {
    pageItems,
    currentPage,
    totalPages,
    startIndex: totalItems === 0 ? 0 : start + 1,
    endIndex: totalItems === 0 ? 0 : start + pageItems.length,
    totalItems,
  };
}

export function getTierLabel(tier: CustomerTier): string {
  switch (tier) {
    case 'grosir':
      return 'Wholesale partner';
    case 'agen':
      return 'Reseller partner';
    case 'retail':
    default:
      return 'Trade customer';
  }
}

export function getPriceModeLabel(tier: CustomerTier): string {
  switch (tier) {
    case 'grosir':
      return 'Wholesale price';
    case 'agen':
      return 'Reseller price';
    case 'retail':
    default:
      return 'Trade price';
  }
}

export function canViewWholesalePricing(user: AuthUser | null): boolean {
  return Boolean(user);
}

/**
 * Display price per unit, as the server priced it for this customer. Carton prices follow the quantity breaks.
 * Basket totals always come from the server quote; this is only for showing prices on product cards.
 */
export function getUnitPrice(
  product: Product,
  unit: WholesaleUnit,
  quantity: number,
  _customerTier?: CustomerTier
): number {
  const qty = Math.max(1, quantity);
  if (unit === 'pack') return roundCents(product.pricePerPack);

  let cartonPrice = product.pricePerCarton;
  const sortedTiers = [...product.tiers].sort((a, b) => b.minQty - a.minQty);
  for (const tier of sortedTiers) {
    if (qty >= tier.minQty) {
      cartonPrice = tier.pricePerCarton;
      break;
    }
  }
  return roundCents(cartonPrice);
}

/** Price before the customer's level or quantity price (for strike-through). */
export function getBaseUnitPrice(product: Product, unit: WholesaleUnit): number {
  return unit === 'carton' ? product.listPricePerCarton : product.listPricePerPack;
}

export function unitLabel(product: Product | undefined, unit: WholesaleUnit): string {
  if (!product) return unit === 'carton' ? 'Carton' : 'Pack';
  return unit === 'carton' ? product.cartonUnitName : product.packUnitName;
}

/** How many of a unit can be ordered now. */
export function stockFor(product: Product, unit: WholesaleUnit): number {
  return unit === 'carton' ? product.stockCartons : product.stockPacks;
}

/** "12 cartons in stock", "6 packs in stock" when less than a carton is left, or "Out of stock". */
export function stockLabel(product: Product): string {
  if (product.stockCartons >= 1) {
    return `${product.stockCartons} ${plural(product.cartonUnitName, product.stockCartons)} in stock`;
  }
  if (product.stockPacks > 0) return `${product.stockPacks} ${plural(product.packUnitName, product.stockPacks)} in stock`;
  return 'Out of stock';
}

export function plural(word: string, n: number): string {
  const w = word.toLowerCase();
  return n === 1 || w.endsWith('s') ? w : `${w}s`;
}

export function calculateChange(
  total: number,
  cashPaid: number
): { isSufficient: boolean; change: number; shortfall: number } {
  const safeTotalCents = Math.max(0, Math.round((Number.isFinite(total) ? total : 0) * 100));
  const safePaidCents = Math.max(0, Math.round((Number.isFinite(cashPaid) ? cashPaid : 0) * 100));
  if (safePaidCents >= safeTotalCents) {
    return {
      isSufficient: true,
      change: (safePaidCents - safeTotalCents) / 100,
      shortfall: 0,
    };
  }
  return {
    isSufficient: false,
    change: 0,
    shortfall: (safeTotalCents - safePaidCents) / 100,
  };
}

export function validatePartnerForm(
  input: PartnerFormInput
): Record<string, string> {
  const errors: Record<string, string> = {};
  if (!input.name.trim()) {
    errors.name = 'Store or wholesaler name is required.';
  }
  if (!input.ownerName.trim()) {
    errors.ownerName = 'Owner or contact name is required.';
  }
  const cleanPhone = input.phone.replace(/[^\d+]/g, '');
  if (cleanPhone.length < 9) {
    errors.phone = 'Mobile or phone number must be at least 9 digits.';
  }
  if (!input.city.trim()) {
    errors.city = 'Suburb or delivery area is required.';
  }
  if (!input.address.trim()) {
    errors.address = 'Full delivery address is required.';
  }
  if (!Number.isFinite(input.creditLimit) || input.creditLimit < 0) {
    errors.creditLimit = 'Account credit limit cannot be negative.';
  }
  return errors;
}

export function validateCheckoutForm(
  input: CheckoutFormInput
): Record<string, string> {
  const errors: Record<string, string> = {};
  if (!input.storeName.trim()) {
    errors.storeName = 'Store or customer name is required.';
  }
  const cleanPhone = input.phone.replace(/[^\d+]/g, '');
  if (cleanPhone.length < 9) {
    errors.phone = 'Mobile or phone number must be at least 9 digits.';
  }
  if (
    input.deliveryMethod === 'delivery' &&
    !input.address.trim()
  ) {
    errors.address = 'Delivery address is required.';
  }
  return errors;
}

export function validateLoginForm(input: {
  email: string;
  password: string;
}): Record<string, string> {
  const errors: Record<string, string> = {};
  if (!input.email.trim() || !input.email.includes('@')) {
    errors.email = 'Please enter a valid email address.';
  }
  if (!input.password) {
    errors.password = 'Please enter your password.';
  }
  return errors;
}

export function validateRegisterForm(input: {
  name: string;
  storeName: string;
  email: string;
  phone: string;
  password: string;
  confirmPassword: string;
}): Record<string, string> {
  const errors: Record<string, string> = {};
  if (!input.name.trim()) errors.name = 'Full name is required.';
  if (!input.storeName.trim())
    errors.storeName = 'Store or business name is required.';
  if (!input.email.trim() || !input.email.includes('@'))
    errors.email = 'Please enter a valid email address.';
  if (input.phone.replace(/[^\d+]/g, '').length < 9)
    errors.phone = 'Mobile number must be at least 9 digits.';
  if (input.password.length < 10 || !/[a-z]/i.test(input.password) || !/\d/.test(input.password))
    errors.password = 'Use at least 10 characters with letters and numbers.';
  if (input.confirmPassword !== input.password)
    errors.confirmPassword = 'Passwords do not match.';
  return errors;
}

export function validateForgotPasswordForm(email: string): string {
  if (!email.trim() || !email.includes('@')) {
    return 'Please enter a valid registered email address.';
  }
  return '';
}

export interface WholesaleEnquiryInput {
  fullName: string;
  businessName: string;
  email: string;
  phone: string;
  notes: string;
}

export function validateWholesaleEnquiryForm(
  input: WholesaleEnquiryInput
): Record<string, string> {
  const errors: Record<string, string> = {};
  if (!input.fullName.trim()) {
    errors.fullName = 'Full name is required.';
  }
  if (!input.businessName.trim()) {
    errors.businessName = 'Store or business name is required.';
  }
  if (!input.email.trim() || !input.email.includes('@')) {
    errors.email = 'Please enter a valid business email.';
  }
  if (input.phone.replace(/[^\d+]/g, '').length < 9) {
    errors.phone = 'Mobile or phone number must be at least 9 digits.';
  }
  if (!input.notes.trim()) {
    errors.notes = 'Please briefly describe your store or carton stock needs.';
  }
  return errors;
}

export interface PromoCountdown {
  days: string;
  hours: string;
  minutes: string;
  seconds: string;
  totalMs: number;
  expired: boolean;
}

export function getPromoTimeRemaining(
  targetMs: number,
  nowMs: number = Date.now()
): PromoCountdown {
  const diff = Math.max(0, Math.floor(targetMs - nowMs));
  if (diff === 0) {
    return {
      days: '00',
      hours: '00',
      minutes: '00',
      seconds: '00',
      totalMs: 0,
      expired: true,
    };
  }
  const totalSeconds = Math.floor(diff / 1000);
  const days = Math.floor(totalSeconds / 86400);
  const hours = Math.floor((totalSeconds % 86400) / 3600);
  const minutes = Math.floor((totalSeconds % 3600) / 60);
  const seconds = totalSeconds % 60;

  const pad = (n: number) => String(n).padStart(2, '0');
  return {
    days: pad(days),
    hours: pad(hours),
    minutes: pad(minutes),
    seconds: pad(seconds),
    totalMs: diff,
    expired: false,
  };
}

export type ProductSortOption =
  | 'featured'
  | 'stock'
  | 'name'
  | 'price-asc'
  | 'price-desc';

export function sortProducts(
  products: Product[],
  sortBy: ProductSortOption,
  customerTier: CustomerTier = 'retail'
): Product[] {
  if (sortBy === 'stock') {
    return [...products].sort((a, b) => b.stockCartons - a.stockCartons);
  }
  if (sortBy === 'name') {
    return [...products].sort((a, b) => a.name.localeCompare(b.name));
  }
  if (sortBy === 'price-asc') {
    return [...products].sort(
      (a, b) =>
        getUnitPrice(a, 'carton', 1, customerTier) -
        getUnitPrice(b, 'carton', 1, customerTier)
    );
  }
  if (sortBy === 'price-desc') {
    return [...products].sort(
      (a, b) =>
        getUnitPrice(b, 'carton', 1, customerTier) -
        getUnitPrice(a, 'carton', 1, customerTier)
    );
  }
  return products;
}

export function filterPosProducts(
  products: Product[],
  selectedCategory: 'All' | ProductCategory,
  searchQuery: string
): Product[] {
  const tokens = searchQuery
    .trim()
    .toLowerCase()
    .split(/\s+/)
    .filter(Boolean);

  return products.filter((p) => {
    if (selectedCategory !== 'All' && p.category !== selectedCategory) {
      return false;
    }
    if (tokens.length === 0) return true;

    const haystack = [
      p.name,
      p.sku,
      p.barcode,
      p.category,
      p.netWeight,
      p.brand,
      p.origin,
      p.description,
      p.ingredients,
    ]
      .join(' ')
      .toLowerCase();

    return tokens.every((token) => haystack.includes(token));
  });
}


