<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Organization\Models\Company;
use App\Rules\ValidAbn;
use App\Support\Abn;
use App\Support\ChangeSummary;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\AustralianState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Business details and GST for the current company. Each company has its own.
 */
class CompanySettingsController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
    ) {}

    public function edit(Request $request): View
    {
        abort_unless($request->user()->can('companies.view'), 403);

        return view('settings.company', [
            'company' => $this->context->current(),
            'canUpdate' => $request->user()->can('companies.update'),
            'states' => AustralianState::options(),
            'pricesLocked' => $this->hasPricedProducts(),
        ]);
    }

    public function updateDetails(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['nullable', 'string', 'max:190'],
            'abn' => ['nullable', 'string', 'max:20', new ValidAbn],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()-]{6,}$/'],
            'email' => ['nullable', 'string', 'email', 'max:190'],
            'address_line' => ['nullable', 'string', 'max:190'],
            'suburb' => ['nullable', 'string', 'max:80'],
            'state' => ['nullable', Rule::enum(AustralianState::class)],
            'postcode' => ['nullable', 'digits:4'],
        ], [
            'name.required' => 'Please enter the trading name.',
            'phone.regex' => 'Use digits and spaces, with an optional + at the start.',
            'postcode.digits' => 'Australian postcodes have 4 digits.',
        ]);

        $data = array_map(fn (?string $value) => filled($value) ? trim($value) : null, $data);

        $company = $this->context->current();
        $company->forceFill([
            ...$data,
            'abn' => $data['abn'] !== null ? Abn::normalise($data['abn']) : null,
            'email' => $data['email'] !== null ? mb_strtolower($data['email']) : null,
        ]);

        $this->saveAndRecord($company, 'business details', [
            'name' => 'trading name',
            'legal_name' => 'legal entity name',
            'abn' => 'ABN',
            'phone' => 'phone',
            'email' => 'email',
            'address_line' => 'street address',
            'suburb' => 'suburb',
            'state' => 'state',
            'postcode' => 'postcode',
        ], ['abn' => fn (?string $abn): string => $abn ? Abn::format($abn) : '—']);

        return to_route('settings.company')->with('status', 'Business details saved.');
    }

    public function updateProducts(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);

        $data = $request->validate(['track_expiry_default' => ['required', 'boolean']]);
        $company = $this->context->current();
        $company->forceFill(['track_expiry_default' => (bool) $data['track_expiry_default']]);

        $this->saveAndRecord($company, 'product settings', [
            'track_expiry_default' => 'track expiry for new products',
        ], ['track_expiry_default' => ChangeSummary::yesNo(...)]);

        return to_route('settings.company')->with('status', 'Product settings saved.');
    }

    public function updateStock(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);

        $request->merge(['document_prefix' => filled($request->input('document_prefix')) ? strtoupper(trim($request->input('document_prefix'))) : null]);
        $data = $request->validate([
            'document_prefix' => ['nullable', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'adjustment_approval_limit' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999'],
            'po_approval_limit' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
        ], ['document_prefix.regex' => 'Use capital letters and numbers only in the prefix.']);

        $company = $this->context->current();
        $company->forceFill($data);

        $this->saveAndRecord($company, 'stock settings', [
            'document_prefix' => 'document prefix',
            'adjustment_approval_limit' => 'adjustment approval limit',
            'po_approval_limit' => 'purchase order approval limit',
        ]);

        return to_route('settings.company')->with('status', 'Document settings saved.');
    }

    private function hasPricedProducts(): bool
    {
        return ProductVariant::query()->where('company_id', $this->context->id())->exists();
    }

    public function updateGst(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);

        $data = $request->validate([
            'gst_registered' => ['required', 'boolean'],
            'prices_include_gst' => ['required', 'boolean'],
        ]);

        $company = $this->context->current();

        // Product prices are stored as entered, so switching between incl. and excl. GST would change every price by the GST.
        if ((bool) $data['prices_include_gst'] !== $company->prices_include_gst && $this->hasPricedProducts()) {
            throw ValidationException::withMessages([
                'prices_include_gst' => 'Products already have prices. Changing whether prices include GST would change them all by the GST amount.',
            ]);
        }

        $company->forceFill([
            'gst_registered' => (bool) $data['gst_registered'],
            'prices_include_gst' => (bool) $data['prices_include_gst'],
        ]);

        $this->saveAndRecord($company, 'GST settings', [
            'gst_registered' => 'registered for GST',
            'prices_include_gst' => 'prices include GST',
        ], ['gst_registered' => ChangeSummary::yesNo(...), 'prices_include_gst' => ChangeSummary::yesNo(...)]);

        return to_route('settings.company')->with('status', 'GST settings saved.');
    }

    /**
     * @param  array<string, string>  $labels
     * @param  array<string, \Closure(mixed): string>  $formats
     */
    private function saveAndRecord(Company $company, string $section, array $labels, array $formats = []): void
    {
        $changes = ChangeSummary::of($company, $labels, $formats);
        $company->save();

        if ($changes === []) {
            $this->logger->log(ActivityEvent::CompanyUpdated, "Saved the {$section} of {$company->name} with no changes.");

            return;
        }

        $summary = implode('; ', $changes);
        $this->logger->log(ActivityEvent::CompanyUpdated, "Updated the {$section} of {$company->name}: {$summary}.");
        $this->notifier->administratorsOf($company->getKey(), 'Company settings updated', auth()->user()->name." updated the {$section} of {$company->name}: {$summary}.", 'company', route('settings.company'));
    }
}
