<?php

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\User;
use Carbon\CarbonImmutable;

require_once __DIR__.'/DateFieldHelpers.php';

/**
 * D-766 (design/04-components/01-buttons-forms.md §9): isian jam formulir `TimeInput` selalu 24 jam `HH.mm` di semua peramban. Kontrol `type="time"`
 * mengikuti bahasa peramban dan di peramban berbahasa Inggris (AS) tampil "02:30 PM"; karena itu setiap kunjungan di sini memakai Chrome berlocale
 * `en-US` secara eksplisit. Bentuk dan ukuran isian ada di FormDateFieldTest; di sini format yang tampil, ketikan petugas, dan nilai yang tersimpan.
 */
const FTI_SETTLED = '() => { const dialog = document.querySelector(\'[role="dialog"]\'); return dialog !== null && dialog.getAttribute("data-state") === "open" && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

/** Tidak ada penanda AM/PM di isian jam mana pun yang tampil. */
const FTI_NO_MERIDIEM = '() => [...document.querySelectorAll(\'input:not([type="hidden"])\')].every((input) => !/AM|PM/i.test(input.value))';

it('D-766: formulir "Buat sesi manual" di Chrome en-US — mengetik 1430 tampil 14.30 tanpa AM/PM dan tersimpan 14:30', function () {
    test()->travelTo(CarbonImmutable::parse('2036-11-09 03:00:00', 'UTC'));
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => 15]);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    $page = visit('/staff/sessions?date=2036-11-10')->withLocale('en-US')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('@add-session-button')->assertScript(FTI_SETTLED)
        ->assertAttribute('#start_time', 'placeholder', '--.--')
        ->assertAttribute('#start_time', 'inputmode', 'numeric')
        ->typeSlowly('#start_time', '1430', 20)
        ->typeSlowly('#end_time', '1600', 20)
        ->assertValue('#start_time', '14.30')
        ->assertValue('#end_time', '16.00')
        ->assertScript(FTI_NO_MERIDIEM, true)
        ->fill('#capacity', '4')
        ->press('@save-session-button')
        ->assertSee('Sesi manual berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]');

    $session = AppointmentSession::query()->sole();
    expect($session->starts_at->toIso8601ZuluString())->toBe('2036-11-10T07:30:00Z')
        ->and($session->ends_at->toIso8601ZuluString())->toBe('2036-11-10T09:00:00Z')
        ->and($session->state)->toBe(SessionState::Open);
    $page->assertSeeIn("@session-{$session->id}", '14.30–16.00 WIB')->assertNoJavaScriptErrors();
});

it('D-766: isian jam yang tidak sah dikirim apa adanya dan server menolaknya di bawah isian, tanpa mengubahnya menjadi jam lain', function () {
    test()->travelTo(CarbonImmutable::parse('2036-11-09 03:00:00', 'UTC'));
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => 15]);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    visit('/staff/sessions?date=2036-11-10')->withLocale('en-US')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('@add-session-button')->assertScript(FTI_SETTLED)
        ->typeSlowly('#start_time', '2400', 20)
        ->typeSlowly('#end_time', '1600', 20)
        ->fill('#capacity', '4')
        ->press('@save-session-button')
        ->assertScript('document.querySelector("#start_time-error") !== null', true)
        ->assertValue('#start_time', '24.00')
        ->assertAttribute('#start_time', 'aria-invalid', 'true')
        ->assertPresent('[role="dialog"]');

    expect(AppointmentSession::query()->count())->toBe(0);
});

/** Posisi kursor isian jam, `awal:akhir`, dibaca dari peramban. */
const FTI_CARET = '() => { const input = document.querySelector("#start_time"); return input.selectionStart + ":" + input.selectionEnd; }';

it('D-767: tombol sungguhan di Chrome en-US — angka pertama 3-9 menjadi 08., Backspace di belakang titik menghapus angka sebelum titik dan kursor tidak loncat', function () {
    // Tombol ditekan lewat keyboard Playwright (`keys`), bukan dengan menyetel nilai lewat skrip, karena yang dibuktikan adalah kursor
    // di peramban sungguhan: jsdom hanya membuktikan logika penyuntingan.
    test()->travelTo(CarbonImmutable::parse('2036-11-09 03:00:00', 'UTC'));
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => 15]);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    visit('/staff/sessions?date=2036-11-10')->withLocale('en-US')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('@add-session-button')->assertScript(FTI_SETTLED)
        ->keys('#start_time', ['8'])
        ->assertValue('#start_time', '08.')
        ->assertScript(FTI_CARET, '3:3')
        ->keys('#start_time', ['3', '0'])
        ->assertValue('#start_time', '08.30')
        ->assertScript(FTI_CARET, '5:5')
        ->keys('#start_time', ['ArrowLeft', 'ArrowLeft'])
        ->assertScript(FTI_CARET, '3:3')
        ->keys('#start_time', ['Backspace'])
        ->assertValue('#start_time', '0.30')
        ->assertScript(FTI_CARET, '1:1')
        ->keys('#start_time', ['9'])
        ->assertValue('#start_time', '09.30')
        ->assertScript(FTI_CARET, '3:3')
        // Panah kanan, bukan End: di macOS End menggulir halaman dan tidak memindahkan kursor isian.
        ->keys('#start_time', ['ArrowRight', 'ArrowRight', 'Backspace', 'Backspace'])
        ->assertValue('#start_time', '09.')
        ->assertScript(FTI_CARET, '3:3')
        ->keys('#start_time', ['Backspace'])
        ->assertValue('#start_time', '0')
        ->assertScript(FTI_CARET, '1:1')
        ->keys('#start_time', ['Backspace', '8', 'Period', 'Shift+Semicolon'])
        ->assertValue('#start_time', '08.')
        ->assertScript(FTI_CARET, '3:3')
        // Penjaga hijau (bukan bukti merah): Delete di depan titik tidak mengubah teks dan kursor ("0|.30"), lalu seleksi ".30"
        // dihapus dengan Backspace sehingga kursor berada di belakang titik dan "45" menjadi "08.45".
        ->keys('#start_time', ['3', '0', 'ArrowLeft', 'ArrowLeft', 'Backspace'])
        ->assertValue('#start_time', '0.30')
        ->assertScript(FTI_CARET, '1:1')
        ->keys('#start_time', ['Delete'])
        ->assertValue('#start_time', '0.30')
        ->assertScript(FTI_CARET, '1:1')
        ->keys('#start_time', ['8', 'ArrowLeft', 'Shift+ArrowRight', 'Shift+ArrowRight', 'Shift+ArrowRight'])
        ->assertValue('#start_time', '08.30')
        ->assertScript(FTI_CARET, '2:5')
        ->keys('#start_time', ['Backspace'])
        ->assertValue('#start_time', '08.')
        ->assertScript(FTI_CARET, '3:3')
        ->keys('#start_time', ['4', '5'])
        ->assertValue('#start_time', '08.45')
        ->assertScript(FTI_CARET, '5:5')
        // Penjaga hijau (bukan bukti merah): angka kelima diabaikan; batas ini dulu dari atribut `maxLength`, sekarang dari `toTyped` (D-768).
        ->keys('#start_time', ['6'])
        ->assertValue('#start_time', '08.45')
        ->assertScript(FTI_CARET, '5:5')
        ->assertScript(FTI_NO_MERIDIEM, true)
        ->assertNoJavaScriptErrors();
});

/** Menaruh isian sementara berisi teks salinan di dalam dialog (di luar dialog fokus dikembalikan Radix) dan menyalinnya lewat keyboard sungguhan. */
const FTI_CLIPBOARD_SOURCE = '(() => { const source = document.createElement("input"); source.id = "clipboard-source"; source.value = "2:30 PM"; document.querySelector(\'[role="dialog"]\').append(source); return true; })()';

it('D-768: tempel "2:30 PM" sungguhan di Chrome en-US tampil apa adanya, tidak menjadi 02.30, dan ditolak server tanpa menyimpan sesi', function () {
    // Tempel lewat keyboard Chrome (salin dari isian sementara, lalu ControlOrMeta+V), supaya yang dibuktikan adalah jalur `paste` peramban
    // beserta teks utuh tanpa pemotongan, bukan `insertText` yang tidak menempuh jalur itu. Isian sementara hanya ada di test ini.
    test()->travelTo(CarbonImmutable::parse('2036-11-09 03:00:00', 'UTC'));
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => 15]);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    visit('/staff/sessions?date=2036-11-10')->withLocale('en-US')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('@add-session-button')->assertScript(FTI_SETTLED)
        ->assertScript(FTI_CLIPBOARD_SOURCE, true)
        ->keys('#clipboard-source', ['ControlOrMeta+A', 'ControlOrMeta+C'])
        ->keys('#start_time', ['ControlOrMeta+V'])
        ->assertValue('#start_time', '2:30 PM')
        ->assertScript('document.querySelector("#clipboard-source").remove() || true', true)
        // `fill` mengirim teks sekaligus (insertText multi-karakter), jalur lain yang dulu dipotong `maxLength`.
        ->fill('#end_time', '02:30 PM')
        ->assertValue('#end_time', '02:30 PM')
        ->fill('#capacity', '4')
        ->press('@save-session-button')
        ->assertScript('document.querySelector("#start_time-error") !== null', true)
        ->assertValue('#start_time', '2:30 PM')
        ->assertAttribute('#start_time', 'aria-invalid', 'true')
        ->assertPresent('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(AppointmentSession::query()->count())->toBe(0);
});

it('D-768: tempel "2:30 PM", urungkan, lalu ulangi sungguhan di Chrome en-US tetap "2:30 PM", tidak menjadi 02.30', function () {
    // Urungkan dan ulangi datang sebagai `historyUndo` dan `historyRedo`, bukan ketikan: teks yang dikembalikan tidak boleh disaring menjadi jam lain.
    test()->travelTo(CarbonImmutable::parse('2036-11-09 03:00:00', 'UTC'));
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => 15]);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    visit('/staff/sessions?date=2036-11-10')->withLocale('en-US')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('@add-session-button')->assertScript(FTI_SETTLED)
        ->assertScript(FTI_CLIPBOARD_SOURCE, true)
        ->keys('#clipboard-source', ['ControlOrMeta+A', 'ControlOrMeta+C'])
        ->keys('#start_time', ['ControlOrMeta+V'])
        ->assertValue('#start_time', '2:30 PM')
        ->keys('#start_time', ['ControlOrMeta+Z'])
        ->assertValue('#start_time', '')
        ->keys('#start_time', ['ControlOrMeta+Shift+Z'])
        ->assertValue('#start_time', '2:30 PM')
        ->assertNoJavaScriptErrors();
});

it('D-768: tempel "2:30 PM", pilih semua, Backspace, lalu urungkan sungguhan di Chrome en-US mengembalikan "2:30 PM", tidak menjadi 02.30', function () {
    test()->travelTo(CarbonImmutable::parse('2036-11-09 03:00:00', 'UTC'));
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => 15]);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    visit('/staff/sessions?date=2036-11-10')->withLocale('en-US')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('@add-session-button')->assertScript(FTI_SETTLED)
        ->assertScript(FTI_CLIPBOARD_SOURCE, true)
        ->keys('#clipboard-source', ['ControlOrMeta+A', 'ControlOrMeta+C'])
        ->keys('#start_time', ['ControlOrMeta+V'])
        ->assertValue('#start_time', '2:30 PM')
        ->keys('#start_time', ['ControlOrMeta+A', 'Backspace'])
        ->assertValue('#start_time', '')
        ->keys('#start_time', ['ControlOrMeta+Z'])
        ->assertValue('#start_time', '2:30 PM')
        ->assertNoJavaScriptErrors();
});

/** Seperti FTI_CLIPBOARD_SOURCE, tetapi satu baris tabel yang disalin: spasi di tepi dan baris baru di akhir ikut tersalin. */
const FTI_CLIPBOARD_TABLE_CELL = '(() => { const source = document.createElement("textarea"); source.id = "clipboard-source"; source.value = " 14:30 \n"; document.querySelector(\'[role="dialog"]\').append(source); return true; })()';

it('D-768: tempel jam yang disalin dengan spasi dan baris baru di tepi sungguhan di Chrome en-US tetap menjadi 14.30 dan tersimpan 14:30', function () {
    test()->travelTo(CarbonImmutable::parse('2036-11-09 03:00:00', 'UTC'));
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska', 'late_after_minutes' => 15]);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    visit('/staff/sessions?date=2036-11-10')->withLocale('en-US')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('@add-session-button')->assertScript(FTI_SETTLED)
        ->assertScript(FTI_CLIPBOARD_TABLE_CELL, true)
        ->keys('#clipboard-source', ['ControlOrMeta+A', 'ControlOrMeta+C'])
        ->keys('#start_time', ['ControlOrMeta+V'])
        ->assertValue('#start_time', '14.30')
        ->assertScript('document.querySelector("#clipboard-source").remove() || true', true)
        ->typeSlowly('#end_time', '1600', 20)
        ->fill('#capacity', '4')
        ->press('@save-session-button')
        ->assertSee('Sesi manual berhasil ditambahkan.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    $session = AppointmentSession::query()->sole();
    expect($session->starts_at->toIso8601ZuluString())->toBe('2036-11-10T07:30:00Z');
});

it('D-766: sheet "Beri delegasi" di Chrome en-US — "Berlaku sampai" tampil 24 jam dan tersimpan 14.30 waktu setempat cabang', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($owner->doctor, $branch)->withCurrentConsent()->create(['name' => 'Sari Asisten']);
    test()->actingAs($owner);
    $validUntil = now('Asia/Makassar')->addDays(10)->setTime(14, 30);

    $page = visit('/staff/delegations')->withLocale('en-US')->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('@grant-delegation-button')->assertScript(FTI_SETTLED)
        ->assertAttribute('#valid_until-time', 'placeholder', '--.--')
        ->click('@field-option-diagnosis');
    pickDate($page, '#valid_until', $validUntil->format('Y-m-d'));
    $page->typeSlowly('#valid_until-time', '1430', 20)
        ->assertValue('#valid_until-time', '14.30')
        ->assertScript(FTI_NO_MERIDIEM, true)
        ->press('@save-delegation-button')
        ->assertSee('Delegasi edit untuk Sari Asisten berhasil diberikan.')
        ->assertMissing('[role="dialog"]');

    $delegation = MedicalEditDelegation::query()->sole();
    expect($delegation->assistant_user_id)->toBe($assistant->id)
        ->and($delegation->valid_until->equalTo($validUntil))->toBeTrue();
    $page->assertSeeIn("@delegation-{$delegation->id}-valid-until", '14.30 WITA')->assertNoJavaScriptErrors();
});
