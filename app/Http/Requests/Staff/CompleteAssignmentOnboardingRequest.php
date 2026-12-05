<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CompleteAssignmentOnboardingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewOnboarding', $this->route('assignment'))->allowed();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'practice_schedules.*.end_time.after' => trans('schedules.end_time_after_start'),
        ];
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'late_after_minutes' => ['bail', 'required', 'integer', 'min:1', 'max:65535'],
            'late_tolerance_confirmed' => ['required', 'accepted'],
            'schedules_confirmed' => ['required', 'accepted'],
            'practice_schedules' => ['sometimes', 'array'],
            'practice_schedules.*' => ['required', 'array'],
            'practice_schedules.*.id' => ['sometimes', 'required', 'integer'],
            'practice_schedules.*.day_of_week' => ['bail', 'required', 'integer', 'between:1,7'],
            'practice_schedules.*.start_time' => ['bail', 'required', 'date_format:H:i'],
            'practice_schedules.*.end_time' => ['bail', 'required', 'date_format:H:i', 'after:practice_schedules.*.start_time'],
            'practice_schedules.*.session_duration_minutes' => ['bail', 'required', 'integer', 'min:1', 'max:65535'],
            'practice_schedules.*.default_capacity' => ['bail', 'required', 'integer', 'min:1', 'max:65535'],
            'practice_schedules.*.is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
