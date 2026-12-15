<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanySwitchController extends Controller
{
    /**
     * Switch the current company. Only companies where this user has an active membership.
     */
    public function update(Request $request, ActivityLogger $logger, CompanyContext $context): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer'],
        ]);

        $allowed = $request->user()->companies->contains('id', $validated['company_id']);

        abort_unless($allowed, 403, 'You don\'t have access to this company.');

        $from = $request->user()->companies->firstWhere('id', $context->id());
        $to = $request->user()->companies->firstWhere('id', $validated['company_id']);
        $request->session()->put('company_id', $to->getKey());
        $logger->log(ActivityEvent::CompanySwitched, "Switched from {$from?->name} to {$to->name}.", companyId: $to->getKey());

        // Always return to the dashboard: the previous page may refer to another company's data.
        return redirect()->route('dashboard')->with('status', "Now working in {$to->name}.");
    }
}
