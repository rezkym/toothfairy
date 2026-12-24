<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Usulan pilihan tindakan lewat permintaan perubahan (domains/06-clinical-records/spec.md §4.5, D-1028).

beforeEach(function () {
    $this->travelTo(Carbon::parse('2036-11-10 03:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $this->owner->doctor()->sole();
    $this->east = Branch::factory()->create(['name' => 'Cabang Timur']);
    $west = Branch::factory()->create(['name' => 'Cabang Barat']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->east->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->east->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->assistant = User::factory()->assistantOf($this->visit->doctor, $this->visit->branch)->withCurrentConsent()->create(['name' => 'Asisten Rina']);
    $this->record = MedicalRecord::factory()->for($this->visit)->create(['treatment' => 'gigi 16, komposit', 'diagnosis' => null, 'version' => 4]);

    $this->filling = Treatment::factory()->create(['name' => 'Tambal gigi', 'sort_order' => 0]);
    $this->scaling = Treatment::factory()->create(['name' => 'Scaling', 'sort_order' => 1]);
    $this->foreign = Treatment::factory()->forBranch($west)->create(['name' => 'Paket scaling anak', 'sort_order' => 2]);
    $this->inactive = Treatment::factory()->inactive()->create(['name' => 'Cabut gigi', 'sort_order' => 3]);

    $this->choose = fn (Treatment $treatment) => MedicalRecordTreatment::factory()->create([
        'medical_record_id' => $this->record->id, 'treatment_id' => $treatment->id, 'recorded_by_user_id' => $this->owner->id,
    ]);
    ($this->choose)($this->filling);
    // Nama di bank berubah sesudah dipilih, sehingga salinan dan nama bank dapat dibedakan.
    $this->filling->update(['name' => 'Tambal gigi komposit']);

    $this->choice = fn (Treatment $treatment, string $name): array => ['treatment_id' => $treatment->id, 'treatment_name' => $name];
    $this->url = '/staff/visits/'.$this->visit->id.'/medical-record/change-requests';
    $this->submit = fn (array $proposed) => $this->actingAs($this->assistant)->postJson($this->url, [
        'proposed_values' => $proposed, 'reason' => 'belum tercatat', 'base_version' => 999,
    ]);
    $this->state = fn (): array => [
        'record' => (array) DB::table('medical_records')->sole(),
        'choices' => DB::table('medical_record_treatments')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all(),
    ];
    $this->assertNothingFiled = function (): void {
        $this->assertDatabaseCount('medical_change_requests', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('activity_log', 0);
    };
});

it('D-1028: usulan pilihan saja menyimpan susunan sebelum dan sesudah lengkap dengan nama salinan, tanpa mengubah catatan', function () {
    $state = ($this->state)();

    ($this->submit)(['treatment_ids' => [$this->filling->id, $this->scaling->id]])->assertRedirect()->assertSessionHasNoErrors();

    $request = MedicalChangeRequest::query()->sole();
    expect($request->before_values)->toBe(['treatment_choices' => [($this->choice)($this->filling, 'Tambal gigi')]])
        ->and($request->proposed_values)->toBe(['treatment_choices' => [
            ($this->choice)($this->filling, 'Tambal gigi'), ($this->choice)($this->scaling, 'Scaling'),
        ]])
        ->and($request->base_version)->toBe(4)
        ->and(($this->state)())->toBe($state)
        ->and($this->owner->notifications()->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-1028: usulan catatan saja tidak menyimpan pilihan, walau susunan yang sama ikut dikirim', function (bool $sendsChoices) {
    ($this->submit)(['treatment' => 'gigi 26, komposit', ...($sendsChoices ? ['treatment_ids' => [$this->filling->id]] : [])])
        ->assertRedirect()->assertSessionHasNoErrors();

    $request = MedicalChangeRequest::query()->sole();
    expect($request->before_values)->toBe(['treatment' => 'gigi 16, komposit'])
        ->and($request->proposed_values)->toBe(['treatment' => 'gigi 26, komposit']);
})->with(['tanpa pilihan' => false, 'pilihan sama' => true]);

it('D-1028: usulan catatan dan pilihan menyimpan keduanya di kunci masing-masing', function () {
    ($this->submit)(['treatment' => 'gigi 26, komposit', 'treatment_ids' => [$this->scaling->id]])
        ->assertRedirect()->assertSessionHasNoErrors();

    $request = MedicalChangeRequest::query()->sole();
    expect($request->before_values)->toEqual(['treatment' => 'gigi 16, komposit', 'treatment_choices' => [($this->choice)($this->filling, 'Tambal gigi')]])
        ->and($request->proposed_values)->toEqual(['treatment' => 'gigi 26, komposit', 'treatment_choices' => [($this->choice)($this->scaling, 'Scaling')]]);
});

it('D-1028: daftar kosong mengusulkan melepas semua pilihan', function () {
    ($this->submit)(['treatment_ids' => []])->assertRedirect()->assertSessionHasNoErrors();

    $request = MedicalChangeRequest::query()->sole();
    expect($request->before_values)->toBe(['treatment_choices' => [($this->choice)($this->filling, 'Tambal gigi')]])
        ->and($request->proposed_values)->toBe(['treatment_choices' => []]);
});

it('D-1028: himpunan yang sama dengan urutan berbeda bukan perubahan', function () {
    ($this->choose)($this->scaling);

    ($this->submit)(['treatment_ids' => [$this->scaling->id, $this->filling->id]])->assertUnprocessable()
        ->assertJsonPath('errors.change_request', ['Tidak ada perubahan catatan medis yang diajukan.']);

    ($this->assertNothingFiled)();
});

it('D-1028: perubahan pilihan dihitung sebagai bagian Tindakan, sehingga yang tercakup delegasi ditolak', function () {
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->visit->doctor_id, 'branch_id' => $this->visit->branch_id, 'assistant_user_id' => $this->assistant->id,
        'allowed_fields' => ['treatment'], 'valid_until' => now()->addDay(),
    ]);

    ($this->submit)(['treatment_ids' => [$this->scaling->id]])->assertUnprocessable()
        ->assertJsonPath('errors.change_request', ['Semua perubahan ini sudah tercakup delegasi. Silakan simpan catatan medis langsung.']);

    ($this->assertNothingFiled)();
});

it('D-1028: pilihan yang tidak berizin diterima bersama perubahan lain yang berizin', function () {
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->visit->doctor_id, 'branch_id' => $this->visit->branch_id, 'assistant_user_id' => $this->assistant->id,
        'allowed_fields' => ['diagnosis'], 'valid_until' => now()->addDay(),
    ]);

    ($this->submit)(['diagnosis' => 'Karies media', 'treatment_ids' => [$this->filling->id, $this->scaling->id]])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(array_keys(MedicalChangeRequest::query()->sole()->proposed_values))->toEqualCanonicalizing(['diagnosis', 'treatment_choices']);
});

it('D-1026, D-1028: tindakan yang tidak boleh ditambahkan ditolak di proposed_values.treatment_ids', function (string $case, string $message) {
    $id = match ($case) {
        'nonaktif' => $this->inactive->id,
        'cabang lain' => $this->foreign->id,
        'id tidak ada' => $this->inactive->id + 1000,
    };

    $response = ($this->submit)(['treatment' => 'gigi 26', 'treatment_ids' => [$this->filling->id, $id]])->assertUnprocessable();

    expect($response->json('errors'))->toBe(['proposed_values.treatment_ids' => [$message]])
        ->and($response->getContent())->not->toContain('Paket scaling anak');
    ($this->assertNothingFiled)();
})->with([
    ['nonaktif', 'Tindakan Cabut gigi sudah tidak aktif. Lepas pilihan itu, lalu simpan lagi.'],
    ['cabang lain', 'Tindakan yang dipilih tidak tersedia.'],
    ['id tidak ada', 'Tindakan yang dipilih tidak tersedia.'],
]);

it('D-1028: bentuk kiriman pilihan yang salah ditolak dengan pesan Indonesia', function (Closure $ids, string $key, string $message) {
    $response = ($this->submit)(['treatment_ids' => $ids($this->scaling->id)])->assertUnprocessable()->assertJsonValidationErrors($key);

    expect($response->json('errors')[$key][0])->toBe($message);
    ($this->assertNothingFiled)();
})->with([
    'null' => [fn (int $id) => null, 'proposed_values.treatment_ids', 'Pilihan tindakan harus berupa daftar.'],
    'teks' => [fn (int $id) => 'Scaling', 'proposed_values.treatment_ids', 'Pilihan tindakan harus berupa daftar.'],
    'larik berkunci' => [fn (int $id) => ['pertama' => $id], 'proposed_values.treatment_ids', 'Pilihan tindakan harus berupa daftar.'],
    'id ganda' => [fn (int $id) => [$id, $id], 'proposed_values.treatment_ids.0', 'Tindakan memiliki nilai ganda.'],
    'isi bukan bilangan' => [fn (int $id) => ['Scaling'], 'proposed_values.treatment_ids.0', 'Tindakan harus berupa bilangan bulat.'],
]);

it('D-1028: susunan bernama tidak boleh dikirim dari klien', function () {
    ($this->submit)(['treatment_choices' => [($this->choice)($this->scaling, 'Nama karangan')]])->assertUnprocessable()
        ->assertJsonPath('errors.proposed_values', ['Field perubahan yang dipilih tidak valid.']);

    ($this->assertNothingFiled)();
});
