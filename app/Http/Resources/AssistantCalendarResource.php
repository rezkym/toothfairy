<?php

namespace App\Http\Resources;

use App\Actions\Appointments\RescheduleAppointment;
use App\Actions\Queue\EnsureSessionAllowsQueueAction;
use App\Actions\Queue\ReorderQueue;
use App\Enums\FamilyRelationship;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Doctor;
use App\Models\Patient;
use App\Support\ClinicClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Lang;

/**
 * Props `staff/assistant-dashboard` (domains/08-assistant-calendar/backend.md §5, v2 D-313..D-317, D-323): whitelist, tanpa NIK, HP, akun, alasan, atau
 * data klinis.
 *
 * @phpstan-type Permissions array{walk_in: bool, reschedule: bool, reorder: bool, approve: bool}
 */
class AssistantCalendarResource extends JsonResource
{
    /** @param array<string, mixed> $data keluaran `AssistantCalendarData::build` */
    public function __construct(private readonly array $data)
    {
        parent::__construct($data);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        // Sesi sudah dibatasi pasangan praktik yang bisa dioperasikan (`DoctorBranch::operableBy`, syaratnya sama dengan
        // `User::canOperatePractice`), jadi tiap Policy berbasis scope praktik tinggal izin perannya dan hasilnya setara untuk
        // semua sesi/pendaftaran yang dikirim: diperiksa sekali per respons (B#4, D-316). Policy per baris akan menambah query.
        $manage = $user->can('appointments.manage');
        $permissions = [
            // `createForStaff`; `viewWalkIn` bagian dari D-266.
            'walk_in' => $manage && $user->can('viewWalkIn', Patient::class),
            // `rescheduleForStaff` = `approve` kecuali dokter murni (D-266).
            'reschedule' => $manage && ! $user->isClinicalOnlyDoctor(),
            // `AppointmentSessionPolicy::reorder` → `operateQueue`.
            'reorder' => $user->can('queue.manage'),
            // `approve`/`reject`.
            'approve' => $manage,
        ];

        return [
            'pendingApprovalsReminderCount' => $this->data['reminder_count'],
            ...NeedsAttentionResource::props($this->data['needs_attention']['sessions'], $this->data['needs_attention']['appointments'], $request),
            'calendarFilters' => $this->data['filters'],
            'calendarDoctors' => $this->data['practices']->groupBy('doctor_id')
                ->map(fn ($pairs): array => SessionDoctorResource::make($pairs)->resolve($request))->values()->all(),
            // D-129 butir 2d: sama dengan WalkInController::create (tanpa Self).
            'familyRelationships' => EnumOptionResource::collection(collect(FamilyRelationship::cases())
                ->reject(fn (FamilyRelationship $relationship): bool => $relationship === FamilyRelationship::Self)->values())->resolve($request),
            // Sama dengan WalkInController::create: panel walk-in memakainya untuk ringkasan batas pembatalan mandiri.
            'bookingRules' => (new JsonResource(['self_cancellation_cutoff_minutes' => (int) config('clinic.self_cancellation_cutoff_minutes')]))->resolve($request),
            'calendar' => [
                'timezone' => $this->data['timezone'],
                'today' => $this->data['today'],
                'axis' => $this->data['axis'],
                'appointment_count' => $this->data['appointment_count'],
                'columns' => array_map(fn (array $column): array => $this->column($column, $permissions), $this->data['columns']),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $column
     * @param  Permissions  $permissions
     * @return array<string, mixed>
     */
    private function column(array $column, array $permissions): array
    {
        /** @var Doctor $doctor */
        $doctor = $column['doctor'];

        return [
            'key' => $column['key'], 'date' => $column['date'],
            'doctor' => ['id' => $doctor->id, 'display_name' => $doctor->display_name],
            'patient_count' => $column['patient_count'],
            'sessions' => array_map(fn (array $entry): array => $this->session($entry, $permissions), $column['sessions']),
            'exceptions' => $column['exceptions'],
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  Permissions  $permissions
     * @return array<string, mixed>
     */
    private function session(array $entry, array $permissions): array
    {
        $session = $entry['session'];
        $filled = (int) $session->getAttribute('filled_capacity');
        $remaining = $session->capacity - $filled;
        $running = ClinicClock::isSessionRunning($session->starts_at, $session->ends_at);
        $finished = ClinicClock::isSessionFinished($session->ends_at);
        $passed = $session->hasPassed(now('UTC'));

        return [
            'id' => $session->id, 'doctor_name' => $session->doctor->display_name,
            'branch_name' => $session->branch->name, 'branch_timezone' => $session->branch->timezone,
            'starts_at' => $session->starts_at->toISOString(), 'ends_at' => $session->ends_at->toISOString(),
            'start_minute' => $entry['start_minute'], 'end_minute' => $entry['end_minute'],
            'continues_before' => $entry['continues_before'], 'continues_after' => $entry['continues_after'],
            'state' => $session->state->value, 'state_label' => $session->state->label(),
            'is_running' => $running,
            'capacity' => $session->capacity, 'filled_capacity' => $filled, 'remaining_capacity' => $remaining,
            'delay_minutes' => $session->activeDelayMinutes(now('UTC'), $entry['appointments']
                ->contains(fn (Appointment $appointment): bool => in_array($appointment->status, AppointmentSession::UNSERVED_STATUSES, true))),
            'past_hours_unserved_count' => $session->pastHoursUnservedCount(now('UTC'), fn (): int => $entry['appointments']
                ->whereIn('status', EnsureSessionAllowsQueueAction::REMAINING_STATUSES)->count()),
            'walk_in' => $this->availability('walk_in', $session->state, $finished, $remaining, $permissions['walk_in']),
            'move_target' => $this->availability('move', $session->state, $finished, $remaining, $permissions['reschedule']),
            // D-536, D-696: sesi lewat tidak punya urut ulang (tombol "Atur urutan" hilang); pindah jadwal pasien tersisa tetap ada.
            'can_reorder' => $permissions['reorder'] && ! $passed,
            'appointments' => $entry['appointments']->map(fn (Appointment $appointment): array => $this->box($appointment, $session, $permissions, $passed))->all(),
            // D-315: `can_approve` mengikuti aturan `ApproveAppointment` lewat `AppointmentSession::isOpenForApproval` (sesi open dan belum selesai).
            'pending_appointments' => $entry['pending_appointments']->map(fn (Appointment $appointment): array => [
                'id' => $appointment->id, 'is_pending' => true, 'queue_number' => null,
                ...$this->identity($appointment),
                'submitted_at' => $appointment->created_at->toISOString(),
                'can_approve' => $permissions['approve'] && $session->isOpenForApproval(),
                'can_reject' => $permissions['approve'],
                'can_drag' => false,
                'is_reschedule_request' => $appointment->rescheduled_from_appointment_id !== null,
            ])->all(),
        ];
    }

    /**
     * Kotak berantrean (D-316 (3)): urut ulang Terdaftar/Menunggu/Terlambat hanya pada sesi yang belum lewat; pindah sesi menurut
     * `RescheduleAppointment::staffMayMove` (Menunggu hanya pada sesi lewat, D-697) tanpa pengganti `pending_approval` (`Appointment::pendingReplacement`).
     *
     * @param  Permissions  $permissions
     * @return array<string, mixed>
     */
    private function box(Appointment $appointment, AppointmentSession $session, array $permissions, bool $passed): array
    {
        $reorder = $permissions['reorder'] && ! $passed && in_array($appointment->status, ReorderQueue::REORDERABLE_STATUSES, true);
        $reschedule = $permissions['reschedule'] && app(RescheduleAppointment::class)->staffMayMove($session, $appointment->status)
            && ! $appointment->getAttribute('has_pending_replacement');

        return [
            'id' => $appointment->id, 'is_pending' => false, 'queue_number' => $appointment->queue_number, 'sort_order' => $appointment->sort_order,
            ...$this->identity($appointment),
            'can_reorder' => $reorder, 'can_reschedule' => $reschedule, 'can_drag' => $reorder || $reschedule,
        ];
    }

    /** @return array<string, string> */
    private function identity(Appointment $appointment): array
    {
        return [
            'patient_name' => $appointment->patient->name, 'medical_record_number' => $appointment->patient->medical_record_number,
            'status' => $appointment->status->value, 'status_label' => $appointment->status->label(),
            'source' => $appointment->source->value, 'source_label' => $appointment->source->label(), 'source_short_label' => $appointment->source->shortLabel(),
        ];
    }

    /**
     * D-309 (walk-in) dan D-316 (tujuan pindah, kunci `move`): tanpa izin semua alasan kalah; selebihnya berurutan ditutup,
     * selesai, penuh.
     *
     * @return array{available: bool, reason: string|null}
     */
    private function availability(string $kind, SessionState $state, bool $finished, int $remaining, bool $allowed): array
    {
        $reason = match (true) {
            ! $allowed => 'forbidden',
            $state !== SessionState::Open => 'closed',
            $finished => 'finished',
            $remaining <= 0 => 'full',
            default => null,
        };

        return ['available' => $reason === null, 'reason' => $reason === null ? null : Lang::string("appointments.calendar.{$kind}.{$reason}")];
    }
}
