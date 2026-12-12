<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Support\ListPagination;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// Sumber harapan: D-265 (urut kolom di server: whitelist per halaman, kolom di luar whitelist ditolak, urutan bawaan tetap
// kunci terakhir; persetujuan tetap mengurutkan `is_priority` lebih dulu), D-121 (urutan bawaan: prioritas, awal sesi,
// pengajuan), m13-fase-4.md MT-T13.3-02 (kolom dapat diurutkan: patient, session, submitted; sumber/status/aksi tidak),
// jawaban orchestrator 23 Nov (alias `session_starts_at` = orderBy lama; tanpa N+1), 06-testing-konvensi.md §Bukti tanpa N+1.

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
});

/** Sesi dokter ini yang mulai `$startsAt` (UTC) dan berlangsung satu jam. */
function approvalSortSession(string $startsAt): AppointmentSession
{
    return AppointmentSession::factory()->create([
        'doctor_id' => test()->doctor->id, 'branch_id' => test()->branch->id,
        'starts_at' => $startsAt, 'ends_at' => CarbonImmutable::parse($startsAt, 'UTC')->addHour(),
    ]);
}

function approvalSortRow(AppointmentSession $session, string $patientName, string $submittedAt): Appointment
{
    return Appointment::factory()->create([
        'appointment_session_id' => $session->id, 'created_at' => $submittedAt,
        'patient_id' => Patient::factory()->create(['name' => $patientName])->id,
    ]);
}

/**
 * Dua baris prioritas (sesi berjalan hari ini) lalu tiga baris lain pada tiga sesi berbeda. Nama, awal sesi, dan waktu
 * pengajuan sengaja berlawanan urutan agar tiap kolom menghasilkan urutan berbeda.
 */
function approvalSortFixture(): void
{
    $running = approvalSortSession('2036-11-10 01:00:00');
    approvalSortRow($running, 'Budi', '2036-11-01 10:00:00');
    approvalSortRow($running, 'Ani', '2036-11-02 10:00:00');
    approvalSortRow(approvalSortSession('2036-11-12 01:00:00'), 'Citra', '2036-11-03 10:00:00');
    approvalSortRow(approvalSortSession('2036-11-11 01:00:00'), 'Dewi', '2036-11-05 10:00:00');
    approvalSortRow(approvalSortSession('2036-11-13 01:00:00'), 'Eko', '2036-11-04 10:00:00');
}

/** @return list<string> */
function approvalNames(string $query = ''): array
{
    $names = [];
    test()->actingAs(test()->staff)->get('/staff/approvals?'.$query)->assertOk()->assertInertia(function (Assert $page) use (&$names) {
        $names = collect($page->toArray()['props']['approvals']['data'])->pluck('patient.name')->all();

        return $page;
    });

    return $names;
}

it('D-121: tanpa sort urutan bawaan tidak berubah — prioritas, awal sesi, pengajuan', function () {
    approvalSortFixture();

    expect(approvalNames())->toBe(['Budi', 'Ani', 'Dewi', 'Citra', 'Eko']);
});

it('D-265: kolom dapat diurutkan menaik dan menurun, urutan bawaan menjadi kunci berikutnya, prioritas tetap di atas', function (string $sort, string $direction, array $expected) {
    approvalSortFixture();

    expect(approvalNames("sort={$sort}&direction={$direction}"))->toBe($expected);
})->with([
    'pasien menaik' => ['patient', 'asc', ['Ani', 'Budi', 'Citra', 'Dewi', 'Eko']],
    'pasien menurun' => ['patient', 'desc', ['Budi', 'Ani', 'Eko', 'Dewi', 'Citra']],
    'sesi menaik' => ['session', 'asc', ['Budi', 'Ani', 'Dewi', 'Citra', 'Eko']],
    'sesi menurun' => ['session', 'desc', ['Budi', 'Ani', 'Eko', 'Citra', 'Dewi']],
    'diajukan menaik' => ['submitted', 'asc', ['Budi', 'Ani', 'Citra', 'Eko', 'Dewi']],
    'diajukan menurun' => ['submitted', 'desc', ['Ani', 'Budi', 'Dewi', 'Eko', 'Citra']],
]);

it('D-265: sort tanpa direction = menaik; direction tanpa sort diabaikan (urutan bawaan)', function () {
    approvalSortFixture();

    expect(approvalNames('sort=patient'))->toBe(['Ani', 'Budi', 'Citra', 'Dewi', 'Eko'])
        ->and(approvalNames('direction=desc'))->toBe(['Budi', 'Ani', 'Dewi', 'Citra', 'Eko']);
});

it('D-265, D-286, BOOK-17: baris prioritas tetap di atas pada setiap halaman walau urutan pilihan menempatkannya di bawah', function () {
    $running = approvalSortSession('2036-11-10 01:00:00');
    foreach (['Zaki', 'Yani', 'Xena'] as $name) {
        approvalSortRow($running, $name, '2036-11-02 10:00:00');
    }
    $later = approvalSortSession('2036-11-12 01:00:00');
    foreach (range(1, ListPagination::PER_PAGE) as $number) {
        approvalSortRow($later, sprintf('Anggi %02d', $number), '2036-11-03 10:00:00');
    }

    $firstPage = approvalNames('sort=patient&direction=asc');

    expect($firstPage)->toHaveCount(ListPagination::PER_PAGE)
        ->and(array_slice($firstPage, 0, 3))->toBe(['Xena', 'Yani', 'Zaki'])
        ->and($firstPage[3])->toBe('Anggi 01')
        // Halaman 2 memuat tiga baris terakhir (3 baris prioritas + PER_PAGE baris "Anggi" = PER_PAGE + 3 baris).
        ->and(approvalNames('sort=patient&direction=asc&page=2'))->toBe(array_map(
            fn (int $number): string => sprintf('Anggi %02d', $number),
            range(ListPagination::PER_PAGE - 2, ListPagination::PER_PAGE),
        ));
});

it('D-265: kolom di luar whitelist (sumber, status, aksi, id, kolom tak dikenal) ditolak 422, bukan diabaikan', function (string $column) {
    approvalSortFixture();

    $this->actingAs($this->staff)->get('/staff/approvals?sort='.$column)->assertSessionHasErrors('sort');
})->with(['source', 'status', 'actions', 'id', 'password', 'created_at']);

it('D-265: arah selain asc/desc ditolak', function () {
    approvalSortFixture();

    $this->actingAs($this->staff)->get('/staff/approvals?sort=patient&direction=sideways')->assertSessionHasErrors('direction');
});

it('D-265: tautan paginasi membawa sort dan direction, filter dan q ikut', function () {
    $session = approvalSortSession('2036-11-12 01:00:00');
    foreach (range(1, ListPagination::PER_PAGE + 1) as $number) {
        approvalSortRow($session, sprintf('Kembar %02d', $number), '2036-11-03 10:00:00');
    }

    $this->actingAs($this->staff)->get('/staff/approvals?q=Kembar&sort=patient&direction=desc')->assertInertia(fn (Assert $page) => $page
        ->where('approvals.links.next', fn (string $url) => str_contains($url, 'sort=patient')
            && str_contains($url, 'direction=desc') && str_contains($url, 'q=Kembar') && str_contains($url, 'page=2')));
});

it('D-265, D-255: urut kolom tidak menambah query per baris — jumlah query halaman kecil sama dengan halaman penuh', function (string $sort) {
    $running = approvalSortSession('2036-11-10 01:00:00');
    $later = approvalSortSession('2036-11-12 01:00:00');
    foreach (range(1, ListPagination::PER_PAGE + 1) as $number) {
        approvalSortRow($number % 2 === 0 ? $running : $later, sprintf('Pasien %02d', $number), '2036-11-03 10:00:00');
    }
    $countQueries = function (int $page) use ($sort): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/staff/approvals?'.http_build_query(['sort' => $sort, 'direction' => 'desc', 'page' => $page]))->assertOk();

        return count(DB::getQueryLog());
    };
    $this->actingAs($this->staff);

    $countQueries(1); // pemanasan: cache izin dimuat sekali per proses, bukan per baris

    expect($countQueries(1))->toBe($countQueries(2));
})->with(['patient', 'session', 'submitted']);
