<?php

namespace App\Http\Requests\Staff;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Support\ListSearch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class AppointmentApprovalIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAny', Appointment::class)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'doctor_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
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

            DoctorBranch::query()->operableBy($this->user(), 'appointments.manage')
                ->when($this->filled('doctor_id'), fn ($query) => $query->where('doctor_id', $this->integer('doctor_id')))
                ->when($this->filled('branch_id'), fn ($query) => $query->where('branch_id', $this->integer('branch_id')))->firstOrFail();
        }];
    }

    /** @return array{doctor_id: int|null, branch_id: int|null, date: string|null, q: string|null} */
    public function filters(): array
    {
        return [
            'doctor_id' => $this->filled('doctor_id') ? $this->integer('doctor_id') : null,
            'branch_id' => $this->filled('branch_id') ? $this->integer('branch_id') : null,
            'date' => $this->validated('date'),
            'q' => $this->validated('q'),
        ];
    }
}
