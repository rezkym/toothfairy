<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

/**
 * D-255 (menggantikan D-133 butir 3 dan 5): `/staff/patients` langsung memuat tabel seluruh pasien klinik, berpaginasi di
 * server; cakupan data tetap D-128/D-132 (identitas saja). Kolom "Kunjungan terakhir" (domains/01-auth-account/ui.md §2) hanya dari kunjungan
 * dalam scope baca klinis petugas (`Visit::clinicallyViewableBy`, jawaban orchestrator Q2), tanpa N+1.
 */
beforeEach(function () {
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Makassar']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
});

function visitFor(Patient $patient, AppointmentSession $session, string $startedAt): Visit
{
    $appointment = Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);

    return Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => $startedAt]);
}

it('D-255, D-286: daftar pasien klinik tampil tanpa kata kunci, 10 per halaman, urut nama lalu id, meta total dan tautan halaman', function () {
    foreach (range(1, ListPagination::PER_PAGE + 3) as $number) {
        Patient::factory()->create(['name' => 'Pasien Daftar '.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
    }

    $first = $this->actingAs($this->staff)->get(route('staff.patients.index'))->assertOk();

    expect(array_column($first->inertiaProps('patients.data'), 'name'))->toBe(array_map(fn (int $n): string => 'Pasien Daftar '.str_pad((string) $n, 2, '0', STR_PAD_LEFT), range(1, ListPagination::PER_PAGE)))
        ->and($first->inertiaProps('patients.meta'))->toMatchArray(['total' => ListPagination::PER_PAGE + 3, 'last_page' => 2, 'from' => 1, 'to' => ListPagination::PER_PAGE])
        ->and($first->inertiaProps('patients.links.prev'))->toBeNull()
        ->and($first->inertiaProps('patients.links.next'))->toContain('page=2');
});

// Pengganti Browser DataTableBottomBarTest "D-304: Ke halaman berikutnya pindah ke halaman 2": rentang "11–12 dari 12" dan
// "Halaman 2 dari 2" dibangun frontend dari meta ini (Vitest data-table-pagination.test.tsx).
it('D-286, D-304: halaman 2 dari 12 pasien memuat dua baris terakhir, meta 11–12 dari 12, halaman 2 dari 2, tanpa halaman berikutnya', function () {
    foreach (range(1, ListPagination::PER_PAGE + 2) as $number) {
        Patient::factory()->create(['name' => 'Pasien Halaman '.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
    }

    $page2 = $this->actingAs($this->staff)->get(route('staff.patients.index', ['page' => 2]))->assertOk();

    expect(array_column($page2->inertiaProps('patients.data'), 'name'))->toBe(['Pasien Halaman 11', 'Pasien Halaman 12'])
        ->and($page2->inertiaProps('patients.meta'))->toMatchArray(['total' => 12, 'current_page' => 2, 'last_page' => 2, 'from' => 11, 'to' => 12])
        ->and($page2->inertiaProps('patients.links.next'))->toBeNull()
        ->and($page2->inertiaProps('patients.links.prev'))->toContain('page=1');
});

it('D-255, D-128: tanpa praktik yang boleh dioperasikan daftar kosong dan cakupan data tidak melebar', function () {
    Patient::factory()->create(['name' => 'Pasien Terlindung']);
    $this->practice->update(['is_active' => false]);

    $this->actingAs($this->staff)->get(route('staff.patients.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('patients.data', [])->where('patients.meta.total', 0));
});

it('D-255, D-286: halaman berikutnya membawa kata kunci dan tidak memuat pasien yang tidak cocok', function () {
    foreach (range(1, ListPagination::PER_PAGE + 1) as $number) {
        Patient::factory()->create(['name' => 'Cocok Uji '.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
    }
    Patient::factory()->create(['name' => 'Lainnya Sekali']);

    $page2 = $this->actingAs($this->staff)->get(route('staff.patients.index', ['q' => 'Cocok Uji', 'page' => 2]))->assertOk();

    expect(array_column($page2->inertiaProps('patients.data'), 'name'))->toBe(['Cocok Uji '.(ListPagination::PER_PAGE + 1)])
        ->and($page2->inertiaProps('patients.links.prev'))->toContain('q=Cocok')->toContain('page=1');
});

it('D-255, jawaban Q2: kunjungan terakhir = kunjungan terbaru dalam scope baca klinis petugas, tanggal dengan zona cabang kunjungan', function () {
    $patient = Patient::factory()->create(['name' => 'Pasien Kunjungan']);
    visitFor($patient, $this->session, '2026-11-01 02:00:00');
    visitFor($patient, $this->session, '2026-11-10 02:00:00');

    $row = $this->actingAs($this->staff)->get(route('staff.patients.index', ['q' => 'Pasien Kunjungan']))
        ->assertOk()->inertiaProps('patients.data.0');

    expect($row['last_visit'])->toBe(['started_at' => '2026-11-10T02:00:00.000000Z', 'timezone' => 'Asia/Makassar']);
});

it('D-128, jawaban Q2: kunjungan dokter lain (di luar scope) atau tanpa kunjungan tampil null, tanggalnya tidak bocor', function () {
    $mine = Patient::factory()->create(['name' => 'Uji Milik Saya']);
    $foreign = Patient::factory()->create(['name' => 'Uji Dokter Lain']);
    $none = Patient::factory()->create(['name' => 'Uji Tanpa Kunjungan']);
    visitFor($mine, $this->session, '2026-11-01 02:00:00');
    visitFor($mine, AppointmentSession::factory()->create(), '2026-11-20 02:00:00');
    visitFor($foreign, AppointmentSession::factory()->create(), '2026-11-15 02:00:00');

    $response = $this->actingAs($this->staff)->get(route('staff.patients.index', ['q' => 'Uji ']))->assertOk();
    $rows = collect($response->inertiaProps('patients.data'))->pluck('last_visit', 'name')->all();

    expect($rows['Uji Milik Saya']['started_at'])->toBe('2026-11-01T02:00:00.000000Z')
        ->and($rows['Uji Dokter Lain'])->toBeNull()
        ->and($rows['Uji Tanpa Kunjungan'])->toBeNull()
        ->and($response->getContent())->not->toContain('2026-11-15')->not->toContain('2026-11-20');
});

it('D-244 butir 4, jawaban Q2: tanpa hak baca klinis kolom dan datanya tidak dikirim', function () {
    $patient = Patient::factory()->create(['name' => 'Pasien Tanpa Kolom']);
    visitFor($patient, $this->session, '2026-11-01 02:00:00');
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view');

    $response = $this->actingAs($superadmin)->get(route('staff.patients.index', ['q' => 'Pasien Tanpa Kolom']))->assertOk();

    expect($response->inertiaProps('can_view_clinical'))->toBeFalse()
        ->and($response->inertiaProps('patients.data.0'))->not->toHaveKey('last_visit')
        ->and($response->getContent())->not->toContain('2026-11-01');
    $this->actingAs($this->staff)->get(route('staff.patients.index'))->assertInertia(fn (Assert $page) => $page->where('can_view_clinical', true));
});

it('D-1010: Superadmin melihat tanggal kunjungan terakhir dari dokter dan cabang mana pun tanpa catatan pembukaan', function () {
    $patient = Patient::factory()->create(['name' => 'Pasien Semua Cabang']);
    visitFor($patient, $this->session, '2026-11-01 02:00:00');
    visitFor($patient, AppointmentSession::factory()->create(), '2026-11-20 02:00:00');
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');

    $response = $this->actingAs($superadmin)->get(route('staff.patients.index', ['q' => 'Pasien Semua Cabang']))->assertOk();

    expect($response->inertiaProps('can_view_clinical'))->toBeTrue()
        ->and($response->inertiaProps('patients.data.0.last_visit.started_at'))->toBe('2026-11-20T02:00:00.000000Z');
    $this->assertDatabaseMissing('activity_log', ['log_name' => 'medical-records']);
});

it('D-255, 05-code-style.md §7.3: jumlah query halaman pasien tidak tumbuh seiring jumlah baris (preventLazyLoading aktif)', function () {
    $this->actingAs($this->staff)->get(route('staff.patients.index'))->assertOk(); // pemanasan: cache izin/role dimuat sekali
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->staff)->get(route('staff.patients.index'))->assertOk();

        return count(DB::getQueryLog());
    };
    $seed = function (int $count): void {
        foreach (range(1, $count) as $number) {
            $patient = Patient::factory()->create(['account_user_id' => User::factory()->create()->id]);
            visitFor($patient, $this->session, '2026-11-0'.(($number % 9) + 1).' 02:00:00');
        }
    };

    $seed(2);
    $few = $countQueries();
    $seed(18);
    $many = $countQueries();

    expect($many)->toBe($few);
});
