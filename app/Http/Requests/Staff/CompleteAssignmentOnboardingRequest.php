<?php

namespace App\Http\Requests\Staff;

use App\Models\DoctorAssistantAssignment;
use App\Models\PracticeSchedule;
use App\Support\BranchSessionQuotas;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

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

    /**
     * Kuota tiap jadwal harus dalam batas maksimal cabang penugasan; jadwal lama (dengan `id`) yang nilainya tidak berubah tetap
     * diterima, jadwal baru selalu dibatasi [D-626].
     *
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $assignment = $this->route('assignment');
            $rows = $this->input('practice_schedules');
            if (! $assignment instanceof DoctorAssistantAssignment || ! is_array($rows)) {
                return;
            }
            $stored = PracticeSchedule::query()->where('doctor_id', $assignment->doctor_id)->where('branch_id', $assignment->branch_id)
                ->pluck('default_capacity', 'id');
            foreach ($rows as $index => $row) {
                $key = "practice_schedules.{$index}.default_capacity";
                if (! is_array($row) || $validator->errors()->hasAny([$key, "practice_schedules.{$index}.id"])) {
                    continue;
                }
                $error = BranchSessionQuotas::capacityError($assignment->branch_id, (int) ($row['default_capacity'] ?? 0), $stored->get($row['id'] ?? null));
                if ($error !== null) {
                    $validator->errors()->add($key, $error);
                }
            }
        }];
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
            'practice_schedules.*.default_capacity' => ['bail', 'required', 'integer', 'min:1'],
            'practice_schedules.*.is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
