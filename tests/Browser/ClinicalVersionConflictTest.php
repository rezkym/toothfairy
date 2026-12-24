<?php

use App\Actions\MedicalRecords\SaveFollowUp;
use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Actions\MedicalRecords\SaveOdontogram;
use App\Actions\Periodontal\SavePeriodontalTooth;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\PeriodontalMeasurement;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\ToothConditionSeeder;

require_once __DIR__.'/AssistantCalendarHelpers.php';

/**
 * PK-40, domains/06-clinical-records/spec.md §4.18: layar yang memegang versi simpanan klinis. Aturan per layar sudah
 * dibuktikan Vitest; di sini hanya yang butuh server dan peramban sungguhan.
 */

/**
 * Dokter "drg. Rina" di Cabang Utama (WIB); kunjungan "Siti Aminah" 10 Nov 2036.
 *
 * @return array{0: User, 1: Visit}
 */
function versionVisitFixture(): array
{
    test()->seed(ToothConditionSeeder::class);
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $doctor = $doctorUser->doctor()->sole();
    $doctor->update(['display_name' => 'drg. Rina']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $patient = Patient::factory()->create(['name' => 'Siti Aminah', 'medical_record_number' => 'RM-2036-00001']);
    $visit = Visit::factory()->create([
        'appointment_id' => Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id])->id,
        'started_at' => '2036-11-10 03:00:00',
    ]);

    return [$doctorUser, $visit];
}

const VERSION_CONFLICT_TEXT = 'Catatan sudah diubah orang lain. Salin isian Anda bila masih diperlukan, lalu muat ulang.';

/**
 * Panel probing tenang: animasinya selesai dan gulir halus ke panggung sudah sampai. Ditunggu sebelum klik pertama di panel:
 * Playwright mengulang klik pada tombol yang masih bergerak dengan menggulir paksa, sehingga pesan bisa keluar layar.
 */
const PROBING_PANEL_SETTLED = <<<'JS'
    (() => {
        const panel = document.querySelector('[data-test="periodontal-probing"]');
        const stage = document.querySelector('[data-test="odontogram-stage"]');

        return panel !== null
            && panel.getAnimations({ subtree: true }).every((animation) => animation.playState !== 'running')
            && Math.abs(stage.getBoundingClientRect().top - parseFloat(getComputedStyle(stage).scrollMarginTop)) <= 1;
    })()
    JS;

/** Pesan terlihat seluruhnya di viewport dan halaman tidak bergulir horizontal. */
function assertMessageInView(mixed $page, string $dataTest): void
{
    $page->assertScript("(() => { const box = document.querySelector('[data-test=\"{$dataTest}\"]').getBoundingClientRect(); return box.top >= 0 && box.bottom <= window.innerHeight; })()")
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
}

function assertActiveTabFocused(mixed $page): void
{
    $page->assertScript('document.activeElement.matches(\'[data-test="visit-tabs"] [aria-current="page"]\')');
}

/** Draf "Karies (berlubang)" permukaan oklusal pada gigi 36 lewat layar detail gigi. */
function draftCariesOn36(mixed $page): mixed
{
    return $page->click('@tooth-36')->assertSeeIn('[data-test="tooth-detail"] h3', 'Gigi 36')
        ->click('@condition-group-pathology')
        ->click('[data-test="tooth-inspector"] label:has-text("Karies (berlubang)")')
        ->click('@surface-occlusal')
        ->press('@apply-tooth-condition-button')->press('@tooth-detail-back')->assertMissing('@tooth-detail');
}

/** @return list<array{int, string}> */
function storedConditions(Visit $visit): array
{
    return OdontogramEntry::query()->active()->where('visit_id', $visit->id)->with('toothCondition')->orderBy('tooth_number')->get()
        ->map(fn (OdontogramEntry $entry): array => [$entry->tooth_number, $entry->toothCondition->code])->all();
}

/** Kedalaman poket tersimpan (aktif) gigi 16, terurut. */
function storedDepthsOf16(Visit $visit): array
{
    return PeriodontalMeasurement::query()->active()->where('visit_id', $visit->id)->where('tooth_number', 16)
        ->orderBy('probing_depth_mm')->pluck('probing_depth_mm')->all();
}

/** Kedalaman poket tersimpan (aktif) per gigi. */
function storedPocketDepths(Visit $visit): array
{
    return PeriodontalMeasurement::query()->active()->where('visit_id', $visit->id)->orderBy('tooth_number')
        ->pluck('probing_depth_mm', 'tooth_number')->all();
}

it('PK-40, domains/07-odontogram/spec.md §4.5: gigi 17 dan 16 diisi cepat lalu langsung pindah halaman dari menu — keduanya tersimpan dan pengguna tidak ditarik kembali', function () {
    [$doctorUser, $visit] = versionVisitFixture();
    test()->actingAs($doctorUser);

    $panel = '[data-test="periodontal-probing"]';
    $page = visit("/staff/visits/{$visit->id}?tab=odontogram")->resize(1440, 900)->refresh()->assertNoJavaScriptErrors()
        ->click('label:has-text("Pemeriksaan Periodontal")')
        ->assertSeeIn($panel.' h3', 'Gigi 18')
        ->assertScript(PROBING_PANEL_SETTLED)
        ->click('@probing-next')
        ->assertSeeIn($panel.' h3', 'Gigi 17')
        ->click($panel.' button:text-is("3")')
        ->click('@probing-next')
        ->assertSeeIn($panel.' h3', 'Gigi 16')
        ->click($panel.' button:text-is("4")')
        ->click('[data-slot="sidebar"] a:has-text("Pasien")');

    // Menunggu kedua kiriman selesai: entri resource baru muncul sesudah jawaban diterima.
    $page->assertScript('performance.getEntriesByType("resource").filter((entry) => entry.name.includes("/periodontal/")).length', 2)
        ->assertScript('window.location.pathname', '/staff/patients')
        ->assertMissing('@visit-tabs')
        // Penjaga makna test: kiriman gigi 16 memang berangkat sesudah halaman lain diminta.
        ->assertScript('(() => { const at = (part) => performance.getEntriesByType("resource").find((entry) => entry.name.includes(part)).startTime; return at("/periodontal/16") > at("/staff/patients"); })()')
        ->assertNoJavaScriptErrors();

    expect(storedPocketDepths($visit))->toBe([16 => 4, 17 => 3]);
});

it('PK-40, domains/07-odontogram/ui.md §5: odontogram yang sudah disimpan orang lain ditolak, draf tetap, "Muat ulang" menampilkan isi terbaru lalu "Simpan" berhasil', function (int $width) {
    [$doctorUser, $visit] = versionVisitFixture();
    test()->actingAs($doctorUser);

    $page = draftCariesOn36(visit("/staff/visits/{$visit->id}?tab=odontogram")->resize($width, 900)->refresh()->assertNoJavaScriptErrors());

    app(SaveOdontogram::class)->handle($visit, [[
        'tooth_number' => 11, 'surface' => null, 'note' => null,
        'tooth_condition_id' => ToothCondition::query()->where('code', 'mobile')->sole()->id,
    ]], $doctorUser, 0);

    $page->press('@save-odontogram-button')
        ->assertSeeIn('@odontogram-error', VERSION_CONFLICT_TEXT)
        ->assertScript('document.activeElement.dataset.test', 'odontogram-error')
        ->assertSeeIn('@tooth-36', 'CAR');
    assertMessageInView($page, 'odontogram-error');

    // Klik kedua tetap ditolak sampai halaman dimuat ulang.
    $page->press('@save-odontogram-button')->assertSeeIn('@odontogram-error', VERSION_CONFLICT_TEXT);
    expect(storedConditions($visit))->toBe([[11, 'mobile']]);

    $page->click('[data-test="odontogram-error"] button:has-text("Muat ulang")')
        ->assertMissing('@odontogram-error')
        ->assertSeeIn('@tooth-11', 'GYG')
        ->assertAttribute('@tooth-36', 'aria-label', 'Gigi 36, belum ada kondisi');
    assertActiveTabFocused($page);

    draftCariesOn36($page)->press('@save-odontogram-button')
        ->assertSee('Odontogram Siti Aminah berhasil disimpan.')
        ->assertMissing('@odontogram-error')
        ->assertNoJavaScriptErrors();
    expect(storedConditions($visit))->toBe([[11, 'mobile'], [36, 'caries']]);
})->with([390, 768, 1440]);

it('PK-40, domains/07-odontogram/ui.md §5: gigi periodontal yang sudah disimpan orang lain berhenti disimpan, gigi lain tetap tersimpan, "Muat ulang" lalu simpan berhasil', function (int $width) {
    [$doctorUser, $visit] = versionVisitFixture();
    test()->actingAs($doctorUser);
    $panel = '[data-test="periodontal-probing"]';
    $openTooth16 = fn (mixed $page): mixed => $page->click('label:has-text("Pemeriksaan Periodontal")')
        ->assertSeeIn($panel.' h3', 'Gigi 18')
        ->assertScript(PROBING_PANEL_SETTLED)
        ->click('@probing-next')->assertSeeIn($panel.' h3', 'Gigi 17')
        ->click('@probing-next')->assertSeeIn($panel.' h3', 'Gigi 16');

    $page = $openTooth16(visit("/staff/visits/{$visit->id}?tab=odontogram")->resize($width, 900)->refresh()->assertNoJavaScriptErrors());

    app(SavePeriodontalTooth::class)->handle($visit, 16, [
        'base_version' => 0,
        'sites' => [['site' => 'mid_buccal', 'probing_depth_mm' => 6]],
    ], $doctorUser);

    $page->click($panel.' button:text-is("4")')
        ->assertSeeIn('@probing-status', 'Gigi 16: '.VERSION_CONFLICT_TEXT);
    assertMessageInView($page, 'probing-status');

    // Ponsel: area sentuh tautan sekurangnya 44×44px (design/06-accessibility.md §area sentuh), jadi 21px dari tengahnya masih tautan itu.
    if ($width === 390) {
        $page->assertScript(<<<'JS'
            () => {
                const link = [...document.querySelectorAll('[data-test="probing-status"] button')].find((button) => button.textContent === 'Muat ulang');
                const box = link.getBoundingClientRect();
                const x = box.x + box.width / 2;
                const y = box.y + box.height / 2;

                return [[0, -21], [0, 21], [-21, 0], [21, 0]].filter(([dx, dy]) => document.elementFromPoint(x + dx, y + dy) !== link).map(([dx, dy]) => `${dx},${dy}`).join(' ');
            }
            JS, '');
    }

    $page->click('@probing-next')->assertSeeIn($panel.' h3', 'Gigi 15')
        ->click($panel.' button:text-is("3")')
        ->assertSeeIn('@probing-status', 'Tersimpan.')
        ->assertSeeIn('@probing-status', 'Gigi 16: '.VERSION_CONFLICT_TEXT)
        ->click('@probing-close')
        ->assertMissing('@periodontal-probing')
        ->assertSeeIn('@periodontal-conflict', 'Gigi 16: '.VERSION_CONFLICT_TEXT);
    assertMessageInView($page, 'periodontal-conflict');
    expect(storedDepthsOf16($visit))->toBe([6]);

    $page->click('[data-test="periodontal-conflict"] button:has-text("Muat ulang")')
        ->assertMissing('@periodontal-conflict');
    assertActiveTabFocused($page);

    $openTooth16($page)->click($panel.' button:text-is("4")')
        ->assertSeeIn('@probing-status', 'Tersimpan.')
        ->assertDontSee(VERSION_CONFLICT_TEXT)
        ->assertNoJavaScriptErrors();
    expect(storedDepthsOf16($visit))->toBe([4, 6]);
})->with([390, 768, 1440]);

it('PK-40, domains/06-clinical-records/ui.md §2.1: rekam medis yang sudah disimpan orang lain ditolak, isian tetap, "Muat ulang" lalu "Simpan" berhasil — juga dua kali berturut-turut oleh orang yang sama', function (int $width) {
    [$doctorUser, $visit] = versionVisitFixture();
    test()->actingAs($doctorUser);
    $record = fn (): MedicalRecord => MedicalRecord::query()->where('visit_id', $visit->id)->sole();
    $requests = 'performance.getEntriesByType("resource").filter((entry) => entry.name.includes("/medical-record")).length';

    $page = visit("/staff/visits/{$visit->id}")->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
        ->fill('#complaint', 'Gigi ngilu saat minum dingin');

    app(SaveMedicalRecord::class)->handle($visit, ['diagnosis' => 'Pulpitis'], $doctorUser, 0);

    $page->press('@save-medical-record-button')
        ->assertSeeIn('@medical-record-conflict', VERSION_CONFLICT_TEXT)
        ->assertScript('document.activeElement.dataset.test', 'medical-record-conflict')
        ->assertValue('#complaint', 'Gigi ngilu saat minum dingin');
    assertMessageInView($page, 'medical-record-conflict');

    // Klik kedua tetap ditolak walau props halaman sudah memuat catatan orang lain.
    $page->press('@save-medical-record-button')
        ->assertScript($requests, 2)
        ->assertSeeIn('@medical-record-conflict', VERSION_CONFLICT_TEXT);
    expect($record()->only('diagnosis', 'complaint', 'version'))->toBe(['diagnosis' => 'Pulpitis', 'complaint' => null, 'version' => 1]);

    $page->click('[data-test="medical-record-conflict"] button:has-text("Muat ulang")')
        ->assertMissing('@medical-record-conflict')
        ->assertValue('#diagnosis', 'Pulpitis')
        ->assertValue('#complaint', '');
    assertActiveTabFocused($page);

    $page->fill('#complaint', 'Gigi ngilu')->press('@save-medical-record-button')
        ->assertScript($requests, 3)
        ->assertMissing('@medical-record-conflict')
        ->fill('#complaint', 'Gigi ngilu sejak kemarin')->press('@save-medical-record-button')
        ->assertScript($requests, 4)
        ->assertMissing('@medical-record-conflict')
        ->assertNoJavaScriptErrors();
    expect($record()->only('diagnosis', 'complaint', 'version'))->toBe(['diagnosis' => 'Pulpitis', 'complaint' => 'Gigi ngilu sejak kemarin', 'version' => 3]);
})->with([390, 768, 1440]);

/** Jadwal kontrol "Kontrol tambalan" 18 Nov 2036 milik dokter kunjungan. */
function versionFollowUp(Visit $visit, User $doctorUser): FollowUp
{
    return app(SaveFollowUp::class)->handle($visit, null, ['due_on' => '2036-11-18', 'note' => 'Kontrol tambalan'], $doctorUser);
}

it('PK-40, domains/06-clinical-records/ui.md §2.3: ubah jadwal kontrol yang sudah diubah orang lain ditolak di sheet, "Muat ulang" lalu "Simpan" berhasil', function (int $width) {
    [$doctorUser, $visit] = versionVisitFixture();
    $followUp = versionFollowUp($visit, $doctorUser);
    test()->actingAs($doctorUser);

    $page = visit("/staff/visits/{$visit->id}?tab=follow-ups")->resize($width, 900)->refresh()->assertNoJavaScriptErrors()
        ->click("@follow-up-edit-{$followUp->id}")
        ->fill('#note', 'Ketikan dokter');

    app(SaveFollowUp::class)->handle($visit, $followUp, ['note' => 'Diubah orang lain', 'base_version' => $followUp->version], $doctorUser);

    $page->press('@save-follow-up-button')
        ->assertSeeIn('@follow-up-status-error', VERSION_CONFLICT_TEXT)
        ->assertScript('document.activeElement.dataset.test', 'follow-up-status-error')
        ->assertValue('#note', 'Ketikan dokter');
    assertMessageInView($page, 'follow-up-status-error');
    expect($followUp->fresh()->note)->toBe('Diubah orang lain');

    $page->click('[data-test="follow-up-status-error"] button:has-text("Muat ulang")')
        ->assertMissing('@follow-up-status-error')
        ->assertMissing('#note')
        ->assertScript('window.location.search', '?tab=follow-ups')
        ->assertSee('Diubah orang lain');
    assertActiveTabFocused($page);

    $page->click("@follow-up-edit-{$followUp->id}")
        ->assertValue('#note', 'Diubah orang lain')
        ->fill('#note', 'Ketikan dokter')
        ->press('@save-follow-up-button')
        ->assertMissing('#note')
        ->assertNoJavaScriptErrors();
    expect($followUp->fresh()->note)->toBe('Ketikan dokter');
})->with([390, 768, 1440]);

it('PK-40, domains/06-clinical-records/ui.md §2.3: "Tandai selesai" pada jadwal yang sudah diubah orang lain ditolak di dialog, sesudah "Muat ulang" berhasil', function (int $width) {
    [$doctorUser, $visit] = versionVisitFixture();
    $followUp = versionFollowUp($visit, $doctorUser);
    test()->actingAs($doctorUser);
    $openDialog = fn (mixed $page): mixed => $page->click("@follow-up-menu-{$followUp->id}")
        ->click('[role="menuitem"]:has-text("Tandai selesai")')
        ->assertPresent('@confirm-follow-up-status-button');

    $page = $openDialog(visit("/staff/visits/{$visit->id}?tab=follow-ups")->resize($width, 900)->refresh()->assertNoJavaScriptErrors());

    app(SaveFollowUp::class)->handle($visit, $followUp, ['note' => 'Diubah orang lain', 'base_version' => $followUp->version], $doctorUser);

    $page->press('@confirm-follow-up-status-button')
        ->assertSeeIn('@follow-up-status-error', VERSION_CONFLICT_TEXT)
        ->assertScript('document.activeElement.dataset.test', 'follow-up-status-error');
    assertMessageInView($page, 'follow-up-status-error');
    expect($followUp->fresh()->status->value)->toBe('scheduled');

    $page->click('[data-test="follow-up-status-error"] button:has-text("Muat ulang")')
        ->assertMissing('@follow-up-status-error')
        ->assertMissing('@confirm-follow-up-status-button')
        ->assertSee('Diubah orang lain');
    assertActiveTabFocused($page);

    $openDialog($page)->press('@confirm-follow-up-status-button')
        ->assertMissing('@confirm-follow-up-status-button')
        ->assertMissing("@follow-up-menu-{$followUp->id}")
        ->assertNoJavaScriptErrors();
    expect($followUp->fresh()->status->value)->toBe('completed');
})->with([390, 768, 1440]);

it('PK-40, domains/08-assistant-calendar/ui-panels.md §3.11: simpan wizard atas catatan yang sudah diubah dokter ditolak, "Muat ulang" lalu "Simpan" berhasil', function (int $width) {
    calFreezeClock();
    [$assistant, $doctor, , , $appointments] = calFixture(['Siti Aminah' => AppointmentStatus::InService]);
    $appointment = $appointments['Siti Aminah'];
    [$visit, $record] = calExamFixture($assistant, $doctor, $appointment, SaveMedicalRecord::DELEGABLE_FIELDS);
    $next = CAL_WIZARD.' button:has-text("Lanjut")';
    $previous = CAL_WIZARD.' button:has-text("Sebelumnya")';
    $save = CAL_WIZARD.' button:has-text("Simpan")';

    $page = calPage($width)->click(calCard($appointment))->assertPresent(CAL_DETAIL)
        ->click('button:has-text("Edit catatan pemeriksaan")')->assertPresent(CAL_WIZARD)
        ->fill('#wizard-complaint', 'Ketikan asisten')
        ->click($next)->assertPresent('#wizard-diagnosis')
        ->click($next)->assertPresent('#wizard-medication')
        ->click($next)->assertPresent('#wizard-summary')
        ->fill('#wizard-summary', 'Ringkasan asisten');

    app(SaveMedicalRecord::class)->handle($visit, ['findings' => 'Diubah dokter'], $doctor->user, $record->version);

    $page->click($save)
        ->assertSeeIn('@wizard-conflict', VERSION_CONFLICT_TEXT)
        ->assertScript('document.activeElement.dataset.test', 'wizard-conflict')
        ->assertValue('#wizard-summary', 'Ringkasan asisten');
    assertMessageInView($page, 'wizard-conflict');
    expect($record->fresh()->only('complaint', 'findings', 'summary'))->toBe(['complaint' => 'Sakit gigi lama', 'findings' => 'Diubah dokter', 'summary' => null]);

    $page->click('[data-test="wizard-conflict"] button:has-text("Muat ulang")')
        ->assertMissing('@wizard-conflict')
        ->assertValue('#wizard-summary', '')
        ->assertScript('document.activeElement.textContent', 'Ringkasan, Rekomendasi & Visibilitas')
        ->fill('#wizard-summary', 'Ringkasan asisten')
        ->click($previous)->assertPresent('#wizard-medication')
        ->click($previous)->assertPresent('#wizard-diagnosis')
        ->click($previous)->assertValue('#wizard-findings', 'Diubah dokter')
        ->assertValue('#wizard-complaint', 'Sakit gigi lama')
        ->click($next)->assertPresent('#wizard-diagnosis')
        ->click($next)->assertPresent('#wizard-medication')
        ->click($next)->assertPresent('#wizard-summary')
        ->click($save)
        ->assertMissing(CAL_WIZARD)
        ->assertNoJavaScriptErrors();
    expect($record->fresh()->only('findings', 'summary'))->toBe(['findings' => 'Diubah dokter', 'summary' => 'Ringkasan asisten']);
})->with([390, 768, 1440]);
