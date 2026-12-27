<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Support\Referrals;
use App\Modules\Store\Http\Controllers\Api\Concerns\UsesCustomer;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The signed-in customer's own code and the people they brought in. */
class ReferralController extends Controller
{
    use UsesCustomer;

    private const MAX_MEMBERS = 500;

    public function __construct(private readonly CompanyContext $context) {}

    public function __invoke(Request $request): JsonResponse
    {
        $company = $this->context->current();
        abort_unless(Referrals::enabled($company), 404);
        $profile = $this->profile($request);

        return response()->json([
            'code' => $profile->referral_code,
            'levels' => Referrals::network($company, $profile),
            // Everyone on their branches, by first name: what people buy is their business.
            'members' => Referrals::branches($company, $profile, self::MAX_MEMBERS)->map(fn (CustomerProfile $m) => [
                'id' => $m->id, 'under' => $m->level > 1 ? $m->referred_by_id : null, 'level' => $m->level,
                'name' => self::shortName($m->customer->contact_name ?: $m->customer->name), 'joined' => $m->referred_at?->toDateString(), 'bought' => (bool) $m->bought,
            ])->values(),
        ]);
    }

    /** "Sam Lee" → "Sam L." */
    private static function shortName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [''];

        return $parts[0].(count($parts) > 1 ? ' '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.' : '');
    }
}
