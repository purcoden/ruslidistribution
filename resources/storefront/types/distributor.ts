import type { RefundPolicy } from '../../shared/Refunds';
import type { OrderProgressData } from '../../shared/OrderProgress';
import type { PayOption } from '../../shared/PayOptions';
import type { Deal, DealHintInfo } from '../../shared/Deals';
import type { PointsAccount, PointsRules, QuotedPoints } from '../../shared/Points';
import type { RecentAddress, SavedAddress } from '../../shared/useShipTo';

export type AppView =
  | 'home'
  | 'categories'
  | 'about'
  | 'contact'
  | 'articles'
  | 'article'
  | 'product-detail'
  | 'pos'
  | 'cart'
  | 'checkout'
  | 'orders'
  | 'order-detail'
  | 'partners'
  | 'wishlist'
  | 'account';

export type AuthMode = 'login' | 'register' | 'forgot' | 'reset';

export interface NextTier {
  level: string;
  by: 'orders' | 'spend';
  have: number;
  need: number;
  /** The level's general discount, 0 when it has none. */
  percent: number;
}

export type UserRole = 'mitra' | 'kasir';

export interface AuthUser {
  id: string;
  name: string;
  storeName: string;
  email: string;
  phone: string;
  role: UserRole;
  tier: CustomerTier;
  /** The price level's name, e.g. "Level 2". */
  tierLabel: string;
  /** What takes them to the next level by itself, if anything does. */
  nextTier?: NextTier | null;
  city: string;
  address: string;
  abn?: string | null;
  customerCode?: string;
  onHold?: boolean;
  creditLimit?: number | null;
  creditRemaining?: number | null;
  owing?: number;
  overdue?: number;
  paymentMethods?: { id: string; label: string }[];
  addresses?: CustomerAddress[];
  recentAddresses?: RecentAddress[];
  points?: PointsAccount | null;
  /** Agreed to email about new products. */
  news?: boolean;
  // Staff only
  canSell?: boolean;
  canManagePartners?: boolean;
  canSeeOrders?: boolean;
  maxDiscount?: number;
  /** Card payments through Square at the counter. */
  cardAtCounter?: { scan: boolean; terminal: boolean };
  canOverrideDiscount?: boolean;
  panelUrl?: string;
}

export type CustomerAddress = SavedAddress;

export interface ShopInfo {
  name: string;
  legalName: string | null;
  abn: string | null;
  phone: string | null;
  email: string | null;
  address: string;
  gstRegistered: boolean;
  pricesIncludeGst: boolean;
  gstRate: number;
  deliveryFee: number;
  freeDeliveryOver: number | null;
  /** "Free delivery within 25 km of … or with 5 or more cartons". */
  freeDelivery: string | null;
  points: PointsRules | null;
  /** Points per $1 for each level of people a customer brings in. */
  referrals: number[] | null;
  /** Null: refunds aren't asked for online. */
  refunds: RefundPolicy | null;
  deliveryMethods: { id: string; label: string }[];
  promo: FeaturedPromo | null;
  /** Promotions that apply without a code. */
  deals: (Deal & { name: string; endsOn: string | null })[];
  /** Pictures behind each page's title, by page. */
  pageImages: Record<string, string[]>;
}

export interface Article {
  slug: string;
  title: string;
  category: string | null;
  excerpt: string;
  cover: string | null;
  publishedAt: string | null;
  readMinutes: number;
}

export interface FeaturedPromo {
  code: string;
  label: string;
  percent: number;
  minSubtotal: number | null;
  endsAt: string;
}

export type ProductCategory = string;

export type WholesaleUnit = 'carton' | 'pack';

export type CustomerTier = 'retail' | 'agen' | 'grosir';

export type OrderSource = 'online' | 'pos';

export type OrderStatus =
  | 'Awaiting Approval'
  | 'Processing'
  | 'Dispatched'
  | 'Completed'
  | 'Rejected'
  | 'Cancelled';

export type PaymentStatus = 'not_invoiced' | 'awaiting' | 'unpaid' | 'partial' | 'paid' | 'overdue';

/** Server keys: account, pay_now, prepaid, cod (older orders also bank_transfer, payid). */
export type PaymentMethod = string;

/** Server keys: delivery, pickup. */
export type DeliveryMethod = string;

export type PosTender = 'cash' | 'card' | 'payid' | 'bank_transfer' | 'account' | 'scan' | 'terminal';

export interface PriceTier {
  minQty: number;
  pricePerCarton: number;
  label: string;
}

export type PackagingStyle =
  | 'pouch-chip'
  | 'wafer-box'
  | 'jar-nut'
  | 'bar-pack'
  | 'cookie-tin'
  | 'stick-pack';

export interface Product {
  /** Can be sent back for a change of mind. */
  refundable?: boolean;
  /** The variant: what goes into the cart. */
  id: string;
  /** The product it belongs to, shared by all its variants. */
  productId: string;
  productName: string;
  options: Record<string, string>;
  /** On a card that stands for several variants (see groupVariants). */
  variants?: Product[];
  /** That card's price is the lowest of different ones. */
  priceFrom?: boolean;
  sku: string;
  barcode: string;
  name: string;
  brand: string;
  category: ProductCategory;
  description: string;
  netWeight: string;
  packsPerCarton: number;
  packUnitId: number;
  cartonUnitId: number;
  packUnitName: string;
  cartonUnitName: string;
  /** This customer's price at a quantity of one. Zero when prices are hidden. */
  pricePerCarton: number;
  pricePerPack: number;
  /** Price before this customer's level or quantity price, for strike-through. */
  listPricePerCarton: number;
  listPricePerPack: number;
  tiers: PriceTier[];
  stockCartons: number;
  stockPacks: number;
  packagingStyle: PackagingStyle;
  accentColor: string;
  secondaryColor: string;
  image?: string | null;
  /** The product's main photo, for a card that stands for all its variants. */
  cover?: string | null;
  /** All photos, the main one first. */
  images?: string[];
  origin?: string | null;
  ingredients?: string | null;
  allergenNote?: string | null;
  bestSeller?: boolean;
  deals?: Deal[];
}

export interface PartnerStore {
  id: string;
  name: string;
  ownerName: string;
  phone: string;
  city: string;
  address: string;
  tier: CustomerTier;
  creditLimit: number;
  outstandingCredit: number;
  totalOrders: number;
  joinedAt: string;
  code?: string;
  status?: string;
}

export interface CartItem {
  productId: string;
  unit: WholesaleUnit;
  quantity: number;
  /** At checkout: position of the address it goes to. */
  destination?: number;
}

export interface HeldOrder {
  id: string;
  label: string;
  partnerId: string;
  items: CartItem[];
  discountPercent: number;
  createdAt: string;
}

export interface OrderLineItem {
  productId: string;
  sku: string;
  name: string;
  unit: WholesaleUnit;
  unitName?: string;
  quantity: number;
  unitPrice: number;
  lineTotal: number;
  deal?: string | null;
  dealAmount?: number;
  destinationId?: number | null;
}

export interface OrderDestination {
  id: number;
  recipient: string;
  phone: string;
  email: string;
  line: string;
  instructions: string | null;
  shippingFee: number;
  status: string | null;
}

export interface OrderInvoice {
  number: string;
  total: number;
  balance: number;
  dueDate: string | null;
  url: string;
}

export interface Order {
  id: string;
  orderNumber: string;
  invoiceNumber: string;
  paymentStatus: PaymentStatus;
  /** Still to be paid up front, and where to send it. "first" means the goods wait for it. */
  payment?: { amount: number; first: boolean; details: { label: string; value: string }[]; options?: PayOption[] } | null;
  invoices: OrderInvoice[];
  receiptUrl?: string | null;
  adminUrl?: string | null;
  customerReference?: string | null;
  source: OrderSource;
  status: OrderStatus;
  /** The steps to follow; null for counter sales and cancelled orders. */
  progress?: OrderProgressData | null;
  /** Up to three photos of what was ordered, for the picture. */
  photos: string[];
  partnerId: string;
  storeName: string;
  customerPhone: string;
  deliveryAddress: string;
  destinations?: OrderDestination[];
  customerTier: CustomerTier;
  items: OrderLineItem[];
  subtotal: number;
  tierSavings: number;
  discountPercent: number;
  discountAmount: number;
  promoCode?: string | null;
  dealsAmount?: number;
  pointsUsed?: number;
  pointsAmount?: number;
  /** All GST of the order, the delivery's included. */
  ppnAmount: number;
  /** With its GST. */
  shippingFee: number;
  shippingGst?: number;
  grandTotal: number;
  paymentMethod: PaymentMethod;
  deliveryMethod: DeliveryMethod;
  cashPaid?: number | null;
  changeAmount?: number | null;
  notes?: string | null;
  createdAt: string;
}

export interface CartTotals {
  itemCount: number;
  totalCartonsEquivalent?: number | null;
  subtotal: number;
  baseSubtotal: number;
  tierSavings: number;
  discountAmount: number;
  promoDiscountAmount: number;
  /** What promotions without a code take off. */
  dealsAmount: number;
  pointsAmount: number;
  taxableBase: number;
  /** All GST of the order, the delivery's included. */
  ppnAmount: number;
  /** With its GST. */
  shippingFee: number;
  shippingGst: number;
  grandTotal: number;
}

export interface PartnerFormInput {
  name: string;
  ownerName: string;
  phone: string;
  city: string;
  address: string;
  tier: CustomerTier;
  creditLimit: number;
}

export interface CheckoutFormInput {
  storeName: string;
  phone: string;
  address: string;
  paymentMethod: PaymentMethod;
  deliveryMethod: DeliveryMethod;
}

export interface PromoResult {
  valid: boolean;
  code: string;
  discountAmount: number;
  label: string;
  error?: string;
}

export interface QuoteLine {
  productId: string;
  unit: WholesaleUnit;
  quantity: number;
  /** Price per unit before a promo or counter discount. */
  unitPrice: number;
  /** What is actually charged per unit, after a promo or counter discount. */
  paidUnitPrice: number;
  lineTotal: number;
  priceNote: string | null;
  available: number | null;
  deal?: string | null;
  dealAmount?: number;
}

export interface Quote {
  lines: QuoteLine[];
  totals: CartTotals;
  /** Goods and delivery fee per address of the checkout, by position. */
  deliveries?: { destination: number; goods: number; fee: number; reason: string | null }[];
  points?: QuotedPoints | null;
  dealHints?: DealHintInfo[];
  promo: PromoResult | null;
  refuse?: string | null;
  needsApproval?: boolean;
  warnings?: string[];
  belowCost?: string[];
}
