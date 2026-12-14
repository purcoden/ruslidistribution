<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Settings\Models\MasterUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UnitController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('settings.view'), 403);

        return view('settings.units', [
            'units' => MasterUnit::query()->orderBy('sort')->orderBy('name')->get(),
            'canUpdate' => $request->user()->can('settings.update'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings.update'), 403);

        $data = $request->validate(['name' => ['required', 'string', 'max:30', Rule::unique('units', 'name')]], ['name.required' => 'Nama satuan wajib diisi.', 'name.unique' => 'Satuan ini sudah ada.']);

        MasterUnit::query()->create(['name' => trim($data['name']), 'active' => true, 'sort' => ((int) MasterUnit::query()->max('sort')) + 1]);

        return back()->with('status', 'Satuan ditambahkan.');
    }

    public function update(Request $request, MasterUnit $unit): RedirectResponse
    {
        abort_unless($request->user()->can('settings.update'), 403);

        $data = $request->validate(['name' => ['required', 'string', 'max:30', Rule::unique('units', 'name')->ignore($unit->getKey())]], ['name.required' => 'Nama satuan wajib diisi.', 'name.unique' => 'Satuan ini sudah ada.']);

        $unit->forceFill(['name' => trim($data['name']), 'active' => $request->boolean('active')])->save();

        return back()->with('status', 'Satuan disimpan.');
    }

    public function destroy(Request $request, MasterUnit $unit): RedirectResponse
    {
        abort_unless($request->user()->can('settings.update'), 403);

        // Teks satuan tersimpan di tiap baris quotation, jadi menghapus tidak merusak data lama.
        $unit->delete();

        return back()->with('status', 'Satuan dihapus.');
    }
}
