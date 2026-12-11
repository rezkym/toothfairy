<?php

use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\ManualPasswordReset;
use App\Models\Patient;
use App\Models\User;

/**
 * AUTH-14, domains/01-auth-account/spec.md §Pemulihan dengan kode reset dari klinik, D-24, D-36; isi halaman domains/01-auth-account/ui.md §1 baris `auth/forgot-password` (link kode reset), `auth/reset-code`,
 * `auth/reset-password`; §4 `staff/patients/show` (menu "Lainnya" → "Reset password") dan §5 `admin/users` (menu baris);
 * design/04-components/01-buttons-forms.md §3 dan §5, design/04-components/02-cards-alerts-badges.md §3, design/04-components/05-overlays-feedback.md §1; design/06-accessibility.md §Fokus keyboard; kontrak backend domains/01-auth-account/backend.md §1 dan §3 [D-204]; teks & aturan tampil D-205.
 * Kontrak status/data/otorisasi sudah di tests/Feature/Auth/ManualPasswordResetTest.php dan isi/galat dialog di Vitest
 * `manual-reset-dialog.test.tsx`; isi halaman `auth/reset-code` dan alert-nya di Vitest `pages/auth/reset-code.test.tsx` [D-402];
 * file ini memeriksa alur ujung-ke-ujung, tata letak terhitung, dan keyboard/fokus (06-testing-pola-browser.md §Kapan Browser dipakai, D-111).
 */
const MRF_PHONE = '6281234567890';
const MRF_CODE = 'K7M2QX9P';
const MRF_NEUTRAL = 'Kode tidak valid atau sudah tidak berlaku. Minta kode baru ke petugas klinik.';
const MRF_CODE_SELECTOR = '[data-test="manual-reset-code"]';

/** Pemilik akun dengan kode aktif MRF_CODE (berlaku 15 menit). */
function mrfOwnerWithCode(): User
{
    $owner = User::factory()->withCurrentConsent()->create(['phone' => MRF_PHONE]);
    $owner->assignRole('patient');
    ManualPasswordReset::factory()->create(['user_id' => $owner->id, 'code_hash' => hash('sha256', MRF_CODE)]);

    return $owner;
}

/** Dokter + pasien berakun (pemilik "Budi Pemilik Akun") dalam scope praktiknya; dokter sudah login. */
function mrfPatientFixture(): array
{
    $staff = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    $owner = User::factory()->create(['name' => 'Budi Pemilik Akun', 'phone' => '6281399990000']);
    $owner->assignRole('patient');
    $patient = Patient::factory()->create([
        'name' => 'Siti Aminah', 'account_user_id' => $owner->id, 'relationship_to_account' => FamilyRelationship::Child,
    ]);
    Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
    $offline = Patient::factory()->create(['name' => 'Pasien Offline', 'account_user_id' => null, 'relationship_to_account' => null,
        'created_by_user_id' => $staff->id]);
    test()->actingAs($staff);

    return [$staff, $patient, $owner, $offline];
}

/** Superadmin yang login + satu akun pasien lain di admin/users. */
function mrfAdminFixture(): array
{
    $admin = User::factory()->withCurrentConsent()->create(['name' => 'Rina Superadmin']);
    $admin->assignRole('superadmin');
    $other = User::factory()->create(['name' => 'Budi Pasien', 'phone' => '628111222333']);
    $other->assignRole('patient');
    test()->actingAs($admin);

    return [$admin, $other];
}

/** Isi dua isian wajib dialog lalu buat kode; menunggu kode tampil. */
function mrfIssueInDialog(mixed $page): mixed
{
    return $page->type('#verification_method', 'Tatap muka, KTP asli')
        ->type('#reason', 'Lupa password')
        ->press('@manual-reset-submit')
        ->assertPresent(MRF_CODE_SELECTOR);
}

function mrfHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

// ---------------------------------------------------------------- auth/forgot-password → auth/reset-code

it('D-36, domains/01-auth-account/ui.md §1: lupa password memuat link "Punya kode reset dari klinik?" di bawah tombol, menuju halaman kode reset', function () {
    $page = visit('/forgot-password')->assertNoJavaScriptErrors()->assertSeeLink('Punya kode reset dari klinik?');

    expect($page->script(<<<'JS'
        () => {
            const button = document.querySelector('[data-test="request-otp-button"]').getBoundingClientRect();
            const link = [...document.querySelectorAll('a')].find((a) => a.textContent.trim() === 'Punya kode reset dari klinik?').getBoundingClientRect();

            return link.top >= button.bottom;
        }
        JS))->toBeTrue();

    $page->click('Punya kode reset dari klinik?')->assertPathIs('/reset-code')->assertNoJavaScriptErrors();
});

it('AUTH-14, domains/01-auth-account/ui.md §1, design/04-components/01-buttons-forms.md §5: kode salah dan nomor tak terdaftar memakai pesan netral di bawah field Kode reset, fokus ke field', function () {
    mrfOwnerWithCode();

    foreach (['0812 3456 7890', '0899 1111 2222'] as $phone) {
        $page = visit('/reset-code')->type('#phone', $phone)->type('#code', 'ABCDEFGH')
            ->press('@verify-reset-code-button')
            ->assertPathIs('/reset-code')
            ->assertSeeIn('#code-error', MRF_NEUTRAL)
            ->assertAttribute('#code', 'aria-invalid', 'true')
            ->assertAttribute('#code', 'aria-describedby', 'code-error code-help')
            ->assertMissing('[data-slot="alert"]')
            ->assertNoJavaScriptErrors();

        $page->assertScript('document.activeElement.id', 'code');
    }
});

it('D-73, design/04-components/01-buttons-forms.md §5: nomor HP berformat salah menampilkan galat di bawah field Nomor HP dan fokus ke field', function () {
    $page = visit('/reset-code')->type('#phone', 'abc')->type('#code', MRF_CODE)
        ->press('@verify-reset-code-button')
        ->assertPathIs('/reset-code')
        ->assertSeeIn('#phone-error', 'Nomor HP tidak valid.')
        ->assertAttribute('#phone', 'aria-invalid', 'true')
        ->assertAttribute('#phone', 'aria-describedby', 'phone-error phone-help')
        ->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'phone');
});

it('AUTH-14, TC-34, D-36: HP + kode benar → buat password baru → masuk ke dashboard dengan toast; kode tidak bisa dipakai lagi', function () {
    $owner = mrfOwnerWithCode();

    visit('/reset-code')
        ->type('#phone', '0812 3456 7890')
        ->type('#code', strtolower(MRF_CODE))
        ->press('@verify-reset-code-button')
        ->assertPathIs('/reset-password')
        ->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="auth-card"] h1', 'Buat password baru')
        ->assertDontSee(MRF_CODE)
        ->fill('password', 'password-baru-aman')
        ->fill('password_confirmation', 'password-baru-aman')
        ->press('@reset-password-button')
        ->assertPathIs('/dashboard')
        ->assertSee('Password Anda berhasil diubah.')
        ->assertNoJavaScriptErrors();

    $this->assertAuthenticatedAs($owner);
    expect(ManualPasswordReset::query()->sole()->used_at)->not->toBeNull();
});

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard, D-114: halaman kode reset bisa dikerjakan dengan keyboard, fokus terlihat', function () {
    mrfOwnerWithCode();

    $page = visit('/reset-code')->assertNoJavaScriptErrors();

    $page->assertScript('document.activeElement.id', 'phone');
    $page->type('#phone', '0812 3456 7890')
        ->keys('#phone', ['Tab'])
        ->assertScript('document.activeElement.id', 'code')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->type('#code', MRF_CODE)
        ->keys('#code', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'verify-reset-code-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Enter'])
        ->assertPathIs('/reset-password')
        ->assertScript('document.activeElement.id', 'password')
        ->assertNoJavaScriptErrors();
});

it('NFR-01, domains/01-auth-account/ui.md §1: halaman kode reset dan lupa password (dengan link) tidak bergulir horizontal di 390/768/1440', function () {
    $page = visit('/reset-code');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSee('Lanjutkan');

        expect($page->script(mrfHorizontalScroll()))->toBeFalse("reset-code lebar {$width}")
            ->and($page->script('() => document.querySelector("#code").offsetHeight'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            // domains/01-auth-account/ui.md §3, D-205: kode reset 24px tabular-nums (ukuran huruf terhitung; penormalan nilai ada di Vitest reset-code).
            ->and($page->script('() => getComputedStyle(document.querySelector("#code")).fontSize'))->toBe('24px', "lebar {$width}")
            ->and(str_contains($page->script('() => getComputedStyle(document.querySelector("#code")).fontVariantNumeric'), 'tabular-nums'))->toBeTrue("lebar {$width}");
    }

    $page->navigate('/forgot-password');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertSee('Punya kode reset dari klinik?');

        expect($page->script(mrfHorizontalScroll()))->toBeFalse("forgot-password lebar {$width}");
    }
});

// ---------------------------------------------------------------- staff/patients/show

it('AUTH-14, D-24, D-205: menu "Lainnya" memuat "Reset password" paling bawah hanya untuk pasien yang punya akun', function () {
    [, $patient, , $offline] = mrfPatientFixture();

    visit("/staff/patients/{$patient->id}")->assertNoJavaScriptErrors()->click('@patient-menu')
        ->assertSeeIn('[role="menu"] [role="menuitem"]:last-child', 'Reset password');
    visit("/staff/patients/{$offline->id}")->assertNoJavaScriptErrors()->click('@patient-menu')
        ->assertSeeIn('[role="menu"]', 'Tautkan ke akun')
        ->assertDontSeeIn('[role="menu"]', 'Reset password');
});

it('AUTH-14, TC-34, D-36, D-205: dialog reset di halaman pasien — isian wajib, kode sekali tampil, tutup membuang kode, fokus ke "Lainnya"', function () {
    [, $patient] = mrfPatientFixture();

    $page = visit("/staff/patients/{$patient->id}")->assertNoJavaScriptErrors()
        ->click('@patient-menu')->click('Reset password')
        ->assertSeeIn('[role="dialog"]', 'Reset password akun Budi Pemilik Akun?')
        ->press('@manual-reset-submit')
        ->assertPresent('#verification_method-error')
        ->assertPresent('#reason-error')
        ->assertAttribute('#verification_method', 'aria-invalid', 'true');

    mrfIssueInDialog($page)
        ->assertSeeIn('[role="dialog"]', 'Kode reset password')
        ->assertSeeIn('[role="dialog"]', 'Berlaku 15 menit, sekali pakai. Serahkan langsung ke pemilik akun.')
        ->assertSeeIn('[role="dialog"]', 'Kode hanya ditampilkan sekali.')
        ->assertSeeIn('@manual-reset-copy', 'Salin')
        ->assertSee('Kode reset password berhasil dibuat.')
        ->assertNoJavaScriptErrors();

    $code = $page->script('() => document.querySelector(\''.MRF_CODE_SELECTOR.'\').textContent');
    expect($code)->toMatch('/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{8}$/')
        ->and(ManualPasswordReset::query()->sole()->code_hash)->toBe(hash('sha256', $code))
        ->and($page->script('() => getComputedStyle(document.querySelector(\''.MRF_CODE_SELECTOR.'\')).fontSize'))->toBe('24px');

    $page->click('@manual-reset-close')
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'patient-menu')
        ->assertDontSee($code);
    expect($page->script('() => JSON.stringify(window.history.state) + location.href + JSON.stringify(localStorage) + JSON.stringify(sessionStorage)'))
        ->not->toContain($code);
});

it('06-testing-pola-browser.md §Keyboard saja, design/06-accessibility.md §Fokus keyboard, D-114: dialog reset bisa dikerjakan dengan keyboard — fokus masuk ke isian, Enter membuat kode, fokus ke Salin, Esc kembali ke pemicu', function () {
    [, $patient] = mrfPatientFixture();

    $page = visit("/staff/patients/{$patient->id}")->assertNoJavaScriptErrors();
    $page->script("() => document.querySelector('[data-test=\"patient-menu\"]').focus()");
    $page->keys('@patient-menu', ['Enter'])->assertSeeIn('[role="menu"]', 'Reset password');
    // keys() memfokuskan elemen sasaran lebih dulu; tekan di body agar fokus tetap di item menu (pola ForgotPasswordFlowTest).
    // Huruf "r" = pencarian ketik bawaan menu Radix → item "Reset password".
    $page->keys('html > body', ['r'])
        ->assertScript('document.activeElement.textContent', 'Reset password');
    $page->keys('html > body', ['Enter'])
        ->assertSeeIn('[role="dialog"]', 'Reset password akun Budi Pemilik Akun?')
        ->assertScript('document.activeElement.id', 'verification_method')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->type('#verification_method', 'Tatap muka')->keys('#verification_method', ['Tab'])
        ->assertScript('document.activeElement.id', 'reason');
    $page->type('#reason', 'Lupa password')->keys('#reason', ['Enter'])
        ->assertPresent(MRF_CODE_SELECTOR)
        ->assertScript('document.activeElement.dataset.test', 'manual-reset-copy')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'patient-menu');
});

// ---------------------------------------------------------------- admin/users

it('AUTH-14, D-24, D-205: admin/users — menu baris "Reset password" untuk akun lain (termasuk staf), tidak ada di baris akun sendiri', function () {
    [$admin, $other] = mrfAdminFixture();
    $doctor = User::factory()->doctor()->create(['name' => 'drg. Rina']);

    $page = visit('/admin/users')->assertNoJavaScriptErrors()
        ->assertMissing("@user-{$admin->id}-menu")
        ->assertAttribute("@user-{$other->id}-menu", 'aria-label', 'Menu Budi Pasien')
        ->assertPresent("@user-{$doctor->id}-menu");

    $page->click("@user-{$doctor->id}-menu")->click('Reset password')
        ->assertSeeIn('[role="dialog"]', 'Reset password akun drg. Rina?');
    mrfIssueInDialog($page)->assertNoJavaScriptErrors();

    expect(ManualPasswordReset::query()->sole()->user_id)->toBe($doctor->id);

    $page->click('@manual-reset-close')->assertScript('document.activeElement.dataset.test', "user-{$doctor->id}-menu");
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1, design/04-components/05-overlays-feedback.md §1: admin/users dan halaman pasien dengan menu reset — tanpa scroll horizontal, target sentuh, dialog dan kode muat di layar', function () {
    [, $other] = mrfAdminFixture();

    $page = visit('/admin/users');

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();

        expect($page->script(mrfHorizontalScroll()))->toBeFalse("users lebar {$width}")
            ->and($page->script("() => document.querySelector('[data-test=\"user-{$other->id}-menu\"]').offsetHeight"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}");

        $page->click("@user-{$other->id}-menu")->click('Reset password');
        mrfIssueInDialog($page);

        expect($page->script('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }'))->toBeTrue("lebar {$width}")
            ->and($page->script('() => { const c = document.querySelector(\''.MRF_CODE_SELECTOR.'\'); return c.scrollWidth <= c.clientWidth; }'))->toBeTrue("lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="manual-reset-copy"]\').offsetHeight'))->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");

        $page->click('@manual-reset-close')->assertMissing('[role="dialog"]');
    }
});
