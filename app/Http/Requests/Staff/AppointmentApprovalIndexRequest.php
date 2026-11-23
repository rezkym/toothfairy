<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\SearchListRequest;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Support\ListSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class AppointmentApprovalIndexRequest extends SearchListRequest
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
            ...parent::rules(),
            ...$this->listSort()->rules(),
        ];
    }

    /**
     * Kolom yang dapat diurutkan [D-265] (id = id kolom di frontend). `session` memakai alias `session_starts_at` dari
     * `withAggregate` controller, yang sama dengan urutan bawaan; `is_priority` selalu didahulukan controller.
     */
    public function listSort(): ListSort
    {
        return new ListSort(
            columns: [
                'patient' => function (Builder $query, string $direction): void {
                    $query->orderBy(
                        Patient::query()->select('name')->whereColumn('patients.id', 'appointments.patient_id'),
                        $direction,
                    );
                },
                'session' => 'session_starts_at',
                'submitted' => 'created_at',
            ],
            defaultOrder: function (Builder $query): void {
                $query->orderBy('session_starts_at')->orderBy('created_at')->orderBy('id');
            },
        );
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
            'q' => $this->term(),
        ];
    }
}
