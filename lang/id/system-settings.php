<?php

return [
    'saved' => 'Pengaturan berhasil disimpan.',
    'key' => [
        'required' => 'Pilih pengaturan yang akan diubah.',
        'enum' => 'Pengaturan ini tidak tersedia.',
    ],
    'value' => [
        'required' => 'Isi kuota default.',
        'integer' => 'Kuota default harus berupa bilangan bulat.',
        'min' => 'Kuota default minimal 1.',
        'max' => 'Kuota default maksimal 65535.',
    ],
];
