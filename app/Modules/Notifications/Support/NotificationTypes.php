<?php

namespace App\Modules\Notifications\Support;

/**
 * Jenis notifikasi yang dikirim aplikasi. Permintaan persetujuan bersifat wajib (tidak bisa dimatikan)
 * agar antrean persetujuan tidak macet karena notifikasinya dibisukan.
 */
final class NotificationTypes
{
    /** @var array<string, array{group: string, label: string, hint: string, required?: bool}> */
    public const ALL = [
        'visit_approval' => ['group' => 'Kunjungan', 'label' => 'Jadwal kunjungan menunggu persetujuan', 'hint' => 'Untuk supervisor dan manager.', 'required' => true],
        'visit_decision' => ['group' => 'Kunjungan', 'label' => 'Keputusan jadwal kunjungan', 'hint' => 'Jadwal Anda disetujui atau ditolak.'],
        'visit_review' => ['group' => 'Kunjungan', 'label' => 'Kunjungan perlu direview', 'hint' => 'Ada temuan integritas atau hasil review.'],
        'visit_clarification' => ['group' => 'Kunjungan', 'label' => 'Permintaan klarifikasi', 'hint' => 'Supervisor meminta penjelasan atas kunjungan Anda.'],
        'visit_clarification_answered' => ['group' => 'Kunjungan', 'label' => 'Jawaban klarifikasi', 'hint' => 'Sales menjawab permintaan klarifikasi Anda.'],
        'location_request' => ['group' => 'Kunjungan', 'label' => 'Pengajuan koordinat customer', 'hint' => 'Untuk yang menyetujui koreksi lokasi.', 'required' => true],
        'location_decision' => ['group' => 'Kunjungan', 'label' => 'Keputusan pengajuan koordinat', 'hint' => 'Pengajuan lokasi Anda diputuskan.'],
        'quotation_approval' => ['group' => 'Quotation & harga', 'label' => 'Quotation menunggu persetujuan', 'hint' => 'Margin di bawah batas.', 'required' => true],
        'quotation_decision' => ['group' => 'Quotation & harga', 'label' => 'Keputusan quotation', 'hint' => 'Quotation Anda disetujui atau dikembalikan.'],
        'rate_request' => ['group' => 'Quotation & harga', 'label' => 'Permintaan harga baru', 'hint' => 'Untuk tim pricing.', 'required' => true],
        'rate_answered' => ['group' => 'Quotation & harga', 'label' => 'Harga dari pricing', 'hint' => 'Permintaan harga Anda dijawab.'],
        'campaign_approval' => ['group' => 'Campaign & WhatsApp', 'label' => 'Campaign menunggu persetujuan', 'hint' => 'Untuk supervisor dan manager.', 'required' => true],
        'campaign_decision' => ['group' => 'Campaign & WhatsApp', 'label' => 'Keputusan campaign', 'hint' => 'Campaign Anda disetujui atau dikembalikan.'],
        'campaign_done' => ['group' => 'Campaign & WhatsApp', 'label' => 'Campaign selesai dikirim', 'hint' => 'Ringkasan terkirim dan gagal.'],
        'wa_reply' => ['group' => 'Campaign & WhatsApp', 'label' => 'Balasan WhatsApp', 'hint' => 'Customer membalas pesan Anda.'],
        'lead_assigned' => ['group' => 'Lead & task', 'label' => 'Lead ditugaskan ke Anda', 'hint' => 'Dari Inbox Lead.'],
        'lead_overdue' => ['group' => 'Lead & task', 'label' => 'Lead belum ditugaskan lewat batas', 'hint' => 'Untuk supervisor dan manager cabang.'],
        'task_assigned' => ['group' => 'Lead & task', 'label' => 'Task baru untuk Anda', 'hint' => 'Follow-up yang ditugaskan.'],
        'target_approval' => ['group' => 'Target', 'label' => 'Target menunggu persetujuan', 'hint' => 'Untuk Manager dan Admin.', 'required' => true],
        'target_decision' => ['group' => 'Target', 'label' => 'Keputusan target', 'hint' => 'Target yang Anda ajukan disetujui atau dikembalikan.'],
        'messenger_request' => ['group' => 'Messenger', 'label' => 'Permintaan pengantaran menunggu penugasan', 'hint' => 'Untuk yang menugaskan messenger.', 'required' => true],
        'messenger_assigned' => ['group' => 'Messenger', 'label' => 'Tugas pengantaran untuk Anda', 'hint' => 'Tugas baru atau jadwal ulang dari koordinator.'],
        'messenger_progress' => ['group' => 'Messenger', 'label' => 'Perkembangan pengantaran', 'hint' => 'Tiba, selesai, gagal, atau kembali ke kantor.'],
        'ticket_request' => ['group' => 'Tiket IT', 'label' => 'Tiket IT baru', 'hint' => 'Untuk staf dan leader IT.', 'required' => true],
        'ticket_assigned' => ['group' => 'Tiket IT', 'label' => 'Tiket IT untuk Anda', 'hint' => 'Tiket yang ditugaskan leader IT.'],
        'ticket_comment' => ['group' => 'Tiket IT', 'label' => 'Komentar di tiket', 'hint' => 'Balasan dari pemohon atau tim IT.'],
        'ticket_progress' => ['group' => 'Tiket IT', 'label' => 'Perkembangan tiket Anda', 'hint' => 'Mulai dikerjakan, terkendala, selesai, atau dibatalkan.'],
        'document_expiring' => ['group' => 'Dokumen', 'label' => 'Dokumen customer hampir kedaluwarsa', 'hint' => 'Pengingat masa berlaku dokumen.'],
    ];

    public static function mutable(string $type): bool
    {
        return ! (self::ALL[$type]['required'] ?? false);
    }
}
