import { ShopLogo } from '../../shared/ShopLogo';
import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  ArrowLeft,
  CheckCircle2,
  Lock,
  LogOut,
  Minus,
  PauseCircle,
  Play,
  Plus,
  Receipt,
  Search,
  ShoppingBag,
  Trash2,
  UserCheck,
  X,
} from 'lucide-react';
import {
  AuthUser,
  CartItem,
  HeldOrder,
  PartnerStore,
  PosTender,
  Product,
  ProductCategory,
  WholesaleUnit,
} from '../types/distributor';
import {
  calculateChange,
  filterPosProducts,
  formatCurrency,
  getTierLabel,
  getUnitPrice,
  stockFor,
  unitLabel,
} from '../utils/wholesale';
import { api, urls } from '../lib/api';
import { EMPTY_TOTALS, quotedLine, useQuote, dealHint, dealNames } from '../lib/useQuote';
import { LineDeal } from '../../shared/Deals';
import { SnackArtwork } from './SnackArtwork';

interface PosViewProps {
  products: Product[];
  partners: PartnerStore[];
  posItems: CartItem[];
  posPartnerId: string;
  heldOrders: HeldOrder[];
  isHeldModalOpen: boolean;
  currentUser: AuthUser | null;
  onOpenHeldOrders: () => void;
  onCloseHeldModal: () => void;
  onBackHome: () => void;
  onSelectPartner: (partnerId: string) => void;
  onAddPosItem: (productId: string, unit: WholesaleUnit, qty?: number) => void;
  onUpdatePosQty: (
    productId: string,
    unit: WholesaleUnit,
    delta: number
  ) => void;
  onSetPosUnit: (
    productId: string,
    fromUnit: WholesaleUnit,
    toUnit: WholesaleUnit
  ) => void;
  onRemovePosItem: (productId: string, unit: WholesaleUnit) => void;
  onClearPosCart: () => void;
  onHoldOrder: (discountPercent: number) => void;
  onRecallHeldOrder: (heldId: string) => { discountPercent: number } | null;
  onDeleteHeldOrder: (heldId: string) => void;
  onCompletePosOrder: (payload: {
    partnerId: string;
    tender: PosTender;
    amount: number;
    /** The Square payment that covers it. */
    cardToken?: string;
    discountPercent: number;
    notes?: string;
  }) => Promise<void>;
}

/** A Square payment the customer is making at the counter. */
interface CardPayment {
  token: string;
  kind: 'scan' | 'terminal';
  status: 'pending' | 'paid' | 'cancelled';
  amount: number;
  detail: string | null;
  test: boolean;
  qr: string | null;
}

const POS_PAYMENTS: { id: PosTender; label: string }[] = [
  { id: 'scan', label: 'Scan to pay (card)' },
  { id: 'terminal', label: 'Square Terminal' },
  { id: 'cash', label: 'Cash' },
  { id: 'card', label: 'Card / EFTPOS' },
  { id: 'payid', label: 'PayID / QR' },
  { id: 'bank_transfer', label: 'Bank transfer' },
  { id: 'account', label: 'On account' },
];

const CASH_PRESETS = [20, 50, 100, 200, 500];

export const PosView: React.FC<PosViewProps> = ({
  products,
  partners,
  posItems,
  posPartnerId,
  heldOrders,
  isHeldModalOpen,
  currentUser,
  onOpenHeldOrders,
  onCloseHeldModal,
  onBackHome,
  onSelectPartner,
  onAddPosItem,
  onUpdatePosQty,
  onSetPosUnit,
  onRemovePosItem,
  onClearPosCart,
  onHoldOrder,
  onRecallHeldOrder,
  onDeleteHeldOrder,
  onCompletePosOrder,
}) => {
  // POS Register State
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedCategory, setSelectedCategory] = useState<
    'All' | ProductCategory
  >('All');
  const [discountPercent, setDiscountPercent] = useState<number>(0);
  const [mobileBillOpen, setMobileBillOpen] = useState<boolean>(false);
  const [isPaymentModalOpen, setIsPaymentModalOpen] = useState<boolean>(false);
  const [paymentMethod, setPaymentMethod] = useState<PosTender>('cash');
  const [cashInput, setCashInput] = useState<string>('');
  const [posNotes, setPosNotes] = useState<string>('');
  const [scanFeedback, setScanFeedback] = useState<string | null>(null);
  const [paying, setPaying] = useState(false);
  const [payError, setPayError] = useState<string | null>(null);
  const [card, setCard] = useState<CardPayment | null>(null);
  const searchInputRef = useRef<HTMLInputElement>(null);

  const activePartner = partners.find((p) => p.id === posPartnerId);
  const customerTier = activePartner?.tier ?? 'retail';
  const canSell = Boolean(currentUser?.canSell);

  const categories = useMemo(
    () => ['All', ...Array.from(new Set(products.map((p) => p.category)))] as ('All' | ProductCategory)[],
    [products]
  );
  const discountOptions = [0, 2, 5, 10, 15].filter(
    (pct) => pct <= (currentUser?.maxDiscount ?? 0) || currentUser?.canOverrideDiscount
  );

  const filteredProducts = useMemo(
    () => filterPosProducts(products, selectedCategory, searchQuery),
    [products, selectedCategory, searchQuery]
  );

  const { quote, error: quoteError, loading: quoting } = useQuote(
    '/staff/quote',
    posItems,
    { partnerId: activePartner ? Number(activePartner.id) : null, discountPercent },
    canSell
  );
  const totals = quote?.totals ?? EMPTY_TOTALS;
  const itemCount = posItems.reduce((sum, i) => sum + i.quantity, 0);

  const cashNumber = parseFloat(cashInput.replace(/[^\d.]/g, '') || '0') || 0;
  const cashStatus = calculateChange(totals.grandTotal, cashNumber);

  useEffect(() => {
    if (paymentMethod === 'account' && !activePartner) setPaymentMethod('cash');
  }, [activePartner, paymentMethod]);

  // Staff sign in through the admin panel; the shop picks up that session.
  if (!currentUser || !canSell) {
    return (
      <div className="min-h-screen bg-[#F5F4EF] flex flex-col items-center justify-center p-4 sm:p-6">
        <div className="w-full max-w-md bg-white border border-[#E6E2D6] rounded-[24px] shadow-[0_20px_50px_-20px_rgba(24,33,28,0.14)] overflow-hidden">
          <div className="px-6 pt-7 pb-5 border-b border-[#EFECE4] bg-[#FAF9F5] flex items-center gap-3.5">
            <ShopLogo shop="food" size="h-14" />
            <div className="min-w-0">
              <h1 className="font-display text-lg font-bold text-[#18211C] leading-tight"><span className="sr-only">ANA Food </span>POS System</h1>
              <p className="text-xs text-[#6B746E] mt-0.5">Cashier &amp; warehouse counter</p>
            </div>
          </div>

          <div className="p-6 space-y-4">
            <div className="flex items-start gap-2.5 p-3 rounded-xl bg-[#F5F4EF] border border-[#E6E2D6] text-xs text-[#4A554E]">
              <Lock className="w-4 h-4 text-[#18211C] shrink-0 mt-0.5" aria-hidden="true" />
              <p>
                {currentUser
                  ? `${currentUser.name}, your account can’t use the cashier. Ask an administrator for the Cashier role.`
                  : 'Sign in with your staff account. You’ll come straight back to the register.'}
              </p>
            </div>

            {!currentUser && (
              <a
                href={urls.staffLogin}
                className="w-full inline-flex items-center justify-center py-3 rounded-xl bg-[#18211C] text-white text-sm font-semibold hover:bg-[#2A332D] min-h-[48px]"
              >
                Sign in to POS System
              </a>
            )}

            <button
              type="button"
              onClick={onBackHome}
              className="w-full inline-flex items-center justify-center gap-1.5 text-xs font-semibold text-[#5D6660] hover:text-[#18211C]"
            >
              <ArrowLeft className="w-3.5 h-3.5" aria-hidden="true" />
              <span>Back to Storefront</span>
            </button>
          </div>
        </div>
      </div>
    );
  }

  const handleSearchSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const q = searchQuery.trim().toLowerCase();
    if (!q) return;

    const exact = products.find(
      (p) => p.barcode.toLowerCase() === q || p.sku.toLowerCase() === q
    );
    const target = exact ?? (filteredProducts.length === 1 ? filteredProducts[0] : null);

    if (target && target.stockPacks > 0) {
      // A barcode on a single pack adds a pack; otherwise a carton when there is one in stock.
      const unit: WholesaleUnit = target.barcode.toLowerCase() === q || target.stockCartons <= 0 ? 'pack' : 'carton';
      onAddPosItem(target.id, unit, 1);
      setScanFeedback(`Added 1 ${unitLabel(target, unit).toLowerCase()} of ${target.name} to bill.`);
      setSearchQuery('');
      setTimeout(() => setScanFeedback(null), 2200);
    } else if (filteredProducts.length === 0) {
      setScanFeedback(`No products matched "${searchQuery.trim()}".`);
      setTimeout(() => setScanFeedback(null), 2200);
    }
  };

  const square = paymentMethod === 'scan' || paymentMethod === 'terminal';
  const atCounter = currentUser?.cardAtCounter;
  const payments = POS_PAYMENTS.filter((pm) => (pm.id === 'scan' ? atCounter?.scan : pm.id === 'terminal' ? atCounter?.terminal : pm.id !== 'account' || activePartner));

  const openPayment = () => {
    if (posItems.length === 0 || !quote) return;
    setPaymentMethod('cash');
    setCashInput(totals.grandTotal.toFixed(2));
    setPayError(null);
    setIsPaymentModalOpen(true);
  };

  const cardAnswer = (now: CardPayment) => {
    if (now.status === 'paid') {
      setCard(now);
      void completeSale({ tender: now.kind, amount: now.amount, cardToken: now.token });
    } else if (now.status === 'cancelled') {
      setCard(null);
      setPayError('The card payment was cancelled. No money was taken.');
    }
  };
  const onCardAnswer = useRef(cardAnswer);
  onCardAnswer.current = cardAnswer;

  // Ask every few seconds whether the customer has paid.
  const waitingFor = card?.status === 'pending' ? card.token : null;
  useEffect(() => {
    if (!waitingFor) return;
    let stop = false;
    let timer = 0;
    const ask = async () => {
      const now = await api<CardPayment>(`/staff/card/${waitingFor}`).catch(() => null);
      if (stop) return;
      if (now && now.status !== 'pending') onCardAnswer.current(now);
      else timer = window.setTimeout(ask, 2500);
    };
    timer = window.setTimeout(ask, 2500);
    return () => {
      stop = true;
      window.clearTimeout(timer);
    };
  }, [waitingFor]);

  const startCard = async () => {
    setPaying(true);
    setPayError(null);
    try {
      setCard(await api<CardPayment>('/staff/card', { body: { kind: paymentMethod, amount: totals.grandTotal } }));
    } catch (error) {
      setPayError((error as Error).message);
    } finally {
      setPaying(false);
    }
  };

  const cancelCard = async () => {
    if (!card || paying) return;
    setPaying(true);
    try {
      const now = await api<CardPayment>(`/staff/card/${card.token}`, { method: 'DELETE' });
      if (now.status === 'pending') {
        setCard(null);
        setPayError('Make sure the terminal has stopped before you take the money another way.');
      } else cardAnswer(now);
    } catch (error) {
      setPayError((error as Error).message);
    } finally {
      setPaying(false);
    }
  };

  const handleConfirmPayment = async (e: React.FormEvent) => {
    e.preventDefault();
    if (paying) return;
    if (paymentMethod === 'cash' && !cashStatus.isSufficient) return;
    // Card money that is in already only needs the sale saved.
    if (card?.status === 'paid') return completeSale({ tender: card.kind, amount: card.amount, cardToken: card.token });
    if (square) return startCard();
    return completeSale({ tender: paymentMethod, amount: paymentMethod === 'cash' ? cashNumber : totals.grandTotal });
  };

  const completeSale = async (tender: { tender: PosTender; amount: number; cardToken?: string }) => {
    setPaying(true);
    setPayError(null);
    try {
      await onCompletePosOrder({
        partnerId: activePartner?.id ?? 'walk-in',
        ...tender,
        discountPercent,
        notes: posNotes.trim() || undefined,
      });
      setCard(null);
      setIsPaymentModalOpen(false);
      setMobileBillOpen(false);
      setDiscountPercent(0);
      setPosNotes('');
      setCashInput('');
    } catch (error) {
      setPayError((error as Error).message);
    } finally {
      setPaying(false);
    }
  };

  const handleRecall = (heldId: string) => {
    const restored = onRecallHeldOrder(heldId);
    if (restored) setDiscountPercent(restored.discountPercent);
    onCloseHeldModal();
  };

  const renderBillPanel = () => (
    <div className="bg-white border border-[#E6E2D6] rounded-[20px] flex flex-col overflow-hidden shadow-[0_10px_30px_-14px_rgba(24,33,28,0.12)]">
      {/* Header & Customer Selection */}
      <div className="px-4 py-3.5 border-b border-[#EFECE4] space-y-2.5 bg-[#FAF9F5]">
        <div className="flex items-center justify-between gap-2">
          <div className="flex items-center gap-2.5 min-w-0">
            <div className="w-8 h-8 rounded-lg bg-[#EFECE3] text-[#18211C] flex items-center justify-center shrink-0">
              <ShoppingBag className="w-4 h-4" aria-hidden="true" />
            </div>
            <div className="min-w-0">
              <h2 className="font-display text-sm font-bold text-[#18211C] truncate">
                Current Order
              </h2>
              <p className="text-[11px] text-[#6B746E] tabular-nums">
                {itemCount} {itemCount === 1 ? 'item' : 'items'}
              </p>
            </div>
          </div>

          {posItems.length > 0 && (
            <button
              type="button"
              onClick={onClearPosCart}
              className="text-xs font-semibold text-[#DC2626] hover:underline shrink-0"
            >
              Clear All
            </button>
          )}
        </div>

        <div className="space-y-1">
          <div className="flex items-center justify-between gap-2">
            <label
              htmlFor="pos-partner-select"
              className="text-[11px] font-semibold text-[#18211C] flex items-center gap-1"
            >
              <UserCheck className="w-3.5 h-3.5 text-[#6B746E]" aria-hidden="true" />
              <span>Customer</span>
            </label>
            <span className="text-[11px] text-[#6B746E] font-medium truncate">
              {activePartner ? getTierLabel(customerTier) : 'Standard prices'}
            </span>
          </div>

          <select
            id="pos-partner-select"
            value={posPartnerId}
            onChange={(e) => onSelectPartner(e.target.value)}
            className="w-full px-2.5 py-2 text-xs rounded-lg border border-[#DFDCD2] bg-white text-[#18211C] focus:outline-none focus:ring-2 focus:ring-[#18211C]"
          >
            <option value="walk-in">Walk-in Customer (Standard Pricing)</option>
            {partners.map((partner) => (
              <option key={partner.id} value={partner.id}>
                {partner.name}{partner.city ? ` — ${partner.city}` : ''}
              </option>
            ))}
          </select>

          {activePartner && (
            <p className="text-[11px] text-[#6B746E] tabular-nums">
              Credit: {activePartner.creditLimit > 0 ? formatCurrency(activePartner.creditLimit) : 'not set'} · Owing:{' '}
              {formatCurrency(activePartner.outstandingCredit)}
              {activePartner.status === 'hold' ? ' · On hold' : ''}
            </p>
          )}
        </div>
      </div>

      {/* Line Items List (Clean hairline dividers, no nested boxes) */}
      <div className="flex-1 overflow-y-auto divide-y divide-[#EFECE4] min-h-[210px] max-h-[380px]">
        {posItems.length === 0 ? (
          <div className="h-full min-h-[200px] flex flex-col items-center justify-center text-center px-5">
            <Receipt className="w-7 h-7 text-[#A3ABA5] mb-2" aria-hidden="true" />
            <p className="text-xs font-semibold text-[#18211C]">
              No Items in Bill
            </p>
            <p className="text-[11px] text-[#6B746E] mt-1 leading-relaxed">
              Tap + Carton or + Pack on any product card to add it to this bill.
            </p>
          </div>
        ) : (
          posItems.map((item) => {
            const product = products.find((p) => p.id === item.productId);
            if (!product) return null;
            const line = quotedLine(quote, item);
            const unitPrice = line?.unitPrice ?? getUnitPrice(product, item.unit, item.quantity);
            const short = line?.available != null && line.available < item.quantity;

            return (
              <div
                key={`${item.productId}-${item.unit}`}
                className="px-4 py-3 space-y-2 hover:bg-[#FAF9F5]/60 transition-colors"
              >
                <div className="flex items-start justify-between gap-2">
                  <div className="min-w-0">
                    <p className="text-xs font-semibold text-[#18211C] leading-snug line-clamp-2">
                      {product.name}
                    </p>
                    <p className="text-[11px] text-[#6B746E] tabular-nums mt-0.5">
                      <span className="font-mono text-[10px]">{product.sku}</span>{' '}
                      · {formatCurrency(unitPrice)}/{unitLabel(product, item.unit).toLowerCase()}
                    </p>
                    <LineDeal deal={line?.deal} amount={line?.dealAmount} hint={dealHint(quote, item)} money={formatCurrency} />
                    {short && (
                      <p className="text-[11px] font-semibold text-[#DC2626]">Only {line?.available} in stock</p>
                    )}
                  </div>
                  <button
                    type="button"
                    onClick={() => onRemovePosItem(item.productId, item.unit)}
                    aria-label={`Remove ${product.name} from bill`}
                    className="p-1 rounded-md text-[#858E88] hover:text-[#DC2626] hover:bg-[#FEF2F2] shrink-0"
                  >
                    <Trash2 className="w-3.5 h-3.5" aria-hidden="true" />
                  </button>
                </div>

                <div className="flex items-center justify-between gap-1.5">
                  <div className="inline-flex p-0.5 bg-[#F5F4EF] border border-[#E6E2D6] rounded-lg shrink-0">
                    <button
                      type="button"
                      onClick={() =>
                        onSetPosUnit(item.productId, item.unit, 'carton')
                      }
                      className={`px-2 py-1 text-[11px] font-semibold rounded-md whitespace-nowrap transition-colors ${
                        item.unit === 'carton'
                          ? 'bg-[#18211C] text-white'
                          : 'text-[#6B746E] hover:text-[#18211C]'
                      }`}
                    >
                      Carton
                    </button>
                    <button
                      type="button"
                      onClick={() =>
                        onSetPosUnit(item.productId, item.unit, 'pack')
                      }
                      className={`px-2 py-1 text-[11px] font-semibold rounded-md whitespace-nowrap transition-colors ${
                        item.unit === 'pack'
                          ? 'bg-[#18211C] text-white'
                          : 'text-[#6B746E] hover:text-[#18211C]'
                      }`}
                    >
                      Pack
                    </button>
                  </div>

                  <div className="flex items-center gap-1.5">
                    <div className="inline-flex items-center border border-[#E2DFD6] rounded-lg bg-white">
                      <button
                        type="button"
                        onClick={() =>
                          onUpdatePosQty(item.productId, item.unit, -1)
                        }
                        aria-label={`Decrease ${product.name}`}
                        className="w-7 h-7 inline-flex items-center justify-center text-[#18211C] hover:bg-[#F5F4EF]"
                      >
                        <Minus className="w-3 h-3" aria-hidden="true" />
                      </button>
                      <span className="w-6 text-center text-xs font-bold tabular-nums">
                        {item.quantity}
                      </span>
                      <button
                        type="button"
                        onClick={() =>
                          onUpdatePosQty(item.productId, item.unit, 1)
                        }
                        aria-label={`Increase ${product.name}`}
                        className="w-7 h-7 inline-flex items-center justify-center text-[#18211C] hover:bg-[#F5F4EF]"
                      >
                        <Plus className="w-3 h-3" aria-hidden="true" />
                      </button>
                    </div>

                    <span className="text-xs font-bold text-[#18211C] tabular-nums min-w-[66px] text-right">
                      {formatCurrency(line?.lineTotal ?? unitPrice * item.quantity)}
                    </span>
                  </div>
                </div>
              </div>
            );
          })
        )}
      </div>

      {/* Totals & Register Action Footer */}
      <div className="px-4 py-3.5 border-t border-[#E6E2D6] bg-[#FAF9F5] space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
          <div className="flex items-center gap-1">
            <span className="text-[#6B746E] font-medium mr-0.5">Disc:</span>
            {discountOptions.map((pct) => (
              <button
                key={pct}
                type="button"
                onClick={() => setDiscountPercent(pct)}
                className={`px-2 py-1 rounded-md text-[11px] font-semibold tabular-nums transition-colors ${
                  discountPercent === pct
                    ? 'bg-[#18211C] text-white'
                    : 'bg-white border border-[#E2DFD6] text-[#6B746E] hover:text-[#18211C]'
                }`}
              >
                {pct}%
              </button>
            ))}
          </div>

          {quoting && <span className="text-[11px] text-[#6B746E]">Pricing…</span>}
        </div>

        <div className="space-y-1.5 text-xs pt-1 border-t border-[#EFECE4]">
          {(quoteError || (quote?.belowCost?.length ?? 0) > 0) && (
            <p className="text-[11px] font-semibold text-[#DC2626]">
              {quoteError ?? `Below cost: ${quote?.belowCost?.join(', ')}`}
            </p>
          )}
          <div className="flex justify-between text-[#6B746E]">
            <span>Subtotal</span>
            <span className="font-semibold text-[#18211C] tabular-nums">
              {formatCurrency(totals.subtotal)}
            </span>
          </div>

          {totals.tierSavings > 0 && (
            <div className="flex justify-between text-[#3D7B1B]">
              <span>Customer price savings</span>
              <span className="font-semibold tabular-nums">
                -{formatCurrency(totals.tierSavings)}
              </span>
            </div>
          )}

          {totals.dealsAmount > 0 && (
            <div className="flex justify-between gap-4 text-[#3D7B1B]">
              <span>Promotions<span className="block text-xs">{dealNames(quote)}</span></span>
              <span className="font-semibold tabular-nums shrink-0">-{formatCurrency(totals.dealsAmount)}</span>
            </div>
          )}
          {totals.promoDiscountAmount > 0 && (
            <div className="flex justify-between text-[#3D7B1B]">
              <span>Discount ({discountPercent}%)</span>
              <span className="font-semibold tabular-nums">
                -{formatCurrency(totals.promoDiscountAmount)}
              </span>
            </div>
          )}

          {totals.ppnAmount > 0 && (
            <div className="flex justify-between text-[#6B746E]">
              <span>GST</span>
              <span className="font-semibold text-[#18211C] tabular-nums">
                {formatCurrency(totals.ppnAmount)}
              </span>
            </div>
          )}

          <div className="flex justify-between items-baseline pt-2 border-t border-[#E6E2D6]">
            <span className="text-sm font-bold text-[#18211C]">Total</span>
            <span className="text-xl font-bold text-[#18211C] tabular-nums">
              {formatCurrency(totals.grandTotal)}
            </span>
          </div>
        </div>

        <div className="grid grid-cols-3 gap-2">
          <button
            type="button"
            disabled={posItems.length === 0}
            title="Hold: temporarily park this bill so you can serve the next customer"
            onClick={() => {
              onHoldOrder(discountPercent);
              setDiscountPercent(0);
            }}
            className="inline-flex items-center justify-center gap-1 px-2.5 py-2.5 rounded-xl border border-[#DFDCD2] bg-white text-xs font-semibold text-[#18211C] hover:bg-[#F0EFE9] disabled:opacity-40 min-h-[42px] whitespace-nowrap"
          >
            <PauseCircle className="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
            <span>Hold</span>
          </button>

          <button
            type="button"
            disabled={posItems.length === 0}
            onClick={onClearPosCart}
            className="inline-flex items-center justify-center gap-1 px-2.5 py-2.5 rounded-xl border border-[#DFDCD2] bg-white text-xs font-semibold text-[#DC2626] hover:bg-[#FEF2F2] disabled:opacity-40 min-h-[42px] whitespace-nowrap"
          >
            <Trash2 className="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
            <span>Clear</span>
          </button>

          <button
            type="button"
            disabled={posItems.length === 0 || !quote}
            onClick={openPayment}
            className="inline-flex items-center justify-center gap-1 px-3 py-2.5 rounded-xl bg-[#3D7B1B] text-white text-xs sm:text-sm font-semibold hover:bg-[#2E6113] disabled:opacity-40 min-h-[42px] whitespace-nowrap"
          >
            <span>Pay</span>
          </button>
        </div>
      </div>
    </div>
  );

  return (
    <div className="min-h-screen bg-[#F5F4EF] flex flex-col">
      {/* Dedicated POS Top Workspace Bar (No Storefront Header) */}
      <header className="sticky top-0 z-30 bg-white border-b border-[#E6E2D6]">
        <div className="max-w-[1440px] mx-auto px-3 sm:px-6 h-14 sm:h-16 flex items-center justify-between gap-2 sm:gap-3">
          <div className="flex items-center gap-2 sm:gap-3 min-w-0">
            <ShopLogo shop="food" size="h-10 sm:h-12" />
            <div className="min-w-0">
              <h1 className="font-display text-[12.5px] sm:text-lg font-bold tracking-tight text-[#18211C] whitespace-nowrap">
                <span className="sr-only">ANA Food </span>POS System
              </h1>
              <p className="hidden sm:block text-[11px] text-[#6B746E] truncate">
                Cashier: {currentUser.name}
              </p>
            </div>
          </div>

          <div className="flex items-center gap-1.5 sm:gap-2 shrink-0">
            <button
              type="button"
              onClick={onOpenHeldOrders}
              title="View or resume held bills parked temporarily"
              className="inline-flex items-center gap-1 px-2 sm:px-3 h-8 sm:h-9 rounded-lg sm:rounded-xl border border-[#E2DFD6] bg-[#FAF9F5] hover:bg-[#EFECE3] text-[11px] sm:text-xs font-semibold text-[#18211C] tabular-nums whitespace-nowrap"
            >
              <PauseCircle className="w-3.5 h-3.5 text-[#5D6660] shrink-0" aria-hidden="true" />
              <span>Held ({heldOrders.length})</span>
            </button>

            <button
              type="button"
              onClick={onBackHome}
              className="hidden sm:inline-flex items-center gap-1.5 px-3 h-9 rounded-xl border border-[#E2DFD6] bg-white hover:bg-[#FAF9F5] text-xs font-semibold text-[#4A554E] hover:text-[#18211C] whitespace-nowrap"
            >
              <ArrowLeft className="w-3.5 h-3.5" aria-hidden="true" />
              <span>Storefront</span>
            </button>

            <a
              href={currentUser.panelUrl ?? urls.panel}
              aria-label="Open the admin panel"
              className="inline-flex items-center gap-1 px-2 sm:px-3 h-8 sm:h-9 rounded-lg sm:rounded-xl border border-[#F3D2D2] bg-white hover:bg-[#FEF2F2] text-[11px] sm:text-xs font-semibold text-[#B91C1C] whitespace-nowrap"
            >
              <LogOut className="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
              <span>Panel</span>
            </a>
          </div>
        </div>
      </header>

      {/* Main POS Counter Workspace */}
      <div className="max-w-[1440px] w-full mx-auto px-4 sm:px-6 py-4 sm:py-5 space-y-4 flex-1">
        {/* Search & Mobile Storefront Return */}
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <form
            onSubmit={handleSearchSubmit}
            className="relative flex-1 max-w-2xl"
          >
            <Search
              className="w-4 h-4 text-[#6B746E] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
              aria-hidden="true"
            />
            <input
              ref={searchInputRef}
              type="search"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder="Search by keyword, product name, SKU, or scan barcode..."
              aria-label="Search POS products by keyword, SKU, or barcode"
              className="w-full pl-10 pr-10 py-2.5 text-sm rounded-xl bg-white border border-[#DFDCD2] text-[#18211C] placeholder:text-[#88918B] focus:outline-none focus:ring-2 focus:ring-[#18211C] min-h-[44px]"
            />
            {searchQuery && (
              <button
                type="button"
                onClick={() => setSearchQuery('')}
                aria-label="Clear search keyword"
                className="absolute right-2 top-1/2 -translate-y-1/2 w-8 h-8 rounded-lg inline-flex items-center justify-center text-[#6B746E] hover:text-[#18211C] hover:bg-[#F5F4EF]"
              >
                <X className="w-4 h-4" aria-hidden="true" />
              </button>
            )}
          </form>

          <div className="flex items-center justify-between sm:justify-end gap-3">
            <span className="text-xs text-[#6B746E] tabular-nums">
              {filteredProducts.length} of {products.length} products
            </span>
            <button
              type="button"
              onClick={onBackHome}
              className="sm:hidden inline-flex items-center gap-1 text-xs font-semibold text-[#18211C] hover:underline"
            >
              <ArrowLeft className="w-3.5 h-3.5" aria-hidden="true" />
              <span>Storefront</span>
            </button>
          </div>
        </div>

        {scanFeedback && (
          <div
            role="status"
            className="px-4 py-2.5 rounded-xl bg-white border border-[#E2DFD6] text-xs font-semibold text-[#18211C]"
          >
            {scanFeedback}
          </div>
        )}

        {/* Mobile Order Summary Bar (No Mobile Bottom Tab Bar on POS) */}
        <div className="md:hidden bg-white border border-[#E6E2D6] rounded-2xl p-3.5 flex items-center justify-between gap-3">
          <div className="min-w-0">
            <p className="text-xs font-semibold text-[#18211C] tabular-nums">
              Current Order ({itemCount} {itemCount === 1 ? 'item' : 'items'})
            </p>
            <p className="text-base font-bold text-[#18211C] tabular-nums">
              {formatCurrency(totals.grandTotal)}
            </p>
          </div>

          <button
            type="button"
            onClick={() => setMobileBillOpen(true)}
            className="px-4 py-2.5 rounded-xl bg-[#3D7B1B] text-white text-xs font-semibold hover:bg-[#2E6113] min-h-[42px] whitespace-nowrap"
          >
            Open Bill &amp; Pay
          </button>
        </div>

        {/* Split-Pane POS Workspace: Left Catalogue, Compact Right Order Sidebar */}
        <div className="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_320px] lg:grid-cols-[minmax(0,1fr)_344px] gap-5 items-start">
          {/* Left: Category Bar + Clean Product Cards */}
          <div className="min-w-0 space-y-4">
            <div
              className="flex items-center gap-1.5 overflow-x-auto pb-1"
              role="tablist"
              aria-label="POS Categories"
            >
              {categories.map((cat) => (
                <button
                  key={cat}
                  type="button"
                  role="tab"
                  aria-selected={selectedCategory === cat}
                  onClick={() => setSelectedCategory(cat)}
                  className={`px-3.5 py-2 text-xs font-semibold rounded-xl whitespace-nowrap shrink-0 min-h-[38px] transition-colors ${
                    selectedCategory === cat
                      ? 'bg-[#18211C] text-white'
                      : 'bg-white border border-[#E6E2D6] text-[#5D6660] hover:text-[#18211C]'
                  }`}
                >
                  {cat}
                </button>
              ))}
            </div>

            {filteredProducts.length === 0 ? (
              <div className="bg-white border border-[#E6E2D6] rounded-2xl p-10 text-center space-y-3">
                <p className="text-sm font-semibold text-[#18211C]">
                  No products found for &ldquo;{searchQuery.trim()}&rdquo;
                </p>
                <p className="text-xs text-[#6B746E]">
                  Try another product name, category, or SKU
                  or reset the category filter.
                </p>
                <button
                  type="button"
                  onClick={() => {
                    setSearchQuery('');
                    setSelectedCategory('All');
                  }}
                  className="px-4 py-2 rounded-xl bg-[#18211C] text-white text-xs font-semibold hover:bg-[#2A352E]"
                >
                  Reset Filters
                </button>
              </div>
            ) : (
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">
                {filteredProducts.map((product) => {
                  const cartonQtyInBill =
                    posItems.find(
                      (i) => i.productId === product.id && i.unit === 'carton'
                    )?.quantity ?? 0;
                  const packQtyInBill =
                    posItems.find(
                      (i) => i.productId === product.id && i.unit === 'pack'
                    )?.quantity ?? 0;
                  const totalInBill = cartonQtyInBill + packQtyInBill;
                  const activeCartonPrice = getUnitPrice(product, 'carton', Math.max(1, cartonQtyInBill));

                  return (
                    <article
                      key={product.id}
                      className={`rounded-2xl p-3 flex flex-col justify-between bg-white border transition-colors ${
                        totalInBill > 0
                          ? 'border-[#18211C] shadow-[0_6px_18px_-8px_rgba(24,33,28,0.16)]'
                          : 'border-[#E6E2D6] hover:border-[#C7C2B4]'
                      }`}
                    >
                      <div className="space-y-2.5">
                        <div className="relative rounded-xl bg-[#F7F6F1] aspect-[16/10] overflow-hidden flex items-center justify-center">
                          <SnackArtwork
                            style={product.packagingStyle}
                            accentColor={product.accentColor}
                            secondaryColor={product.secondaryColor}
                            brand={product.brand}
                            weightLabel={product.netWeight}
                            imageSrc={product.image}
                            altText={product.name}
                            className="w-full h-full"
                          />
                          {totalInBill > 0 && (
                            <span className="absolute top-2 right-2 px-2 py-0.5 rounded-md bg-[#18211C] text-white text-[11px] font-semibold tabular-nums">
                              {cartonQtyInBill > 0 ? `${cartonQtyInBill} ctn` : ''}
                              {cartonQtyInBill > 0 && packQtyInBill > 0 ? ' · ' : ''}
                              {packQtyInBill > 0 ? `${packQtyInBill} pck` : ''}
                            </span>
                          )}
                        </div>

                        <div>
                          <div className="flex items-center justify-between gap-2 text-[11px] text-[#6B746E] tabular-nums">
                            <span className="font-mono">{product.sku}</span>
                            <span>
                              {product.packsPerCarton > 1 ? `${product.stockCartons} ctns · ` : ''}
                              {product.stockPacks} {product.packUnitName.toLowerCase()} stock
                            </span>
                          </div>
                          <h2 className="text-[13.5px] font-semibold text-[#18211C] leading-snug line-clamp-2 mt-1">
                            {product.name}
                          </h2>
                        </div>
                      </div>

                      <div className="pt-2.5 mt-3 border-t border-[#EFECE4] space-y-2">
                        <div className="flex items-baseline justify-between gap-1">
                          <span className="text-sm font-bold text-[#18211C] tabular-nums">
                            {formatCurrency(activeCartonPrice)}
                          </span>
                          <span className="text-[11px] text-[#6B746E]">
                            / {product.cartonUnitName.toLowerCase()}
                            {product.packsPerCarton > 1 ? ` (${product.packsPerCarton} pcs)` : ''}
                          </span>
                        </div>

                        <div className="grid grid-cols-2 gap-1.5">
                          <button
                            type="button"
                            disabled={stockFor(product, 'carton') <= 0 || product.packsPerCarton <= 1}
                            onClick={() => onAddPosItem(product.id, 'carton', 1)}
                            className="px-2.5 py-2 rounded-xl bg-[#18211C] text-white text-xs font-semibold hover:bg-[#2C3A32] disabled:opacity-40 min-h-[38px]"
                          >
                            + Carton
                          </button>
                          <button
                            type="button"
                            disabled={stockFor(product, 'pack') <= 0}
                            onClick={() => onAddPosItem(product.id, 'pack', 1)}
                            className="px-2.5 py-2 rounded-xl border border-[#DFDCD2] bg-[#FAF9F5] text-[#18211C] text-xs font-semibold hover:bg-[#EFECE3] disabled:opacity-40 min-h-[38px]"
                          >
                            + Pack
                          </button>
                        </div>
                      </div>
                    </article>
                  );
                })}
              </div>
            )}
          </div>

          {/* Right: Compact Order Sidebar */}
          <aside
            aria-label="POS added items and bill totals"
            className="hidden md:block w-full md:sticky md:top-20"
          >
            {renderBillPanel()}
          </aside>
        </div>
      </div>

      {/* Mobile Slide-Up Bill Sheet */}
      {mobileBillOpen && (
        <div
          className="md:hidden fixed inset-0 z-50 bg-[#18211C]/50 flex items-end"
          role="dialog"
          aria-modal="true"
          aria-label="POS Added Items"
        >
          <div className="w-full max-h-[90vh] bg-[#F5F4EF] rounded-t-3xl flex flex-col overflow-hidden">
            <div className="px-4 py-3 border-b border-[#E6E2D6] bg-white flex items-center justify-between">
              <span className="font-display font-bold text-base text-[#18211C]">
                POS Transaction Bill
              </span>
              <button
                type="button"
                onClick={() => setMobileBillOpen(false)}
                aria-label="Close POS bill"
                className="w-10 h-10 inline-flex items-center justify-center rounded-xl text-[#6B746E]"
              >
                <X className="w-5 h-5" aria-hidden="true" />
              </button>
            </div>
            <div className="flex-1 overflow-y-auto p-3">{renderBillPanel()}</div>
          </div>
        </div>
      )}

      {/* POS Payment Modal */}
      {isPaymentModalOpen && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#18211C]/55 backdrop-blur-[2px]"
          role="dialog"
          aria-modal="true"
          aria-labelledby="pos-payment-title"
        >
          <div className="bg-white border border-[#E6E2D6] rounded-3xl w-full max-w-md overflow-hidden shadow-xl">
            <div className="px-6 py-4 border-b border-[#EFECE4] flex items-center justify-between">
              <div>
                <h2
                  id="pos-payment-title"
                  className="font-display text-lg font-bold text-[#18211C]"
                >
                  Complete POS Payment
                </h2>
                <p className="text-xs text-[#6B746E]">
                  {activePartner?.name ?? 'Walk-in Customer'}
                </p>
              </div>
              <button
                type="button"
                onClick={() => setIsPaymentModalOpen(false)}
                hidden={card?.status === 'pending'}
                aria-label="Cancel payment"
                className="w-10 h-10 inline-flex items-center justify-center rounded-xl text-[#6B746E] hover:bg-[#FAF9F5]"
              >
                <X className="w-5 h-5" aria-hidden="true" />
              </button>
            </div>

            <form onSubmit={handleConfirmPayment} className="p-6 space-y-5">
              <div className="p-4 rounded-2xl bg-[#FAF9F5] border border-[#E6E2D6] text-center space-y-1">
                <p className="text-xs text-[#6B746E] tabular-nums">
                  Subtotal {formatCurrency(totals.taxableBase)}
                  {totals.ppnAmount > 0 ? ` · GST ${formatCurrency(totals.ppnAmount)}` : ''}
                </p>
                <p className="text-2xl font-bold text-[#18211C] tabular-nums">
                  {formatCurrency(totals.grandTotal)}
                </p>
              </div>

              {card && (
                <div className="text-center" role="status">
                  {card.qr && card.status === 'pending' && <img src={card.qr} alt="QR code to pay by card" className="mx-auto size-60 max-w-full rounded-2xl border border-[#E6E2D6]" />}
                  <p className="mt-3 text-sm font-semibold text-[#18211C]">
                    {card.status === 'paid' ? `Paid${card.detail ? ` with ${card.detail}` : ''}` : card.kind === 'scan' ? 'Ask the customer to scan with their phone camera' : 'Ask the customer to tap or insert their card'}
                  </p>
                  {card.status === 'pending' && <p className="mt-1 text-xs text-[#6B746E]">Waiting for the payment…</p>}
                  {card.test && <p className="mt-1 text-xs text-amber-800">Test mode: no real money is moved.</p>}
                  {card.status === 'pending' && (
                    <button type="button" onClick={cancelCard} disabled={paying} className="mt-4 min-h-[44px] w-full rounded-xl border border-[#DFDCD2] text-sm font-semibold text-[#18211C] hover:bg-[#FAF9F5] disabled:opacity-40">
                      Cancel card payment
                    </button>
                  )}
                  {card.status === 'paid' && payError && !paying && (
                    <button type="button" onClick={() => { setCard(null); setPayError('The card payment is kept under Sales → Payments, where it can be sent back.'); }} className="mt-3 min-h-[44px] text-sm font-semibold text-[#18211C] underline">
                      Can’t finish this sale? Refund it later
                    </button>
                  )}
                </div>
              )}

              <div hidden={card !== null}>
                <span className="block text-xs font-semibold text-[#18211C] mb-2">
                  Payment Method
                </span>
                <div className="grid grid-cols-2 gap-2">
                  {payments.map((pm) => (
                    <button
                      key={pm.id}
                      type="button"
                      onClick={() => setPaymentMethod(pm.id)}
                      className={`px-3 py-2.5 text-xs font-semibold rounded-xl border min-h-[42px] transition-colors ${
                        paymentMethod === pm.id
                          ? 'bg-[#18211C] text-white border-[#18211C]'
                          : 'bg-white text-[#18211C] border-[#DFDCD2] hover:bg-[#FAF9F5]'
                      }`}
                    >
                      {pm.label}
                    </button>
                  ))}
                </div>
              </div>

              {paymentMethod === 'account' && (
                <p className="text-xs text-[#4A554E] bg-[#F5F4EF] border border-[#E6E2D6] rounded-xl p-3">
                  Charged to {activePartner?.name}’s account on their payment terms. We check the credit limit when you confirm.
                </p>
              )}

              {paymentMethod === 'cash' && (
                <div className="space-y-3">
                  <div>
                    <label
                      htmlFor="pos-cash-input"
                      className="block text-xs font-semibold text-[#18211C] mb-1"
                    >
                      Cash Tendered (A$)
                    </label>
                    <input
                      id="pos-cash-input"
                      type="number"
                      min={0}
                      step="0.01"
                      value={cashInput}
                      onChange={(e) => setCashInput(e.target.value)}
                      className="w-full px-3.5 py-2.5 text-base font-bold rounded-xl border border-[#DFDCD2] bg-white focus:outline-none focus:ring-2 focus:ring-[#18211C] tabular-nums"
                    />
                  </div>

                  <div className="flex flex-wrap gap-1.5">
                    <button
                      type="button"
                      onClick={() => setCashInput(totals.grandTotal.toFixed(2))}
                      className="px-2.5 py-1.5 text-xs font-semibold rounded-lg bg-[#F1EFE8] border border-[#E2DFD6] text-[#18211C] hover:bg-[#E6E2D6]"
                    >
                      Exact Cash
                    </button>
                    {CASH_PRESETS.map((preset) => (
                      <button
                        key={preset}
                        type="button"
                        onClick={() => setCashInput(String(preset))}
                        className="px-2.5 py-1.5 text-xs font-semibold rounded-lg border border-[#DFDCD2] bg-white text-[#18211C] hover:bg-[#FAF9F5] tabular-nums"
                      >
                        {formatCurrency(preset)}
                      </button>
                    ))}
                  </div>

                  <div
                    className={`p-3 rounded-xl text-sm flex items-center justify-between font-semibold border ${
                      cashStatus.isSufficient
                        ? 'bg-[#FAF9F5] border-[#E6E2D6] text-[#18211C]'
                        : 'bg-[#FEF2F2] border-[#FECACA] text-[#DC2626]'
                    }`}
                  >
                    <span>
                      {cashStatus.isSufficient ? 'Change Due' : 'Shortfall'}
                    </span>
                    <span className="tabular-nums">
                      {formatCurrency(
                        cashStatus.isSufficient
                          ? cashStatus.change
                          : cashStatus.shortfall
                      )}
                    </span>
                  </div>
                </div>
              )}

              <div>
                <label
                  htmlFor="pos-notes"
                  className="block text-xs font-semibold text-[#18211C] mb-1"
                >
                  Cashier Notes (Optional)
                </label>
                <input
                  id="pos-notes"
                  type="text"
                  value={posNotes}
                  onChange={(e) => setPosNotes(e.target.value)}
                  placeholder="e.g. Collected by store driver"
                  className="w-full px-3.5 py-2 text-sm rounded-xl border border-[#DFDCD2] bg-white focus:outline-none focus:ring-2 focus:ring-[#18211C]"
                />
              </div>

              {payError && (
                <p className="text-xs font-semibold text-[#DC2626] bg-[#FEF2F2] border border-[#FECACA] rounded-xl p-3" role="alert">
                  {payError}
                </p>
              )}

              <button
                type="submit"
                hidden={card?.status === 'pending'}
                disabled={(paymentMethod === 'cash' && !cashStatus.isSufficient) || paying}
                className="w-full inline-flex items-center justify-center gap-2 py-3 px-5 rounded-xl bg-[#3D7B1B] text-white font-semibold text-sm hover:bg-[#2E6113] disabled:opacity-40 min-h-[44px]"
              >
                <CheckCircle2 className="w-4 h-4" aria-hidden="true" />
                <span>{square && !card ? (paying ? 'Starting…' : paymentMethod === 'scan' ? 'Show QR code' : 'Send to terminal') : paying ? 'Recording sale…' : 'Complete Sale'}</span>
              </button>
            </form>
          </div>
        </div>
      )}

      {/* Held Orders Modal */}
      {isHeldModalOpen && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#18211C]/50 backdrop-blur-[2px]"
          role="dialog"
          aria-modal="true"
          aria-labelledby="held-orders-title"
        >
          <div className="bg-white border border-[#E6E2D6] rounded-3xl w-full max-w-lg max-h-[85vh] flex flex-col overflow-hidden shadow-xl">
            <div className="px-6 py-4 border-b border-[#EFECE4] flex items-center justify-between">
              <div>
                <h2
                  id="held-orders-title"
                  className="font-display text-lg font-bold text-[#18211C]"
                >
                  Held Orders ({heldOrders.length})
                </h2>
                <p className="text-xs text-[#6B746E]">
                  Temporarily parked bills saved while serving other customers.
                </p>
              </div>
              <button
                type="button"
                onClick={onCloseHeldModal}
                aria-label="Close held orders"
                className="w-10 h-10 inline-flex items-center justify-center rounded-xl text-[#6B746E] hover:bg-[#FAF9F5]"
              >
                <X className="w-5 h-5" aria-hidden="true" />
              </button>
            </div>

            <div className="p-6 overflow-y-auto space-y-3">
              {heldOrders.length === 0 ? (
                <p className="text-sm text-[#6B746E] text-center py-8">
                  No held orders yet. Tap &ldquo;Hold&rdquo; on an active bill
                  to park it temporarily while serving another customer.
                </p>
              ) : (
                heldOrders.map((held) => {
                  const heldCount = held.items.reduce((sum, i) => sum + i.quantity, 0);

                  return (
                    <div
                      key={held.id}
                      className="p-4 rounded-2xl border border-[#E6E2D6] flex items-center justify-between gap-4"
                    >
                      <div>
                        <p className="font-semibold text-sm text-[#18211C]">
                          {held.label}
                        </p>
                        <p className="text-xs text-[#6B746E] tabular-nums mt-0.5">
                          {heldCount} {heldCount === 1 ? 'item' : 'items'}
                          {held.discountPercent > 0 ? ` · ${held.discountPercent}% off` : ''}
                          {' · priced again on resume'}
                        </p>
                      </div>

                      <div className="flex items-center gap-2 shrink-0">
                        <button
                          type="button"
                          onClick={() => handleRecall(held.id)}
                          className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[#18211C] text-white text-xs font-semibold hover:bg-[#2A352E]"
                        >
                          <Play className="w-3.5 h-3.5" aria-hidden="true" />
                          <span>Resume</span>
                        </button>
                        <button
                          type="button"
                          onClick={() => onDeleteHeldOrder(held.id)}
                          aria-label={`Delete ${held.label}`}
                          className="p-2 rounded-xl text-[#6B746E] hover:text-[#DC2626] hover:bg-[#FEF2F2]"
                        >
                          <Trash2 className="w-4 h-4" aria-hidden="true" />
                        </button>
                      </div>
                    </div>
                  );
                })
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
