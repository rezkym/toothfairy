<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;

/**
 * D-273 (T13.10): semua tabel berbingkai bersudut membulat, judul berlatar halus, garis antar baris, tanpa garis tegak;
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

it('D-273, OQ-52: halaman di luar batas menampilkan tabel kosong dan paginasi "0 dari {total}" dengan tautan Sebelumnya', function () {
    $doctor = frameDoctorWithPatients();
    $session = AppointmentSession::query()->where('doctor_id', $doctor->doctor->id)->firstOrFail();
    Appointment::factory()->count(20)->create(['appointment_session_id' => $session->id]);

    foreach (FRAME_WIDTHS as $width) {
        $page = framePage('/staff/patients?page=99', $width)
            ->assertPresent('@patient-empty')
            ->assertSeeIn('nav[aria-label="Halaman daftar pasien"]', '0 dari 23');

        expect($page->script('() => document.querySelector(\'nav[aria-label="Halaman daftar pasien"] a\').getAttribute("href")'))->toContain('page=98')
            ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue("lebar {$width}");
    }
});
