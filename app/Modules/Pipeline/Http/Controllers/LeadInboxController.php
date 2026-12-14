<?php

namespace App\Modules\Pipeline\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pipeline\Actions\AssignLead;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Support\LeadAssigner;
use App\Modules\Pipeline\Support\PipelineRuleException;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LeadInboxController extends Controller
{
    public function index(Request $request, LeadAssigner $assigner): View
    {
        abort_unless($request->user()->can('lead_inbox.view'), 403);

        $leads = $this->leads();
        $pool = $assigner->pool();
        $suggestions = $this->suggestions($leads, $assigner, $pool);
        $slaHours = (int) config('crm.pipeline.lead_sla_hours', 4);

        $notes = [];
        foreach ($leads as $lead) {
            $pick = $suggestions[$lead->id] ?? null;

            if ($pick) {
                $sameBranch = $lead->branch_id !== null && (int) ($pool['branches'][$pick->getKey()] ?? 0) === (int) $lead->branch_id;
                $notes[$lead->id] = ($sameBranch ? 'cabang sama' : 'lintas cabang').', beban '.($pool['load'][$pick->getKey()] ?? 0);
            }
        }

        $bySource = $leads->groupBy(fn (Opportunity $o) => $o->source?->name ?? 'Tanpa sumber')->map->count()->sortDesc();

        return view('leads.inbox', [
            'suggestionNotes' => $notes,
            'bySource' => $bySource,
            'leads' => $leads,
            'candidates' => $pool['users']->values(),
            'suggestions' => $suggestions,
            'workload' => $pool['load'],
            'slaHours' => $slaHours,
            'canAssign' => $request->user()->can('lead_inbox.update') && Gate::allows('assign', new Opportunity),
            'lateCount' => $leads->filter(fn (Opportunity $o) => $o->created_at->lt(now()->subHours($slaHours)))->count(),
        ]);
    }

    public function assign(Request $request, Opportunity $opportunity, AssignLead $assign): RedirectResponse
    {
        Gate::authorize('assign', $opportunity);

        $validated = $request->validate([
            'owner_id' => ['required', Rule::exists('company_users', 'user_id')->where('company_id', app(CompanyContext::class)->id())->where('active', true)],
        ], ['owner_id.required' => 'Pilih sales yang akan ditugaskan.']);

        try {
            $assign->handle($opportunity, User::query()->findOrFail($validated['owner_id']));
        } catch (PipelineRuleException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return back()->with('status', 'Lead ditugaskan.');
    }

    public function assignAll(Request $request, LeadAssigner $assigner, AssignLead $assign): RedirectResponse
    {
        Gate::authorize('assign', new Opportunity);

        $leads = $this->leads();
        $suggestions = $this->suggestions($leads, $assigner, $assigner->pool());
        $done = 0;

        DB::transaction(function () use ($leads, $suggestions, $assign, &$done): void {
            foreach ($leads as $lead) {
                $user = $suggestions[$lead->getKey()] ?? null;

                if ($user !== null) {
                    $assign->handle($lead, $user);
                    $done++;
                }
            }
        });

        $skipped = $leads->count() - $done;

        return back()->with('status', $done.' lead ditugaskan sesuai aturan.'.($skipped > 0 ? " {$skipped} lead dilewati karena belum ada sales yang cocok." : ''));
    }

    /**
     * @return Collection<int, Opportunity>
     */
    private function leads(): Collection
    {
        return Opportunity::query()->unassigned()
            ->with(['customer:id,name,tier,city,deleted_at', 'customer.primaryContact', 'branch', 'source'])
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Saran per lead. Beban dihitung bertahap supaya satu sales tidak mendapat semua lead sekaligus.
     *
     * @param  Collection<int, Opportunity>  $leads
     * @param  array{users: Collection<int, User>, branches: array<int, ?int>, load: array<int, int>}  $pool
     * @return array<int, ?User>
     */
    private function suggestions(Collection $leads, LeadAssigner $assigner, array $pool): array
    {
        $reserved = [];
        $result = [];

        foreach ($leads as $lead) {
            $user = $assigner->pick($lead, $pool, $reserved);
            $result[$lead->getKey()] = $user;

            if ($user !== null) {
                $reserved[$user->getKey()] = ($reserved[$user->getKey()] ?? 0) + 1;
            }
        }

        return $result;
    }
}
