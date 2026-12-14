<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Recruitment\Actions\ImportApplicants;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ImportController extends Controller
{
    public function create(Request $request): View
    {
        abort_unless($request->user()->can('recruitment.create'), 403);

        return view('recruitment.import', ['jobs' => JobPosting::query()->orderByDesc('id')->get(['id', 'title', 'status']), 'maxFiles' => ImportApplicants::MAX_FILES]);
    }

    public function store(Request $request, ImportApplicants $import): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.create'), 403);

        $data = $request->validate([
            'job_id' => ['required', 'integer'], 'source' => ['required', Rule::in(array_keys(Application::SOURCES))],
            'cvs' => ['nullable', 'array', 'max:'.ImportApplicants::MAX_FILES], 'cvs.*' => ['file', 'max:5120'],
            'csv' => ['nullable', 'file', 'mimes:csv,txt', 'max:2048'],
        ], ['job_id.required' => 'Pilih lowongan tujuan.', 'cvs.max' => 'Maksimal '.ImportApplicants::MAX_FILES.' CV per unggahan.', 'csv.mimes' => 'File harus berformat CSV.']);

        $job = JobPosting::query()->findOrFail($data['job_id']);

        if (! $request->hasFile('cvs') && ! $request->hasFile('csv')) {
            return back()->withInput()->withErrors(['cvs' => 'Pilih CV atau file CSV untuk diimpor.']);
        }

        $total = ['created' => 0, 'duplicates' => 0, 'failed' => []];

        foreach ([$request->hasFile('cvs') ? $import->cvs($job, $request->file('cvs'), $data['source'], $request->user()) : null,
            $request->hasFile('csv') ? $import->csv($job, $request->file('csv'), $data['source'], $request->user()) : null] as $result) {
            if ($result) {
                $total['created'] += $result['created'];
                $total['duplicates'] += $result['duplicates'];
                $total['failed'] = array_merge($total['failed'], $result['failed']);
            }
        }

        return redirect()->route('recruitment.import')->with('status', "{$total['created']} pelamar diimpor, {$total['duplicates']} duplikat dilewati".($total['failed'] ? ', '.count($total['failed']).' gagal.' : '.'))
            ->with('import_failed', $total['failed']);
    }
}
