<?php

use App\Models\ConsentText;
use App\Models\Patient;
use App\Models\User;

/**
 * MT-T11.6-01 (D-238 butir 3, DL-52, design/04-components/01-buttons-forms.md §1, DESIGN.md aturan 10): tombol dan kolom isian bawaan (`ui/button`,
 * `ui/input`) bertinggi 44px di ponsel (390px) dan 40px di ≥768px. Dibuktikan pada halaman Masuk dan Daftar akun.
 */
beforeEach(function () {
    ConsentText::factory()->create(['title' => 'Persetujuan Data', 'body' => 'Isi persetujuan uji.', 'version' => 1, 'is_active' => true]);
});

it('D-238 butir 3: Masuk dan Daftar — kolom isian dan tombol kirim >= 44px di 390px, 40px di >= 768px', function (string $path) {
    $heights = <<<'JS'
() => {
    const input = [...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox])')].map((e) => e.offsetHeight);
    const button = [...document.querySelectorAll('button[type=submit]')].map((e) => e.offsetHeight);
    return [...input, ...button];
}
JS;

    // Pola K1 (06-testing-pola-browser.md §Pola K1: satu kunjungan, tiga lebar [D-111]): satu `visit`, tiap lebar `resize` + `refresh`.
    $page = visit($path);
    foreach ([[390, 44], [768, 40], [1440, 40]] as [$width, $expected]) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $sizes = $page->script($heights);

        expect($sizes)->not->toBeEmpty("lebar {$width}");
        foreach ($sizes as $size) {
            expect($size)->toBe($expected, "lebar {$width}, {$path}");
        }
    }
})->with(['/login', '/register']);

it('D-238 butir 3, design/04-components/01-buttons-forms.md §4: trigger Select (filter Role di admin/users) sejajar dengan kolom isian — 44px di 390px, 40px di >= 768px', function () {
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin);

    $page = visit('/admin/users');
    foreach ([[390, 44], [768, 40], [1440, 40]] as [$width, $expected]) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script("() => document.getElementById('user-role-filter').offsetHeight"))->toBe($expected, "lebar {$width} Select")
            ->and($page->script("() => document.querySelector('input[type=search], input[name=q]').offsetHeight"))->toBe($expected, "lebar {$width} Input");
    }
});

it('D-245: tombol ikon (menu titik tiga anggota keluarga) — 44x44 di 390px, 40x40 di >= 768px, tanpa scroll horizontal', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $member = Patient::factory()->create(['account_user_id' => $owner->id]);
    $this->actingAs($owner);

    $page = visit('/family-members');
    foreach ([[390, 44], [768, 40], [1440, 40]] as [$width, $expected]) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $box = $page->script("() => { const e = document.querySelector('[data-test=\"family-member-menu-{$member->id}\"]'); return [e.offsetWidth, e.offsetHeight]; }");

        expect($box)->toBe([$expected, $expected], "lebar {$width}");
        $page->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    }
});
