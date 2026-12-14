<?php

namespace App\Modules\Quotations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationTemplate;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class QuotationTemplateController extends Controller
{
    public function store(Request $request, Quotation $quotation, CompanyContext $context): RedirectResponse
    {
        Gate::authorize('view', $quotation);
        abort_unless($request->user()->can('quotations.create'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('quotation_templates', 'name')->where('company_id', $context->id())],
        ], ['name.required' => 'Beri nama template.', 'name.unique' => 'Nama template sudah dipakai.']);

        $quotation->load('items.section');

        QuotationTemplate::query()->create([
            'created_by' => $request->user()->getKey(),
            'name' => $data['name'],
            'title' => $quotation->title,
            'currency' => $quotation->currency,
            'tax_rate' => $quotation->tax_rate,
            'validity_days' => max(1, (int) now()->startOfDay()->diffInDays($quotation->valid_until->startOfDay(), false)) ?: (int) config('crm.quotation.validity_days'),
            'terms' => $quotation->terms,
            'items' => $quotation->items->map(fn ($i) => [
                'section' => $i->section?->title, 'description' => $i->description, 'unit' => $i->unit, 'currency' => $i->currency?->value, 'qty' => $i->qty, 'unit_price' => $i->unit_price,
            ])->all(),
        ]);

        return back()->with('status', 'Template disimpan.');
    }

    public function destroy(Request $request, QuotationTemplate $template, Access $access): RedirectResponse
    {
        $user = $request->user();
        $allowed = $user->can('quotations.update')
            && ($access->levelFor($user) !== AccessLevel::Own || (int) $template->created_by === (int) $user->getKey());
        abort_unless($allowed, 403);

        $template->delete();

        return back()->with('status', 'Template dihapus.');
    }
}
