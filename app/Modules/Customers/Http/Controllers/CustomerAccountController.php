<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Customers\Models\CustomerAccount;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Staff approve, disable and re-enable web store logins.
 */
class CustomerAccountController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('customers.view'), 403);

        return view('customers.accounts', [
            'accounts' => CustomerAccount::query()->where('company_id', $this->context->id())->with('customer:id,name,abn')->orderByRaw("status = 'pending' desc")->latest('id')->paginate(25),
            'canEdit' => $request->user()->can('customers.update'),
        ]);
    }

    public function approve(Request $request, CustomerAccount $account): RedirectResponse
    {
        return $this->decide($request, $account, 'active', 'approved');
    }

    public function disable(Request $request, CustomerAccount $account): RedirectResponse
    {
        return $this->decide($request, $account, 'disabled', 'disabled');
    }

    private function decide(Request $request, CustomerAccount $account, string $status, string $word): RedirectResponse
    {
        abort_unless($request->user()->can('customers.update'), 403);
        abort_unless($account->company_id === $this->context->id(), 404);

        $account->forceFill(['status' => $status, 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();
        $this->logger->log(ActivityEvent::CustomerUpdated, "Web store login for {$account->customer->name} ({$account->email}) {$word}.");

        return back()->with('status', "{$account->email} {$word}.");
    }
}
