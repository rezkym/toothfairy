<?php

return [
    'created' => 'Tindakan :name berhasil ditambahkan.',
    'updated' => 'Tindakan :name berhasil diperbarui.',
    'attributes' => [
        'name' => 'nama tindakan',
        'branch_id' => 'cabang',
        'is_active' => 'status aktif',
        'code' => 'kode',
    ],
    'name' => [
        'required' => 'Nama tindakan wajib diisi.',
        'max' => 'Nama tindakan tidak boleh lebih dari :max karakter.',
        'built_in' => 'Nama tindakan bawaan tidak bisa diganti.',
        'taken_everywhere' => 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.',
        'taken_in_branch' => 'Nama ini sudah dipakai tindakan di :branch.',
    ],
    'branch' => [
        'required' => 'Cabang wajib dipilih.',
        'unavailable' => 'Cabang tidak tersedia. Pilih cabang lain.',
    ],
    'all_branches' => 'semua cabang',
    'built_in_added_inactive' => 'Tindakan bawaan ":name" ditambahkan dalam keadaan nonaktif karena namanya sudah dipakai di :place.',
];
