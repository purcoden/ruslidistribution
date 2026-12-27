<?php

namespace App\Support\Enums;

enum ActivityEvent: string
{
    case Login = 'auth.login';
    case LoginFailed = 'auth.login_failed';
    case Lockout = 'auth.lockout';
    case Logout = 'auth.logout';
    case TwoFactorFailed = 'auth.two_factor_failed';
    case RecoveryCodeUsed = 'auth.recovery_code_used';
    case SessionExpired = 'auth.session_expired';
    case TwoFactorEnabled = 'account.two_factor_enabled';
    case TwoFactorDisabled = 'account.two_factor_disabled';
    case RecoveryCodesRegenerated = 'account.recovery_codes_regenerated';
    case OtherSessionsSignedOut = 'account.other_sessions_signed_out';
    case PasswordChanged = 'account.password_changed';
    case PasswordResetRequested = 'account.password_reset_requested';
    case PasswordReset = 'account.password_reset';
    case PasswordResetFailed = 'account.password_reset_failed';
    case CompanySwitched = 'company.switched';
    case CompanyUpdated = 'company.updated';
    case TaxCodeCreated = 'tax_code.created';
    case TaxCodeUpdated = 'tax_code.updated';
    case ProductCreated = 'product.created';
    case ProductUpdated = 'product.updated';
    case ProductArchived = 'product.archived';
    case ProductRestored = 'product.restored';
    case CategoryChanged = 'catalog.category_changed';
    case BrandChanged = 'catalog.brand_changed';
    case SupplierCreated = 'supplier.created';
    case SupplierUpdated = 'supplier.updated';
    case CustomerCreated = 'customer.created';
    case CustomerUpdated = 'customer.updated';
    case CustomerAddressChanged = 'customer.address_changed';
    case LocationChanged = 'location.changed';
    case TransferCreated = 'transfer.created';
    case TransferSent = 'transfer.sent';
    case TransferReceived = 'transfer.received';
    case TransferCancelled = 'transfer.cancelled';
    case AdjustmentCreated = 'adjustment.created';
    case AdjustmentApproved = 'adjustment.approved';
    case AdjustmentRejected = 'adjustment.rejected';
    case CountStarted = 'count.started';
    case CountSubmitted = 'count.submitted';
    case CountApproved = 'count.approved';
    case CountCancelled = 'count.cancelled';
    case StockSettingsChanged = 'stock.settings_changed';
    case PurchaseOrderCreated = 'purchase_order.created';
    case PurchaseOrderUpdated = 'purchase_order.updated';
    case PurchaseOrderSubmitted = 'purchase_order.submitted';
    case PurchaseOrderApproved = 'purchase_order.approved';
    case PurchaseOrderRejected = 'purchase_order.rejected';
    case PurchaseOrderSent = 'purchase_order.sent';
    case PurchaseOrderCancelled = 'purchase_order.cancelled';
    case PurchaseOrderClosed = 'purchase_order.closed';
    case GoodsReceived = 'goods_receipt.posted';
    case LandedCostPosted = 'landed_cost.posted';
    case SupplierReturnPosted = 'supplier_return.posted';
    case LabelsPrinted = 'labels.printed';
    case LabelTemplateSaved = 'label_template.saved';
    case LabelTemplateDeleted = 'label_template.deleted';
    case LabelReprintsCleared = 'labels.reprints_cleared';
    case DataImported = 'data.imported';
    case SalesOrderCreated = 'sales_order.created';
    case SalesOrderUpdated = 'sales_order.updated';
    case SalesOrderApproved = 'sales_order.approved';
    case SalesOrderRejected = 'sales_order.rejected';
    case SalesOrderCancelled = 'sales_order.cancelled';
    case DeliveryDispatched = 'delivery.dispatched';
    case DeliveryCompleted = 'delivery.completed';
    case InvoiceIssued = 'invoice.issued';
    case CreditNoteIssued = 'credit_note.issued';
    case RefundRequested = 'refund.requested';
    case RefundDecided = 'refund.decided';
    case RefundPaid = 'refund.paid';
    case PaymentRecorded = 'payment.recorded';
    case OnlinePaymentRefunded = 'online_payment.refunded';
    case PosSale = 'pos.sale';
    case PriceLevelSaved = 'price_level.saved';
    case PaymentTermSaved = 'payment_term.saved';
    case PriceBreaksSaved = 'price_breaks.saved';
    case PromoCodeSaved = 'promo_code.saved';
    case PromotionSaved = 'promotion.saved';
    case InvoiceEmailed = 'invoice.emailed';
    case StoreContentSaved = 'store.content_saved';
    case StoreSettingsSaved = 'store.settings_saved';
    case PointsAdjusted = 'points.adjusted';
    case CreditPolicyChanged = 'credit.policy_changed';
    case CustomerPricingUpdated = 'customer.pricing_updated';
    case UserCreated = 'user.created';
    case UserUpdated = 'user.updated';
    case UserPasswordReset = 'user.password_reset';
    case UserTwoFactorReset = 'user.two_factor_reset';
    case RoleCreated = 'role.created';
    case RoleUpdated = 'role.updated';
    case RoleDeleted = 'role.deleted';
    case AccessDenied = 'access.denied';
    case Rejected = 'request.rejected';
    case Other = 'request.other';

    public function label(): string
    {
        return match ($this) {
            self::Login => 'Signed in',
            self::LoginFailed => 'Failed sign-in',
            self::Lockout => 'Sign-in locked',
            self::Logout => 'Signed out',
            self::TwoFactorFailed => 'Wrong 2FA code',
            self::RecoveryCodeUsed => 'Recovery code used',
            self::SessionExpired => 'Session expired',
            self::TwoFactorEnabled => '2FA turned on',
            self::TwoFactorDisabled => '2FA turned off',
            self::RecoveryCodesRegenerated => 'New recovery codes',
            self::OtherSessionsSignedOut => 'Other devices signed out',
            self::PasswordChanged => 'Password changed',
            self::PasswordResetRequested => 'Reset link requested',
            self::PasswordReset => 'Password reset by email',
            self::PasswordResetFailed => 'Reset link rejected',
            self::CompanySwitched => 'Switched company',
            self::CompanyUpdated => 'Company updated',
            self::TaxCodeCreated => 'Tax code added',
            self::TaxCodeUpdated => 'Tax code updated',
            self::ProductCreated => 'Product added',
            self::ProductUpdated => 'Product updated',
            self::ProductArchived => 'Product archived',
            self::ProductRestored => 'Product restored',
            self::CategoryChanged => 'Category changed',
            self::BrandChanged => 'Brand changed',
            self::SupplierCreated => 'Supplier added',
            self::SupplierUpdated => 'Supplier updated',
            self::CustomerCreated => 'Customer added',
            self::CustomerUpdated => 'Customer updated',
            self::CustomerAddressChanged => 'Customer address changed',
            self::LocationChanged => 'Location changed',
            self::TransferCreated => 'Transfer created',
            self::TransferSent => 'Transfer sent',
            self::TransferReceived => 'Transfer received',
            self::TransferCancelled => 'Transfer cancelled',
            self::AdjustmentCreated => 'Adjustment created',
            self::AdjustmentApproved => 'Adjustment approved',
            self::AdjustmentRejected => 'Adjustment rejected',
            self::CountStarted => 'Stock count started',
            self::CountSubmitted => 'Stock count submitted',
            self::CountApproved => 'Stock count approved',
            self::CountCancelled => 'Stock count cancelled',
            self::StockSettingsChanged => 'Stock settings changed',
            self::PurchaseOrderCreated => 'Purchase order created',
            self::PurchaseOrderUpdated => 'Purchase order changed',
            self::PurchaseOrderSubmitted => 'Purchase order submitted',
            self::PurchaseOrderApproved => 'Purchase order approved',
            self::PurchaseOrderRejected => 'Purchase order rejected',
            self::PurchaseOrderSent => 'Purchase order sent',
            self::PurchaseOrderCancelled => 'Purchase order cancelled',
            self::PurchaseOrderClosed => 'Purchase order closed',
            self::GoodsReceived => 'Goods received',
            self::LandedCostPosted => 'Import costs added',
            self::SupplierReturnPosted => 'Returned to supplier',
            self::LabelsPrinted => 'Labels printed',
            self::LabelTemplateSaved => 'Label template saved',
            self::LabelTemplateDeleted => 'Label template deleted',
            self::LabelReprintsCleared => 'Reprint list cleared',
            self::DataImported => 'Data imported',
            self::SalesOrderCreated => 'Sales order created',
            self::SalesOrderUpdated => 'Sales order updated',
            self::SalesOrderApproved => 'Sales order approved',
            self::SalesOrderRejected => 'Sales order rejected',
            self::SalesOrderCancelled => 'Sales order cancelled',
            self::DeliveryDispatched => 'Delivery dispatched',
            self::DeliveryCompleted => 'Delivery completed',
            self::InvoiceIssued => 'Invoice issued',
            self::CreditNoteIssued => 'Credit note issued',
            self::RefundRequested => 'Refund requested',
            self::RefundDecided => 'Refund decided',
            self::RefundPaid => 'Refund paid',
            self::PaymentRecorded => 'Payment recorded',
            self::OnlinePaymentRefunded => 'Online payment sent back',
            self::PosSale => 'POS sale',
            self::PriceLevelSaved => 'Price level saved',
            self::PaymentTermSaved => 'Payment term saved',
            self::PriceBreaksSaved => 'Quantity prices saved',
            self::PromoCodeSaved => 'Promo code saved',
            self::PromotionSaved => 'Promotion saved',
            self::InvoiceEmailed => 'Invoice emailed',
            self::StoreContentSaved => 'Web content saved',
            self::StoreSettingsSaved => 'Web store settings saved',
            self::PointsAdjusted => 'Points changed',
            self::CreditPolicyChanged => 'Credit policy changed',
            self::CustomerPricingUpdated => 'Customer prices or credit updated',
            self::UserCreated => 'User added',
            self::UserUpdated => 'User updated',
            self::UserPasswordReset => 'Password reset by admin',
            self::UserTwoFactorReset => '2FA reset by admin',
            self::RoleCreated => 'Role created',
            self::RoleUpdated => 'Role updated',
            self::RoleDeleted => 'Role deleted',
            self::AccessDenied => 'Access denied',
            self::Rejected => 'Action rejected',
            self::Other => 'Other action',
        };
    }

    /**
     * Badge colour group: success, danger, warning or neutral.
     */
    public function tone(): string
    {
        return match ($this) {
            self::AdjustmentRejected, self::PurchaseOrderRejected, self::SalesOrderRejected, self::LoginFailed, self::Lockout, self::AccessDenied, self::PasswordResetFailed, self::RoleDeleted, self::TwoFactorFailed, self::TwoFactorDisabled, self::UserTwoFactorReset => 'danger',
            self::PasswordChanged, self::PasswordReset, self::UserPasswordReset, self::PasswordResetRequested, self::Rejected, self::RecoveryCodeUsed, self::RecoveryCodesRegenerated, self::OtherSessionsSignedOut, self::ProductArchived, self::TransferCancelled, self::CountCancelled, self::PurchaseOrderCancelled, self::SalesOrderCancelled => 'warning',
            self::Login, self::UserCreated, self::RoleCreated, self::TwoFactorEnabled, self::TaxCodeCreated, self::ProductCreated, self::SupplierCreated, self::CustomerCreated, self::TransferReceived, self::AdjustmentApproved, self::CountApproved, self::PurchaseOrderApproved, self::GoodsReceived, self::SalesOrderCreated, self::SalesOrderApproved, self::PaymentRecorded, self::DeliveryCompleted => 'success',
            default => 'neutral',
        };
    }

    /**
     * @return array<string, string> value => label, for filters
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $e) => [$e->value => $e->label()])->all();
    }
}
