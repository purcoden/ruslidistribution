<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Recruitment\Models\JobPosting;
use App\Modules\Recruitment\Support\RecommendationPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class RecommendationController extends Controller
{
    public function __invoke(Request $request, JobPosting $job, RecommendationPdf $pdf): Response
    {
        abort_unless($request->user()->can('recruitment.export'), 403);

        return response($pdf->render($job), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="rekomendasi-'.Str::limit(Str::slug($job->title), 60, '').'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
