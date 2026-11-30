<?php

use App\Enums\FollowUpStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * MED-07, PRD §11.1 Tindak lanjut; tab Kontrol `staff/visits/show` (design/06 §4) — MT-T6.8-02 bagian B, D-190: tab ber-URL
 * `?tab=follow-ups` (design/03 §7) sebelum Visibilitas, dokter pemilik menambah jadwal di sheet (galat 422 "tanggal lampau"
 * nyata di bawah field, design/04 §2.1), mengubah, menandai selesai dan membatalkan lewat dialog (design/04 §8.1) → toast
 * server; asisten hanya-baca (D-188); keyboard + fokus D-114; K1 390/768/1440. Kontrak HTTP (izin, validasi, audit,
 * notifikasi, props) sudah dibuktikan `tests/Feature/FollowUps/*`; isi komponen per elemen di Vitest
 * `resources/js/components/follow-ups/*.test.tsx`: tidak diulang di sini (08 §3 [D-111]). Waktu nyata (browser tanpa travelTo).
 */

/** Dokter "drg. Rina" di Cabang Utama (WIB); kunjungan "Siti Aminah" 10 Nov 2036 10.00 WIB. */
function followUpVisitFixture(): array
{
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $doctor = $doctorUser->doctor()->sole();
    $doctor->update(['display_name' => 'drg. Rina']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'medical_record_number' => 'RM-2036-00001']);
    $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
    $visit = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => '2036-11-10 03:00:00']);

    return [$doctorUser, $visit, $doctor, $branch];
}

/** Tindak lanjut Terjadwal kunjungan `$visit`, `$daysAhead` hari lagi menurut zona cabang (WIB). */
function scheduledFollowUp(Visit $visit, User $creator, int $daysAhead = 7, ?string $note = 'Kontrol tambalan gigi geraham kiri.'): FollowUp
{
    return FollowUp::factory()->create([
        'visit_id' => $visit->id, 'created_by_user_id' => $creator->id, 'note' => $note,
        'due_on' => CarbonImmutable::now('Asia/Jakarta')->addDays($daysAhead)->toDateString(),
    ]);
}

/** "Selasa, 10 November 2026" (design/07 §3) untuk `$daysAhead` hari lagi WIB. */
function followUpDateText(int $daysAhead): string
{
    return CarbonImmutable::now('Asia/Jakarta')->addDays($daysAhead)->locale('id')->translatedFormat('l, j F Y');
}

function followUpTab(Visit $visit, int $width = 1440): mixed
{
    return visit("/staff/visits/{$visit->id}?tab=follow-ups")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

it('MED-07, design/06 §4, design/03 §7, design/04 §2.1 [D-188, D-190 b/d/e], D-288, D-289: tab "Kontrol" ber-URL, kosong; tambah di sheet → 422 tanggal lampau di bawah field + fokus, lalu tersimpan → toast + baris; "Ubah" menyimpan saran', function () {
    [$doctorUser, $visit] = followUpVisitFixture();
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('[data-test="visit-tabs"] a:has-text("Kontrol")')
        ->assertSeeIn('[data-test="visit-tabs"] a[aria-current="page"]', 'Kontrol')
        ->assertScript('window.location.search', '?tab=follow-ups')
        ->assertSeeIn('[data-test="staff-follow-up-list"] h2', 'Jadwal kontrol')
        ->assertSeeIn('@staff-follow-up-list', 'Belum ada jadwal kontrol untuk kunjungan ini.')
        ->assertMissing('@follow-ups-readonly')
        ->click('@add-follow-up-button')
        ->assertSeeIn('[role="dialog"]', 'Tambah jadwal kontrol Siti Aminah')
        ->assertSeeIn('label[for="due_on"]', 'Tanggal kontrol (opsional)')
        ->assertSeeIn('label[for="note"]', 'Saran kontrol (opsional)')
        ->assertSeeIn('#due_on-help', 'Tanggal mengikuti waktu setempat cabang (WIB).');

    // 422 nyata dari server (D-188): tanggal sebelum hari ini menurut zona cabang.
    $page->fill('#due_on', CarbonImmutable::now('Asia/Jakarta')->subDays(2)->toDateString())
        ->press('@save-follow-up-button')
        ->assertSeeIn('#due_on-error', 'Tanggal kontrol tidak boleh sebelum hari ini.')
        ->assertAttribute('#due_on', 'aria-invalid', 'true')
        ->assertScript('document.activeElement.id', 'due_on')
        ->assertPresent('[role="dialog"]')
        ->assertDontSee('berhasil dibuat');
    expect(FollowUp::query()->count())->toBe(0);

    $page->fill('#due_on', CarbonImmutable::now('Asia/Jakarta')->addDays(7)->toDateString())
        ->fill('#note', 'Kontrol tambalan gigi geraham kiri.')
        ->press('@save-follow-up-button')
        ->assertSee('Jadwal kontrol Siti Aminah berhasil dibuat.')
        ->assertMissing('[role="dialog"]')
        ->assertScript('window.location.search', '?tab=follow-ups')
        ->assertNoJavaScriptErrors();

    $followUp = FollowUp::query()->sole();
    expect($followUp)->status->toBe(FollowUpStatus::Scheduled)->note->toBe('Kontrol tambalan gigi geraham kiri.');

    $page->assertSeeIn("@staff-follow-up-{$followUp->id}", followUpDateText(7))
        ->assertSeeIn("@staff-follow-up-{$followUp->id}", 'Terjadwal')
        // D-288: teks "1 jadwal kontrol" dihapus; panel kini tabel tanpa paginator (D-289), jumlah dihitung dari barisnya.
        ->assertScript('() => document.querySelectorAll(\'[data-test="staff-follow-up-table"] tbody tr\').length', 1)
        ->click("@follow-up-edit-{$followUp->id}")
        ->assertSeeIn('[role="dialog"]', 'Ubah jadwal kontrol Siti Aminah')
        ->assertValue('#note', 'Kontrol tambalan gigi geraham kiri.')
        ->fill('#note', 'Kontrol tambalan dan pembersihan karang gigi.')
        ->press('@save-follow-up-button')
        ->assertSee('Jadwal kontrol Siti Aminah berhasil disimpan.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("@staff-follow-up-{$followUp->id}", 'Kontrol tambalan dan pembersihan karang gigi.')
        ->assertScript('document.activeElement.dataset.test', "follow-up-edit-{$followUp->id}");

    expect($followUp->refresh()->note)->toBe('Kontrol tambalan dan pembersihan karang gigi.');
});

it('MED-07, design/04 §7.1/§8.1 [D-188 final, D-190 b/d]: menu baris → "Tandai selesai" dan "Batalkan jadwal kontrol" lewat dialog → toast, badge berubah, baris final tanpa aksi, fokus kembali ke menu', function () {
    [$doctorUser, $visit] = followUpVisitFixture();
    test()->actingAs($doctorUser);
    $done = scheduledFollowUp($visit, $doctorUser, 3);
    $cancelled = scheduledFollowUp($visit, $doctorUser, 10, null);

    $page = followUpTab($visit)
        ->click("@follow-up-menu-{$done->id}")
        ->assertSeeIn('[role="menu"]', 'Tandai selesai')
        ->assertSeeIn('[role="menu"]', 'Batalkan jadwal kontrol')
        ->click('[role="menuitem"]:has-text("Tandai selesai")')
        ->assertSeeIn('[role="dialog"]', 'Tandai jadwal kontrol Siti Aminah selesai?')
        ->assertScript('document.activeElement.textContent', 'Kembali')
        ->press('@confirm-follow-up-status-button')
        ->assertSee('Jadwal kontrol Siti Aminah berhasil disimpan.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("[data-test=\"staff-follow-up-{$done->id}\"] [data-slot=\"badge\"]", 'Selesai')
        ->assertMissing("@follow-up-menu-{$done->id}")
        ->assertMissing("@follow-up-edit-{$done->id}");

    $page->click("@follow-up-menu-{$cancelled->id}")
        ->click('[role="menuitem"]:has-text("Batalkan jadwal kontrol")')
        ->assertSeeIn('[role="dialog"]', 'Batalkan jadwal kontrol Siti Aminah?')
        ->assertSeeIn('[role="dialog"]', 'Pasien akan menerima notifikasi. Jadwal yang dibatalkan tidak dapat diubah lagi.')
        ->assertScript('document.activeElement.textContent', 'Kembali')
        ->press('@cancel-follow-up-status-button')
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "follow-up-menu-{$cancelled->id}");
    expect($cancelled->refresh()->status)->toBe(FollowUpStatus::Scheduled);

    $page->click("@follow-up-menu-{$cancelled->id}")
        ->click('[role="menuitem"]:has-text("Batalkan jadwal kontrol")')
        ->press('@confirm-follow-up-status-button')
        ->assertSee('Jadwal kontrol Siti Aminah berhasil disimpan.')
        ->assertSeeIn("[data-test=\"staff-follow-up-{$cancelled->id}\"] [data-slot=\"badge\"]", 'Dibatalkan')
        // Saran kosong tampil "—" (design/04 §7.1).
        ->assertSeeIn("@staff-follow-up-{$cancelled->id}", '—')
        ->assertMissing("@follow-up-menu-{$cancelled->id}")
        ->assertNoJavaScriptErrors();

    expect($done->refresh()->status)->toBe(FollowUpStatus::Completed)
        ->and($cancelled->refresh()->status)->toBe(FollowUpStatus::Cancelled);
});

it('D-188, D-189, design/04 §1 [D-190 b/d]: asisten dalam scope melihat jadwal kontrol hanya-baca — alert info, tanpa "Tambah jadwal kontrol" dan tanpa aksi baris', function () {
    [$doctorUser, $visit, $doctor, $branch] = followUpVisitFixture();
    $followUp = scheduledFollowUp($visit, $doctorUser);
    test()->actingAs(User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create());

    followUpTab($visit)
        ->assertSeeIn('@follow-ups-readonly', 'Hanya dokter kunjungan yang dapat menambah atau mengubah jadwal kontrol.')
        ->assertSeeIn("@staff-follow-up-{$followUp->id}", 'Kontrol tambalan gigi geraham kiri.')
        ->assertMissing('@add-follow-up-button')
        ->assertMissing("@follow-up-edit-{$followUp->id}")
        ->assertMissing("@follow-up-menu-{$followUp->id}");
});

it('08-testing §5A, design/04 §8.2, design/07 §5, D-114 [D-190]: keyboard — Tab dari tab "Lampiran" ke "Kontrol" + Enter, Tab ke "Tambah jadwal kontrol" bercincin fokus, Enter membuka sheet, Esc mengembalikan fokus', function () {
    [$doctorUser, $visit] = followUpVisitFixture();
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}?tab=files")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors();
    $page->script("() => document.querySelector('[data-test=\"visit-tabs\"] a[aria-current=\"page\"]').focus()");
    $page->keys('[data-test="visit-tabs"] a[aria-current="page"]', ['Tab'])
        ->assertScript('document.activeElement.textContent', 'Kontrol')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="visit-tabs"] a:has-text("Kontrol")', ['Enter'])
        ->assertScript('window.location.search', '?tab=follow-ups')
        ->assertPresent('@add-follow-up-button');

    for ($presses = 0; $presses < 10; $presses++) {
        if ($page->script('() => document.activeElement.dataset.test') === 'add-follow-up-button') {
            break;
        }
        $page->keys('html > body', ['Tab']);
    }
    $page->assertScript('document.activeElement.dataset.test', 'add-follow-up-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys('@add-follow-up-button', ['Enter'])
        ->assertSeeIn('[role="dialog"]', 'Tambah jadwal kontrol Siti Aminah')
        ->assertScript('document.activeElement.id', 'due_on');
    $page->keys('#due_on', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'add-follow-up-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('NFR-01, design/03 §7, design/04 §7.2/§8.2 (K1) [D-190]: tab Kontrol, baris, "Tambah jadwal kontrol" dan sheet rapi di 390/768/1440 tanpa scroll horizontal; kontrol 44/40px, tombol utama penuh lebar di ponsel', function () {
    [$doctorUser, $visit] = followUpVisitFixture();
    test()->actingAs($doctorUser);
    $followUp = scheduledFollowUp($visit, $doctorUser, 7, str_repeat('Kontrol tambalan gigi geraham kiri dan pembersihan. ', 4));

    $page = visit("/staff/visits/{$visit->id}?tab=follow-ups");

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("@staff-follow-up-{$followUp->id}");

        $box = fn (string $selector) => $page->script("() => { const r = document.querySelector('{$selector}').getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; }");
        [$addWidth, $addHeight] = $box('[data-test="add-follow-up-button"]');
        [, $editHeight] = $box("[data-test=\"follow-up-edit-{$followUp->id}\"]");
        [, $menuHeight] = $box("[data-test=\"follow-up-menu-{$followUp->id}\"]");
        $minimum = $width < 768 ? 44 : 40;

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($addHeight)->toBeGreaterThanOrEqual($minimum, "lebar {$width}")
            ->and($editHeight)->toBeGreaterThanOrEqual($minimum, "lebar {$width}")
            ->and($menuHeight)->toBeGreaterThanOrEqual($minimum, "lebar {$width}");
        expect($width < 768 ? $addWidth > $width - 80 : $addWidth < 260)->toBeTrue("lebar {$width}");

        $page->click('@add-follow-up-button')->assertPresent('#due_on');
        [, $dateHeight] = $box('#due_on');
        expect($dateHeight)->toBeGreaterThanOrEqual($minimum, "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width} (sheet)");
    }
});
