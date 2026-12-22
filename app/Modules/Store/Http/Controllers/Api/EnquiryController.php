<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\Notifier;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * "Ask about trade pricing" from the home and contact pages. It goes to the people who look after customers.
 */
final class EnquiryController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly Notifier $notifier) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fullName' => ['required', 'string', 'max:120'],
            'businessName' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\s-]{6,}$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['fullName' => 'name', 'businessName' => 'business name']);

        $company = $this->context->current();
        $body = collect([
            "{$data['fullName']} · {$data['email']} · {$data['phone']}",
            filled($data['notes'] ?? null) ? Str::limit(trim($data['notes']), 400) : null,
        ])->filter()->implode("\n");

        $this->notifier->withPermission($company->id, 'customers.update', "Trade enquiry: {$data['businessName']}", $body, 'user', route('customers.index'));

        return response()->json(['message' => 'Thanks, we have your enquiry and will be in touch.']);
    }
}
