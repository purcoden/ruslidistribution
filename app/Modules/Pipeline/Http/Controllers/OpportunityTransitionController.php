<?php

namespace App\Modules\Pipeline\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pipeline\Actions\TransitionOpportunity;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Support\PipelineRuleException;
use App\Support\Enums\OpportunityStage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OpportunityTransitionController extends Controller
{
    /**
     * Memindahkan tahap, dipakai oleh drag-and-drop (JSON) dan formulir biasa.
     */
    public function store(Request $request, Opportunity $opportunity, TransitionOpportunity $transition): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $opportunity);

        $validated = $request->validate([
            'stage' => ['required', Rule::enum(OpportunityStage::class)],
            'lost_reason_id' => ['nullable', 'integer'],
            'next_visit_at' => ['nullable', 'date'],
            'est_value_idr' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $transition->handle($opportunity, OpportunityStage::from($validated['stage']), $request->user(), $validated);
        } catch (PipelineRuleException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'field' => $e->field], 422);
            }

            return back()->withErrors([$e->field => $e->getMessage()])->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'stage' => $opportunity->stage->value, 'label' => $opportunity->stage->label()]);
        }

        return back()->with('status', 'Tahap dipindahkan ke '.$opportunity->stage->label().'.');
    }
}
