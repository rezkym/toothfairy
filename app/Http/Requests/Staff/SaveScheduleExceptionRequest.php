<?php

namespace App\Http\Requests\Staff;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\ScheduleException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveScheduleExceptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $exception = $this->route('scheduleException');

        return $exception instanceof ScheduleException
            ? Gate::authorize('update', $exception)->allowed()
            : Gate::authorize('viewAny', ScheduleException::class)->allowed();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $exception = $this->route('scheduleException');
        $doctorId = $exception instanceof ScheduleException ? $exception->doctor_id : $this->integer('doctor_id');
        $branchId = $exception instanceof ScheduleException ? $exception->branch_id : $this->integer('branch_id');
        $unique = Rule::unique('schedule_exceptions', 'date')->where('doctor_id', $doctorId)->where('branch_id', $branchId);
        if ($exception instanceof ScheduleException) {
            $unique->ignore($exception);
        }

        return [
            'doctor_id' => $this->isMethod('POST') ? ['bail', 'required', 'integer'] : ['exclude'],
            'branch_id' => $this->isMethod('POST') ? ['bail', 'required', 'integer'] : ['exclude'],
            'date' => ['bail', $this->isMethod('POST') ? 'required' : 'sometimes', 'required', 'date_format:Y-m-d', $unique],
            'reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['doctor_id', 'branch_id']) || $this->route('scheduleException') instanceof ScheduleException) {
                return;
            }

            Gate::authorize('create', [ScheduleException::class, Doctor::query()->findOrFail($this->integer('doctor_id')), Branch::query()->findOrFail($this->integer('branch_id'))]);
        }];
    }
}
