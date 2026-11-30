<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\ConsentText;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\SystemSetting;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use App\Models\WhatsappDeliveryAttempt;
use Carbon\CarbonImmutable;

/**
 * D-273 (T13.10, tahap 1 dan 2): semua tabel berbingkai bersudut membulat, judul berlatar halus, garis antar baris, tanpa garis tegak;
 * keadaan kosong tetap berbentuk tabel (judul kolom tetap, pesan di dalam bingkai); tanpa scroll horizontal di
 * 390/768/1440 dan cincin fokus (D-114, design/07 §5 kriteria 2.4.7) tidak terpotong tepi bingkai. Komponen dan teks
 * dibuktikan di Vitest (`table.test.tsx`, `data-table.test.tsx`); di sini hanya yang butuh peramban sungguhan.
 */
const FRAME_WIDTHS = [390, 768, 1440];

const FRAME_SELECTOR = '[data-slot="table-frame"]';

/** Jarak cincin fokus dari tepi elemen: outline 2px + offset 2px (`DESIGN_FOCUS_RING`). */
const FOCUS_RING_REACH = 4;

/** Selisih pembulatan sub-piksel yang ditoleransi (tombol urut 32px di judul 40px pas 4px dari tepi dalam bingkai). */
const FOCUS_RING_SLACK_PX = 0.5;

/** Dokter dengan tiga pasien praktiknya; pasien di antrean sesi dokter itu. */
function frameDoctorWithPatients(): User
{
    $doctor = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->doctor->id, 'branch_id' => $branch->id]);
    foreach (['Siti Aminah', 'Budi Santoso', 'Lina Marlina'] as $name) {
        Appointment::factory()->create([
            'patient_id' => Patient::factory()->create(['name' => $name])->id,
            'appointment_session_id' => $session->id,
        ]);
    }
    test()->actingAs($doctor);

    return $doctor;
}

function framePage(string $url, int $width): mixed
{
    return visit($url)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

/** Bentuk bingkai pertama di halaman: sudut, border, garis tegak sel, muat tanpa gulir. */
function frameShape(mixed $page): array
{
    return json_decode($page->script(<<<'JS'
        () => {
            const frame = document.querySelector('[data-slot="table-frame"]');
            const cells = [...frame.querySelectorAll('th, td')].map((cell) => getComputedStyle(cell));
            const style = getComputedStyle(frame);

            return JSON.stringify({
                radius: parseFloat(style.borderTopLeftRadius),
                borderWidth: parseFloat(style.borderTopWidth),
                borderColor: style.borderTopColor,
                verticalLines: cells.filter((cell) => parseFloat(cell.borderLeftWidth) > 0 || parseFloat(cell.borderRightWidth) > 0).length,
                frameFits: frame.scrollWidth <= frame.clientWidth,
                pageFits: document.documentElement.scrollWidth <= window.innerWidth,
            });
        }
    JS), true);
}

/**
 * Tab satu per satu; hitung perhentian di dalam bingkai dan kumpulkan elemen yang cincin fokusnya (4px) keluar dari tepi
 * dalam bingkai.
 *
 * @return array{stops: int, clipped: list<string>}
 */
function frameFocusRings(mixed $page, int $presses, int $reach = FOCUS_RING_REACH): array
{
    $stops = 0;
    $clipped = [];
    for ($press = 0; $press < $presses; $press++) {
        $page->keys('html > body', ['Tab']);
        $found = $page->script(sprintf(<<<'JS'
            () => {
                const reach = %d;
                const slack = %s;
                const element = document.activeElement;
                const frame = element?.closest('[data-slot="table-frame"]');
                if (! frame) {
                    return false;
                }
                const box = element.getBoundingClientRect();
                const inner = frame.getBoundingClientRect();
                const inside = box.left - reach >= inner.left + 1 - slack && box.right + reach <= inner.right - 1 + slack
                    && box.top - reach >= inner.top + 1 - slack && box.bottom + reach <= inner.bottom - 1 + slack;

                return inside ? true : (element.getAttribute('aria-label') ?? element.textContent.trim());
            }
        JS, $reach, FOCUS_RING_SLACK_PX));
        $stops += $found === false ? 0 : 1;
        if (is_string($found)) {
            $clipped[] = $found;
        }
    }

    return ['stops' => $stops, 'clipped' => $clipped];
}

it('D-273: tabel data berbingkai membulat, bergaris tanpa garis tegak, tanpa gulir di 390/768/1440', function () {
    frameDoctorWithPatients();

    foreach (FRAME_WIDTHS as $width) {
        $page = framePage('/staff/patients', $width);
        $shape = frameShape($page);

        expect($shape['radius'])->toBeGreaterThan(0, "lebar {$width}")
            ->and($shape['borderWidth'])->toEqual(1, "lebar {$width}")
            ->and($shape['verticalLines'])->toBe(0, "lebar {$width}")
            ->and($shape['frameFits'])->toBeTrue("lebar {$width}")
            ->and($shape['pageFits'])->toBeTrue("lebar {$width}");
    }
});

it('D-273: tabel lama ui/table (Pengguna) ikut berbingkai tanpa merusak lebar', function () {
    $admin = User::factory()->withCurrentConsent()->create(['name' => 'Rina Superadmin']);
    $admin->assignRole('superadmin');
    test()->actingAs($admin);

    foreach (FRAME_WIDTHS as $width) {
        $shape = frameShape(framePage('/admin/users', $width));

        expect($shape['radius'])->toBeGreaterThan(0, "lebar {$width}")
            ->and($shape['verticalLines'])->toBe(0, "lebar {$width}")
            ->and($shape['frameFits'])->toBeTrue("lebar {$width}")
            ->and($shape['pageFits'])->toBeTrue("lebar {$width}");
    }
});

it('D-273: tabel kosong tetap tabel — judul kolom tampil (≥768px) dan pesan di dalam bingkai, tanpa gulir', function () {
    frameDoctorWithPatients();

    foreach ([['/staff/patients?q=zzzz', 'patient-empty'], ['/staff/approvals?q=zzzz', 'approval-empty']] as [$url, $emptyTestId]) {
        foreach (FRAME_WIDTHS as $width) {
            $page = framePage($url, $width)->assertPresent('@'.$emptyTestId);
            $shape = frameShape($page);

            expect($shape['pageFits'])->toBeTrue("{$url} lebar {$width}")
                ->and($shape['frameFits'])->toBeTrue("{$url} lebar {$width}")
                ->and($page->script("() => document.querySelector('[data-test=\"{$emptyTestId}\"]').closest('[data-slot=\"table-frame\"]') !== null"))->toBeTrue("{$url} lebar {$width}")
                ->and($page->script('() => document.querySelectorAll(`[data-slot="table-frame"] tbody tr`).length'))->toBe(1, "{$url} lebar {$width}");
            if ($width >= 768) {
                expect($page->script('() => [...document.querySelectorAll(`[data-slot="table-frame"] th`)].filter((header) => header.offsetParent !== null).length'))->toBeGreaterThan(1, "{$url} lebar {$width}");
            }
        }
    }
});

it('D-273, design/07 §5 kriteria 2.4.7: cincin fokus tombol, tautan, dan kotak di tabel tidak terpotong bingkai', function () {
    frameDoctorWithPatients();

    foreach (FRAME_WIDTHS as $width) {
        $page = framePage('/staff/patients', $width);

        $rings = frameFocusRings($page, 30);

        expect($rings['stops'])->toBeGreaterThan(3, "lebar {$width}")
            ->and($rings['clipped'])->toBe([], "lebar {$width}");
    }
});

it('D-273, OQ-52, D-290, D-291, D-294: halaman di luar batas menampilkan tabel kosong, rentang "0 dari {total}" di baris bawah, paginasi tetap tampil, dan "Ke halaman terakhir" kembali ke halaman berisi', function () {
    $doctor = frameDoctorWithPatients();
    $session = AppointmentSession::query()->where('doctor_id', $doctor->doctor->id)->firstOrFail();
    Appointment::factory()->count(20)->create(['appointment_session_id' => $session->id]);

    foreach (FRAME_WIDTHS as $width) {
        $page = framePage('/staff/patients?page=99', $width)
            ->assertPresent('@patient-empty')
            ->assertSeeIn('[data-test="patient-table-pagination"] [data-slot="pagination-range"]', '0 dari 23')
            ->assertPresent('nav[aria-label="Halaman daftar pasien"]');

        expect($page->script('() => document.querySelector(\'nav[aria-label="Halaman daftar pasien"] button[aria-label="Ke halaman sebelumnya"]\').disabled'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => document.querySelector(\'nav[aria-label="Halaman daftar pasien"] button[aria-label="Ke halaman berikutnya"]\').disabled'))->toBeTrue("lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue("lebar {$width}");
    }

    // D-290 (1), D-294: jalan kembali mulai 768px = tombol "Ke halaman terakhir" (23 baris, 10 per halaman = 3 halaman).
    framePage('/staff/patients?page=99', 1440)
        ->click('nav[aria-label="Halaman daftar pasien"] button[aria-label="Ke halaman terakhir"]')
        ->assertQueryStringHas('page', '3')
        ->assertSeeIn('[data-test="patient-table-pagination"] [data-slot="pagination-range"]', '21–23 dari 23');
});

// --- T13.10 tahap 2 (jalur K2, MT-T13.10-04): delapan tabel `ui/table` lain ---

const REPORT_RANGE_URL = '/staff/reports?date_from=2036-11-10&date_to=2036-11-16';

/** Nama dokter tanpa spasi: lebih lebar dari kartu di 390px sehingga tabel laporan bergulir di bingkainya. */
const REPORT_UNBREAKABLE_NAME = 'drg.WijayakusumaWijayakusumaWijayakusumaWijayakusuma';

/** Tabel `ui/table` di luar Data Table: halaman admin dibuka Superadmin; `[url kosong, data-test pesan kosong]`. */
function otherAdminEmptyPages(): array
{
    return [
        ['/admin/users?q=zzzz', 'user-empty'],
        ['/admin/branches?q=zzzz', 'branch-empty'],
        ['/admin/doctors?q=zzzz', 'doctor-empty'],
        ['/admin/consent-texts?q=zzzz', 'consent-text-empty'],
        ['/admin/whatsapp?q=zzzz', 'whatsapp-deliveries-empty'],
        ['/admin/tooth-conditions', 'tooth-condition-empty'],
    ];
}

function otherTablesSuperadmin(): User
{
    $admin = User::factory()->withCurrentConsent()->create(['name' => 'Rina Superadmin']);
    $admin->assignRole('superadmin');
    test()->actingAs($admin);

    return $admin;
}

/** Dokter berpraktik di satu cabang (jadwal dan laporan memakai dokter ini). */
function otherTablesDoctor(): array
{
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska']);
    $practice = DoctorBranch::factory()->create([
        'doctor_id' => $owner->doctor->id,
        'branch_id' => Branch::factory()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta'])->id,
    ]);
    test()->actingAs($owner);

    return [$owner, $practice];
}

/** Satu kunjungan selesai pada 11 Nov 2036 untuk dokter itu (muncul di tabel laporan per dokter dan cabang). */
function otherTablesCompletedVisit(DoctorBranch $practice): void
{
    $startsAt = CarbonImmutable::parse('2036-11-11 02:00:00', 'UTC');
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addHour(),
    ]);
    $appointment = Appointment::factory()->registered()->for($session, 'session')->create(['status' => AppointmentStatus::Completed]);
    $visit = Visit::factory()->for($appointment)->create(['started_at' => $startsAt, 'finished_at' => $startsAt->addMinutes(20)]);
    MedicalRecord::factory()->for($visit)->create(['treatment' => 'Tambal gigi']);
}

/** Keadaan semua bingkai tabel di halaman: muat tanpa gulir, jumlah baris isi, judul terlihat, sel kosong di dalam bingkai. */
function otherTablesFrames(mixed $page): array
{
    return json_decode($page->script(<<<'JS'
        () => JSON.stringify({
            pageFits: document.documentElement.scrollWidth <= window.innerWidth,
            frames: [...document.querySelectorAll('[data-slot="table-frame"]')].map((frame) => ({
                fits: frame.scrollWidth <= frame.clientWidth,
                rows: frame.querySelectorAll('tbody tr').length,
                emptyCells: frame.querySelectorAll('[data-slot="table-empty"]').length,
                visibleHeaders: [...frame.querySelectorAll('th')].filter((header) => header.getBoundingClientRect().width > 2).length,
            })),
        })
    JS), true);
}

/** Tabel kosong: setiap bingkai satu baris pesan di dalam bingkai, judul tampil ≥768px, tanpa gulir halaman maupun bingkai. */
function expectEmptyFrames(mixed $page, int $width, string $label): void
{
    $state = otherTablesFrames($page);

    expect($state['pageFits'])->toBeTrue("{$label} lebar {$width}: halaman")
        ->and($state['frames'])->not->toBeEmpty("{$label} lebar {$width}: bingkai");
    foreach ($state['frames'] as $frame) {
        expect($frame['fits'])->toBeTrue("{$label} lebar {$width}: gulir di bingkai")
            ->and($frame['rows'])->toBe(1, "{$label} lebar {$width}: baris isi")
            ->and($frame['emptyCells'])->toBe(1, "{$label} lebar {$width}: sel kosong");
        if ($width >= 768) {
            expect($frame['visibleHeaders'])->toBeGreaterThan(1, "{$label} lebar {$width}: judul kolom");
        }
    }
}

it('D-273 (K2): tabel kosong Pengguna, Cabang, Dokter, Teks persetujuan, WhatsApp, Kondisi gigi tetap tabel di 390/768/1440', function () {
    otherTablesSuperadmin();

    foreach (otherAdminEmptyPages() as [$url, $emptyTestId]) {
        foreach (FRAME_WIDTHS as $width) {
            $page = framePage($url, $width)->assertPresent('@'.$emptyTestId);

            expectEmptyFrames($page, $width, $url);
            expect($page->script("() => document.querySelector('[data-test=\"{$emptyTestId}\"]').closest('[data-slot=\"table-frame\"]') !== null"))
                ->toBeTrue("{$url} lebar {$width}: pesan di dalam bingkai");
        }
    }
});

it('D-273 (K2): tabel kosong Jadwal rutin dan Laporan tetap tabel di 390/768/1440', function () {
    otherTablesDoctor();

    foreach ([['/staff/schedules?q=zzzz', 'schedule-empty'], ['/staff/schedules', 'schedule-empty'], ['/staff/reports', 'report-doctors-empty']] as [$url, $emptyTestId]) {
        foreach (FRAME_WIDTHS as $width) {
            $page = framePage($url, $width)->assertPresent('@'.$emptyTestId);

            expectEmptyFrames($page, $width, $url);
        }
    }
});

it('D-273 (K2): delapan tabel berisi data tetap berbingkai tanpa gulir halaman maupun bingkai di 390/768/1440', function () {
    otherTablesSuperadmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Melati']);
    $doctor = User::factory()->doctor()->create(['name' => 'Dedi Dokter']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->doctor->id, 'branch_id' => $branch->id]);
    ConsentText::factory()->create(['title' => 'Pemberitahuan privasi']);
    WhatsappDeliveryAttempt::factory()->create();
    ToothCondition::factory()->create(['label' => 'Karies']);

    foreach (['/admin/users', '/admin/branches', '/admin/doctors', '/admin/consent-texts', '/admin/whatsapp', '/admin/tooth-conditions'] as $url) {
        foreach (FRAME_WIDTHS as $width) {
            $state = otherTablesFrames(framePage($url, $width));

            expect($state['pageFits'])->toBeTrue("{$url} lebar {$width}: halaman");
            foreach ($state['frames'] as $frame) {
                expect($frame['fits'])->toBeTrue("{$url} lebar {$width}: gulir di bingkai")
                    ->and($frame['emptyCells'])->toBe(0, "{$url} lebar {$width}: tanpa baris kosong")
                    ->and($frame['rows'])->toBeGreaterThan(0, "{$url} lebar {$width}: baris data");
            }
        }
    }

    [, $practice] = otherTablesDoctor();
    PracticeSchedule::factory()->create(['doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id]);
    otherTablesCompletedVisit($practice);

    foreach (['/staff/schedules', REPORT_RANGE_URL] as $url) {
        foreach (FRAME_WIDTHS as $width) {
            $state = otherTablesFrames(framePage($url, $width));

            expect($state['pageFits'])->toBeTrue("{$url} lebar {$width}: halaman");
            foreach ($state['frames'] as $frame) {
                expect($frame['fits'])->toBeTrue("{$url} lebar {$width}: gulir di bingkai")
                    ->and($frame['emptyCells'])->toBe(0, "{$url} lebar {$width}: tanpa baris kosong");
            }
        }
    }
});

it('D-273, D-210 a (K2): tabel laporan lebar bergulir di bingkainya, kolom pertama menempel dan berlatar sama dengan judul', function () {
    [$owner, $practice] = otherTablesDoctor();
    $owner->doctor->update(['display_name' => REPORT_UNBREAKABLE_NAME]);
    otherTablesCompletedVisit($practice);

    $page = framePage(REPORT_RANGE_URL, 390);
    $scrolled = json_decode($page->script(<<<'JS'
        () => {
            const frame = document.querySelector('[data-test="report-doctors"] [data-slot="table-frame"]');
            frame.scrollLeft = 60;
            const box = frame.getBoundingClientRect();

            return JSON.stringify({
                overflow: frame.scrollWidth - frame.clientWidth,
                scrollLeft: frame.scrollLeft,
                cellOffset: frame.querySelector('tbody td').getBoundingClientRect().left - box.left,
                headOffset: frame.querySelector('th').getBoundingClientRect().left - box.left,
                pageFits: document.documentElement.scrollWidth <= window.innerWidth,
            });
        }
    JS), true);

    expect($scrolled['overflow'])->toBeGreaterThan(0)
        ->and($scrolled['scrollLeft'])->toBeGreaterThan(0)
        ->and($scrolled['cellOffset'])->toBeLessThan(3)
        ->and($scrolled['headOffset'])->toBeLessThan(3)
        ->and($scrolled['pageFits'])->toBeTrue();

    $background = fn (int $width): array => json_decode(framePage(REPORT_RANGE_URL, $width)->script(<<<'JS'
        () => {
            const frame = document.querySelector('[data-test="report-doctors"] [data-slot="table-frame"]');

            return JSON.stringify({
                head: getComputedStyle(frame.querySelector('th')).backgroundColor,
                header: getComputedStyle(frame.querySelector('thead')).backgroundColor,
            });
        }
    JS), true);

    foreach ([768, 1440] as $width) {
        $colors = $background($width);

        expect($colors['head'])->toBe($colors['header'], "lebar {$width}: sel judul menempel = latar judul");
    }
});

it('D-273, design/07 §5 kriteria 2.4.7 (K2): cincin fokus di Cabang, Dokter, dan Jadwal tidak terpotong bingkai', function () {
    otherTablesSuperadmin();
    $branch = Branch::factory()->create(['name' => 'Cabang Melati']);
    DoctorBranch::factory()->create(['doctor_id' => User::factory()->doctor()->create()->doctor->id, 'branch_id' => $branch->id]);

    foreach (['/admin/branches', '/admin/doctors'] as $url) {
        foreach (FRAME_WIDTHS as $width) {
            $rings = frameFocusRings(framePage($url, $width), 80);

            expect($rings['stops'])->toBeGreaterThan(0, "{$url} lebar {$width}")
                ->and($rings['clipped'])->toBe([], "{$url} lebar {$width}");
        }
    }

    [, $practice] = otherTablesDoctor();
    PracticeSchedule::factory()->create(['doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id]);

    foreach (FRAME_WIDTHS as $width) {
        $rings = frameFocusRings(framePage('/staff/schedules', $width), 80);

        expect($rings['stops'])->toBeGreaterThan(0, "jadwal lebar {$width}")
            ->and($rings['clipped'])->toBe([], "jadwal lebar {$width}");
    }
});
