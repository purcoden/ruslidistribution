<?php

namespace App\Modules\Messenger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Messenger\Actions\AssignMessengerTask;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Messenger\Support\MessengerReport;
use App\Modules\Messenger\Support\MessengerReportExport;
use App\Modules\Messenger\Support\MessengerScope;
use App\Modules\Organization\Models\Branch;
use Carbon\CarbonImmutable;
use App\Support\Export\PdfExport;
use App\Support\Export\Report;
use App\Support\Export\XlsxExport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MessengerReportController extends Controller
{
    public function index(Request $request, MessengerScope $scope, MessengerReport $report): View
    {
        [$from, $to, $filters] = $this->params($request);

        return view('messenger.report', [
            'report' => $report->build($scope->visible($request->user()), $from, $to, $filters),
            'from' => $from, 'to' => $to, 'filters' => $filters,
            'messengers' => app(AssignMessengerTask::class)->candidates(),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
            'kinds' => MessengerTask::KINDS,
            'reportService' => $report,
        ]);
    }

    public function export(Request $request, MessengerScope $scope, MessengerReport $report, MessengerReportExport $export): BinaryFileResponse
    {
        [$from, $to, $filters] = $this->params($request);

        return XlsxExport::download($this->document($request, $scope, $report, $export, $from, $to, $filters), $this->filename($from, $to, 'xlsx'));
    }

    public function pdf(Request $request, MessengerScope $scope, MessengerReport $report, MessengerReportExport $export): Response
    {
        [$from, $to, $filters] = $this->params($request);

        return PdfExport::download($this->document($request, $scope, $report, $export, $from, $to, $filters), $this->filename($from, $to, 'pdf'));
    }

    private function filename(CarbonImmutable $from, CarbonImmutable $to, string $ext): string
    {
        return 'laporan-messenger-'.$from->format('Ymd').'-'.$to->format('Ymd').'.'.$ext;
    }

    /** @param array<string, mixed> $filters */
    private function document(Request $request, MessengerScope $scope, MessengerReport $report, MessengerReportExport $export, CarbonImmutable $from, CarbonImmutable $to, array $filters): Report
    {
        $lines = array_values(array_filter([
            $filters['assignee'] ? 'Messenger: '.User::query()->whereKey($filters['assignee'])->value('name') : null,
            $filters['branch'] ? 'Cabang: '.Branch::query()->whereKey($filters['branch'])->value('name') : null,
            $filters['kind'] ? 'Jenis: '.(MessengerTask::KINDS[$filters['kind']] ?? $filters['kind']) : null,
        ]));

        return $export->build($report->build($scope->visible($request->user()), $from, $to, $filters), $from, $to, $lines);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: array<string, mixed>} */
    private function params(Request $request): array
    {
        Gate::authorize('report', MessengerTask::class);

        $v = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'assignee' => ['nullable', 'integer'], 'branch' => ['nullable', 'integer'], 'kind' => ['nullable', 'in:document,bank,other'],
        ]);

        return [
            CarbonImmutable::parse($v['from'] ?? now()->startOfMonth()->toDateString()), CarbonImmutable::parse($v['to'] ?? now()->toDateString()),
            ['assignee' => $v['assignee'] ?? null, 'branch' => $v['branch'] ?? null, 'kind' => $v['kind'] ?? null],
        ];
    }
}
