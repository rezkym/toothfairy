<?php

return [
    'saved' => 'Pengaturan berhasil disimpan.',
    'audit_retention_saved' => 'Masa simpan :group disimpan.',
    'audit_retention' => [
        'log_name' => 'Pilih kelompok catatan yang dapat diatur.',
        'retention' => 'Pilih masa simpan: :years tahun atau Selamanya.',
        'confirm_shorten' => 'Konfirmasi dulu: memperpendek masa simpan membuat catatan lama terhapus pada pembersihan berikutnya dan tidak bisa dikembalikan.',
    ],
    'key' => [
        'required' => 'Pilih pengaturan yang akan diubah.',
        'enum' => 'Pengaturan ini tidak tersedia.',
    ],
    'help_contact' => [
        'phone_required' => 'Isi nomor bantuan klinik.',
        'hours_max' => 'Jam layanan maksimal :max karakter.',
    ],
    'value' => [
        'required' => 'Isi kuota default.',
        'integer' => 'Kuota default harus berupa bilangan bulat.',
        'min' => 'Kuota default minimal 1.',
        'max' => 'Kuota default maksimal 65535.',
    ],
];
