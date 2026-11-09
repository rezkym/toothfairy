<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pesan validasi
    |--------------------------------------------------------------------------
    |
    | Terjemahan pesan bawaan validator Laravel. Pola pesan dan nama atribut
    | mengikuti project_doc/design/07-ux-writing-accessibility.md §4.
    |
    */

    'accepted' => ':Attribute wajib disetujui.',
    'accepted_if' => ':Attribute wajib disetujui bila :other bernilai :value.',
    'active_url' => ':Attribute harus berupa URL yang valid.',
    'after' => ':Attribute harus berupa tanggal setelah :date.',
    'after_or_equal' => ':Attribute harus berupa tanggal setelah atau sama dengan :date.',
    'alpha' => ':Attribute hanya boleh berisi huruf.',
    'alpha_dash' => ':Attribute hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.',
    'alpha_num' => ':Attribute hanya boleh berisi huruf dan angka.',
    'any_of' => ':Attribute tidak valid.',
    'array' => ':Attribute harus berupa daftar.',
    'array_keys' => ':Attribute hanya boleh berisi kunci berikut: :values.',
    'ascii' => ':Attribute hanya boleh berisi huruf, angka, dan simbol standar.',
    'base64' => ':Attribute harus berupa teks Base64 yang valid.',
    'before' => ':Attribute harus berupa tanggal sebelum :date.',
    'before_or_equal' => ':Attribute harus berupa tanggal sebelum atau sama dengan :date.',
    'between' => [
        'array' => ':Attribute harus berisi antara :min sampai :max item.',
        'file' => 'Ukuran :attribute harus antara :min sampai :max kilobita.',
        'numeric' => ':Attribute harus antara :min sampai :max.',
        'string' => ':Attribute harus berisi :min sampai :max karakter.',
    ],
    'boolean' => ':Attribute harus bernilai ya atau tidak.',
    'can' => ':Attribute berisi nilai yang tidak diizinkan.',
    'confirmed' => 'Konfirmasi :attribute tidak sama.',
    'contains' => ':Attribute belum memuat nilai yang wajib ada.',
    'current_password' => 'Password salah.',
    'date' => ':Attribute harus berupa tanggal yang valid.',
    'date_equals' => ':Attribute harus berupa tanggal yang sama dengan :date.',
    'date_format' => ':Attribute harus sesuai format :format.',
    'decimal' => ':Attribute harus memiliki :decimal angka desimal.',
    'declined' => ':Attribute wajib ditolak.',
    'declined_if' => ':Attribute wajib ditolak bila :other bernilai :value.',
    'different' => ':Attribute dan :other harus berbeda.',
    'digits' => ':Attribute harus terdiri dari :digits digit.',
    'digits_between' => ':Attribute harus terdiri dari :min sampai :max digit.',
    'dimensions' => 'Ukuran gambar :attribute tidak sesuai.',
    'distinct' => ':Attribute memiliki nilai ganda.',
    'doesnt_contain' => ':Attribute tidak boleh memuat salah satu dari: :values.',
    'doesnt_end_with' => ':Attribute tidak boleh diakhiri salah satu dari: :values.',
    'doesnt_start_with' => ':Attribute tidak boleh diawali salah satu dari: :values.',
    'email' => ':Attribute harus berupa alamat email yang valid.',
    'encoding' => ':Attribute harus memakai encoding :encoding.',
    'ends_with' => ':Attribute harus diakhiri salah satu dari: :values.',
    'enum' => ':Attribute yang dipilih tidak valid.',
    'exists' => ':Attribute yang dipilih tidak valid.',
    'extensions' => ':Attribute harus berekstensi salah satu dari: :values.',
    'file' => ':Attribute harus berupa file.',
    'filled' => ':Attribute wajib diisi.',
    'gt' => [
        'array' => ':Attribute harus berisi lebih dari :value item.',
        'file' => 'Ukuran :attribute harus lebih dari :value kilobita.',
        'numeric' => ':Attribute harus lebih dari :value.',
        'string' => ':Attribute harus berisi lebih dari :value karakter.',
    ],
    'gte' => [
        'array' => ':Attribute harus berisi :value item atau lebih.',
        'file' => 'Ukuran :attribute harus lebih dari atau sama dengan :value kilobita.',
        'numeric' => ':Attribute harus lebih dari atau sama dengan :value.',
        'string' => ':Attribute harus berisi :value karakter atau lebih.',
    ],
    'hex_color' => ':Attribute harus berupa kode warna heksadesimal yang valid.',
    'image' => ':Attribute harus berupa gambar.',
    'in' => ':Attribute yang dipilih tidak valid.',
    'in_array' => ':Attribute harus ada di :other.',
    'in_array_keys' => ':Attribute harus memuat minimal salah satu kunci berikut: :values.',
    'integer' => ':Attribute harus berupa bilangan bulat.',
    'ip' => ':Attribute harus berupa alamat IP yang valid.',
    'ipv4' => ':Attribute harus berupa alamat IPv4 yang valid.',
    'ipv6' => ':Attribute harus berupa alamat IPv6 yang valid.',
    'json' => ':Attribute harus berupa teks JSON yang valid.',
    'list' => ':Attribute harus berupa daftar.',
    'lowercase' => ':Attribute harus berupa huruf kecil.',
    'lt' => [
        'array' => ':Attribute harus berisi kurang dari :value item.',
        'file' => 'Ukuran :attribute harus kurang dari :value kilobita.',
        'numeric' => ':Attribute harus kurang dari :value.',
        'string' => ':Attribute harus berisi kurang dari :value karakter.',
    ],
    'lte' => [
        'array' => ':Attribute tidak boleh berisi lebih dari :value item.',
        'file' => 'Ukuran :attribute harus kurang dari atau sama dengan :value kilobita.',
        'numeric' => ':Attribute harus kurang dari atau sama dengan :value.',
        'string' => ':Attribute harus berisi :value karakter atau kurang.',
    ],
    'mac_address' => ':Attribute harus berupa alamat MAC yang valid.',
    'max' => [
        'array' => ':Attribute tidak boleh berisi lebih dari :max item.',
        'file' => 'Ukuran :attribute tidak boleh lebih dari :max kilobita.',
        'numeric' => ':Attribute tidak boleh lebih dari :max.',
        'string' => ':Attribute tidak boleh lebih dari :max karakter.',
    ],
    'max_digits' => ':Attribute tidak boleh lebih dari :max digit.',
    'mimes' => ':Attribute harus berupa file bertipe: :values.',
    'mimetypes' => ':Attribute harus berupa file bertipe: :values.',
    'min' => [
        'array' => ':Attribute harus berisi minimal :min item.',
        'file' => 'Ukuran :attribute minimal :min kilobita.',
        'numeric' => ':Attribute minimal :min.',
        'string' => ':Attribute minimal :min karakter.',
    ],
    'min_digits' => ':Attribute minimal :min digit.',
    'missing' => ':Attribute tidak boleh ada.',
    'missing_if' => ':Attribute tidak boleh ada bila :other bernilai :value.',
    'missing_unless' => ':Attribute tidak boleh ada kecuali :other bernilai :value.',
    'missing_with' => ':Attribute tidak boleh ada bila :values diisi.',
    'missing_with_all' => ':Attribute tidak boleh ada bila :values diisi.',
    'multiple_of' => ':Attribute harus kelipatan :value.',
    'not_in' => ':Attribute yang dipilih tidak valid.',
    'not_regex' => 'Format :attribute tidak valid.',
    'numeric' => ':Attribute harus berupa angka.',
    'password' => [
        'letters' => ':Attribute harus memuat minimal satu huruf.',
        'mixed' => ':Attribute harus memuat minimal satu huruf besar dan satu huruf kecil.',
        'numbers' => ':Attribute harus memuat minimal satu angka.',
        'symbols' => ':Attribute harus memuat minimal satu simbol.',
        'uncompromised' => ':Attribute ini pernah muncul dalam kebocoran data. Pilih :attribute lain.',
    ],
    'present' => ':Attribute wajib ada.',
    'present_if' => ':Attribute wajib ada bila :other bernilai :value.',
    'present_unless' => ':Attribute wajib ada kecuali :other bernilai :value.',
    'present_with' => ':Attribute wajib ada bila :values diisi.',
    'present_with_all' => ':Attribute wajib ada bila :values diisi.',
    'prohibited' => ':Attribute tidak boleh diisi.',
    'prohibited_if' => ':Attribute tidak boleh diisi bila :other bernilai :value.',
    'prohibited_if_accepted' => ':Attribute tidak boleh diisi bila :other disetujui.',
    'prohibited_if_declined' => ':Attribute tidak boleh diisi bila :other ditolak.',
    'prohibited_unless' => ':Attribute tidak boleh diisi kecuali :other salah satu dari :values.',
    'prohibits' => ':Attribute melarang :other diisi.',
    'regex' => 'Format :attribute tidak valid.',
    'required' => ':Attribute wajib diisi.',
    'required_array_keys' => ':Attribute wajib memuat isian untuk: :values.',
    'required_if' => ':Attribute wajib diisi bila :other bernilai :value.',
    'required_if_accepted' => ':Attribute wajib diisi bila :other disetujui.',
    'required_if_declined' => ':Attribute wajib diisi bila :other ditolak.',
    'required_unless' => ':Attribute wajib diisi kecuali :other salah satu dari :values.',
    'required_with' => ':Attribute wajib diisi bila :values diisi.',
    'required_with_all' => ':Attribute wajib diisi bila :values diisi.',
    'required_without' => ':Attribute wajib diisi bila :values kosong.',
    'required_without_all' => ':Attribute wajib diisi bila :values semuanya kosong.',
    'same' => ':Attribute harus sama dengan :other.',
    'size' => [
        'array' => ':Attribute harus berisi :size item.',
        'file' => 'Ukuran :attribute harus :size kilobita.',
        'numeric' => ':Attribute harus :size.',
        'string' => ':Attribute harus berisi :size karakter.',
    ],
    'starts_with' => ':Attribute harus diawali salah satu dari: :values.',
    'string' => ':Attribute harus berupa teks.',
    'timezone' => ':Attribute harus berupa zona waktu yang valid.',
    'unique' => ':Attribute sudah dipakai.',
    'uploaded' => ':Attribute gagal diunggah.',
    'uppercase' => ':Attribute harus berupa huruf besar.',
    'url' => ':Attribute harus berupa URL yang valid.',
    'ulid' => ':Attribute harus berupa ULID yang valid.',
    'uuid' => ':Attribute harus berupa UUID yang valid.',

    /*
    |--------------------------------------------------------------------------
    | Pesan khusus per atribut
    |--------------------------------------------------------------------------
    |
    | Format "atribut.aturan" => "pesan". Diisi oleh tiket yang membutuhkannya.
    |
    */

    'custom' => [],

    /*
    |--------------------------------------------------------------------------
    | Nama atribut
    |--------------------------------------------------------------------------
    |
    | Nama field yang tampil di pesan, dalam bahasa Indonesia (design/07 §4).
    |
    */

    'attributes' => [
        'late_tolerance_confirmed' => 'konfirmasi toleransi keterlambatan',
        'schedules_confirmed' => 'konfirmasi jadwal praktik',
        'practice_schedules' => 'jadwal praktik',
        'practice_schedules.*.id' => 'jadwal praktik',
        'practice_schedules.*.day_of_week' => 'hari',
        'practice_schedules.*.start_time' => 'jam mulai',
        'practice_schedules.*.end_time' => 'jam selesai',
        'practice_schedules.*.session_duration_minutes' => 'durasi sesi',
        'practice_schedules.*.default_capacity' => 'kuota default',
        'practice_schedules.*.is_active' => 'status aktif',
        'doctor_id' => 'dokter',
        'day_of_week' => 'hari',
        'start_time' => 'jam mulai',
        'end_time' => 'jam selesai',
        'session_duration_minutes' => 'durasi sesi',
        'default_capacity' => 'kuota default',
        'date' => 'tanggal',
        'reason' => 'alasan',
        'late_after_minutes' => 'toleransi keterlambatan',
        'name' => 'nama lengkap',
        'phone' => 'nomor HP',
        'password' => 'password',
        'password_confirmation' => 'konfirmasi password',
        'consent_accepted' => 'persetujuan penyimpanan dan pemrosesan data',
        'consent_text_id' => 'teks persetujuan',
        'relationship_to_account' => 'hubungan keluarga',
        'nik' => 'NIK',
        'birth_date' => 'tanggal lahir',
        'gender' => 'jenis kelamin',
        'address' => 'alamat',
        'branch_name' => 'nama cabang',
        'timezone' => 'zona waktu',
        'is_active' => 'status aktif',
        'display_name' => 'nama tampil dokter',
        'speciality' => 'spesialisasi',
        'branch_ids' => 'cabang',
        'branch_ids.*' => 'cabang',
        'branch_id' => 'cabang',
        'valid_days' => 'masa berlaku',
    ],

];
