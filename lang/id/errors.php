<?php

/** Halaman galat 403/404/419/500/503 (OQ-35, design/05-ux-writing-galat.md §9.1): netral, tanpa detail teknis atau data. */
return [
    403 => ['title' => 'Akses ditolak', 'message' => 'Anda tidak memiliki akses ke halaman ini.'],
    404 => ['title' => 'Halaman tidak ditemukan', 'message' => 'Halaman yang Anda cari tidak ada atau sudah dipindahkan.'],
    419 => ['title' => 'Halaman kedaluwarsa', 'message' => 'Halaman ini sudah terlalu lama dibuka. Muat ulang halaman, lalu coba lagi.'],
    500 => ['title' => 'Terjadi kesalahan', 'message' => 'Terjadi kesalahan pada server kami. Coba lagi beberapa saat lagi.'],
    503 => ['title' => 'Layanan sedang tidak tersedia', 'message' => 'Layanan sedang dalam pemeliharaan. Coba lagi beberapa saat lagi.'],
];
