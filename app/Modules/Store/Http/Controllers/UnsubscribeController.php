<?php

namespace App\Modules\Store\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\CustomerAccount;
use Illuminate\View\View;

/**
 * Stops news by email from the signed link in it, without signing in.
 */
class UnsubscribeController extends Controller
{
    public function show(int $account): View
    {
        return $this->page($account, false);
    }

    public function store(int $account): View
    {
        CustomerAccount::query()->find($account)?->setNews(false, 'unsubscribe');

        return $this->page($account, true);
    }

    private function page(int $id, bool $done): View
    {
        $account = CustomerAccount::query()->with('company')->find($id);

        return view('store.unsubscribe', ['company' => $account?->company?->name ?? config('group.short_name'), 'email' => $account?->email, 'done' => $done || ! $account?->news_consent_at]);
    }
}
