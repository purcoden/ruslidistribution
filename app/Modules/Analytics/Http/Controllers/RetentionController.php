<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Support\RetentionScanner;
use App\Modules\Customers\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Customer yang perlu dijaga: kontrak segera berakhir dan lama tidak order.
 */
class RetentionController extends Controller
{
    public function index(Request $request, RetentionScanner $scanner): View
    {
        abort_unless($request->user()->can('retention.view'), 403);

        $user = $request->user();

        return view('retention.index', [
            'contracts' => $scanner->contractsEnding()->visibleTo($user)->with('owner:id,name')->orderBy('contract_ends_on')->limit(100)->get(),
            'dormant' => $scanner->dormant()->visibleTo($user)->with('owner:id,name')->orderBy('last_order_on')->limit(100)->get(),
            'contractDays' => (int) config('crm.retention.contract_days'),
            'dormantDays' => (int) config('crm.retention.dormant_days'),
            'canAct' => $user->can('retention.update'),
        ]);
    }

    public function task(Request $request, Customer $customer, RetentionScanner $scanner): RedirectResponse
    {
        abort_unless($request->user()->can('retention.update'), 403);
        Gate::authorize('view', $customer);

        $created = $scanner->createTask($customer, $request->user()->getKey());

        return $created
            ? back()->with('status', 'Task follow-up dibuat.')
            : back()->withErrors(['status' => 'Sudah ada task retensi yang masih terbuka untuk customer ini.']);
    }
}
