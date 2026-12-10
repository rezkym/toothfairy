<?php

use App\Actions\Consents\CreateConsentTextVersion;
use App\Enums\ConsentType;
use App\Models\ConsentText;
use App\Models\User;

// D-547 (06-testing.md): versi teks persetujuan factory memakai aturan aplikasi yang sama dengan CreateConsentTextVersion:
// versi terbesar jenis itu + 1, 1 bila belum ada (11-admin-settings/data.md §2).

it('D-547: tiga teks factory sekali buat berversi 1, 2, 3 dan teks aplikasi berikutnya berversi 4', function () {
    $versions = ConsentText::factory()->count(3)->create()->pluck('version')->all();
    $next = app(CreateConsentTextVersion::class)->handle(ConsentType::PrivacyNotice, 'Judul', 'Isi', User::factory()->create());

    expect($versions)->toBe([1, 2, 3])->and($next->version)->toBe(4);
});

it('D-547: versi eksplisit dihormati dan ikut menentukan versi berikutnya (terbesar ditambah satu)', function () {
    $explicit = ConsentText::factory()->create(['version' => 7]);
    $fromFactory = ConsentText::factory()->create();
    $fromApplication = app(CreateConsentTextVersion::class)->handle(ConsentType::PrivacyNotice, 'Judul', 'Isi', User::factory()->create());

    expect($explicit->version)->toBe(7)->and($fromFactory->version)->toBe(8)->and($fromApplication->version)->toBe(9);
});

it('D-547: make dan raw belum berversi dan tidak menyentuh basis data sampai factory menyimpan', function () {
    $made = ConsentText::factory()->make();
    $raw = ConsentText::factory()->raw();

    expect($made->version)->toBeNull()->and($raw['version'])->toBeNull();
    $this->assertDatabaseCount('consent_texts', 0);
});
