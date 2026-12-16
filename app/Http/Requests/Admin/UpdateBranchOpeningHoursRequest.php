<?php

namespace App\Http\Requests\Admin;

use App\Enums\IsoWeekday;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Jam buka mingguan tujuh hari sekaligus; hari tutup dikirim `is_open` false dan jamnya diabaikan [D-619, D-622]. */
class UpdateBranchOpeningHoursRequest extends FormRequest
{
    private const DAYS_PER_WEEK = 7;

    public function authorize(): Response
    {
        return Gate::inspect('manageOpeningHours', $this->route('branch'));
    }

    protected function prepareForValidation(): void
    {
        $days = $this->input('days');

        if (is_array($days)) {
            $this->merge(['days' => array_map(
                fn (mixed $day): mixed => is_array($day) && ($day['is_open'] ?? null) !== null ? [...$day, 'is_open' => filter_var($day['is_open'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)] : $day,
                $days,
            )]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'days' => ['required', 'array', 'size:'.self::DAYS_PER_WEEK],
            'days.*.day_of_week' => ['bail', 'required', 'integer', Rule::in(IsoWeekday::values()), 'distinct'],
            'days.*.is_open' => ['required', 'boolean'],
            'days.*.opens_at' => ['bail', 'exclude_unless:days.*.is_open,true', 'required', 'date_format:H:i'],
            'days.*.closes_at' => ['bail', 'exclude_unless:days.*.is_open,true', 'required', 'date_format:H:i', 'after:days.*.opens_at'],
        ];
    }

    /**
     * Hari buka saja: hari ISO → [jam buka, jam tutup] lokal cabang.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public function openDays(): array
    {
        $open = [];
        foreach ($this->validated('days') as $day) {
            if ($day['is_open']) {
                $open[(int) $day['day_of_week']] = [$day['opens_at'], $day['closes_at']];
            }
        }

        return $open;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['days.*.closes_at.after' => trans('branches.closes_after_opens')];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'days' => trans('branches.attributes.days'),
            'days.*.day_of_week' => trans('branches.attributes.day_of_week'),
            'days.*.is_open' => trans('branches.attributes.is_open'),
            'days.*.opens_at' => trans('branches.attributes.opens_at'),
            'days.*.closes_at' => trans('branches.attributes.closes_at'),
        ];
    }
}
