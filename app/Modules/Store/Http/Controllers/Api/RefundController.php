<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\RefundRequest;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Refunds;
use App\Modules\Store\Http\Controllers\Api\Concerns\UsesCustomer;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Refunds on the signed-in customer's own orders. */
class RefundController extends Controller
{
    use UsesCustomer;

    private const LABELS = ['requested' => 'Waiting for our answer', 'approved' => 'Approved', 'refunded' => 'Refunded', 'declined' => 'Declined', 'cancelled' => 'Withdrawn'];

    public function __construct(private readonly CompanyContext $context, private readonly Refunds $refunds) {}

    public function index(Request $request, int $order): JsonResponse
    {
        return $this->state($this->order($request, $order));
    }

    public function store(Request $request, int $order): JsonResponse
    {
        $order = $this->order($request, $order);
        $policy = Refunds::policy($this->context->current());
        abort_unless($policy, 404);

        $reason = (string) $request->input('reason');
        $changedMind = $reason === RefundRequest::CHANGED_MIND;
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(RefundRequest::REASONS))],
            'quantities' => ['required', 'array', 'max:100'], 'quantities.*' => ['numeric', 'decimal:0,3', 'min:0', 'max:999999'],
            'details' => [$changedMind ? 'nullable' : 'required', 'string', 'max:1000'],
            'photos' => [$policy['photo'] && in_array($reason, RefundRequest::WITH_PHOTO, true) ? 'required' : 'nullable', 'array', 'max:3'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'agree' => $changedMind && $policy['conditions'] ? ['accepted'] : ['nullable'],
        ], [
            'reason.*' => 'Choose a reason.', 'quantities.required' => 'Choose at least one item.', 'details.required' => $reason === RefundRequest::OTHER ? 'Tell us your reason.' : 'Tell us what is wrong.',
            'photos.required' => 'Add a photo of the item.', 'photos.max' => 'Up to 3 photos.', 'photos.*.image' => 'Photos must be JPG, PNG or WebP.', 'photos.*.mimes' => 'Photos must be JPG, PNG or WebP.',
            'photos.*.uploaded' => 'Each photo can be up to 5 MB.', 'photos.*.max' => 'Each photo can be up to 5 MB.', 'agree.accepted' => 'Please confirm the conditions.',
        ]);

        $paths = array_map(fn ($photo) => $photo->store("refunds/{$this->context->id()}", 'local'), $request->file('photos', []));
        try {
            $this->refunds->ask($this->context->current(), $order, $data['quantities'], $data['reason'], $data['details'] ?? null, $paths);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }

        return $this->state($order);
    }

    public function destroy(Request $request, int $order, int $refund): JsonResponse
    {
        $order = $this->order($request, $order);
        $this->refunds->withdraw(RefundRequest::query()->where('sales_order_id', $order->id)->findOrFail($refund));

        return $this->state($order);
    }

    private function order(Request $request, int $id): SalesOrder
    {
        return SalesOrder::query()->forCurrentCompany()->where('customer_id', $this->profile($request)->customer_id)->findOrFail($id);
    }

    private function state(SalesOrder $order): JsonResponse
    {
        return response()->json([
            'items' => Refunds::policy($this->context->current()) ? Refunds::goods($order)->map(fn (array $g, int $id) => [
                'id' => $id, 'name' => $g['line']->description, 'unit' => $g['line']->unit_name, 'left' => $g['left'], 'each' => round($g['each'], 4),
                // Whether they may simply change their mind, and until when.
                'changeOfMind' => Refunds::mayChangeMind($g), 'until' => $g['until']?->toDateString(),
            ])->values() : [],
            'requests' => RefundRequest::query()->where('sales_order_id', $order->id)->with('lines.invoiceLine')->latest('id')->get()->map(fn (RefundRequest $r) => [
                'id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'label' => self::LABELS[$r->status], 'reason' => $r->reasonLabel(), 'date' => $r->created_at->toDateString(),
                'details' => $r->details, 'note' => $r->staff_note, 'credited' => (float) $r->credited, 'paidBack' => (float) $r->paid_back, 'method' => $r->method === 'credit' ? 'credit on your account' : mb_strtolower((string) $r->methodLabel()),
                'items' => $r->lines->map(fn ($l) => ['id' => $l->id, 'name' => $l->invoiceLine->description, 'quantity' => (float) $l->quantity])->values(),
            ]),
        ]);
    }
}
