<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanySwitchController extends Controller
{
    /**
     * Switch the current company. Only companies where this user has an active membership.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer'],
        ]);

        $allowed = $request->user()->companies->contains('id', $validated['company_id']);

        abort_unless($allowed, 403, 'You don\'t have access to this company.');

        $request->session()->put('company_id', (int) $validated['company_id']);

        // Always return to the dashboard: the previous page may refer to another company's data.
        return redirect()->route('dashboard')->with('status', 'Now working in '.$request->user()->companies->firstWhere('id', $validated['company_id'])->name.'.');
    }
}
