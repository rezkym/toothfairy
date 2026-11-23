<?php

namespace App\Actions\Appointments;

use App\Enums\SelectedAppointmentOutcome;
use App\Models\Appointment;
use App\Models\User;
use App\Support\SelectedAppointmentsResult;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;

/**
 * Aksi massal pendaftaran terpilih [D-271]: Action satu-satu dipanggil per baris (transaksi, Policy, audit, notifikasi
 * milik Action itu). Baris yang gagal dilewati dan dilaporkan; id di luar cakupan `$permission` dan id yang tidak ada
 * mendapat alasan yang sama. Urutan pemrosesan menurut `created_at` lalu `id` menaik (pendaftar lebih dulu = nomor antrean
 * lebih kecil, D-272).
 */
class ApplyToSelectedAppointments
{
    /**
     * @param  list<int>  $ids
     * @param  Closure(Appointment, User): mixed  $action
     */
    public function handle(array $ids, User $actor, string $permission, Closure $action): SelectedAppointmentsResult
    {
        $appointments = Appointment::query()->operableBy($actor, $permission)->whereKey($ids)
            ->orderBy('created_at')->orderBy('id')->get();
        $applied = $appointments->map(fn (Appointment $appointment): array => $this->applyTo($appointment, $actor, $action))->values()->all();
        $notFound = array_map($this->notFound(...), array_values(array_diff($ids, $appointments->modelKeys())));

        return new SelectedAppointmentsResult([...$applied, ...$notFound]);
    }

    /**
     * @param  Closure(Appointment, User): mixed  $action
     * @return array{id: int, outcome: SelectedAppointmentOutcome, reason: string|null}
     */
    private function applyTo(Appointment $appointment, User $actor, Closure $action): array
    {
        try {
            $action($appointment, $actor);
        } catch (ValidationException $exception) {
            return $this->skipped($appointment->id, $exception->validator->errors()->first());
        } catch (AuthorizationException) {
            return $this->notFound($appointment->id);
        }

        return ['id' => $appointment->id, 'outcome' => SelectedAppointmentOutcome::Processed, 'reason' => null];
    }

    /**
     * Satu alasan netral untuk id yang tidak ada dan yang di luar cakupan/izin, agar keberadaan baris tidak bocor.
     *
     * @return array{id: int, outcome: SelectedAppointmentOutcome, reason: string}
     */
    private function notFound(int $id): array
    {
        return $this->skipped($id, Lang::string('appointments.selected_not_found'));
    }

    /** @return array{id: int, outcome: SelectedAppointmentOutcome, reason: string} */
    private function skipped(int $id, string $reason): array
    {
        return ['id' => $id, 'outcome' => SelectedAppointmentOutcome::Skipped, 'reason' => $reason];
    }
}
