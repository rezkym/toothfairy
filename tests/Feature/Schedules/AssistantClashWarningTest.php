<?php

use App\Actions\Schedules\GenerateSessions;
use App\Enums\AssignmentStatus;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use App\Support\AssistantClashWarning;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * PK-10, D-516, D-531, D-649, D-650 (domains/03-schedule-sessions/spec.md §4 "Asisten dan sesi di dua cabang"): asisten yang bertugas di
 * dua cabang pada jam beririsan tidak menolak simpanan; petugas melihat satu toast peringatan.
 *
 * Sekarang Minggu 2036-11-09 07.00 WIB; Senin berikutnya 2036-11-10. Asisten Rina bertugas untuk drg. Sari di Padang dan drg. Budi di
 * Bukittinggi; Budi praktik Senin 10.00-13.00, Sari disimpan Senin 09.00-12.00.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-09 00:00:00', 'UTC'));
    // Nama dan alamat tetap (bukan Faker): daftar nama dan kota Faker `id_ID` memuat 'Budi' dan 'Bukittinggi', kata yang dicari asersi privasi di bawah,
    // dan nama pelaku tampil di props halaman (`auth.user.name`). Alasan: 06-testing-konvensi.md §Nilai tetap pada test pencarian (D-548).
    $this->makeBranch = fn (string $name, string $timezone = 'Asia/Jakarta'): Branch => Branch::factory()->withOpeningHours()->create(['name' => $name, 'address' => 'Jl. Uji No. 1', 'timezone' => $timezone]);
    $this->makeDoctor = function (string $name, Branch $branch): Doctor {
        $doctor = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Akun Dokter Uji'])->doctor()->sole();
        $doctor->update(['display_name' => $name, 'late_after_minutes' => 15]);
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);

        return $doctor;
    };
    $this->assign = fn (string $name, Doctor $doctor, Branch $branch, AssignmentStatus $status = AssignmentStatus::Active): DoctorAssistantAssignment => DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'status' => $status,
        'assistant_user_id' => (User::query()->where('name', $name)->first() ?? User::factory()->withCurrentConsent()->create(['name' => $name]))->id,
        'configured_at' => $status === AssignmentStatus::Active ? now() : null,
    ]);
    $this->padang = ($this->makeBranch)('Padang Uji');
    $this->bukittinggi = ($this->makeBranch)('Bukittinggi Uji');
    $this->sari = ($this->makeDoctor)('drg. Sari Uji', $this->padang);
    $this->budi = ($this->makeDoctor)('drg. Budi Uji', $this->bukittinggi);
    $this->rinaAtSari = ($this->assign)('Rina Uji', $this->sari, $this->padang);
    $this->rina = $this->rinaAtSari->assistantUser;
    $this->rinaAtBudi = ($this->assign)('Rina Uji', $this->budi, $this->bukittinggi);
    $this->budiSchedule = PracticeSchedule::factory()->create([
        'doctor_id' => $this->budi->id, 'branch_id' => $this->bukittinggi->id, 'day_of_week' => 1,
        'start_time' => '10:00:00', 'end_time' => '13:00:00', 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ]);
    $this->full = 'Asisten Rina Uji juga bertugas untuk drg. Budi Uji di cabang Bukittinggi Uji pada jam ini.';
    $this->hidden = 'Asisten Rina Uji juga bertugas di cabang lain pada jam ini.';
    $this->created = 'Jadwal rutin berhasil ditambahkan.';
    $this->actor = fn (string $kind): User => match ($kind) {
        'superadmin' => tap(User::factory()->withCurrentConsent()->create(['name' => 'Akun Superadmin Uji']), fn (User $user) => $user->assignRole('superadmin')),
        'admin kedua cabang' => User::factory()->withCurrentConsent()->adminOf($this->padang, $this->bukittinggi)->create(['name' => 'Akun Admin Dua Cabang Uji']),
        'admin Padang saja' => User::factory()->withCurrentConsent()->adminOf($this->padang)->create(['name' => 'Akun Admin Satu Cabang Uji']),
        'dokter pemilik' => $this->sari->user,
        'asisten lain tanpa akses' => ($this->assign)('Dina Uji', $this->sari, $this->padang)->assistantUser,
        'asisten lain berhak' => tap(($this->assign)('Dina Uji', $this->sari, $this->padang)->assistantUser, fn () => ($this->assign)('Dina Uji', $this->budi, $this->bukittinggi)),
    };
    // Kirim, lalu baca respons redirect, isi sesi (flash), dan halaman tujuan (props Inertia).
    $this->submit = function (User $actor, string $method, string $url, array $data): array {
        $redirect = $this->actingAs($actor)->{$method}($url, $data);
        $session = json_encode(session()->all(), JSON_THROW_ON_ERROR);
        $page = $this->get($redirect->headers->get('Location'));
        while ($page->isRedirect()) {
            $page = $this->get($page->headers->get('Location'));
        }

        return [$redirect, $page, $session];
    };
    $this->scheduleData = fn (string $start = '09:00', string $end = '12:00', array $changes = []): array => array_replace([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1,
        'start_time' => $start, 'end_time' => $end, 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ], $changes);
    $this->storeSchedule = fn (?User $actor = null, string $start = '09:00', string $end = '12:00', array $changes = []): array => ($this->submit)(
        $actor ?? $this->sari->user, 'post', route('staff.schedules.store'), ($this->scheduleData)($start, $end, $changes),
    );
    $this->expectToast = fn ($page, string $type, string $message) => $page->assertInertia(fn (Assert $inertia) => $inertia->hasFlash('toast', ['type' => $type, 'message' => $message]));
    $this->sariSchedule = fn (array $changes = []): PracticeSchedule => PracticeSchedule::factory()->create(array_replace([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1,
        'start_time' => '14:00:00', 'end_time' => '16:00:00', 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ], $changes));
    $this->sariSession = fn (string $startsAt, string $endsAt, array $changes = []): AppointmentSession => AppointmentSession::factory()->create(array_replace([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
    ], $changes));
    $this->budiSession = fn (string $startsAt, string $endsAt, array $changes = []): AppointmentSession => AppointmentSession::factory()->create(array_replace([
        'doctor_id' => $this->budi->id, 'branch_id' => $this->bukittinggi->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
    ], $changes));
});

// ------------------------------------------------------------------ jadwal mingguan: teks dan hak lihat

it('PK-10, D-516, D-650: jadwal baru yang beririsan dengan jam asisten di cabang lain tersimpan dan memberi satu toast peringatan', function () {
    [$redirect, $page] = ($this->storeSchedule)(($this->actor)('superadmin'));

    $redirect->assertRedirect(route('staff.schedules.index'))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('practice_schedules', 2);
    ($this->expectToast)($page, 'warning', $this->created.' '.$this->full);
});

it('PK-10, D-649: pelaku berhak atas praktik lain itu melihat nama dokter dan cabang', function (string $kind) {
    [, $page] = ($this->storeSchedule)(($this->actor)($kind));

    ($this->expectToast)($page, 'warning', $this->created.' '.$this->full);
})->with(['superadmin', 'admin kedua cabang']);

it('PK-10, D-649: pelaku yang juga asisten di kedua praktik melihat kalimat "Anda" dan kalimat bernama, urut nama', function () {
    [, $page] = ($this->storeSchedule)(($this->actor)('asisten lain berhak'));

    ($this->expectToast)($page, 'warning', $this->created.' Anda juga bertugas untuk drg. Budi Uji di cabang Bukittinggi Uji pada jam ini. '.$this->full);
});

it('PK-10, D-649, D-244: pelaku tanpa hak atas praktik lain hanya melihat kalimat tersembunyi, tanpa nama dokter atau cabang di respons, sesi, dan halaman', function (string $kind) {
    [$redirect, $page, $session] = ($this->storeSchedule)(($this->actor)($kind));

    $this->assertDatabaseCount('practice_schedules', 2);
    ($this->expectToast)($page, 'warning', $this->created.' '.$this->hidden);
    expect($session)->toContain('Rina Uji');
    foreach ([$redirect->getContent(), $session, $page->getContent()] as $content) {
        expect($content)->not->toContain('Budi')->not->toContain('Bukittinggi');
    }
    expect(json_encode($redirect->headers->all(), JSON_THROW_ON_ERROR))->not->toContain('Budi')->not->toContain('Bukittinggi');
})->with(['dokter pemilik', 'admin Padang saja', 'asisten lain tanpa akses']);

it('PK-10, D-649: asisten yang menyimpan sendiri melihat kalimat lengkap "Anda juga bertugas untuk ..."', function () {
    [, $page] = ($this->storeSchedule)($this->rina);

    ($this->expectToast)($page, 'warning', $this->created.' Anda juga bertugas untuk drg. Budi Uji di cabang Bukittinggi Uji pada jam ini.');
});

it('PK-10, D-649: pelaku bukan Superadmin tidak berhak atas praktik lain yang sudah nonaktif, Superadmin tetap berhak', function (string $kind, string $expected) {
    ($this->budiSession)('2036-11-10 03:00:00', '2036-11-10 06:00:00');
    $this->budiSchedule->update(['is_active' => false]);
    DoctorBranch::query()->where('doctor_id', $this->budi->id)->update(['is_active' => false]);

    [, $page] = ($this->storeSchedule)(($this->actor)($kind));

    ($this->expectToast)($page, 'warning', $this->created.' '.($expected === 'full' ? $this->full : $this->hidden));
})->with([['superadmin', 'full'], ['admin kedua cabang', 'hidden']]);

it('PK-10, D-649: hak lihat mengikuti canOperatePractice untuk Superadmin, Admin cabang, dokter pemilik, asisten Aktif, dan asisten Perlu Konfigurasi', function () {
    $schedule = PracticeSchedule::factory()->create([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1,
        'start_time' => '09:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 60,
    ]);
    $pending = ($this->assign)('Mira Uji', $this->budi, $this->bukittinggi, AssignmentStatus::PendingConfiguration)->assistantUser;
    $actors = [
        'superadmin' => ($this->actor)('superadmin'), 'admin kedua cabang' => ($this->actor)('admin kedua cabang'),
        'admin Padang saja' => ($this->actor)('admin Padang saja'), 'dokter Budi' => $this->budi->user,
        'dokter Sari' => $this->sari->user, 'asisten Aktif' => ($this->actor)('asisten lain berhak'), 'asisten Perlu Konfigurasi' => $pending,
    ];

    foreach ($actors as $name => $actor) {
        $warning = app(AssistantClashWarning::class)->forSchedule($schedule, $actor);
        $isFull = str_contains($warning ?? '', 'Bukittinggi');

        expect($isFull)->toBe($actor->canOperatePractice($this->budi, $this->bukittinggi), $name);
    }
});

// ------------------------------------------------------------------ jadwal mingguan: yang dihitung

it('PK-10, D-650: tanpa peringatan bila cabang sama, tepat bersambung, penugasan dicabut, sesi Dibatalkan, jadwal nonaktif, atau asisten dicabut', function (string $case, string $start, string $end) {
    match ($case) {
        'cabang sama' => (function () {
            DoctorBranch::factory()->create(['doctor_id' => $this->budi->id, 'branch_id' => $this->padang->id]);
            $this->budiSchedule->update(['branch_id' => $this->padang->id]);
            $this->rinaAtBudi->update(['branch_id' => $this->padang->id]);
        })(),
        'tepat bersambung' => null,
        'penugasan lain dicabut' => $this->rinaAtBudi->update(['status' => AssignmentStatus::Revoked, 'revoked_at' => now()]),
        'penugasan di praktik yang disimpan dicabut' => $this->rinaAtSari->update(['status' => AssignmentStatus::Revoked, 'revoked_at' => now()]),
        'sesi Dibatalkan' => (function () {
            $this->budiSchedule->update(['is_active' => false]);
            ($this->budiSession)('2036-11-10 03:00:00', '2036-11-10 06:00:00', ['state' => SessionState::Cancelled]);
        })(),
        'jadwal nonaktif' => $this->budiSchedule->update(['is_active' => false]),
    };

    [$redirect, $page] = ($this->storeSchedule)(null, $start, $end);

    $redirect->assertRedirect(route('staff.schedules.index'));
    $this->assertDatabaseCount('practice_schedules', 2);
    ($this->expectToast)($page, 'success', $this->created);
})->with([
    ['cabang sama', '09:00', '12:00'], ['tepat bersambung', '13:00', '15:00'], ['tepat bersambung', '08:00', '10:00'],
    ['penugasan lain dicabut', '09:00', '12:00'], ['penugasan di praktik yang disimpan dicabut', '09:00', '12:00'],
    ['sesi Dibatalkan', '09:00', '12:00'], ['jadwal nonaktif', '09:00', '12:00'],
]);

it('PK-10, D-650: asisten Perlu Konfigurasi dihitung, di praktik yang disimpan maupun di praktik lain', function (string $side) {
    if ($side === 'lain') {
        $this->rinaAtBudi->update(['status' => AssignmentStatus::PendingConfiguration, 'configured_at' => null]);
    } else {
        $this->rinaAtSari->update(['status' => AssignmentStatus::PendingConfiguration, 'configured_at' => null]);
    }

    [, $page] = ($this->storeSchedule)(($this->actor)('superadmin'));

    ($this->expectToast)($page, 'warning', $this->created.' '.$this->full);
})->with(['lain', 'yang disimpan']);

it('PK-10, D-650: sesi lawan yang sudah terbit dihitung sama dengan slot jadwal lawan yang belum terbit', function () {
    $this->budiSchedule->update(['is_active' => false]);
    ($this->budiSession)('2036-11-10 03:00:00', '2036-11-10 06:00:00', ['state' => SessionState::Closed]);

    [, $page] = ($this->storeSchedule)(($this->actor)('superadmin'));

    ($this->expectToast)($page, 'warning', $this->created.' '.$this->full);
});

it('PK-10, D-650: sesi lawan yang sudah selesai tidak dihitung', function () {
    $this->budiSchedule->update(['is_active' => false]);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 07:00:00', 'UTC'));
    ($this->budiSession)('2036-11-10 03:00:00', '2036-11-10 06:00:00');

    [, $page] = ($this->storeSchedule)(($this->actor)('superadmin'), '09:00', '12:00', ['day_of_week' => 2]);

    ($this->expectToast)($page, 'success', $this->created);
});

it('PK-10, D-489, D-650: jam dibandingkan dalam UTC antara WIB, WITA, dan WIT', function (string $timezone, string $start, string $end, bool $warned) {
    // Sari di Padang (WIB) Senin 09.00-10.00 = 02.00-03.00 UTC; Budi dipindah ke cabang lain berzona waktu `$timezone`.
    $other = ($this->makeBranch)('Zona Uji', $timezone);
    DoctorBranch::factory()->create(['doctor_id' => $this->budi->id, 'branch_id' => $other->id]);
    $this->rinaAtBudi->update(['branch_id' => $other->id]);
    $this->budiSchedule->update(['branch_id' => $other->id, 'start_time' => $start.':00', 'end_time' => $end.':00']);

    [, $page] = ($this->storeSchedule)(($this->actor)('superadmin'), '09:00', '10:00');

    ($this->expectToast)($page, $warned ? 'warning' : 'success', $this->created.($warned ? ' Asisten Rina Uji juga bertugas untuk drg. Budi Uji di cabang Zona Uji pada jam ini.' : ''));
})->with([
    'WIB sama jam' => ['Asia/Jakarta', '09:00', '10:00', true], 'WIB bersambung' => ['Asia/Jakarta', '10:00', '11:00', false],
    'WITA beririsan' => ['Asia/Makassar', '10:00', '11:00', true], 'WITA jam lokal sama tidak beririsan' => ['Asia/Makassar', '09:00', '10:00', false],
    'WIT beririsan' => ['Asia/Jayapura', '11:00', '12:00', true], 'WIT jam lokal sama tidak beririsan' => ['Asia/Jayapura', '09:00', '10:00', false],
]);

it('PK-10, D-650: pola jadwal lawan yang belum menerbitkan sesi apa pun tetap dibandingkan', function () {
    // Jadwal Budi Senin 10.00-13.00 belum punya sesi terbit sama sekali; jadwal Sari baru memakai Senin juga.
    expect(AppointmentSession::query()->count())->toBe(0);

    [, $page] = ($this->storeSchedule)(($this->actor)('superadmin'));

    ($this->expectToast)($page, 'warning', $this->created.' '.$this->full);
    // D-514: sesi Sari langsung terbit saat disimpan; praktik Budi tetap dibandingkan dari polanya.
    expect(AppointmentSession::query()->where('doctor_id', $this->budi->id)->count())->toBe(0);
});

// ------------------------------------------------------------------ jadwal mingguan: ubah, aktifkan, nonaktifkan

it('PK-10, D-650: ubah pola jadwal yang membuat slot baru beririsan memberi peringatan; ubah kuota, nonaktifkan, dan pola tanpa slot baru tidak', function (string $case, array $changes, ?string $warning) {
    $schedule = ($this->sariSchedule)($case === 'aktifkan kembali' ? ['is_active' => false] : []);

    [$redirect, $page] = ($this->submit)(($this->actor)('superadmin'), 'patch', route('staff.schedules.update', $schedule), $changes);

    $redirect->assertRedirect(route('staff.schedules.index'));
    ($this->expectToast)($page, $warning === null ? 'success' : 'warning', 'Jadwal rutin berhasil diperbarui.'.($warning === null ? '' : ' '.$this->full));
})->with([
    'jam diubah ke irisan' => ['jam diubah', ['start_time' => '09:00', 'end_time' => '12:00'], 'warn'],
    'hari diubah ke irisan' => ['hari diubah', ['day_of_week' => 1, 'start_time' => '10:00', 'end_time' => '11:00'], 'warn'],
    'aktifkan kembali' => ['aktifkan kembali', ['is_active' => true, 'start_time' => '09:00', 'end_time' => '12:00'], 'warn'],
    'kuota saja' => ['kuota', ['default_capacity' => 8], null],
    'nonaktifkan' => ['nonaktifkan', ['is_active' => false], null],
    'jam diubah tanpa irisan' => ['jam tanpa irisan', ['start_time' => '15:00', 'end_time' => '17:00'], null],
]);

it('PK-10, D-650: sesi lama dari pola sebelumnya yang sudah terbit tidak dibandingkan, hanya slot dari pola baru', function () {
    // Pola lama Sari Senin 10.00-11.00 sudah menerbitkan sesi yang beririsan dengan Budi; pola baru 14.00-16.00 tidak beririsan.
    $schedule = ($this->sariSchedule)(['start_time' => '10:00:00', 'end_time' => '11:00:00']);
    ($this->sariSession)('2036-11-10 03:00:00', '2036-11-10 04:00:00', ['practice_schedule_id' => $schedule->id]);

    [, $page] = ($this->submit)(($this->actor)('superadmin'), 'patch', route('staff.schedules.update', $schedule), ['start_time' => '14:00', 'end_time' => '16:00']);

    ($this->expectToast)($page, 'success', 'Jadwal rutin berhasil diperbarui.');
});

// ------------------------------------------------------------------ sesi manual, ubah jam, buka kembali

it('PK-10, D-650: sesi manual baru yang beririsan memberi peringatan dan tersimpan', function () {
    ($this->budiSession)('2036-11-10 03:00:00', '2036-11-10 06:00:00');
    $this->budiSchedule->update(['is_active' => false]);

    [$redirect, $page] = ($this->submit)(($this->actor)('superadmin'), 'post', route('staff.sessions.store'), [
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2036-11-10',
        'start_time' => '09:00', 'end_time' => '12:00', 'capacity' => 5,
    ]);

    $redirect->assertRedirect(route('staff.sessions.index'));
    expect(AppointmentSession::query()->where('doctor_id', $this->sari->id)->count())->toBe(1);
    ($this->expectToast)($page, 'warning', 'Sesi manual berhasil ditambahkan. '.$this->full);
});

it('PK-10, D-650: sesi yang jamnya digeser beririsan memberi peringatan; kuota saja, batal, dan buka kembali dari Ditutup tidak', function (string $case, array $changes, array $sessionState, bool $warned) {
    $this->budiSchedule->update(['is_active' => false]);
    ($this->budiSession)('2036-11-10 03:00:00', '2036-11-10 06:00:00');
    $session = ($this->sariSession)('2036-11-10 00:00:00', '2036-11-10 01:00:00', $sessionState);

    [, $page] = ($this->submit)(($this->actor)('superadmin'), 'patch', route('staff.sessions.update', $session), $changes);

    ($this->expectToast)($page, $warned ? 'warning' : 'success', 'Sesi berhasil diperbarui.'.($warned ? ' '.$this->full : ''));
})->with([
    'geser ke irisan' => ['geser', ['start_time' => '09:00', 'end_time' => '12:00'], [], true],
    'kuota saja' => ['kuota', ['capacity' => 9], [], false],
    'batalkan' => ['batal', ['state' => 'cancelled'], [], false],
    'geser sesi Dibatalkan yang tetap Dibatalkan' => ['geser dibatalkan', ['start_time' => '09:00', 'end_time' => '12:00', 'state' => 'cancelled'], ['state' => SessionState::Cancelled], false],
    'buka kembali dari Dibatalkan' => ['buka kembali', ['state' => 'open', 'start_time' => '09:00', 'end_time' => '12:00'], ['state' => SessionState::Cancelled], true],
    'buka kembali dari Ditutup' => ['buka kembali ditutup', ['state' => 'open'], ['state' => SessionState::Closed, 'starts_at' => '2036-11-10 03:30:00', 'ends_at' => '2036-11-10 05:00:00'], false],
]);

// ------------------------------------------------------------------ bentuk toast, batas, kebocoran

it('PK-10, D-650: lebih dari tiga kalimat menjadi tiga pertama menurut nama lalu satu kalimat "Ada n bentrok tugas asisten lainnya."', function (int $others, string $suffix) {
    $names = ['Ani Uji', 'Bayu Uji', 'Citra Uji', 'Dewi Uji', 'Eko Uji'];
    foreach (array_slice($names, 0, $others) as $name) {
        ($this->assign)($name, $this->sari, $this->padang);
        ($this->assign)($name, $this->budi, $this->bukittinggi);
    }

    [, $page] = ($this->storeSchedule)(($this->actor)('superadmin'));

    $sentence = fn (string $name): string => "Asisten {$name} juga bertugas untuk drg. Budi Uji di cabang Bukittinggi Uji pada jam ini.";
    $listed = collect([...array_slice($names, 0, $others), 'Rina Uji'])->sort()->values()->take(3)->map($sentence)->implode(' ');
    ($this->expectToast)($page, 'warning', $this->created.' '.$listed.$suffix);
})->with([[2, ''], [3, ' Ada 1 bentrok tugas asisten lainnya.'], [5, ' Ada 3 bentrok tugas asisten lainnya.']]);

it('PK-10, D-649: beberapa bentrok tersembunyi untuk asisten yang sama menjadi satu kalimat, pasangan lain tetap kalimat sendiri', function () {
    $zona = ($this->makeBranch)('Zona Uji');
    $lain = ($this->makeDoctor)('drg. Lain Uji', $zona);
    ($this->assign)('Rina Uji', $lain, $zona);
    PracticeSchedule::factory()->create([
        'doctor_id' => $lain->id, 'branch_id' => $zona->id, 'day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '11:00:00', 'session_duration_minutes' => 60,
    ]);

    [$redirect, $page, $session] = ($this->storeSchedule)($this->sari->user);

    ($this->expectToast)($page, 'warning', $this->created.' '.$this->hidden);
    foreach ([$redirect->getContent(), $session, $page->getContent()] as $content) {
        expect($content)->not->toContain('Lain Uji')->not->toContain('Zona Uji')->not->toContain('Budi')->not->toContain('Bukittinggi');
    }
});

it('PK-10: simpanan yang ditolak validasi tidak memberi toast peringatan dan tidak mengubah data', function () {
    ($this->sariSession)('2036-11-10 02:00:00', '2036-11-10 03:00:00');

    [, $page, $session] = ($this->storeSchedule)(($this->actor)('superadmin'), '09:00', '10:00');

    expect($session)->toContain('Jam praktik bertumpang tindih dengan sesi lain dokter ini');
    $this->assertDatabaseCount('practice_schedules', 1);
    $page->assertInertia(fn (Assert $inertia) => $inertia->missingFlash('toast'));
});

it('PK-10, D-649: peringatan hanya toast, tidak masuk audit atau log', function () {
    ($this->storeSchedule)(($this->actor)('superadmin'));

    expect(DB::table('activity_log')->get()->toJson())->not->toContain('juga bertugas')->not->toContain('Rina');
});

it('PK-10, D-650: jumlah query peringatan tetap walau pasangan dan dokter lawan bertambah', function () {
    $schedule = PracticeSchedule::factory()->create([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1,
        'start_time' => '09:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 60,
    ]);
    $actor = ($this->actor)('superadmin');
    $count = function () use ($schedule, $actor): int {
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries++;
        });
        app(AssistantClashWarning::class)->forSchedule($schedule, $actor);

        return $queries;
    };
    $count(); // pemanasan: cache izin Spatie dimuat pada panggilan pertama
    $small = $count();

    foreach (['Ani Uji', 'Bayu Uji'] as $name) {
        $branch = ($this->makeBranch)("{$name} Cabang");
        $doctor = ($this->makeDoctor)("drg. {$name}", $branch);
        ($this->assign)($name, $this->sari, $this->padang);
        ($this->assign)($name, $doctor, $branch);
        ($this->assign)('Rina Uji', $doctor, $branch);
        PracticeSchedule::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 60]);
        AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'starts_at' => '2036-11-17 02:00:00', 'ends_at' => '2036-11-17 05:00:00']);
    }

    expect($count())->toBe($small);
});

it('PK-26, PK-10, D-649, D-650: peringatan tetap muncul walau sesi jadwal langsung terbit saat disimpan', function (string $path) {
    $message = match ($path) {
        'jadwal baru' => function (): array {
            [, $page] = ($this->storeSchedule)(($this->actor)('superadmin'), '08:00', '11:00');

            return [$page, $this->created.' '.$this->full];
        },
        'pola berubah', 'diaktifkan kembali' => function () use ($path): array {
            $schedule = ($this->sariSchedule)($path === 'pola berubah' ? [] : ['start_time' => '08:00:00', 'end_time' => '11:00:00', 'is_active' => false]);
            [, $page] = ($this->submit)(($this->actor)('superadmin'), 'patch', route('staff.schedules.update', $schedule),
                $path === 'pola berubah' ? ['start_time' => '08:00', 'end_time' => '11:00'] : ['is_active' => true]);

            return [$page, 'Jadwal rutin berhasil diperbarui. '.$this->full];
        },
        // Dina menyelesaikan onboarding; Rina, asisten lain di praktik itu, yang bentrok karena baris baru itu.
        'onboarding' => function (): array {
            $dina = ($this->assign)('Dina Uji', $this->sari, $this->padang, AssignmentStatus::PendingConfiguration);
            [, $page] = ($this->submit)($dina->assistantUser, 'post', route('staff.onboarding.complete', $dina), [
                'late_after_minutes' => 15, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true,
                'practice_schedules' => [['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '11:00', 'session_duration_minutes' => 60, 'default_capacity' => 5]],
            ]);

            return [$page, trans('assistants.onboarding_completed').' '.$this->hidden];
        },
    };
    [$page, $expected] = $message();

    expect(AppointmentSession::query()->where('doctor_id', $this->sari->id)->where('starts_at', '2036-11-10 03:00:00')->exists())->toBeTrue();
    ($this->expectToast)($page, 'warning', $expected);
})->with(['jadwal baru', 'pola berubah', 'diaktifkan kembali', 'onboarding']);

it('PK-10, D-516: generator tetap menerbitkan sesi kedua dokter walau asisten bentrok', function () {
    ($this->storeSchedule)(($this->actor)('superadmin'));

    app(GenerateSessions::class)->handle();

    expect(AppointmentSession::query()->where('doctor_id', $this->sari->id)->where('starts_at', '2036-11-10 02:00:00')->exists())->toBeTrue()
        ->and(AppointmentSession::query()->where('doctor_id', $this->budi->id)->where('starts_at', '2036-11-10 03:00:00')->exists())->toBeTrue();
});
