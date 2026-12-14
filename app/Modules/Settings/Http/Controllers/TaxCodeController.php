<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Organization\Models\Company;
use App\Modules\Settings\Models\TaxCode;
use App\Support\ChangeSummary;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TaxCodeController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('companies.view'), 403);
        $company = $this->context->current();

        return view('settings.tax-codes.index', [
            'company' => $company,
            'taxCodes' => $company->taxCodes()->orderByDesc('active')->orderByDesc('rate')->orderBy('code')->get(),
            'canUpdate' => $request->user()->can('companies.update'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('companies.update'), 403);

        return view('settings.tax-codes.form', ['company' => $this->context->current(), 'taxCode' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);
        $company = $this->context->current();

        $taxCode = $company->taxCodes()->create([...$this->validated($request, $company), 'active' => true]);
        $what = "{$taxCode->code} ({$taxCode->name}, {$taxCode->rateLabel()})";

        $this->logger->log(ActivityEvent::TaxCodeCreated, "Added tax code {$what} to {$company->name}.");
        $this->notifier->administratorsOf($company->getKey(), 'Tax code added', "{$request->user()->name} added tax code {$what} to {$company->name}.", 'company', route('settings.tax-codes.index'));

        return to_route('settings.tax-codes.index')->with('status', "Tax code {$taxCode->code} added.");
    }

    public function edit(Request $request, TaxCode $taxCode): View
    {
        abort_unless($request->user()->can('companies.update'), 403);
        $this->ensureInCompany($taxCode);

        return view('settings.tax-codes.form', ['company' => $this->context->current(), 'taxCode' => $taxCode]);
    }

    public function update(Request $request, TaxCode $taxCode): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);
        $this->ensureInCompany($taxCode);
        $company = $this->context->current();

        $taxCode->fill($this->validated($request, $company, $taxCode));

        $changes = ChangeSummary::of($taxCode, ['code' => 'code', 'name' => 'name', 'rate' => 'rate', 'active' => 'active'], [
            'rate' => TaxCode::formatRate(...),
            'active' => ChangeSummary::yesNo(...),
        ]);
        $original = $taxCode->getOriginal('code');
        $taxCode->save();

        if ($changes === []) {
            $this->logger->log(ActivityEvent::TaxCodeUpdated, "Saved tax code {$taxCode->code} of {$company->name} with no changes.");
        } else {
            $summary = implode('; ', $changes);
            $this->logger->log(ActivityEvent::TaxCodeUpdated, "Updated tax code {$original} of {$company->name}: {$summary}.");
            $this->notifier->administratorsOf($company->getKey(), 'Tax code updated', "{$request->user()->name} updated tax code {$original} of {$company->name}: {$summary}.", 'company', route('settings.tax-codes.index'));
        }

        return to_route('settings.tax-codes.index')->with('status', "Tax code {$taxCode->code} saved.");
    }

    /**
     * @return array{code: string, name: string, rate: string, active?: bool}
     */
    private function validated(Request $request, Company $company, ?TaxCode $editing = null): array
    {
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);

        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9-]{2,10}$/', Rule::unique('tax_codes')->where('company_id', $company->getKey())->ignore($editing)],
            'name' => ['required', 'string', 'max:60'],
            'rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'active' => [$editing ? 'required' : 'exclude', 'boolean'],
        ], [
            'code.required' => 'Please enter a code, for example GST.',
            'code.regex' => 'Use 2 to 10 letters, numbers or dashes, for example GST or FRE.',
            'code.unique' => "{$company->name} already has this tax code.",
            'name.required' => 'Please enter a name, for example GST-free.',
            'rate.required' => 'Please enter the rate. Use 0 for GST-free.',
            'rate.decimal' => 'Use up to 2 decimal places.',
            'rate.between' => 'The rate must be between 0 and 100%.',
        ]);

        if ($editing) {
            $data['active'] = (bool) $data['active'];
        }

        return $data;
    }

    private function ensureInCompany(TaxCode $taxCode): void
    {
        abort_unless((int) $taxCode->company_id === $this->context->id(), 404);
    }
}
