<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Settings\Models\MasterCurrency;
use App\Modules\Settings\Support\CurrencyRateSync;
use App\Support\Currency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CurrencyController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('settings.view'), 403);

        return view('settings.currencies', [
            'currencies' => MasterCurrency::query()->orderBy('sort')->orderBy('code')->get(),
            'canUpdate' => $request->user()->can('settings.update'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings.update'), 403);

        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Za-z]{3}$/', Rule::unique('currencies', 'code')],
            'name' => ['required', 'string', 'max:60'],
            'exponent' => ['required', 'in:0,2'],
            'rate_idr' => ['nullable', 'regex:/^[\d.,]+$/'],
        ], ['code.regex' => 'Kode mata uang terdiri dari 3 huruf, mis. JPY.', 'code.unique' => 'Kode ini sudah ada.', 'name.required' => 'Nama mata uang wajib diisi.']);

        $rate = Currency::parseNumber($data['rate_idr'] ?? null);

        MasterCurrency::query()->create([
            'code' => mb_strtoupper($data['code']), 'name' => $data['name'], 'exponent' => (int) $data['exponent'],
            'rate_idr' => $rate, 'auto_rate' => $rate === null, 'rate_updated_at' => $rate !== null ? now() : null,
            'active' => true, 'sort' => ((int) MasterCurrency::query()->max('sort')) + 1,
        ]);

        // Mata uang baru yang kursnya otomatis langsung ditarik.
        $rate === null && app(CurrencyRateSync::class)->run();

        return back()->with('status', 'Mata uang ditambahkan.');
    }

    public function update(Request $request, MasterCurrency $currency): RedirectResponse
    {
        abort_unless($request->user()->can('settings.update'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'active' => ['nullable', 'boolean'],
            'auto_rate' => ['nullable', 'boolean'],
            'rate_idr' => ['nullable', 'regex:/^[\d.,]+$/'],
        ], ['name.required' => 'Nama mata uang wajib diisi.', 'rate_idr.regex' => 'Kurs harus berupa angka.']);

        if ($currency->isBase()) {
            $currency->forceFill(['name' => $data['name']])->save();

            return back()->with('status', 'Nama diperbarui. Rupiah adalah mata uang dasar.');
        }

        $auto = $request->boolean('auto_rate');
        $rate = Currency::parseNumber($data['rate_idr'] ?? null);
        $changed = $rate !== null && abs($rate - (float) $currency->rate_idr) > 0.00005;

        if (! $auto && ($rate === null || $rate <= 0)) {
            return back()->withInput()->withErrors(['rate_idr' => 'Isi kurs manual (Rp per 1 '.$currency->code.').']);
        }

        $currency->forceFill([
            'name' => $data['name'], 'active' => $request->boolean('active'), 'auto_rate' => $auto,
            'rate_idr' => ! $auto || $currency->rate_idr === null ? $rate : $currency->rate_idr,
            'rate_updated_at' => (! $auto && $changed) ? now() : $currency->rate_updated_at,
        ])->save();

        return back()->with('status', 'Mata uang '.$currency->code.' disimpan.');
    }

    public function destroy(Request $request, MasterCurrency $currency): RedirectResponse
    {
        abort_unless($request->user()->can('settings.update'), 403);

        if ($currency->isBase()) {
            return back()->withErrors(['currency' => 'Rupiah tidak bisa dihapus.']);
        }

        if (Quotation::withoutGlobalScopes()->where('currency', $currency->code)->exists()) {
            return back()->withErrors(['currency' => $currency->code.' sudah dipakai quotation. Nonaktifkan saja agar tidak muncul di form.']);
        }

        $currency->delete();

        return back()->with('status', 'Mata uang dihapus.');
    }

    public function sync(Request $request, CurrencyRateSync $sync): RedirectResponse
    {
        abort_unless($request->user()->can('settings.update'), 403);
        $result = $sync->run();

        if ($result['error'] !== null) {
            return back()->withErrors(['currency' => $result['error']]);
        }

        return back()->with('status', $result['updated'] === [] ? 'Tidak ada kurs otomatis yang perlu diperbarui.' : 'Kurs diperbarui: '.implode(', ', $result['updated']).'.');
    }
}
