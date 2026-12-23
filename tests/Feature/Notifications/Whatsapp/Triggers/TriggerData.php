<?php

namespace Tests\Feature\Notifications\Whatsapp\Triggers;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\ConsentType;
use App\Enums\FamilyRelationship;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/**
 * Data tetap bersama test pemicu WhatsApp (PK-44.P): Ani Lestari tanpa akun, Joko Widodo (Diri sendiri), Budi Santoso (anggota ber-HP,
 * dari `WhatsappScenario`). Waktu uji dibekukan pada `NOW`: sesi skenario (02.00 UTC) berada di hari sesi dan belum mulai.
 */
final class TriggerData
{
    public const string NOW = '2036-11-10 01:00:00';

    public const string ANI_PHONE = '6281311110001';

    public const string JOKO_PHONE = '6281322220002';

    public static function consent(User $user): User
    {
        $text = ConsentText::query()->where('consent_type', ConsentType::PrivacyNotice)->where('is_active', true)->first()
            ?? ConsentText::factory()->create(['is_active' => true]);
        Consent::factory()->create(['user_id' => $user->id, 'consent_text_id' => $text->id]);

        return $user;
    }

    /** Pendaftaran skenario (Budi) dijadikan Menunggu keputusan seperti pendaftaran online baru. */
    public static function asPending(WhatsappScenario $scenario): Appointment
    {
        $scenario->appointment->forceFill([
            'source' => AppointmentSource::Online, 'status' => AppointmentStatus::PendingApproval, 'queue_number' => null,
            'sort_order' => null, 'approved_by_user_id' => null, 'approved_at' => null,
        ])->save();

        return $scenario->appointment;
    }

    public static function ani(WhatsappScenario $scenario, AppointmentStatus $status = AppointmentStatus::Registered, ?AppointmentSession $session = null): Appointment
    {
        $patient = Patient::factory()->create(['account_user_id' => null, 'name' => 'Ani Lestari', 'phone' => self::ANI_PHONE]);

        return self::appointmentFor($scenario, $patient, $status, $session);
    }

    public static function joko(WhatsappScenario $scenario, AppointmentStatus $status = AppointmentStatus::Registered, ?AppointmentSession $session = null): Appointment
    {
        $account = User::factory()->create(['name' => 'Joko Widodo', 'phone' => self::JOKO_PHONE]);
        $patient = Patient::factory()->create([
            'account_user_id' => $account->id, 'name' => 'Joko Widodo', 'phone' => self::JOKO_PHONE, 'relationship_to_account' => FamilyRelationship::Self,
        ]);

        return self::appointmentFor($scenario, $patient, $status, $session);
    }

    /** Anggota keluarga tanpa HP milik akun Siti Aminah: pesan ke akun induk. */
    public static function memberWithoutPhone(WhatsappScenario $scenario, AppointmentStatus $status = AppointmentStatus::Registered, ?AppointmentSession $session = null): Appointment
    {
        $patient = Patient::factory()->create([
            'account_user_id' => $scenario->account->id, 'name' => 'Dewi Aminah', 'phone' => null, 'relationship_to_account' => FamilyRelationship::Child,
        ]);

        return self::appointmentFor($scenario, $patient, $status, $session);
    }

    private static function appointmentFor(WhatsappScenario $scenario, Patient $patient, AppointmentStatus $status, ?AppointmentSession $session): Appointment
    {
        $session ??= $scenario->session;
        $factory = $status === AppointmentStatus::PendingApproval ? Appointment::factory()->pendingApproval() : Appointment::factory()->registered();
        $number = $status === AppointmentStatus::PendingApproval ? null : 1 + (int) Appointment::query()->where('appointment_session_id', $session->id)->max('queue_number');

        return $factory->create([
            'patient_id' => $patient->id, 'appointment_session_id' => $session->id,
            'created_by_user_id' => $scenario->assistant->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number,
        ]);
    }

    /** Pendaftaran Ani di cabang dan dokter lain (di luar lingkup asisten skenario), dengan nomor HP berbeda dari Ani biasa. */
    public static function foreignAni(string $phone = '6281399990009'): Appointment
    {
        $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Bukittinggi']);
        $doctor = Doctor::factory()->create(['display_name' => 'drg. Budi']);
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 02:30:00',
        ]);
        $patient = Patient::factory()->create(['account_user_id' => null, 'name' => 'Pasien Asing', 'phone' => $phone]);

        return Appointment::factory()->registered()->create([
            'patient_id' => $patient->id, 'appointment_session_id' => $session->id, 'created_by_user_id' => User::factory(),
        ]);
    }

    /** Sesi kedua dokter yang sama pada hari yang sama, berurutan setelah sesi skenario (tidak bertumpuk). */
    public static function laterSession(WhatsappScenario $scenario, string $startsAt = '2036-11-10 03:00:00', string $endsAt = '2036-11-10 03:30:00'): AppointmentSession
    {
        return AppointmentSession::factory()->create([
            'doctor_id' => $scenario->doctor->id, 'branch_id' => $scenario->branch->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
        ]);
    }

    /** @return Collection<int, SendAppointmentWhatsapp> */
    public static function jobs(): Collection
    {
        return Queue::pushed(SendAppointmentWhatsapp::class)->values();
    }

    /** @return list<string> nomor tujuan job, terurut */
    public static function phones(): array
    {
        return self::jobs()->map(fn (SendAppointmentWhatsapp $job): string => $job->phone)->sort()->values()->all();
    }
}
