<?php

use App\Enums\FamilyRelationship;
use App\Models\Patient;
use App\Models\User;

require_once __DIR__.'/DateFieldHelpers.php';

/**
 * AUTH-16, AUTH-18; halaman `patient/family-members/index` (domains/01-auth-account/ui.md §1 dan §2, teks D-71),
 * daftar baris design/04-components/03-tables-lists.md §Daftar baris dan ringkasan, sheet design/04-components/05-overlays-feedback.md §2, field design/04-components/01-buttons-forms.md §3, kontrak D-70.
 * Isi halaman (judul, h1, tombol, baris, state kosong, label dan nilai sheet) dibuktikan Vitest
 * `pages/patient/family-members/index.test.tsx` [D-402]; di sini hanya alur simpan ke server, galat, fokus, dan ukuran.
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

it('AUTH-16, design/04-components/01-buttons-forms.md §5: galat tampil di bawah field dengan aria-describedby dan fokus ke field pertama', function () {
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

it('design/06-accessibility.md §Fokus keyboard: sheet mengurung fokus, Esc menutup, dan fokus kembali ke pemicu', function () {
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

it('06-testing-pola-browser.md §Keyboard saja: keyboard — Enter pada tombol utama membuka sheet tambah, form terkirim dengan Enter, fokus kembali ke pemicu', function () {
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

    // Sheet tertutup setelah sukses; fokus kembali ke pemicu dengan cincin fokus terlihat (design/04-components/05-overlays-feedback.md §1 dan §2, design/06-accessibility.md §Fokus keyboard).
    $page->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-family-member-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03-layout-navigation.md §3: halaman keluarga tanpa scroll horizontal dan tepat satu h1 terlihat', function () {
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
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}"); // design/04-components/01-buttons-forms.md §1: ponsel (<768px, design/02-design-tokens.md §11) 44px

        $page->click('@add-family-member-button')->assertPresent('[role="dialog"]');
        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});

it('B2, D-493, D-518, domains/01-auth-account/ui.md §4: peringatan pasien mirip lalu "Tetap tambah anggota" menyimpan anggota tanpa menampilkan pasien lain', function () {
    $owner = familyOwner();
    $other = Patient::factory()->create(['name' => 'Dodi', 'birth_date' => '2015-03-10', 'phone' => '6281211112222']);
    $warning = '[role="dialog"] #similar_patient';

    $page = null;
    foreach ([390, 768, 1440] as $width) {
        $page = ($page ?? visit('/family-members'))->resize($width, 700)->refresh()->assertNoJavaScriptErrors()
            ->click('@add-family-member-button')
            ->fill('#name', 'Dodi');
        pickDate($page, '#birth_date', '2015-03-10');
        $page = $page->press('@save-family-member-button')
            ->assertSeeIn($warning, 'Data ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik bila perlu bantuan.')
            ->assertSeeIn('@save-family-member-button', 'Tetap tambah anggota')
            ->assertScript('document.activeElement.id', 'similar_patient')
            ->assertValue('#name', 'Dodi')
            ->assertDontSee($other->medical_record_number);
        expect($page->script("() => { const r = document.querySelector('{$warning}').getBoundingClientRect(); return r.top >= 0 && r.bottom <= window.innerHeight; }"))->toBeTrue("lebar {$width}: peringatan terlihat")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}: tanpa scroll horizontal");
    }
    expect(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(1);

    $page->press('@save-family-member-button')->assertSee('Anggota keluarga Dodi berhasil ditambahkan.')->assertMissing('[role="dialog"]');
    expect(Patient::query()->where('account_user_id', $owner->id)->where('name', 'Dodi')->sole()->id)->not->toBe($other->id);
});

it('PK-21, B1, D-659, domains/01-auth-account/ui.md §4: tambah anggota dengan Nomor HP, kosongkan lewat Lengkapi identitas, dan fokus ke Nomor HP bila format salah', function () {
    $owner = familyOwner();

    $page = familyPage()
        ->click('@add-family-member-button')
        ->assertSee('Nomor HP (opsional)')
        ->assertSee('Tidak dipakai untuk masuk ke akun. Contoh: 0812 3456 7890')
        ->fill('#name', 'Rina Aminah')
        ->fill('#phone', '0812 1111 2222')
        ->press('@save-family-member-button')
        ->assertSee('Anggota keluarga Rina Aminah berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]');

    $member = Patient::query()->where('account_user_id', $owner->id)->where('name', 'Rina Aminah')->firstOrFail();
    expect($member->phone)->toBe('6281211112222');

    $page->click("@family-member-menu-{$member->id}")
        ->click('Lengkapi identitas')
        ->assertValue('#phone', '0812 1111 2222')
        ->fill('#phone', 'abc')
        ->press('@save-identity-button')
        ->assertSeeIn('#phone-error', 'Nomor HP tidak valid. Contoh: 0812 3456 7890.')
        ->assertAttribute('#phone', 'aria-describedby', 'phone-error phone-help')
        ->assertScript('document.activeElement.id', 'phone')
        ->fill('#phone', '')
        ->press('@save-identity-button')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect($member->refresh()->phone)->toBeNull();
});
