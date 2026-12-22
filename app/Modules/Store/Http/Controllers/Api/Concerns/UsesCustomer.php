<?php

namespace App\Modules\Store\Http\Controllers\Api\Concerns;

use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use Illuminate\Http\Request;

trait UsesCustomer
{
    protected function account(Request $request): CustomerAccount
    {
        return $request->user('customer');
    }

    protected function profile(Request $request): CustomerProfile
    {
        return CustomerProfile::query()->where('company_id', $this->context->id())
            ->where('customer_id', $this->account($request)->customer_id)->with('customer')->firstOrFail();
    }
}
