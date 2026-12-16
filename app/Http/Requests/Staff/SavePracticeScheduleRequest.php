<?php

namespace App\Http\Requests\Staff;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use App\Support\BranchSessionQuotas;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class SavePracticeScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $schedule = $this->route('practiceSchedule');

        return $schedule instanceof PracticeSchedule
            ? Gate::authorize('update', $schedule)->allowed()
            : Gate::authorize('viewAny', PracticeSchedule::class)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'doctor_id' => $this->isMethod('POST') ? ['bail', 'required', 'integer'] : ['exclude'],
            'branch_id' => $this->isMethod('POST') ? ['bail', 'required', 'integer'] : ['exclude'],
            'day_of_week' => ['bail', $presence, 'required', 'integer', 'between:1,7'],
            'start_time' => ['bail', $presence, 'required', 'date_format:H:i'],
            'end_time' => ['bail', $presence, 'required', 'date_format:H:i'],
            'session_duration_minutes' => ['bail', $presence, 'required', 'integer', 'min:1', 'max:65535'],
            'default_capacity' => ['bail', $presence, 'required', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'required', 'boolean'],
            // D-648: wajib-tidaknya dinilai Action dari baris dokter yang terkunci; di sini hanya bentuknya.
            'late_after_minutes' => $this->isMethod('POST') ? ['bail', 'nullable', 'integer', 'min:1', 'max:65535'] : ['exclude'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $schedule = $this->route('practiceSchedule');
            if (! $schedule instanceof PracticeSchedule) {
                Gate::authorize('create', [PracticeSchedule::class, Doctor::query()->findOrFail($this->integer('doctor_id')), Branch::query()->findOrFail($this->integer('branch_id'))]);
            }

            $start = $this->input('start_time', $schedule instanceof PracticeSchedule ? substr($schedule->start_time, 0, 5) : null);
            $end = $this->input('end_time', $schedule instanceof PracticeSchedule ? substr($schedule->end_time, 0, 5) : null);
            if ($end <= $start) {
                $validator->errors()->add('end_time', trans('schedules.end_time_after_start'));
            }

            // Kuota harus dalam batas maksimal cabang; nilai yang sama dengan tersimpan tetap diterima [D-626].
            if ($this->has('default_capacity')) {
                $error = BranchSessionQuotas::capacityError(
                    $schedule instanceof PracticeSchedule ? $schedule->branch_id : $this->integer('branch_id'),
                    $this->integer('default_capacity'),
                    $schedule instanceof PracticeSchedule ? $schedule->default_capacity : null,
                );
                if ($error !== null) {
                    $validator->errors()->add('default_capacity', $error);
                }
            }
        }];
    }
}
