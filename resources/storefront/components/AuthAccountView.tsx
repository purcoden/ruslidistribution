import { ShopLogo } from '../../shared/ShopLogo';
import React, { useEffect, useState } from 'react';
import {
  ArrowLeft,
  CheckCircle2,
  ClipboardList,
  Download,
  Eye,
  EyeOff,
  FileText,
  Gift,
  Heart,
  LayoutDashboard,
  LogOut,
  MapPin,
  ShieldCheck,
  ShoppingBag,
  Truck,
  UserCheck,
  UserCog,
  Users,
} from 'lucide-react';
import friedShallotsImg from '../assets/images/fried_shallots.jpg';
import {
  AppView,
  AuthMode,
  AuthUser,
  Order,
  Product,
} from '../types/distributor';
import { ApiError, api, urls } from '../lib/api';
import {
  formatCurrency,
  validateForgotPasswordForm,
  validateLoginForm,
  validateRegisterForm,
} from '../utils/wholesale';
import { useShop } from '../lib/shop';
import { NewsCheckbox } from '../../shared/Deals';
import { PointsPanel, WelcomePoints } from '../../shared/Points';
import { ReferralField, ReferralPanel, forgetReferral, savedReferral } from '../../shared/Referral';
import { TierCard } from './TierCard';
import { PageHeader } from './PageHeader';

type WooAccountTab =
  | 'dashboard'
  | 'orders'
  | 'points'
  | 'referrals'
  | 'wishlist'
  | 'downloads'
  | 'addresses'
  | 'details';

export interface RegisterInput {
  storeName: string;
  abn: string | null;
  name: string;
  email: string;
  phone: string;
  address: string;
  suburb: string;
  state: string;
  postcode: string;
  password: string;
  password_confirmation: string;
  news: boolean;
  referral: string | null;
}

export interface AddressInput {
  label: string;
  recipient: string;
  phone: string;
  email: string;
  address: string;
  suburb: string;
  state: string;
  postcode: string;
}

interface AuthAccountViewProps {
  currentUser: AuthUser | null;
  staffUser: AuthUser | null;
  orders: Order[];
  products: Product[];
  wishlistCount: number;
  cartCount: number;
  resetLink: { token: string; email: string } | null;
  onLogin: (email: string, password: string) => Promise<void>;
  onRegister: (input: RegisterInput) => Promise<string>;
  onForgot: (email: string) => Promise<void>;
  onReset: (input: { token: string; email: string; password: string; password_confirmation: string }) => Promise<void>;
  onResetDone: () => void;
  onLogout: () => void;
  onUpdateProfile: (input: { name: string; phone: string; city: string; news: boolean }) => Promise<void>;
  onChangePassword: (input: { current_password: string; password: string; password_confirmation: string }) => Promise<void>;
  onAddAddress: (input: AddressInput) => Promise<void>;
  onDefaultAddress: (id: number) => Promise<void>;
  onInspectOrder: (order: Order) => void;
  onNavigate: (view: AppView) => void;
  /** Section from the address bar ("#account/wishlist"); null opens the dashboard. */
  tab: string | null;
  onTabChange: (tab: WooAccountTab) => void;
  wishlistPanel: React.ReactNode;
}

const ACCOUNT_TABS: WooAccountTab[] = ['dashboard', 'orders', 'points', 'referrals', 'wishlist', 'downloads', 'addresses', 'details'];
const toTab = (tab: string | null): WooAccountTab => (ACCOUNT_TABS.includes(tab as WooAccountTab) ? (tab as WooAccountTab) : 'dashboard');

const AU_STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

const fieldErrors = (error: unknown, map: Record<string, string> = {}): Record<string, string> => {
  if (!(error instanceof ApiError)) return { form: 'Something went wrong. Please try again.' };
  const out: Record<string, string> = {};
  for (const [key, message] of Object.entries(error.errors)) out[map[key] ?? key] = message;
  if (Object.keys(out).length === 0) out.form = error.message;
  return out;
};

export const AuthAccountView: React.FC<AuthAccountViewProps> = ({
  currentUser,
  staffUser,
  orders,
  products,
  wishlistCount,
  cartCount,
  resetLink,
  onLogin,
  onRegister,
  onForgot,
  onReset,
  onResetDone,
  onLogout,
  onUpdateProfile,
  onChangePassword,
  onAddAddress,
  onDefaultAddress,
  onInspectOrder,
  onNavigate,
  tab,
  onTabChange,
  wishlistPanel,
}) => {
  const shop = useShop();
  const [authMode, setAuthMode] = useState<AuthMode>(resetLink ? 'reset' : tab === 'register' ? 'register' : 'login');
  const [busy, setBusy] = useState(false);
  const [registeredMessage, setRegisteredMessage] = useState('');
  const [resetPassword, setResetPassword] = useState('');
  const [resetConfirm, setResetConfirm] = useState('');
  const [resetErrors, setResetErrors] = useState<Record<string, string>>({});
  const [resetDone, setResetDone] = useState(false);

  useEffect(() => {
    if (resetLink) setAuthMode('reset');
  }, [resetLink]);
  const [showPassword, setShowPassword] = useState(false);

  // WooCommerce My Account active endpoint
  const [accountTab, setAccountTab] = useState<WooAccountTab>(toTab(tab));
  useEffect(() => setAccountTab(toTab(tab)), [tab]);
  useEffect(() => onTabChange(accountTab), [accountTab]); // eslint-disable-line react-hooks/exhaustive-deps

  // New delivery address form
  const [editingAddress, setEditingAddress] = useState(false);
  const [addrLabel, setAddrLabel] = useState('');
  const [addrRecipient, setAddrRecipient] = useState('');
  const [addrPhone, setAddrPhone] = useState('');
  const [addrEmail, setAddrEmail] = useState('');
  const [addrStreet, setAddrStreet] = useState('');
  const [addrSuburb, setAddrSuburb] = useState('');
  const [addrState, setAddrState] = useState('NSW');
  const [addrPostcode, setAddrPostcode] = useState('');
  const [addrErrors, setAddrErrors] = useState<Record<string, string>>({});
  const [addressSavedMsg, setAddressSavedMsg] = useState('');

  // Account details form state
  const [detailName, setDetailName] = useState('');
  const [detailPhone, setDetailPhone] = useState('');
  const [detailCity, setDetailCity] = useState('');
  const [detailNews, setDetailNews] = useState(Boolean(currentUser?.news));
  const [detailCurrPass, setDetailCurrPass] = useState('');
  const [detailNewPass, setDetailNewPass] = useState('');
  const [detailConfirmPass, setDetailConfirmPass] = useState('');
  const [detailError, setDetailError] = useState('');
  const [detailSavedMsg, setDetailSavedMsg] = useState('');

  // Login state
  const [loginEmail, setLoginEmail] = useState('');
  const [loginPassword, setLoginPassword] = useState('');
  const [loginErrors, setLoginErrors] = useState<Record<string, string>>({});

  // Register state
  const [regName, setRegName] = useState('');
  const [regStoreName, setRegStoreName] = useState('');
  const [regEmail, setRegEmail] = useState('');
  const [regPhone, setRegPhone] = useState('');
  const [regAbn, setRegAbn] = useState('');
  const [regStreet, setRegStreet] = useState('');
  const [regSuburb, setRegSuburb] = useState('');
  const [regState, setRegState] = useState('NSW');
  const [regPostcode, setRegPostcode] = useState('');
  const [regPassword, setRegPassword] = useState('');
  const [regConfirm, setRegConfirm] = useState('');
  const [regNews, setRegNews] = useState(false);
  const [regReferral, setRegReferral] = useState(savedReferral);
  const [regErrors, setRegErrors] = useState<Record<string, string>>({});

  // Forgot password state
  const [forgotEmail, setForgotEmail] = useState('');
  const [forgotError, setForgotError] = useState('');
  const [forgotSent, setForgotSent] = useState(false);

  // The API only ever returns this customer's own orders.
  const memberOrders = orders;

  const resetAddressForm = () => {
    setAddrLabel('');
    setAddrRecipient('');
    setAddrPhone('');
    setAddrEmail('');
    setAddrStreet('');
    setAddrSuburb('');
    setAddrState('NSW');
    setAddrPostcode('');
    setAddrErrors({});
  };

  const handleDefaultAddress = async (id: number) => {
    if (busy) return;
    setBusy(true);
    try {
      await onDefaultAddress(id);
      setAddressSavedMsg('Default address changed. Your next orders go to it.');
    } catch {
      setAddressSavedMsg('We couldn’t change your default address. Please try again.');
    } finally {
      setBusy(false);
    }
  };

  const handleSaveAddress = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy) return;
    setBusy(true);
    try {
      await onAddAddress({ label: addrLabel.trim(), recipient: addrRecipient.trim(), phone: addrPhone.trim(), email: addrEmail.trim(), address: addrStreet.trim(), suburb: addrSuburb.trim(), state: addrState, postcode: addrPostcode.trim() });
      setEditingAddress(false);
      resetAddressForm();
      setAddressSavedMsg('Address added. You can choose it at checkout.');
    } catch (error) {
      setAddrErrors(fieldErrors(error));
    } finally {
      setBusy(false);
    }
  };

  const openDetailsTab = () => {
    if (currentUser) {
      setDetailName(currentUser.name);
      setDetailPhone(currentUser.phone);
      setDetailCity(currentUser.city);
      setDetailNews(Boolean(currentUser.news));
      setDetailCurrPass('');
      setDetailNewPass('');
      setDetailConfirmPass('');
      setDetailError('');
      setDetailSavedMsg('');
    }
    setAccountTab('details');
  };

  const handleSaveDetails = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy) return;
    if (!detailName.trim() || !detailPhone.trim()) {
      setDetailError('Contact name and phone are required.');
      return;
    }
    if (detailNewPass && detailNewPass !== detailConfirmPass) {
      setDetailError('New password and confirmation do not match.');
      return;
    }
    setBusy(true);
    setDetailError('');
    try {
      await onUpdateProfile({ name: detailName.trim(), phone: detailPhone.trim(), city: detailCity.trim(), news: detailNews });
      if (detailNewPass) {
        await onChangePassword({ current_password: detailCurrPass, password: detailNewPass, password_confirmation: detailConfirmPass });
      }
      setDetailCurrPass('');
      setDetailNewPass('');
      setDetailConfirmPass('');
      setDetailSavedMsg(detailNewPass ? 'Details and password updated.' : 'Account details updated.');
    } catch (error) {
      setDetailSavedMsg('');
      setDetailError(Object.values(fieldErrors(error))[0]);
    } finally {
      setBusy(false);
    }
  };

  const handleDownloadCsvPriceList = () => {
    if (!currentUser) return;
    const cell = (value: string | number) => `"${String(value).replace(/"/g, '""')}"`;
    const headers = ['SKU', 'Product', 'Category', 'Size', 'Packs per carton', 'Pack price (AUD)', 'Carton price (AUD)', 'Quantity prices'];
    const rows = products.map((p) => [
      cell(p.sku),
      cell(p.name),
      cell(p.category),
      cell(p.netWeight),
      p.packsPerCarton,
      p.pricePerPack.toFixed(2),
      p.pricePerCarton.toFixed(2),
      cell(p.tiers.filter((t) => t.minQty > 1).map((t) => `${t.label}: ${t.pricePerCarton.toFixed(2)}`).join('; ')),
    ]);
    const csv = [headers.join(','), ...rows.map((r) => r.join(','))].join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `ana-foods-price-list-${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
  };

  const handleLoginSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy) return;
    const errs = validateLoginForm({ email: loginEmail, password: loginPassword });
    if (Object.keys(errs).length > 0) {
      setLoginErrors(errs);
      return;
    }
    setBusy(true);
    try {
      await onLogin(loginEmail.trim(), loginPassword);
      setLoginErrors({});
      setLoginPassword('');
    } catch (error) {
      setLoginErrors(fieldErrors(error, { form: 'email' }));
    } finally {
      setBusy(false);
    }
  };

  const handleRegisterSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy) return;
    const errs = validateRegisterForm({
      name: regName,
      storeName: regStoreName,
      email: regEmail,
      phone: regPhone,
      password: regPassword,
      confirmPassword: regConfirm,
    });
    const abnDigits = regAbn.replace(/\D/g, '');
    if (abnDigits && abnDigits.length !== 11) errs.abn = 'ABN has 11 digits.';
    if (!regStreet.trim()) errs.address = 'Street address is required.';
    if (!regSuburb.trim()) errs.suburb = 'Suburb is required.';
    if (!/^\d{4}$/.test(regPostcode.trim())) errs.postcode = 'Postcode has 4 digits.';
    if (Object.keys(errs).length > 0) {
      setRegErrors(errs);
      return;
    }
    setBusy(true);
    try {
      const message = await onRegister({
        storeName: regStoreName.trim(),
        abn: regAbn.trim() || null,
        name: regName.trim(),
        email: regEmail.trim(),
        phone: regPhone.trim(),
        address: regStreet.trim(),
        suburb: regSuburb.trim(),
        state: regState,
        postcode: regPostcode.trim(),
        password: regPassword,
        password_confirmation: regConfirm,
        news: regNews,
        referral: regReferral || null,
      });
      forgetReferral();
      setRegReferral('');
      setRegErrors({});
      setRegPassword('');
      setRegConfirm('');
      setRegisteredMessage(message);
    } catch (error) {
      setRegErrors(fieldErrors(error, { password_confirmation: 'confirmPassword' }));
    } finally {
      setBusy(false);
    }
  };

  const handleForgotSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy) return;
    const err = validateForgotPasswordForm(forgotEmail);
    if (err) {
      setForgotError(err);
      return;
    }
    setBusy(true);
    try {
      await onForgot(forgotEmail.trim());
      setForgotError('');
      setForgotSent(true);
    } catch (error) {
      setForgotError(Object.values(fieldErrors(error))[0]);
    } finally {
      setBusy(false);
    }
  };

  const handleResetSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy || !resetLink) return;
    if (resetPassword !== resetConfirm) {
      setResetErrors({ password: 'Passwords do not match.' });
      return;
    }
    setBusy(true);
    try {
      await onReset({ token: resetLink.token, email: resetLink.email, password: resetPassword, password_confirmation: resetConfirm });
      setResetErrors({});
      setResetDone(true);
    } catch (error) {
      setResetErrors(fieldErrors(error));
    } finally {
      setBusy(false);
    }
  };

  if (currentUser) {
    const wooNavItems: {
      id: WooAccountTab;
      label: string;
      icon: React.ReactNode;
      count?: number;
    }[] = [
      {
        id: 'dashboard',
        label: 'Dashboard',
        icon: <LayoutDashboard className="w-4 h-4" aria-hidden="true" />,
      },
      {
        id: 'orders',
        label: 'Orders',
        icon: <ShoppingBag className="w-4 h-4" aria-hidden="true" />,
        count: memberOrders.length,
      },
      ...(currentUser.points && shop?.points
        ? [{ id: 'points' as const, label: 'My points', icon: <Gift className="w-4 h-4" aria-hidden="true" />, count: currentUser.points.balance }]
        : []),
      ...(shop?.referrals ? [{ id: 'referrals' as const, label: 'Refer friends', icon: <Users className="w-4 h-4" aria-hidden="true" /> }] : []),
      {
        id: 'wishlist',
        label: 'Wishlist',
        icon: <Heart className="w-4 h-4" aria-hidden="true" />,
        count: wishlistCount,
      },
      {
        id: 'downloads',
        label: 'Price Lists & Downloads',
        icon: <Download className="w-4 h-4" aria-hidden="true" />,
      },
      {
        id: 'addresses',
        label: 'Addresses',
        icon: <MapPin className="w-4 h-4" aria-hidden="true" />,
      },
      {
        id: 'details',
        label: 'Account details',
        icon: <UserCog className="w-4 h-4" aria-hidden="true" />,
      },
    ];

    return (
      <>
      <PageHeader page="account" compact width="max-w-5xl px-4 sm:px-6" title="My Account" onBack={() => onNavigate('home')} backLabel="Back to home" />
      <div className="max-w-5xl mx-auto px-4 sm:px-6 pt-5 pb-24 md:py-8 space-y-6">
        {/* Account Banner Header */}
        <div className="bg-gradient-to-br from-[#E2F0CF] to-[#F7FAF1] rounded-[24px] shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] p-6 sm:p-7 flex flex-col sm:flex-row sm:items-center justify-between gap-5">
          <div className="flex items-center gap-4">
            <div className="w-14 h-14 rounded-2xl bg-[#3D7B1B] text-white flex items-center justify-center shrink-0 shadow-sm">
              <UserCheck className="w-7 h-7" aria-hidden="true" />
            </div>
            <div>
              <p className="text-xs font-semibold text-[#3D7B1B]">
                My Account · {currentUser.customerCode ?? ''} {currentUser.tierLabel ? `· ${currentUser.tierLabel}` : ''}
              </p>
              <h2 className="font-display text-2xl font-bold text-[#0B3E1D]">
                {currentUser.storeName}
              </h2>
              <p className="text-sm text-[#4F6356]">
                {currentUser.name} · {currentUser.email}
              </p>
            </div>
          </div>

          <button
            type="button"
            onClick={onLogout}
            className="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-full bg-white text-sm font-semibold text-[#DC2626] shadow-2xs hover:bg-[#FEF2F2] min-h-[44px] self-start sm:self-auto"
          >
            <LogOut className="w-4 h-4" aria-hidden="true" />
            <span>Log out</span>
          </button>
        </div>

        {/* WooCommerce My Account Two-Column Layout */}
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
          {/* Left Navigation Menu (.woocommerce-MyAccount-navigation) */}
          <nav
            aria-label="My Account navigation"
            className="lg:col-span-4 bg-white rounded-[22px] border border-[#EAE6DC] shadow-[0_8px_24px_-6px_rgba(16,42,28,0.06)] overflow-hidden"
          >
            <ul className="divide-y divide-[#EFECE4]" role="tablist">
              {wooNavItems.map((item) => {
                const isActive = accountTab === item.id;
                return (
                  <li key={item.id} role="presentation">
                    <button
                      type="button"
                      role="tab"
                      aria-selected={isActive}
                      onClick={() => {
                        if (item.id === 'details') {
                          openDetailsTab();
                        } else {
                          setAddressSavedMsg('');
                          setAccountTab(item.id);
                        }
                      }}
                      className={`w-full px-5 py-3.5 text-left text-sm font-semibold flex items-center justify-between gap-3 transition-colors ${
                        isActive
                          ? 'bg-[#0B3E1D] text-white'
                          : 'text-[#102A1C] hover:bg-[#F7FAF1]'
                      }`}
                    >
                      <span className="flex items-center gap-3">
                        <span
                          className={
                            isActive ? 'text-[#A8D946]' : 'text-[#3D7B1B]'
                          }
                        >
                          {item.icon}
                        </span>
                        <span>{item.label}</span>
                      </span>
                      {typeof item.count === 'number' && (
                        <span
                          className={`text-xs font-bold tabular-nums px-2 py-0.5 rounded-full ${
                            isActive
                              ? 'bg-[#3D7B1B] text-white'
                              : 'bg-[#EAF3DD] text-[#0B3E1D]'
                          }`}
                        >
                          {item.count}
                        </span>
                      )}
                    </button>
                  </li>
                );
              })}

              <li>
                <button
                  type="button"
                  onClick={onLogout}
                  className="w-full px-5 py-3.5 text-left text-sm font-semibold text-[#DC2626] hover:bg-[#FEF2F2] flex items-center gap-3 transition-colors"
                >
                  <LogOut className="w-4 h-4" aria-hidden="true" />
                  <span>Log out</span>
                </button>
              </li>
            </ul>
          </nav>

          {/* Right Endpoint Content Panel (.woocommerce-MyAccount-content) */}
          <section
            aria-label="My Account section content"
            className="lg:col-span-8 bg-white rounded-[22px] border border-[#EAE6DC] shadow-[0_8px_24px_-6px_rgba(16,42,28,0.06)] p-6 sm:p-7 space-y-6"
          >
            {accountTab === 'dashboard' && (
              <div className="space-y-6">
                <div className="space-y-2.5 text-sm text-[#395746] leading-relaxed">
                  <p>
                    Hello{' '}
                    <strong className="text-[#0B3E1D]">
                      {currentUser.name}
                    </strong>{' '}
                    (not{' '}
                    <strong className="text-[#0B3E1D]">
                      {currentUser.name}
                    </strong>
                    ?{' '}
                    <button
                      type="button"
                      onClick={onLogout}
                      className="font-semibold text-[#3D7B1B] hover:underline"
                    >
                      Log out
                    </button>
                    )
                  </p>
                  <p>
                    From your account dashboard you can view your{' '}
                    <button
                      type="button"
                      onClick={() => setAccountTab('orders')}
                      className="font-semibold text-[#3D7B1B] hover:underline"
                    >
                      recent orders
                    </button>
                    , manage your{' '}
                    <button
                      type="button"
                      onClick={() => setAccountTab('addresses')}
                      className="font-semibold text-[#3D7B1B] hover:underline"
                    >
                      delivery addresses
                    </button>
                    , download your{' '}
                    <button
                      type="button"
                      onClick={() => setAccountTab('downloads')}
                      className="font-semibold text-[#3D7B1B] hover:underline"
                    >
                      price list
                    </button>
                    , and edit your{' '}
                    <button
                      type="button"
                      onClick={openDetailsTab}
                      className="font-semibold text-[#3D7B1B] hover:underline"
                    >
                      password and account details
                    </button>
                    .
                  </p>
                </div>

                {/* Member Account Summary Strip */}
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3.5 pt-2">
                  <div className="rounded-2xl bg-[#FAF8F3] border border-[#EFECE4] p-4">
                    <p className="text-xs text-[#73847A]">Account balance</p>
                    <p className="font-display text-base font-bold text-[#0B3E1D] tabular-nums mt-1">
                      {formatCurrency(currentUser.owing ?? 0)} owing
                    </p>
                    {(currentUser.overdue ?? 0) > 0 && (
                      <p className="text-xs font-semibold text-[#DC2626] mt-0.5 tabular-nums">
                        {formatCurrency(currentUser.overdue ?? 0)} overdue
                      </p>
                    )}
                    {currentUser.creditRemaining != null && (
                      <p className="text-xs text-[#5D7064] mt-0.5 tabular-nums">
                        {formatCurrency(Math.max(0, currentUser.creditRemaining))} credit left
                      </p>
                    )}
                  </div>
                  <div className="rounded-2xl bg-[#FAF8F3] border border-[#EFECE4] p-4">
                    <p className="text-xs text-[#73847A]">Orders Placed</p>
                    <p className="font-display text-base font-bold text-[#0B3E1D] tabular-nums mt-1">
                      {memberOrders.length}{' '}
                      {memberOrders.length === 1 ? 'order' : 'orders'}
                    </p>
                  </div>
                  <div className="rounded-2xl bg-[#FAF8F3] border border-[#EFECE4] p-4">
                    <p className="text-xs text-[#73847A]">Cart &amp; Wishlist</p>
                    <p className="font-display text-base font-bold text-[#0B3E1D] tabular-nums mt-1">
                      {cartCount} cart · {wishlistCount} saved
                    </p>
                  </div>
                </div>

                <TierCard label={currentUser.tierLabel} next={currentUser.nextTier} />

                {currentUser.onHold && (
                  <p className="text-xs sm:text-sm text-[#92400E] bg-[#FEF3C7] px-4 py-3 rounded-xl">
                    Your account is new or on hold, so we check each order before it’s confirmed. We’ll be in touch if anything is needed.
                  </p>
                )}

                <div className="flex flex-wrap items-center gap-3 pt-2 border-t border-[#EFECE4]">
                  <button
                    type="button"
                    onClick={() => onNavigate('categories')}
                    className="px-5 py-2.5 rounded-full bg-[#3D7B1B] text-white text-xs sm:text-sm font-semibold hover:bg-[#2E6113] shadow-sm shadow-[#3D7B1B]/20"
                  >
                    Browse Products &amp; Prices
                  </button>
                  <button
                    type="button"
                    onClick={() => onNavigate('cart')}
                    className="px-5 py-2.5 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-xs sm:text-sm font-semibold hover:bg-[#DCEBC7]"
                  >
                    Open Shopping Cart ({cartCount})
                  </button>
                </div>
              </div>
            )}

            {accountTab === 'points' && currentUser.points && shop?.points && (
              <PointsPanel account={currentUser.points} rules={shop.points} money={formatCurrency} titleClass="font-display text-lg font-bold text-[#0B3E1D]" />
            )}

            {accountTab === 'referrals' && shop?.referrals && shop.points && (
              <ReferralPanel load={() => api('/account/referrals')} rules={shop.points} money={formatCurrency} titleClass="font-display text-lg font-bold text-[#0B3E1D]" />
            )}

            {accountTab === 'wishlist' && wishlistPanel}

            {accountTab === 'orders' && (
              <div className="space-y-4">
                <div className="flex items-center justify-between gap-3">
                  <h3 className="font-display text-lg font-bold text-[#0B3E1D]">
                    Orders
                  </h3>
                  <button
                    type="button"
                    onClick={() => onNavigate('orders')}
                    className="text-xs font-semibold text-[#3D7B1B] hover:underline"
                  >
                    Open Full Order Ledger →
                  </button>
                </div>

                {memberOrders.length === 0 ? (
                  <div className="rounded-2xl bg-[#FAF8F3] border border-[#EFECE4] p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <p className="text-sm text-[#4F6356]">
                      No order has been made yet.
                    </p>
                    <button
                      type="button"
                      onClick={() => onNavigate('categories')}
                      className="px-5 py-2.5 rounded-full bg-[#3D7B1B] text-white text-xs font-semibold hover:bg-[#2E6113] self-start sm:self-auto"
                    >
                      Browse products
                    </button>
                  </div>
                ) : (
                  <div className="overflow-x-auto rounded-2xl border border-[#EFECE4]">
                    <table className="w-full text-left border-collapse text-sm">
                      <thead>
                        <tr className="bg-[#FAF8F3] border-b border-[#EFECE4] text-xs font-semibold text-[#5D7064]">
                          <th className="py-3 px-4">Order</th>
                          <th className="py-3 px-4">Date</th>
                          <th className="py-3 px-4">Status</th>
                          <th className="py-3 px-4 text-right">Total</th>
                          <th className="py-3 px-4 text-right">Actions</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-[#EFECE4]">
                        {memberOrders.slice(0, 8).map((order) => (
                          <tr
                            key={order.id}
                            className="hover:bg-[#FAF8F3]/70 transition-colors"
                          >
                            <td className="py-3 px-4 font-mono text-xs font-semibold text-[#0B3E1D] whitespace-nowrap">
                              #{order.orderNumber}
                            </td>
                            <td className="py-3 px-4 text-xs text-[#5D7064] whitespace-nowrap">
                              {new Date(order.createdAt).toLocaleDateString(
                                'en-AU',
                                {
                                  day: '2-digit',
                                  month: 'short',
                                  year: 'numeric',
                                }
                              )}
                            </td>
                            <td className="py-3 px-4 text-xs font-semibold whitespace-nowrap">
                              <span
                                className={
                                  order.status === 'Completed'
                                    ? 'text-[#3D7B1B]'
                                    : order.status === 'Rejected' || order.status === 'Cancelled'
                                    ? 'text-[#DC2626]'
                                    : 'text-[#D97706]'
                                }
                              >
                                {order.progress?.label ?? order.status}
                              </span>
                            </td>
                            <td className="py-3 px-4 text-right font-semibold text-[#102A1C] tabular-nums whitespace-nowrap">
                              {formatCurrency(order.grandTotal)}
                            </td>
                            <td className="py-3 px-4 text-right whitespace-nowrap">
                              <button
                                type="button"
                                onClick={() => onInspectOrder(order)}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#EAF3DD] hover:bg-[#DCEBC7] text-[#0B3E1D] text-xs font-semibold"
                              >
                                <FileText
                                  className="w-3.5 h-3.5"
                                  aria-hidden="true"
                                />
                                <span>View</span>
                              </button>
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </div>
            )}

            {accountTab === 'downloads' && (
              <div className="space-y-4">
                <div>
                  <h3 className="font-display text-lg font-bold text-[#0B3E1D]">
                    Price Lists &amp; Downloads
                  </h3>
                  <p className="text-xs text-[#5D7064] mt-0.5">
                    Export your current prices, including carton quantity
                    prices.
                  </p>
                </div>

                <div className="overflow-x-auto rounded-2xl border border-[#EFECE4]">
                  <table className="w-full text-left border-collapse text-sm">
                    <thead>
                      <tr className="bg-[#FAF8F3] border-b border-[#EFECE4] text-xs font-semibold text-[#5D7064]">
                        <th className="py-3 px-4">Product / Document</th>
                        <th className="py-3 px-4">Tier Applied</th>
                        <th className="py-3 px-4">SKUs</th>
                        <th className="py-3 px-4 text-right">Download</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-[#EFECE4]">
                      <tr>
                        <td className="py-3.5 px-4 font-semibold text-[#102A1C]">
                          ANA Foods trade price list (CSV)
                        </td>
                        <td className="py-3.5 px-4 text-xs text-[#3D7B1B] font-semibold">
                          {currentUser.tierLabel}
                        </td>
                        <td className="py-3.5 px-4 text-xs text-[#5D7064] tabular-nums">
                          {products.length} lines
                        </td>
                        <td className="py-3.5 px-4 text-right">
                          <button
                            type="button"
                            onClick={handleDownloadCsvPriceList}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-[#3D7B1B] text-white text-xs font-semibold hover:bg-[#2E6113]"
                          >
                            <Download className="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Download CSV</span>
                          </button>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            )}

            {accountTab === 'addresses' && (
              <div className="space-y-4">
                <div>
                  <h3 className="font-display text-lg font-bold text-[#0B3E1D]">
                    Addresses
                  </h3>
                  <p className="text-xs sm:text-sm text-[#5D7064] mt-0.5">
                    Everything in your cart goes to your default address,
                    unless you change it at checkout.
                  </p>
                </div>

                {addressSavedMsg && (
                  <p className="text-xs font-semibold text-[#3D7B1B] bg-[#EAF3DD] px-4 py-2.5 rounded-xl">
                    {addressSavedMsg}
                  </p>
                )}

                {editingAddress ? (
                  <form
                    onSubmit={handleSaveAddress}
                    className="rounded-2xl bg-[#FAF8F3] border border-[#EAE6DC] p-5 space-y-4"
                    noValidate
                  >
                    <h4 className="font-display text-base font-bold text-[#0B3E1D]">
                      New delivery address
                    </h4>
                    {addrErrors.form && (
                      <p className="text-xs font-semibold text-[#DC2626]">{addrErrors.form}</p>
                    )}
                    <div className="space-y-3">
                      <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                          <label htmlFor="woo-addr-label" className="block text-xs font-semibold text-[#102A1C] mb-1">
                            Label
                          </label>
                          <input
                            id="woo-addr-label"
                            type="text"
                            value={addrLabel}
                            onChange={(e) => setAddrLabel(e.target.value)}
                            placeholder="e.g. Second store"
                            maxLength={40}
                            className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                          />
                        </div>
                        <div className="sm:col-span-2">
                          <label htmlFor="woo-addr-street" className="block text-xs font-semibold text-[#102A1C] mb-1">
                            Street address *
                          </label>
                          <input
                            id="woo-addr-street"
                            type="text"
                            value={addrStreet}
                            onChange={(e) => setAddrStreet(e.target.value)}
                            autoComplete="address-line1"
                            required
                            className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                          />
                          {addrErrors.address && <p className="text-xs text-[#DC2626] mt-1">{addrErrors.address}</p>}
                        </div>
                      </div>
                      <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                          <label htmlFor="woo-addr-recipient" className="block text-xs font-semibold text-[#102A1C] mb-1">
                            Recipient
                          </label>
                          <input
                            id="woo-addr-recipient"
                            value={addrRecipient}
                            onChange={(e) => setAddrRecipient(e.target.value)}
                            placeholder={currentUser.storeName}
                            maxLength={120}
                            className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                          />
                          {addrErrors.recipient && <p className="text-xs text-[#DC2626] mt-1">{addrErrors.recipient}</p>}
                        </div>
                        <div>
                          <label htmlFor="woo-addr-phone" className="block text-xs font-semibold text-[#102A1C] mb-1">
                            Phone
                          </label>
                          <input
                            id="woo-addr-phone"
                            value={addrPhone}
                            onChange={(e) => setAddrPhone(e.target.value)}
                            type="tel"
                            placeholder={currentUser.phone}
                            maxLength={30}
                            className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                          />
                          {addrErrors.phone && <p className="text-xs text-[#DC2626] mt-1">{addrErrors.phone}</p>}
                        </div>
                        <div>
                          <label htmlFor="woo-addr-email" className="block text-xs font-semibold text-[#102A1C] mb-1">
                            Email
                          </label>
                          <input
                            id="woo-addr-email"
                            value={addrEmail}
                            onChange={(e) => setAddrEmail(e.target.value)}
                            type="email"
                            maxLength={190}
                            className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                          />
                          {addrErrors.email && <p className="text-xs text-[#DC2626] mt-1">{addrErrors.email}</p>}
                        </div>
                      </div>
                      <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div className="col-span-2">
                          <label htmlFor="woo-addr-suburb" className="block text-xs font-semibold text-[#102A1C] mb-1">
                            Suburb *
                          </label>
                          <input
                            id="woo-addr-suburb"
                            type="text"
                            value={addrSuburb}
                            onChange={(e) => setAddrSuburb(e.target.value)}
                            autoComplete="address-level2"
                            className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                          />
                          {addrErrors.suburb && <p className="text-xs text-[#DC2626] mt-1">{addrErrors.suburb}</p>}
                        </div>
                        <div>
                          <label htmlFor="woo-addr-state" className="block text-xs font-semibold text-[#102A1C] mb-1">
                            State *
                          </label>
                          <select
                            id="woo-addr-state"
                            value={addrState}
                            onChange={(e) => setAddrState(e.target.value)}
                            className="w-full px-3 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                          >
                            {AU_STATES.map((st) => (
                              <option key={st} value={st}>{st}</option>
                            ))}
                          </select>
                        </div>
                        <div>
                          <label htmlFor="woo-addr-postcode" className="block text-xs font-semibold text-[#102A1C] mb-1">
                            Postcode *
                          </label>
                          <input
                            id="woo-addr-postcode"
                            type="text"
                            inputMode="numeric"
                            maxLength={4}
                            value={addrPostcode}
                            onChange={(e) => setAddrPostcode(e.target.value.replace(/\D/g, ''))}
                            autoComplete="postal-code"
                            className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B] tabular-nums"
                          />
                          {addrErrors.postcode && <p className="text-xs text-[#DC2626] mt-1">{addrErrors.postcode}</p>}
                        </div>
                      </div>
                    </div>
                    <div className="flex items-center gap-2.5">
                      <button
                        type="submit"
                        disabled={busy}
                        className="px-5 py-2 rounded-full bg-[#3D7B1B] text-white text-xs font-semibold hover:bg-[#2E6113] disabled:opacity-60"
                      >
                        {busy ? 'Saving…' : 'Save address'}
                      </button>
                      <button
                        type="button"
                        onClick={() => {
                          setEditingAddress(false);
                          resetAddressForm();
                        }}
                        className="px-4 py-2 rounded-full bg-white border border-[#D8E0D6] text-xs font-semibold text-[#5D7064]"
                      >
                        Cancel
                      </button>
                    </div>
                  </form>
                ) : (
                  <div className="space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                      {(currentUser.addresses ?? []).map((address) => (
                        <div key={address.id} className="rounded-2xl border border-[#EFECE4] p-5 space-y-2">
                          <div className="flex items-center justify-between gap-2">
                            <h4 className="font-display text-base font-bold text-[#0B3E1D]">{address.label}</h4>
                            {address.default && (
                              <span className="text-[11px] font-semibold text-[#3D7B1B] bg-[#EAF3DD] px-2 py-0.5 rounded-full">Default</span>
                            )}
                          </div>
                          <address className="not-italic text-xs sm:text-sm text-[#4F6356] leading-relaxed">
                            <p className="font-semibold text-[#102A1C]">{address.recipient}</p>
                            <p>{address.line}</p>
                            <p className="break-words">{[address.phone, address.email].filter(Boolean).join(' · ')}</p>
                          </address>
                          {!address.default && (
                            <button type="button" disabled={busy} onClick={() => handleDefaultAddress(address.id)} aria-label={`Make default, ${address.recipient}, ${address.line}`} className="-mb-2 min-h-11 text-sm font-semibold text-[#3D7B1B] hover:text-[#0B3E1D] disabled:opacity-50">
                              Make default
                            </button>
                          )}
                        </div>
                      ))}
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <p className="text-xs text-[#73847A]">
                        To change or remove an address, contact us and we’ll update it.
                      </p>
                      <button
                        type="button"
                        onClick={() => {
                          setAddressSavedMsg('');
                          setEditingAddress(true);
                        }}
                        className="px-5 py-2 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-xs font-semibold hover:bg-[#DCEBC7]"
                      >
                        Add an address
                      </button>
                    </div>
                  </div>
                )}
              </div>
            )}

            {accountTab === 'details' && (
              <form onSubmit={handleSaveDetails} className="space-y-4">
                <div>
                  <h3 className="font-display text-lg font-bold text-[#0B3E1D]">
                    Account details
                  </h3>
                  <p className="text-xs text-[#5D7064] mt-0.5">
                    Update your contact details or password. To change your
                    business name or email, contact us.
                  </p>
                </div>

                {detailSavedMsg && (
                  <p className="text-xs font-semibold text-[#3D7B1B] bg-[#EAF3DD] px-4 py-2.5 rounded-xl">
                    {detailSavedMsg}
                  </p>
                )}
                {detailError && (
                  <p className="text-xs font-semibold text-[#DC2626] bg-[#FEF2F2] px-4 py-2.5 rounded-xl">
                    {detailError}
                  </p>
                )}

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                  <div>
                    <label htmlFor="woo-detail-name" className="block text-xs font-semibold text-[#102A1C] mb-1">
                      Contact name *
                    </label>
                    <input id="woo-detail-name" type="text" value={detailName} onChange={(e) => setDetailName(e.target.value)} autoComplete="name" className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]" />
                  </div>
                  <div>
                    <label htmlFor="woo-detail-phone" className="block text-xs font-semibold text-[#102A1C] mb-1">
                      Mobile / phone *
                    </label>
                    <input id="woo-detail-phone" type="tel" value={detailPhone} onChange={(e) => setDetailPhone(e.target.value)} autoComplete="tel" className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]" />
                  </div>
                  <div>
                    <label htmlFor="woo-detail-city" className="block text-xs font-semibold text-[#102A1C] mb-1">
                      Suburb / area
                    </label>
                    <input id="woo-detail-city" type="text" value={detailCity} onChange={(e) => setDetailCity(e.target.value)} className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]" />
                  </div>
                  <div>
                    <p className="block text-xs font-semibold text-[#102A1C] mb-1">Business</p>
                    <p className="px-3.5 py-2.5 text-sm rounded-xl bg-[#FAF8F3] border border-[#EFECE4] text-[#4F6356] truncate">
                      {currentUser.storeName}{currentUser.abn ? ` · ABN ${currentUser.abn}` : ''}
                    </p>
                  </div>
                  <div className="sm:col-span-2">
                    <p className="block text-xs font-semibold text-[#102A1C] mb-1">Sign-in email</p>
                    <p className="px-3.5 py-2.5 text-sm rounded-xl bg-[#FAF8F3] border border-[#EFECE4] text-[#4F6356] truncate">{currentUser.email}</p>
                  </div>
                </div>

                <fieldset className="rounded-2xl bg-[#FAF8F3] border border-[#EFECE4] p-4 space-y-3">
                  <legend className="px-2 text-xs font-bold text-[#0B3E1D]">
                    Password change (optional)
                  </legend>
                  <div>
                    <label
                      htmlFor="woo-curr-pass"
                      className="block text-xs font-semibold text-[#102A1C] mb-1"
                    >
                      Current password (leave blank to keep unchanged)
                    </label>
                    <input
                      id="woo-curr-pass"
                      type="password"
                      value={detailCurrPass}
                      onChange={(e) => setDetailCurrPass(e.target.value)}
                      className="w-full px-3.5 py-2 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                    />
                  </div>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                      <label
                        htmlFor="woo-new-pass"
                        className="block text-xs font-semibold text-[#102A1C] mb-1"
                      >
                        New password
                      </label>
                      <input
                        id="woo-new-pass"
                        type="password"
                        value={detailNewPass}
                        onChange={(e) => setDetailNewPass(e.target.value)}
                        className="w-full px-3.5 py-2 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                      />
                    </div>
                    <div>
                      <label
                        htmlFor="woo-confirm-pass"
                        className="block text-xs font-semibold text-[#102A1C] mb-1"
                      >
                        Confirm new password
                      </label>
                      <input
                        id="woo-confirm-pass"
                        type="password"
                        value={detailConfirmPass}
                        onChange={(e) => setDetailConfirmPass(e.target.value)}
                        className="w-full px-3.5 py-2 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                      />
                    </div>
                  </div>
                </fieldset>

                <NewsCheckbox checked={detailNews} onChange={setDetailNews} />

                <button
                  type="submit"
                  disabled={busy}
                  className="px-6 py-2.5 rounded-full bg-[#3D7B1B] text-white text-xs sm:text-sm font-semibold hover:bg-[#2E6113] shadow-sm shadow-[#3D7B1B]/20 disabled:opacity-60"
                >
                  {busy ? 'Saving…' : 'Save changes'}
                </button>
              </form>
            )}
          </section>
        </div>
      </div>
      </>
    );
  }

  return (
    <div className="max-w-5xl mx-auto px-4 sm:px-6 pt-4 pb-24 md:py-10 space-y-5">
      {/* Mobile Header */}
      <div className="md:hidden flex items-center justify-between gap-3">
        <button
          type="button"
          onClick={() => onNavigate('home')}
          aria-label="Back to home"
          className="w-10 h-10 rounded-full bg-white shadow-[0_4px_14px_-4px_rgba(16,42,28,0.1)] inline-flex items-center justify-center text-[#102A1C]"
        >
          <ArrowLeft className="w-4 h-4" aria-hidden="true" />
        </button>
        <ShopLogo shop="food" size="h-14" />
        <span className="sr-only">
          {authMode === 'login'
            ? 'Sign In'
            : authMode === 'register'
            ? 'Trade Account'
            : 'Reset Password'}
        </span>
        <div className="w-10 h-10" aria-hidden="true" />
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-stretch">
        {/* Desktop Welcome Panel */}
        <div className="hidden lg:flex lg:col-span-5 bg-gradient-to-br from-[#E2F0CF] via-[#EDF6E1] to-[#F7FAF1] rounded-[26px] shadow-[0_10px_30px_-10px_rgba(16,42,28,0.08)] p-7 flex-col justify-between gap-5">
          <div className="space-y-3">
            <p className="text-xs font-semibold uppercase tracking-wider text-[#3D7B1B]">
              ANA Foods Online Shop
            </p>
            <h1 className="font-display text-3xl font-bold text-[#0B3E1D] leading-tight">
              Sign In for Reseller &amp; Wholesale Prices
            </h1>
            <p className="text-sm text-[#395746] leading-relaxed">
              Browse the full ANA Foods range anytime, then sign in to see
              your reseller or wholesale prices.
            </p>
          </div>

          <div className="w-full aspect-[4/3] rounded-2xl overflow-hidden shadow-[0_10px_24px_-8px_rgba(11,62,29,0.2)] bg-[#144B27]">
            <img
              src={friedShallotsImg}
              alt="ANA Foods crispy fried shallots"
              referrerPolicy="no-referrer"
              className="w-full h-full object-cover"
            />
          </div>

          <ul className="space-y-2.5 pt-2 border-t border-[#D3E3BD] text-xs text-[#234730]">
            <li className="flex items-center gap-2.5">
              <ShieldCheck
                className="w-4 h-4 text-[#3D7B1B] shrink-0"
                aria-hidden="true"
              />
              <span>Instant reseller &amp; wholesale carton prices once signed in</span>
            </li>
            <li className="flex items-center gap-2.5">
              <Truck
                className="w-4 h-4 text-[#3D7B1B] shrink-0"
                aria-hidden="true"
              />
              <span>Delivery to your store or pick-up from our warehouse</span>
            </li>
            <li className="flex items-center gap-2.5">
              <ClipboardList
                className="w-4 h-4 text-[#3D7B1B] shrink-0"
                aria-hidden="true"
              />
              <span>Easy online order tracking and itemised digital invoices</span>
            </li>
          </ul>
        </div>

        {/* Auth Form Column */}
        <div className="lg:col-span-7 flex flex-col gap-3.5">
          {(authMode === 'login' || authMode === 'register') && (
            <div
              className="grid grid-cols-2 w-full gap-1.5 p-1.5 bg-[#ECEAE1] rounded-full shadow-2xs"
              role="tablist"
              aria-label="Authentication mode"
            >
              <button
                type="button"
                role="tab"
                aria-selected={authMode === 'login'}
                onClick={() => setAuthMode('login')}
                className={`w-full inline-flex items-center justify-center px-4 py-2.5 text-sm font-semibold rounded-full min-h-[42px] transition-colors whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#3D7B1B] ${
                  authMode === 'login'
                    ? 'bg-[#3D7B1B] text-white shadow-sm shadow-[#3D7B1B]/25'
                    : 'text-[#4F6356] hover:text-[#0B3E1D]'
                }`}
              >
                Sign In
              </button>
              <button
                type="button"
                role="tab"
                aria-selected={authMode === 'register'}
                onClick={() => setAuthMode('register')}
                className={`w-full inline-flex items-center justify-center px-4 py-2.5 text-sm font-semibold rounded-full min-h-[42px] transition-colors whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#3D7B1B] ${
                  authMode === 'register'
                    ? 'bg-[#3D7B1B] text-white shadow-sm shadow-[#3D7B1B]/25'
                    : 'text-[#4F6356] hover:text-[#0B3E1D]'
                }`}
              >
                Create Account
              </button>
            </div>
          )}

          {/* Auth Form Card */}
          <div className="flex-1 bg-white rounded-[26px] p-6 sm:p-8 shadow-[0_10px_30px_-10px_rgba(16,42,28,0.08)] flex flex-col justify-center">

          {authMode === 'login' && (
            <form onSubmit={handleLoginSubmit} className="space-y-4" noValidate>
              <div>
                <h2 className="font-display text-xl sm:text-2xl font-bold text-[#102A1C]">
                  Welcome Back
                </h2>
                <p className="text-xs sm:text-sm text-[#73847A] mt-0.5">
                  Sign in with your customer account to view reseller or
                  wholesale prices and place orders.
                </p>
              </div>

              <div>
                <label
                  htmlFor="login-email"
                  className="block text-xs font-semibold text-[#102A1C] mb-1.5"
                >
                  Email Address
                </label>
                <input
                  id="login-email"
                  type="email"
                  value={loginEmail}
                  onChange={(e) => {
                    setLoginEmail(e.target.value);
                    if (loginErrors.email)
                      setLoginErrors({ ...loginErrors, email: '' });
                  }}
                  placeholder="name@yourstore.com.au"
                  className="w-full px-4 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] bg-[#FAF8F3]/60 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B] min-h-[46px]"
                />
                {loginErrors.email && (
                  <p className="text-xs text-[#DC2626] mt-1">
                    {loginErrors.email}
                  </p>
                )}
              </div>

              <div>
                <div className="flex items-center justify-between mb-1.5">
                  <label
                    htmlFor="login-password"
                    className="block text-xs font-semibold text-[#102A1C]"
                  >
                    Password
                  </label>
                  <button
                    type="button"
                    onClick={() => {
                      setAuthMode('forgot');
                      setForgotSent(false);
                      setForgotError('');
                    }}
                    className="text-xs font-semibold text-[#3D7B1B] hover:underline"
                  >
                    Forgot Password?
                  </button>
                </div>

                <div className="relative">
                  <input
                    id="login-password"
                    type={showPassword ? 'text' : 'password'}
                    value={loginPassword}
                    onChange={(e) => {
                      setLoginPassword(e.target.value);
                      if (loginErrors.password)
                        setLoginErrors({ ...loginErrors, password: '' });
                    }}
                    placeholder="Enter your password"
                    className="w-full pl-4 pr-11 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] bg-[#FAF8F3]/60 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B] min-h-[46px]"
                  />
                  <button
                    type="button"
                    onClick={() => setShowPassword((prev) => !prev)}
                    aria-label={
                      showPassword ? 'Hide password' : 'Show password'
                    }
                    className="absolute right-2 top-1/2 -translate-y-1/2 w-9 h-9 inline-flex items-center justify-center text-[#73847A]"
                  >
                    {showPassword ? (
                      <EyeOff className="w-4 h-4" aria-hidden="true" />
                    ) : (
                      <Eye className="w-4 h-4" aria-hidden="true" />
                    )}
                  </button>
                </div>
                {loginErrors.password && (
                  <p className="text-xs text-[#DC2626] mt-1">
                    {loginErrors.password}
                  </p>
                )}
              </div>

              {loginErrors.form && (
                <p className="text-xs text-[#DC2626]">{loginErrors.form}</p>
              )}

              <button
                type="submit"
                disabled={busy}
                className="w-full py-3.5 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/25 transition-colors min-h-[48px] disabled:opacity-60"
              >
                {busy ? 'Signing in…' : 'Sign In'}
              </button>

              {staffUser ? (
                <p className="text-center text-xs text-[#5D7064]">
                  Signed in as staff ({staffUser.name}).{' '}
                  <button type="button" onClick={() => onNavigate('pos')} className="font-semibold text-[#3D7B1B] hover:underline">
                    Open the cashier
                  </button>
                </p>
              ) : (
                <p className="text-center text-xs text-[#5D7064]">
                  ANA Foods staff?{' '}
                  <a href={urls.staffLogin} className="font-semibold text-[#3D7B1B] hover:underline">
                    Sign in to the cashier
                  </a>
                </p>
              )}

              <p className="text-center text-xs text-[#5D7064] pt-2">
                New to ANA Foods?{' '}
                <button
                  type="button"
                  onClick={() => setAuthMode('register')}
                  className="font-semibold text-[#3D7B1B] hover:underline"
                >
                  Create a customer account
                </button>
              </p>
            </form>
          )}

          {authMode === 'register' && !registeredMessage && (
            <form onSubmit={handleRegisterSubmit} noValidate className="space-y-4">
              <div>
                <h2 className="font-display text-xl font-bold text-[#102A1C]">
                  Create Your Customer Account
                </h2>
                <p className="text-xs text-[#73847A] mt-0.5">
                  Sign up to unlock reseller or wholesale pricing across every
                  product in our online shop.
                </p>
              </div>
              <WelcomePoints rules={shop?.points} money={formatCurrency} />

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label
                    htmlFor="reg-name"
                    className="block text-xs font-semibold text-[#102A1C] mb-1"
                  >
                    Owner / Contact Name
                  </label>
                  <input
                    id="reg-name"
                    type="text"
                    value={regName}
                    onChange={(e) => {
                      setRegName(e.target.value);
                      if (regErrors.name) setRegErrors({ ...regErrors, name: '' });
                    }}
                    placeholder="e.g. Jordan Taylor"
                    className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {regErrors.name && (
                    <p className="text-xs text-[#DC2626] mt-1">
                      {regErrors.name}
                    </p>
                  )}
                </div>

                <div>
                  <label
                    htmlFor="reg-store"
                    className="block text-xs font-semibold text-[#102A1C] mb-1"
                  >
                    Store / Wholesaler Name
                  </label>
                  <input
                    id="reg-store"
                    type="text"
                    value={regStoreName}
                    onChange={(e) => {
                      setRegStoreName(e.target.value);
                      if (regErrors.storeName)
                        setRegErrors({ ...regErrors, storeName: '' });
                    }}
                    placeholder="e.g. Valley Corner Grocers"
                    className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {regErrors.storeName && (
                    <p className="text-xs text-[#DC2626] mt-1">
                      {regErrors.storeName}
                    </p>
                  )}
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label
                    htmlFor="reg-email"
                    className="block text-xs font-semibold text-[#102A1C] mb-1"
                  >
                    Email
                  </label>
                  <input
                    id="reg-email"
                    type="email"
                    value={regEmail}
                    onChange={(e) => {
                      setRegEmail(e.target.value);
                      if (regErrors.email)
                        setRegErrors({ ...regErrors, email: '' });
                    }}
                    placeholder="store@email.com.au"
                    className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {regErrors.email && (
                    <p className="text-xs text-[#DC2626] mt-1">
                      {regErrors.email}
                    </p>
                  )}
                </div>

                <div>
                  <label
                    htmlFor="reg-phone"
                    className="block text-xs font-semibold text-[#102A1C] mb-1"
                  >
                    Mobile Number
                  </label>
                  <input
                    id="reg-phone"
                    type="tel"
                    value={regPhone}
                    onChange={(e) => {
                      setRegPhone(e.target.value);
                      if (regErrors.phone)
                        setRegErrors({ ...regErrors, phone: '' });
                    }}
                    placeholder="0412 345 678"
                    className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {regErrors.phone && (
                    <p className="text-xs text-[#DC2626] mt-1">
                      {regErrors.phone}
                    </p>
                  )}
                </div>
              </div>

              <div>
                <label htmlFor="reg-abn" className="block text-xs font-semibold text-[#102A1C] mb-1">
                  ABN <span className="font-normal text-[#6B7280]">(optional)</span>
                </label>
                <input
                  id="reg-abn"
                  type="text"
                  inputMode="numeric"
                  value={regAbn}
                  onChange={(e) => {
                    setRegAbn(e.target.value);
                    if (regErrors.abn) setRegErrors({ ...regErrors, abn: '' });
                  }}
                  placeholder="11 digits"
                  className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B] tabular-nums"
                />
                {regErrors.abn && <p className="text-xs text-[#DC2626] mt-1">{regErrors.abn}</p>}
              </div>

              <div>
                <label htmlFor="reg-street" className="block text-xs font-semibold text-[#102A1C] mb-1">
                  Delivery address
                </label>
                <input
                  id="reg-street"
                  type="text"
                  value={regStreet}
                  onChange={(e) => setRegStreet(e.target.value)}
                  autoComplete="address-line1"
                  placeholder="Street address"
                  className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                />
                {regErrors.address && <p className="text-xs text-[#DC2626] mt-1">{regErrors.address}</p>}
              </div>

              <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div className="col-span-2">
                  <label htmlFor="reg-suburb" className="block text-xs font-semibold text-[#102A1C] mb-1">
                    Suburb
                  </label>
                  <input
                    id="reg-suburb"
                    type="text"
                    value={regSuburb}
                    onChange={(e) => setRegSuburb(e.target.value)}
                    autoComplete="address-level2"
                    className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {regErrors.suburb && <p className="text-xs text-[#DC2626] mt-1">{regErrors.suburb}</p>}
                </div>
                <div>
                  <label htmlFor="reg-state" className="block text-xs font-semibold text-[#102A1C] mb-1">
                    State
                  </label>
                  <select
                    id="reg-state"
                    value={regState}
                    onChange={(e) => setRegState(e.target.value)}
                    className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B] bg-white"
                  >
                    {AU_STATES.map((st) => (
                      <option key={st} value={st}>{st}</option>
                    ))}
                  </select>
                </div>
                <div>
                  <label htmlFor="reg-postcode" className="block text-xs font-semibold text-[#102A1C] mb-1">
                    Postcode
                  </label>
                  <input
                    id="reg-postcode"
                    type="text"
                    inputMode="numeric"
                    maxLength={4}
                    value={regPostcode}
                    onChange={(e) => setRegPostcode(e.target.value.replace(/\D/g, ''))}
                    autoComplete="postal-code"
                    className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B] tabular-nums"
                  />
                  {regErrors.postcode && <p className="text-xs text-[#DC2626] mt-1">{regErrors.postcode}</p>}
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label
                    htmlFor="reg-password"
                    className="block text-xs font-semibold text-[#102A1C] mb-1"
                  >
                    Password
                  </label>
                  <input
                    id="reg-password"
                    type="password"
                    value={regPassword}
                    onChange={(e) => {
                      setRegPassword(e.target.value);
                      if (regErrors.password)
                        setRegErrors({ ...regErrors, password: '' });
                    }}
                    placeholder="10+ characters, letters and numbers"
                    className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {regErrors.password && (
                    <p className="text-xs text-[#DC2626] mt-1">
                      {regErrors.password}
                    </p>
                  )}
                </div>

                <div>
                  <label
                    htmlFor="reg-confirm"
                    className="block text-xs font-semibold text-[#102A1C] mb-1"
                  >
                    Confirm Password
                  </label>
                  <input
                    id="reg-confirm"
                    type="password"
                    value={regConfirm}
                    onChange={(e) => {
                      setRegConfirm(e.target.value);
                      if (regErrors.confirmPassword)
                        setRegErrors({ ...regErrors, confirmPassword: '' });
                    }}
                    placeholder="Re-enter password"
                    className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {regErrors.confirmPassword && (
                    <p className="text-xs text-[#DC2626] mt-1">
                      {regErrors.confirmPassword}
                    </p>
                  )}
                </div>
              </div>

              {shop?.referrals && <ReferralField value={regReferral} onChange={setRegReferral} error={regErrors.referral} />}
              <NewsCheckbox checked={regNews} onChange={setRegNews} />

              {regErrors.form && <p className="text-xs text-[#DC2626]">{regErrors.form}</p>}

              <button
                type="submit"
                disabled={busy}
                className="w-full py-3.5 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/25 transition-colors min-h-[48px] disabled:opacity-60"
              >
                {busy ? 'Sending…' : 'Apply for a trade account'}
              </button>
              <p className="text-center text-xs text-[#73847A]">
                We check every application. You can sign in once it’s approved.
              </p>
            </form>
          )}

          {authMode === 'register' && registeredMessage && (
            <div className="space-y-4 text-center">
              <CheckCircle2 className="w-10 h-10 text-[#3D7B1B] mx-auto" aria-hidden="true" />
              <h2 className="font-display text-xl font-bold text-[#102A1C]">Application received</h2>
              <p className="text-sm text-[#4F6356]">{registeredMessage}</p>
              <button
                type="button"
                onClick={() => {
                  setRegisteredMessage('');
                  setAuthMode('login');
                }}
                className="px-6 py-2.5 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-sm font-semibold hover:bg-[#DCEBC7]"
              >
                Back to sign in
              </button>
            </div>
          )}

          {authMode === 'forgot' && (
            <div className="space-y-5">
              <button
                type="button"
                onClick={() => setAuthMode('login')}
                className="inline-flex items-center gap-1.5 text-xs font-semibold text-[#3D7B1B] hover:underline"
              >
                <ArrowLeft className="w-4 h-4" aria-hidden="true" />
                <span>Back to Sign In</span>
              </button>

              <div>
                <h2 className="font-display text-xl font-bold text-[#102A1C]">
                  Forgot Password
                </h2>
                <p className="text-xs text-[#73847A] mt-1">
                  Enter your partner account email to receive a password reset
                  link.
                </p>
              </div>

              {forgotSent ? (
                <div className="p-5 rounded-2xl bg-[#EAF3DD] space-y-3">
                  <div className="flex items-center gap-2 text-[#0B3E1D] font-semibold text-sm">
                    <CheckCircle2 className="w-5 h-5 text-[#3D7B1B]" aria-hidden="true" />
                    <span>Reset Link Sent</span>
                  </div>
                  <p className="text-xs text-[#395746]">
                    If <strong>{forgotEmail}</strong> belongs to an approved
                    trade account, we’ve emailed a link to reset the password.
                    It works for 60 minutes; check your spam folder too.
                  </p>
                  <button
                    type="button"
                    onClick={() => setAuthMode('login')}
                    className="px-5 py-2.5 rounded-full bg-[#3D7B1B] text-white text-xs font-semibold"
                  >
                    Return to Sign In
                  </button>
                </div>
              ) : (
                <form onSubmit={handleForgotSubmit} className="space-y-4">
                  <div>
                    <label
                      htmlFor="forgot-email"
                      className="block text-xs font-semibold text-[#102A1C] mb-1.5"
                    >
                      Registered Email
                    </label>
                    <input
                      id="forgot-email"
                      type="email"
                      value={forgotEmail}
                      onChange={(e) => {
                        setForgotEmail(e.target.value);
                        if (forgotError) setForgotError('');
                      }}
                      placeholder="name@yourstore.com.au"
                      className="w-full px-4 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B] min-h-[44px]"
                    />
                    {forgotError && (
                      <p className="text-xs text-[#DC2626] mt-1">
                        {forgotError}
                      </p>
                    )}
                  </div>

                  <button
                    type="submit"
                    disabled={busy}
                    className="w-full py-3.5 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/25 transition-colors min-h-[48px] disabled:opacity-60"
                  >
                    {busy ? 'Sending…' : 'Send Recovery Link'}
                  </button>
                </form>
              )}
            </div>
          )}

          {authMode === 'reset' && (
            <div className="space-y-5">
              <div>
                <h2 className="font-display text-xl font-bold text-[#102A1C]">Choose a new password</h2>
                <p className="text-xs text-[#73847A] mt-1">For {resetLink?.email}</p>
              </div>
              {resetDone ? (
                <div className="p-5 rounded-2xl bg-[#EAF3DD] space-y-3">
                  <div className="flex items-center gap-2 text-[#0B3E1D] font-semibold text-sm">
                    <CheckCircle2 className="w-5 h-5 text-[#3D7B1B]" aria-hidden="true" />
                    <span>Password changed</span>
                  </div>
                  <button
                    type="button"
                    onClick={() => {
                      setResetDone(false);
                      setAuthMode('login');
                      setLoginEmail(resetLink?.email ?? '');
                      onResetDone();
                    }}
                    className="text-xs font-semibold text-[#3D7B1B] hover:underline"
                  >
                    Sign in now
                  </button>
                </div>
              ) : (
                <form onSubmit={handleResetSubmit} className="space-y-4" noValidate>
                  <div>
                    <label htmlFor="reset-password" className="block text-xs font-semibold text-[#102A1C] mb-1">New password</label>
                    <input id="reset-password" type="password" autoComplete="new-password" value={resetPassword} onChange={(e) => setResetPassword(e.target.value)} placeholder="10+ characters, letters and numbers" className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]" />
                    {resetErrors.password && <p className="text-xs text-[#DC2626] mt-1">{resetErrors.password}</p>}
                  </div>
                  <div>
                    <label htmlFor="reset-confirm" className="block text-xs font-semibold text-[#102A1C] mb-1">Confirm new password</label>
                    <input id="reset-confirm" type="password" autoComplete="new-password" value={resetConfirm} onChange={(e) => setResetConfirm(e.target.value)} className="w-full px-3.5 py-2.5 text-sm rounded-2xl border border-[#E2DFD7] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]" />
                  </div>
                  {(resetErrors.email || resetErrors.token || resetErrors.form) && (
                    <p className="text-xs text-[#DC2626]">{resetErrors.email || resetErrors.token || resetErrors.form}</p>
                  )}
                  <button type="submit" disabled={busy} className="w-full py-3.5 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/25 transition-colors min-h-[48px] disabled:opacity-60">
                    {busy ? 'Saving…' : 'Save new password'}
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      onResetDone();
                      setAuthMode('forgot');
                    }}
                    className="w-full text-xs font-semibold text-[#3D7B1B] hover:underline"
                  >
                    Ask for a new link
                  </button>
                </form>
              )}
            </div>
          )}
          </div>
        </div>
      </div>
    </div>
  );
};
