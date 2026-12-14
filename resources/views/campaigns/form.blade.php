@extends('layouts.app')

@php($editing = $campaign->exists)
@php($contentOnly = $editing && ! $campaign->isEditable())
@php($audience = old('audience', $campaign->audience ?? []))
@php($subjectText = old('subject_variants', implode(PHP_EOL, $campaign->subject_variants ?? [])))
@php($paramsText = old('wa_params', implode(PHP_EOL, $campaign->wa_params ?? [])))
@php($hintSubject = 'Halo {'.'{nama}}, penawaran freight dari {'.'{company}}')
@php($hintBody = 'Yth. {'.'{nama}},'.PHP_EOL.PHP_EOL.'Kami menawarkan…')
@php($hintParams = '{'.'{nama}}'.PHP_EOL.'{'.'{company}}')
@php($builder = ['channel' => old('channel', $campaign->channel->value ?? 'email'), 'blocks' => $startBlocks, 'preheader' => old('preheader', $startPreheader), 'subjects' => $subjectText, 'types' => $blockTypes, 'max' => \App\Modules\Campaigns\Support\EmailBlocks::MAX_BLOCKS])
@section('title', $editing ? 'Ubah campaign' : 'Campaign baru')

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5" x-data="emailBuilder(@js($builder))">
    <header>
        <a href="{{ $editing ? route('campaigns.show', $campaign) : route('campaigns.index') }}" class="text-sm text-muted underline">← Kembali</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $editing ? 'Ubah campaign' : 'Campaign baru' }}</h1>
    </header>

    <form method="POST" action="{{ $editing ? route('campaigns.update', $campaign) : route('campaigns.store') }}" class="flex flex-col gap-5">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
            <x-field name="name" label="Nama campaign" required class="sm:col-span-2" :value="$campaign->name" />
            @if ($contentOnly)<input type="hidden" name="channel" value="email" x-effect="channel = 'email'">@else
            <x-select name="channel" label="Kanal" required x-model="channel" @change="refreshPreview()" :options="['email' => 'Email', 'whatsapp' => 'WhatsApp']" :value="$campaign->channel->value ?? 'email'" />
            @endif
        </section>

        <div x-show="channel === 'email'" class="grid gap-5 lg:grid-cols-5">
            <div class="flex flex-col gap-5 lg:col-span-3">
                <section class="grid gap-4 rounded-xl border border-line bg-white p-5">
                    <h2 class="font-semibold">Pengaturan email</h2>
                    <x-textarea name="subject_variants" x-model="subjects" label="Subjek (satu baris = satu variasi, maks. 5)" rows="3" :value="$subjectText" :placeholder="$hintSubject" />
                    <p class="-mt-2 text-xs text-muted">Bila ada beberapa subjek, penerima dibagi rata ke tiap variasi sehingga Anda bisa membandingkan angka buka.</p>
                    <x-field name="preheader" x-model="preheader" label="Teks pratinjau (tampil di samping subjek di kotak masuk)" maxlength="150" :value="old('preheader', $campaign->preheader)" />
                    <p class="text-xs text-muted">Variabel: @foreach ($tokens as $token => $desc)<code class="mr-1" title="{{ $desc }}">{{ $token }}</code>@endforeach</p>
                </section>

                <section class="rounded-xl border border-line bg-white p-5">
                    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="font-semibold">Blok konten</h2>
                            <p class="text-sm text-muted">Susun email dari blok. Urutan bisa digeser.</p>
                        </div>
                        @if (! $campaign->exists)
                            <details class="relative">
                                <summary class="flex min-h-11 cursor-pointer items-center rounded-lg border border-line px-3 text-sm font-medium">Mulai dari template</summary>
                                <div class="absolute right-0 z-10 mt-1 w-64 rounded-lg border border-line bg-white p-1 shadow-lg">
                                    @foreach ($presets as $key => $preset)
                                        <a href="{{ route('campaigns.create', ['template' => 'preset:'.$key]) }}" class="flex min-h-11 items-center rounded px-3 text-sm hover:bg-canvas">{{ $preset['name'] }}</a>
                                    @endforeach
                                    @foreach ($templates as $t)
                                        <div class="flex items-center">
                                            <a href="{{ route('campaigns.create', ['template' => $t->id]) }}" class="flex min-h-11 flex-1 items-center rounded px-3 text-sm hover:bg-canvas">{{ $t->name }}</a>
                                        </div>
                                    @endforeach
                                </div>
                            </details>
                        @endif
                    </div>

                    @error('blocks')<p class="mb-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror

                    <ol class="flex flex-col gap-3">
                        <template x-for="(block, i) in blocks" :key="i">
                            <li class="rounded-lg border border-line p-3">
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <span class="text-sm font-semibold" x-text="(i + 1) + '. ' + label(block.type)"></span>
                                    <span class="flex gap-1">
                                        <button type="button" @click="move(i, -1)" :disabled="i === 0" class="flex size-9 items-center justify-center rounded border border-line text-sm disabled:opacity-40" aria-label="Geser ke atas">↑</button>
                                        <button type="button" @click="move(i, 1)" :disabled="i === blocks.length - 1" class="flex size-9 items-center justify-center rounded border border-line text-sm disabled:opacity-40" aria-label="Geser ke bawah">↓</button>
                                        <button type="button" @click="remove(i)" class="flex size-9 items-center justify-center rounded border border-red-300 text-sm text-red-700" aria-label="Hapus blok">✕</button>
                                    </span>
                                </div>
                                <div class="grid gap-2">
                                    <template x-if="block.type === 'heading'"><div class="grid gap-2"><input x-model="block.title" placeholder="Judul" maxlength="160" class="h-11 rounded-lg border border-line px-3 text-sm"><input x-model="block.text" placeholder="Kalimat pembuka (opsional)" maxlength="300" class="h-11 rounded-lg border border-line px-3 text-sm"></div></template>
                                    <template x-if="block.type === 'text'"><textarea x-model="block.text" rows="5" maxlength="5000" placeholder="Isi teks. Boleh **tebal**, daftar dengan -, tautan [teks](https://…)" class="rounded-lg border border-line px-3 py-2 text-sm"></textarea></template>
                                    <template x-if="block.type === 'callout'"><textarea x-model="block.text" rows="2" maxlength="1000" placeholder="Teks sorotan" class="rounded-lg border border-line px-3 py-2 text-sm"></textarea></template>
                                    <template x-if="block.type === 'button'"><div class="grid gap-2 sm:grid-cols-2"><input x-model="block.label" placeholder="Teks tombol" maxlength="60" class="h-11 rounded-lg border border-line px-3 text-sm"><input x-model="block.url" type="url" placeholder="https://…" class="h-11 rounded-lg border border-line px-3 text-sm"></div></template>
                                    <template x-if="block.type === 'image'"><div class="grid gap-2"><input x-model="block.url" type="url" placeholder="Alamat gambar (https://…)" class="h-11 rounded-lg border border-line px-3 text-sm"><div class="grid gap-2 sm:grid-cols-2"><input x-model="block.alt" placeholder="Teks alternatif" maxlength="160" class="h-11 rounded-lg border border-line px-3 text-sm"><input x-model="block.link" type="url" placeholder="Tautan saat diklik (opsional)" class="h-11 rounded-lg border border-line px-3 text-sm"></div></div></template>
                                    <template x-if="block.type === 'table'"><div class="grid gap-2"><input x-model="block.title" placeholder="Judul tabel (opsional)" maxlength="120" class="h-11 rounded-lg border border-line px-3 text-sm"><textarea x-model="block.text" rows="4" maxlength="3000" placeholder="Satu baris = satu baris tabel, kolom dipisah garis tegak:&#10;Jakarta - Surabaya | 20ft | Rp 4.500.000" class="rounded-lg border border-line px-3 py-2 font-mono text-xs"></textarea></div></template>
                                    <template x-if="block.type === 'signature'"><p class="text-sm text-muted">Nama, telepon, dan tombol WhatsApp sales pemilik campaign terisi otomatis untuk tiap penerima.</p></template>
                                    <template x-if="block.type === 'divider'"><p class="text-sm text-muted">Garis pemisah antar bagian.</p></template>
                                </div>
                                <input type="hidden" :name="`blocks[${i}][type]`" :value="block.type">
                                <template x-for="f in fields(block)" :key="f"><input type="hidden" :name="`blocks[${i}][${f}]`" :value="block[f]"></template>
                            </li>
                        </template>
                    </ol>
                    <p x-show="blocks.length === 0" class="rounded-lg border border-dashed border-line p-6 text-center text-sm text-muted">Belum ada blok. Tambahkan di bawah.</p>

                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($blockTypes as $type => $label)
                            <button type="button" @click="add('{{ $type }}')" class="min-h-10 rounded-lg border border-line px-3 text-sm font-medium hover:bg-canvas">+ {{ $label }}</button>
                        @endforeach
                    </div>
                </section>
            </div>

            <aside class="lg:col-span-2">
                <section class="rounded-xl border border-line bg-white p-4 lg:sticky lg:top-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 class="font-semibold">Pratinjau</h2>
                        <div class="flex gap-1 text-sm" role="group" aria-label="Ukuran pratinjau">
                            <button type="button" @click="device = 'desktop'" :class="device === 'desktop' ? 'bg-brand-900 text-white' : 'border border-line'" class="min-h-9 rounded-full px-3">Desktop</button>
                            <button type="button" @click="device = 'mobile'" :class="device === 'mobile' ? 'bg-brand-900 text-white' : 'border border-line'" class="min-h-9 rounded-full px-3">Mobile</button>
                        </div>
                    </div>
                    <div class="flex justify-center overflow-hidden rounded-lg border border-line bg-canvas">
                        <iframe name="preview-frame" title="Pratinjau email" class="h-[34rem] border-0 bg-white transition-all" :class="device === 'mobile' ? 'w-[375px] max-w-full' : 'w-full'"></iframe>
                    </div>
                    <p class="mt-2 text-xs text-muted">Contoh data: Ibu Ratih Kusuma, PT Contoh Niaga. Pratinjau diperbarui otomatis.</p>
                </section>
            </aside>
        </div>

        @unless ($contentOnly)
        <section x-show="channel === 'whatsapp'" x-cloak class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
            <x-select name="wa_number_id" label="Nomor pengirim" placeholder="Pilih nomor" class="sm:col-span-2" :options="$numbers->mapWithKeys(fn ($n) => [$n->id => $n->label.' · +'.$n->display_phone])->all()" :value="$campaign->wa_number_id" />
            <x-field name="wa_template" label="Nama template (disetujui Meta)" placeholder="penawaran_freight" :value="$campaign->wa_template" />
            <x-field name="wa_language" label="Bahasa template" placeholder="id" :value="$campaign->wa_language ?? 'id'" />
            <x-textarea name="wa_params" label="Isi variabel template (satu baris untuk tiap variabel: 1, 2, …)" rows="3" class="sm:col-span-2" :value="$paramsText" :placeholder="$hintParams" />
            <p class="text-xs text-muted sm:col-span-2">WhatsApp hanya mengizinkan bisnis memulai percakapan lewat template yang sudah disetujui Meta. Variabel yang bisa dipakai sama seperti email.</p>
        </section>

        <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
            <div class="sm:col-span-2"><h2 class="font-semibold">Audiens</h2><p class="text-sm text-muted">Hanya PIC aktif dari customer yang boleh Anda lihat. Yang berhenti berlangganan otomatis dikecualikan.</p></div>
            <fieldset><legend class="mb-1.5 text-sm font-medium">Tier</legend>
                <div class="flex gap-2">@foreach (['A', 'B', 'C'] as $t)<label class="flex min-h-11 items-center gap-2 rounded-lg border border-line px-3 text-sm"><input type="checkbox" name="audience[tier][]" value="{{ $t }}" @checked(in_array($t, $audience['tier'] ?? [])) class="size-4 rounded border-line text-brand-600"> {{ $t }}</label>@endforeach</div></fieldset>
            <fieldset><legend class="mb-1.5 text-sm font-medium">Status customer</legend>
                <div class="flex flex-wrap gap-2">@foreach (['prospect' => 'Prospek', 'active' => 'Aktif', 'inactive' => 'Tidak aktif'] as $v => $l)<label class="flex min-h-11 items-center gap-2 rounded-lg border border-line px-3 text-sm"><input type="checkbox" name="audience[status][]" value="{{ $v }}" @checked(in_array($v, $audience['status'] ?? [])) class="size-4 rounded border-line text-brand-600"> {{ $l }}</label>@endforeach</div></fieldset>
            <x-select name="audience[industry]" label="Industri" placeholder="Semua" :options="$industries->mapWithKeys(fn ($i) => [$i => $i])->all()" :value="$audience['industry'] ?? null" />
            <x-field name="audience[city]" label="Kota" :value="$audience['city'] ?? null" />
            <x-select name="audience[branch_id]" label="Cabang" placeholder="Semua cabang" :options="$branches->pluck('name', 'id')->all()" :value="$audience['branch_id'] ?? null" />
        </section>

        @endunless

        <div><button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Simpan draft</button></div>
    </form>

    <form x-ref="previewForm" data-no-dialog method="POST" action="{{ route('campaigns.preview') }}" target="preview-frame" class="hidden" aria-hidden="true">
        @csrf
        <input type="hidden" name="preheader" :value="preheader">
        <input type="hidden" name="subject_variants" :value="subjects">
        <template x-for="(block, i) in blocks" :key="i">
            <span>
                <input type="hidden" :name="`blocks[${i}][type]`" :value="block.type">
                <template x-for="f in fields(block)" :key="f"><input type="hidden" :name="`blocks[${i}][${f}]`" :value="block[f]"></template>
            </span>
        </template>
    </form>
</div>
@endsection
