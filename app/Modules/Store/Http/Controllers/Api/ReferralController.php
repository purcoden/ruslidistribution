<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Support\Referrals;
use App\Modules\Store\Http\Controllers\Api\Concerns\UsesCustomer;
use App\Modules\Store\Support\Shop;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The signed-in customer's own code, link and the people they brought in. */
class ReferralController extends Controller
{
    use UsesCustomer;

    public function __construct(private readonly CompanyContext $context) {}

    public function __invoke(Request $request): JsonResponse
    {
        $company = $this->context->current();
        abort_unless(Referrals::enabled($company), 404);
        $profile = $this->profile($request);

        return response()->json([
            'code' => $profile->referral_code,
            'link' => url(Shop::path(Shop::key())).'?ref='.$profile->referral_code,
            'levels' => Referrals::network($company, $profile),
            // Their own friends only, and no more than a first name: what people buy is their business.
            'friends' => Referrals::friends($profile, 50)->map(fn (CustomerProfile $f) => [
                'id' => $f->id, 'name' => self::shortName($f->customer->contact_name ?: $f->customer->name), 'joined' => $f->referred_at?->toDateString(), 'bought' => (bool) $f->bought,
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
