<?php

namespace App\Support;

use App\Enums\WhatsappRecipientChoice;
use App\Enums\WhatsappRecipientRole;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Menentukan nomor tujuan pesan pendaftaran dari profil pasien (domains/01-auth-account/spec.md §HP anggota dan penerima
 * pemberitahuan, D-480, D-659, D-667): urutan anggota lalu akun, nomor kosong dibuang, dan nomor yang sama (bentuk apa pun) hanya satu kiriman.
 */
class AppointmentWhatsappRecipients
{
    /**
     * @return list<array{role: WhatsappRecipientRole, phone: string}>
     *
     * @throws InvalidArgumentException kiriman petugas ke anggota ber-HP tanpa pilihan
     */
    public function resolve(Patient $patient, ?WhatsappRecipientChoice $choice, bool $automatic): array
    {
        $patient->loadMissing('accountUser');

        return $this->recipientsOf($patient, $choice, $automatic);
    }

    /**
     * Sama dengan `resolve` untuk banyak pasien; akun induk dimuat sekali (tanpa N+1).
     *
     * @param  Collection<int, Patient>  $patients
     * @return array<int, list<array{role: WhatsappRecipientRole, phone: string}>> berkunci id pasien
     */
    public function resolveMany(Collection $patients, ?WhatsappRecipientChoice $choice, bool $automatic): array
    {
        $patients->loadMissing('accountUser');

        $recipients = [];
        foreach ($patients as $patient) {
            $recipients[$patient->id] = $this->recipientsOf($patient, $choice, $automatic);
        }

        return $recipients;
    }

    /** @return list<array{role: WhatsappRecipientRole, phone: string}> */
    private function recipientsOf(Patient $patient, ?WhatsappRecipientChoice $choice, bool $automatic): array
    {
        $accountPhone = PhoneNumber::normalizeOptional($patient->accountUser?->phone);

        if ($patient->account_user_id === null) {
            return $this->unique([[WhatsappRecipientRole::Patient, PhoneNumber::normalizeOptional($patient->phone)]]);
        }

        if (! $patient->isFamilyMember()) {
            return $this->unique([[WhatsappRecipientRole::Account, $accountPhone]]);
        }

        $memberPhone = PhoneNumber::normalizeOptional($patient->phone);
        if ($memberPhone === null) {
            return $this->unique([[WhatsappRecipientRole::Account, $accountPhone]]);
        }

        if (! $automatic && $choice === null) {
            throw new InvalidArgumentException('Pilihan penerima wajib untuk anggota keluarga ber-HP pada kiriman petugas.');
        }

        $withAccount = $automatic || $choice === WhatsappRecipientChoice::MemberAndAccount;

        return $this->unique([
            [WhatsappRecipientRole::Patient, $memberPhone],
            ...($withAccount ? [[WhatsappRecipientRole::Account, $accountPhone]] : []),
        ]);
    }

    /**
     * @param  list<array{0: WhatsappRecipientRole, 1: string|null}>  $candidates
     * @return list<array{role: WhatsappRecipientRole, phone: string}>
     */
    private function unique(array $candidates): array
    {
        $recipients = [];
        foreach ($candidates as [$role, $phone]) {
            if ($phone === null || in_array($phone, array_column($recipients, 'phone'), true)) {
                continue;
            }
            $recipients[] = ['role' => $role, 'phone' => $phone];
        }

        return $recipients;
    }
}
