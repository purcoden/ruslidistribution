<?php

/*
|--------------------------------------------------------------------------
| Matriks hak akses bawaan
|--------------------------------------------------------------------------
|
| Dipakai RolePermissionSeeder untuk membuat izin dan role di setiap perusahaan.
| Setelah di-seed, hak akses disimpan di database dan bisa diubah per perusahaan
| lewat layar Role & Permission. Modul baru cukup ditambahkan ke 'modules'.
|
| Nama izin: "{modul}.{aksi}". Aksi: view, create, update, delete, approve, export.
| Singkatan di matriks: v c u d a e.
|
*/

return [
    'actions' => [
        'v' => 'view',
        'c' => 'create',
        'u' => 'update',
        'd' => 'delete',
        'a' => 'approve',
        'e' => 'export',
    ],

    // modul => [label, aksi yang tersedia]
    'modules' => [
        'dashboard' => ['Dashboard', 'v'],
        'users' => ['Pengguna & Role', 'vcud'],
        'companies' => ['Perusahaan', 'vu'],
    ],

    // role bawaan => [modul => singkatan aksi]. Administrator selalu memegang semua izin dan terkunci.
    'roles' => [
        'administrator' => ['dashboard' => 'v', 'users' => 'vcud', 'companies' => 'vu'],
    ],
];
