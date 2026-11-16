<?php

namespace App\Actions\Admin;

use App\Models\Appointment;
use App\Models\Doctor;
use Illuminate\Database\Eloquent\Builder;

class CheckDoctorHasUnfinishedAppointments
{
    /** Definisi "pendaftaran belum selesai" sama dengan penonaktifan akun dokter [D-213]; `$branchId` menyempitkan ke satu cabang. */
    public function handle(Doctor $doctor, ?int $branchId = null): bool
    {
        return Appointment::query()->whereIn('status', UpdateUserAccountStatus::UNFINISHED_STATUSES)
            ->whereHas('session', fn (Builder $sessions) => $sessions->where('ends_at', '>', now())
                ->where('doctor_id', $doctor->id)
                ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId)))
            ->exists();
    }
}
