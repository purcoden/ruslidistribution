<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Analytics\Models\Target;
use App\Modules\Analytics\Models\TargetPeriod;
use App\Modules\Analytics\Support\Metrics;
use App\Modules\Analytics\Support\Period;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\CompanyUser;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Support\LeadAssigner;
use App\Support\Enums\TargetMetric;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Target bulanan per sales dan pencapaiannya. Sales hanya melihat targetnya sendiri;
 * mengubah target butuh izin targets.update dan hanya untuk sales di cabang sendiri (kecuali Admin).
 */
class TargetController extends Controller
{
    public function index(Request $request, Access $access, Metrics $metrics, LeadAssigner $assigner): View
    {
        abort_unless($request->user()->can('targets.view'), 403);

        $valid = $request->validate(['month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'branch_id' => ['nullable', 'integer']]);
        $period = Period::month($valid['month'] ?? null);
        $user = $request->user();
        $own = $access->levelFor($user) === AccessLevel::Own;

        $branchId = $own ? null : ($valid['branch_id'] ?? null);
        $sales = $own ? collect([$user]) : $assigner->candidates($branchId);

        // Laju ideal: berapa persen target seharusnya sudah tercapai pada hari ini (bulan berjalan saja).
        $daysInMonth = $period->from->daysInMonth;
        $today = now()->isSameMonth($period->from) ? now()->day : ($period->from->isFuture() ? 0 : $daysInMonth);
        $pace = (int) round($today / $daysInMonth * 100);
        $actual = $metrics->actualsByUser($user, $period);
        $targets = $metrics->targetsByUser($period->from);

        // Pembanding bulan lalu dan target yang naik lebih dari 30% darinya.
        $prevActual = $metrics->actualsByUser($user, Period::month($period->from->subMonth()->format('Y-m')));
        $warnings = [];
        foreach ($sales as $s) {
            foreach (TargetMetric::cases() as $m) {
                $t = $targets[$s->getKey()][$m->value] ?? 0;
                $base = $prevActual[$s->getKey()][$m->value] ?? 0;

                if ($t > 0 && $base > 0 && $t > $base * 1.3) {
                    $warnings[] = ['who' => $s->name, 'metric' => $m->label(), 'text' => $m->format($t).' naik '.round(($t / $base - 1) * 100).'% dari realisasi bulan lalu ('.$m->format($base).').'];
                }
            }
        }

        $record = TargetPeriod::forMonth($period->from->toDateString());
        $canApprove = $user->can('targets.approve') && ! $own;
        $locked = $this->lockedFor($record, $canApprove);

        return view('targets.index', [
            'branches' => $own ? collect() : Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'branchId' => $branchId,
            'pace' => $pace,
            'today' => $today,
            'daysInMonth' => $daysInMonth,
            'nextMonth' => $period->from->addMonth()->format('Y-m'),
            'record' => $record,
            'canApprove' => $canApprove,
            'canSubmit' => $user->can('targets.update') && ! $own && in_array($record->status, ['draft', 'returned'], true),
            'locked' => $locked,
            'completeness' => $this->completeness($assigner->candidates(), $targets),
            'hideTargets' => $own && $record->status !== 'approved',
            'prevMonthLabel' => $period->from->subMonth()->translatedFormat('F'),
            'prevActual' => $prevActual,
            'warnings' => $warnings,
            'period' => $period,
            'prev' => $period->from->subMonth()->format('Y-m'),
            'next' => $period->from->addMonth()->format('Y-m'),
            'sales' => $sales,
            'actual' => $actual,
            'targets' => $own && $record->status !== 'approved' ? [] : $targets,
            'metrics' => TargetMetric::cases(),
            'editable' => $sales->mapWithKeys(fn (User $s) => [$s->getKey() => ! $locked && $this->canEdit($user, $s, $access)])->all(),
        ]);
    }

    public function update(Request $request, Access $access, LeadAssigner $assigner): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('targets.update') && $access->levelFor($user) !== AccessLevel::Own, 403);

        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'targets' => ['required', 'array'],
            'targets.*' => ['array'],
            'targets.*.*' => ['nullable', 'string', 'max:20'],
        ]);

        $month = Period::month($data['month'])->from->toDateString();

        if ($blocked = $this->blockedMessage($user, $month)) {
            return back()->withErrors(['month' => $blocked]);
        }

        $candidates = $assigner->candidates()->keyBy('id');
        $saved = 0;

        DB::transaction(function () use ($data, $month, $candidates, $user, $access, &$saved): void {
            foreach ($data['targets'] as $userId => $metrics) {
                $sales = $candidates[(int) $userId] ?? null;

                // Hanya sales di perusahaan ini yang boleh diubah, sesuai cabang penyetel.
                if (! $sales || ! $this->canEdit($user, $sales, $access)) {
                    continue;
                }

                foreach ($metrics as $metric => $raw) {
                    $enum = TargetMetric::tryFrom((string) $metric);
                    if (! $enum) {
                        continue;
                    }

                    $this->upsert($sales, $month, $enum, (int) preg_replace('/\D+/', '', (string) $raw));
                    $saved++;
                }
            }
        });

        return redirect()->route('targets.index', ['month' => $data['month']])->with('status', 'Target disimpan.');
    }

    /**
     * Salin target bulan lalu ke bulan ini untuk sales yang boleh Anda ubah. Yang sudah punya target dilewati
     * kecuali "timpa" dicentang.
     */
    public function copy(Request $request, Access $access, LeadAssigner $assigner): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('targets.update') && $access->levelFor($user) !== AccessLevel::Own, 403);

        $data = $request->validate(['month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'overwrite' => ['nullable', 'boolean']]);
        $period = Period::month($data['month']);
        $month = $period->from->toDateString();

        if ($blocked = $this->blockedMessage($user, $month)) {
            return back()->withErrors(['month' => $blocked]);
        }

        $source = Target::query()->whereDate('month', $period->from->subMonth()->toDateString())->get();

        if ($source->isEmpty()) {
            return back()->withErrors(['month' => 'Bulan sebelumnya belum punya target untuk disalin.']);
        }

        $candidates = $assigner->candidates()->keyBy('id');
        $copied = 0;

        DB::transaction(function () use ($source, $candidates, $user, $access, $month, $data, &$copied): void {
            foreach ($source as $t) {
                $sales = $candidates[$t->user_id] ?? null;

                if (! $sales || ! $this->canEdit($user, $sales, $access)) {
                    continue;
                }

                $exists = Target::query()->where('user_id', $sales->getKey())->whereDate('month', $month)->where('metric', $t->metric->value)->exists();

                if ($exists && empty($data['overwrite'])) {
                    continue;
                }

                $this->upsert($sales, $month, $t->metric, $t->value);
                $copied++;
            }
        });

        if ($copied === 0) {
            return back()->withErrors(['month' => 'Tidak ada target yang perlu disalin. Semua sales sudah punya target bulan ini.']);
        }

        return redirect()->route('targets.index', ['month' => $data['month']])->with('status', $copied.' target disalin dari '.$period->from->subMonth()->translatedFormat('F Y').'.');
    }

    /**
     * Bagi satu angka target perusahaan ke sales: rata, atau sebanding realisasi bulan lalu.
     * Sisa pembulatan masuk ke sales pertama sehingga jumlahnya tepat sama.
     */
    public function distribute(Request $request, Access $access, LeadAssigner $assigner, Metrics $metrics): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('targets.update') && $access->levelFor($user) !== AccessLevel::Own, 403);

        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'metric' => ['required', Rule::enum(TargetMetric::class)],
            'total' => ['required', 'string', 'max:20'],
            'mode' => ['required', 'in:even,actual'],
        ], ['total.required' => 'Isi total target yang akan dibagi.']);

        if ($blocked = $this->blockedMessage($user, Period::month($data['month'])->from->toDateString())) {
            return back()->withErrors(['month' => $blocked]);
        }

        $total = (int) preg_replace('/\D+/', '', $data['total']);

        if ($total < 1) {
            return back()->withInput()->withErrors(['total' => 'Total target harus lebih dari nol.']);
        }

        $period = Period::month($data['month']);
        $metric = TargetMetric::from($data['metric']);
        $pool = $assigner->candidates()->filter(fn (User $s) => $this->canEdit($user, $s, $access))->values();

        if ($pool->isEmpty()) {
            return back()->withErrors(['total' => 'Tidak ada sales yang bisa Anda beri target.']);
        }

        $previous = $metrics->actualsByUser($user, Period::month($period->from->subMonth()->format('Y-m')));
        $weights = $pool->map(fn (User $s) => $data['mode'] === 'actual' ? (int) ($previous[$s->getKey()][$metric->value] ?? 0) : 1);
        $sumWeights = $weights->sum();

        if ($sumWeights === 0) {
            $weights = $pool->map(fn () => 1);
            $sumWeights = $pool->count();
        }

        $shares = $weights->map(fn (int $w) => intdiv($total * $w, $sumWeights))->all();
        $shares[0] += $total - array_sum($shares);

        DB::transaction(function () use ($pool, $shares, $period, $metric): void {
            foreach ($pool as $i => $sales) {
                $this->upsert($sales, $period->from->toDateString(), $metric, $shares[$i]);
            }
        });

        return redirect()->route('targets.index', ['month' => $data['month']])->with('status', 'Target '.$metric->label().' dibagi ke '.$pool->count().' sales.');
    }

    public function submit(Request $request, Access $access, LeadAssigner $assigner, Metrics $metrics): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('targets.update') && $access->levelFor($user) !== AccessLevel::Own, 403);

        $data = $request->validate(['month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        $month = Period::month($data['month']);
        $record = TargetPeriod::forMonth($month->from->toDateString());

        if (! in_array($record->status, ['draft', 'returned'], true)) {
            return back()->withErrors(['month' => 'Target bulan ini sudah diajukan atau disetujui.']);
        }

        $missing = collect($this->completeness($assigner->candidates(), $metrics->targetsByUser($month->from)))->filter(fn ($c) => $c['filled'] < $c['total']);

        if ($missing->isNotEmpty()) {
            return back()->withErrors(['month' => 'Target belum lengkap: '.$missing->map(fn ($c) => $c['label'].' ('.$c['filled'].' dari '.$c['total'].' sales)')->join(', ').'.']);
        }

        $record->forceFill(['status' => 'submitted', 'submitted_by' => $user->getKey(), 'submitted_at' => now(), 'decided_by' => null, 'decided_at' => null, 'note' => null])->save();

        app(Notifier::class)->send(app(Notifier::class)->approvers('targets.approve'), 'target_approval', 'Target menunggu persetujuan', $month->from->translatedFormat('F Y').' diajukan oleh '.$user->name, '/targets?month='.$data['month'], $user->getKey());

        return redirect()->route('targets.index', ['month' => $data['month']])->with('status', 'Target diajukan untuk persetujuan.');
    }

    public function decide(Request $request, Access $access): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('targets.approve') && $access->levelFor($user) !== AccessLevel::Own, 403);

        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'decision' => ['required', 'in:approve,return'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($data['decision'] === 'return' && blank($data['note'] ?? null)) {
            return back()->withErrors(['note' => 'Tulis alasan mengembalikan target.']);
        }

        $month = Period::month($data['month']);
        $record = TargetPeriod::forMonth($month->from->toDateString());

        if ($record->status !== 'submitted') {
            return back()->withErrors(['month' => 'Tidak ada pengajuan target yang menunggu keputusan.']);
        }

        $approve = $data['decision'] === 'approve';
        $record->forceFill(['status' => $approve ? 'approved' : 'returned', 'decided_by' => $user->getKey(), 'decided_at' => now(), 'note' => $data['note'] ?? null])->save();

        app(Notifier::class)->send(User::query()->find($record->submitted_by), 'target_decision', $approve ? 'Target disetujui' : 'Target dikembalikan', $month->from->translatedFormat('F Y').($approve ? '' : ' — '.$data['note']), '/targets?month='.$data['month'], $user->getKey());

        return redirect()->route('targets.index', ['month' => $data['month']])->with('status', $approve ? 'Target disetujui dan dikunci.' : 'Target dikembalikan ke pengaju.');
    }

    private function lockedFor(TargetPeriod $record, bool $canApprove): bool
    {
        return in_array($record->status, ['submitted', 'approved'], true) && ! $canApprove;
    }

    private function blockedMessage(User $user, string $month): ?string
    {
        $record = TargetPeriod::forMonth($month);
        $canApprove = $user->can('targets.approve');

        if (! $this->lockedFor($record, $canApprove)) {
            return null;
        }

        return $record->status === 'approved'
            ? 'Target bulan ini sudah disetujui dan terkunci. Perubahan hanya oleh Manager.'
            : 'Target bulan ini sedang menunggu persetujuan dan tidak bisa diubah.';
    }

    /**
     * Kelengkapan: tiap jenis target harus terisi untuk seluruh sales sebelum diajukan.
     *
     * @param  Collection<int, User>  $sales
     * @param  array<int, array<string, int>>  $targets
     * @return list<array{label: string, filled: int, total: int}>
     */
    private function completeness($sales, array $targets): array
    {
        return array_map(fn (TargetMetric $m) => [
            'label' => $m->label(),
            'filled' => $sales->filter(fn (User $s) => ($targets[$s->getKey()][$m->value] ?? 0) > 0)->count(),
            'total' => $sales->count(),
        ], TargetMetric::cases());
    }

    private function upsert(User $sales, string $month, TargetMetric $metric, int $value): void
    {
        $existing = Target::query()->where('user_id', $sales->getKey())->whereDate('month', $month)->where('metric', $metric->value)->first();

        if ($value <= 0) {
            $existing?->delete();
        } elseif ($existing) {
            $existing->forceFill(['value' => $value])->save();
        } else {
            (new Target(['user_id' => $sales->getKey(), 'month' => $month, 'metric' => $metric->value, 'value' => $value]))->save();
        }
    }

    private function canEdit(User $editor, User $sales, Access $access): bool
    {
        if (! $editor->can('targets.update')) {
            return false;
        }

        return match ($access->levelFor($editor)) {
            AccessLevel::All => true,
            AccessLevel::Own => false,
            AccessLevel::Branch => $this->sameBranch($access->membership($editor)?->branch_id, $sales),
        };
    }

    private function sameBranch(?int $editorBranch, User $sales): bool
    {
        if ($editorBranch === null) {
            return true;
        }

        $salesBranch = CompanyUser::query()->forActiveCompany()->where('user_id', $sales->getKey())->value('branch_id');

        return (int) $salesBranch === (int) $editorBranch;
    }
}
