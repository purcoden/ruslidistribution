<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\OnlinePayment;
use App\Modules\Sales\Support\Gateways\GatewayException;
use App\Modules\Sales\Support\OnlinePayments;
use App\Modules\Store\Support\StaffGate;
use App\Support\CompanyContext;
use App\Support\QrCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Card payments at the counter through Square, for the POS and ANA Food's cashier screen. The sale is saved after the money is in. */
class CounterPaymentController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly OnlinePayments $payments, private readonly StaffGate $staff) {}

    public function store(Request $request): JsonResponse
    {
        $user = $this->staff->authorize($request, 'pos.create');
        $data = $request->validate(['kind' => ['required', Rule::in(['scan', 'terminal'])], 'amount' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:50000']], ['amount.min' => 'Card payments start at $1.']);
        try {
            return $this->answer($this->payments->counter($this->context->current(), $data['kind'], (float) $data['amount'], $user));
        } catch (GatewayException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function show(Request $request, string $token): JsonResponse
    {
        return $this->answer($this->payments->sync($this->find($request, $token)));
    }

    /** The cashier gave up waiting. The answer still says "paid" when the card went through just before. */
    public function destroy(Request $request, string $token): JsonResponse
    {
        return $this->answer($this->payments->close($this->find($request, $token)));
    }

    private function find(Request $request, string $token): OnlinePayment
    {
        $this->staff->authorize($request, 'pos.create');

        return OnlinePayment::query()->forCurrentCompany()->where('token', $token)->whereIn('kind', ['scan', 'terminal'])->firstOrFail();
    }

    private function answer(OnlinePayment $payment): JsonResponse
    {
        return response()->json([
            'token' => $payment->token, 'kind' => $payment->kind, 'status' => $payment->status, 'amount' => (float) $payment->amount, 'detail' => $payment->detail, 'test' => $payment->sandbox,
            'qr' => $payment->kind === 'scan' && $payment->status === 'pending' && $payment->url ? QrCode::dataUri($payment->url) : null,
        ]);
    }
}
