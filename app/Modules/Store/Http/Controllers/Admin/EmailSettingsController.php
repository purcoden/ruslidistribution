<?php

namespace App\Modules\Store\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Store\Support\MailSamples;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Mail\EmailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Settings → Emails: which emails go out, who on staff gets the warnings, when unpaid invoices are chased.
 */
class EmailSettingsController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function edit(Request $request): View
    {
        abort_unless($request->user()->can('pricing.view'), 403);
        $company = $this->context->current();
        $settings = EmailSettings::for($company);

        return view('settings.emails', [
            'company' => $company, 'settings' => $settings, 'canUpdate' => $request->user()->can('pricing.update'),
            'fallback' => $settings->values['staff'] ? [] : $settings->staffRecipients(),
            'subscribers' => CustomerAccount::query()->where('company_id', $company->id)->where('status', 'active')->whereNotNull('news_consent_at')->count(),
            // Mail that only goes to the log looks sent, but nobody gets it.
            'delivers' => ! in_array(config('mail.default'), ['log', 'array'], true),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $company = $this->context->current();
        $request->merge(['staff' => array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $request->input('staff')) ?: [])))]);
        $data = $request->validate([
            'on' => ['nullable', 'array'], 'on.*' => [Rule::in(array_keys(EmailSettings::kinds($company)))],
            'staff' => ['array', 'max:20'], 'staff.*' => ['email', 'max:190'],
            'before' => ['nullable', 'integer', 'min:1', 'max:60'], 'after' => ['required', 'integer', 'min:1', 'max:90'],
            'every' => ['required', 'integer', 'min:1', 'max:90'], 'most' => ['required', 'integer', 'min:1', 'max:20'],
        ], ['staff.*.email' => '“:input” is not an email address.'], ['before' => 'days before', 'after' => 'days after', 'every' => 'days between', 'most' => 'number of reminders']);

        $company->update(['email_settings' => [
            'off' => array_values(array_diff(array_keys(EmailSettings::kinds($company)), $data['on'] ?? [])),
            'staff' => array_values(array_unique(array_map('mb_strtolower', $data['staff'] ?? []))),
            'before' => isset($data['before']) ? (int) $data['before'] : null, 'after' => (int) $data['after'], 'every' => (int) $data['every'], 'most' => (int) $data['most'],
        ]]);
        $this->logger->log(ActivityEvent::StoreSettingsSaved, 'Changed the email settings. On: '.(implode(', ', array_map(fn ($k) => mb_strtolower(EmailSettings::KINDS[$k][0]), $data['on'] ?? [])) ?: 'none').'.');

        return to_route('settings.emails')->with('status', 'Email settings saved.');
    }

    public function preview(Request $request, string $kind): Response
    {
        abort_unless($request->user()->can('pricing.view'), 403);
        abort_unless(isset(EmailSettings::kinds($this->context->current())[$kind]), 404);
        abort_unless($this->hasProducts(), 404, 'Add a product first: the example uses your own products.');

        return response(MailSamples::make($kind, $this->context->current())->render());
    }

    public function test(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(EmailSettings::kinds($this->context->current())))], 'to' => ['required', 'email', 'max:190']], [], ['to' => 'email address']);
        if (! $this->hasProducts()) {
            throw ValidationException::withMessages(['kind' => 'Add a product first: the example uses your own products.']);
        }

        try {
            Mail::to($data['to'])->sendNow(MailSamples::make($data['kind'], $this->context->current()));
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['to' => 'The mail server refused it. Check the MAIL_ settings in .env: '.mb_strimwidth($e->getMessage(), 0, 160, '…')]);
        }

        return to_route('settings.emails')->with('status', "Sent an example to {$data['to']}.");
    }

    private function hasProducts(): bool
    {
        return Product::query()->where('company_id', $this->context->id())->where('type', 'stock')->where('active', true)->exists();
    }
}
