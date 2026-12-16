<?php

namespace App\Actions\Schedules;

use App\Models\Doctor;
use App\Models\User;
use App\Support\LateToleranceLimit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateDoctorLateTolerance
{
    public function __construct(private readonly LateToleranceLimit $lateToleranceLimit) {}

    public function handle(Doctor $doctor, int $lateAfterMinutes, User $actor): Doctor
    {
        return DB::transaction(function () use ($doctor, $lateAfterMinutes, $actor): Doctor {
            $lockedDoctor = Doctor::query()->lockForUpdate()->findOrFail($doctor->id);
            $this->applyLocked($lockedDoctor, $lateAfterMinutes, $actor);

            return $lockedDoctor;
        });
    }

    /**
     * Isian toleransi di form Tambah jadwal dan Buat sesi manual [D-648]: wajib selama baris dokter yang SUDAH TERKUNCI masih kosong;
     * bila sudah terisi (mis. petugas lain lebih dulu), nilai kiriman diabaikan. Dipanggil sesudah jadwal atau sesi yang disimpan masuk,
     * dalam transaksi dan kunci pemanggil, agar batasnya sudah memuat yang sedang disimpan.
     *
     * @throws ValidationException
     */
    public function fillWhenEmpty(Doctor $lockedDoctor, ?int $lateAfterMinutes, User $actor): void
    {
        if ($lockedDoctor->late_after_minutes !== null) {
            return;
        }

        if ($lateAfterMinutes === null) {
            throw ValidationException::withMessages([
                'late_after_minutes' => trans('validation.required', ['attribute' => trans('validation.attributes.late_after_minutes')]),
            ]);
        }

        $this->applyLocked($lockedDoctor, $lateAfterMinutes, $actor);
    }

    /**
     * Pemanggil memegang transaksi dan kunci dokter. Batas dinilai pada setiap simpan, juga bila nilainya sama dengan yang tersimpan [D-648].
     *
     * @throws ValidationException
     */
    public function applyLocked(Doctor $lockedDoctor, int $lateAfterMinutes, User $actor): void
    {
        $limit = $this->lateToleranceLimit->forDoctor($lockedDoctor->id);
        if ($limit === null) {
            throw ValidationException::withMessages(['late_after_minutes' => trans('doctor-settings.no_schedule')]);
        }
        if ($lateAfterMinutes > $limit) {
            throw ValidationException::withMessages(['late_after_minutes' => trans('doctor-settings.above_limit', ['minutes' => $limit])]);
        }

        $before = $lockedDoctor->late_after_minutes;
        if ($before === $lateAfterMinutes) {
            return;
        }

        $lockedDoctor->update(['late_after_minutes' => $lateAfterMinutes]);
        activity('doctor-settings')->causedBy($actor)->performedOn($lockedDoctor)->withProperties([
            'doctor_id' => $lockedDoctor->id,
            'before' => ['late_after_minutes' => $before],
            'after' => ['late_after_minutes' => $lateAfterMinutes],
        ])->log('update_late_tolerance');
    }
}
