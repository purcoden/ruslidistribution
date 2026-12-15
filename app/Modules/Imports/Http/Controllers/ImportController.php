<?php

namespace App\Modules\Imports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Imports\Support\Importer;
use App\Modules\Imports\Support\Spreadsheet;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Upload a spreadsheet → preview with problems per row → import all rows or none. The uploaded file stays on
 * the private disk between the steps; the session only holds its token.
 */
class ImportController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function show(Request $request, string $type): View
    {
        $importer = $this->importer($request, $type);

        return view('imports.show', ['importer' => $importer]);
    }

    public function template(Request $request, string $type, string $format): BinaryFileResponse
    {
        $importer = $this->importer($request, $type);
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);

        return response()->download(Spreadsheet::template($importer->columns(), $importer->sheetName(), $format), "{$type}-template.{$format}")->deleteFileAfterSend();
    }

    public function upload(Request $request, string $type): RedirectResponse
    {
        $importer = $this->importer($request, $type);
        $request->validate(['file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv', 'mimes:xlsx,csv,txt']], [
            'file.required' => 'Choose the file to import.',
            'file.extensions' => 'Use the .xlsx or .csv template.',
            'file.mimes' => 'Use the .xlsx or .csv template.',
        ]);

        $file = $request->file('file');
        $token = (string) Str::uuid();
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs("imports/{$this->context->id()}", "{$token}.{$extension}", 'local');

        $request->session()->put("imports.{$token}", ['type' => $type, 'path' => $path, 'company_id' => $this->context->id(), 'name' => Str::limit($file->getClientOriginalName(), 80)]);

        return to_route('imports.preview', [$type, $token]);
    }

    public function preview(Request $request, string $type, string $token): View|RedirectResponse
    {
        $importer = $this->importer($request, $type);
        $upload = $this->uploaded($request, $type, $token);

        try {
            $rows = Spreadsheet::read(Storage::disk('local')->path($upload['path']), pathinfo($upload['path'], PATHINFO_EXTENSION), $importer->columns(), $importer->sheetName());
        } catch (\RuntimeException $e) {
            $this->forget($request, $token);

            return to_route('imports.show', $type)->withErrors(['file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            $this->forget($request, $token);

            return to_route('imports.show', $type)->withErrors(['file' => 'This file couldn’t be read. Save it as .xlsx or .csv from the template and try again.']);
        }

        $check = $importer->check($rows, $this->context->current(), $request->user());

        return view('imports.preview', ['importer' => $importer, 'check' => $check, 'rows' => count($rows), 'token' => $token, 'fileName' => $upload['name']]);
    }

    public function run(Request $request, string $type, string $token): RedirectResponse
    {
        $importer = $this->importer($request, $type);
        $upload = $this->uploaded($request, $type, $token);
        $company = $this->context->current();

        $rows = Spreadsheet::read(Storage::disk('local')->path($upload['path']), pathinfo($upload['path'], PATHINFO_EXTENSION), $importer->columns(), $importer->sheetName());
        $check = $importer->check($rows, $company, $request->user());
        if (! $check->ok() || $rows === []) {
            return to_route('imports.preview', [$type, $token]);
        }

        $count = DB::transaction(fn () => $importer->import($check, $company, $request->user()));
        $this->forget($request, $token);
        $label = Str::lower($importer->label());
        $this->logger->log(ActivityEvent::DataImported, "Imported {$count} {$label} from {$upload['name']}.");

        return to_route($importer->indexRoute())->with('status', "Imported {$count} {$label}.");
    }

    private function importer(Request $request, string $type): Importer
    {
        abort_unless(isset(Importer::TYPES[$type]), 404);
        $importer = Importer::make($type);
        abort_unless($request->user()->can('imports.create') && $request->user()->can($importer->permission()), 403);

        return $importer;
    }

    /**
     * @return array{type: string, path: string, company_id: int, name: string}
     */
    private function uploaded(Request $request, string $type, string $token): array
    {
        $upload = $request->session()->get("imports.{$token}");
        abort_unless(is_array($upload) && $upload['type'] === $type && $upload['company_id'] === $this->context->id() && Storage::disk('local')->exists($upload['path']), 404);

        return $upload;
    }

    private function forget(Request $request, string $token): void
    {
        $upload = $request->session()->pull("imports.{$token}");
        if (is_array($upload)) {
            Storage::disk('local')->delete($upload['path']);
        }
    }
}
