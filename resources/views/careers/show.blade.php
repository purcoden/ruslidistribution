@extends('layouts.public')

@section('title', $job->title)

@section('content')
<a href="{{ route('careers.index', $company->code) }}" class="text-sm text-muted underline">← Semua lowongan</a>
<h1 class="mt-2 text-2xl font-bold tracking-tight">{{ $job->title }}</h1>
<p class="mt-1 text-sm text-muted">{{ \App\Modules\Recruitment\Models\JobPosting::TYPES[$job->employment_type] ?? '' }}@if ($job->location) · {{ $job->location }}@endif @if ($job->closes_on) · Ditutup {{ $job->closes_on->translatedFormat('j F Y') }}@endif</p>

@if (session('applied'))
    <div role="status" class="mt-5 rounded-xl border border-brand-100 bg-brand-50 p-5 text-brand-700"><strong>Lamaran Anda sudah kami terima.</strong> Terima kasih. Tim HRD akan menghubungi Anda bila profil Anda sesuai dengan kebutuhan kami.</div>
@endif

@if ($job->description || $job->requirements)
    <div class="mt-6 grid gap-5 rounded-xl border border-line bg-white p-5 text-sm">
        @if ($job->description)<section><h2 class="mb-1 font-semibold">Deskripsi pekerjaan</h2><p class="whitespace-pre-line text-muted">{{ $job->description }}</p></section>@endif
        @if ($job->requirements)<section><h2 class="mb-1 font-semibold">Kualifikasi</h2><p class="whitespace-pre-line text-muted">{{ $job->requirements }}</p></section>@endif
    </div>
@endif

@if (! $open)
    <div class="mt-6 rounded-xl border border-line bg-white p-5 text-center text-muted">Lowongan ini sudah ditutup.</div>
@elseif (! session('applied'))
    <form method="POST" action="{{ route('careers.apply', [$company->code, $job->slug]) }}" enctype="multipart/form-data" class="mt-6 flex flex-col gap-4 rounded-xl border border-line bg-white p-5">
        @csrf
        <h2 class="text-lg font-semibold">Lamar posisi ini</h2>
        @error('job')<p class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror

        <x-field name="name" label="Nama lengkap" required autocomplete="name" maxlength="160" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="email" label="Email" type="email" required autocomplete="email" maxlength="190" />
            <x-field name="phone" label="Nomor HP / WhatsApp" required inputmode="tel" autocomplete="tel" maxlength="30" placeholder="0812xxxxxxx" />
        </div>

        @foreach ((array) $job->questions as $q)
            @php($name = 'answers['.$q['key'].']')
            @php($old = old('answers.'.$q['key']))
            <div class="flex flex-col gap-1.5">
                <label for="a-{{ $q['key'] }}" class="text-sm font-medium">{{ $q['label'] }}@if ($q['required'])<span class="text-red-600" aria-hidden="true"> *</span>@endif</label>
                @if ($q['type'] === 'yes_no')
                    <select id="a-{{ $q['key'] }}" name="{{ $name }}" @required($q['required']) class="h-11 rounded-lg border border-line bg-white px-3"><option value="">Pilih</option><option value="yes" @selected($old === 'yes')>Ya</option><option value="no" @selected($old === 'no')>Tidak</option></select>
                @elseif ($q['type'] === 'choice')
                    <select id="a-{{ $q['key'] }}" name="{{ $name }}" @required($q['required']) class="h-11 rounded-lg border border-line bg-white px-3"><option value="">Pilih</option>@foreach ($q['options'] ?? [] as $opt)<option value="{{ $opt }}" @selected($old === $opt)>{{ $opt }}</option>@endforeach</select>
                @elseif ($q['type'] === 'number')
                    <input id="a-{{ $q['key'] }}" name="{{ $name }}" value="{{ $old }}" inputmode="decimal" @required($q['required']) class="h-11 rounded-lg border border-line px-3">
                @else
                    <textarea id="a-{{ $q['key'] }}" name="{{ $name }}" rows="3" maxlength="1500" @required($q['required']) class="rounded-lg border border-line px-3 py-2">{{ $old }}</textarea>
                @endif
                @error('answers.'.$q['key'])<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
            </div>
        @endforeach

        <div class="flex flex-col gap-1.5">
            <label for="cv" class="text-sm font-medium">CV{{ $job->cv_required ? '' : ' (opsional)' }}@if ($job->cv_required)<span class="text-red-600" aria-hidden="true"> *</span>@endif</label>
            <input id="cv" name="cv" type="file" accept=".pdf,.doc,.docx" @required($job->cv_required) class="text-sm file:mr-3 file:min-h-11 file:rounded-lg file:border file:border-line file:bg-white file:px-3">
            <p class="text-xs text-muted">PDF, DOC, atau DOCX, maksimal 5 MB. CV berformat teks (bukan hasil scan) lebih mudah dibaca sistem.</p>
            @error('cv')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </div>

        {{-- Jebakan bot: manusia tidak melihat kolom ini. --}}
        <div aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

        <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="consent" value="1" required @checked(old('consent')) class="mt-0.5 size-5 rounded border-line text-brand-600"><span>{{ $consent }}</span></label>
        @error('consent')<p class="-mt-2 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror

        <button class="min-h-12 rounded-lg bg-brand-600 text-base font-semibold text-white hover:bg-brand-700">Kirim lamaran</button>
    </form>
@endif
@endsection
