<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\Concerns\ResolvesRescheduleAppointment;
use App\Http\Requests\PublicScheduleRequest;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

class WalkInCreateRequest extends PublicScheduleRequest
{
    use ResolvesRescheduleAppointment;

    /** @var Collection<int, Branch>|null */
    private ?Collection $walkInBranches = null;

    /** @var Collection<int, Doctor>|null */
    private ?Collection $walkInDoctors = null;

    public function authorize(): bool
    {
        return Gate::authorize('viewWalkIn', Patient::class)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [...parent::rules(), 'patient_id' => ['nullable', 'integer'], 'reschedule_appointment_id' => ['nullable', 'integer']];
    }

    protected function prepareForValidation(): void
    {
        $this->resolveRescheduleAppointment('rescheduleForStaff', selectsPatient: true);
    }

    /** @return Collection<int, Branch> */
    public function branches(): Collection
    {
        return $this->walkInBranches ??= Branch::query()->whereIn('id', $this->practices()->select('branch_id'))
            ->orderBy('id')->get(['id', 'name', 'timezone']);
    }

    /** @return Collection<int, Doctor> */
    public function doctors(): Collection
    {
        return $this->walkInDoctors ??= Doctor::query()->whereIn('id', $this->practices()->where('branch_id', $this->branch()?->id)->select('doctor_id'))
            ->orderBy('id')->get(['id', 'display_name']);
    }

    public function selectedPatient(): ?Patient
    {
        if (! $this->filled('patient_id')) {
            return null;
        }
        abort_unless(Gate::allows('searchWalkIn', Patient::class), 404);

        return Patient::query()->with('accountUser')->findOrFail($this->integer('patient_id'));
    }

    /** @return Builder<DoctorBranch> */
    private function practices(): Builder
    {
        return DoctorBranch::query()->operableBy($this->user(), 'appointments.manage');
    }
}
