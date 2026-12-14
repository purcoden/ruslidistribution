<?php

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Tasks\Models\Interaction;
use App\Modules\Tasks\Models\Task;
use App\Support\CompanyContext;
use App\Support\Enums\InteractionKind;
use App\Support\Enums\TaskType;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class InteractionController extends Controller
{
    public function store(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('view', $customer);
        abort_unless($request->user()->can('tasks.create'), 403);

        $validated = $request->validate([
            'kind' => ['required', Rule::enum(InteractionKind::class)],
            'direction' => ['nullable', 'in:in,out'],
            'summary' => ['required', 'string', 'max:2000'],
            'opportunity_id' => ['nullable', Rule::exists('opportunities', 'id')
                ->where('company_id', app(CompanyContext::class)->id())
                ->where('customer_id', $customer->getKey())],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], [
            'follow_up_on.after_or_equal' => 'Tanggal follow-up tidak boleh sebelum hari ini.',
            'summary.required' => 'Isi ringkasan interaksi.',
            'occurred_at.before_or_equal' => 'Waktu interaksi tidak boleh di masa depan.',
        ]);

        (new Interaction([
            'customer_id' => $customer->getKey(),
            'opportunity_id' => $validated['opportunity_id'] ?? null,
            'user_id' => $request->user()->getKey(),
            'kind' => $validated['kind'],
            'direction' => $validated['direction'] ?? null,
            'summary' => $validated['summary'],
            'occurred_at' => isset($validated['occurred_at']) ? CarbonImmutable::parse($validated['occurred_at']) : now(),
        ]))->save();

        if (filled($validated['follow_up_on'] ?? null)) {
            $kind = InteractionKind::from($validated['kind']);
            $type = match ($kind) {
                InteractionKind::WhatsApp => TaskType::WhatsApp, InteractionKind::Email => TaskType::Email,
                InteractionKind::Meeting => TaskType::Visit, default => TaskType::Call,
            };

            (new Task([
                'customer_id' => $customer->getKey(), 'opportunity_id' => $validated['opportunity_id'] ?? null, 'assignee_id' => $request->user()->getKey(),
                'type' => $type->value, 'title' => 'Follow-up '.$customer->name, 'due_at' => CarbonImmutable::parse($validated['follow_up_on'].' 09:00'),
                'priority' => 'medium', 'origin' => 'manual',
            ]))->save();

            return back()->with('status', 'Interaksi dicatat dan follow-up dijadwalkan '.CarbonImmutable::parse($validated['follow_up_on'])->translatedFormat('j F Y').'.');
        }

        return back()->with('status', 'Interaksi dicatat.');
    }
}
