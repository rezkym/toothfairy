<?php

use App\Enums\FamilyRelationship;
use App\Models\Patient;
use App\Models\User;

/**
 * AUTH-16, AUTH-18; halaman `patient/family-members/index` (design/06 §3, teks D-71),
 * daftar baris design/04 §7.2, sheet design/04 §8.2, field design/04 §2.1, kontrak D-70.
 */
function familyOwner(): User
{
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Siti Aminah']);
    test()->actingAs($owner);

    return $owner;
}

function familySelf(User $owner): Patient
{
    return Patient::query()->where('account_user_id', $owner->id)
        ->where('relationship_to_account', FamilyRelationship::Self)->firstOrFail();
}

function familyPage(int $width = 1440): mixed
{
    return visit('/family-members')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('AUTH-16, D-71: h1, judul halaman, tombol utama, dan baris diri sendiri', function () {
    $self = familySelf(familyOwner());

    familyPage()
        ->assertTitleContains('Anggota keluarga')
        ->assertScript('document.querySelector("main h1").textContent', 'Anggota keluarga')
        ->assertSeeIn('@add-family-member-button', 'Tambah anggota')
        ->assertSeeIn("@family-member-{$self->id}", 'Siti Aminah')
        ->assertSeeIn("@family-member-{$self->id}", 'Diri sendiri')
        ->assertSeeIn("@family-member-{$self->id}", 'SA')
        ->assertSeeIn("[data-test=\"family-member-{$self->id}\"] [data-slot=\"badge\"]", $self->medical_record_number)
        ->assertDontSeeIn("@family-member-{$self->id}", 'Lahir');
});

it('AUTH-16, design/06 §3: hanya diri sendiri menampilkan kalimat state kosong', function () {
    familyOwner();

    familyPage()->assertSee('Tambahkan anggota keluarga agar bisa didaftarkan dari akun ini.');
});

it('AUTH-16, design/06 §3: anggota tampil dengan label hubungan server dan tanggal lahir ringkas, tanpa state kosong', function () {
    $owner = familyOwner();
    $member = Patient::factory()->create([
        'account_user_id' => $owner->id, 'name' => 'Budi Santoso',
        'relationship_to_account' => FamilyRelationship::Child, 'birth_date' => '2010-06-08',
    ]);

    familyPage()
        ->assertSeeIn("@family-member-{$member->id}", 'Budi Santoso')
        ->assertSeeIn("@family-member-{$member->id}", 'Anak')
        ->assertSeeIn("@family-member-{$member->id}", 'Lahir 8 Jun 2010')
        ->assertSeeIn("@family-member-{$member->id}", $member->medical_record_number)
        ->assertDontSee('Tambahkan anggota keluarga agar bisa didaftarkan dari akun ini.');
});

it('AUTH-16, D-71: sheet tambah berisi judul, field opsional bertanda, dan tombol Simpan + Kembali', function () {
    familyOwner();

    familyPage()
        ->click('@add-family-member-button')
        ->assertSeeIn('[role="dialog"]', 'Tambah anggota keluarga')
        ->assertSeeIn('label[for="name"]', 'Nama lengkap')
        ->assertDontSeeIn('label[for="name"]', '(opsional)')
        ->assertSeeIn('label[for="relationship_to_account"]', 'Hubungan keluarga (opsional)')
        ->assertSeeIn('label[for="nik"]', 'NIK (opsional)')
        ->assertSeeIn('label[for="birth_date"]', 'Tanggal lahir (opsional)')
        ->assertSeeIn('label[for="gender"]', 'Jenis kelamin (opsional)')
        ->assertSeeIn('label[for="address"]', 'Alamat (opsional)')
        ->assertAttribute('#birth_date', 'type', 'date')
        ->assertSeeIn('@save-family-member-button', 'Simpan')
        ->assertSeeIn('@cancel-family-member-button', 'Kembali')
        ->assertSeeIn('[role="dialog"] button .sr-only', 'Tutup');
});

it('AUTH-16, TC-39 bagian data: tambah anggota menampilkan toast, baris baru, dan No. RM', function () {
    $owner = familyOwner();

    $page = familyPage()
        ->click('@add-family-member-button')
        ->fill('#name', 'Rina Aminah')
        ->press('@save-family-member-button')
        ->assertSee('Anggota keluarga Rina Aminah berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $member = Patient::query()->where('account_user_id', $owner->id)->where('name', 'Rina Aminah')->firstOrFail();
    expect($member->relationship_to_account)->toBe(FamilyRelationship::Other);

    $page->assertSeeIn("@family-member-{$member->id}", 'Rina Aminah')
        ->assertSeeIn("@family-member-{$member->id}", 'Lainnya')
        ->assertSeeIn("@family-member-{$member->id}", $member->medical_record_number)
        ->assertDontSee('Tambahkan anggota keluarga agar bisa didaftarkan dari akun ini.');
});

it('AUTH-16, design/04 §2.1: galat tampil di bawah field dengan aria-describedby dan fokus ke field pertama', function () {
    $owner = familyOwner();

    familyPage()
        ->click('@add-family-member-button')
        ->fill('#nik', '123')
        ->press('@save-family-member-button')
        ->assertSeeIn('#name-error', 'Nama lengkap wajib diisi.')
        ->assertAttribute('#name', 'aria-invalid', 'true')
        ->assertAttribute('#name', 'aria-describedby', 'name-error')
        ->assertSeeIn('#nik-error', 'NIK harus terdiri dari 16 digit.')
        ->assertAttribute('#nik', 'aria-describedby', 'nik-error')
        ->assertScript('document.activeElement.id', 'name')
        ->assertPresent('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(1);
});

it('AUTH-18, D-71: menu baris membuka sheet "Lengkapi identitas {nama}" berisi nilai saat ini', function () {
    $owner = familyOwner();
    $member = Patient::factory()->create([
        'account_user_id' => $owner->id, 'name' => 'Budi Santoso', 'relationship_to_account' => FamilyRelationship::Child,
        'nik' => '0012345678901234', 'birth_date' => '2010-06-08', 'gender' => 'male', 'address' => 'Alamat lama',
    ]);

    familyPage()
        ->assertAttribute("@family-member-menu-{$member->id}", 'aria-label', 'Menu Budi Santoso')
        ->click("@family-member-menu-{$member->id}")
        ->click('Lengkapi identitas')
        ->assertSeeIn('[role="dialog"]', 'Lengkapi identitas Budi Santoso')
        ->assertSeeIn('[role="dialog"]', $member->medical_record_number)
        ->assertMissing('#name')
        ->assertSeeIn('label[for="nik"]', 'NIK (opsional)')
        ->assertSeeIn('label[for="birth_date"]', 'Tanggal lahir (opsional)')
        ->assertSeeIn('label[for="gender"]', 'Jenis kelamin (opsional)')
        ->assertSeeIn('label[for="address"]', 'Alamat (opsional)')
        ->assertValue('#nik', '0012345678901234')
        ->assertValue('#birth_date', '2010-06-08')
        ->assertSeeIn('#gender', 'Laki-laki')
        ->assertValue('#address', 'Alamat lama')
        ->assertSeeIn('@save-identity-button', 'Simpan')
        ->assertSeeIn('@cancel-identity-button', 'Kembali');
});

it('AUTH-18, D-70: menyimpan identitas menampilkan toast dan mengubah data pasien', function () {
    $self = familySelf(familyOwner());

    familyPage()
        ->click("@family-member-menu-{$self->id}")
        ->click('Lengkapi identitas')
        ->fill('#address', 'Jl. Melati 5')
        ->fill('#nik', '0012345678901234')
        ->press('@save-identity-button')
        ->assertSee("Identitas {$self->name} berhasil diperbarui.")
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect($self->refresh()->address)->toBe('Jl. Melati 5')->and($self->nik)->toBe('0012345678901234');
});

it('design/07 §5: sheet mengurung fokus, Esc menutup, dan fokus kembali ke pemicu', function () {
    $self = familySelf(familyOwner());

    $page = familyPage()
        ->click("@family-member-menu-{$self->id}")
        ->click('Lengkapi identitas')
        ->assertPresent('[role="dialog"]');

    for ($i = 0; $i < 12; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "family-member-menu-{$self->id}");
});

it('08-testing §5A: keyboard — Enter pada tombol utama membuka sheet tambah, form terkirim dengan Enter, fokus kembali ke pemicu', function () {
    $owner = familyOwner();

    $page = familyPage();
    $page->script('() => document.querySelector(\'[data-test="add-family-member-button"]\').focus()');
    $page->keys('@add-family-member-button', ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true)
        ->fill('#name', 'Dodi Aminah')
        ->keys('#name', ['Enter'])
        ->assertSee('Anggota keluarga Dodi Aminah berhasil ditambahkan.');

    expect(Patient::query()->where('account_user_id', $owner->id)->where('name', 'Dodi Aminah')->exists())->toBeTrue();

    // Sheet tertutup setelah sukses; fokus kembali ke pemicu dengan cincin fokus terlihat (design/04 §8.1, design/07 §5).
    $page->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-family-member-button');
    expect($page->script('() => getComputedStyle(document.activeElement).boxShadow'))->not->toBe('none');
});

it('NFR-01, design/03 §3: halaman keluarga tanpa scroll horizontal dan tepat satu h1 terlihat', function () {
    $owner = familyOwner();
    Patient::factory()->create(['account_user_id' => $owner->id, 'name' => 'Anggota Dengan Nama Yang Cukup Panjang Sekali', 'birth_date' => '2010-06-08']);

    $page = visit('/family-members');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="patient-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Anggota keluarga');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="add-family-member-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}"); // design/04 §1: ponsel (<768px, design/02 §11) 44px

        $page->click('@add-family-member-button')->assertPresent('[role="dialog"]');
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});
