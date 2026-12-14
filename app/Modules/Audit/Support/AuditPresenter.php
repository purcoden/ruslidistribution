<?php

namespace App\Modules\Audit\Support;

use App\Modules\Audit\Models\AuditLog;

/**
 * Menyajikan catatan audit dalam bahasa yang mudah dibaca: nama objek, aksi, dan tabel perubahan
 * (kolom, sebelum, sesudah) dengan nilai yang sudah diformat. Kolom teknis disembunyikan.
 */
final class AuditPresenter
{
    private const ACTIONS = [
        'created' => 'Dibuat', 'updated' => 'Diubah', 'deleted' => 'Dihapus', 'permissions_changed' => 'Izin role diubah', 'permissions_reset' => 'Izin role dikembalikan',
        'extra_permissions_changed' => 'Izin khusus diubah', 'role_created' => 'Role dibuat', 'role_deleted' => 'Role dihapus',
    ];

    private const OBJECTS = [
        'Customer' => 'Customer', 'Contact' => 'PIC', 'Opportunity' => 'Opportunity', 'Quotation' => 'Quotation', 'QuotationItem' => 'Item quotation', 'RateInquiry' => 'Rate inquiry',
        'Visit' => 'Kunjungan', 'Task' => 'Task', 'Campaign' => 'Campaign', 'User' => 'Pengguna', 'Company' => 'Perusahaan', 'Branch' => 'Cabang', 'Target' => 'Target',
        'Document' => 'Dokumen', 'MessengerTask' => 'Tugas messenger', 'Role' => 'Role', 'WaNumber' => 'Nomor WhatsApp',
    ];

    private const FIELDS = [
        'name' => 'Nama', 'title' => 'Judul', 'status' => 'Status', 'stage' => 'Tahap', 'engagement' => 'Keterlibatan', 'owner_id' => 'Pemilik (ID)', 'branch_id' => 'Cabang (ID)',
        'customer_id' => 'Customer (ID)', 'user_id' => 'Pengguna (ID)', 'assignee_id' => 'Ditugaskan ke (ID)', 'requested_by' => 'Diminta oleh (ID)', 'source_id' => 'Sumber (ID)',
        'est_value_idr' => 'Nilai estimasi', 'service_types' => 'Layanan', 'email' => 'Email', 'phone' => 'Telepon', 'phone_e164' => 'Telepon', 'whatsapp_e164' => 'WhatsApp',
        'job_title' => 'Jabatan', 'is_primary' => 'PIC utama', 'active' => 'Aktif', 'city' => 'Kota', 'address' => 'Alamat', 'industry' => 'Industri', 'tier' => 'Tier', 'npwp' => 'NPWP',
        'entity_type' => 'Jenis badan', 'lat' => 'Lintang', 'lng' => 'Bujur', 'transport_modes' => 'Moda', 'main_ports' => 'Pelabuhan utama', 'commodities' => 'Komoditas',
        'contract_ends_on' => 'Kontrak berakhir', 'last_order_on' => 'Order terakhir', 'number' => 'Nomor', 'valid_until' => 'Berlaku sampai', 'subtotal' => 'Subtotal',
        'discount' => 'Diskon', 'tax' => 'Pajak', 'tax_rate' => 'PPN (%)', 'total' => 'Total', 'currency' => 'Mata uang', 'notes' => 'Catatan', 'terms' => 'Syarat', 'kind' => 'Jenis',
        'priority' => 'Prioritas', 'due_at' => 'Tenggat', 'scheduled_at' => 'Jadwal', 'purpose' => 'Tujuan', 'approval' => 'Persetujuan', 'review' => 'Review', 'channel' => 'Kanal',
        'month' => 'Bulan', 'metric' => 'Jenis target', 'value' => 'Nilai', 'permissions' => 'Izin', 'type' => 'Jenis', 'quote_prefix' => 'Awalan quotation', 'min_margin_pct' => 'Margin minimum (%)',
        'legal_name' => 'Nama badan hukum', 'code' => 'Kode', 'label' => 'Label', 'access_level' => 'Cakupan data', 'description' => 'Deskripsi', 'qty' => 'Jumlah', 'unit' => 'Satuan',
        'unit_price' => 'Harga satuan', 'cost' => 'Biaya', 'proof' => 'Bukti serah terima', 'category' => 'Kategori', 'expires_on' => 'Berlaku sampai',
        'assigned_by' => 'Ditugaskan oleh (ID)', 'assigned_at' => 'Waktu penugasan', 'started_at' => 'Waktu mulai', 'returned_at' => 'Kembali ke kantor', 'completed_at' => 'Waktu selesai',
        'cancel_reason' => 'Alasan pembatalan', 'parent_id' => 'Induk (ID)', 'approved_by' => 'Disetujui oleh (ID)', 'approved_at' => 'Waktu persetujuan', 'sent_at' => 'Waktu kirim',
        'checked_in_at' => 'Check-in', 'checked_out_at' => 'Check-out', 'closed_at' => 'Waktu ditutup', 'lost_reason_id' => 'Alasan kalah (ID)', 'next_visit_at' => 'Kunjungan berikutnya',
    ];

    /** Kolom teknis yang tidak perlu ditampilkan. */
    private const HIDDEN = ['id', 'company_id', 'created_at', 'updated_at', 'deleted_at', 'name_key', 'remember_token', 'password', 'two_factor_secret'];

    public static function action(string $action): string
    {
        return self::ACTIONS[$action] ?? ucfirst(str_replace('_', ' ', $action));
    }

    public static function object(?string $type): string
    {
        $base = $type ? class_basename($type) : '';

        return self::OBJECTS[$base] ?? $base;
    }

    /**
     * @return list<array{field: string, before: string, after: string}>
     */
    public static function changes(AuditLog $log): array
    {
        $old = (array) ($log->old_values ?? []);
        $new = (array) ($log->new_values ?? []);
        $rows = [];

        foreach (array_unique(array_merge(array_keys($new), array_keys($old))) as $key) {
            if (in_array($key, self::HIDDEN, true)) {
                continue;
            }

            $before = self::format((string) $key, $old[$key] ?? null);
            $after = self::format((string) $key, $new[$key] ?? null);

            // Pada "diubah" hanya tampilkan yang benar-benar berbeda.
            if ($log->action === 'updated' && $before === $after) {
                continue;
            }

            $rows[] = ['field' => self::FIELDS[$key] ?? ucfirst(str_replace(['_id', '_'], ['', ' '], (string) $key)), 'before' => $before, 'after' => $after];
        }

        return $rows;
    }

    public static function format(string $key, mixed $value): string
    {
        if (is_string($value) && strlen($value) > 1 && in_array($value[0], ['[', '{'], true)) {
            $decoded = json_decode($value, true);
            $value = json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
        }

        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value) || in_array($key, ['is_primary', 'active'], true)) {
            return in_array($value, [true, 1, '1'], true) ? 'Ya' : 'Tidak';
        }

        if (is_array($value)) {
            if ($value === []) {
                return '—';
            }

            $text = fn ($v) => is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);

            return array_is_list($value)
                ? implode(', ', array_map($text, $value))
                : implode(', ', array_map(fn ($k, $v) => $k.': '.$text($v), array_keys($value), $value));
        }

        if (str_ends_with($key, '_idr') && is_numeric($value)) {
            return 'Rp '.number_format((float) $value, 0, ',', '.');
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}/', $value) === 1) {
            return date('d/m/Y H:i', (int) strtotime($value));
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return date('d/m/Y', (int) strtotime($value));
        }

        return (string) $value;
    }
}
