<?php

namespace App\Modules\Visits\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Visits\Actions\DecideLocationCorrection;
use App\Modules\Visits\Actions\RequestLocationCorrection;
use App\Modules\Visits\Models\LocationCorrection;
use App\Modules\Visits\Support\VisitRuleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class LocationCorrectionController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', LocationCorrection::class);

        return view('visits.corrections', [
            'corrections' => LocationCorrection::query()->where('status', 'pending')
                ->with(['customer', 'requester:id,name'])->orderBy('id')->limit(100)->get(),
        ]);
    }

    public function store(Request $request, Customer $customer, Access $access, RequestLocationCorrection $requestAction, DecideLocationCorrection $decide): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('visits.create'), 403);
        Gate::authorize('view', $customer);

        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['lat.required' => 'Lokasi belum terbaca.', 'lng.required' => 'Lokasi belum terbaca.']);

        try {
            $correction = $requestAction->handle($customer, $user, (float) $data['lat'], (float) $data['lng'], $data['note'] ?? null);

            // Pihak yang berwenang menyetujui tidak perlu menunggu orang lain.
            $selfApprove = $user->can('visits.approve') && $access->levelFor($user) !== AccessLevel::Own && $access->canModify($user, $customer);

            if ($selfApprove) {
                $decide->handle($correction, $user, true);
            }
        } catch (VisitRuleException $e) {
            return back()->withErrors(['lat' => $e->getMessage()]);
        }

        return back()->with('status', $selfApprove ? 'Lokasi customer diperbarui.' : 'Pengajuan lokasi dikirim ke supervisor.');
    }

    public function update(Request $request, LocationCorrection $correction, DecideLocationCorrection $action): RedirectResponse
    {
        Gate::authorize('decide', $correction);

        $data = $request->validate(['decision' => ['required', 'in:approve,reject']]);

        try {
            $action->handle($correction, $request->user(), $data['decision'] === 'approve');
        } catch (VisitRuleException $e) {
            return back()->withErrors(['decision' => $e->getMessage()]);
        }

        return back()->with('status', $data['decision'] === 'approve' ? 'Lokasi customer diperbarui.' : 'Pengajuan ditolak.');
    }
}
