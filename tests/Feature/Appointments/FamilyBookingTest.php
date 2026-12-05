<?php

use App\Actions\Appointments\CreateOnlineAppointment;
use App\Actions\Patients\AddFamilyMember;
use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

it('TC-39, BOOK-03/19: pemilik dan dua anggota keluarga dapat mendaftar sesi sama dengan No RM masing-masing', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 10:00:00', 'UTC'));
    $owner = User::factory()->patientWithSelfProfile()->create();
    $self = Patient::query()->where('account_user_id', $owner->id)->sole();
    $firstChild = app(AddFamilyMember::class)->handle($owner, ['name' => 'Anak Pertama', 'relationship_to_account' => FamilyRelationship::Child]);
    $secondChild = app(AddFamilyMember::class)->handle($owner, ['name' => 'Anak Kedua', 'relationship_to_account' => FamilyRelationship::Child]);
    $session = AppointmentSession::factory()->withPractice()->for(Branch::factory()->state(['timezone' => 'Asia/Jakarta']))
        ->withCapacity(3)->create(['starts_at' => '2026-11-20 08:00:00', 'ends_at' => '2026-11-20 08:30:00']);
    $references = [];
    foreach ([$self, $firstChild, $secondChild] as $patient) {
        $appointment = app(CreateOnlineAppointment::class)->handle($owner, $patient, $session);
        $references[] = $appointment->reference_number;
        expect($appointment)->patient_id->toBe($patient->id)->created_by_user_id->toBe($owner->id)
            ->status->toBe(AppointmentStatus::PendingApproval)->queue_number->toBeNull();
        $this->assertDatabaseHas('appointment_events', ['appointment_id' => $appointment->id, 'actor_user_id' => $owner->id]);
    }

    expect($references)->toBe(['BK-20261120-0001', 'BK-20261120-0002', 'BK-20261120-0003']);
    expect(Patient::query()->where('account_user_id', $owner->id)->pluck('medical_record_number')->unique())->toHaveCount(3);
    expect($session->appointments()->pluck('patient_id')->sort()->values()->all())->toBe([$self->id, $firstChild->id, $secondChild->id]);
    expect($session->appointments()->consumingCapacity()->count())->toBe(3);
    expect($session->fresh()->queue_version)->toBe(3);
    $this->assertDatabaseCount('appointments', 3);
    $this->assertDatabaseCount('appointment_events', 3);
});
