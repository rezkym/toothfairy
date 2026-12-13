<?php

return [

    /*
    | Perantara yang dipercaya mengirim alamat asli pengunjung (X-Forwarded-*), dibaca middleware TrustProxies bawaan Laravel [D-472, D-553, D-589].
    | Env TRUSTED_PROXIES: alamat atau CIDR dipisah koma; kosong = tanpa perantara (header palsu diabaikan).
    | `*`, `**`, dan `REMOTE_ADDR` dibuang: ketiganya membuat Laravel mempercayai semua pengirim sehingga pembatas berbasis IP dapat diakali.
    | Hasilnya selalu array agar cabang wildcard TrustProxies tidak pernah terpakai.
    */
    'proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))),
        fn (string $entry): bool => $entry !== '' && ! in_array($entry, ['*', '**', 'REMOTE_ADDR'], true),
    )),

];
