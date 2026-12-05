<?php

namespace App\Http\Requests;

use App\Models\Branch;
use App\Models\Doctor;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PublicScheduleRequest extends FormRequest
{
    /** @var Collection<int, Branch>|null */
    private ?Collection $publicBranches = null;

    /** @var Collection<int, Doctor>|null */
    private ?Collection $publicDoctors = null;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->doctor();
            $window = $this->bookingWindow();
            $date = $this->input('date', $window['min_date']) ?? $window['min_date'];
            foreach (['after_or_equal' => $window['min_date'], 'before_or_equal' => $window['max_date']] as $rule => $limit) {
                if (($rule === 'after_or_equal' && $date < $limit) || ($rule === 'before_or_equal' && $date > $limit)) {
                    $validator->errors()->add('date', trans('validation.'.$rule, ['attribute' => trans('validation.attributes.date'), 'date' => $limit]));
                }
            }
        }];
    }

    /** @return Collection<int, Branch> */
    public function branches(): Collection
    {
        return $this->publicBranches ??= Branch::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'timezone']);
    }

    public function branch(): ?Branch
    {
        return $this->filled('branch_id')
            ? $this->branches()->findOrFail($this->integer('branch_id'))
            : $this->branches()->first();
    }

    /** @return Collection<int, Doctor> */
    public function doctors(): Collection
    {
        return $this->publicDoctors ??= Doctor::query()->where('is_active', true)
            ->whereHas('branches', fn (Builder $query) => $query->where('branches.id', $this->branch()?->id)->where('doctor_branches.is_active', true))
            ->orderBy('id')->get(['id', 'display_name']);
    }

    public function doctor(): ?Doctor
    {
        return $this->filled('doctor_id')
            ? $this->doctors()->findOrFail($this->integer('doctor_id'))
            : $this->doctors()->first();
    }

    /** @return array{branch_id: int|null, doctor_id: int|null, date: string} */
    public function filters(): array
    {
        return [
            'branch_id' => $this->branch()?->id, 'doctor_id' => $this->doctor()?->id,
            'date' => $this->validated('date') ?? $this->bookingWindow()['min_date'],
        ];
    }

    /** @return array{min_date: string, max_date: string, branch_timezone: string, horizon_months: int} */
    public function bookingWindow(): array
    {
        $branch = $this->branch();
        $timezone = $branch === null ? config('clinic.timezone') : $branch->timezone;
        $today = ClinicClock::toBranchTimezone(now('UTC'), $timezone)->startOfDay();
        $horizonMonths = config()->integer('clinic.booking_horizon_months');

        return [
            'min_date' => $today->toDateString(),
            'max_date' => $today->addMonthsNoOverflow($horizonMonths)->toDateString(),
            'branch_timezone' => $timezone,
            'horizon_months' => $horizonMonths,
        ];
    }
}
