<?php

namespace App\Http\Requests\Staff;

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Support\ClinicClock;
use App\Support\ListSearch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class SessionIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAny', AppointmentSession::class)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'doctor_id' => ['nullable', 'integer'], 'branch_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:'.ListSearch::MAX_LENGTH],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || (! $this->filled('doctor_id') && ! $this->filled('branch_id'))) {
                return;
            }
            if ($this->user()->hasRole('superadmin')) {
                if ($this->filled('doctor_id')) {
                    Doctor::query()->findOrFail($this->integer('doctor_id'));
                }
                if ($this->filled('branch_id')) {
                    Branch::query()->findOrFail($this->integer('branch_id'));
                }

                return;
            }

            DoctorBranch::query()->operableBy($this->user())
                ->when($this->filled('doctor_id'), fn ($query) => $query->where('doctor_id', $this->integer('doctor_id')))
                ->when($this->filled('branch_id'), fn ($query) => $query->where('branch_id', $this->integer('branch_id')))->firstOrFail();
        }];
    }

    /** @return array{date: string, doctor_id: int|null, branch_id: int|null, q: string|null} */
    public function filters(): array
    {
        return [
            'date' => $this->validated('date', ClinicClock::toBranchTimezone(now('UTC'), config('clinic.timezone'))->toDateString()),
            'doctor_id' => $this->filled('doctor_id') ? $this->integer('doctor_id') : null,
            'branch_id' => $this->filled('branch_id') ? $this->integer('branch_id') : null,
            'q' => $this->validated('q'),
        ];
    }
}
