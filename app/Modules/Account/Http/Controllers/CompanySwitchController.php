<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanySwitchController extends Controller
{
    /**
     * Ganti perusahaan aktif. Hanya perusahaan yang punya keanggotaan aktif untuk pengguna ini.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer'],
        ]);

        $allowed = $request->user()->companies->contains('id', $validated['company_id']);

        abort_unless($allowed, 403, 'Anda tidak punya akses ke perusahaan ini.');

        $request->session()->put('company_id', (int) $validated['company_id']);

        // Selalu kembali ke dashboard: halaman sebelumnya bisa merujuk data perusahaan lain.
        return redirect()->route('dashboard')->with('status', 'Perusahaan aktif: '.$request->user()->companies->firstWhere('id', $validated['company_id'])->name.'.');
    }
}
