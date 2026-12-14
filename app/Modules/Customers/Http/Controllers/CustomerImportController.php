<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Actions\ImportCustomers;
use App\Modules\Customers\Actions\ResolveDuplicate;
use App\Modules\Customers\Models\DuplicateCandidate;
use App\Modules\Customers\Models\ImportBatch;
use App\Modules\Customers\Support\SpreadsheetReader;
use App\Modules\Organization\Models\Branch;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class CustomerImportController extends Controller
{
    public function create(Request $request): View
    {
        $this->authorizeAbility($request, 'imports.create');

        return view('customers.import.create', [
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(),
            'columns' => SpreadsheetReader::COLUMNS,
            'maxRows' => SpreadsheetReader::MAX_ROWS,
            'recent' => ImportBatch::query()->with('user:id,name')->latest('id')->limit(5)->get(),
        ]);
    }

    /**
     * Template Excel: baris pertama harus header kolom (tanpa kop) karena dibaca langsung oleh importer.
     */
    public function template(Request $request): BinaryFileResponse
    {
        $this->authorizeAbility($request, 'imports.create');

        $path = tempnam(sys_get_temp_dir(), 'tpl');
        $writer = new XlsxWriter(new XlsxOptions);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Customer');
        $writer->addRow(Row::fromValuesWithStyle(SpreadsheetReader::COLUMNS, new Style(fontBold: true, fontColor: 'FFFFFF', backgroundColor: '0A3B1E')));
        $writer->addRow(Row::fromValues(['PT Contoh Niaga Sejahtera', 'perusahaan', '', 'Manufaktur', 'Jakarta', 'Jl. Contoh No. 1', 'B', 'Budi Santoso', 'Logistics Manager', '081234567890', '081234567890', 'budi@contoh.co.id']));
        $writer->close();

        return response()->download($path, 'template-import-customer.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    public function store(Request $request, SpreadsheetReader $reader, ImportCustomers $import): RedirectResponse
    {
        $this->authorizeAbility($request, 'imports.create');

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:xlsx,csv,txt'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('company_id', app(CompanyContext::class)->id())],
            'create_leads' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Pilih file yang akan diimpor.',
            'file.mimes' => 'Format file harus .xlsx atau .csv.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ]);

        try {
            $rows = $reader->read($request->file('file'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        } catch (Throwable) {
            return back()->withErrors(['file' => 'File tidak bisa dibaca. Pastikan formatnya .xlsx atau .csv yang valid.']);
        }

        if ($rows === []) {
            return back()->withErrors(['file' => 'File tidak berisi baris data.']);
        }

        $batch = $import->handle(
            $request->user(),
            $rows,
            $request->file('file')->getClientOriginalName(),
            isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            $request->boolean('create_leads', true),
        );

        return redirect()->route('customers.import.show', $batch);
    }

    public function show(Request $request, ImportBatch $batch): View
    {
        $this->authorizeAbility($request, 'imports.view');

        $batch->load(['user:id,name', 'candidates' => fn ($q) => $q->with(['customer.owner:id,name', 'customer.primaryContact'])->orderBy('id')]);

        return view('customers.import.show', [
            'batch' => $batch,
            'canResolve' => $request->user()->can('imports.approve'),
        ]);
    }

    public function resolve(Request $request, DuplicateCandidate $candidate, ResolveDuplicate $resolver): RedirectResponse
    {
        $this->authorizeAbility($request, 'imports.approve');

        $validated = $request->validate([
            'decision' => ['required', Rule::in(ResolveDuplicate::DECISIONS)],
        ]);

        $resolver->handle($candidate, $validated['decision'], $request->user());

        return redirect()->to(route('customers.import.show', $candidate->import_batch_id).'#duplikat')
            ->with('status', 'Keputusan disimpan.');
    }

    private function authorizeAbility(Request $request, string $ability): void
    {
        abort_unless($request->user()->can($ability), 403);
    }
}
