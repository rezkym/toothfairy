<?php

use Illuminate\Support\Str;

return [

    /*
    | Perantara yang dipercaya mengirim alamat asli pengunjung (X-Forwarded-*), dibaca middleware TrustProxies bawaan Laravel [D-472, D-553, D-589].
    | Env TRUSTED_PROXIES: alamat atau CIDR dipisah koma; kosong = tanpa perantara (header palsu diabaikan).
    | `*`, `**`, `REMOTE_ADDR`, dan CIDR dengan netmask nol dalam bentuk apa pun (mis. `0.0.0.0/0`, `::/0`, `0.0.0.0/00`) dibuang: semuanya setara mempercayai semua pengirim sehingga pembatas berbasis IP dapat diakali.
    | Hasilnya selalu array agar cabang wildcard TrustProxies tidak pernah terpakai.
    */
    'proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))),
        fn (string $entry): bool => $entry !== '' && ! in_array($entry, ['*', '**', 'REMOTE_ADDR'], true) && ! (str_contains($entry, '/') && (int) Str::after($entry, '/') === 0),
    )),

];
