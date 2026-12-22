import React, { useState } from 'react';
import { api, ApiError } from '../lib/api';
import { deliveryLine, useShop } from '../lib/shop';
import {
  ArrowLeft,
  CheckCircle2,
  Clock,
  Mail,
  MapPin,
  Phone,
  Send,
  Truck,
} from 'lucide-react';
import { AppView } from '../types/distributor';
import {
  validateWholesaleEnquiryForm,
  WholesaleEnquiryInput,
} from '../utils/wholesale';

interface ContactViewProps {
  onNavigate: (view: AppView) => void;
  onBackHome: () => void;
}

export const ContactView: React.FC<ContactViewProps> = ({
  onNavigate,
  onBackHome,
}) => {
  const [formState, setFormState] = useState<WholesaleEnquiryInput>({
    fullName: '',
    businessName: '',
    email: '',
    phone: '',
    notes: '',
  });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [submitted, setSubmitted] = useState<WholesaleEnquiryInput | null>(
    null
  );

  const [sending, setSending] = useState(false);
  const shop = useShop();

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (sending) return;
    const nextErrors = validateWholesaleEnquiryForm(formState);
    if (Object.keys(nextErrors).length > 0) {
      setErrors(nextErrors);
      return;
    }
    setSending(true);
    try {
      await api('/enquiry', { body: formState });
    } catch (error) {
      const apiError = error as ApiError;
      setErrors(Object.keys(apiError.errors ?? {}).length ? apiError.errors : { form: apiError.message });
      return;
    } finally {
      setSending(false);
    }
    setErrors({});
    setSubmitted(formState);
    setFormState({
      fullName: '',
      businessName: '',
      email: '',
      phone: '',
      notes: '',
    });
  };

  return (
    <div className="max-w-5xl mx-auto px-4 sm:px-6 pt-4 pb-24 md:py-8 space-y-6">
      {/* Mobile Header */}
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
          Contact Us
        </h1>
        <div className="w-10 h-10" aria-hidden="true" />
      </div>

      {/* Heading */}
      <div className="space-y-1.5">
        <p className="text-xs font-semibold uppercase tracking-wider text-[#3D7B1B]">
          Customer Care &amp; Account Support
        </p>
        <h1 className="font-display text-2xl sm:text-3xl font-bold text-[#0B3E1D]">
          Contact ANA Foods
        </h1>
        <p className="text-sm text-[#5D7064] max-w-2xl">
          Questions about ANA Foods fish crackers, Bangka white peppercorns,
          reseller pricing, or bulk carton availability? Reach Rusli
          Distributions Pty Ltd directly or send us an enquiry below.
        </p>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {/* Left Contact Cards */}
        <div className="lg:col-span-5 space-y-4">
          <div className="bg-[#0B3E1D] text-white rounded-[24px] p-6 space-y-4 shadow-[0_12px_30px_-10px_rgba(11,62,29,0.3)]">
            <h2 className="font-display text-lg font-bold">
              {shop?.legalName ?? 'Rusli Distributions Pty Ltd'}
            </h2>
            <div className="space-y-3.5 text-sm text-[#DCEAD2]">
              {shop?.address && (
                <p className="flex items-start gap-3">
                  <MapPin className="w-4 h-4 text-[#8DBA18] shrink-0 mt-1" aria-hidden="true" />
                  <span>{shop.address}</span>
                </p>
              )}
              {shop?.phone && (
                <p className="flex items-center gap-3 tabular-nums">
                  <Phone className="w-4 h-4 text-[#8DBA18] shrink-0" aria-hidden="true" />
                  <a href={`tel:${shop.phone.replace(/\s+/g, '')}`} className="hover:text-white">{shop.phone}</a>
                </p>
              )}
              {shop?.email && (
                <p className="flex items-center gap-3">
                  <Mail className="w-4 h-4 text-[#8DBA18] shrink-0" aria-hidden="true" />
                  <a href={`mailto:${shop.email}`} className="hover:text-white break-all">{shop.email}</a>
                </p>
              )}
              <p className="flex items-center gap-3">
                <Clock
                  className="w-4 h-4 text-[#8DBA18] shrink-0"
                  aria-hidden="true"
                />
                <span>Mon–Sat · 08:00 – 17:00 AEST</span>
              </p>
              <p className="flex items-start gap-3">
                <Truck
                  className="w-4 h-4 text-[#8DBA18] shrink-0 mt-1"
                  aria-hidden="true"
                />
                <span>{deliveryLine(shop)}</span>
              </p>
            </div>
          </div>

          <div className="bg-white rounded-[22px] p-5 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] space-y-2.5">
            <h3 className="font-display text-base font-bold text-[#0B3E1D]">
              Ready to View Member Prices?
            </h3>
            <p className="text-xs text-[#5D7064] leading-relaxed">
              Sign in or apply for a trade account to see your reseller or
              wholesale prices.
            </p>
            <button
              type="button"
              onClick={() => onNavigate('account')}
              className="px-4 py-2.5 rounded-full bg-[#EAF3DD] hover:bg-[#DCEBC7] text-[#0B3E1D] text-xs font-semibold transition-colors"
            >
              Sign In / Create Account
            </button>
          </div>
        </div>

        {/* Right Contact Form */}
        <div className="lg:col-span-7 bg-white rounded-[24px] p-6 sm:p-8 shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]">
          {submitted ? (
            <div className="py-6 space-y-4">
              <div className="w-12 h-12 rounded-2xl bg-[#EAF3DD] text-[#3D7B1B] flex items-center justify-center">
                <CheckCircle2 className="w-6 h-6" aria-hidden="true" />
              </div>
              <div className="space-y-1.5">
                <h2 className="font-display text-xl font-bold text-[#0B3E1D]">
                  Message Sent Successfully
                </h2>
                <p className="text-sm text-[#4F6356]">
                  Thank you, {submitted.fullName} ({submitted.businessName}). Our
                  team will reply to{' '}
                  <strong className="text-[#0B3E1D]">{submitted.email}</strong>{' '}
                  or{' '}
                  <strong className="text-[#0B3E1D]">{submitted.phone}</strong>.
                </p>
              </div>
              <button
                type="button"
                onClick={() => setSubmitted(null)}
                className="px-5 py-2.5 rounded-full bg-[#3D7B1B] text-white text-xs font-semibold"
              >
                Send Another Message
              </button>
            </div>
          ) : (
            <form onSubmit={handleSubmit} noValidate className="space-y-4">
              <div className="space-y-1">
                <h2 className="font-display text-lg sm:text-xl font-bold text-[#0B3E1D]">
                  Send a Message
                </h2>
                <p className="text-xs text-[#5D7064]">
                  Ask about product availability, reseller onboarding, or
                  wholesale carton pricing.
                </p>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div className="space-y-1">
                  <label
                    htmlFor="contact-name"
                    className="block text-xs font-semibold text-[#102A1C]"
                  >
                    Full Name
                  </label>
                  <input
                    id="contact-name"
                    type="text"
                    value={formState.fullName}
                    onChange={(e) =>
                      setFormState((p) => ({ ...p, fullName: e.target.value }))
                    }
                    placeholder="e.g. Daniel Hartono"
                    className="w-full px-3.5 py-2.5 rounded-xl bg-[#FAF8F3] border border-[#E2DFD5] text-sm focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {errors.fullName && (
                    <p className="text-[11px] font-medium text-[#DC2626]">
                      {errors.fullName}
                    </p>
                  )}
                </div>

                <div className="space-y-1">
                  <label
                    htmlFor="contact-business"
                    className="block text-xs font-semibold text-[#102A1C]"
                  >
                    Store / Business Name
                  </label>
                  <input
                    id="contact-business"
                    type="text"
                    value={formState.businessName}
                    onChange={(e) =>
                      setFormState((p) => ({
                        ...p,
                        businessName: e.target.value,
                      }))
                    }
                    placeholder="e.g. Berkah Mini Mart"
                    className="w-full px-3.5 py-2.5 rounded-xl bg-[#FAF8F3] border border-[#E2DFD5] text-sm focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {errors.businessName && (
                    <p className="text-[11px] font-medium text-[#DC2626]">
                      {errors.businessName}
                    </p>
                  )}
                </div>

                <div className="space-y-1">
                  <label
                    htmlFor="contact-email"
                    className="block text-xs font-semibold text-[#102A1C]"
                  >
                    Email Address
                  </label>
                  <input
                    id="contact-email"
                    type="email"
                    value={formState.email}
                    onChange={(e) =>
                      setFormState((p) => ({ ...p, email: e.target.value }))
                    }
                    placeholder="orders@yourstore.com.au"
                    className="w-full px-3.5 py-2.5 rounded-xl bg-[#FAF8F3] border border-[#E2DFD5] text-sm focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {errors.email && (
                    <p className="text-[11px] font-medium text-[#DC2626]">
                      {errors.email}
                    </p>
                  )}
                </div>

                <div className="space-y-1">
                  <label
                    htmlFor="contact-phone"
                    className="block text-xs font-semibold text-[#102A1C]"
                  >
                    Mobile / WhatsApp
                  </label>
                  <input
                    id="contact-phone"
                    type="tel"
                    value={formState.phone}
                    onChange={(e) =>
                      setFormState((p) => ({ ...p, phone: e.target.value }))
                    }
                    placeholder="0412 345 678"
                    className="w-full px-3.5 py-2.5 rounded-xl bg-[#FAF8F3] border border-[#E2DFD5] text-sm focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                  />
                  {errors.phone && (
                    <p className="text-[11px] font-medium text-[#DC2626]">
                      {errors.phone}
                    </p>
                  )}
                </div>
              </div>

              <div className="space-y-1">
                <label
                  htmlFor="contact-notes"
                  className="block text-xs font-semibold text-[#102A1C]"
                >
                  Message / Enquiry
                </label>
                <textarea
                  id="contact-notes"
                  rows={4}
                  value={formState.notes}
                  onChange={(e) =>
                    setFormState((p) => ({ ...p, notes: e.target.value }))
                  }
                  placeholder="Tell us how we can help, your snack interests, or your delivery suburb..."
                  className="w-full px-3.5 py-2.5 rounded-xl bg-[#FAF8F3] border border-[#E2DFD5] text-sm focus:outline-none focus:ring-2 focus:ring-[#3D7B1B]"
                />
                {errors.notes && (
                  <p className="text-[11px] font-medium text-[#DC2626]">
                    {errors.notes}
                  </p>
                )}
              </div>

              {errors.form && <p className="text-xs font-semibold text-[#DC2626]">{errors.form}</p>}
              <button
                type="submit"
                disabled={sending}
                className="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-full bg-[#3D7B1B] hover:bg-[#2E6113] text-white text-sm font-semibold shadow-sm shadow-[#3D7B1B]/25 transition-colors min-h-[44px] disabled:opacity-60"
              >
                <Send className="w-4 h-4" aria-hidden="true" />
                <span>{sending ? 'Sending…' : 'Send Message'}</span>
              </button>
            </form>
          )}
        </div>
      </div>
    </div>
  );
};
