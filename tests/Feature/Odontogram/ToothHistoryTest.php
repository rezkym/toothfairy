<?php

use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\PeriodontalMeasurement;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| Riwayat satu gigi (domains/07-odontogram/spec.md §4.12, backend.md §5.6). Fixture tetap: pasien Budi Santoso, drg. Sari
| (pembaca), drg. Andi (dokter lain), Cabang Utama. Hari ini 12 Desember 2026.
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-12 05:00:00', 'UTC'));

    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $this->branchTwo = Branch::factory()->create(['name' => 'Cabang Kedua', 'timezone' => 'Asia/Makassar']);
    $this->doctorNamed = function (string $displayName): User {
        $user = User::factory()->doctor()->withCurrentConsent()->create();
        $user->doctor()->sole()->update(['display_name' => $displayName]);

        return $user;
    };
    $this->sari = ($this->doctorNamed)('drg. Sari');
    $this->andi = ($this->doctorNamed)('drg. Andi');
    $this->patient = Patient::factory()->create(['name' => 'Budi Santoso']);
    $this->caries = ToothCondition::factory()->create(['label' => 'Karies']);
    $this->filling = ToothCondition::factory()->create(['label' => 'Tambalan']);

    $this->visitBy = function (User $doctorUser, string $startedAt, ?Branch $branch = null, ?Patient $patient = null): Visit {
        $doctor = $doctorUser->doctor()->sole();
        $branch ??= $this->branch;
        DoctorBranch::query()->firstOrCreate(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);

        return Visit::factory()->create([
            'patient_id' => ($patient ?? $this->patient)->id, 'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
            'started_at' => $startedAt,
        ]);
    };
    $this->record = fn (Visit $visit, int $tooth = 16, ?ToothCondition $condition = null, ?string $surface = 'occlusal', ?string $note = null): OdontogramEntry => OdontogramEntry::factory()->create([
        'visit_id' => $visit->id, 'patient_id' => $visit->patient_id, 'tooth_number' => $tooth, 'surface' => $surface,
        'tooth_condition_id' => ($condition ?? $this->caries)->id, 'note' => $note,
    ]);
    $this->assistantFor = fn (User $doctorUser, ?Branch $branch = null): User => User::factory()
        ->assistantOf($doctorUser->doctor()->sole(), $branch ?? $this->branch)->withCurrentConsent()->create();

    $this->history = fn (User $user, Visit $visit, int|string $tooth = 16, int|string|null $before = null): TestResponse => $this->actingAs($user)
        ->getJson('/staff/visits/'.$visit->id.'/odontogram/'.$tooth.'/history'.($before === null ? '' : '?before='.$before));
    $this->ids = fn (TestResponse $response): array => array_column($response->assertOk()->json('visits'), 'id');
    $this->unchanged = fn (TestResponse $response): array => array_column($response->assertOk()->json('visits'), 'unchanged');
    $this->entry = fn (ToothCondition $condition, ?string $note = null, ?string $surface = 'occlusal', string $label = 'Oklusal/Insisal'): array => [
        'surface' => $surface, 'surface_label' => $label, 'tooth_condition_id' => $condition->id,
        'condition_label' => $condition->label, 'note' => $note,
    ];
    $this->crossDoctorLogs = fn () => Activity::query()->where('description', 'view_cross_doctor_history')->orderBy('id')->get();
    $this->medicalReadLogs = fn () => Activity::query()->where('description', 'view_medical_records')->orderBy('id')->get();
    $this->doctorIds = fn (User ...$doctorUsers): array => collect($doctorUsers)
        ->map(fn (User $user): int => $user->doctor()->sole()->id)->sort()->values()->all();
    $this->superadmin = fn (): User => User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
});

// ---------------------------------------------------------------- isi daftar

it('07 §4.12, D-1046: contoh gigi 16 memberi urutan, isi, "tidak berubah", dan "kunjungan ini" dengan kunci JSON persis', function () {
    $august = ($this->visitBy)($this->andi, '2026-08-03 03:00:00');
    $september = ($this->visitBy)($this->andi, '2026-09-20 03:00:00');
    $december = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($august, note: 'Ngilu saat minum dingin');
    ($this->record)($september, note: 'Ngilu saat minum dingin');
    ($this->record)($december, condition: $this->filling, note: 'Kontrol 6 bulan');

    $row = fn (Visit $visit, string $startedAt, string $doctorName, bool $isCurrent, bool $unchanged, array $entries): array => [
        'id' => $visit->id, 'started_at' => $startedAt, 'branch_timezone' => 'Asia/Jakarta', 'doctor_name' => $doctorName,
        'is_current' => $isCurrent, 'unchanged' => $unchanged, 'entries' => $entries,
    ];

    expect(($this->history)($this->sari, $december)->assertOk()->json())->toBe([
        'tooth_number' => 16,
        'visits' => [
            $row($december, '2026-12-12T03:00:00.000000Z', 'drg. Sari', true, false, [($this->entry)($this->filling, 'Kontrol 6 bulan')]),
            $row($september, '2026-09-20T03:00:00.000000Z', 'drg. Andi', false, true, []),
            $row($august, '2026-08-03T03:00:00.000000Z', 'drg. Andi', false, false, [($this->entry)($this->caries, 'Ngilu saat minum dingin')]),
        ],
        'next_before' => null,
    ]);
});

it('07 §4.12: entri yang sudah diganti tidak tampil, dan koreksi yang kembali ke isi semula tetap "tidak berubah"', function () {
    $older = ($this->visitBy)($this->sari, '2026-09-20 03:00:00');
    $newer = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($older);
    ($this->record)($newer, condition: $this->filling)->forceFill(['superseded_at' => '2026-12-12 03:10:00'])->save();
    ($this->record)($newer);

    $response = ($this->history)($this->sari, $newer);

    expect(($this->unchanged)($response))->toBe([true, false])
        ->and($response->json('visits.0.entries'))->toBe([])
        ->and($response->getContent())->not->toContain('Tambalan');
});

it('07 §4.12: beda hanya catatan, permukaan, atau kondisi bukan "tidak berubah"', function (string $difference) {
    $older = ($this->visitBy)($this->sari, '2026-09-20 03:00:00');
    $newer = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($older, note: 'Lama');
    match ($difference) {
        'catatan' => ($this->record)($newer, note: 'Baru'),
        'permukaan' => ($this->record)($newer, surface: 'mesial', note: 'Lama'),
        'kondisi' => ($this->record)($newer, condition: $this->filling, note: 'Lama'),
    };

    $response = ($this->history)($this->sari, $newer);

    expect(($this->unchanged)($response))->toBe([false, false])
        ->and($response->json('visits.0.entries'))->toHaveCount(1);
})->with(['catatan', 'permukaan', 'kondisi']);

it('07 §4.12, D-1046: gigi yang dikosongkan di tengah tetap tampil sebagai baris sendiri dan tidak ada yang "tidak berubah"', function () {
    $august = ($this->visitBy)($this->sari, '2026-08-03 03:00:00');
    $september = ($this->visitBy)($this->sari, '2026-09-20 03:00:00');
    $december = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($august);
    ($this->record)($september, 26);
    ($this->record)($december);

    $response = ($this->history)($this->sari, $december);

    expect(($this->ids)($response))->toBe([$december->id, $september->id, $august->id])
        ->and(($this->unchanged)($response))->toBe([false, false, false])
        ->and($response->json('visits.1.entries'))->toBe([]);
});

it('07 §4.12: dua kunjungan berurutan tanpa entri gigi itu: yang lebih baru "tidak berubah"', function () {
    $august = ($this->visitBy)($this->sari, '2026-08-03 03:00:00');
    $september = ($this->visitBy)($this->sari, '2026-09-20 03:00:00');
    $december = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($august);
    ($this->record)($september, 26);
    ($this->record)($december, 26);

    expect(($this->unchanged)(($this->history)($this->sari, $december)))->toBe([true, false, false]);
});

it('07 §4.12, D-1046: kunjungan sebelum catatan pertama gigi itu, tanpa odontogram, hanya periodontal, dan pasien lain tidak tampil', function () {
    $beforeFirstRecord = ($this->visitBy)($this->sari, '2026-07-01 03:00:00');
    ($this->record)($beforeFirstRecord, 26);
    $first = ($this->visitBy)($this->sari, '2026-08-03 03:00:00');
    ($this->record)($first);
    ($this->visitBy)($this->sari, '2026-09-01 03:00:00');
    $periodontalOnly = ($this->visitBy)($this->sari, '2026-10-01 03:00:00');
    PeriodontalMeasurement::factory()->create([
        'visit_id' => $periodontalOnly->id, 'patient_id' => $this->patient->id, 'tooth_number' => 16, 'site' => 'mid_buccal',
    ]);
    $allSuperseded = ($this->visitBy)($this->sari, '2026-11-01 03:00:00');
    ($this->record)($allSuperseded)->forceFill(['superseded_at' => '2026-11-01 04:00:00'])->save();
    ($this->record)(($this->visitBy)($this->sari, '2026-11-02 03:00:00', null, Patient::factory()->create()));
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');

    expect(($this->ids)(($this->history)($this->sari, $current)))->toBe([$first->id]);
});

it('07 §4.12: gigi yang belum pernah dicatat memberi daftar kosong', function () {
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($current, 26);

    expect(($this->history)($this->sari, $current)->assertOk()->json())
        ->toBe(['tooth_number' => 16, 'visits' => [], 'next_before' => null]);
});

it('07 §4.12: kondisi yang sudah dinonaktifkan tetap tampil dengan labelnya', function () {
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($current);
    $this->caries->update(['is_active' => false]);

    expect(($this->history)($this->sari, $current)->assertOk()->json('visits.0.entries'))->toBe([($this->entry)($this->caries)]);
});

it('07 §4.12: entri diurutkan menurut urutan permukaan odontogram, seluruh gigi lebih dulu', function () {
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($current, surface: 'occlusal');
    ($this->record)($current, surface: 'mesial');
    ($this->record)($current, surface: null);

    expect(($this->history)($this->sari, $current)->assertOk()->json('visits.0.entries'))->toBe([
        ($this->entry)($this->caries, null, null, 'Seluruh gigi'),
        ($this->entry)($this->caries, null, 'mesial', 'Mesial'),
        ($this->entry)($this->caries, null, 'occlusal', 'Oklusal/Insisal'),
    ]);
});

it('07 §4.12, D-1046: membuka kunjungan lama menampilkan kunjungan sesudahnya, "kunjungan ini" tetap di tempatnya', function () {
    $august = ($this->visitBy)($this->sari, '2026-08-03 03:00:00');
    $september = ($this->visitBy)($this->sari, '2026-09-20 03:00:00');
    $december = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($august);
    ($this->record)($september);
    ($this->record)($december, condition: $this->filling);

    $response = ($this->history)($this->sari, $september);

    expect(($this->ids)($response))->toBe([$december->id, $september->id, $august->id])
        ->and(array_column($response->json('visits'), 'is_current'))->toBe([false, true, false]);
});

// ---------------------------------------------------------------- bertahap

it('07 §4.12, D-1046: 23 kunjungan terbagi 10, 10, 3 tanpa lewat atau ganda, juga pada waktu yang sama di batas bagian', function () {
    $visits = [];
    foreach (range(1, 23) as $number) {
        // Kunjungan ke-13 dan ke-14 mulai bersamaan: tepat di batas bagian pertama.
        $startedAt = $number === 14 ? $visits[13]->started_at->toDateTimeString() : sprintf('2026-10-%02d 03:00:00', $number);
        $visits[$number] = ($this->visitBy)($this->sari, $startedAt);
        // Isi berbeda antara kunjungan ke-14 dan ke-13 (baris ke-10 dan ke-11) serta ke-4 dan ke-3 (baris ke-20 dan ke-21).
        ($this->record)($visits[$number], note: match (true) {
            $number >= 14 => 'Tiga',
            $number >= 4 => 'Dua',
            default => 'Satu',
        });
    }
    $current = $visits[23];
    $expected = array_map(fn (int $number): int => $visits[$number]->id, range(23, 1));

    $first = ($this->history)($this->sari, $current);
    expect(($this->ids)($first))->toBe(array_slice($expected, 0, 10))
        ->and($first->json('next_before'))->toBe($visits[14]->id)
        // Baris ke-10 (kunjungan ke-14) dibandingkan dengan yang ke-11 (kunjungan ke-13), yang tidak dikirim.
        ->and($first->json('visits.9.unchanged'))->toBeFalse()
        ->and($first->json('visits.8.unchanged'))->toBeTrue();

    ($this->record)(($this->visitBy)($this->sari, '2026-12-12 04:00:00'));

    $second = ($this->history)($this->sari, $current, 16, $first->json('next_before'));
    expect(($this->ids)($second))->toBe(array_slice($expected, 10, 10))
        ->and($second->json('next_before'))->toBe($visits[4]->id)
        // Baris ke-20 (kunjungan ke-4) dibandingkan dengan kunjungan ke-3 yang isinya lain.
        ->and($second->json('visits.9.unchanged'))->toBeFalse()
        ->and($second->json('visits.8.unchanged'))->toBeTrue();

    $third = ($this->history)($this->sari, $current, 16, $second->json('next_before'));
    expect(($this->ids)($third))->toBe(array_slice($expected, 20))
        ->and($third->json('next_before'))->toBeNull()
        ->and(($this->unchanged)($third))->toBe([true, true, false]);
});

it('07 §4.12: tepat 10 kunjungan tidak punya lanjutan; 11 kunjungan menyisakan satu', function (int $total, int $rest) {
    foreach (range(1, $total) as $day) {
        $visit = ($this->visitBy)($this->sari, sprintf('2026-10-%02d 03:00:00', $day));
        ($this->record)($visit);
    }

    $first = ($this->history)($this->sari, $visit);
    expect(($this->ids)($first))->toHaveCount(10);

    if ($rest === 0) {
        expect($first->json('next_before'))->toBeNull();

        return;
    }

    $second = ($this->history)($this->sari, $visit, 16, $first->json('next_before'));
    expect(($this->ids)($second))->toHaveCount($rest)->and($second->json('next_before'))->toBeNull();
})->with([[10, 0], [11, 1]]);

it('07 §4.12: `before` yang tidak ada, milik pasien lain, atau di luar lingkup asisten dijawab 404 yang sama', function () {
    $hidden = ($this->visitBy)($this->andi, '2026-09-20 03:00:00');
    $older = ($this->visitBy)($this->sari, '2026-10-01 03:00:00');
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($older);
    ($this->record)($current);
    $foreign = ($this->visitBy)($this->sari, '2026-10-02 03:00:00', null, Patient::factory()->create());
    $assistant = ($this->assistantFor)($this->sari);

    expect(($this->ids)(($this->history)($assistant, $current, 16, $current->id)))->toBe([$older->id]);
    foreach ([$current->id + 1000, $foreign->id, $hidden->id] as $before) {
        ($this->history)($assistant, $current, 16, $before)->assertNotFound()->assertDontSee('Oklusal');
    }
});

it('07 §4.12: `before` yang bukan bilangan bulat positif ditolak 422', function (string $before) {
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');

    ($this->history)($this->sari, $current, 16, $before)->assertUnprocessable()->assertJsonValidationErrorFor('before');
})->with(['abc', '0', '-1', '1.5', '']);

it('07 backend.md §5.6, 04 §Privasi: jawaban riwayat tidak boleh disimpan peramban, berisi maupun kosong', function (string $actor, int $tooth, int $rows) {
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($current);
    $user = $actor === 'dokter' ? $this->sari : ($this->superadmin)();

    $response = ($this->history)($user, $current, $tooth)->assertOk()->assertJsonCount($rows, 'visits');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
})->with(['dokter', 'superadmin'])->with(['berisi' => [16, 1], 'kosong' => [26, 0]]);

// ---------------------------------------------------------------- peran dan lingkup

it('07 §4.12, D-1047: dokter pemilik, dokter lain yang pernah menangani, asisten di praktik, dan Superadmin membaca', function (string $actor) {
    ($this->record)(($this->visitBy)($this->andi, '2026-09-20 03:00:00'));
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($current);
    $user = match ($actor) {
        'dokter pemilik' => $this->sari,
        'dokter lain yang pernah menangani' => $this->andi,
        'asisten di praktik' => ($this->assistantFor)($this->sari),
        'superadmin' => ($this->superadmin)(),
    };

    ($this->history)($user, $current)->assertOk()->assertJsonPath('visits.0.id', $current->id);
})->with(['dokter pemilik', 'dokter lain yang pernah menangani', 'asisten di praktik', 'superadmin']);

it('07 §4.12, D-1047: akun di luar lingkup ditolak tanpa isi klinis dan tanpa catatan baca', function (string $actor, int $status) {
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($current, note: 'Catatan privat');
    $user = match ($actor) {
        'dokter yang tidak pernah menangani' => $this->andi,
        'asisten di luar praktik' => ($this->assistantFor)($this->andi),
        // Masih punya penugasan aktif lain; tanpa satu pun, gerbang onboarding (02 backend.md §4.6) mengalihkan lebih dulu.
        'penugasan dicabut' => tap(($this->assistantFor)($this->andi), fn (User $assistant) => DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $this->sari->doctor()->sole()->id, 'assistant_user_id' => $assistant->id, 'branch_id' => $this->branch->id,
            'status' => 'revoked',
        ])),
        'admin cabang' => User::factory()->withCurrentConsent()->adminOf($this->branch)->create(),
        'pasien' => User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
        'superadmin tanpa izin' => tap(($this->superadmin)(), fn () => Role::findByName('superadmin', 'web')
            ->revokePermissionTo('medical-records.view')),
    };

    expect(($this->history)($user, $current)->assertDontSee('Catatan privat')->status())->toBe($status);
    $this->assertDatabaseCount('activity_log', 0);
    ($this->history)($this->sari, $current)->assertOk()->assertSee('Catatan privat');
})->with([
    ['dokter yang tidak pernah menangani', 404],
    ['asisten di luar praktik', 404],
    ['penugasan dicabut', 404],
    ['admin cabang', 403],
    ['pasien', 403],
    ['superadmin tanpa izin', 403],
]);

it('07 §4.12: tamu diarahkan ke halaman masuk', function () {
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');

    $this->get('/staff/visits/'.$current->id.'/odontogram/16/history')->assertRedirect(route('login'));
});

it('07 §4.12, D-1047: kunjungan cabang lain dibaca dokter yang pernah menangani, bukan asisten cabang ini', function () {
    $elsewhere = ($this->visitBy)($this->sari, '2026-12-12 03:00:00', $this->branchTwo);
    ($this->record)($elsewhere);
    $here = ($this->visitBy)($this->sari, '2026-10-01 03:00:00');
    ($this->record)($here);
    ($this->visitBy)($this->andi, '2026-08-01 03:00:00');
    $assistant = ($this->assistantFor)($this->sari);

    ($this->history)($this->andi, $elsewhere)->assertOk()->assertJsonPath('visits.0.branch_timezone', 'Asia/Makassar');
    ($this->history)($assistant, $elsewhere)->assertNotFound();
    expect(($this->ids)(($this->history)($assistant, $here)))->toBe([$here->id]);
});

it('07 §4.12, D-1047: asisten dua dokter melihat kunjungan keduanya, bukan dokter ketiga, dan "tidak berubah" hanya membandingkan yang terbaca', function () {
    $third = ($this->doctorNamed)('drg. Cici');
    $sariVisit = ($this->visitBy)($this->sari, '2026-09-01 03:00:00');
    $hidden = ($this->visitBy)($third, '2026-10-01 03:00:00');
    $andiVisit = ($this->visitBy)($this->andi, '2026-11-01 03:00:00');
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($sariVisit);
    ($this->record)($hidden, condition: $this->filling, note: 'Tersembunyi');
    ($this->record)($andiVisit);
    ($this->record)($current);
    $assistant = ($this->assistantFor)($this->sari);
    DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->andi->doctor()->sole()->id, 'assistant_user_id' => $assistant->id, 'branch_id' => $this->branch->id,
        'status' => 'active',
    ]);

    $response = ($this->history)($assistant, $current)->assertDontSee('Tersembunyi');

    expect(($this->ids)($response))->toBe([$current->id, $andiVisit->id, $sariVisit->id])
        ->and(($this->unchanged)($response))->toBe([true, true, false]);
});

it('07 §4.12, D-1046: titik awal daftar asisten tidak diambil dari kunjungan yang tersembunyi', function () {
    $hidden = ($this->visitBy)($this->andi, '2026-08-03 03:00:00');
    ($this->record)($hidden);
    $withoutTooth = ($this->visitBy)($this->sari, '2026-09-20 03:00:00');
    ($this->record)($withoutTooth, 26);
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($current, condition: $this->filling);

    expect(($this->ids)(($this->history)(($this->assistantFor)($this->sari), $current)))->toBe([$current->id]);
});

it('07 §4.12, D-1046: semua catatan gigi itu ada di kunjungan tersembunyi: daftar asisten kosong tanpa lanjutan', function () {
    ($this->record)(($this->visitBy)($this->andi, '2026-08-03 03:00:00'));
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($current, 26);

    expect(($this->history)(($this->assistantFor)($this->sari), $current)->assertOk()->json())
        ->toBe(['tooth_number' => 16, 'visits' => [], 'next_before' => null]);
});

it('07 §4.12, D-1046: pada waktu yang sama, titik awal mengikuti nomor kunjungan', function (bool $recordedInLarger) {
    $smaller = ($this->visitBy)($this->sari, '2026-09-20 03:00:00');
    $larger = ($this->visitBy)($this->sari, '2026-09-20 03:00:00');
    ($this->record)($smaller, $recordedInLarger ? 26 : 16);
    ($this->record)($larger, $recordedInLarger ? 16 : 26);

    expect(($this->ids)(($this->history)($this->sari, $larger)))
        ->toBe($recordedInLarger ? [$larger->id] : [$larger->id, $smaller->id]);
})->with(['dicatat di nomor besar' => true, 'dicatat di nomor kecil' => false]);

it('07 §4.12, D-1047: akun dokter sekaligus asisten di kunjungan dokter yang dibantu melihat miliknya dan praktik itu saja, tanpa catatan lintas dokter', function () {
    $third = ($this->doctorNamed)('drg. Cici');
    $dual = User::factory()->doctor()->assistantOf($this->andi->doctor()->sole(), $this->branch)->withCurrentConsent()->create();
    $own = ($this->visitBy)($dual, '2026-09-01 03:00:00', $this->branchTwo);
    $hidden = ($this->visitBy)($third, '2026-10-01 03:00:00');
    $current = ($this->visitBy)($this->andi, '2026-12-12 03:00:00');
    ($this->record)($own);
    ($this->record)($hidden, note: 'Tersembunyi');
    ($this->record)($current);

    $asAssistant = ($this->history)($dual, $current)->assertDontSee('Tersembunyi');
    expect(($this->ids)($asAssistant))->toBe([$current->id, $own->id]);
    $this->assertDatabaseCount('activity_log', 0);

    expect(($this->ids)(($this->history)($dual, $own)))->toBe([$current->id, $hidden->id, $own->id])
        ->and(($this->crossDoctorLogs)())->toHaveCount(1);
});

it('07 §4.12, D-1047: setiap kunjungan yang dikirim lolos VisitPolicy::view', function (string $actor) {
    $third = ($this->doctorNamed)('drg. Cici');
    $visits = collect([
        ($this->visitBy)($this->sari, '2026-08-01 03:00:00'),
        ($this->visitBy)($this->andi, '2026-09-01 03:00:00'),
        ($this->visitBy)($third, '2026-10-01 03:00:00', $this->branchTwo),
        ($this->visitBy)($this->sari, '2026-11-01 03:00:00', $this->branchTwo),
        ($this->visitBy)($this->sari, '2026-12-12 03:00:00'),
    ])->each(fn (Visit $visit) => ($this->record)($visit));
    $current = $visits->last();
    $user = match ($actor) {
        'dokter pemilik' => $this->sari,
        'dokter lain yang pernah menangani' => $this->andi,
        'asisten' => ($this->assistantFor)($this->sari),
        'superadmin' => ($this->superadmin)(),
        'dokter sekaligus asisten' => User::factory()->doctor()->assistantOf($this->sari->doctor()->sole(), $this->branch)
            ->withCurrentConsent()->create(),
    };
    if ($actor === 'dokter sekaligus asisten') {
        // Dengan kunjungan sendiri, Policy membolehkan semuanya; daftar tetap hanya miliknya dan praktik yang dibantu.
        $visits->push(tap(($this->visitBy)($user, '2026-07-01 03:00:00'), fn (Visit $visit) => ($this->record)($visit)));
    }

    $sent = ($this->ids)(($this->history)($user, $current));
    $allowed = $visits->filter(fn (Visit $visit): bool => Gate::forUser($user->fresh())->allows('view', $visit->fresh()))
        ->sortByDesc('started_at')->pluck('id')->values()->all();

    expect($sent)->not->toBeEmpty()->and(array_diff($sent, $allowed))->toBe([]);
    // Akun ganda yang bertindak sebagai asisten lebih sempit daripada Policy [D-1047].
    if ($actor === 'dokter sekaligus asisten') {
        expect(count($sent))->toBeLessThan(count($allowed));
    } else {
        expect($sent)->toBe($allowed);
    }
})->with(['dokter pemilik', 'dokter lain yang pernah menangani', 'asisten', 'superadmin', 'dokter sekaligus asisten']);

// ---------------------------------------------------------------- catatan pembacaan

it('07 §4.12, D-1048, ACCESS-12: dokter menulis satu catatan lintas dokter dengan dokter dari kunjungan yang dikirim, tanpa isi klinis', function () {
    $third = ($this->doctorNamed)('drg. Cici');
    $first = ($this->visitBy)($this->andi, '2026-08-03 03:00:00');
    $same = ($this->visitBy)($third, '2026-09-20 03:00:00', $this->branchTwo);
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($first, note: 'Catatan privat');
    ($this->record)($same, note: 'Catatan privat');
    ($this->record)($current, condition: $this->filling);
    MedicalRecord::factory()->create(['visit_id' => $first->id, 'diagnosis' => 'Diagnosis privat']);

    $response = ($this->history)($this->sari, $current)->assertOk();

    expect($response->json('visits.1.unchanged'))->toBeTrue();
    $log = Activity::query()->sole();
    expect($log->log_name)->toBe('medical-records')->and($log->description)->toBe('view_cross_doctor_history')
        ->and($log->causer_id)->toBe($this->sari->id)->and($log->subject->is($current))->toBeTrue()
        ->and(collect($log->properties->toArray())->sortKeys()->all())->toBe([
            'doctor_ids' => ($this->doctorIds)($this->andi, $third), 'patient_id' => $this->patient->id, 'sources' => ['tooth_history'],
        ]);
    $stored = DB::table('activity_log')->value('properties');
    foreach (['Catatan privat', 'Diagnosis privat', 'Karies', 'Tambalan', 'occlusal', 'Budi Santoso', 'drg.'] as $secret) {
        expect($stored)->not->toContain($secret);
    }
});

it('07 §4.12, D-1048: kunjungan dokter lain tanpa entri gigi itu tetap masuk catatan', function () {
    $first = ($this->visitBy)($this->sari, '2026-08-03 03:00:00');
    $withoutTooth = ($this->visitBy)($this->andi, '2026-09-20 03:00:00');
    ($this->record)($first);
    ($this->record)($withoutTooth, 26);

    ($this->history)($this->sari, $first)->assertOk();

    expect(($this->crossDoctorLogs)()->sole()->properties->get('doctor_ids'))->toBe(($this->doctorIds)($this->andi));
});

it('07 §4.12, D-1048: tiap bagian menulis catatan sendiri, dengan dokter dari bagian itu saja', function () {
    $third = ($this->doctorNamed)('drg. Cici');
    // Kunjungan ke-11 (paling lama) milik drg. Cici: tidak dikirim di bagian pertama, jadi tidak dicatat di sana.
    ($this->record)(($this->visitBy)($third, '2026-10-01 03:00:00'));
    foreach (range(2, 11) as $day) {
        $current = ($this->visitBy)($day === 2 ? $this->andi : $this->sari, sprintf('2026-10-%02d 03:00:00', $day));
        ($this->record)($current);
    }

    $first = ($this->history)($this->sari, $current)->assertOk();
    expect(($this->crossDoctorLogs)()->sole()->properties->get('doctor_ids'))->toBe(($this->doctorIds)($this->andi));

    ($this->history)($this->sari, $current, 16, $first->json('next_before'))->assertOk();
    expect(($this->crossDoctorLogs)())->toHaveCount(2)
        ->and(($this->crossDoctorLogs)()->last()->properties->get('doctor_ids'))->toBe(($this->doctorIds)($third));
});

it('07 §4.12, D-1048: tidak ada catatan bila riwayat kosong atau hanya berisi kunjungan pembaca, juga saat kunjungan yang dibuka milik dokter lain', function () {
    $own = ($this->visitBy)($this->sari, '2026-08-03 03:00:00');
    $theirs = ($this->visitBy)($this->andi, '2026-12-12 03:00:00');
    ($this->record)($own);

    ($this->history)($this->sari, $theirs, 26)->assertOk()->assertJsonPath('visits', []);
    expect(($this->ids)(($this->history)($this->sari, $theirs)))->toBe([$own->id]);
    $this->assertDatabaseCount('activity_log', 0);
});

it('07 §4.12, D-1048: pembacaan asisten tidak dicatat', function () {
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($current);

    expect(($this->ids)(($this->history)(($this->assistantFor)($this->sari), $current)))->toBe([$current->id]);
    $this->assertDatabaseCount('activity_log', 0);
});

it('07 §4.12, D-1048, ACCESS-12: Superadmin menulis satu catatan per permintaan dengan kunjungan yang dikirim saja', function () {
    $visits = [];
    foreach (range(1, 11) as $day) {
        $visits[$day] = ($this->visitBy)($this->andi, sprintf('2026-10-%02d 03:00:00', $day));
        ($this->record)($visits[$day]);
    }
    $superadmin = ($this->superadmin)();
    $read = fn (array $visitIds): array => ['patient_id' => $this->patient->id, 'source' => 'tooth_history', 'visit_ids' => $visitIds];
    $logged = fn (): array => ($this->medicalReadLogs)()
        ->map(fn (Activity $log): array => collect($log->properties->toArray())->sortKeys()->all())->all();

    $first = ($this->history)($superadmin, $visits[11])->assertOk();
    $sent = array_map(fn (int $day): int => $visits[$day]->id, range(2, 11));
    expect($logged())->toBe([$read($sent)]);
    $log = ($this->medicalReadLogs)()->sole();
    expect($log->log_name)->toBe('medical-records')->and($log->causer_id)->toBe($superadmin->id)
        ->and($log->subject->is($visits[11]))->toBeTrue();

    ($this->history)($superadmin, $visits[11], 16, $first->json('next_before'))->assertOk();
    expect($logged())->toBe([$read($sent), $read([$visits[1]->id])])
        ->and(($this->crossDoctorLogs)())->toHaveCount(0);
});

it('07 §4.12, D-1048: Superadmin tetap dicatat walau riwayat giginya kosong', function () {
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');

    ($this->history)(($this->superadmin)(), $current)->assertOk()->assertJsonPath('visits', []);

    expect(($this->medicalReadLogs)()->sole()->properties->get('visit_ids'))->toBe([]);
});

it('07 §4.12, 04 §Audit, ACCESS-12: gagal menulis catatan menggagalkan permintaan tanpa mengirim isi klinis', function (string $actor) {
    ($this->record)(($this->visitBy)($this->andi, '2026-09-20 03:00:00'), note: 'Catatan privat');
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    $user = $actor === 'dokter' ? $this->sari : ($this->superadmin)();
    Activity::creating(fn () => throw new RuntimeException('log gagal'));
    try {
        ($this->history)($user, $current)->assertServerError()->assertDontSee('Catatan privat');
    } finally {
        Activity::flushEventListeners();
    }
    $this->assertDatabaseCount('activity_log', 0);
})->with(['dokter', 'superadmin']);

// ---------------------------------------------------------------- nomor gigi dan kueri

it('07 §4.12: nomor gigi di luar FDI 404, gigi susu diterima', function () {
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($current, 55);

    ($this->history)($this->sari, $current, 19)->assertNotFound();
    ($this->history)($this->sari, $current, 99)->assertNotFound();
    ($this->history)($this->sari, $current, 55)->assertOk()->assertJsonPath('tooth_number', 55)->assertJsonPath('visits.0.id', $current->id);
});

it('07 §4.12: jumlah kueri tidak bertambah menurut jumlah kunjungan, dokter, cabang, atau entri', function () {
    $current = ($this->visitBy)($this->sari, '2026-12-12 03:00:00');
    ($this->record)($current);
    $add = function (int $month): void {
        $visit = ($this->visitBy)(($this->doctorNamed)('drg. '.$month), sprintf('2026-%02d-01 03:00:00', $month), Branch::factory()->create());
        ($this->record)($visit, surface: 'mesial');
        ($this->record)($visit, surface: 'distal', condition: $this->filling);
    };
    $count = function () use ($current): array {
        $this->actingAs($this->sari->fresh());
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = $this->getJson('/staff/visits/'.$current->id.'/odontogram/16/history')->assertOk()->json('visits');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [count($rows), $queries];
    };

    $add(1);
    $count();
    [$smallRows, $smallQueries] = $count();
    foreach (range(2, 9) as $month) {
        $add($month);
    }
    [$bigRows, $bigQueries] = $count();

    expect([$smallRows, $bigRows])->toBe([2, 10])->and($bigQueries)->toBe($smallQueries);
});
