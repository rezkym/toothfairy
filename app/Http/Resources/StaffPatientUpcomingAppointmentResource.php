<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * Baris kartu "Pendaftaran mendatang" di Ringkasan `staff/patients/show` [D-341]. Whitelist: waktu sesi (UTC) + zona cabang,
 * nama dokter dan cabang, status + labelnya, dan `can_view` (Gate `viewForStaff`, penentu tautan ke detail pendaftaran).
 * Tanpa nomor antrean, nomor referensi, ID dokter/cabang/pasien, atau catatan.
 *
 * @mixin Appointment
 */
class StaffPatientUpcomingAppointmentResource extends JsonResource
{
    /**
     * Pendaftaran mendatang di `$appointments` (sudah dibatasi pasien dan `operableBy`), satu query + eager load sesi, dokter,
     * cabang. `can_view` bergantung hanya pada pasangan dokter–cabang sesi (Policy `approve`), maka dihitung sekali per pasangan.
     *
     * @param  Builder<Appointment>  $appointments
     * @return list<array<string, mixed>>
     */
    public static function listFor(Builder $appointments, Request $request, User $user): array
    {
        $viewable = [];

        return array_values($appointments->upcoming()->with(['session.doctor', 'session.branch'])->get()
            ->map(function (Appointment $appointment) use ($request, $user, &$viewable): array {
                $key = $appointment->session->doctor_id.'-'.$appointment->session->branch_id;
                $viewable[$key] ??= Gate::forUser($user)->allows('viewForStaff', $appointment);

                return [...(new self($appointment))->resolve($request), 'can_view' => $viewable[$key]];
            })->all());
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->session;

        return [
            'id' => $this->id, 'starts_at' => $session->starts_at->toISOString(), 'ends_at' => $session->ends_at->toISOString(),
            'branch_timezone' => $session->branch->timezone, 'doctor_name' => $session->doctor->display_name,
            'branch_name' => $session->branch->name, 'status' => $this->status->value, 'status_label' => $this->status->label(),
        ];
    }
}
