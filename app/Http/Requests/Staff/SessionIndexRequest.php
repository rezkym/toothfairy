<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\SearchListRequest;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Support\ClinicClock;
use App\Support\ListSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class SessionIndexRequest extends SearchListRequest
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
            ...parent::rules(),
            ...$this->listSort()->rules(),
        ];
    }

    /** Kolom yang dapat diurutkan pengguna (id kolom di `session-columns.tsx`); urutan bawaan tetap kunci terakhir [D-265]. */
    public function listSort(): ListSort
    {
        return new ListSort(
            columns: [
                'date' => 'starts_at',
                'doctor' => static function (Builder $query, string $direction): void {
                    $query->orderBy(Doctor::query()->select('display_name')->whereColumn('doctors.id', 'appointment_sessions.doctor_id'), $direction);
                },
                'branch' => static function (Builder $query, string $direction): void {
                    $query->orderBy(Branch::query()->select('name')->whereColumn('branches.id', 'appointment_sessions.branch_id'), $direction);
                },
            ],
            defaultOrder: static function (Builder $query): void {
                $query->orderBy('starts_at')->orderBy('id');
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
            'q' => $this->term(),
        ];
    }
}
