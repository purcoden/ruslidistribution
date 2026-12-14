<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Recruitment\Models\JobTemplate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecruitmentSettingController extends Controller
{
    public const RETENTION = [6 => '6 bulan', 12 => '12 bulan', 24 => '24 bulan', 36 => '36 bulan', 0 => 'Tanpa batas (tidak dihapus otomatis)'];

    public function edit(Request $request, CompanyContext $context): View
    {
        abort_unless($request->user()->can('recruitment.view'), 403);

        return view('recruitment.settings', [
            'settings' => RecruitmentSetting::current(), 'retentionOptions' => self::RETENTION,
            'templates' => JobTemplate::query()->orderBy('name')->get(['id', 'name']), 'careerUrl' => route('careers.index', $context->current()->code),
            'canUpdate' => $request->user()->can('recruitment.update'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.update'), 403);

        $data = $request->validate([
            'retention_months' => ['required', 'integer', 'in:'.implode(',', array_keys(self::RETENTION))],
            'default_mode' => ['required', 'in:off,rules'],
            'consent_text' => ['nullable', 'string', 'max:1500'], 'reject_template' => ['nullable', 'string', 'max:3000'], 'invite_template' => ['nullable', 'string', 'max:3000'],
        ]);

        RecruitmentSetting::current()->update(array_merge($data, ['retention_months' => $data['retention_months'] ?: null]));

        return back()->with('status', 'Pengaturan rekrutmen disimpan.');
    }

    public function destroyTemplate(Request $request, JobTemplate $template): RedirectResponse
    {
        abort_unless($request->user()->can('recruitment.update'), 403);
        $template->delete();

        return back()->with('status', 'Template dihapus.');
    }
}
