<?php

/*
|--------------------------------------------------------------------------
| Target waktu tiket IT (SLA)
|--------------------------------------------------------------------------
|
| Dalam menit, dihitung sejak tiket dibuat (jam berjalan, bukan jam kerja).
|   response : batas sampai tiket mulai dikerjakan
|   resolve  : batas sampai tiket selesai
| Sesuaikan per kebutuhan; perubahan langsung berlaku untuk laporan dan lencana "Melewati SLA".
|
*/

return [
    'sla' => [
        'urgent' => ['response' => 30, 'resolve' => 240],
        'high' => ['response' => 120, 'resolve' => 480],
        'normal' => ['response' => 240, 'resolve' => 1440],
        'low' => ['response' => 480, 'resolve' => 4320],
    ],

    // Pemohon boleh membuka kembali tiket yang sudah selesai selama beberapa hari ini.
    'reopen_days' => 7,

    'attachments' => ['max' => 3, 'max_kb' => 5120],
];
