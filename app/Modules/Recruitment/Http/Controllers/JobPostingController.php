<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Branch;
use App\Modules\Recruitment\Http\Requests\JobPostingRequest;
use App\Modules\Recruitment\Models\JobPosting;
use App\Modules\Recruitment\Models\JobTemplate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class JobPostingController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('recruitment.view'), 403);

        $jobs = JobPosting::query()->with('branch:id,name')
            ->withCount([
                'applications',
                'applications as new_count' => fn ($q) => $q->where('stage', 'applied'),
                'applications as shortlisted_count' => fn ($q) => $q->whereIn('stage', ['shortlisted', 'interview', 'offer']),
            ])
            ->when($request->query('status') && array_key_exists($request->query('status'), JobPosting::STATUSES), fn ($q) => $q->where('status', $request->query('status')))
            ->latest('id')->paginate(20)->withQueryString();

        return view('recruitment.jobs.index', [
            'jobs' => $jobs, 'status' => $request->query('status'),
            'careerUrl' => route('careers.index', $this->context->current()->code),
            'canCreate' => $request->user()->can('recruitment.create'), 'canUpdate' => $request->user()->can('recruitment.update'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('recruitment.create'), 403);
        $job = new JobPosting(['employment_type' => 'tetap', 'screening_mode' => RecruitmentSetting::current()->default_mode, 'cv_required' => true, 'questions' => [], 'must_have' => [], 'nice_to_have' => []]);

        if ($request->filled('template') && ($template = JobTemplate::query()->find($request->integer('template')))) {
            $job->fill(array_intersect_key($template->payload, array_flip(['employment_type', 'description', 'requirements', 'screening_mode', 'cv_required', 'questions', 'must_have', 'nice_to_have'])));
            $job->title = '';
        }

        return view('recruitment.jobs.form', $this->formData($job));
    }

    public function store(JobPostingRequest $request): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.create'), 403);
        $data = $request->validated();

        $job = new JobPosting($data + ['slug' => JobPosting::makeSlug($data['title']), 'status' => 'draft']);
        $job->created_by = $request->user()->getKey();
        $job->save();

        return redirect()->route('recruitment.jobs.edit', $job)->with('status', 'Lowongan disimpan sebagai draf. Buka lowongan agar tampil di halaman karier.');
    }

    public function edit(Request $request, JobPosting $job): View
    {
        abort_unless($request->user()->can('recruitment.view'), 403);

        return view('recruitment.jobs.form', array_merge($this->formData($job), ['canUpdate' => $request->user()->can('recruitment.update')]));
    }

    public function update(JobPostingRequest $request, JobPosting $job): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.update'), 403);
        $job->update($request->validated());

        return back()->with('status', 'Lowongan diperbarui.');
    }

    public function status(Request $request, JobPosting $job): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.update'), 403);
        $status = $request->validate(['status' => ['required', 'in:open,closed,draft']])['status'];

        if ($status === 'open' && $job->closes_on?->isPast() && ! $job->closes_on->isToday()) {
            return back()->withErrors(['status' => 'Tanggal penutupan sudah lewat. Ubah tanggalnya dulu.']);
        }

        $job->forceFill(['status' => $status, 'published_at' => $status === 'open' ? ($job->published_at ?? now()) : $job->published_at])->save();

        return back()->with('status', ['open' => 'Lowongan dibuka dan tampil di halaman karier.', 'closed' => 'Lowongan ditutup.', 'draft' => 'Lowongan dikembalikan ke draf.'][$status]);
    }

    public function saveTemplate(Request $request, JobPosting $job): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.create'), 403);
        $name = $request->validate(['template_name' => ['required', 'string', 'max:120']], ['template_name.required' => 'Beri nama template.'])['template_name'];

        JobTemplate::query()->create(['name' => $name, 'payload' => $job->only(['employment_type', 'description', 'requirements', 'screening_mode', 'cv_required', 'questions', 'must_have', 'nice_to_have'])]);

        return back()->with('status', 'Template "'.$name.'" disimpan.');
    }

    public function destroy(Request $request, JobPosting $job): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.delete'), 403);

        if ($job->applications()->exists()) {
            return back()->withErrors(['job' => 'Lowongan ini sudah punya pelamar. Tutup saja agar datanya tetap tersimpan.']);
        }

        $job->delete();

        return redirect()->route('recruitment.jobs.index')->with('status', 'Lowongan dihapus.');
    }

    /** @return array<string, mixed> */
    private function formData(JobPosting $job): array
    {
        return [
            'job' => $job,
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
            'templates' => JobTemplate::query()->orderBy('name')->get(['id', 'name']),
            'canUpdate' => true,
        ];
    }
}
