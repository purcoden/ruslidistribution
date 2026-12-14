<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Analytics\Support\Metrics;
use App\Modules\Analytics\Support\Period;
use App\Modules\Organization\Support\Access;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Support\LeadAssigner;
use App\Modules\Tasks\Models\Interaction;
use App\Modules\Tasks\Models\Task;
use App\Support\CompanyContext;
use Illuminate\Http\Request;
use App\Support\Export\XlsxExport;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Laporan unduhan Excel (.xlsx) berkop, selalu dibatasi cakupan pengguna dan perusahaan aktif.
 */
class ReportController extends Controller
{
    private const REPORTS = [
        'pipeline' => 'Pipeline & deal',
        'activity' => 'Aktivitas per sales',
        'sources' => 'Performa sumber lead',
    ];

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('reports.view'), 403);

        $period = Period::month();

        return view('reports.index', [
            'reports' => self::REPORTS,
            'from' => $period->from->format('Y-m-d'),
            'to' => now()->format('Y-m-d'),
            'canExport' => $request->user()->can('reports.export'),
        ]);
    }

    public function export(Request $request, string $report, Access $access, Metrics $metrics, LeadAssigner $assigner): BinaryFileResponse
    {
        abort_unless($request->user()->can('reports.export') && isset(self::REPORTS[$report]), 403);

        $filters = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d']]);
        $period = Period::range($filters['from'], $filters['to']);
        $user = $request->user();
        $name = 'laporan-'.$report.'-'.$period->from->format('Ymd').'-'.$period->to->format('Ymd').'.xlsx';
        $title = 'Laporan '.self::REPORTS[$report];
        $lines = ['Periode '.$period->from->format('d/m/Y').' s.d. '.$period->to->format('d/m/Y')];

        return match ($report) {
            'pipeline' => $this->pipeline($user, $access, $period, $name, $title, $lines),
            'activity' => $this->activity($user, $access, $metrics, $assigner, $period, $name, $title, $lines),
            'sources' => XlsxExport::table($name, $title, $lines, ['Sumber', 'Lead', 'Won', 'Lost', 'Win rate %', 'Omzet (Rp)'],
                $metrics->sources($user, $period)->map(fn ($s) => [$s['name'], $s['leads'], $s['won'], $s['lost'], $s['win_rate'], $s['revenue']])),
        };
    }

    private function pipeline(User $user, Access $access, Period $period, string $name, string $title, array $lines): BinaryFileResponse
    {
        $query = $access->scopeVisible(Opportunity::query(), $user)
            ->whereBetween('created_at', [$period->from, $period->to])
            ->with(['customer:id,name,deleted_at', 'owner:id,name', 'source:id,name', 'lostReason:id,name'])->orderBy('id');

        $context = app(CompanyContext::class);
        $companyId = $context->id();

        // Baris dibaca saat respons dialirkan; pasang ulang perusahaan aktif agar tidak bergantung pada urutan terminate().
        $rows = function () use ($query, $context, $companyId) {
            $previous = $context->id();
            $context->set($companyId);

            try {
                foreach ($query->lazyById(500) as $o) {
                    yield [$o->customer?->name, $o->title, $o->stage->label(), $o->owner?->name, $o->source?->name, $o->est_value_idr, $o->created_at->format('Y-m-d'), $o->closed_at?->format('Y-m-d'), $o->lostReason?->name];
                }
            } finally {
                $context->set($previous);
            }
        };

        return XlsxExport::table($name, $title, $lines, ['Customer', 'Judul', 'Tahap', 'Sales', 'Sumber', 'Nilai (Rp)', 'Dibuat', 'Ditutup', 'Alasan kalah'], $rows());
    }

    private function activity(User $user, Access $access, Metrics $metrics, LeadAssigner $assigner, Period $period, string $name, string $title, array $lines): BinaryFileResponse
    {
        $actual = $metrics->actualsByUser($user, $period);
        $interactions = $access->scopeVisible(Interaction::query(), $user, 'user_id')->whereBetween('occurred_at', [$period->from, $period->to])
            ->groupBy('user_id')->selectRaw('user_id, count(*) as n')->pluck('n', 'user_id');
        $tasksDone = $access->scopeVisible(Task::query(), $user, 'assignee_id')->whereNotNull('done_at')->whereBetween('done_at', [$period->from, $period->to])
            ->groupBy('assignee_id')->selectRaw('assignee_id, count(*) as n')->pluck('n', 'assignee_id');

        $rows = $assigner->candidates()->map(fn (User $s) => [
            $s->name,
            $actual[$s->id]['revenue'] ?? 0,
            $actual[$s->id]['new_customers'] ?? 0,
            $actual[$s->id]['visits'] ?? 0,
            $actual[$s->id]['quotations'] ?? 0,
            $interactions[$s->id] ?? 0,
            $tasksDone[$s->id] ?? 0,
        ]);

        return XlsxExport::table($name, $title, $lines, ['Sales', 'Omzet won (Rp)', 'Customer baru', 'Kunjungan selesai', 'Quotation terkirim', 'Interaksi', 'Task selesai'], $rows);
    }
}
