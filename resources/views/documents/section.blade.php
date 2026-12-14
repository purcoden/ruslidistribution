<section id="dokumen" class="rounded-xl border border-line bg-white p-5">
    <h2 class="mb-3 font-semibold">Dokumen</h2>
    <ul class="flex flex-col divide-y divide-line">
        @forelse ($documents as $doc)
            <li class="flex flex-wrap items-center gap-3 py-3 text-sm">
                <div class="min-w-0 flex-1">
                    <div class="font-medium">{{ $doc->title }} <span class="rounded bg-canvas px-2 py-0.5 text-xs font-normal">{{ $doc->categoryLabel() }}</span></div>
                    <div class="text-xs text-muted">{{ $doc->original_name }} · {{ number_format($doc->size / 1024, 0, ',', '.') }} KB · {{ $doc->uploader?->name }}
                        @if ($doc->expires_on) · <span @class(['font-semibold', 'text-red-700' => $doc->isExpired()])>{{ $doc->isExpired() ? 'kedaluwarsa' : 'berlaku s.d.' }} {{ $doc->expires_on->translatedFormat('j M Y') }}</span>@endif</div>
                </div>
                @if (in_array($doc->mime, ['application/pdf', 'image/jpeg', 'image/png']))<a href="{{ route('documents.download', [$doc, 'inline' => 1]) }}" target="_blank" rel="noopener" class="flex min-h-10 items-center rounded-lg border border-line px-3 text-xs font-medium">Lihat</a>@endif
                <a href="{{ route('documents.download', $doc) }}" class="flex min-h-10 items-center rounded-lg border border-line px-3 text-xs font-medium">Unduh</a>
                @if ($canDeleteDocument)
                    <form method="POST" action="{{ route('documents.destroy', $doc) }}" data-confirm-title="Hapus dokumen ini?" data-confirm-ok="Hapus" data-danger>@csrf @method('DELETE')<button class="min-h-10 rounded-lg border border-red-300 px-3 text-xs font-medium text-red-700">Hapus</button></form>
                @endif
            </li>
        @empty
            <li class="py-4 text-sm text-muted">Belum ada dokumen.</li>
        @endforelse
    </ul>

    @if ($canUploadDocument)
        <form method="POST" action="{{ route('documents.store', $customer) }}" enctype="multipart/form-data" class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-2">
            @csrf
            <x-select name="category" label="Jenis" required placeholder="Pilih jenis" :options="$documentCategories" />
            <x-field name="title" label="Judul (opsional)" />
            <x-field name="expires_on" label="Berlaku sampai (opsional)" type="date" />
            <div class="flex flex-col gap-1.5">
                <label for="file" class="text-sm font-medium">Berkas <span class="text-red-600" aria-hidden="true">*</span></label>
                <input id="file" name="file" type="file" required accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" class="text-sm file:mr-3 file:min-h-11 file:rounded-lg file:border file:border-line file:bg-white file:px-3">
                <p class="text-xs text-muted">PDF, JPG, PNG, DOCX, XLSX · maks. 10 MB.</p>
                @error('file')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Unggah</button></div>
        </form>
    @endif
</section>
