{{-- Status antrean offline: data yang tersimpan di perangkat dan menunggu dikirim. --}}
<div x-data x-cloak x-show="$store.offline && ($store.offline.pending > 0 || $store.offline.failed > 0 || !$store.offline.online)" class="rounded-lg border px-4 py-3 text-sm"
     :class="$store.offline.failed > 0 ? 'border-red-300 bg-red-50 text-red-900' : 'border-amber-300 bg-amber-50 text-amber-900'" role="status">
    <p x-show="!$store.offline.online" class="font-medium">Tidak ada koneksi. Checkpoint tetap tercatat di perangkat dan dikirim otomatis saat online.</p>
    <p x-show="$store.offline.pending > 0"><span x-text="$store.offline.pending"></span> data menunggu dikirim.
        <button type="button" class="ml-1 font-semibold underline" @click="window.ErpOffline.flush()" x-show="$store.offline.online && !$store.offline.syncing">Kirim sekarang</button>
        <span x-show="$store.offline.syncing">Mengirim…</span></p>
    <p x-show="$store.offline.failed > 0">Ada data yang ditolak server saat dikirim.
        <button type="button" class="ml-1 font-semibold underline" @click="window.ErpOffline.clearFailed()">Tutup</button></p>
</div>
