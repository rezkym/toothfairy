<?php

namespace App\Enums;

use Illuminate\Validation\ValidationException;

enum AppointmentStatus: string
{
    case PendingApproval = 'pending_approval';
    case Rejected = 'rejected';
    case Registered = 'registered';
    case Waiting = 'waiting';
    case InService = 'in_service';
    case Completed = 'completed';
    case Late = 'late';
    case NoShow = 'no_show';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PendingApproval => 'Menunggu Persetujuan',
            self::Rejected => 'Ditolak',
            self::Registered => 'Terdaftar',
            self::Waiting => 'Menunggu',
            self::InService => 'Sedang Diperiksa',
            self::Completed => 'Selesai',
            self::Late => 'Terlambat',
            self::NoShow => 'Tidak Hadir',
            self::Cancelled => 'Dibatalkan',
        };
    }

    /**
     * Juga definisi "pendaftaran aktif" untuk aturan satu pasien satu sesi (BOOK-03).
     */
    public function consumesCapacity(): bool
    {
        return ! in_array($this, [self::Rejected, self::Cancelled], true);
    }

    /** @return list<string> */
    public static function capacityConsumingValues(): array
    {
        return array_values(array_map(
            fn (self $status): string => $status->value,
            array_filter(self::cases(), fn (self $status): bool => $status->consumesCapacity()),
        ));
    }

    /**
     * Pendaftaran yang masih berjalan, dihitung oleh aturan satu pasien satu waktu (jam sesi tidak boleh beririsan; spec 04 §4.3.5,
     * D-499). BERBEDA dari `consumesCapacity()`: Selesai dan Tidak Hadir tetap memakai kuota tetapi tidak menghalangi pendaftaran
     * di jam yang beririsan, karena pasiennya sudah tidak berjalan.
     */
    public function blocksOverlappingBooking(): bool
    {
        return in_array($this, [self::PendingApproval, self::Registered, self::Waiting, self::InService, self::Late], true);
    }

    /** @return list<string> */
    public static function overlapBlockingValues(): array
    {
        return array_values(array_map(
            fn (self $status): string => $status->value,
            array_filter(self::cases(), fn (self $status): bool => $status->blocksOverlappingBooking()),
        ));
    }

    /**
     * D-341 (Q10): status "belum final" yang masuk kartu "Pendaftaran mendatang" di Ringkasan pasien (staf). Ditolak, Selesai,
     * Tidak Hadir, dan Dibatalkan tidak ikut; Tidak Hadir mengikuti daftar Q10 walau PRD tidak menyebutnya terminal.
     *
     * @return list<string>
     */
    public static function upcomingValues(): array
    {
        return [
            self::PendingApproval->value, self::Registered->value, self::Waiting->value, self::InService->value, self::Late->value,
        ];
    }

    /**
     * OQ-36, D-239: pendaftaran asal yang sudah Dibatalkan/Tidak Hadir tidak lagi menahan ubah jadwal, jadi alert
     * "permintaan ubah jadwal menunggu persetujuan" tidak ditampilkan (hanya flag alert; `can_reschedule` tidak terpengaruh).
     * Dipakai juga oleh catatan "pendaftaran asal sudah berakhir" di daftar persetujuan (OQ-38, D-246).
     */
    public function suppressesPendingRescheduleNotice(): bool
    {
        return in_array($this, [self::Cancelled, self::NoShow], true);
    }

    /**
     * Transisi sah, persis tabel transisi domains/04-booking/spec.md §5.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingApproval => [self::Registered, self::Rejected, self::Cancelled],
            self::Registered => [self::Waiting, self::Late, self::NoShow, self::Cancelled],
            self::Late => [self::Waiting, self::NoShow, self::Cancelled],
            self::Waiting => [self::InService, self::NoShow, self::Cancelled],
            self::NoShow => [self::Waiting],
            self::InService => [self::Completed],
            self::Rejected, self::Cancelled, self::Completed => [],
        };
    }

    /**
     * @throws ValidationException
     */
    public function ensureCanTransitionTo(self $target): void
    {
        if (in_array($target, $this->allowedTransitions(), true)) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => sprintf(
                'Status pendaftaran tidak dapat diubah dari "%s" ke "%s".',
                $this->label(),
                $target->label(),
            ),
        ]);
    }
}
