<?php

use App\Actions\Appointments\CreateWalkInAppointment;
use App\Actions\Patients\AddFamilyMember;
use App\Actions\Patients\UpdatePatientIdentity;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Support\SessionKey;

/*
| PK-20, domains/01-auth-account/spec.md §4 Pasien yang mirip dan NIK unik: peringatan pasien mirip saat petugas mendaftarkan walk-in dan
| saat pemilik akun menambah anggota keluarga.
*/

const SIMILAR_NIK = '1371010101800001';

const SIMILAR_RESOURCE_KEYS = ['id', 'name', 'medical_record_number', 'phone', 'account_user_id', 'relationship_to_account',
    'relationship_label', 'account_name', 'account_phone'];

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $this->makePractice = function (): array {
        $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
        $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
        $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id,
            'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00', 'capacity' => 3]);

        return [User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create(), $session];
    };
    [$this->staff, $this->session] = ($this->makePractice)();
    $this->existing = Patient::factory()->create(['name' => 'Budi Santoso', 'phone' => '6281211112222', 'birth_date' => '1980-05-02',
        'nik' => SIMILAR_NIK, 'address' => 'Alamat rahasia', 'medical_record_number' => 'RM-2036-00123']);
    $this->register = function (string $transport, array $patient, string $mode = 'offline'): TestResponse {
        $payload = ['patient_mode' => $mode, 'appointment_session_id' => $this->session->id, 'identity_verified' => true, ...$patient];

        return $transport === 'json' ? $this->actingAs($this->staff)->postJson('/staff/walk-in', $payload)
            : $this->actingAs($this->staff)->from('/staff/walk-in/create')->post('/staff/walk-in', $payload);
    };
    $this->assertSimilar = function (TestResponse $response, string $transport, string $reason, array $ids): void {
        $candidates = $transport === 'json'
            ? $response->assertConflict()->assertJsonPath('similar_reason', $reason)->json('similar_patients')
            : similarFlash($response->assertRedirect('/staff/walk-in/create')->assertSessionHasErrors('similar_patient'), $reason);
        expect(array_column($candidates, 'id'))->toBe($ids);
        foreach ($candidates as $candidate) {
            expect(array_keys($candidate))->toBe(SIMILAR_RESOURCE_KEYS);
        }
        $this->assertDatabaseCount('appointments', 0);
    };
});

/** @return list<array<string, mixed>> */
function similarFlash(TestResponse $response, string $reason): array
{
    $response->assertInertiaFlash('similar_reason', $reason);

    return session(SessionKey::FLASH_DATA)['similar_patients'];
}

dataset('jalur petugas', ['json', 'inertia']);

it('S1, D-493: nama dan tanggal lahir sama menahan pendaftaran dan menampilkan kandidat', function (string $transport) {
    $response = ($this->register)($transport, ['name' => 'Budi Santoso', 'phone' => '081399990000', 'birth_date' => '1980-05-02']);

    ($this->assertSimilar)($response, $transport, 'identity', [$this->existing->id]);
    $this->assertDatabaseCount('patients', 1);
})->with('jalur petugas');

it('S2, D-493: nomor HP dan tanggal lahir sama terdeteksi walau format nomor berbeda', function (string $transport, string $phone) {
    $response = ($this->register)($transport, ['name' => 'Nama Lain', 'phone' => $phone, 'birth_date' => '1980-05-02']);

    ($this->assertSimilar)($response, $transport, 'identity', [$this->existing->id]);
    $this->assertDatabaseCount('patients', 1);
})->with('jalur petugas')->with(['0812-1111-2222', '+6281211112222']);

it('S3, D-517: NIK sama menahan pendaftaran dengan alasan NIK dan mendahulukan pemilik NIK', function (string $transport) {
    $sameName = Patient::factory()->create(['name' => 'Wati Lestari', 'birth_date' => '1990-01-01']);
    $nikOwner = Patient::factory()->create(['nik' => '1371010101900002']);
    $response = ($this->register)($transport, ['name' => 'Wati Lestari', 'phone' => '081399990000', 'birth_date' => '1990-01-01', 'nik' => '1371010101900002']);

    ($this->assertSimilar)($response, $transport, 'nik', [$nikOwner->id, $sameName->id]);
    $this->assertDatabaseCount('patients', 3);
})->with('jalur petugas');

it('S4, D-493: petugas menegaskan orangnya berbeda sehingga pasien baru dibuat dengan No. RM sendiri', function (string $transport) {
    ($this->register)($transport, ['name' => 'Budi Santoso', 'phone' => '081399990000', 'birth_date' => '1980-05-02', 'confirm_new_patient' => true])
        ->assertSessionHasNoErrors();

    $patient = Appointment::query()->sole()->patient;
    expect($patient->id)->not->toBe($this->existing->id)
        ->and($patient->name)->toBe('Budi Santoso')
        ->and($patient->medical_record_number)->not->toBe('RM-2036-00123');
    $this->assertDatabaseCount('patients', 2);
})->with('jalur petugas');

it('S5, D-517: NIK sama tetap ditahan walau petugas mengirim penegasan', function (string $transport) {
    $response = ($this->register)($transport, ['name' => 'Nama Lain', 'phone' => '081399990000', 'nik' => SIMILAR_NIK, 'confirm_new_patient' => true]);

    ($this->assertSimilar)($response, $transport, 'nik', [$this->existing->id]);
    $this->assertDatabaseCount('patients', 1);
})->with('jalur petugas');

it('S6, D-517: setelah NIK dikosongkan pasien baru dibuat, atau peringatan lain tampil bila nama dan tanggal lahir sama', function (string $transport) {
    $response = ($this->register)($transport, ['name' => 'Budi Santoso', 'phone' => '081399990000', 'birth_date' => '1980-05-02', 'nik' => '']);
    ($this->assertSimilar)($response, $transport, 'identity', [$this->existing->id]);

    ($this->register)($transport, ['name' => 'Nama Lain', 'phone' => '081399990000', 'nik' => ''])->assertSessionHasNoErrors();
    expect(Appointment::query()->sole()->patient->name)->toBe('Nama Lain')
        ->and(Appointment::query()->sole()->patient->nik)->toBeNull();
})->with('jalur petugas');

it('S7, D-493: anggota akun yang mirip ditahan dan dibuat setelah penegasan', function (string $transport) {
    $owner = User::factory()->patientWithSelfProfile()->create();
    $member = ['name' => 'Budi Santoso', 'birth_date' => '1980-05-02', 'account_user_id' => $owner->id];

    $response = ($this->register)($transport, $member, 'family_member');
    ($this->assertSimilar)($response, $transport, 'identity', [$this->existing->id]);
    expect(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(1);

    ($this->register)($transport, [...$member, 'confirm_new_patient' => true], 'family_member')->assertSessionHasNoErrors();
    expect(Appointment::query()->sole()->patient->account_user_id)->toBe($owner->id);
    expect(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(2);
})->with('jalur petugas');

it('S8, D-493: beda huruf besar dan spasi tetap dianggap nama sama', function (string $name) {
    $response = ($this->register)('json', ['name' => $name, 'phone' => '081399990000', 'birth_date' => '1980-05-02']);

    ($this->assertSimilar)($response, 'json', 'identity', [$this->existing->id]);
})->with(['BUDI SANTOSO', '  budi santoso ']);

it('S8, D-493: tanpa tanggal lahir, tanggal lahir berbeda, atau nama beda satu huruf tidak memicu peringatan', function (array $patient) {
    ($this->register)('json', ['name' => 'Budi Santoso', 'phone' => '081399990000', ...$patient])->assertCreated();

    $this->assertDatabaseCount('patients', 2);
})->with([
    'tanpa tanggal lahir' => [['phone' => '081211112222']],
    'tanggal lahir berbeda' => [['phone' => '081211112222', 'birth_date' => '1980-05-03']],
    'nama beda satu huruf' => [['name' => 'Budi Santosa', 'birth_date' => '1980-05-02']],
]);

it('S9, D-661: pasien yang sudah ada dan akun sementara tidak diperiksa dan tidak menerima penegasan', function (string $mode) {
    $patient = $mode === 'existing' ? ['patient_id' => $this->existing->id] : ['name' => 'Budi Santoso', 'phone' => '081211112222'];

    ($this->register)('json', [...$patient, 'confirm_new_patient' => true], $mode)->assertUnprocessable()->assertJsonValidationErrors('confirm_new_patient');
    ($this->register)('json', $patient, $mode)->assertCreated();
})->with(['existing', 'temporary_account']);

it('S10, D-128: respons pasien mirip tidak memuat NIK, tanggal lahir, atau alamat pasien lain', function (string $transport) {
    $response = ($this->register)($transport, ['name' => 'Budi Santoso', 'phone' => '081399990000', 'birth_date' => '1980-05-02']);
    $text = $transport === 'json' ? $response->getContent() : json_encode(similarFlash($response, 'identity'), JSON_THROW_ON_ERROR);

    expect($text)->toContain('RM-2036-00123')
        ->and($text)->not->toContain(SIMILAR_NIK)
        ->and($text)->not->toContain('1980-05-02')
        ->and($text)->not->toContain('Alamat rahasia');
})->with('jalur petugas');

it('S11, D-662: petugas tanpa hak pada sesi ditolak tanpa melihat kandidat', function (string $transport, string $mode) {
    [, $foreignSession] = ($this->makePractice)();
    $owner = User::factory()->patientWithSelfProfile()->create();
    $patient = ['name' => 'Budi Santoso', 'birth_date' => '1980-05-02', 'appointment_session_id' => $foreignSession->id,
        ...($mode === 'offline' ? ['phone' => '081211112222'] : ['account_user_id' => $owner->id])];

    $response = ($this->register)($transport, $patient, $mode)->assertNotFound()->assertSessionMissing(SessionKey::FLASH_DATA);

    expect($response->getContent())->not->toContain('similar_patients')
        ->and($response->getContent())->not->toContain('Budi Santoso')
        ->and($response->getContent())->not->toContain('RM-2036-00123')
        ->and($response->getContent())->not->toContain('6281211112222');
    $this->assertDatabaseCount('appointments', 0);
})->with('jalur petugas')->with(['offline', 'family_member']);

it('S11, D-662: Action sendiri memeriksa hak petugas sebelum mencari pasien mirip', function (string $mode) {
    [$foreignStaff] = ($this->makePractice)();
    $owner = User::factory()->patientWithSelfProfile()->create();
    $attributes = ['name' => 'Budi Santoso', 'phone' => '081211112222', 'birth_date' => '1980-05-02', 'account_user_id' => $owner->id];
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    expect(fn () => app(CreateWalkInAppointment::class)->handle($foreignStaff, $this->session, $mode, $attributes))->toThrow(AuthorizationException::class);
    expect(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from `patients`')))->toBe([]);
})->with(['offline', 'family_member']);

it('S12, D-662: hanya pelanggaran NIK unik yang menjadi galat NIK', function (string $mode) {
    $owner = User::factory()->patientWithSelfProfile()->create();
    $attributes = ['name' => 'Pasien Baru', 'phone' => '081399990000', 'nik' => '1371010101900002', 'account_user_id' => $owner->id];
    $create = fn (): Appointment => app(CreateWalkInAppointment::class)->handle($this->staff, $this->session, $mode, $attributes);

    // Meniru penyimpanan lain yang mendahului di antara pencarian dan penyimpanan.
    Patient::creating(function (Patient $patient): void {
        Patient::withoutEvents(fn () => $this->existing->update(['nik' => $patient->nik]));
    });
    expect($create)->toThrow(ValidationException::class, 'NIK ini sudah dipakai pasien lain.');

    Patient::flushEventListeners();
    Patient::creating(fn (Patient $patient): string => $patient->medical_record_number = 'RM-2036-00123');
    expect($create)->toThrow(UniqueConstraintViolationException::class, 'medical_record_number');
    $this->assertDatabaseCount('appointments', 0);
})->with(['offline', 'family_member']);

it('D-662: pencarian memakai jumlah query tetap dan paling banyak lima kandidat', function () {
    $count = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        ($this->register)('json', ['name' => 'Budi Santoso', 'phone' => '081399990000', 'birth_date' => '1980-05-02'])->assertConflict();
        $total = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $total;
    };
    $this->existing->update(['account_user_id' => User::factory()->create()->id]);
    $count();
    $single = $count();
    foreach (range(1, 6) as $ignored) {
        Patient::factory()->create(['name' => 'Budi Santoso', 'birth_date' => '1980-05-02', 'account_user_id' => User::factory()]);
    }

    expect($count())->toBe($single);
    ($this->register)('json', ['name' => 'Budi Santoso', 'phone' => '081399990000', 'birth_date' => '1980-05-02'])->assertJsonCount(5, 'similar_patients');
});

/*
| Jalur pemilik akun: pesan netral tanpa data pasien lain.
*/
const FAMILY_INDEX = '/family-members';

const WEAK_SIMILAR_TEXT = 'Data ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik bila perlu bantuan.';

const NIK_SIMILAR_TEXT = 'Data ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik untuk melanjutkan pendaftaran.';

const FAMILY_THROTTLE_TEXT = 'Terlalu banyak percobaan menyimpan data anggota keluarga. Coba lagi dalam 60 detik.';

function familyOwnerUser(): User
{
    return User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
}

/** @param array<string, mixed> $member */
function addMember(User $owner, array $member): TestResponse
{
    return test()->actingAs($owner)->from(FAMILY_INDEX)->post(route('patient.family-members.store'), $member);
}

/** Seluruh isi sesi yang dibawa ke halaman berikutnya selain isian yang diketik pengguna sendiri. */
function similarOutcome(): array
{
    return ['errors' => session('errors')['default']['messages'] ?? null, 'flash' => session(SessionKey::FLASH_DATA)];
}

it('P1, D-518, D-664: nama dan tanggal lahir sama memberi peringatan netral yang boleh dilanjutkan', function () {
    $owner = familyOwnerUser();
    addMember($owner, ['name' => 'Budi Santoso', 'birth_date' => '1980-05-02'])->assertRedirect(FAMILY_INDEX);

    expect(similarOutcome())->toBe(['errors' => ['similar_patient' => [WEAK_SIMILAR_TEXT]], 'flash' => ['can_confirm_similar' => true]]);
    expect(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(1);
});

it('P2, D-517, D-664: NIK sama hanya mengarahkan ke klinik tanpa pilihan lanjut', function () {
    $owner = familyOwnerUser();
    addMember($owner, ['name' => 'Anggota Baru', 'nik' => SIMILAR_NIK])->assertRedirect(FAMILY_INDEX);

    expect(similarOutcome())->toBe(['errors' => ['similar_patient' => [NIK_SIMILAR_TEXT]], 'flash' => ['can_confirm_similar' => false]]);
    expect(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(1);
});

it('P1, P2, D-518: halaman setelah peringatan tidak memuat data pasien lain', function (array $member) {
    $owner = familyOwnerUser();
    addMember($owner, ['name' => 'Budi Santoso', ...$member])->assertSessionHasErrors('similar_patient');
    $content = $this->get(FAMILY_INDEX)->assertOk()->getContent();

    expect($content)->toContain('can_confirm_similar')
        ->and($content)->not->toContain('RM-2036-00123')
        ->and($content)->not->toContain('6281211112222')
        ->and($content)->not->toContain('Alamat rahasia')
        ->and($content)->not->toContain(SIMILAR_NIK)
        ->and($content)->not->toContain('similar_patients')
        ->and($content)->not->toContain('similar_reason');
})->with(['nama dan tanggal lahir' => [['birth_date' => '1980-05-02']], 'NIK' => [['nik' => SIMILAR_NIK]]]);

it('P3, D-518: penegasan menyimpan anggota untuk kemiripan lemah dan tetap ditolak untuk NIK sama', function () {
    $owner = familyOwnerUser();
    addMember($owner, ['name' => 'Budi Santoso', 'birth_date' => '1980-05-02', 'confirm_new_patient' => true])->assertSessionHasNoErrors();
    $member = Patient::query()->where('account_user_id', $owner->id)->latest('id')->firstOrFail();
    expect($member->name)->toBe('Budi Santoso')->and($member->medical_record_number)->not->toBe('RM-2036-00123');

    addMember($owner, ['name' => 'Anggota Baru', 'nik' => SIMILAR_NIK, 'confirm_new_patient' => true])
        ->assertSessionHasErrors(['similar_patient' => NIK_SIMILAR_TEXT]);
    expect(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(2);
});

it('P4, D-518: peringatan lemah identik walau jumlah dan data pasien yang mirip berbeda', function () {
    Patient::factory()->count(3)->create(['name' => 'Wati Lestari', 'birth_date' => '1990-01-01']);
    $owner = familyOwnerUser();

    addMember($owner, ['name' => 'Budi Santoso', 'birth_date' => '1980-05-02']);
    $single = similarOutcome();
    addMember($owner, ['name' => 'Wati Lestari', 'birth_date' => '1990-01-01']);

    expect(similarOutcome())->toBe($single)->and($single['errors'])->toBe(['similar_patient' => [WEAK_SIMILAR_TEXT]]);
});

it('P5, D-517: NIK sendiri tetap diterima saat melengkapi identitas', function () {
    $owner = familyOwnerUser();
    $member = Patient::factory()->create(['account_user_id' => $owner->id, 'nik' => '1371010101900009']);

    $this->actingAs($owner)->patch(route('patient.family-members.update', $member), ['nik' => '1371010101900009', 'address' => 'Alamat baru'])
        ->assertSessionHasNoErrors();
    expect($member->refresh()->address)->toBe('Alamat baru');
});

it('P5, S12, D-662: NIK yang didahului penyimpanan lain menjadi galat NIK dengan teks jalurnya', function (string $path, string $text) {
    $owner = familyOwnerUser();
    $member = Patient::query()->where('account_user_id', $owner->id)->sole();
    $save = match ($path) {
        'tambah' => fn () => app(AddFamilyMember::class)->handle($owner, ['name' => 'Anggota Baru', 'nik' => '1371010101900002']),
        'ubah pemilik' => fn () => app(UpdatePatientIdentity::class)->handle($member, ['nik' => '1371010101900002'], $owner),
        'ubah petugas' => fn () => app(UpdatePatientIdentity::class)->handle($member, ['nik' => '1371010101900002'],
            User::factory()->create()->assignRole('superadmin'), byStaff: true),
    };
    Patient::saving(function (Patient $patient): void {
        Patient::withoutEvents(fn () => $this->existing->update(['nik' => $patient->nik]));
    });

    expect($save)->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toBe(['nik' => [$text]]));
    expect(Patient::query()->where('nik', '1371010101900002')->exists())->toBeFalse();
})->with([
    'tambah' => ['tambah', 'NIK ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik bila perlu bantuan.'],
    'ubah pemilik' => ['ubah pemilik', 'NIK ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik bila perlu bantuan.'],
    'ubah petugas' => ['ubah petugas', 'NIK ini sudah dipakai pasien lain.'],
]);

it('PK-21, P2h, D-518, D-664: HP dan tanggal lahir sama walau nama dan bentuk HP berbeda memberi peringatan netral yang boleh dilanjutkan', function () {
    $owner = familyOwnerUser();
    addMember($owner, ['name' => 'Nama Berbeda', 'birth_date' => '1980-05-02', 'phone' => '0812 1111 2222'])->assertRedirect(FAMILY_INDEX);

    expect(similarOutcome())->toBe(['errors' => ['similar_patient' => [WEAK_SIMILAR_TEXT]], 'flash' => ['can_confirm_similar' => true]]);
    expect(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(1);
});

it('PK-21, P2h, D-518: HP sama tanpa tanggal lahir, atau tanggal lahir sama dengan HP berbeda, tidak memicu peringatan', function (array $member) {
    $owner = familyOwnerUser();
    addMember($owner, ['name' => 'Nama Berbeda', ...$member])->assertSessionHasNoErrors();
    expect(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(2);
})->with([
    'HP sama tanpa tanggal lahir' => [['phone' => '0812 1111 2222']],
    'tanggal lahir sama HP berbeda' => [['birth_date' => '1980-05-02', 'phone' => '0813 9999 0000']],
]);

it('PK-21, P4h, D-518: pemicu HP identik dengan pemicu nama dan halaman berikutnya tanpa data pasien lain', function () {
    $owner = familyOwnerUser();
    addMember($owner, ['name' => 'Budi Santoso', 'birth_date' => '1980-05-02']);
    $byName = similarOutcome();
    addMember($owner, ['name' => 'Nama Berbeda', 'birth_date' => '1980-05-02', 'phone' => '0812 1111 2222']);

    expect(similarOutcome())->toBe($byName);
    $content = $this->get(FAMILY_INDEX)->assertOk()->getContent();
    expect($content)->not->toContain('Budi Santoso')
        ->and($content)->not->toContain('RM-2036-00123')
        ->and($content)->not->toContain('6281211112222')
        ->and($content)->not->toContain('Alamat rahasia')
        ->and($content)->not->toContain(SIMILAR_NIK);
});

it('PK-21, P5h, D-518: dua anak kembar dengan HP dan tanggal lahir sama, yang kedua ditahan sekali lalu disimpan dengan penegasan', function () {
    $owner = familyOwnerUser();
    $twin = ['birth_date' => '2015-04-04', 'phone' => '0812 7777 8888'];
    addMember($owner, ['name' => 'Kembar Satu', ...$twin])->assertSessionHasNoErrors();

    addMember($owner, ['name' => 'Kembar Dua', ...$twin])->assertSessionHasErrors(['similar_patient' => WEAK_SIMILAR_TEXT]);
    expect(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(2);

    addMember($owner, ['name' => 'Kembar Dua', ...$twin, 'confirm_new_patient' => true])->assertSessionHasNoErrors();
    expect(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(3)
        ->and(Patient::query()->where('name', 'Kembar Dua')->sole()->phone)->toBe('6281277778888');
});

it('P6, D-660: tambah dan ubah anggota berbagi batas sepuluh kali simpan per menit per akun', function () {
    $owner = familyOwnerUser();
    $member = Patient::query()->where('account_user_id', $owner->id)->sole();
    $update = fn (string $address): TestResponse => $this->actingAs($owner)->from(FAMILY_INDEX)
        ->patch(route('patient.family-members.update', $member), ['address' => $address]);

    foreach (range(1, 5) as $number) {
        addMember($owner, ['name' => "Anggota {$number}"])->assertSessionHasNoErrors();
    }
    addMember($owner, ['name' => ''])->assertSessionHasErrors('name'); // Kiriman yang ditolak validasi ikut dihitung.
    foreach (range(7, 10) as $number) {
        $update("Alamat {$number}")->assertSessionHasNoErrors();
    }

    $update('Alamat kesebelas')->assertRedirect(FAMILY_INDEX)->assertSessionHasErrors(['throttle' => FAMILY_THROTTLE_TEXT]);
    addMember($owner, ['name' => 'Anggota kesebelas'])->assertRedirect(FAMILY_INDEX)->assertSessionHasErrors(['throttle' => FAMILY_THROTTLE_TEXT]);
    expect($member->refresh()->address)->toBe('Alamat 10')
        ->and(Patient::query()->where('account_user_id', $owner->id)->count())->toBe(6);

    addMember(familyOwnerUser(), ['name' => 'Anggota akun lain'])->assertSessionHasNoErrors();
    $this->travel(61)->seconds();
    $update('Alamat baru')->assertSessionHasNoErrors();
});

it('P6, D-660: simpan identitas oleh petugas tidak dibatasi', function () {
    $patient = Patient::factory()->create();
    $this->actingAs(User::factory()->withCurrentConsent()->create()->assignRole('superadmin'));

    foreach (range(1, 11) as $number) {
        $this->patch(route('staff.patients.update', $patient), ['address' => "Alamat {$number}"])->assertSessionHasNoErrors();
    }
    expect($patient->refresh()->address)->toBe('Alamat 11');
});
