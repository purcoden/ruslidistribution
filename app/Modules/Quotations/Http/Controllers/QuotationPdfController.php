<?php

namespace App\Modules\Quotations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationPdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class QuotationPdfController extends Controller
{
    public function show(Quotation $quotation, QuotationPdf $pdf): Response
    {
        Gate::authorize('download', $quotation);

        return response($pdf->render($quotation), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($quotation).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
