<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Company;
use App\Modules\Recruitment\Actions\ApplyToJob;
use App\Modules\Recruitment\Models\JobPosting;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Support\CvTextExtractor;
use App\Modules\Recruitment\Support\RecruitmentRuleException;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Halaman karier publik per perusahaan (tanpa login): /karier/{kode perusahaan}.
 * Konteks perusahaan diambil dari kode di URL, sehingga pool kandidat tiap perusahaan terpisah.
 */
class CareerController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function index(string $company): View
    {
        $co = $this->company($company);

        return $this->context->using($co, fn () => view('careers.index', [
            'company' => $co,
            'jobs' => JobPosting::query()->acceptingApplications()->with('branch:id,name')->orderByDesc('published_at')->get(),
        ]));
    }

    public function show(string $company, string $slug): View
    {
        $co = $this->company($company);

        return $this->context->using($co, function () use ($co, $slug) {
            $job = JobPosting::query()->where('slug', $slug)->where('status', '!=', 'draft')->firstOrFail();

            return view('careers.show', [
                'company' => $co, 'job' => $job, 'open' => $job->acceptsApplications(),
                'consent' => RecruitmentSetting::current()->consent(),
            ]);
        });
    }

    public function apply(Request $request, string $company, string $slug): RedirectResponse
    {
        $co = $this->company($company);

        return $this->context->using($co, function () use ($request, $co, $slug): RedirectResponse {
            $job = JobPosting::query()->where('slug', $slug)->firstOrFail();
            $back = redirect()->route('careers.show', [$co->code, $slug]);

            if (! $job->acceptsApplications()) {
                return $back->withErrors(['job' => 'Lowongan ini sudah ditutup.']);
            }

            // Jebakan bot: kolom tersembunyi harus kosong. Dibalas seolah berhasil agar bot tidak belajar.
            if (filled($request->input('website'))) {
                return $back->with('applied', true);
            }

            $data = $request->validate($this->rules($job), $this->messages());

            try {
                app(ApplyToJob::class)->handle($job, [
                    'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'],
                    'answers' => array_map(fn ($v) => is_string($v) ? trim($v) : $v, (array) ($data['answers'] ?? [])), 'consent' => true,
                ], $request->file('cv'), 'web');
            } catch (RecruitmentRuleException $e) {
                return $back->withInput()->withErrors([$e->field ?? 'job' => $e->getMessage()]);
            }

            return $back->with('applied', true);
        });
    }

    /** @return array<string, mixed> */
    private function rules(JobPosting $job): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:160'], 'email' => ['required', 'email:rfc', 'max:190'], 'phone' => ['required', 'string', 'max:30', 'regex:/^[\d\s+\-().]{8,}$/'],
            'cv' => [$job->cv_required ? 'required' : 'nullable', 'file', 'mimes:'.implode(',', CvTextExtractor::EXTENSIONS), 'max:5120'],
            'consent' => ['accepted'],
        ];

        foreach ((array) $job->questions as $q) {
            $key = 'answers.'.$q['key'];
            $rules[$key] = match ($q['type']) {
                'yes_no' => [$q['required'] ? 'required' : 'nullable', 'in:yes,no'],
                'number' => [$q['required'] ? 'required' : 'nullable', 'numeric', 'between:0,1000000000'],
                'choice' => [$q['required'] ? 'required' : 'nullable', Rule::in($q['options'] ?? [])],
                default => [$q['required'] ? 'required' : 'nullable', 'string', 'max:1500'],
            };
        }

        return $rules;
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'name.required' => 'Nama lengkap wajib diisi.', 'email.required' => 'Email wajib diisi.', 'email.email' => 'Format email tidak valid.',
            'phone.required' => 'Nomor HP/WhatsApp wajib diisi.', 'phone.regex' => 'Nomor HP tidak valid.',
            'cv.required' => 'Unggah CV Anda.', 'cv.mimes' => 'CV harus berformat PDF, DOC, atau DOCX.', 'cv.max' => 'Ukuran CV maksimal 5 MB.',
            'consent.accepted' => 'Anda perlu menyetujui pemrosesan data untuk melanjutkan.',
            'answers.*.required' => 'Pertanyaan ini wajib dijawab.', 'answers.*.in' => 'Jawaban tidak valid.', 'answers.*.numeric' => 'Isi dengan angka.',
        ];
    }

    private function company(string $code): Company
    {
        return Company::query()->where('code', mb_strtoupper($code))->firstOrFail();
    }
}
