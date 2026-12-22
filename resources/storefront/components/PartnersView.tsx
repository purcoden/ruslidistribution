import React, { useMemo, useState } from 'react';
import { ArrowLeft, Plus, Search, Store, X } from 'lucide-react';
import { CustomerTier, PartnerStore } from '../types/distributor';
import {
  formatCurrency,
  getTierLabel,
  validatePartnerForm,
} from '../utils/wholesale';

export interface NewPartnerInput {
  name: string;
  ownerName: string;
  phone: string;
  address: string;
  suburb: string;
  state: string;
  postcode: string;
  tier: CustomerTier;
  creditLimit: number | null;
}

const AU_STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

interface PartnersViewProps {
  partners: PartnerStore[];
  canAdd: boolean;
  onAddPartner: (partner: NewPartnerInput) => Promise<void>;
  onStartPosForPartner: (partnerId: string) => void;
  onBackHome: () => void;
}

export const PartnersView: React.FC<PartnersViewProps> = ({
  partners,
  canAdd,
  onAddPartner,
  onStartPosForPartner,
  onBackHome,
}) => {
  const [searchQuery, setSearchQuery] = useState('');
  const [tierFilter, setTierFilter] = useState<'all' | CustomerTier>('all');
  const [isAddOpen, setIsAddOpen] = useState(false);

  const [name, setName] = useState('');
  const [ownerName, setOwnerName] = useState('');
  const [phone, setPhone] = useState('');
  const [city, setCity] = useState('');
  const [address, setAddress] = useState('');
  const [tier, setTier] = useState<CustomerTier>('retail');
  const [creditLimit, setCreditLimit] = useState('');
  const [stateCode, setStateCode] = useState('NSW');
  const [postcode, setPostcode] = useState('');
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const filteredPartners = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return partners.filter((p) => {
      const tierOk = tierFilter === 'all' || p.tier === tierFilter;
      const qOk =
        !q ||
        p.name.toLowerCase().includes(q) ||
        p.city.toLowerCase().includes(q) ||
        p.ownerName.toLowerCase().includes(q);
      return tierOk && qOk;
    });
  }, [partners, searchQuery, tierFilter]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (saving) return;
    const numericLimit = parseFloat(creditLimit.replace(/[^\d.]/g, '') || '0');
    const validation = validatePartnerForm({
      name,
      ownerName,
      phone,
      city,
      address,
      tier,
      creditLimit: Number.isNaN(numericLimit) ? -1 : numericLimit,
    });

    if (!/^\d{4}$/.test(postcode.trim())) validation.postcode = 'Postcode has 4 digits.';
    if (Object.keys(validation).length > 0) {
      setErrors(validation);
      return;
    }

    setSaving(true);
    try {
      await onAddPartner({
        name: name.trim(),
        ownerName: ownerName.trim(),
        phone: phone.trim(),
        address: address.trim(),
        suburb: city.trim(),
        state: stateCode,
        postcode: postcode.trim(),
        tier,
        creditLimit: creditLimit.trim() ? numericLimit : null,
      });
      setName('');
      setOwnerName('');
      setPhone('');
      setCity('');
      setAddress('');
      setPostcode('');
      setTier('retail');
      setCreditLimit('');
      setErrors({});
      setIsAddOpen(false);
    } catch (error) {
      const apiErrors = (error as { errors?: Record<string, string> }).errors ?? {};
      setErrors(Object.keys(apiErrors).length ? { ...apiErrors, city: apiErrors.suburb ?? '' } : { form: (error as Error).message });
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="max-w-[1380px] mx-auto px-4 sm:px-6 pt-4 md:py-8 pb-24 md:pb-12 space-y-6">
      {/* Mobile Header (< + Centered Title + +) */}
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
          Partner Stores
        </h1>
        <button
          type="button"
          onClick={() => setIsAddOpen(true)}
          hidden={!canAdd}
          aria-label="Add partner store"
          className="w-10 h-10 rounded-full bg-[#3D7B1B] text-white shadow-sm shadow-[#3D7B1B]/20 inline-flex items-center justify-center"
        >
          <Plus className="w-4 h-4" aria-hidden="true" />
        </button>
      </div>

      <div className="hidden md:flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="font-display text-2xl sm:text-3xl font-bold text-[#102A1C]">
            Partner Stores & Wholesalers
          </h1>
          <p className="text-sm text-[#73847A] mt-1">
            Manage corner stores, independent grocers, and bulk agents with
            14-day account limits.
          </p>
        </div>

        <button
          type="button"
          onClick={() => setIsAddOpen(true)}
          hidden={!canAdd}
          className="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] shadow-sm shadow-[#3D7B1B]/20 transition-colors min-h-[44px] self-start sm:self-auto"
        >
          <Plus className="w-4 h-4" aria-hidden="true" />
          <span>Add Partner Store</span>
        </button>
      </div>

      {/* Filters */}
      <div className="flex flex-col md:flex-row gap-3 items-stretch md:items-center justify-between">
        <div className="inline-flex p-1 bg-[#EDEAE0] rounded-xl self-start overflow-x-auto max-w-full">
          {[
            { id: 'all', label: 'All Partners' },
            { id: 'grosir', label: 'Bulk Wholesaler' },
            { id: 'agen', label: 'Agent' },
            { id: 'retail', label: 'Retail Store' },
          ].map((tab) => (
            <button
              key={tab.id}
              type="button"
              onClick={() => setTierFilter(tab.id as 'all' | CustomerTier)}
              className={`px-3 py-1.5 text-xs font-semibold rounded-lg whitespace-nowrap ${
                tierFilter === tab.id
                  ? 'bg-white text-[#0B3E1D] shadow-2xs'
                  : 'text-[#5D7064]'
              }`}
            >
              {tab.label}
            </button>
          ))}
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
            placeholder="Search store, owner, suburb..."
            aria-label="Search partner stores"
            className="w-full pl-9 pr-3 py-2 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
          />
        </div>
      </div>

      {/* Partner Grid */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-5">
        {filteredPartners.map((partner) => (
          <article
            key={partner.id}
            className="bg-white rounded-[20px] p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] flex flex-col justify-between gap-4"
          >
            <div className="space-y-3">
              <div className="flex items-start justify-between gap-3">
                <div className="flex items-start gap-3">
                  <div className="w-10 h-10 rounded-xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center shrink-0">
                    <Store className="w-5 h-5" aria-hidden="true" />
                  </div>
                  <div>
                    <h2 className="font-display text-lg font-bold text-[#102A1C]">
                      {partner.name}
                    </h2>
                    <p className="text-xs text-[#73847A]">
                      {partner.code ? `${partner.code} · ` : ''}{getTierLabel(partner.tier)}
                      {partner.ownerName ? ` · ${partner.ownerName}` : ''}
                      {partner.status === 'hold' ? ' · On hold' : ''}
                    </p>
                  </div>
                </div>
                <span className="text-xs font-semibold text-[#73847A] tabular-nums">
                  {partner.totalOrders} orders
                </span>
              </div>

              <div className="text-xs text-[#73847A] space-y-1">
                <p>{[partner.address, partner.city].filter(Boolean).join(', ') || 'No address on file'}</p>
                <p className="tabular-nums">Phone: {partner.phone}</p>
              </div>
            </div>

            <div className="pt-3 border-t border-[#EFECE4] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div className="text-xs space-y-0.5 tabular-nums">
                <p className="text-[#73847A]">
                  Credit Limit:{' '}
                  <span className="font-semibold text-[#102A1C]">
                    {partner.creditLimit > 0 ? formatCurrency(partner.creditLimit) : 'Not set'}
                  </span>
                </p>
                <p className="text-[#73847A]">
                  Outstanding:{' '}
                  <span
                    className={`font-semibold ${
                      partner.outstandingCredit > 0
                        ? 'text-[#D97706]'
                        : 'text-[#3D7B1B]'
                    }`}
                  >
                    {formatCurrency(partner.outstandingCredit)}
                  </span>
                </p>
              </div>

              <div className="flex items-center gap-2 shrink-0">
                <button
                  type="button"
                  onClick={() => onStartPosForPartner(partner.id)}
                  className="px-3.5 py-2 rounded-xl bg-[#3D7B1B] text-white text-xs font-semibold hover:bg-[#2E6113] min-h-[40px]"
                >
                  Open POS
                </button>
              </div>
            </div>
          </article>
        ))}
      </div>

      {/* Add Partner Modal */}
      {isAddOpen && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#102A1C]/50 backdrop-blur-[2px]"
          role="dialog"
          aria-modal="true"
          aria-labelledby="add-partner-title"
        >
          <div className="bg-white border border-[#EAE6DC] rounded-3xl w-full max-w-lg max-h-[90vh] overflow-y-auto shadow-xl">
            <div className="px-6 py-4 border-b border-[#EAE6DC] flex items-center justify-between">
              <h2
                id="add-partner-title"
                className="font-display text-lg font-bold text-[#102A1C]"
              >
                Register New Partner Store
              </h2>
              <button
                type="button"
                onClick={() => setIsAddOpen(false)}
                aria-label="Close partner form"
                className="w-10 h-10 inline-flex items-center justify-center rounded-xl text-[#5D7064] hover:bg-[#FAF8F3]"
              >
                <X className="w-5 h-5" aria-hidden="true" />
              </button>
            </div>

            <form onSubmit={handleSubmit} className="p-6 space-y-4" noValidate>
              {errors.form && <p className="text-xs font-semibold text-[#DC2626]">{errors.form}</p>}
              <div>
                <label
                  htmlFor="partner-name"
                  className="block text-xs font-semibold text-[#102A1C] mb-1"
                >
                  Store / Wholesaler Name
                </label>
                <input
                  id="partner-name"
                  type="text"
                  value={name}
                  onChange={(e) => {
                    setName(e.target.value);
                    if (errors.name) setErrors({ ...errors, name: '' });
                  }}
                  placeholder="e.g. Bayside Bulk Grocers"
                  className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                />
                {errors.name && (
                  <p className="text-xs text-[#DC2626] mt-1">{errors.name}</p>
                )}
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label
                    htmlFor="partner-owner"
                    className="block text-xs font-semibold text-[#102A1C] mb-1"
                  >
                    Owner / Contact Name
                  </label>
                  <input
                    id="partner-owner"
                    type="text"
                    value={ownerName}
                    onChange={(e) => {
                      setOwnerName(e.target.value);
                      if (errors.ownerName)
                        setErrors({ ...errors, ownerName: '' });
                    }}
                    placeholder="e.g. Sam Mitchell"
                    className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {errors.ownerName && (
                    <p className="text-xs text-[#DC2626] mt-1">
                      {errors.ownerName}
                    </p>
                  )}
                </div>

                <div>
                  <label
                    htmlFor="partner-phone"
                    className="block text-xs font-semibold text-[#102A1C] mb-1"
                  >
                    Mobile / WhatsApp
                  </label>
                  <input
                    id="partner-phone"
                    type="tel"
                    value={phone}
                    onChange={(e) => {
                      setPhone(e.target.value);
                      if (errors.phone) setErrors({ ...errors, phone: '' });
                    }}
                    placeholder="0412 345 678"
                    className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {errors.phone && (
                    <p className="text-xs text-[#DC2626] mt-1">{errors.phone}</p>
                  )}
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label
                    htmlFor="partner-city"
                    className="block text-xs font-semibold text-[#102A1C] mb-1"
                  >
                    Suburb
                  </label>
                  <input
                    id="partner-city"
                    type="text"
                    value={city}
                    onChange={(e) => {
                      setCity(e.target.value);
                      if (errors.city) setErrors({ ...errors, city: '' });
                    }}
                    placeholder="e.g. Parramatta"
                    className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {errors.city && (
                    <p className="text-xs text-[#DC2626] mt-1">{errors.city}</p>
                  )}
                </div>

                <div>
                  <label
                    htmlFor="partner-tier"
                    className="block text-xs font-semibold text-[#102A1C] mb-1"
                  >
                    Pricing Tier
                  </label>
                  <select
                    id="partner-tier"
                    value={tier}
                    onChange={(e) => setTier(e.target.value as CustomerTier)}
                    className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  >
                    <option value="retail">Price level 1 (standard)</option>
                    <option value="agen">Price level 2</option>
                    <option value="grosir">Price level 3</option>
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label htmlFor="partner-state" className="block text-xs font-semibold text-[#102A1C] mb-1">
                    State
                  </label>
                  <select
                    id="partner-state"
                    value={stateCode}
                    onChange={(e) => setStateCode(e.target.value)}
                    className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] bg-white focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  >
                    {AU_STATES.map((st) => (
                      <option key={st} value={st}>{st}</option>
                    ))}
                  </select>
                </div>
                <div>
                  <label htmlFor="partner-postcode" className="block text-xs font-semibold text-[#102A1C] mb-1">
                    Postcode
                  </label>
                  <input
                    id="partner-postcode"
                    type="text"
                    inputMode="numeric"
                    maxLength={4}
                    value={postcode}
                    onChange={(e) => setPostcode(e.target.value.replace(/\D/g, ''))}
                    className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B] tabular-nums"
                  />
                  {errors.postcode && <p className="text-xs text-[#DC2626] mt-1">{errors.postcode}</p>}
                </div>
              </div>
              <p className="text-[11px] text-[#73847A]">
                Price level and credit limit are saved only if you may set prices; otherwise set them in the admin panel.
              </p>

              <div>
                <label
                  htmlFor="partner-address"
                  className="block text-xs font-semibold text-[#102A1C] mb-1"
                >
                  Street address
                </label>
                <textarea
                  id="partner-address"
                  rows={2}
                  value={address}
                  onChange={(e) => {
                    setAddress(e.target.value);
                    if (errors.address) setErrors({ ...errors, address: '' });
                  }}
                  placeholder="Shop 4, 128 High Street..."
                  className="w-full px-3.5 py-2 text-sm rounded-xl border border-[#D8E0D6] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                />
                {errors.address && (
                  <p className="text-xs text-[#DC2626] mt-1">
                    {errors.address}
                  </p>
                )}
              </div>

              <div>
                <label
                  htmlFor="partner-credit"
                  className="block text-xs font-semibold text-[#102A1C] mb-1"
                >
                  Account credit limit (AUD, optional)
                </label>
                <input
                  id="partner-credit"
                  type="number"
                  min={0}
                  step="0.01"
                  value={creditLimit}
                  onChange={(e) => {
                    setCreditLimit(e.target.value);
                    if (errors.creditLimit)
                      setErrors({ ...errors, creditLimit: '' });
                  }}
                  className="w-full px-3.5 py-2.5 text-sm rounded-xl border border-[#D8E0D6] focus:outline-none focus:ring-2 focus:ring-[#3D7B1B] tabular-nums"
                />
                {errors.creditLimit && (
                  <p className="text-xs text-[#DC2626] mt-1">
                    {errors.creditLimit}
                  </p>
                )}
              </div>

              <div className="pt-2 flex justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setIsAddOpen(false)}
                  className="px-4 py-2.5 rounded-xl border border-[#D8E0D6] text-sm font-semibold text-[#5D7064] hover:bg-[#FAF8F3]"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={saving}
                  className="px-5 py-2.5 rounded-xl bg-[#3D7B1B] text-white text-sm font-semibold hover:bg-[#2E6113] disabled:opacity-60"
                >
                  {saving ? 'Saving…' : 'Save Partner Store'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
