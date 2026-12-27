<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\PointEntry;
use App\Modules\Sales\Support\Referrals;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Who brought in whom: an overview, and putting a customer under someone by hand. */
class CustomerReferralController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('customers.view') && $request->user()->can('pricing.view'), 403);
        $company = $this->context->current();
        $profiles = CustomerProfile::query()->forCurrentCompany();

        return view('customers.referrals', [
            'company' => $company,
            'on' => Referrals::enabled($company),
            'rates' => Referrals::rates($company),
            'joined' => (clone $profiles)->whereNotNull('referred_by_id')->count(),
            'given' => (int) PointEntry::query()->whereNotNull('level')->whereIn('customer_profile_id', (clone $profiles)->select('id'))->sum('points'),
            'referrers' => $profiles->whereHas('referrals')->with('customer')->withCount('referrals')
                ->withSum(['pointEntries as referral_points' => fn ($q) => $q->whereNotNull('level')], 'points')
                ->orderByDesc('referral_points')->orderByDesc('referrals_count')->orderBy('id')->paginate(25),
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $profile = CustomerProfile::query()->forCurrentCompany()->where('customer_id', $customer->id)->with('referrer.customer')->first() ?? abort(404);
        $code = mb_strtoupper(trim((string) ($request->validate(['referrer' => ['nullable', 'string', 'max:30']])['referrer'] ?? '')));

        $referrer = null;
        if ($code !== '') {
            $referrer = CustomerProfile::query()->forCurrentCompany()->where(fn ($q) => $q->where('referral_code', $code)->orWhere('code', $code))->with('customer')->first();
            if (! $referrer || $referrer->customer->isGuest()) {
                throw ValidationException::withMessages(['referrer' => 'No customer here has this code.']);
            }
        }
        if ($referrer?->id !== $profile->referred_by_id) {
            $before = $profile->referrer?->customer->name ?? 'nobody';
            Referrals::place($profile, $referrer);
            $this->logger->log(ActivityEvent::CustomerUpdated, "Changed who referred {$customer->name}: {$before} → ".($referrer?->customer->name ?? 'nobody').'.');
        }

        return to_route('customers.show', $customer)->with('status', $referrer ? "{$customer->name} was referred by {$referrer->customer->name}." : "{$customer->name} has no referrer.");
    }
}
