<?php

namespace Tests\Feature\Notifications\Whatsapp;

use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;

/**
 * Data tetap contoh PK-44.8: Budi Santoso (anggota keluarga akun Siti Aminah) di Cabang Padang dengan dokter drg. Sari dan asisten Rina.
 * Dipakai bersama oleh test di folder ini; nama, nomor, dan jam sengaja tetap (06-testing-konvensi.md §Factory dan data uji).
 */
final class WhatsappScenario
{
    public const string MEMBER_PHONE = '6281234567890';

    public const string ACCOUNT_PHONE = '6281299990000';

    public function __construct(
        public readonly Branch $branch,
        public readonly Doctor $doctor,
        public readonly User $assistant,
        public readonly AppointmentSession $session,
        public readonly User $account,
        public readonly Patient $patient,
        public readonly Appointment $appointment,
    ) {}

    public static function make(FamilyRelationship $relationship = FamilyRelationship::Child, ?string $memberPhone = self::MEMBER_PHONE): self
    {
        $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Padang']);
        $doctor = Doctor::factory()->create(['display_name' => 'drg. Sari']);
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
        $assistant = User::factory()->assistantOf($doctor, $branch)->create(['name' => 'Rina']);
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
            'starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 02:30:00',
        ]);
        $account = User::factory()->create(['name' => 'Siti Aminah', 'phone' => self::ACCOUNT_PHONE]);
        $patient = Patient::factory()->create([
            'account_user_id' => $account->id, 'name' => 'Budi Santoso', 'phone' => $memberPhone, 'relationship_to_account' => $relationship,
        ]);
        $appointment = Appointment::factory()->registered()->create([
            'patient_id' => $patient->id, 'appointment_session_id' => $session->id, 'created_by_user_id' => $assistant->id,
        ]);

        return new self($branch, $doctor, $assistant, $session, $account, $patient, $appointment);
    }

    /** Satu baris kaitan pesan untuk pendaftaran ini, diminta Rina, dengan potret jadwal yang sama dengan sesi saat ini. @param  array<string, mixed>  $overrides */
    public function link(array $overrides = []): AppointmentWhatsappMessage
    {
        return AppointmentWhatsappMessage::factory()->create([
            'appointment_id' => $this->appointment->id,
            'appointment_session_id' => $this->session->id,
            'requested_by_user_id' => $this->assistant->id,
            'appointment_status' => $this->appointment->status,
            'session_starts_at' => $this->session->starts_at,
            'session_ends_at' => $this->session->ends_at,
            ...$overrides,
        ]);
    }
}
