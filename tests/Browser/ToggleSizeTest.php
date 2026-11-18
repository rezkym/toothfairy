<?php

use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\ToothConditionSeeder;

/**
 * MT-T11.10-03 (D-251 butir 4, D-238 butir 3, D-245; design/04 §1, design/07 §5): pemakai toggle/segmented — dialog pindah akun
 * pasien, saklar mode odontogram, dan filter laporan — memakai item 44px di ponsel dan 40px mulai 768px, tanpa scroll horizontal
 * dan tanpa meluap dari layar di 390/768/1440. Fixture mandiri (file test lain tidak dimuat pada proses paralel).
 */
const TOGGLE_SELECTORS = [
    'pindah akun' => '[role="dialog"] [data-slot="toggle-group-item"]',
    'odontogram' => '[data-test="odontogram-mode"] [data-slot="toggle-group-item"]',
    'laporan' => '[data-test="report-period"] [data-slot="toggle-group-item"]',
];

/** @return array<int, array{h: float, l: float, r: float}> */
function toggleBoxes(mixed $page, string $selector): array
{
    return $page->script("() => [...document.querySelectorAll('{$selector}')].map((el) => { const r = el.getBoundingClientRect(); return { h: r.height, l: r.left, r: r.right }; })");
}

/** Dokter di Cabang Utama dengan satu pasien berakun, satu pendaftaran, dan satu kunjungan; login sebagai dokter. */
function toggleFixture(): array
{
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctorUser->doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctorUser->doctor->id, 'branch_id' => $branch->id]);
    $owner = User::factory()->create();
    $patient = Patient::factory()->create(['account_user_id' => $owner->id, 'relationship_to_account' => FamilyRelationship::Child]);
    $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);
    $visit = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => '2036-11-10 03:00:00']);
    test()->actingAs($doctorUser);

    return [$patient, $visit];
}

function assertToggleLayout(mixed $page, string $name, int $width): void
{
    $boxes = toggleBoxes($page, TOGGLE_SELECTORS[$name]);
    $expected = $width < 768 ? 44 : 40;

    expect($boxes)->not->toBeEmpty("{$name} {$width}");
    foreach ($boxes as $box) {
        expect((int) round($box['h']))->toBe($expected, "{$name} lebar {$width}")
            ->and($box['l'])->toBeGreaterThanOrEqual(0, "{$name} lebar {$width}")
            ->and($box['r'])->toBeLessThanOrEqual($width, "{$name} lebar {$width}");
    }
    expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("{$name} lebar {$width}");
}

it('D-251 butir 4: dialog "Pindahkan ke akun lain" — segmented Akun tujuan 44px di ponsel, 40px ≥768px', function () {
    [$patient] = toggleFixture();

    foreach ([390, 768, 1440] as $width) {
        $page = visit("/staff/patients/{$patient->id}")->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->click('@patient-menu')->click('Pindahkan ke akun lain')->assertPresent('@account-target-new')->wait(0.5);
        assertToggleLayout($page, 'pindah akun', $width);
        $page->screenshot(filename: "m11103-pindah-akun-{$width}");
    }
});

it('D-251 butir 4: saklar mode odontogram — item 44px di ponsel, 40px ≥768px, tidak meluap', function () {
    test()->seed(ToothConditionSeeder::class);
    [, $visit] = toggleFixture();

    foreach ([390, 768, 1440] as $width) {
        $page = visit("/staff/visits/{$visit->id}?tab=odontogram")->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@odontogram-mode');
        assertToggleLayout($page, 'odontogram', $width);
        $page->screenshot(filename: "m11103-odontogram-{$width}");
    }
});

it('D-251 butir 4: filter laporan — segmented Periode 44px di ponsel, 40px ≥768px, tidak meluap', function () {
    toggleFixture();

    foreach ([390, 768, 1440] as $width) {
        $page = visit('/staff/reports?date_from=2036-11-10&date_to=2036-11-16')->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent('@report-period');
        assertToggleLayout($page, 'laporan', $width);
        $page->screenshot(filename: "m11103-laporan-{$width}");
    }
});
