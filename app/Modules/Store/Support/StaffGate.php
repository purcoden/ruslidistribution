<?php

namespace App\Modules\Store\Support;

use App\Models\User;
use App\Support\CompanyContext;
use Illuminate\Http\Request;

/**
 * Staff signed in to the admin panel can use the shop's cashier screen and partner list, for the shop's company only.
 */
final class StaffGate
{
    public function __construct(private readonly CompanyContext $context) {}

    public function user(Request $request): ?User
    {
        $user = $request->user('web');
        if (! $user || ! $user->active || ! $user->membershipFor((int) $this->context->id())) {
            return null;
        }
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $user;
    }

    public function authorize(Request $request, string $permission): User
    {
        $user = $this->user($request);
        abort_unless($user, 401, 'Sign in to the staff panel first.');
        abort_unless($user->can($permission), 403);

        return $user;
    }
}
