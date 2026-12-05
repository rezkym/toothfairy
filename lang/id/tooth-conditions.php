<?php

return [
    'created' => 'Kondisi :name berhasil ditambahkan.',
    'updated' => 'Kondisi :name berhasil diperbarui.',
    'attributes' => [
        'label' => 'label',
        'symbol' => 'simbol',
        'color' => 'warna',
        'is_active' => 'status aktif',
    ],
    'label' => [
        'required' => 'Label wajib diisi.',
        'unique' => 'Label sudah dipakai kondisi lain.',
    ],
    'symbol' => [
        'max' => 'Simbol tidak boleh lebih dari :max karakter.',
    ],
    'color' => [
        'regex' => 'Warna harus berformat #RRGGBB, contoh #D97706.',
    ],
];
