<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Support\DashboardData;
use App\Modules\Analytics\Support\Metrics;
use App\Modules\Analytics\Support\Period;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Support\LeadAssigner;
use App\Support\CompanyContext;
use App\Support\Enums\Role;
use App\Support\Enums\TargetMetric;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, CompanyContext $context, Access $access, Metrics $metrics, LeadAssigner $assigner): View|RedirectResponse
    {
        $user = $request->user();

        // Messenger murni (tanpa akses dashboard) langsung ke daftar tugasnya.
        if (! $user->can('dashboard.view') && $user->can('messenger.update')) {
            return redirect()->route('messenger.my');
        }

        // Staf IT murni (tanpa akses dashboard) langsung ke antrean tiket.
        if (! $user->can('dashboard.view') && $user->can('tickets.update')) {
            return redirect()->route('tickets.my');
        }

        // HRD murni (tanpa akses dashboard) langsung ke daftar pelamar.
        if (! $user->can('dashboard.view') && $user->can('recruitment.view')) {
            return redirect()->route('recruitment.applications.index');
        }

        $valid = $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'branch' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $context->id())->where('active', true)],
        ]);
        $period = Period::month($valid['month'] ?? null);
        $branchId = isset($valid['branch']) ? (int) $valid['branch'] : null;
        $access->filterBranch($branchId);
        $canSeeAnalytics = $user->can('dashboard.view');

        $data = [
            'roles' => $user->getRoleNames()->map(fn (string $name) => Role::labelFor($name)),
            'branchCount' => Branch::query()->where('active', true)->count(),
            'membership' => $user->membershipFor($context->id()),
            'period' => $period,
            'prev' => $period->from->subMonth()->format('Y-m'),
            'next' => $period->from->addMonth()->format('Y-m'),
            'showAnalytics' => $canSeeAnalytics,
            'branchId' => $branchId,
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'switchCompanies' => $user->companies()->wherePivot('active', true)->orderBy('companies.code')->get(['companies.id', 'companies.name']),
        ];

        if (! $canSeeAnalytics) {
            return view('dashboard', $data);
        }

        $summary = $metrics->summary($user, $period);
        $leaderboard = [];

        if ($access->levelFor($user) !== AccessLevel::Own) {
            $actual = $metrics->actualsByUser($user, $period);
            $targets = $metrics->targetsByUser($period->from);
            $leaderboard = $assigner->candidates()->map(fn ($s) => [
                'name' => $s->name,
                'revenue' => $actual[$s->id]['revenue'] ?? 0,
                'target' => $targets[$s->id]['revenue'] ?? 0,
                'visits' => $actual[$s->id]['visits'] ?? 0,
                'quotations' => $actual[$s->id]['quotations'] ?? 0,
            ])->sortByDesc('revenue')->values()->all();
        }

        $dash = app(DashboardData::class);

        return view('dashboard', $data + [
            'kpis' => $dash->kpis($user, $period),
            'visitsPerDay' => $dash->visitsPerDay($user),
            'stages' => $dash->stages($user),
            'campaigns' => $dash->campaigns($user),
            'approvals' => $dash->approvals($user),
            'integrity' => $dash->integrity($user),
            'companyComparison' => $dash->companyComparison($user, $period),
            'weekly' => $dash->weekly($user),
            'agenda' => $dash->agenda($user),
            'replies' => $dash->replies($user),
            'firstName' => explode(' ', trim($user->name))[0],
            'summary' => $summary,
            'trend' => $metrics->trend($user),
            'sources' => $metrics->sources($user, $period),
            'leaderboard' => $leaderboard,
            'metrics' => TargetMetric::cases(),
        ]);
    }
}
