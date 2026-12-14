<form method="POST" action="{{ route('rate-inquiries.store') }}" class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
    @csrf
    @if ($waMessage)
        <input type="hidden" name="wa_message" value="{{ $waMessage->id }}">
        <p class="rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-700 sm:col-span-2">Dicatat dari balasan WhatsApp {{ $waMessage->customer?->name ?? '+'.$waMessage->from_e164 }}. Isi rute dan barang dari pesan di bawah.</p>
        <blockquote class="whitespace-pre-line rounded-lg border-l-4 border-line bg-canvas p-3 text-sm sm:col-span-2">{{ $waMessage->body }}</blockquote>
    @endif
    <x-select name="customer_id" label="Customer" required placeholder="Pilih customer" class="sm:col-span-2"
              :options="$customers->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->city ? ' · '.$c->city : '')])->all()" :value="$selected" />
    <x-select name="opportunity_id" label="Opportunity (opsional)" placeholder="Tanpa opportunity" class="sm:col-span-2"
              :options="$opportunities->mapWithKeys(fn ($o) => [$o->id => $o->title])->all()" />
    <x-select name="service_type" label="Layanan" required placeholder="Pilih layanan" :options="$services" />
    <x-field name="volume" label="Volume / kontainer" placeholder="Mis. 2 x 40HC" />
    <x-field name="origin" label="Asal" required placeholder="Mis. Tanjung Priok" />
    <x-field name="destination" label="Tujuan" required placeholder="Mis. Tanjung Perak" />
    <x-field name="cargo" label="Barang" required class="sm:col-span-2" placeholder="Jenis dan berat barang" />
    <x-field name="ready_on" label="Barang siap (opsional)" type="date" />
    <x-textarea name="notes" label="Catatan" rows="3" class="sm:col-span-2" :value="$waMessage?->body" />
    <div class="sm:col-span-2"><button type="submit" class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Kirim permintaan</button></div>
</form>
