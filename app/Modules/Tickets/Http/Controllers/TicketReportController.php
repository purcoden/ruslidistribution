<?php

namespace App\Modules\Tickets\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Tickets\Actions\AssignTicket;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Support\Duration;
use App\Modules\Tickets\Support\ItTeam;
use App\Modules\Tickets\Support\TicketReport;
use App\Modules\Tickets\Support\TicketReportExport;
use App\Modules\Tickets\Support\TicketScope;
use App\Support\CompanyContext;
use App\Support\Export\ExportKop;
use App\Support\Export\PdfExport;
use App\Support\Export\Report;
use App\Support\Export\XlsxExport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Laporan tiket IT untuk Leader IT, HRD, GA, dan pimpinan. */
class TicketReportController extends Controller
{
    public function __construct(private readonly ItTeam $it, private readonly CompanyContext $context) {}

    public function index(Request $request, TicketScope $scope, TicketReport $report): View
    {
        [$from, $to, $filters, $company, $ids] = $this->params($request);
        $user = $request->user();

        $render = fn () => view('tickets.report', [
            'companies' => $this->companies($user), 'company' => $company, 'consolidated' => $company === null,
            'report' => $report->build($company === null ? $this->across($ids) : $scope->visible($user), $from, $to, $filters),
            'from' => $from, 'to' => $to, 'filters' => $filters,
            'staff' => app(AssignTicket::class)->candidates(),
            'branches' => $company === null ? collect() : Branch::query()->orderBy('name')->get(['id', 'name']),
            'categories' => Ticket::CATEGORIES, 'priorities' => Ticket::PRIORITIES, 'statuses' => Ticket::STATUSES,
            'duration' => fn (?int $s) => Duration::human($s),
        ]);

        return $this->inScope($company, $render);
    }

    public function export(Request $request, TicketScope $scope, TicketReport $report, TicketReportExport $export): BinaryFileResponse
    {
        [$from, $to, $filters, $company, $ids] = $this->params($request);

        return $this->inScope($company, fn () => XlsxExport::download(
            $this->document($request, $scope, $report, $export, $from, $to, $filters, $company, $ids), $this->filename($from, $to, 'xlsx', $company),
            $company === null ? $this->groupKop($ids, $request->user()) : null,
        ));
    }

    public function pdf(Request $request, TicketScope $scope, TicketReport $report, TicketReportExport $export): Response
    {
        [$from, $to, $filters, $company, $ids] = $this->params($request);

        return $this->inScope($company, fn () => PdfExport::download(
            $this->document($request, $scope, $report, $export, $from, $to, $filters, $company, $ids), $this->filename($from, $to, 'pdf', $company),
            $company === null ? $this->groupKop($ids, $request->user()) : null,
        ));
    }

    /**
     * Perusahaan yang laporannya boleh ditarik: seluruh grup untuk tim IT, selain itu perusahaan tempat
     * pengguna terdaftar. Laporan per perusahaan memakai kop dan logo perusahaan itu; laporan gabungan
     * ("Semua perusahaan") memakai kop Bina Group dengan logo semua perusahaan.
     *
     * @return Collection<int, Company>
     */
    private function companies(User $user)
    {
        return Company::query()->where('active', true)->whereIn('id', $this->it->scopeCompanyIds($user))->orderBy('code')->get(['id', 'code', 'name', 'legal_name', 'logo_path']);
    }

    /** Perusahaan tunggal: pasang konteksnya. Gabungan: tanpa konteks perusahaan. */
    private function inScope(?Company $company, \Closure $callback): mixed
    {
        return $company === null ? $this->context->unscoped($callback) : $this->context->using($company, $callback);
    }

    /**
     * @param  list<int>  $ids
     * @return Builder<Ticket>
     */
    private function across(array $ids)
    {
        return Ticket::withoutGlobalScopes()->whereIn('company_id', $ids);
    }

    /** @param list<int> $ids */
    private function groupKop(array $ids, User $user): ExportKop
    {
        return ExportKop::group(Company::query()->whereIn('id', $ids)->orderBy('code')->get(), $user);
    }

    private function filename(CarbonImmutable $from, CarbonImmutable $to, string $ext, ?Company $company = null): string
    {
        return 'laporan-tiket-it-'.($company === null ? 'semua-perusahaan-' : strtolower($company->code).'-').$from->format('Ymd').'-'.$to->format('Ymd').'.'.$ext;
    }

    /** @param array<string, mixed> $filters */
    private function document(Request $request, TicketScope $scope, TicketReport $report, TicketReportExport $export, CarbonImmutable $from, CarbonImmutable $to, array $filters, ?Company $company, array $ids): Report
    {
        $lines = array_values(array_filter([
            $company === null ? 'Perusahaan: semua ('.Company::query()->whereIn('id', $ids)->orderBy('code')->pluck('code')->join(', ').')' : null,
            $filters['assignee'] ? 'Staf IT: '.User::query()->whereKey($filters['assignee'])->value('name') : null,
            $filters['category'] ? 'Kategori: '.Ticket::CATEGORIES[$filters['category']] : null,
            $filters['priority'] ? 'Prioritas: '.Ticket::PRIORITIES[$filters['priority']] : null,
            $filters['status'] ? 'Status: '.Ticket::STATUSES[$filters['status']] : null,
            $filters['branch'] ? 'Cabang: '.Branch::query()->whereKey($filters['branch'])->value('name') : null,
        ]));

        return $export->build($report->build($company === null ? $this->across($ids) : $scope->visible($request->user()), $from, $to, $filters), $from, $to, $lines);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: array<string, mixed>, 3: ?Company, 4: list<int>} */
    private function params(Request $request): array
    {
        Gate::authorize('report', Ticket::class);

        $v = $request->validate([
            'company' => ['nullable', 'regex:/^(all|\\d+)$/'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'assignee' => ['nullable', 'integer'], 'branch' => ['nullable', 'integer'],
            'category' => ['nullable', Rule::in(array_keys(Ticket::CATEGORIES))], 'priority' => ['nullable', Rule::in(array_keys(Ticket::PRIORITIES))], 'status' => ['nullable', Rule::in(array_keys(Ticket::STATUSES))],
        ]);

        $allowed = $this->companies($request->user());
        $ids = $allowed->pluck('id')->map(fn ($id) => (int) $id)->all();

        // "all" = laporan gabungan seluruh perusahaan yang boleh dilihat (hanya bila lebih dari satu).
        if (($v['company'] ?? null) === 'all' && count($ids) > 1) {
            $company = null;
        } else {
            $company = filled($v['company'] ?? null) && $v['company'] !== 'all' ? $allowed->firstWhere('id', (int) $v['company']) : $this->context->current();
            abort_if($company === null, 403);
        }

        return [
            CarbonImmutable::parse($v['from'] ?? now()->startOfMonth()->toDateString()), CarbonImmutable::parse($v['to'] ?? now()->toDateString()),
            ['assignee' => $v['assignee'] ?? null, 'branch' => $v['branch'] ?? null, 'category' => $v['category'] ?? null, 'priority' => $v['priority'] ?? null, 'status' => $v['status'] ?? null],
            $company, $ids,
        ];
    }
}
