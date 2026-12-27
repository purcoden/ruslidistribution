import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { api, setCsrfToken, storage } from './api';
import { groupProducts, indexVariants, optionText, sortCategories } from './catalog';
import { brand } from './brand';
import { standInImage } from './demoImages';
import { go } from './route';

const KEYS = {
  cart: `${brand.storageKey}_cart_v1`,
  cartOwner: `${brand.storageKey}_cart_owner_v1`,
  favourites: `${brand.storageKey}_favourites_v1`,
};

const ShopContext = createContext(null);

export const useShop = () => useContext(ShopContext);

export function ShopProvider({ children }) {
  const [booted, setBooted] = useState(false);
  const [bootError, setBootError] = useState(null);
  const [shop, setShop] = useState(null);
  const [content, setContent] = useState({ articles: [], testimonials: [] });
  const [customer, setCustomer] = useState(null);
  const [items, setItems] = useState([]);
  const [cart, setCart] = useState(() => storage.get(KEYS.cart, []));
  const [favourites, setFavourites] = useState(() => storage.get(KEYS.favourites, []));
  const [toast, setToast] = useState(null);
  const [dialog, setDialog] = useState(null);
  const [picking, setPicking] = useState(null);
  const toastTimer = useRef(null);

  const products = useMemo(() => groupProducts(items), [items]);
  const variants = useMemo(() => indexVariants(products), [products]);
  const categories = useMemo(() => sortCategories([...new Set(products.map((p) => p.category).filter(Boolean))]), [products]);

  useEffect(() => storage.set(KEYS.cart, cart), [cart]);
  useEffect(() => {
    if (!customer) storage.set(KEYS.favourites, favourites);
  }, [favourites, customer]);

  const notify = useCallback((next) => {
    clearTimeout(toastTimer.current);
    setToast({ id: Date.now(), ...next });
    toastTimer.current = setTimeout(() => setToast(null), next.action ? 4500 : 3000);
  }, []);
  const closeToast = useCallback(() => setToast(null), []);

  /** Opens a confirmation; resolves true when the person confirms. */
  const confirm = useCallback(
    (options) =>
      new Promise((resolve) => {
        setDialog({ ...options, resolve });
      }),
    []
  );
  const settleDialog = useCallback(
    (result) => {
      dialog?.resolve(result);
      setDialog(null);
    },
    [dialog]
  );

  const loadCatalog = useCallback(async () => {
    const data = await api('/catalog');
    setItems(data.products ?? []);
  }, []);

  const loadSession = useCallback(async () => {
    const session = await api('/session');
    setCsrfToken(session.csrfToken);
    setShop(session.shop);
    setContent(session.content ?? { articles: [], testimonials: [] });
    setCustomer(session.customer);
    // A basket filled as a guest carries into sign-in; it never shows to a different account.
    const owner = session.customer?.id ?? null;
    const previous = storage.get(KEYS.cartOwner, null);
    if (previous !== null && previous !== owner) {
      setCart([]);
      storage.set(KEYS.cart, []);
    }
    storage.set(KEYS.cartOwner, owner);
    await loadCatalog();
    return session;
  }, [loadCatalog]);

  useEffect(() => {
    loadSession()
      .catch((error) => setBootError(error.message))
      .finally(() => setBooted(true));
  }, [loadSession]);

  // Signed-in shoppers keep their wishlist on their account; what they saved as a guest is added on sign-in.
  useEffect(() => {
    if (!customer) return;
    let live = true;
    (async () => {
      const local = storage.get(KEYS.favourites, []);
      let ids = (await api('/favorites')).ids;
      for (const id of local.filter((id) => !ids.includes(id))) {
        ids = (await api('/favorites', { body: { productId: Number(id) } }).catch(() => ({ ids }))).ids;
      }
      storage.set(KEYS.favourites, []);
      if (live) setFavourites(ids);
    })().catch(() => undefined);
    return () => {
      live = false;
    };
  }, [customer]);

  // Items that left the catalogue drop out of the basket.
  useEffect(() => {
    if (!items.length) return;
    setCart((prev) => (prev.every((line) => variants.has(line.variantId)) ? prev : prev.filter((line) => variants.has(line.variantId))));
  }, [items, variants]);

  // ----- Basket -----

  const cartLines = useMemo(
    () =>
      cart
        .map((line) => {
          const found = variants.get(line.variantId);
          return found ? { ...line, product: found.product, variant: found.variant, total: found.variant.price * line.quantity } : null;
        })
        .filter(Boolean),
    [cart, variants]
  );
  const cartCount = cartLines.reduce((sum, line) => sum + line.quantity, 0);
  const cartSubtotal = cartLines.reduce((sum, line) => sum + line.total, 0);

  const addToCart = useCallback(
    (variantId, quantity = 1, { silent = false } = {}) => {
      const found = variants.get(variantId);
      if (!found) return false;
      const { product, variant } = found;
      const inCart = cart.find((line) => line.variantId === variantId)?.quantity ?? 0;
      const label = optionText(variant.options);
      if (variant.stock <= 0) {
        notify({ kind: 'error', title: 'Out of stock', message: `${product.name}${label ? ` (${label})` : ''} is out of stock right now.` });
        return false;
      }
      if (inCart + quantity > variant.stock) {
        const room = variant.stock - inCart;
        notify({
          kind: 'error',
          title: 'Not enough stock',
          message: room > 0 ? `Only ${room} more can be added.` : 'Your cart already has all the stock we have of this item.',
        });
        return false;
      }
      setCart((prev) =>
        prev.some((line) => line.variantId === variantId)
          ? prev.map((line) => (line.variantId === variantId ? { ...line, quantity: line.quantity + quantity } : line))
          : [...prev, { variantId, quantity }]
      );
      if (!silent) {
        notify({
          kind: 'success',
          title: 'Added to cart',
          message: `${quantity} × ${product.name}${label ? ` · ${label}` : ''}`,
          image: variant.images[0],
          fallbackImage: standInImage(product.name, product.category),
          action: { label: 'View cart', run: () => go('cart') },
        });
      }
      return true;
    },
    [cart, variants, notify]
  );

  /** Adds one from a product card. Products with a choice of colour or size ask for it first. */
  const quickAdd = useCallback(
    (product) => {
      if (product.variants.length === 1) return addToCart(product.variants[0].id);
      setPicking(product);
      return false;
    },
    [addToCart]
  );
  const closePicker = useCallback(() => setPicking(null), []);

  const setQuantity = useCallback(
    (variantId, quantity) => {
      const stock = variants.get(variantId)?.variant.stock ?? 0;
      const next = Math.max(1, Math.min(quantity, stock || 1));
      if (quantity > stock) notify({ kind: 'error', title: 'Not enough stock', message: `We have ${stock} of this item.` });
      setCart((prev) => prev.map((line) => (line.variantId === variantId ? { ...line, quantity: next } : line)));
    },
    [variants, notify]
  );

  const removeFromCart = useCallback(
    async (variantId) => {
      const name = variants.get(variantId)?.product.name ?? 'this item';
      const ok = await confirm({ title: 'Remove from cart?', message: `${name} will be taken out of your cart.`, confirmLabel: 'Remove', tone: 'danger', icon: 'trash' });
      if (ok) setCart((prev) => prev.filter((line) => line.variantId !== variantId));
    },
    [variants, confirm]
  );

  const clearCart = useCallback(async () => {
    const ok = await confirm({ title: 'Empty your cart?', message: 'Every item will be removed from your cart.', confirmLabel: 'Empty cart', tone: 'danger', icon: 'trash' });
    if (ok) setCart([]);
  }, [confirm]);

  // ----- Wishlist (stored per item, shown per product) -----

  const isFavourite = useCallback((product) => product.variants.some((v) => favourites.includes(v.id)), [favourites]);

  const toggleFavourite = useCallback(
    async (product) => {
      const saved = product.variants.find((v) => favourites.includes(v.id));
      const id = saved?.id ?? product.variants[0].id;
      const before = favourites;
      setFavourites(saved ? favourites.filter((f) => f !== id) : [...favourites, id]);
      if (customer) {
        try {
          setFavourites((await api('/favorites', { body: { productId: Number(id) } })).ids);
        } catch (error) {
          setFavourites(before);
          notify({ kind: 'error', title: 'Couldn’t update your wishlist', message: error.message });
          return;
        }
      }
      notify(
        saved
          ? { kind: 'info', title: 'Removed from wishlist', message: product.name }
          : {
              kind: 'success',
              title: 'Saved to wishlist',
              message: customer ? product.name : `${product.name} is saved in this browser. Sign in to keep it on your account.`,
              action: { label: 'View', run: () => go('wishlist') },
            }
      );
    },
    [favourites, customer, notify]
  );

  const wishlist = useMemo(() => products.filter((p) => p.variants.some((v) => favourites.includes(v.id))), [products, favourites]);

  // ----- Accounts -----

  const login = useCallback(
    async (email, password) => {
      await api('/login', { body: { email, password } });
      const session = await loadSession();
      notify({ kind: 'success', title: `Welcome back, ${session.customer?.name?.split(' ')[0] ?? ''}`.trim() });
      return session;
    },
    [loadSession, notify]
  );

  const register = useCallback(
    async (input) => {
      const result = await api('/register', { body: input });
      await loadSession();
      notify({ kind: 'success', title: 'Account created', message: result.message });
      return result;
    },
    [loadSession, notify]
  );

  const logout = useCallback(async () => {
    const ok = await confirm({
      title: 'Log out?',
      message: 'Your cart will be cleared on this device. Your wishlist and orders stay on your account.',
      confirmLabel: 'Log out',
      tone: 'danger',
      icon: 'logout',
    });
    if (!ok) return;
    try {
      const result = await api('/logout', { body: {} });
      setCsrfToken(result.csrfToken);
    } catch {
      // Already signed out on the server, or offline: reload the session either way.
    }
    setCustomer(null);
    setCart([]);
    setFavourites([]);
    storage.set(KEYS.cart, []);
    await loadSession().catch(() => undefined);
    go('home');
    notify({ kind: 'info', title: 'You’re logged out' });
  }, [confirm, loadSession, notify]);

  const refreshCustomer = useCallback(async () => {
    const session = await api('/session');
    setCustomer(session.customer);
    return session.customer;
  }, []);

  const orderPlaced = useCallback(() => {
    setCart([]);
    loadCatalog().catch(() => undefined);
  }, [loadCatalog]);

  const value = {
    booted,
    bootError,
    shop,
    content,
    customer,
    products,
    variants,
    categories,
    cart: cartLines,
    cartCount,
    cartSubtotal,
    addToCart,
    quickAdd,
    picking,
    closePicker,
    setQuantity,
    removeFromCart,
    clearCart,
    wishlist,
    isFavourite,
    toggleFavourite,
    login,
    register,
    logout,
    refreshCustomer,
    orderPlaced,
    toast,
    notify,
    closeToast,
    dialog,
    confirm,
    settleDialog,
  };

  return <ShopContext.Provider value={value}>{children}</ShopContext.Provider>;
}
