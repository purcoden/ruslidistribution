<?php

namespace App\Modules\Quotations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Quotations\Actions\DecideQuotation;
use App\Modules\Quotations\Actions\DecideQuotationApproval;
use App\Modules\Quotations\Actions\ReviseQuotation;
use App\Modules\Quotations\Actions\SendQuotation;
use App\Modules\Quotations\Actions\SendQuotationEmail;
use App\Modules\Quotations\Actions\SubmitQuotation;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Support\Enums\QuotationStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Perpindahan status quotation: ajukan, approval, kirim, keputusan customer.
 */
class QuotationWorkflowController extends Controller
{
    public function submit(Request $request, Quotation $quotation, SubmitQuotation $action): RedirectResponse
    {
        Gate::authorize('update', $quotation);

        return $this->run(fn () => $action->handle($quotation, $request->user()), function (Quotation $q): string {
            return $q->status === QuotationStatus::PendingApproval
                ? 'Margin di bawah batas, diajukan ke approval.'
                : 'Quotation disetujui otomatis dan siap dikirim.';
        });
    }

    public function approval(Request $request, Quotation $quotation, DecideQuotationApproval $action): RedirectResponse
    {
        Gate::authorize('approve', $quotation);

        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:255']]);

        return $this->run(
            fn () => $action->handle($quotation, $request->user(), $data['decision'] === 'approve', $data['note'] ?? null),
            fn () => $data['decision'] === 'approve' ? 'Quotation disetujui.' : 'Quotation dikembalikan ke draft.',
        );
    }

    public function send(Request $request, Quotation $quotation, SendQuotation $action): RedirectResponse
    {
        Gate::authorize('update', $quotation);

        return $this->run(fn () => $action->handle($quotation, $request->user()), fn () => 'Quotation ditandai terkirim. Task follow-up dibuat.');
    }

    public function decision(Request $request, Quotation $quotation, DecideQuotation $action): RedirectResponse
    {
        Gate::authorize('update', $quotation);

        $data = $request->validate(['decision' => ['required', 'in:accept,reject'], 'note' => ['nullable', 'string', 'max:255']]);

        return $this->run(
            fn () => $action->handle($quotation, $request->user(), $data['decision'] === 'accept', $data['note'] ?? null),
            fn () => $data['decision'] === 'accept' ? 'Quotation diterima customer.' : 'Quotation ditolak customer.',
        );
    }

    public function revise(Request $request, Quotation $quotation, ReviseQuotation $action): RedirectResponse
    {
        Gate::authorize('update', $quotation);

        try {
            $revision = $action->handle($quotation, $request->user());
        } catch (QuotationRuleException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return redirect()->route('quotations.show', $revision)->with('status', 'Revisi dibuat sebagai draft '.$revision->number.'.');
    }

    public function email(Request $request, Quotation $quotation, SendQuotationEmail $action): RedirectResponse
    {
        Gate::authorize('update', $quotation);

        $split = fn (?string $v) => array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $v) ?: [])));
        $request->merge(['to' => $split($request->input('to')), 'cc' => $split($request->input('cc'))]);

        $data = $request->validate([
            'to' => ['required', 'array', 'min:1', 'max:5'],
            'to.*' => ['email:rfc', 'max:255'],
            'cc' => ['nullable', 'array', 'max:5'],
            'cc.*' => ['email:rfc', 'max:255'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:5000'],
        ], [
            'to.required' => 'Isi email penerima.', 'to.min' => 'Isi email penerima.', 'to.*.email' => 'Format email penerima tidak valid.',
            'cc.*.email' => 'Format email CC tidak valid.', 'subject.required' => 'Isi subjek.', 'message.required' => 'Isi pesan.',
        ]);

        return $this->run(
            fn () => $action->handle($quotation, $request->user(), $data['to'], $data['cc'] ?? [], $data['subject'], $data['message']),
            fn () => 'Email dikirim ke '.implode(', ', $data['to']).'.',
        );
    }

    /**
     * @param  \Closure(): Quotation  $work
     * @param  \Closure(Quotation): string  $message
     */
    private function run(\Closure $work, \Closure $message): RedirectResponse
    {
        try {
            $quotation = $work();
        } catch (QuotationRuleException $e) {
            return back()->withErrors([$e->field ?? 'status' => $e->getMessage()]);
        }

        return back()->with('status', $message($quotation));
    }
}
