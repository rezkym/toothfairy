<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;

/**
 * Kode reset manual dibuat untuk akun penerima (domains/09-notifications/backend.md §6.2, D-24, D-204). Tanpa kode, nama pembuat, nomor HP, atau URL.
 * Pembuat selain Superadmin, dokter, dan asisten adalah pemegang `users.manage` (Admin dan lainnya) → peran `admin` [D-220 (1), D-221].
 */
class ManualPasswordResetIssued extends Notification
{
    /** @var array{issued_by_role: string, issued_at: string, message: string} */
    private readonly array $data;

    /** Payload dibekukan saat kode dibuat; peran pembuat diambil dari role aktor (urutan: superadmin, doctor, assistant, lainnya `admin`). */
    public function __construct(User $issuer)
    {
        $role = match (true) {
            $issuer->hasRole('superadmin') => 'superadmin',
            $issuer->hasRole('doctor') => 'doctor',
            $issuer->hasRole('assistant') => 'assistant',
            default => 'admin',
        };
        $issuedAt = CarbonImmutable::now('UTC');

        $this->data = [
            'issued_by_role' => $role,
            'issued_at' => $issuedAt->toISOString(),
            'message' => trans('manual-reset.issued_notification', [
                'role' => trans('manual-reset.role_'.$role),
                // design/05-ux-writing.md §15.1: tanggal ringkas `d MMM yyyy`, jam 24 jam dengan pemisah titik, zona klinik [D-56].
                'time' => ClinicClock::toBranchTimezone($issuedAt, config()->string('clinic.timezone'))->translatedFormat('j M Y, H.i'),
            ]),
        ];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{issued_by_role: string, issued_at: string, message: string} */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
