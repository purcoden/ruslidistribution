import { lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { AboutView } from './components/AboutView';
import { ArticlesView, ArticleView } from './components/ArticlesView';
import { AddressInput, AuthAccountView, RegisterInput } from './components/AuthAccountView';
import { CartAlert, CartAlertState } from './components/CartAlert';
import { CartBottomSheet } from './components/CartBottomSheet';
import { CartView } from './components/CartView';
import { CategoriesView } from './components/CategoriesView';
import { CheckoutPayload, CheckoutView } from './components/CheckoutView';
import { ConfirmDeleteModal, DeleteConfirmationRequest } from './components/ConfirmDeleteModal';
import { ContactView } from './components/ContactView';
import { Footer } from './components/Footer';
import { Header } from './components/Header';
import { HomeStorefrontView } from './components/HomeStorefrontView';
import { useOrderUpdates } from '../shared/OrderProgress';
import { goAndPay } from '../shared/PayOptions';
import { OrdersView } from './components/OrdersView';
import type { NewPartnerInput } from './components/PartnersView';
import { ProductDetailView } from './components/ProductDetailView';
import { VariantSheet } from './components/VariantSheet';
import { groupVariants } from './utils/variants';
import { OrderDetailView } from './components/OrderDetailView';
import { ReceiptModal } from './components/ReceiptModal';
import { WishlistView } from './components/WishlistView';

// Only staff open the cashier and partner screens, so customers don't download them.
const PosView = lazy(() => import('./components/PosView').then((m) => ({ default: m.PosView })));
const PartnersView = lazy(() => import('./components/PartnersView').then((m) => ({ default: m.PartnersView })));
import { api, ApiError, setCsrfToken } from './lib/api';
import { clearQuotes } from './lib/useQuote';
import { readRoute, writeRoute } from './lib/route';
import { ShopContext } from './lib/shop';
import { plural } from './utils/wholesale';
import {
  AppView,
  Article,
  AuthUser,
  CartItem,
  HeldOrder,
  Order,
  PartnerStore,
  PosTender,
  Product,
  ProductCategory,
  ShopInfo,
  WholesaleUnit,
} from './types/distributor';

// Baskets and parked bills stay in this browser; prices, stock and orders always come from the server.
const STORAGE_KEYS = {
  onlineCart: 'anafoods_cart_v1',
  // Which customer the saved basket belongs to: it is never shown to a guest or another account.
  cartOwner: 'anafoods_cart_owner_v1',
  posCart: 'anafoods_pos_cart_v1',
  heldOrders: 'anafoods_held_orders_v1',
  favorites: 'anafoods_favorites_v1',
};

function load<T>(key: string, fallback: T): T {
  try {
    const raw = localStorage.getItem(key);
    return raw ? (JSON.parse(raw) as T) : fallback;
  } catch {
    return fallback;
  }
}

function save(key: string, value: unknown) {
  try {
    localStorage.setItem(key, JSON.stringify(value));
  } catch {
    // Storage full or blocked: the basket just won't survive a reload.
  }
}

interface SessionResponse {
  customer: AuthUser | null;
  staff: AuthUser | null;
  csrfToken: string;
  shop: ShopInfo;
  content: { articles: Article[] };
}

const PRIVATE_VIEWS: AppView[] = ['checkout', 'orders', 'order-detail'];
/** Pages that show orders. */
const ORDER_VIEWS: AppView[] = ['orders', 'order-detail', 'account'];
const STAFF_VIEWS: AppView[] = ['pos', 'partners'];

export default function App() {
  const initial = readRoute();
  const [activeView, setActiveView] = useState<AppView>(initial.view);
  const [accountTab, setAccountTab] = useState<string | null>(initial.tab);
  const [previousView, setPreviousView] = useState<AppView>('home');
  const [selectedProductId, setSelectedProductId] = useState<string | null>(initial.productId);
  const [resetLink, setResetLink] = useState(initial.reset);
  const [initialCategory, setInitialCategory] = useState<'All' | ProductCategory>('All');
  const [showCategoryProducts, setShowCategoryProducts] = useState(false);
  const [categorySearchQuery, setCategorySearchQuery] = useState('');
  const [isCartSheetOpen, setIsCartSheetOpen] = useState(false);

  const [booted, setBooted] = useState(false);
  const [bootError, setBootError] = useState<string | null>(null);
  const [shop, setShop] = useState<ShopInfo | null>(null);
  const [articles, setArticles] = useState<Article[]>([]);
  const [customer, setCustomer] = useState<AuthUser | null>(null);
  const [staff, setStaff] = useState<AuthUser | null>(null);
  const [products, setProducts] = useState<Product[]>([]);
  const [posProducts, setPosProducts] = useState<Product[] | null>(null);
  const [partners, setPartners] = useState<PartnerStore[]>([]);
  const [orders, setOrders] = useState<Order[]>([]);
  const [ordersLoaded, setOrdersLoaded] = useState(false);
  const [selectedOrderId, setSelectedOrderId] = useState<string | null>(initial.orderId);
  const [articleSlug, setArticleSlug] = useState<string | null>(initial.articleSlug);

  const [onlineCart, setOnlineCart] = useState<CartItem[]>(() => load(STORAGE_KEYS.onlineCart, []));
  const [posCart, setPosCart] = useState<CartItem[]>(() => load(STORAGE_KEYS.posCart, []));
  const [heldOrders, setHeldOrders] = useState<HeldOrder[]>(() => load(STORAGE_KEYS.heldOrders, []));
  const [favoriteIds, setFavoriteIds] = useState<string[]>(() => load(STORAGE_KEYS.favorites, []));

  const [posPartnerId, setPosPartnerId] = useState('walk-in');
  const [promoCode, setPromoCode] = useState('');
  const [isHeldModalOpen, setIsHeldModalOpen] = useState(false);
  const [activeReceiptOrder, setActiveReceiptOrder] = useState<Order | null>(null);
  const [pendingDelete, setPendingDelete] = useState<DeleteConfirmationRequest | null>(null);
  const [toast, setToast] = useState<string | null>(null);

  const currentUser = customer ?? staff;
  const customerTier = customer?.tier ?? 'retail';

  useEffect(() => save(STORAGE_KEYS.onlineCart, onlineCart), [onlineCart]);
  useEffect(() => save(STORAGE_KEYS.posCart, posCart), [posCart]);
  useEffect(() => save(STORAGE_KEYS.heldOrders, heldOrders), [heldOrders]);
  useEffect(() => {
    if (!customer) save(STORAGE_KEYS.favorites, favoriteIds);
  }, [favoriteIds, customer]);

  useEffect(() => {
    if (!toast) return;
    const timer = setTimeout(() => setToast(null), 3200);
    return () => clearTimeout(timer);
  }, [toast]);

  // ----- Loading from the server -----

  const loadCatalog = useCallback(async () => {
    const data = await api<{ products: Product[] }>('/catalog');
    setProducts(data.products);
  }, []);

  const loadSession = useCallback(async () => {
    const session = await api<SessionResponse>('/session');
    setCsrfToken(session.csrfToken);
    setShop(session.shop);
    setArticles(session.content.articles);
    setCustomer(session.customer);
    setStaff(session.staff);
    const owner = session.customer?.id ?? null;
    if (owner === null || load<string | null>(STORAGE_KEYS.cartOwner, null) !== owner) {
      setOnlineCart([]);
      save(STORAGE_KEYS.onlineCart, []);
    }
    save(STORAGE_KEYS.cartOwner, owner);
    clearQuotes();
    await loadCatalog();
    return session;
  }, [loadCatalog]);

  useEffect(() => {
    loadSession()
      .catch((error: ApiError) => setBootError(error.message))
      .finally(() => setBooted(true));
  }, [loadSession]);

  // Signed-in customers keep their wishlist on the server; a guest's saved list is merged in on sign-in.
  useEffect(() => {
    if (!customer) return;
    let live = true;
    (async () => {
      const local = load<string[]>(STORAGE_KEYS.favorites, []);
      let ids = (await api<{ ids: string[] }>('/favorites')).ids;
      for (const id of local.filter((id) => !ids.includes(id))) {
        ids = (await api<{ ids: string[] }>('/favorites', { body: { productId: Number(id) } }).catch(() => ({ ids }))).ids;
      }
      save(STORAGE_KEYS.favorites, []);
      if (live) setFavoriteIds(ids);
    })().catch(() => undefined);
    return () => {
      live = false;
    };
  }, [customer?.id]);

  const loadOrders = useCallback(async () => {
    if (customer) {
      setOrders((await api<{ orders: Order[] }>('/orders')).orders);
    } else if (staff?.canSeeOrders) {
      setOrders((await api<{ orders: Order[] }>('/staff/orders')).orders);
    } else {
      setOrders([]);
    }
    setOrdersLoaded(true);
  }, [customer, staff]);

  useEffect(() => {
    if (ORDER_VIEWS.includes(activeView)) loadOrders().catch((e: ApiError) => setToast(e.message));
  }, [activeView, loadOrders]);

  useOrderUpdates(customer && ORDER_VIEWS.includes(activeView) ? orders : null, loadOrders);

  /** Customers get the order's own page; staff the receipt, as they follow orders in the admin panel. */
  const openOrder = (order: Order) => {
    if (!customer) return setActiveReceiptOrder(order);
    setSelectedOrderId(order.id);
    setActiveView('order-detail');
  };

  useEffect(() => {
    if (!staff || !STAFF_VIEWS.includes(activeView)) return;
    api<{ partners: PartnerStore[] }>('/staff/partners')
      .then((data) => setPartners(data.partners))
      .catch(() => setPartners([]));
  }, [staff, activeView]);

  // The cashier sees the selected partner's prices.
  useEffect(() => {
    if (!staff?.canSell || activeView !== 'pos') return;
    let live = true;
    const query = posPartnerId !== 'walk-in' ? `?partner=${encodeURIComponent(posPartnerId)}` : '';
    api<{ products: Product[] }>(`/catalog${query}`)
      .then((data) => live && setPosProducts(data.products))
      .catch((e: ApiError) => live && setToast(e.message));
    return () => {
      live = false;
    };
  }, [staff, activeView, posPartnerId]);

  // Drop basket lines whose product is no longer sold online.
  useEffect(() => {
    if (!products.length) return;
    const ids = new Set(products.map((p) => p.id));
    setOnlineCart((prev) => (prev.every((i) => ids.has(i.productId)) ? prev : prev.filter((i) => ids.has(i.productId))));
  }, [products]);

  // ----- Navigation (kept in the URL hash so Back and reload work) -----

  const navigate = useCallback((view: AppView) => {
    setActiveView(view);
  }, []);

  /** Going through the flavours or sizes of a product doesn't fill up the Back button. */
  const swapping = useRef(false);
  useEffect(() => {
    const id = activeView === 'product-detail' ? selectedProductId : activeView === 'order-detail' ? selectedOrderId : activeView === 'article' ? articleSlug : null;
    writeRoute(activeView, id, activeView === 'account' ? accountTab : null, swapping.current);
    swapping.current = false;
  }, [activeView, selectedProductId, selectedOrderId, articleSlug, accountTab]);

  // Signed-in customers keep their wishlist under My Account; guests use the stand-alone page.
  useEffect(() => {
    if (customer && activeView === 'wishlist') {
      setAccountTab('wishlist');
      setActiveView('account');
    }
  }, [customer, activeView]);

  useEffect(() => {
    const onPop = () => {
      const route = readRoute();
      setActiveView(route.view);
      setAccountTab(route.tab);
      if (route.productId) setSelectedProductId(route.productId);
      if (route.orderId) setSelectedOrderId(route.orderId);
      if (route.articleSlug) setArticleSlug(route.articleSlug);
      if (route.reset) setResetLink(route.reset);
    };
    window.addEventListener('popstate', onPop);
    return () => window.removeEventListener('popstate', onPop);
  }, []);

  // Another flavour or size of the same product keeps the page where it is.
  const scrollKey = products.find((p) => p.id === selectedProductId)?.productId ?? selectedProductId;
  useEffect(() => {
    window.scrollTo({ top: 0, behavior: 'instant' });
  }, [activeView, scrollKey, articleSlug, showCategoryProducts]);

  // ----- Baskets -----

  const upsertCartItem = (setter: React.Dispatch<React.SetStateAction<CartItem[]>>, productId: string, unit: WholesaleUnit, qty: number) => {
    setter((prev) => {
      const idx = prev.findIndex((i) => i.productId === productId && i.unit === unit);
      if (idx >= 0) {
        const next = [...prev];
        next[idx] = { ...next[idx], quantity: next[idx].quantity + qty };
        return next;
      }
      return [...prev, { productId, unit, quantity: qty }];
    });
  };

  /** The card whose options are being chosen. */
  const [picking, setPicking] = useState<Product | null>(null);
  const [cartAlert, setCartAlert] = useState<CartAlertState | null>(null);
  const closeCartAlert = useCallback(() => setCartAlert(null), []);

  /** Adds to the web cart within the stock on hand (cartons and packs draw on the same stock), then says how it went. */
  const addToOnlineCart = (productId: string, unit: WholesaleUnit, qty: number): boolean => {
    if (!customer) {
      setCartAlert({
        kind: 'signin',
        title: 'Sign in to order',
        message: 'Sign in with your trade account to see prices and add products to your cart.',
        action: { label: 'Sign in', run: () => navigate('account') },
      });
      return false;
    }
    const product = products.find((p) => p.id === productId);
    if (!product || !Number.isInteger(qty) || qty < 1) {
      setCartAlert({ kind: 'error', title: "Couldn't add to cart", message: product ? 'Choose a quantity of at least 1.' : 'This product is no longer available.' });
      return false;
    }

    const name = unit === 'carton' ? product.cartonUnitName : product.packUnitName;
    const packsPer = (u: WholesaleUnit) => (u === 'carton' ? Math.max(1, product.packsPerCarton) : 1);
    const packsInCart = onlineCart.filter((i) => i.productId === productId).reduce((sum, i) => sum + i.quantity * packsPer(i.unit), 0);
    const room = Math.floor((product.stockPacks - packsInCart) / packsPer(unit));

    if (product.stockPacks <= 0) {
      setCartAlert({ kind: 'error', title: 'Out of stock', message: `${product.name} is out of stock right now. Please check again soon.` });
      return false;
    }
    if (qty > room) {
      setCartAlert({
        kind: 'error',
        title: 'Not enough stock',
        message:
          room > 0
            ? `Only ${room} more ${plural(name, room)} of ${product.name} can be added.`
            : packsInCart > 0
              ? `Your cart already holds all the stock we have of ${product.name}.`
              : `There isn’t a full ${name} of ${product.name} left. Open the product to order less.`,
      });
      return false;
    }

    upsertCartItem(setOnlineCart, productId, unit, qty);
    setCartAlert({
      kind: 'success',
      title: 'Added to cart',
      message: `${qty} ${plural(name, qty)} of ${product.name}.`,
      action: { label: 'View cart', run: () => navigate('cart') },
    });
    return true;
  };

  const updateCartQty = (setter: React.Dispatch<React.SetStateAction<CartItem[]>>, productId: string, unit: WholesaleUnit, delta: number) => {
    setter((prev) =>
      prev
        .map((item) => (item.productId === productId && item.unit === unit ? { ...item, quantity: item.quantity + delta } : item))
        .filter((item) => item.quantity > 0)
    );
  };

  const removeCartItem = (setter: React.Dispatch<React.SetStateAction<CartItem[]>>, productId: string, unit: WholesaleUnit) => {
    setter((prev) => prev.filter((i) => !(i.productId === productId && i.unit === unit)));
  };

  const productName = (id: string, list: Product[] = products) => list.find((p) => p.id === id)?.name ?? 'this product';
  const unitName = (id: string, unit: WholesaleUnit, list: Product[] = products) => {
    const p = list.find((x) => x.id === id);
    return p ? (unit === 'carton' ? p.cartonUnitName : p.packUnitName) : unit;
  };

  const requestRemoveOnlineCartItem = (productId: string, unit: WholesaleUnit) =>
    setPendingDelete({
      title: 'Remove Product?',
      message: `Remove ${productName(productId)} (${unitName(productId, unit)}) from your cart?`,
      confirmLabel: 'Remove',
      onConfirm: () => {
        removeCartItem(setOnlineCart, productId, unit);
        setPendingDelete(null);
      },
    });

  const requestClearOnlineCart = () => {
    if (onlineCart.length === 0) return;
    setPendingDelete({
      title: 'Clear Shopping Cart?',
      message: 'Remove all items currently in your shopping cart?',
      confirmLabel: 'Clear Cart',
      onConfirm: () => {
        setOnlineCart([]);
        setPromoCode('');
        setPendingDelete(null);
      },
    });
  };

  /** Saves or unsaves a product (on the account when signed in, in this browser otherwise) and says how it went. */
  const toggleFavorite = async (productId: string) => {
    const before = favoriteIds;
    const adding = !before.includes(productId);
    const name = productName(productId);
    setFavoriteIds(adding ? [...before, productId] : before.filter((id) => id !== productId));

    if (customer) {
      try {
        setFavoriteIds((await api<{ ids: string[] }>('/favorites', { body: { productId: Number(productId) } })).ids);
      } catch (error) {
        setFavoriteIds(before);
        setCartAlert({
          kind: 'error',
          title: adding ? "Couldn't save to wishlist" : "Couldn't remove from wishlist",
          message: (error as ApiError).message || 'Please try again.',
        });
        return;
      }
    }

    setCartAlert(
      adding
        ? {
            kind: 'success',
            title: 'Saved to wishlist',
            message: customer ? `${name} is in your wishlist.` : `${name} is saved in this browser. Sign in to keep it on your account.`,
            action: { label: 'View wishlist', run: () => navigate('wishlist') },
          }
        : { kind: 'success', title: 'Removed from wishlist', message: `${name} is no longer in your wishlist.` }
    );
  };

  const requestRemoveFavorite = (productId: string) =>
    setPendingDelete({
      title: 'Remove from Wishlist?',
      message: `Remove ${productName(productId)} from your saved wishlist?`,
      confirmLabel: 'Remove',
      onConfirm: () => {
        toggleFavorite(productId);
        setPendingDelete(null);
      },
    });

  const posList = posProducts ?? products;

  const requestRemovePosItem = (productId: string, unit: WholesaleUnit) =>
    setPendingDelete({
      title: 'Remove POS Item?',
      message: `Remove ${productName(productId, posList)} (${unitName(productId, unit, posList)}) from the bill?`,
      confirmLabel: 'Remove',
      onConfirm: () => {
        removeCartItem(setPosCart, productId, unit);
        setPendingDelete(null);
      },
    });

  const requestClearPosCart = () => {
    if (posCart.length === 0) return;
    setPendingDelete({
      title: 'Clear POS Bill?',
      message: 'Remove all items from the current bill?',
      confirmLabel: 'Clear Bill',
      onConfirm: () => {
        setPosCart([]);
        setPendingDelete(null);
      },
    });
  };

  const requestDeleteHeldOrder = (heldId: string) => {
    const heldLabel = heldOrders.find((h) => h.id === heldId)?.label ?? 'this held order';
    setPendingDelete({
      title: 'Delete Held Order?',
      message: `Permanently remove "${heldLabel}" from held orders?`,
      confirmLabel: 'Delete',
      onConfirm: () => {
        setHeldOrders((prev) => prev.filter((h) => h.id !== heldId));
        setPendingDelete(null);
      },
    });
  };

  const handleSetPosUnit = (productId: string, fromUnit: WholesaleUnit, toUnit: WholesaleUnit) => {
    if (fromUnit === toUnit) return;
    setPosCart((prev) => {
      const source = prev.find((i) => i.productId === productId && i.unit === fromUnit);
      if (!source) return prev;
      const existing = prev.find((i) => i.productId === productId && i.unit === toUnit);
      const filtered = prev.filter((i) => !(i.productId === productId && i.unit === fromUnit));
      if (existing) {
        return filtered.map((i) => (i.productId === productId && i.unit === toUnit ? { ...i, quantity: i.quantity + source.quantity } : i));
      }
      return [...filtered, { ...source, unit: toUnit }];
    });
  };

  const handleHoldPosOrder = (discountPercent: number) => {
    if (posCart.length === 0) return;
    const partner = partners.find((p) => p.id === posPartnerId);
    const time = new Date().toLocaleTimeString('en-AU', { hour: '2-digit', minute: '2-digit' });
    setHeldOrders((prev) => [
      { id: `hold-${Date.now()}`, label: `${partner?.name ?? 'Walk-in Order'} · ${time}`, partnerId: posPartnerId, items: posCart, discountPercent, createdAt: new Date().toISOString() },
      ...prev,
    ]);
    setPosCart([]);
  };

  const handleRecallHeldOrder = (heldId: string) => {
    const target = heldOrders.find((h) => h.id === heldId);
    if (!target) return null;
    setPosCart(target.items);
    setPosPartnerId(target.partnerId);
    setHeldOrders((prev) => prev.filter((h) => h.id !== heldId));
    return { discountPercent: target.discountPercent };
  };

  // ----- Accounts -----

  const handleLogin = async (email: string, password: string) => {
    await api('/login', { body: { email, password } });
    const session = await loadSession();
    setResetLink(null);
    setToast(`Welcome back, ${session.customer?.name ?? ''}`.trim());
    // A link to an order goes on to that order.
    if (activeView !== 'order-detail') navigate(previousView === 'checkout' || previousView === 'cart' ? 'cart' : 'account');
  };

  const handleLogout = async () => {
    try {
      const result = await api<{ csrfToken: string }>('/logout', { body: {} });
      setCsrfToken(result.csrfToken);
    } catch {
      // Signed out on the server already, or offline: reload the session either way.
    }
    setCustomer(null);
    setOnlineCart([]);
    setOrders([]);
    setPromoCode('');
    setFavoriteIds([]);
    await loadSession().catch(() => undefined);
    navigate('home');
  };

  const requestLogout = () =>
    setPendingDelete({
      title: 'Log out?',
      message: 'You will need to sign in again to see your prices, cart and orders.',
      confirmLabel: 'Log out',
      icon: 'logout',
      onConfirm: () => {
        setPendingDelete(null);
        void handleLogout();
      },
    });

  const handleRegister = async (input: RegisterInput) => (await api<{ message: string }>('/register', { body: input })).message;
  const handleForgot = async (email: string) => {
    await api('/password/forgot', { body: { email } });
  };
  const handleReset = async (input: { token: string; email: string; password: string; password_confirmation: string }) => {
    await api('/password/reset', { body: input });
  };

  const refreshCustomer = async () => {
    const session = await api<SessionResponse>('/session');
    setCustomer(session.customer);
  };

  const handleUpdateProfile = async ({ news, ...input }: { name: string; phone: string; city: string; news: boolean }) => {
    await api('/account', { method: 'PATCH', body: input });
    if (news !== Boolean(customer?.news)) await api('/account/news', { method: 'PUT', body: { news } });
    await refreshCustomer();
  };

  const handleChangePassword = async (input: { current_password: string; password: string; password_confirmation: string }) => {
    await api('/account/password', { method: 'PUT', body: input });
  };

  const handleAddAddress = async (input: AddressInput) => {
    await api('/account/addresses', { body: input });
    await refreshCustomer();
  };

  const handleDefaultAddress = async (id: number) => {
    await api(`/account/addresses/${id}/default`, { method: 'PUT' });
    await refreshCustomer();
  };

  // ----- Orders -----

  const handleSubmitOnlineOrder = async (payload: CheckoutPayload) => {
    const { order } = await api<{ order: Order }>('/checkout', {
      body: {
        items: payload.items,
        deliveryMethod: payload.deliveryMethod,
        paymentMethod: payload.paymentMethod,
        destinations: payload.destinations,
        phone: payload.phone || null,
        deliveryDate: payload.deliveryDate || null,
        reference: payload.reference || null,
        notes: payload.notes || null,
        promoCode: payload.promoCode,
        points: payload.points,
      },
    });
    setOnlineCart([]);
    setPromoCode('');
    clearQuotes();
    loadCatalog().catch(() => undefined);
    refreshCustomer().catch(() => undefined);
    setOrders((all) => [order, ...all]);
    openOrder(order);
    // The card and PayPal pages come next; Back brings the customer to the order.
    goAndPay(order, payload.paymentMethod);
  };

  const handleCompletePosOrder = async (payload: { partnerId: string; tender: PosTender; amount: number; cardToken?: string; discountPercent: number; notes?: string }) => {
    const { order } = await api<{ order: Order }>('/staff/sell', {
      body: {
        items: posCart.map(({ productId, unit, quantity }) => ({ productId: Number(productId), unit, quantity })),
        partnerId: payload.partnerId === 'walk-in' ? null : Number(payload.partnerId),
        discountPercent: payload.discountPercent,
        tenders: [{ method: payload.cardToken ? 'square' : payload.tender, amount: payload.amount, online_payment: payload.cardToken }],
        notes: payload.notes ?? null,
      },
    });
    setPosCart([]);
    clearQuotes();
    setActiveReceiptOrder(order);
    const query = posPartnerId !== 'walk-in' ? `?partner=${encodeURIComponent(posPartnerId)}` : '';
    api<{ products: Product[] }>(`/catalog${query}`).then((d) => setPosProducts(d.products)).catch(() => undefined);
  };

  const handleAddPartner = async (input: NewPartnerInput) => {
    const { partner } = await api<{ partner: PartnerStore }>('/staff/partners', { body: input });
    setPartners((prev) => [partner, ...prev]);
    setToast(`${partner.name} added (${partner.code}).`);
  };

  // ----- Rendering -----

  const onlineCartCount = onlineCart.reduce((sum, i) => sum + i.quantity, 0);
  const selectedProduct = products.find((p) => p.id === selectedProductId) ?? null;
  const listed = useMemo(() => groupVariants(products), [products]);
  const siblings = useMemo(() => products.filter((p) => p.productId === selectedProduct?.productId), [products, selectedProduct?.productId]);
  const isPosView = activeView === 'pos';

  /** From a card: products with options ask which one first. */
  const addFromCard = (productId: string, unit: WholesaleUnit, qty: number): boolean => {
    const card = listed.find((p) => p.id === productId);
    if (!customer || !card?.variants) return addToOnlineCart(productId, unit, qty);
    setPicking(card);
    return false;
  };

  const openProduct = (product: Product) => {
    if (activeView !== 'product-detail') setPreviousView(activeView);
    setSelectedProductId(product.id);
    navigate('product-detail');
  };

  const navigateFromChrome = (view: AppView) => {
    if (view === 'home' || view === 'categories') {
      setInitialCategory('All');
      setCategorySearchQuery('');
      setShowCategoryProducts(false);
    }
    setPreviousView(activeView);
    navigate(view);
  };

  // Pages that need a sign-in fall back to the account page.
  const effectiveView = useMemo<AppView>(() => {
    if (!booted) return activeView;
    if (PRIVATE_VIEWS.includes(activeView) && !currentUser) return 'account';
    if (activeView === 'checkout' && !customer) return 'cart';
    if (activeView === 'partners' && !staff) return 'account';
    if (activeView === 'product-detail' && !selectedProduct) return 'home';
    return activeView;
  }, [booted, activeView, currentUser, customer, staff, selectedProduct]);

  if (!booted) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-[#FAF8F3]" role="status" aria-live="polite">
        <div className="w-8 h-8 rounded-full border-2 border-[#3D7B1B] border-t-transparent animate-spin" aria-hidden="true" />
        <span className="sr-only">Loading the shop…</span>
      </div>
    );
  }

  if (bootError && !shop) {
    return (
      <div className="min-h-screen flex flex-col items-center justify-center gap-4 p-6 text-center bg-[#FAF8F3]">
        <p className="text-sm text-[#102A1C] max-w-sm">{bootError}</p>
        <button type="button" onClick={() => window.location.reload()} className="px-5 py-2.5 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold">
          Try again
        </button>
      </div>
    );
  }

  return (
    <ShopContext.Provider value={shop}>
    <div className={isPosView ? 'min-h-screen flex flex-col bg-[#F5F4EF] text-[#18211C] pb-0' : 'min-h-screen flex flex-col bg-[#0B3E1D] text-[#102A1C] pb-24 md:pb-0'}>
      {!isPosView && (
        <Header
          activeView={effectiveView}
          onNavigate={navigateFromChrome}
          onOpenCartSheet={() => setIsCartSheetOpen(true)}
          onlineCartCount={onlineCartCount}
          wishlistCount={favoriteIds.length}
          heldOrdersCount={heldOrders.length}
          currentUser={customer}
          onOpenHeldOrders={() => setIsHeldModalOpen(true)}
          isStaff={Boolean(staff)}
        />
      )}

      <main className="flex-1 bg-[#FAF8F3] pb-8 md:pb-12">
        <Suspense fallback={<div className="min-h-[50vh]" aria-busy="true" />}>
        {effectiveView === 'home' && (
          <HomeStorefrontView
            products={listed}
            articles={articles}
            promo={shop?.promo ?? null}
            customerTier={customerTier}
            currentUser={customer}
            onAddToCart={addFromCard}
            onSelectProduct={openProduct}
            onOpenCategories={(cat = 'All', query = '') => {
              setInitialCategory(cat);
              setCategorySearchQuery(query);
              setShowCategoryProducts(true);
              navigate('categories');
            }}
            onNavigate={navigateFromChrome}
          />
        )}

        {effectiveView === 'categories' && (
          <CategoriesView
            key={`${initialCategory}-${showCategoryProducts ? 'list' : 'dir'}-${categorySearchQuery}`}
            products={listed}
            selectedCategory={initialCategory}
            showProducts={showCategoryProducts}
            initialSearchQuery={categorySearchQuery}
            customerTier={customerTier}
            currentUser={customer}
            onOpenCategoryProducts={(cat, query = '') => {
              setInitialCategory(cat);
              setCategorySearchQuery(query);
              setShowCategoryProducts(true);
            }}
            onBackToCategories={() => {
              setInitialCategory('All');
              setCategorySearchQuery('');
              setShowCategoryProducts(false);
            }}
            onSelectProduct={openProduct}
            onAddToCart={addFromCard}
            onNavigate={navigateFromChrome}
            onBackHome={() => navigateFromChrome('home')}
          />
        )}

        {effectiveView === 'about' && <AboutView currentUser={customer} onNavigate={navigateFromChrome} onBackHome={() => navigate('home')} />}

        {effectiveView === 'articles' && <ArticlesView onNavigate={navigateFromChrome} />}

        {effectiveView === 'article' && <ArticleView slug={articleSlug} onNavigate={navigateFromChrome} />}

        {effectiveView === 'contact' && <ContactView onNavigate={navigateFromChrome} onBackHome={() => navigate('home')} />}

        {effectiveView === 'product-detail' && selectedProduct && (
          <ProductDetailView
            product={selectedProduct}
            allProducts={listed}
            variants={siblings}
            onSelectVariant={(id) => {
              swapping.current = id !== selectedProductId;
              setSelectedProductId(id);
            }}
            onQuickAdd={addFromCard}
            customerTier={customerTier}
            currentUser={customer}
            isFavorite={favoriteIds.includes(selectedProduct.id)}
            onToggleFavorite={toggleFavorite}
            onSelectProduct={openProduct}
            onBack={() => navigate(previousView === 'product-detail' ? 'home' : previousView)}
            onAddToCart={addToOnlineCart}
            onGoToCart={() => navigate('cart')}
            onGoToAccount={() => {
              setPreviousView('product-detail');
              navigate('account');
            }}
          />
        )}

        {effectiveView === 'cart' && (
          <CartView
            items={onlineCart}
            products={products}
            currentUser={customer}
            promoCode={promoCode}
            onApplyPromoCode={setPromoCode}
            onUpdateQty={(id, unit, delta) => updateCartQty(setOnlineCart, id, unit, delta)}
            onRemoveItem={requestRemoveOnlineCartItem}
            onClearCart={requestClearOnlineCart}
            onBackHome={() => navigate('home')}
            onProceedToCheckout={() => navigate('checkout')}
            onGoToAccount={() => {
              setPreviousView('cart');
              navigate('account');
            }}
          />
        )}

        {effectiveView === 'checkout' && customer && (
          <CheckoutView
            items={onlineCart}
            products={products}
            promoCode={promoCode}
            currentUser={customer}
            shop={shop}
            onBackToCart={() => navigate('cart')}
            onPlaceOrder={handleSubmitOnlineOrder}
          />
        )}

        {effectiveView === 'pos' && (
          <PosView
            products={posList}
            partners={partners}
            posItems={posCart}
            posPartnerId={posPartnerId}
            heldOrders={heldOrders}
            isHeldModalOpen={isHeldModalOpen}
            currentUser={staff}
            onOpenHeldOrders={() => setIsHeldModalOpen(true)}
            onCloseHeldModal={() => setIsHeldModalOpen(false)}
            onBackHome={() => navigate('home')}
            onSelectPartner={setPosPartnerId}
            onAddPosItem={(id, unit, qty = 1) => upsertCartItem(setPosCart, id, unit, qty)}
            onUpdatePosQty={(id, unit, delta) => updateCartQty(setPosCart, id, unit, delta)}
            onSetPosUnit={handleSetPosUnit}
            onRemovePosItem={requestRemovePosItem}
            onClearPosCart={requestClearPosCart}
            onHoldOrder={handleHoldPosOrder}
            onRecallHeldOrder={handleRecallHeldOrder}
            onDeleteHeldOrder={requestDeleteHeldOrder}
            onCompletePosOrder={handleCompletePosOrder}
          />
        )}

        {effectiveView === 'orders' && (
          <OrdersView
            orders={orders}
            currentUser={customer ?? staff}
            onInspectOrder={openOrder}
            onBackHome={() => navigate('home')}
            onGoToAccount={() => navigate('account')}
          />
        )}

        {effectiveView === 'order-detail' && (
          <OrderDetailView
            order={orders.find((o) => o.id === selectedOrderId) ?? null}
            loading={!ordersLoaded}
            products={products}
            onSelectProduct={openProduct}
            onOpenReceipt={setActiveReceiptOrder}
            onBack={() => {
              setAccountTab('orders');
              navigate('account');
            }}
          />
        )}

        {effectiveView === 'partners' && staff && (
          <PartnersView
            partners={partners}
            canAdd={Boolean(staff.canManagePartners)}
            onAddPartner={handleAddPartner}
            onStartPosForPartner={(partnerId) => {
              setPosPartnerId(partnerId);
              navigate('pos');
            }}
            onBackHome={() => navigate('home')}
          />
        )}

        {effectiveView === 'wishlist' && (
          <WishlistView
            products={products}
            favoriteIds={favoriteIds}
            customerTier={customerTier}
            currentUser={customer}
            onToggleFavorite={requestRemoveFavorite}
            onSelectProduct={openProduct}
            onAddToCart={addToOnlineCart}
            onBackHome={() => navigate('home')}
            onGoToAccount={() => navigate('account')}
          />
        )}

        {effectiveView === 'account' && (
          <AuthAccountView
            currentUser={customer}
            staffUser={staff}
            orders={customer ? orders : []}
            products={products}
            wishlistCount={favoriteIds.length}
            cartCount={onlineCartCount}
            resetLink={resetLink}
            onLogin={handleLogin}
            onRegister={handleRegister}
            onForgot={handleForgot}
            onReset={handleReset}
            onResetDone={() => {
              setResetLink(null);
              writeRoute('account', null);
            }}
            onLogout={requestLogout}
            onUpdateProfile={handleUpdateProfile}
            onChangePassword={handleChangePassword}
            onAddAddress={handleAddAddress}
            onDefaultAddress={handleDefaultAddress}
            onInspectOrder={openOrder}
            onNavigate={navigateFromChrome}
            tab={accountTab}
            onTabChange={(next) => setAccountTab(next === 'dashboard' ? null : next)}
            wishlistPanel={
              <WishlistView
                embedded
                products={products}
                favoriteIds={favoriteIds}
                customerTier={customerTier}
                currentUser={customer}
                onToggleFavorite={requestRemoveFavorite}
                onSelectProduct={openProduct}
                onAddToCart={addToOnlineCart}
                onBackHome={() => navigate('home')}
                onGoToAccount={() => navigate('account')}
              />
            }
          />
        )}
        </Suspense>
      </main>

      {!isPosView && <Footer onNavigate={navigateFromChrome} />}

      <CartBottomSheet
        isOpen={isCartSheetOpen}
        onClose={() => setIsCartSheetOpen(false)}
        items={onlineCart}
        products={products}
        currentUser={customer}
        promoCode={promoCode}
        onApplyPromoCode={setPromoCode}
        onUpdateQty={(id, unit, delta) => updateCartQty(setOnlineCart, id, unit, delta)}
        onRemoveItem={requestRemoveOnlineCartItem}
        onClearCart={requestClearOnlineCart}
        onProceedToCheckout={() => navigate('checkout')}
        onGoToAccount={() => {
          setPreviousView('cart');
          navigate('account');
        }}
        onBrowseCategories={() => {
          setInitialCategory('All');
          setCategorySearchQuery('');
          setShowCategoryProducts(false);
          navigate('categories');
        }}
      />

      <ReceiptModal order={activeReceiptOrder} shop={shop} onClose={() => setActiveReceiptOrder(null)} />

      {picking?.variants ? <VariantSheet key={picking.id} product={picking} variants={picking.variants} onAddToCart={addToOnlineCart} onOpenProduct={openProduct} onClose={() => setPicking(null)} /> : null}

      <CartAlert alert={cartAlert} onClose={closeCartAlert} />

      <ConfirmDeleteModal request={pendingDelete} onCancel={() => setPendingDelete(null)} />

      {toast && (
        <div
          role="status"
          aria-live="polite"
          className="fixed left-1/2 -translate-x-1/2 bottom-24 md:bottom-6 z-[60] px-4 py-2.5 rounded-full bg-[#0B3E1D] text-white text-sm font-medium shadow-lg max-w-[90vw] text-center"
        >
          {toast}
        </div>
      )}
    </div>
    </ShopContext.Provider>
  );
}
