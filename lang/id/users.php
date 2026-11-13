<?php

return [
    'created' => 'Pengguna :name berhasil ditambahkan.',
    'access_updated' => 'Role dan izin :name berhasil disimpan.',
    'deactivated' => 'Akun :name dinonaktifkan.',
    'reactivated' => 'Akun :name diaktifkan kembali.',
    'roles_locked' => 'Role Dokter dan Pasien tidak dapat diubah dari halaman ini.',
    'assistant_has_assignments' => 'Asisten ini masih memiliki penugasan aktif. Minta dokter mencabutnya lebih dulu.',
    'last_superadmin' => 'Tidak dapat dilakukan karena ini Superadmin aktif terakhir.',
    'doctor_has_open_appointments' => 'Dokter ini masih memiliki pendaftaran pada sesi yang belum selesai. Batalkan atau pindahkan pendaftarannya lebih dulu.',
    'permissions' => [
        'appointments.manage' => 'Mengelola pendaftaran pasien',
        'patients.manage' => 'Mengelola data pasien',
        'patients.move-account' => 'Memindahkan pasien ke akun lain',
        'schedules.manage' => 'Mengelola jadwal dan sesi',
        'queue.manage' => 'Mengelola antrean',
        'reports.view' => 'Melihat laporan',
        'reports.export' => 'Mengekspor laporan',
        'users.manage' => 'Mengelola pengguna',
        'branches.manage' => 'Mengelola cabang dan dokter',
        'settings.manage' => 'Mengelola pengaturan sistem',
        'consent-texts.manage' => 'Mengelola teks persetujuan',
        'audit-log.view' => 'Melihat log audit',
        'whatsapp.manage' => 'Mengelola koneksi WhatsApp',
    ],
];
