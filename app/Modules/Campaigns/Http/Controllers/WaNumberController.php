<?php

namespace App\Modules\Campaigns\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Organization\Models\CompanyUser;
use App\Modules\Organization\Support\Access;
use App\Support\CompanyContext;
use App\Support\PhoneNumber;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WaNumberController extends Controller
{
    public function index(Request $request, Access $access): View
    {
        Gate::authorize('viewAny', WaNumber::class);

        $user = $request->user();

        $usage = fn (CarbonInterface $since) => DB::table('campaign_recipients as r')
            ->join('campaigns as c', 'c.id', '=', 'r.campaign_id')
            ->where('r.company_id', app(CompanyContext::class)->id())->whereNotNull('c.wa_number_id')->where('r.sent_at', '>=', $since)
            ->groupBy('c.wa_number_id')->selectRaw('c.wa_number_id as number_id, count(*) as n')->pluck('n', 'number_id');

        return view('wa.numbers', [
            'sentToday' => $usage(now()->startOfDay()),
            'sentWeek' => $usage(now()->subDays(6)->startOfDay()),
            'dailyCap' => (int) config('crm.campaign.daily_cap')['whatsapp'],
            'numbers' => $access->scopeVisible(WaNumber::query(), $user, 'user_id')->with('user:id,name')->orderBy('label')->get(),
            'canCreate' => Gate::allows('create', WaNumber::class),
            'members' => Gate::allows('create', WaNumber::class)
                ? User::query()->whereIn('id', CompanyUser::query()->forActiveCompany()->where('active', true)->pluck('user_id'))->orderBy('name')->get(['id', 'name'])
                : collect(),
            'driver' => config('services.whatsapp.driver'),
        ]);
    }

    public function store(Request $request, CompanyContext $context): RedirectResponse
    {
        Gate::authorize('create', WaNumber::class);

        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'display_phone' => ['required', 'string', 'max:20', function (string $a, mixed $v, \Closure $fail): void {
                PhoneNumber::normalize($v) === null && $fail('Nomor WhatsApp tidak valid.');
            }],
            'phone_number_id' => ['required', 'regex:/^\d{5,40}$/', Rule::unique('wa_numbers', 'phone_number_id')],
            'user_id' => ['nullable', Rule::exists('company_users', 'user_id')->where('company_id', $context->id())->where('active', true)],
        ], ['phone_number_id.regex' => 'Phone Number ID dari Meta berupa angka.', 'phone_number_id.unique' => 'Phone Number ID ini sudah terdaftar.']);

        $number = new WaNumber([
            'label' => $data['label'],
            'display_phone' => PhoneNumber::normalize($data['display_phone']),
            'phone_number_id' => $data['phone_number_id'],
            'user_id' => $data['user_id'] ?? null,
        ]);
        $number->save();

        return back()->with('status', 'Nomor WhatsApp ditambahkan.');
    }

    public function toggle(Request $request, WaNumber $number): RedirectResponse
    {
        Gate::authorize('update', $number);

        $number->forceFill(['active' => ! $number->active])->save();

        return back()->with('status', $number->active ? 'Nomor diaktifkan.' : 'Nomor dinonaktifkan.');
    }
}
