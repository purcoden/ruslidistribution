<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Support\DocumentStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    private const INLINE = ['application/pdf', 'image/jpeg', 'image/png'];

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Document::class);

        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(array_keys(Document::CATEGORIES))],
            'expiry' => ['nullable', 'in:soon,expired'],
        ]);

        $documents = Document::query()
            ->whereHas('customer', fn ($c) => $c->visibleTo($request->user()))
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when(($f['expiry'] ?? null) === 'soon', fn ($q) => $q->expiringWithin(30)->where('expires_on', '>=', now()->toDateString()))
            ->when(($f['expiry'] ?? null) === 'expired', fn ($q) => $q->where('expires_on', '<', now()->toDateString()))
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%'.addcslashes($v, '%_\\').'%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)));
            })
            ->with(['customer:id,name,deleted_at', 'uploader:id,name'])
            ->latest('id')->paginate(20)->withQueryString();

        return view('documents.index', ['documents' => $documents, 'filters' => $f + ['q' => null, 'category' => null, 'expiry' => null], 'categories' => Document::CATEGORIES]);
    }

    public function store(Request $request, Customer $customer, DocumentStore $store): RedirectResponse
    {
        abort_unless($request->user()->can('documents.create'), 403);
        Gate::authorize('view', $customer);

        $data = $request->validate([
            'file' => ['required', 'file'],
            'category' => ['required', Rule::in(array_keys(Document::CATEGORIES))],
            'title' => ['nullable', 'string', 'max:190'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
        ], ['file.required' => 'Pilih berkas.', 'category.required' => 'Pilih jenis dokumen.']);

        try {
            $store->store($request->file('file'), $customer, $request->user(), $data['category'], $data['title'] ?? null, isset($data['expires_on']) ? CarbonImmutable::parse($data['expires_on']) : null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return back()->with('status', 'Dokumen diunggah.');
    }

    public function download(Request $request, Document $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        $inline = $request->query('inline') === '1' && in_array($document->mime, self::INLINE, true);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->response($document->path, $document->original_name, [
            'Content-Type' => $document->mime,
            // Berkas unggahan tidak boleh menjalankan skrip di origin aplikasi ini.
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $inline ? 'inline' : 'attachment');
    }

    public function destroy(Document $document): RedirectResponse
    {
        Gate::authorize('delete', $document);

        $document->delete();

        return back()->with('status', 'Dokumen dihapus.');
    }
}
