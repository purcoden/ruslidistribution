<?php

namespace App\Modules\Campaigns\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Campaigns\Actions\SendWaReply;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Campaigns\Support\CampaignRuleException;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Quotations\Models\RateInquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Balasan WhatsApp dari customer. Sales hanya melihat balasan ke nomornya sendiri.
 */
class WaInboxController extends Controller
{
    public function index(Request $request, Access $access): View
    {
        Gate::authorize('viewAny', WaMessage::class);

        $valid = $request->validate(['tab' => ['nullable', 'in:open,done'], 'm' => ['nullable', 'integer']]);
        $tab = $valid['tab'] ?? 'open';
        $user = $request->user();

        $base = fn () => WaMessage::query()->where('direction', 'in')
            ->when($access->levelFor($user) === AccessLevel::Own, fn ($q) => $q->whereHas('waNumber', fn ($n) => $n->where('user_id', $user->getKey())));

        $selected = null;
        $inquiry = null;
        $thread = collect();
        $windowOpen = false;

        if (isset($valid['m'])) {
            $selected = WaMessage::query()->with(['customer:id,name,deleted_at', 'contact:id,name', 'waNumber:id,label,user_id,active'])->findOrFail($valid['m']);
            Gate::authorize('view', $selected);

            $inquiry = $selected->customer_id && $user->can('rate_inquiries.view')
                ? $access->scopeVisible(RateInquiry::query(), $user, 'requested_by')->where('customer_id', $selected->customer_id)->whereIn('status', ['open', 'answered'])->latest('id')->first()
                : null;

            $thread = WaMessage::query()->where('wa_number_id', $selected->wa_number_id)->where('from_e164', $selected->from_e164)
                ->with('sender:id,name')->orderBy('received_at')->orderBy('id')->limit(200)->get();
            $lastIn = $thread->where('direction', 'in')->max('received_at');
            $windowOpen = $lastIn !== null && now()->diffInHours($lastIn, true) < SendWaReply::WINDOW_HOURS && $selected->waNumber->active && ! Suppression::blocks('whatsapp', $selected->from_e164);
        }

        return view('wa.inbox', [
            'inquiry' => $inquiry,
            'slaHours' => (int) config('crm.rate_inquiry.sla_hours'),
            'canQuote' => $user->can('quotations.create'),
            'selected' => $selected,
            'thread' => $thread,
            'windowOpen' => $windowOpen,
            'messages' => $base()->when($tab === 'open', fn ($q) => $q->whereNull('handled_at'), fn ($q) => $q->whereNotNull('handled_at'))
                ->with(['customer:id,name,deleted_at', 'contact:id,name', 'waNumber:id,label'])->latest('received_at')->limit(100)->get(),
            'tab' => $tab,
            'counts' => ['open' => $base()->whereNull('handled_at')->count(), 'done' => $base()->whereNotNull('handled_at')->count()],
            'canHandle' => $user->can('wa_inbox.create'),
        ]);
    }

    public function reply(Request $request, WaMessage $message, SendWaReply $action): RedirectResponse
    {
        Gate::authorize('handle', $message);

        $data = $request->validate(['body' => ['required', 'string', 'max:4000']], ['body.required' => 'Tulis pesan balasan.']);

        try {
            $action->handle($message, $request->user(), $data['body']);
        } catch (CampaignRuleException $e) {
            return back()->withInput()->withErrors([$e->field ?? 'body' => $e->getMessage()]);
        }

        return back()->with('status', 'Balasan terkirim.');
    }

    public function handle(WaMessage $message): RedirectResponse
    {
        Gate::authorize('handle', $message);

        $message->forceFill(['handled_at' => $message->handled_at ? null : now()])->save();

        return back()->with('status', $message->handled_at ? 'Ditandai selesai.' : 'Dibuka kembali.');
    }
}
