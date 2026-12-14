<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Console\Commands\PurgeRecruitmentData;
use App\Http\Controllers\Controller;
use App\Modules\Recruitment\Actions\MoveApplication;
use App\Modules\Recruitment\Actions\RecordDecision;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\ApplicationEvent;
use App\Modules\Recruitment\Models\JobPosting;
use App\Modules\Recruitment\Support\CandidateMessage;
use App\Modules\Recruitment\Support\RecruitmentRuleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('recruitment.view'), 403);

        $f = $request->validate([
            'job' => ['nullable', 'integer'], 'stage' => ['nullable', Rule::in(array_keys(Application::STAGES))],
            'source' => ['nullable', Rule::in(array_keys(Application::SOURCES))], 'q' => ['nullable', 'string', 'max:100'],
            'screening' => ['nullable', 'in:passed,failed,unreadable'],
        ]);

        $base = Application::query()
            ->when($f['job'] ?? null, fn ($q, $v) => $q->where('job_id', $v))
            ->when($f['source'] ?? null, fn ($q, $v) => $q->where('source', $v))
            ->when($f['screening'] ?? null, fn ($q, $v) => match ($v) {
                'passed' => $q->where('knockout_failed', false),
                'failed' => $q->where('knockout_failed', true),
                default => $q->whereHas('candidate', fn ($c) => $c->where('cv_unreadable', true)),
            })
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%'.addcslashes($v, '%_\\').'%';
                $q->whereHas('candidate', fn ($c) => $c->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone_e164', 'like', $like));
            });

        $counts = (clone $base)->selectRaw('stage, count(*) as n')->groupBy('stage')->pluck('n', 'stage');
        $applications = (clone $base)->when($f['stage'] ?? null, fn ($q, $v) => $q->where('stage', $v))
            ->with(['candidate:id,name,email,phone_e164,cv_unreadable,erased_at', 'job:id,title'])
            ->ranked()->paginate(25)->withQueryString();

        return view('recruitment.applications.index', [
            'applications' => $applications, 'counts' => $counts, 'filters' => $f + ['job' => null, 'stage' => null, 'source' => null, 'q' => null, 'screening' => null],
            'jobs' => JobPosting::query()->orderByDesc('id')->get(['id', 'title']),
            'canUpdate' => $request->user()->can('recruitment.update'), 'canExport' => $request->user()->can('recruitment.export'),
        ]);
    }

    public function show(Request $request, Application $application, CandidateMessage $messages): View
    {
        abort_unless($request->user()->can('recruitment.view'), 403);
        $application->load(['candidate', 'job', 'events.user:id,name']);

        return view('recruitment.applications.show', [
            'application' => $application, 'candidate' => $application->candidate, 'job' => $application->job,
            'others' => Application::query()->where('candidate_id', $application->candidate_id)->where('id', '!=', $application->getKey())->with('job:id,title')->get(),
            'wa' => ['invite' => $messages->whatsappUrl($application, 'invite'), 'reject' => $messages->whatsappUrl($application, 'reject')],
            'canUpdate' => $request->user()->can('recruitment.update'), 'canDelete' => $request->user()->can('recruitment.delete'),
        ]);
    }

    public function stage(Request $request, Application $application, MoveApplication $move): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.update'), 403);
        $data = $request->validate(['stage' => ['required', Rule::in(array_keys(Application::STAGES))], 'notify' => ['nullable', 'boolean']]);

        try {
            $sent = $move->handle($application, $data['stage'], $request->user(), $request->boolean('notify'));
        } catch (RecruitmentRuleException $e) {
            return back()->withErrors(['stage' => $e->getMessage()]);
        }

        return back()->with('status', 'Tahap diperbarui'.($sent ? ' dan pesan email terkirim.' : '.'));
    }

    public function bulk(Request $request, MoveApplication $move): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.update'), 403);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer'],
            'stage' => ['required', Rule::in(array_keys(Application::STAGES))], 'notify' => ['nullable', 'boolean'],
        ], ['ids.required' => 'Pilih minimal satu pelamar.', 'ids.min' => 'Pilih minimal satu pelamar.']);

        $moved = 0;
        $sent = 0;
        $skipped = 0;

        foreach (Application::query()->whereIn('id', $data['ids'])->get() as $application) {
            try {
                $move->handle($application, $data['stage'], $request->user(), $request->boolean('notify')) && $sent++;
                $application->wasChanged('stage') && $moved++;
            } catch (RecruitmentRuleException) {
                $skipped++;
            }
        }

        $message = "$moved pelamar dipindah ke ".Application::STAGES[$data['stage']].($sent ? ", $sent email terkirim" : '').($skipped ? ", $skipped dilewati (butuh keputusan management)" : '').'.';

        return back()->with('status', $message);
    }

    public function note(Request $request, Application $application): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.update'), 403);
        $note = $request->validate(['note' => ['required', 'string', 'max:2000']], ['note.required' => 'Tulis catatan.'])['note'];

        ApplicationEvent::query()->create(['application_id' => $application->getKey(), 'user_id' => $request->user()->getKey(), 'type' => 'note', 'note' => $note]);

        return back()->with('status', 'Catatan ditambahkan.');
    }

    public function decision(Request $request, Application $application, RecordDecision $record): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.update'), 403);
        $data = $request->validate([
            'decision' => ['required', Rule::in(array_keys(Application::DECISIONS))],
            'decision_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'decision_note' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], ['decision.required' => 'Pilih keputusan.', 'decision_on.required' => 'Isi tanggal keputusan.', 'decision_on.before_or_equal' => 'Tanggal keputusan tidak boleh di masa depan.', 'file.mimes' => 'Bukti harus PDF, JPG, atau PNG.', 'file.max' => 'Bukti maksimal 5 MB.']);

        try {
            $record->handle($application, $request->user(), $data['decision'], $data['decision_on'], $data['decision_note'] ?? null, $request->file('file'));
        } catch (RecruitmentRuleException $e) {
            return back()->withErrors([$e->field ?? 'decision' => $e->getMessage()]);
        }

        return back()->with('status', 'Keputusan management dicatat.');
    }

    public function cv(Request $request, Application $application): StreamedResponse
    {
        abort_unless($request->user()->can('recruitment.view'), 403);
        $c = $application->candidate()->firstOrFail();
        abort_unless($c->cv_path && Storage::disk('local')->exists($c->cv_path), 404);

        return Storage::disk('local')->response($c->cv_path, $c->cv_original_name ?: 'cv.pdf', ['X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline; filename="'.addslashes($c->cv_original_name ?: 'cv.pdf').'"']);
    }

    public function decisionFile(Request $request, Application $application): StreamedResponse
    {
        abort_unless($request->user()->can('recruitment.view'), 403);
        abort_unless($application->decision_file_path && Storage::disk('local')->exists($application->decision_file_path), 404);

        return Storage::disk('local')->download($application->decision_file_path, 'keputusan-'.$application->getKey().'.'.pathinfo($application->decision_file_path, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff']);
    }

    /** Permintaan hapus data dari kandidat: identitas, CV, dan jawaban dihapus; statistik tahap tetap. */
    public function erase(Request $request, Application $application): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.delete'), 403);
        PurgeRecruitmentData::erase($application->candidate()->firstOrFail());

        return redirect()->route('recruitment.applications.index')->with('status', 'Data kandidat dihapus.');
    }
}
