<?php

// Karakterisasi D-278 dan D-433: judul HTML awal mengikuti nama aplikasi.
it('D-278, D-433: judul HTML halaman Masuk mengikuti konfigurasi nama aplikasi', function () {
    config(['app.name' => 'Klinik Uji Nama']);

    $html = $this->get('/login')->assertOk()->getContent();
    preg_match_all('/<title\b[^>]*>(.*?)<\/title>/is', $html, $titles);

    expect($titles[1])->toBe(['Klinik Uji Nama']);
});
