import { RefreshCw } from 'lucide-react';
import { BottomNav } from './components/BottomNav';
import { Footer } from './components/Footer';
import { Header } from './components/Header';
import { MobileHeader } from './components/MobileHeader';
import { OptionSheet } from './components/OptionSheet';
import { ConfirmDialog, Toast } from './components/Overlays';
import { Button, Spinner } from './components/ui';
import { useRoute } from './lib/route';
import { ShopProvider, useShop } from './lib/shop';
import { AboutPage } from './pages/AboutPage';
import { AccountPage } from './pages/AccountPage';
import { AuthPage } from './pages/AuthPage';
import { CartPage } from './pages/CartPage';
import { CheckoutPage } from './pages/CheckoutPage';
import { ContactPage } from './pages/ContactPage';
import { ArticlePage, ArticlesPage } from './pages/ArticlesPage';
import { OrderPage } from './pages/OrderPage';
import { HomePage } from './pages/HomePage';
import { PromoPage } from './pages/PromoPage';
import { ProductPage } from './pages/ProductPage';
import { ShopPage } from './pages/ShopPage';
import { WishlistPage } from './pages/WishlistPage';

const AUTH = ['login', 'register', 'forgot', 'reset'];
// Pages with their own action bar at the bottom on phones.
const NO_TABS = ['product', 'checkout', 'article', ...AUTH];

function Page({ route }) {
  const { customer } = useShop();
  const { page, param, query } = route;
  switch (page) {
    case 'shop':
    case 'categories':
      return <ShopPage query={query} />;
    case 'product':
      return <ProductPage id={param} query={query} />;
    case 'cart':
      return <CartPage />;
    case 'wishlist':
      return customer ? <AccountPage tab="wishlist" /> : <WishlistPage />;
    case 'checkout':
      return <CheckoutPage />;
    case 'account':
      return <AccountPage tab={param} />;
    case 'order':
      return <OrderPage id={param} />;
    case 'promo':
      return <PromoPage query={query} />;
    case 'articles':
      return <ArticlesPage query={query} />;
    case 'article':
      return <ArticlePage slug={param} />;
    case 'about':
      return <AboutPage />;
    case 'contact':
      return <ContactPage key={route.query.topic ?? 'message'} project={route.query.topic === 'project'} />;
    case 'login':
    case 'register':
    case 'forgot':
    case 'reset':
      return <AuthPage mode={page} query={query} />;
    default:
      return <HomePage query={query} />;
  }
}

function Shell() {
  const route = useRoute();
  const { booted, bootError } = useShop();
  const page = route.page === 'categories' ? 'shop' : route.page;

  if (!booted) {
    return (
      <div className="grid min-h-dvh place-items-center">
        <Spinner label="Loading the shop" />
      </div>
    );
  }
  if (bootError) {
    return (
      <div className="grid min-h-dvh place-items-center px-6 text-center">
        <div>
          <p className="text-lg font-bold">The shop didn’t load</p>
          <p className="mt-1 text-muted">{bootError}</p>
          <Button className="mt-5" onClick={() => window.location.reload()}>
            <RefreshCw className="size-4" aria-hidden="true" /> Try again
          </Button>
        </div>
      </div>
    );
  }

  return (
    <div className="flex min-h-dvh flex-col">
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[80] focus:rounded-full focus:bg-white focus:px-4 focus:py-2 focus:shadow">
        Skip to content
      </a>
      <Header page={page === 'order' ? 'account' : page} />
      {page === 'home' ? <MobileHeader /> : null}
      <main id="main" className="flex-1">
        <Page route={route} />
      </main>
      {AUTH.includes(page) ? null : <Footer />}
      {NO_TABS.includes(page) ? null : <BottomNav page={page === 'order' ? 'account' : page} />}
      <OptionSheet />
      <Toast />
      <ConfirmDialog />
    </div>
  );
}

export default function App() {
  return (
    <ShopProvider>
      <Shell />
    </ShopProvider>
  );
}
