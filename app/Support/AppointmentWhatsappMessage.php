<?php

namespace App\Support;

use App\Enums\AppointmentWhatsappType;
use App\Enums\SystemSettingKey;
use App\Models\Appointment;
use App\Models\SystemSetting;
use InvalidArgumentException;

class AppointmentWhatsappMessage
{
    public function compose(
        AppointmentWhatsappType $type,
        Appointment $appointment,
        ?string $reason = null,
        ?int $delayMinutes = null,
    ): string {
        if ($type === AppointmentWhatsappType::SessionDelayed && ($delayMinutes === null || $delayMinutes < 1)) {
            throw new InvalidArgumentException('Menit jadwal mundur wajib diisi dengan angka positif.');
        }

        if ($type !== AppointmentWhatsappType::SessionDelayed && $delayMinutes !== null) {
            throw new InvalidArgumentException('Menit jadwal mundur hanya boleh diisi untuk pesan jadwal mundur.');
        }

        $appointment->loadMissing(['patient', 'session.doctor', 'session.branch']);
        $session = $appointment->session;
        $branch = $session->branch;
        $key = 'whatsapp-notifications.'.$type->value;
        $fields = [
            'nama' => $appointment->patient->name,
            'hari_tanggal' => ClinicClock::sessionDate($session->starts_at, $branch->timezone),
            'jam_mulai' => ClinicClock::toBranchTimezone($session->starts_at, $branch->timezone)->format('H.i'),
            'jam_selesai' => ClinicClock::toBranchTimezone($session->ends_at, $branch->timezone)->format('H.i'),
        ];

        if ($type === AppointmentWhatsappType::CancelledBySystem) {
            return __($key, $fields);
        }

        return __($key, [
            ...$fields,
            'app' => config('app.name'),
            'dokter' => $session->doctor->display_name,
            'cabang' => $branch->name,
            'baris_alasan' => $this->reasonLine($type, $reason),
            'menit_mundur' => $delayMinutes,
            'penutup' => $this->contactLine($branch->contact_phone),
        ]);
    }

    private function reasonLine(AppointmentWhatsappType $type, ?string $reason): string
    {
        if (in_array($type, [AppointmentWhatsappType::Approved, AppointmentWhatsappType::NoShow, AppointmentWhatsappType::SessionDelayed], true)) {
            return '';
        }

        $reason = trim((string) $reason);
        if ($reason === '') {
            if (in_array($type, [AppointmentWhatsappType::Rejected, AppointmentWhatsappType::CancelledByStaff], true)) {
                throw new InvalidArgumentException('Alasan penolakan atau pembatalan oleh petugas wajib diisi.');
            }

            return '';
        }

        return "\n".__('whatsapp-notifications.reason', [
            'alasan' => str_ends_with($reason, '.') ? substr($reason, 0, -1) : $reason,
        ]);
    }

    private function contactLine(?string $branchPhone): string
    {
        $phone = trim((string) $branchPhone);
        if ($phone === '') {
            $phone = trim((string) SystemSetting::query()->find(SystemSettingKey::HelpContactPhone->value)?->value);
        }

        return $phone === ''
            ? __('whatsapp-notifications.staff_contact')
            : __('whatsapp-notifications.contact', ['kontak' => $phone]);
    }
}
