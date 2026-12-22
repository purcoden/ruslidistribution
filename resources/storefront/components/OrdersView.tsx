import React, { useMemo, useState } from 'react';
import { ArrowLeft, FileText, Lock, Package, Search } from 'lucide-react';
import {
  AuthUser,
  Order,
  OrderSource,
  OrderStatus,
} from '../types/distributor';
import { formatCurrency } from '../utils/wholesale';

interface OrdersViewProps {
  orders: Order[];
  currentUser: AuthUser | null;
  onInspectOrder: (order: Order) => void;
  onBackHome: () => void;
  onGoToAccount: () => void;
}

export const OrdersView: React.FC<OrdersViewProps> = ({
  orders,
  currentUser,
  onInspectOrder,
  onBackHome,
  onGoToAccount,
}) => {
  const [sourceFilter, setSourceFilter] = useState<'all' | OrderSource>('all');
  const [statusFilter, setStatusFilter] = useState<'All' | OrderStatus>('All');
  const [searchQuery, setSearchQuery] = useState('');

  const isStaffCashier = currentUser?.role === 'kasir';

  // The API returns only the orders this person may see.
  const scopedOrders = currentUser ? orders : [];

  const kpis = useMemo(() => {
    const totalRevenue = orders.reduce((sum, o) => sum + o.grandTotal, 0);
    const onlineCount = orders.filter((o) => o.source === 'online').length;
    const posCount = orders.filter((o) => o.source === 'pos').length;
    const tempoTotal = orders
      .flatMap((o) => o.invoices)
      .reduce((sum, i) => sum + Math.max(0, i.balance), 0);
    return { totalRevenue, onlineCount, posCount, tempoTotal };
  }, [orders]);

  const filteredOrders = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return scopedOrders.filter((order) => {
      const srcOk =
        !isStaffCashier ||
        sourceFilter === 'all' ||
        order.source === sourceFilter;
      const stOk = statusFilter === 'All' || order.status === statusFilter;
      const qOk =
        !q ||
        order.invoiceNumber.toLowerCase().includes(q) ||
        order.orderNumber.toLowerCase().includes(q) ||
        order.storeName.toLowerCase().includes(q);
      return srcOk && stOk && qOk;
    });
  }, [scopedOrders, isStaffCashier, sourceFilter, statusFilter, searchQuery]);

  const statusTone = (order: Order) =>
    order.status === 'Completed'
      ? 'text-[#3D7B1B]'
      : order.status === 'Rejected' || order.status === 'Cancelled' || order.paymentStatus === 'overdue'
      ? 'text-[#DC2626]'
      : 'text-[#D97706]';

  const paymentNote = (order: Order) =>
    order.paymentStatus === 'overdue' ? 'Overdue' : order.paymentStatus === 'unpaid' ? 'Unpaid' : order.paymentStatus === 'partial' ? 'Part paid' : order.paymentStatus === 'paid' ? 'Paid' : '';

  if (!currentUser) {
    return (
      <div className="max-w-3xl mx-auto px-4 sm:px-6 pt-4 md:py-10 pb-24 md:pb-12 space-y-6">
        <div className="md:hidden flex items-center justify-between gap-3">
          <button
            type="button"
            onClick={onBackHome}
            aria-label="Back to home"
            className="w-10 h-10 rounded-full bg-white shadow-[0_4px_14px_-4px_rgba(16,42,28,0.1)] inline-flex items-center justify-center text-[#102A1C]"
          >
            <ArrowLeft className="w-4 h-4" aria-hidden="true" />
          </button>
          <h1 className="font-display text-lg font-bold text-[#102A1C]">
            My Orders
          </h1>
          <div className="w-10 h-10" aria-hidden="true" />
        </div>

        <div className="bg-white rounded-[24px] p-8 sm:p-10 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] text-center space-y-4">
          <div className="w-14 h-14 mx-auto rounded-2xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center">
            <Lock className="w-7 h-7" aria-hidden="true" />
          </div>
          <div className="space-y-1">
            <h2 className="font-display text-xl font-bold text-[#0B3E1D]">
              Sign In to View Your Orders
            </h2>
            <p className="text-sm text-[#5D7064] max-w-md mx-auto">
              Track your ANA Foods delivery status, view past purchases, and
              download tax invoices once signed in.
            </p>
          </div>
          <div className="flex flex-wrap items-center justify-center gap-3 pt-1">
            <button
              type="button"
              onClick={onGoToAccount}
              className="px-6 py-3 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-md shadow-[#3D7B1B]/20"
            >
              Sign In / Register
            </button>
            <button
              type="button"
              onClick={onBackHome}
              className="px-6 py-3 rounded-full bg-[#EAF3DD] text-[#0B3E1D] text-sm font-semibold hover:bg-[#DCEBC7]"
            >
              Browse Catalogue
            </button>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="max-w-[1380px] mx-auto px-4 sm:px-6 pt-4 md:py-8 pb-24 md:pb-12 space-y-6">
      {/* Mobile Header (< + Centered Title) */}
      <div className="md:hidden flex items-center justify-between gap-3">
        <button
          type="button"
          onClick={onBackHome}
          aria-label="Back to home"
          className="w-10 h-10 rounded-full bg-white shadow-[0_4px_14px_-4px_rgba(16,42,28,0.1)] inline-flex items-center justify-center text-[#102A1C]"
        >
          <ArrowLeft className="w-4 h-4" aria-hidden="true" />
        </button>
        <h1 className="font-display text-lg font-bold text-[#102A1C]">
          {isStaffCashier ? 'Order & POS Ledger' : 'My Orders'}
        </h1>
        <div className="w-10 h-10" aria-hidden="true" />
      </div>

      <div className="hidden md:block">
        <h1 className="font-display text-2xl sm:text-3xl font-bold text-[#102A1C]">
          {isStaffCashier ? 'Order & POS History' : 'My Orders'}
        </h1>
        <p className="text-sm text-[#73847A] mt-1">
          {isStaffCashier
            ? 'Track all online wholesale orders and POS cashier receipts in one transaction ledger.'
            : `Track ANA Foods orders placed by ${currentUser.storeName} and open your tax invoices.`}
        </p>
      </div>

      {/* Staff-only 4-Column KPI Strip */}
      {isStaffCashier && (
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-3.5 sm:gap-4">
          <div className="bg-white rounded-[20px] p-4 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]">
            <p className="text-xs text-[#73847A]">Total Sales Value</p>
            <p className="text-lg sm:text-xl font-bold text-[#0B3E1D] tabular-nums mt-1">
              {formatCurrency(kpis.totalRevenue)}
            </p>
          </div>
          <div className="bg-white rounded-[20px] p-4 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]">
            <p className="text-xs text-[#73847A]">Online B2B Orders</p>
            <p className="text-lg sm:text-xl font-bold text-[#102A1C] tabular-nums mt-1">
              {kpis.onlineCount} Invoices
            </p>
          </div>
          <div className="bg-white rounded-[20px] p-4 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]">
            <p className="text-xs text-[#73847A]">POS Cashier Receipts</p>
            <p className="text-lg sm:text-xl font-bold text-[#102A1C] tabular-nums mt-1">
              {kpis.posCount} Receipts
            </p>
          </div>
          <div className="bg-white rounded-[20px] p-4 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]">
            <p className="text-xs text-[#73847A]">
              Unpaid on these orders
            </p>
            <p className="text-lg sm:text-xl font-bold text-[#D97706] tabular-nums mt-1">
              {formatCurrency(kpis.tempoTotal)}
            </p>
          </div>
        </div>
      )}

      {/* Filters */}
      <div className="flex flex-col md:flex-row gap-3 items-stretch md:items-center justify-between">
        <div className="flex flex-wrap items-center gap-2">
          {isStaffCashier && (
            <div className="inline-flex p-1 bg-[#EDEAE0] rounded-xl">
              {[
                { id: 'all', label: 'All Channels' },
                { id: 'online', label: 'Online B2B' },
                { id: 'pos', label: 'POS Cashier' },
              ].map((tab) => (
                <button
                  key={tab.id}
                  type="button"
                  onClick={() => setSourceFilter(tab.id as 'all' | OrderSource)}
                  className={`px-3 py-1.5 text-xs font-semibold rounded-lg whitespace-nowrap ${
                    sourceFilter === tab.id
                      ? 'bg-white text-[#0B3E1D] shadow-2xs'
                      : 'text-[#5D7064]'
                  }`}
                >
                  {tab.label}
                </button>
              ))}
            </div>
          )}

          <select
            value={statusFilter}
            onChange={(e) =>
              setStatusFilter(e.target.value as 'All' | OrderStatus)
            }
            aria-label="Filter order status"
            className="px-3 py-2 text-xs font-semibold rounded-xl border border-[#D8E0D6] bg-white text-[#102A1C]"
          >
            <option value="All">All Statuses</option>
            <option value="Awaiting Approval">Awaiting Approval</option>
            <option value="Processing">Processing</option>
            <option value="Dispatched">Dispatched</option>
            <option value="Completed">Completed</option>
            <option value="Cancelled">Cancelled</option>
          </select>
        </div>

        <div className="relative w-full md:w-72">
          <Search
            className="w-4 h-4 text-[#5D7064] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
            aria-hidden="true"
          />
          <input
            type="search"
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            placeholder={
              isStaffCashier
                ? 'Search invoice no. or store name...'
                : 'Search by invoice number...'
            }
            aria-label="Search orders"
            className="w-full pl-9 pr-3 py-2 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
          />
        </div>
      </div>

      {/* Orders List / Table */}
      {filteredOrders.length === 0 ? (
        <div className="bg-white rounded-[20px] p-10 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] text-center space-y-3">
          <div className="w-12 h-12 mx-auto rounded-2xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center">
            <Package className="w-6 h-6" aria-hidden="true" />
          </div>
          <p className="font-display font-bold text-[#0B3E1D]">
            {scopedOrders.length === 0
              ? 'No Orders Placed Yet'
              : 'No orders match your current filter'}
          </p>
          <p className="text-xs text-[#73847A]">
            {scopedOrders.length === 0
              ? 'Browse our catalogue to place your first ANA Foods carton order.'
              : 'Try clearing the status filter or invoice search.'}
          </p>
          {scopedOrders.length === 0 && (
            <button
              type="button"
              onClick={onBackHome}
              className="px-5 py-2.5 rounded-full bg-[#3D7B1B] text-white text-xs font-semibold hover:bg-[#2E6113]"
            >
              Browse Products
            </button>
          )}
        </div>
      ) : (
        <>
          <div className="hidden md:block bg-white rounded-[24px] overflow-hidden shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]">
            <table className="w-full text-left border-collapse">
              <thead>
                <tr className="border-b border-[#EAE6DC] bg-[#FAF8F3] text-xs font-semibold text-[#5D7064]">
                  <th className="py-3 px-4">Order / Invoice No.</th>
                  <th className="py-3 px-4">
                    {isStaffCashier ? 'Store / Customer' : 'Items Ordered'}
                  </th>
                  <th className="py-3 px-4">
                    {isStaffCashier ? 'Channel' : 'Delivery'}
                  </th>
                  <th className="py-3 px-4">Payment</th>
                  <th className="py-3 px-4">Status</th>
                  <th className="py-3 px-4 text-right">Total</th>
                  <th className="py-3 px-4 text-right">Invoice</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#EAE6DC] text-sm">
                {filteredOrders.map((order) => {
                  const firstItemName = order.items[0]?.name ?? 'Snack order';

                  return (
                    <tr
                      key={order.id}
                      className="hover:bg-[#FAF8F3]/80 transition-colors"
                    >
                      <td className="py-3 px-4 font-mono text-xs font-semibold text-[#102A1C] whitespace-nowrap">
                        {order.orderNumber}
                        {order.invoices[0] && (
                          <span className="block font-normal text-[#73847A]">{order.invoices[0].number}</span>
                        )}
                      </td>
                      <td className="py-3 px-4">
                        <p className="font-semibold text-[#102A1C]">
                          {isStaffCashier ? order.storeName : firstItemName}
                        </p>
                        <p className="text-xs text-[#5D7064]">
                          {order.items.length}{' '}
                          {order.items.length === 1 ? 'line' : 'lines'} ·{' '}
                          {new Date(order.createdAt).toLocaleDateString(
                            'en-AU',
                            {
                              day: '2-digit',
                              month: 'short',
                              hour: '2-digit',
                              minute: '2-digit',
                            }
                          )}
                        </p>
                      </td>
                      <td className="py-3 px-4 text-xs text-[#5D7064] whitespace-nowrap">
                        {isStaffCashier
                          ? order.source === 'pos'
                            ? 'POS Cashier'
                            : 'Online B2B'
                          : order.deliveryMethod}
                      </td>
                      <td className="py-3 px-4 text-xs text-[#102A1C] whitespace-nowrap">
                        {order.paymentMethod}
                      </td>
                      <td className="py-3 px-4 text-xs font-semibold whitespace-nowrap">
                        <span className={statusTone(order)}>{order.status}</span>
                        {paymentNote(order) && (
                          <span className="block font-normal text-[#73847A]">{paymentNote(order)}</span>
                        )}
                      </td>
                      <td className="py-3 px-4 text-right font-bold text-[#0B3E1D] tabular-nums whitespace-nowrap">
                        {formatCurrency(order.grandTotal)}
                      </td>
                      <td className="py-3 px-4 text-right whitespace-nowrap">
                        <div className="inline-flex items-center gap-2">
                          {order.adminUrl && (
                            <a
                              href={order.adminUrl}
                              className="px-2.5 py-1.5 rounded-lg bg-[#EAF3DD] text-[#0B3E1D] text-xs font-semibold hover:bg-[#DCEBC7]"
                            >
                              Manage
                            </a>
                          )}
                          <button
                            type="button"
                            onClick={() => onInspectOrder(order)}
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-[#D8E0D6] text-xs font-semibold text-[#102A1C] hover:bg-[#FAF8F3]"
                          >
                            <FileText
                              className="w-3.5 h-3.5"
                              aria-hidden="true"
                            />
                            <span>Receipt</span>
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          <div className="md:hidden space-y-3">
            {filteredOrders.map((order) => {
              return (
                <div
                  key={order.id}
                  className="bg-white rounded-[20px] p-4 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] space-y-3"
                >
                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <p className="text-xs text-[#73847A]">
                        <span className="font-mono">{order.orderNumber}</span>{' '}
                        · {order.items.length}{' '}
                        {order.items.length === 1 ? 'item' : 'items'}
                      </p>
                      <p className="font-semibold text-[#102A1C] mt-0.5">
                        {isStaffCashier
                          ? order.storeName
                          : order.items[0]?.name ?? order.storeName}
                      </p>
                    </div>
                    <span className={`text-xs font-semibold text-right ${statusTone(order)}`}>
                      {order.status}
                      {paymentNote(order) && <span className="block font-normal text-[#73847A]">{paymentNote(order)}</span>}
                    </span>
                  </div>
                  <div className="flex items-center justify-between pt-2 border-t border-[#EFECE4]">
                    <span className="font-bold text-[#0B3E1D] tabular-nums">
                      {formatCurrency(order.grandTotal)}
                    </span>
                    <div className="flex items-center gap-2">
                      {order.adminUrl && (
                        <a
                          href={order.adminUrl}
                          className="px-3 py-1.5 rounded-xl bg-[#EAF3DD] text-[#0B3E1D] text-xs font-semibold min-h-[38px] inline-flex items-center"
                        >
                          Manage
                        </a>
                      )}
                      <button
                        type="button"
                        onClick={() => onInspectOrder(order)}
                        className="px-3 py-1.5 rounded-xl border border-[#D8E0D6] text-xs font-semibold text-[#102A1C] min-h-[38px]"
                      >
                        View Receipt
                      </button>
                    </div>
                  </div>
                </div>
              );
            })}
          </div>
        </>
      )}
    </div>
  );
};
