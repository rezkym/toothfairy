<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\Patient;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

// domains/08-assistant-calendar/backend.md §5 (JSON riwayat) `GET /staff/calendar/appointments/{appointment}/visit-history` (D-311 (3), MED-11, ACCESS-12).
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->patient = Patient::factory()->create(['nik' => '3201010101010001', 'address' => 'Jl. Rahasia 1']);
    $this->slot = 0;
    // Kunjungan pasien ini pada praktik tertentu, `started_at` menit ke-$minute dari 2036-11-01.
    $this->visitAt = function (int $minute, ?Doctor $doctor = null, ?Branch $branch = null, ?Patient $patient = null): Visit {
        $start = CarbonImmutable::parse('2036-11-01 00:00:00', 'UTC')->addMinutes($minute + (++$this->slot) * 1000);
        $session = AppointmentSession::factory()->create(['doctor_id' => ($doctor ?? $this->doctor)->id, 'branch_id' => ($branch ?? $this->branch)->id, 'starts_at' => $start, 'ends_at' => $start->addMinutes(30)]);
        $appointment = Appointment::factory()->registered()->for($session, 'session')->create(['patient_id' => ($patient ?? $this->patient)->id]);

        return Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => $start]);
    };
    $this->current = ($this->visitAt)(999)->appointment;
    $this->history = fn () => $this->actingAs($this->assistant)->getJson("/staff/calendar/appointments/{$this->current->id}/visit-history")->assertOk()->json();
});

it('D-311 (3): kosong bila pasien tidak punya kunjungan lain; kunjungan pendaftaran ini dikecualikan', function () {
    expect(($this->history)())->toBe(['visits' => [], 'total' => 0]);
});

it('D-311 (3): bentuk item, terbaru dulu, record null bila belum ada catatan, tanpa internal_note', function () {
    $older = ($this->visitAt)(10);
    $newer = ($this->visitAt)(500);
    MedicalRecord::factory()->create(['visit_id' => $newer->id, 'complaint' => 'Sakit', 'findings' => 'Karies', 'summary' => 'Ditambal', 'internal_note' => 'RAHASIA-DOKTER']);
    $json = ($this->history)();
    expect($json['total'])->toBe(2)->and(array_column($json['visits'], 'id'))->toBe([$newer->id, $older->id])
        ->and($json['visits'][0])->toBe([
            'id' => $newer->id, 'started_at' => $newer->started_at->toISOString(), 'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
            'visit_url' => '/staff/visits/'.$newer->id,
            'record' => ['complaint' => 'Sakit', 'findings' => 'Karies', 'diagnosis' => null, 'treatment' => null, 'medication' => null, 'summary' => 'Ditambal', 'recommendation' => null, 'treatment_choices' => []],
        ])->and($json['visits'][1]['record'])->toBeNull();
    $text = json_encode($json);
    expect($text)->not->toContain('internal_note')->not->toContain('RAHASIA-DOKTER')->not->toContain($this->patient->phone)->not->toContain('3201010101010001')->not->toContain('Jl. Rahasia');
});

it('D-311 (3): maksimal 10 kunjungan terbaru dan total seluruhnya; seri started_at sama diurut id menurun', function () {
    foreach (range(1, 13) as $index) {
        ($this->visitAt)($index);
    }
    $json = ($this->history)();
    expect($json['visits'])->toHaveCount(10)->and($json['total'])->toBe(13);
    $startedAt = array_column($json['visits'], 'started_at');
    $sorted = $startedAt;
    rsort($sorted);
    expect($startedAt)->toBe($sorted);
    // Seri waktu sama → id menurun.
    $a = ($this->visitAt)(0);
    $b = ($this->visitAt)(0);
    Visit::query()->whereKey([$a->id, $b->id])->update(['started_at' => '2037-01-01 00:00:00']);
    $ids = array_column(($this->history)()['visits'], 'id');
    expect(array_slice($ids, 0, 2))->toBe([$b->id, $a->id]);
});

it('D-311 (3), D-167: hanya kunjungan dalam scope praktik asisten; milik pasien lain tidak ikut', function () {
    $inScope = ($this->visitAt)(10);
    $other = DoctorBranch::factory()->create();
    ($this->visitAt)(20, $other->doctor, $other->branch); // praktik lain: di luar scope asisten
    ($this->visitAt)(30, null, null, Patient::factory()->create()); // pasien lain
    expect(array_column(($this->history)()['visits'], 'id'))->toBe([$inScope->id]);
    expect(($this->history)()['total'])->toBe(1);
});

it('NFR-08, domains/08-assistant-calendar/data.md §2 (Anggaran query): query riwayat konstan terhadap jumlah kunjungan dan ≤ 8 di luar middleware dan otorisasi route', function () {
    $measure = function (): array {
        $this->actingAs($this->assistant)->getJson("/staff/calendar/appointments/{$this->current->id}/visit-history")->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson("/staff/calendar/appointments/{$this->current->id}/visit-history")->assertOk();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        // Isi controller = query sesudah pemeriksaan scope praktik oleh Policy route (query terakhir ke doctor_assistant_assignments).
        $lastPolicy = collect($queries)->keys()->filter(fn (int $index): bool => str_contains($queries[$index], 'doctor_assistant_assignments'))->last();

        return [count($queries), count($queries) - $lastPolicy - 1];
    };
    $recordWithChoice = fn (Visit $visit) => MedicalRecordTreatment::factory()
        ->create(['medical_record_id' => MedicalRecord::factory()->create(['visit_id' => $visit->id, 'complaint' => 'x'])->id]);
    // Kunjungan pembanding juga punya catatan dan pilihan, supaya query keduanya jalan di kedua sisi.
    $recordWithChoice(($this->visitAt)(1));
    [$small, $smallHandler] = $measure();
    foreach (range(2, 12) as $index) {
        $recordWithChoice(($this->visitAt)($index));
    }
    [$large, $largeHandler] = $measure();
    expect($large)->toBe($small)->and($largeHandler)->toBe($smallHandler)->and($largeHandler)->toBeLessThanOrEqual(8);
});

it('D-1026: riwayat membawa nama salinan pilihan berlaku tiap kunjungan, tanpa yang sudah dilepas', function () {
    $older = MedicalRecord::factory()->create(['visit_id' => ($this->visitAt)(10)->id]);
    $newer = MedicalRecord::factory()->create(['visit_id' => ($this->visitAt)(500)->id]);
    $filling = Treatment::factory()->create(['name' => 'Tambal gigi']);
    $scaling = Treatment::factory()->create(['name' => 'Scaling']);
    $extraction = Treatment::factory()->create(['name' => 'Cabut gigi']);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $older->id, 'treatment_id' => $extraction->id]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $newer->id, 'treatment_id' => $scaling->id]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $newer->id, 'treatment_id' => $extraction->id, 'superseded_at' => now()]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $newer->id, 'treatment_id' => $filling->id]);
    $filling->update(['name' => 'Tambal gigi komposit', 'is_active' => false]);

    $visits = ($this->history)()['visits'];

    expect($visits[0]['record']['treatment_choices'])->toBe([['id' => $scaling->id, 'name' => 'Scaling'], ['id' => $filling->id, 'name' => 'Tambal gigi']])
        ->and($visits[1]['record']['treatment_choices'])->toBe([['id' => $extraction->id, 'name' => 'Cabut gigi']]);
});
