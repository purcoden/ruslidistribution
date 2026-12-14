@extends('layouts.app')

@section('title', $customer->name)

@section('content')
<div class="mx-auto flex max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('customers.index') }}" class="text-sm text-muted underline">← Customer</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $customer->name }}</h1>
            <p class="text-muted">
                {{ $customer->entity_type->label() }}@if ($customer->industry) · {{ $customer->industry }}@endif @if ($customer->city) · {{ $customer->city }}@endif
                · <span class="font-semibold text-ink">{{ $customer->status->label() }}</span>@if ($customer->tier) · Tier {{ $customer->tier->value }}@endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('create', \App\Modules\Pipeline\Models\Opportunity::class)
                <a href="{{ route('opportunities.create', ['customer_id' => $customer->id]) }}" class="flex min-h-11 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white hover:bg-brand-700">+ Opportunity</a>
            @endcan
            @if ($canUpdate)
                <a href="{{ route('customers.edit', $customer) }}" class="flex min-h-11 items-center rounded-lg border border-line bg-white px-4 text-sm font-medium">Ubah</a>
            @endif
            @can('delete', $customer)
                <form method="POST" action="{{ route('customers.destroy', $customer) }}" data-confirm-title="Hapus customer ini?" data-confirm-message="Opportunity dan PIC-nya ikut tidak tampil." data-confirm-ok="Hapus" data-danger>
                    @csrf @method('DELETE')
                    <button type="submit" class="min-h-11 rounded-lg border border-red-300 bg-white px-4 text-sm font-medium text-red-700">Hapus</button>
                </form>
            @endcan
        </div>
    </header>

    @if ($activeOpportunity || $latestQuotation)
        <section class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-2" aria-label="Ringkasan aktif">
            @if ($activeOpportunity)
                <a href="{{ route('opportunities.show', $activeOpportunity) }}" class="rounded-lg bg-canvas p-3 text-sm hover:bg-brand-50">
                    <div class="text-xs font-semibold text-muted">Opportunity aktif</div>
                    <div class="mt-0.5 font-semibold">{{ $activeOpportunity->title }}</div>
                    <div class="mt-1"><x-stage-chip :stage="$activeOpportunity->stage" /></div>
                </a>
            @endif
            @if ($latestQuotation)
                <a href="{{ route('quotations.show', $latestQuotation) }}" class="rounded-lg bg-canvas p-3 text-sm hover:bg-brand-50">
                    <div class="text-xs font-semibold text-muted">Quotation terakhir</div>
                    <div class="mt-0.5 font-mono text-xs">{{ $latestQuotation->number }}</div>
                    <div class="mt-1 flex flex-wrap items-center gap-2"><x-quotation-badge :status="$latestQuotation->status" /><span class="text-xs text-muted">berlaku s.d. {{ $latestQuotation->valid_until->translatedFormat('j M Y') }}</span></div>
                </a>
            @endif
        </section>
    @endif

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="flex flex-col gap-5 lg:col-span-2">
            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Profil</h2>
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-muted">NPWP</dt><dd class="font-mono">{{ $customer->npwp ?? '—' }}</dd></div>
                    <div><dt class="text-muted">Cabang · Owner</dt><dd>{{ $customer->branch?->name ?? '—' }} · {{ $customer->owner?->name ?? 'Belum ditugaskan' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-muted">Alamat</dt><dd>{{ $customer->address ?? '—' }}</dd></div>
                    <div><dt class="text-muted">Moda</dt><dd>{{ collect($customer->transport_modes ?? [])->map(fn ($m) => ['sea' => 'Laut', 'air' => 'Udara', 'land' => 'Darat'][$m] ?? $m)->join(', ') ?: '—' }}</dd></div>
                    <div><dt class="text-muted">Pelabuhan utama</dt><dd>{{ collect($customer->main_ports ?? [])->join(', ') ?: '—' }}</dd></div>
                    <div><dt class="text-muted">Komoditas</dt><dd>{{ collect($customer->commodities ?? [])->join(', ') ?: '—' }}</dd></div>
                    <div><dt class="text-muted">Kontrak berakhir</dt><dd>{{ $customer->contract_ends_on?->translatedFormat('j F Y') ?? '—' }}</dd></div>
                </dl>
            </section>

            @if ($retention)
                <section id="retensi" class="rounded-xl border border-line bg-white p-5" aria-label="Retensi">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="font-semibold">Retensi
                                @if ($retention['dormant'])<span class="ml-2 rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">Lama tidak order</span>
                                @elseif ($retention['contractSoon'])<span class="ml-2 rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">Kontrak segera berakhir</span>
                                @else<span class="ml-2 rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-800">Terjaga</span>@endif
                            </h2>
                            <dl class="mt-2 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                                <div><dt class="text-muted">Order terakhir</dt><dd>{{ $customer->last_order_on ? $customer->last_order_on->translatedFormat('j M Y').' ('.$retention['daysSinceOrder'].' hari lalu)' : '—' }}</dd></div>
                                <div><dt class="text-muted">Kontrak berakhir</dt><dd>{{ $customer->contract_ends_on?->translatedFormat('j M Y') ?? '—' }}</dd></div>
                            </dl>
                            <p class="mt-2 text-xs text-muted">Perlu dijaga bila tidak order lebih dari {{ $retention['dormantDays'] }} hari atau kontrak berakhir dalam {{ $retention['contractDays'] }} hari.</p>
                        </div>
                        @if ($retention['canAct'] && ($retention['dormant'] || $retention['contractSoon']))
                            @if ($retention['openTask'])
                                <span class="rounded-lg bg-canvas px-3 py-2 text-xs text-muted">Task retensi sudah terbuka</span>
                            @else
                                <form method="POST" action="{{ route('retention.task', $customer) }}" data-confirm-title="Buat task follow-up?" data-confirm-message="Task retensi dibuat untuk pemilik customer." data-confirm-ok="Buat">@csrf<button class="min-h-11 rounded-lg border border-line px-4 text-sm font-medium">Buat task follow-up</button></form>
                            @endif
                        @endif
                    </div>
                </section>
            @endif

            @if ($documents !== null)
                @include('documents.section')
            @endif

            <section id="pic" class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">PIC</h2>
                <ul class="flex flex-col divide-y divide-line">
                    @forelse ($customer->contacts as $contact)
                        <li class="py-3" x-data="{ edit: false }">
                            <div class="flex flex-wrap items-start justify-between gap-2" x-show="! edit">
                                <div class="text-sm">
                                    <div class="font-semibold">{{ $contact->name }}
                                        @if ($contact->is_primary)<span class="ml-1 rounded bg-brand-50 px-1.5 py-0.5 text-xs font-semibold text-brand-700">Utama</span>@endif
                                        @unless ($contact->active)<span class="ml-1 rounded bg-canvas px-1.5 py-0.5 text-xs font-semibold text-muted">Nonaktif</span>@endunless
                                    </div>
                                    <div class="text-muted">{{ $contact->job_title }}</div>
                                    <div class="font-mono text-xs text-muted">
                                        @if ($contact->phone_e164) Tel {{ $contact->phone_e164 }} @endif
                                        @if ($contact->whatsapp_e164) · WA {{ $contact->whatsapp_e164 }} @endif
                                        @if ($contact->email) · {{ $contact->email }} @endif
                                    </div>
                                </div>
                                @if ($canUpdate)
                                    <button type="button" class="min-h-11 px-3 text-sm font-medium text-brand-700 underline" @click="edit = true">Ubah</button>
                                @endif
                            </div>
                            @if ($canUpdate)
                                <form x-show="edit" x-cloak method="POST" action="{{ route('customers.contacts.update', [$customer, $contact]) }}" class="grid gap-3 sm:grid-cols-2">
                                    @csrf @method('PATCH')
                                    <x-field name="name" :label="'Nama'" :value="$contact->name" required />
                                    <x-field name="job_title" label="Jabatan" :value="$contact->job_title" />
                                    <x-field name="phone_e164" label="Telepon" :value="$contact->phone_e164" />
                                    <x-field name="whatsapp_e164" label="WhatsApp" :value="$contact->whatsapp_e164" />
                                    <x-field name="email" label="Email" type="email" :value="$contact->email" class="sm:col-span-2" />
                                    <div class="flex flex-wrap gap-4 sm:col-span-2">
                                        <input type="hidden" name="is_primary" value="0"><label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="is_primary" value="1" @checked($contact->is_primary) class="size-5 rounded border-line text-brand-600">PIC utama</label>
                                        <input type="hidden" name="active" value="0"><label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="active" value="1" @checked($contact->active) class="size-5 rounded border-line text-brand-600">Aktif</label>
                                    </div>
                                    <div class="flex gap-2 sm:col-span-2">
                                        <button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white">Simpan</button>
                                        <button type="button" class="min-h-11 rounded-lg border border-line px-4 text-sm" @click="edit = false">Batal</button>
                                    </div>
                                </form>
                                <form x-show="edit" x-cloak method="POST" action="{{ route('customers.contacts.destroy', [$customer, $contact]) }}" class="mt-2" data-confirm-title="Hapus PIC ini?" data-confirm-ok="Hapus" data-danger>
                                    @csrf @method('DELETE')
                                    <button type="submit" class="min-h-11 text-sm text-red-700 underline">Hapus PIC</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="py-4 text-sm text-muted">Belum ada PIC.</li>
                    @endforelse
                </ul>

                @if ($canUpdate)
                    <details class="mt-3 rounded-lg border border-dashed border-line p-3">
                        <summary class="min-h-11 cursor-pointer py-2 text-sm font-medium text-brand-700">+ Tambah PIC</summary>
                        <form method="POST" action="{{ route('customers.contacts.store', $customer) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                            @csrf
                            <x-field name="name" label="Nama" required />
                            <x-field name="job_title" label="Jabatan" />
                            <x-field name="phone_e164" label="Telepon" inputmode="tel" />
                            <x-field name="whatsapp_e164" label="WhatsApp" inputmode="tel" />
                            <x-field name="email" label="Email" type="email" class="sm:col-span-2" />
                            <div class="sm:col-span-2"><button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white">Tambah</button></div>
                        </form>
                    </details>
                @endif
            </section>

            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Timeline interaksi</h2>
                @can('tasks.create')
                    <form method="POST" action="{{ route('customers.interactions.store', $customer) }}" class="mb-4 grid gap-3 rounded-lg bg-canvas p-3 sm:grid-cols-4">
                        @csrf
                        <x-select name="kind" label="Jenis" required :options="collect($kinds)->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all()" />
                        <x-select name="direction" label="Arah" placeholder="—" :options="['out' => 'Keluar', 'in' => 'Masuk']" />
                        <x-textarea name="summary" label="Ringkasan" rows="2" required class="sm:col-span-2" />
                        <x-field name="follow_up_on" label="Follow-up berikutnya (opsional)" type="date" :min="now()->format('Y-m-d')" class="sm:col-span-2" />
                        <div class="sm:col-span-4"><button type="submit" class="min-h-11 rounded-lg bg-brand-900 px-4 text-sm font-semibold text-white">Catat interaksi</button></div>
                    </form>
                @endcan
                <ol class="flex flex-col gap-3">
                    @forelse ($customer->interactions as $interaction)
                        <li class="flex gap-3 text-sm">
                            <span class="mt-1.5 size-2.5 shrink-0 rounded-full bg-brand-600" aria-hidden="true"></span>
                            <div>
                                <div class="font-semibold">{{ $interaction->kind->label() }}@if ($interaction->direction) <span class="font-normal text-muted">· {{ $interaction->direction === 'in' ? 'masuk' : 'keluar' }}</span>@endif</div>
                                <div>{{ $interaction->summary }}</div>
                                <div class="text-xs text-muted">{{ $interaction->occurred_at->translatedFormat('j M Y H.i') }}@if ($interaction->user) · {{ $interaction->user->name }}@endif</div>
                            </div>
                        </li>
                    @empty
                        <li class="text-sm text-muted">Belum ada interaksi.</li>
                    @endforelse
                </ol>
            </section>
        </div>

        <aside class="flex flex-col gap-5">
            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Opportunity</h2>
                <ul class="flex flex-col gap-3">
                    @forelse ($customer->opportunities as $opportunity)
                        <li class="text-sm">
                            <a href="{{ route('opportunities.show', $opportunity) }}" class="font-semibold text-brand-700 hover:underline">{{ $opportunity->title }}</a>
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <x-stage-chip :stage="$opportunity->stage" />
                                <span class="font-mono text-xs text-muted">Rp {{ number_format($opportunity->est_value_idr, 0, ',', '.') }}</span>
                            </div>
                            <div class="text-xs text-muted">{{ $opportunity->owner?->name ?? 'Belum ditugaskan' }}@if ($opportunity->source) · {{ $opportunity->source->name }}@endif</div>
                        </li>
                    @empty
                        <li class="text-sm text-muted">Belum ada opportunity.</li>
                    @endforelse
                </ul>
            </section>

            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Task terbuka</h2>
                <ul class="flex flex-col gap-2 text-sm">
                    @forelse ($customer->tasks as $task)
                        <li><span class="font-medium">{{ $task->title }}</span><div class="text-xs {{ $task->isLate() ? 'text-red-600' : 'text-muted' }}">{{ $task->due_at->translatedFormat('j M Y H.i') }} · {{ $task->assignee?->name }}</div></li>
                    @empty
                        <li class="text-muted">Tidak ada task terbuka.</li>
                    @endforelse
                </ul>
            </section>
        </aside>
    </div>
</div>
@endsection
