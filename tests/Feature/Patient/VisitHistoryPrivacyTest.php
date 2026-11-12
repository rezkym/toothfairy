<?php

// Bagian Resource [D-36]: serialisasi PatientVisitResource langsung. Bagian HTTP portal ditambahkan di MT-T6.9-01.

use App\Http\Resources\PatientVisitResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;
use App\Models\OdontogramEntry;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;

beforeEach(function () {
    $this->travelTo(now('UTC')->startOfSecond());
    $owner = User::factory()->doctor()->create();
    $this->doctor = $owner->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->record = MedicalRecord::factory()->create([
        'visit_id' => $this->visit->id, 'complaint' => 'Keluhan fiktif', 'findings' => 'Hasil fiktif', 'diagnosis' => 'Diagnosis fiktif',
        'treatment' => 'Tindakan fiktif', 'medication' => 'Resep fiktif', 'summary' => 'Ringkasan fiktif',
        'recommendation' => 'Rekomendasi fiktif', 'internal_note' => 'Catatan privat fiktif', 'version' => 4,
    ]);
    $this->serialize = fn (): array => (new PatientVisitResource(Visit::query()->with(['patient', 'doctor', 'branch'])->findOrFail($this->visit->id)))->resolve();
    $this->show = fn (string $field, bool $visible) => MedicalRecordVisibility::factory()->create([
        'medical_record_id' => $this->record->id, 'field_key' => $field, 'is_visible_to_patient' => $visible,
    ]);
    $this->caries = ToothCondition::factory()->create(['label' => 'Karies (berlubang)']);
    $this->filling = ToothCondition::factory()->create(['label' => 'Tambalan']);
    $this->tooth = fn (int $number, ?string $surface, ToothCondition $condition, ?string $note = null, bool $superseded = false) => OdontogramEntry::factory()
        ->state(['visit_id' => $this->visit->id, 'tooth_number' => $number, 'surface' => $surface, 'tooth_condition_id' => $condition->id, 'note' => $note])
        ->when($superseded, fn ($factory) => $factory->superseded())->create();
});

it('MED-09, DL-32: bentuk whitelist tepat, tanpa ID internal, kolom teknis, versi, atau No. RM', function () {
    $data = ($this->serialize)();
    expect(array_keys($data))->toBe(['id', 'patient_name', 'doctor_name', 'branch_name', 'branch_timezone', 'started_at', 'fields', 'odontogram'])
        ->and($data['id'])->toBe($this->visit->id)
        ->and($data['patient_name'])->toBe($this->visit->patient->name)
        ->and($data['doctor_name'])->toBe('drg. Rina')
        ->and($data['branch_name'])->toBe('Cabang Utama')
        ->and($data['branch_timezone'])->toBe('Asia/Jakarta')
        ->and($data['started_at'])->toBe($this->visit->started_at->toISOString());
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    expect($json)->not->toContain($this->visit->patient->medical_record_number)->not->toContain('"version"')
        ->not->toContain('updated_by_user_id')->not->toContain('created_at')->not->toContain('record_id');
});

it('MED-09, TC-30, D-181: internal_note (key dan nilai) tidak pernah ada, walau record berisi dan override menandainya terlihat', function () {
    ($this->show)('internal_note', true);
    $data = ($this->serialize)();
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    expect($json)->not->toContain('internal_note')->not->toContain('Catatan privat fiktif')->not->toContain('Catatan internal')
        ->and(array_column($data['fields'], 'key'))->not->toContain('internal_note');
});

it('MED-08, DL-26, glossary §7: tanpa baris visibilitas hanya summary dan recommendation terlihat, urut glossary, field tersembunyi tidak ikut', function () {
    $data = ($this->serialize)();
    expect($data['fields'])->toBe([
        ['key' => 'summary', 'label' => 'Ringkasan pemeriksaan', 'value' => 'Ringkasan fiktif'],
        ['key' => 'recommendation', 'label' => 'Rekomendasi perawatan', 'value' => 'Rekomendasi fiktif'],
    ]);
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    foreach (['Keluhan fiktif', 'Hasil fiktif', 'Diagnosis fiktif', 'Tindakan fiktif', 'Resep fiktif'] as $hidden) {
        expect($json)->not->toContain($hidden);
    }
});

it('MED-08: baris visibilitas menimpa default, field yang ditandai terlihat ikut sesuai urutan glossary', function () {
    ($this->show)('diagnosis', true);
    ($this->show)('complaint', true);
    ($this->show)('summary', false);
    $data = ($this->serialize)();
    expect(array_column($data['fields'], 'key'))->toBe(['complaint', 'diagnosis', 'recommendation'])
        ->and($data['fields'][0])->toBe(['key' => 'complaint', 'label' => 'Keluhan', 'value' => 'Keluhan fiktif']);
    expect(json_encode($data, JSON_THROW_ON_ERROR))->not->toContain('Ringkasan fiktif');
});

it('MED-08: field terlihat yang kosong tetap muncul dengan value null, baris dari record lain tidak berpengaruh', function () {
    $this->record->update(['recommendation' => null]);
    MedicalRecordVisibility::factory()->create(['field_key' => 'diagnosis', 'is_visible_to_patient' => true]);
    $data = ($this->serialize)();
    expect($data['fields'])->toBe([
        ['key' => 'summary', 'label' => 'Ringkasan pemeriksaan', 'value' => 'Ringkasan fiktif'],
        ['key' => 'recommendation', 'label' => 'Rekomendasi perawatan', 'value' => null],
    ]);
});

it('MED-02, glossary §7: kunjungan tanpa catatan medis tetap menampilkan data selalu-terlihat dengan fields kosong dan odontogram null', function () {
    $this->record->delete();
    $data = ($this->serialize)();
    expect($data['fields'])->toBe([])->and($data['odontogram'])->toBeNull()
        ->and($data['doctor_name'])->toBe('drg. Rina')->and($data['started_at'])->toBe($this->visit->started_at->toISOString());
});

it('ODONTO-07, D-36: odontogram tersembunyi secara default walau kunjungan punya entri aktif', function () {
    ($this->tooth)(16, 'occlusal', $this->caries, 'Lubang dalam');
    $data = ($this->serialize)();
    expect($data['odontogram'])->toBeNull();
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    expect($json)->not->toContain('Karies')->not->toContain('Lubang dalam');
});

it('ODONTO-07, D-36: odontogram yang ditandai tersembunyi tetap null', function () {
    ($this->tooth)(16, null, $this->caries);
    ($this->show)('odontogram', false);
    expect(($this->serialize)()['odontogram'])->toBeNull();
});

it('ODONTO-07, D-36, D-179: odontogram terlihat mengirim hanya entri aktif berlabel dalam urutan kanonik, tanpa ID teknis', function () {
    ($this->show)('odontogram', true);
    ($this->tooth)(26, 'mesial', $this->filling);
    ($this->tooth)(16, 'occlusal', $this->caries, 'Lubang dalam');
    ($this->tooth)(16, null, $this->filling);
    ($this->tooth)(11, 'distal', $this->caries, 'Entri lama privat', true);
    $data = ($this->serialize)();
    expect($data['odontogram'])->toBe(['entries' => [
        ['tooth_number' => 16, 'surface' => null, 'surface_label' => 'Seluruh gigi', 'condition_label' => 'Tambalan', 'note' => null],
        ['tooth_number' => 16, 'surface' => 'occlusal', 'surface_label' => 'Oklusal/Insisal', 'condition_label' => 'Karies (berlubang)', 'note' => 'Lubang dalam'],
        ['tooth_number' => 26, 'surface' => 'mesial', 'surface_label' => 'Mesial', 'condition_label' => 'Tambalan', 'note' => null],
    ]]);
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    expect($json)->not->toContain('Entri lama privat')->not->toContain('tooth_condition_id')->not->toContain('recorded_by')->not->toContain('superseded');
});

it('ODONTO-07: odontogram terlihat tanpa entri aktif mengirim daftar kosong, entri kunjungan lain tidak ikut', function () {
    ($this->show)('odontogram', true);
    OdontogramEntry::factory()->create(['tooth_number' => 11, 'tooth_condition_id' => $this->caries->id, 'note' => 'Kunjungan lain privat']);
    $data = ($this->serialize)();
    expect($data['odontogram'])->toBe(['entries' => []]);
    expect(json_encode($data, JSON_THROW_ON_ERROR))->not->toContain('Kunjungan lain privat');
});
