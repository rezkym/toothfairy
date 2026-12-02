<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * D-340, D-341, D-342 (design/03 §7, design/06 §4): `staff/patients/show` dua kolom ≥1024px — panel kiri satu Card
 * (profil, menu tegak bagian, blok Identitas dan Kontak & akun), kolom kanan isi bagian; Ringkasan = kartu "Pendaftaran
 * mendatang" + "Kunjungan terakhir". Di bawah 1024px satu kolom: panel di atas, menu bagian menjadi baris geser.
 * Kontrak props sudah dibuktikan `tests/Feature/Patients/StaffPatientSummaryTest.php`, elemen per komponen di Vitest
 * (`patient-profile-panel`, `patient-info-list`, `patient-summary`, `patient-tabs`); di sini hanya yang butuh peramban:
 * posisi kolom, orientasi menu, target sentuh, scroll horizontal, urutan fokus, dan tautan antarhalaman.
 */

/**
 * Dokter Cabang Utama (login sebagai asistennya, D-266): pasien "Siti Aminah" punya satu pendaftaran mendatang (Terdaftar) dan empat
 * kunjungan lampau (tiga terbaru tampil di Ringkasan).
 *
 * @return array{0: User, 1: Patient, 2: array<int, Visit>}
 */
function profileLayoutFixture(): array
{
    $staff = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $staff->doctor->update(['display_name' => 'drg. Rina']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama']);
    DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    $owner = User::factory()->create(['name' => 'Budi Pemilik Akun', 'phone' => '6281399990000']);
    $patient = Patient::factory()->create([
        'name' => 'Siti Aminah', 'phone' => '6281234567890', 'medical_record_number' => 'RM-2036-00001', 'nik' => '1234567890123456',
        'birth_date' => '1990-01-02', 'gender' => 'female', 'address' => 'Jalan Fiktif 1', 'account_user_id' => $owner->id,
    ]);

    $upcoming = AppointmentSession::factory()->create([
        'doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id,
        'starts_at' => '2036-12-20 01:00:00', 'ends_at' => '2036-12-20 05:00:00',
    ]);
    Appointment::factory()->create([
        'patient_id' => $patient->id, 'appointment_session_id' => $upcoming->id, 'status' => AppointmentStatus::Registered,
    ]);

    $visits = [];
    foreach (['2036-08-10 03:00:00', '2036-09-10 03:00:00', '2036-10-10 03:00:00', '2036-11-10 03:00:00'] as $startedAt) {
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id,
            'starts_at' => $startedAt, 'ends_at' => CarbonImmutable::parse($startedAt)->addHour(),
        ]);
        $appointment = Appointment::factory()->create([
            'patient_id' => $patient->id, 'appointment_session_id' => $session->id, 'status' => AppointmentStatus::Completed,
        ]);
        $visits[] = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => $startedAt]);
    }

    // D-266: tombol "Daftarkan ke sesi" hanya untuk yang boleh walk-in; dokter tidak, jadi login sebagai asisten dokter itu.
    test()->actingAs(User::factory()->assistantOf($staff->doctor, $branch)->withCurrentConsent()->create(['name' => 'Asisten Rina']));

    return [$staff, $patient, $visits];
}

function profileLayoutPage(Patient $patient, int $width = 1440): mixed
{
    return visit("/staff/patients/{$patient->id}")->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

/** Kotak (kiri, kanan, atas, bawah, lebar, tinggi) elemen `data-test`, dibulatkan agar tahan selisih subpiksel. */
function profileBox(mixed $page, string $selector): array
{
    return $page->script(<<<JS
        () => {
            const r = document.querySelector('{$selector}').getBoundingClientRect();

            return {left: Math.round(r.left), right: Math.round(r.right), top: Math.round(r.top), bottom: Math.round(r.bottom), width: Math.round(r.width), height: Math.round(r.height)};
        }
        JS);
}

it('D-340, design/03 §7: ≥1024px (1440 dan 1024) panel kiri dan isi kanan berdampingan, sejajar di atas; panel selebar kolom samping, bukan separuh layar', function () {
    [, $patient] = profileLayoutFixture();

    foreach ([1440, 1024] as $width) {
        $page = profileLayoutPage($patient, $width)->assertPresent('@patient-profile-panel')->assertPresent('@patient-content');
        $panel = profileBox($page, '[data-test="patient-profile-panel"]');
        $content = profileBox($page, '[data-test="patient-content"]');

        expect($panel['right'])->toBeLessThanOrEqual($content['left'], "lebar {$width}: panel di kiri isi")
            ->and(abs($panel['top'] - $content['top']))->toBeLessThanOrEqual(2, "lebar {$width}: atas sejajar")
            ->and($panel['width'])->toBe($width >= 1280 ? 320 : 288, "lebar {$width}")
            ->and($panel['width'])->toBeLessThanOrEqual((int) ($width * 0.4), "lebar {$width}")
            ->and($content['width'])->toBeGreaterThan($panel['width'], "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});

it('D-340, design/03 §7: <1024px (768 dan 390) satu kolom — panel di atas isi, selebar kolom yang sama, tanpa scroll horizontal', function () {
    [, $patient] = profileLayoutFixture();

    foreach ([768, 390] as $width) {
        $page = profileLayoutPage($patient, $width)->assertPresent('@patient-profile-panel');
        $panel = profileBox($page, '[data-test="patient-profile-panel"]');
        $content = profileBox($page, '[data-test="patient-content"]');

        expect($panel['bottom'])->toBeLessThanOrEqual($content['top'] + 1, "lebar {$width}: panel di atas isi")
            ->and($panel['left'])->toBe($content['left'], "lebar {$width}")
            ->and($panel['width'])->toBe($content['width'], "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});

it('D-340, design/03 §7, design/07 §5: menu bagian tegak di ≥1024px (kiri sama, atas bertambah) dan satu baris geser di <1024px; target sentuh 44px ponsel / 40px desktop', function () {
    [, $patient] = profileLayoutFixture();
    $links = <<<'JS'
        () => [...document.querySelectorAll('[data-test="patient-tabs"] a')].map((a) => {
            const r = a.getBoundingClientRect();

            return {
                left: Math.round(r.left), top: Math.round(r.top), height: Math.round(r.height),
                chevron: getComputedStyle(a.querySelector('svg:last-child')).display,
                shadow: getComputedStyle(a).boxShadow,
            };
        })
        JS;

    foreach ([1440, 1024, 768, 390] as $width) {
        $page = profileLayoutPage($patient, $width);
        $boxes = $page->script($links);

        expect($boxes)->toHaveCount(4, "lebar {$width}")
            ->and($page->script('() => [...document.querySelectorAll(\'[data-test="patient-tabs"] a\')].map((a) => a.textContent.trim()).join("|")'))
            ->toBe('Ringkasan|Kunjungan|Lampiran|Kontrol', "lebar {$width}");

        if ($width < 1024) {
            expect($boxes[0]['shadow'])->not->toBe($boxes[1]['shadow']);
        } else {
            $shadowless = $page->script('() => getComputedStyle(document.querySelector(\'[data-test="patient-profile-panel"]\')).boxShadow');
            expect($boxes[0]['shadow'])->toBe($shadowless);
        }

        foreach ($boxes as $index => $box) {
            expect($box['height'])->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width} tautan {$index}");

            if ($width >= 1024) {
                expect($box['chevron'])->toBe('block');
                expect($box['left'])->toBe($boxes[0]['left'], "lebar {$width} tautan {$index}: tegak lurus")
                    ->and($box['top'])->toBeGreaterThanOrEqual($index === 0 ? 0 : $boxes[$index - 1]['top'] + 40, "lebar {$width} tautan {$index}");
            } else {
                expect($box['chevron'])->toBe('none');
                expect($box['top'])->toBe($boxes[0]['top'], "lebar {$width} tautan {$index}: satu baris");
            }
        }
    }
});

it('D-340, D-341: panel memuat nama (h1 ≥1024px), badge No. RM, meta "umur · jenis kelamin", blok Identitas dan Kontak & akun yang tidak bisa dilipat', function () {
    [, $patient] = profileLayoutFixture();
    $age = CarbonImmutable::parse('1990-01-02', 'Asia/Jakarta')->age;

    $page = profileLayoutPage($patient)
        ->assertScript("document.querySelector('main h1').textContent", 'Siti Aminah')
        ->assertSeeIn('@patient-rm-badge', 'RM-2036-00001')
        ->assertSeeIn('@patient-meta', "{$age} th · Perempuan")
        ->assertDontSeeIn('@patient-meta', 'Akun')
        ->assertSeeIn('[data-test="patient-info-identity"] h2', 'Identitas')
        ->assertSeeIn('[data-test="patient-info-contact"] h2', 'Kontak & akun')
        ->assertSeeIn('@patient-info-value-nik', '1234567890123456')
        ->assertSeeIn('@patient-info-value-phone', '0812 3456 7890')
        ->assertSeeIn('@patient-info-value-account', 'Budi Pemilik Akun')
        ->assertMissing('[data-test="patient-profile-panel"] details, [data-test="patient-info-identity"] [aria-expanded], [data-test="patient-info-contact"] [aria-expanded]')
        ->assertSeeIn('@register-session-button', 'Daftarkan ke sesi');

    expect($page->script('() => document.querySelectorAll(\'[data-test="patient-profile-panel"] [data-slot="card"]\').length'))->toBe(0)
        ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1);
});

it('D-341, D-342: Ringkasan = "Pendaftaran mendatang" lalu "Kunjungan terakhir" (3 terbaru); "Lihat semua kunjungan" membuka tab Kunjungan', function () {
    [, $patient, $visits] = profileLayoutFixture();

    $page = profileLayoutPage($patient)
        ->assertSeeIn('[data-test="patient-upcoming"] h2', 'Pendaftaran mendatang')
        ->assertSeeIn('@patient-upcoming', 'drg. Rina')
        ->assertSeeIn('@patient-upcoming', 'Cabang Utama')
        ->assertSeeIn('@patient-upcoming', 'Terdaftar')
        ->assertSeeIn('[data-test="patient-recent-visits"] h2', 'Kunjungan terakhir');

    expect($page->script('() => [...document.querySelectorAll(\'[data-test^="patient-recent-visit-"]\')].map((row) => row.dataset.test)'))
        ->toBe(["patient-recent-visit-{$visits[3]->id}", "patient-recent-visit-{$visits[2]->id}", "patient-recent-visit-{$visits[1]->id}"])
        ->and($page->script('() => document.querySelector(\'[data-test="patient-upcoming"]\').compareDocumentPosition(document.querySelector(\'[data-test="patient-recent-visits"]\')) & Node.DOCUMENT_POSITION_FOLLOWING ? true : false'))->toBeTrue();

    $page->click('Lihat semua kunjungan')
        ->assertScript('window.location.search', '?tab=visits')
        ->assertSeeIn('[data-test="patient-tabs"] a[aria-current="page"]', 'Kunjungan')
        ->assertMissing('@patient-upcoming');
});

it('D-341: baris pendaftaran mendatang membuka detail pendaftaran, baris kunjungan terakhir membuka staff/visits/show', function () {
    [, $patient, $visits] = profileLayoutFixture();

    $page = profileLayoutPage($patient)->click("[data-test=\"patient-recent-visit-{$visits[3]->id}\"] a")
        ->assertPathIs("/staff/visits/{$visits[3]->id}");

    $appointmentId = Appointment::query()->where('patient_id', $patient->id)->where('status', AppointmentStatus::Registered)->value('id');
    $page = profileLayoutPage($patient)->click("[data-test=\"patient-upcoming-{$appointmentId}\"] a")
        ->assertPathIs("/staff/appointments/{$appointmentId}");
});

it('08-testing §5A, design/07 §5, D-114, D-340: urutan Tab = urutan visual — "Lainnya", "Daftarkan ke sesi", lalu menu bagian; fokus terlihat', function () {
    [, $patient] = profileLayoutFixture();

    $page = profileLayoutPage($patient);

    $page->script("() => document.querySelector('[data-test=\"patient-menu\"]').focus()");
    $page->keys('@patient-menu', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'register-session-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@register-session-button', ['Tab'])
        ->assertScript('document.activeElement.textContent.trim()', 'Ringkasan')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="patient-tabs"] a[aria-current="page"]', ['Tab'])
        ->assertScript('document.activeElement.textContent.trim()', 'Kunjungan')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('D-340 NFR-01: Ringkasan tanpa scroll horizontal di 390/768/1024/1440 dan hanya satu h1 terlihat', function () {
    [, $patient] = profileLayoutFixture();

    foreach ([390, 768, 1024, 1440] as $width) {
        $page = profileLayoutPage($patient, $width)->assertPresent('@patient-recent-visits');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}");
    }
});
