<?php

namespace App\Http\Requests\Staff;

use App\Actions\Queue\ReorderQueue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ReorderQueueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('reorder', $this->route('session'))->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'ordered_appointment_ids' => ['bail', 'required', 'array', 'list', 'min:'.ReorderQueue::MIN_APPOINTMENTS],
            'ordered_appointment_ids.*' => ['bail', 'required', 'integer', 'distinct'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'ordered_appointment_ids' => trans('queue.order_attribute'),
            'ordered_appointment_ids.*' => trans('queue.appointment_attribute'),
        ];
    }

    /** @return list<int> */
    public function orderedAppointmentIds(): array
    {
        return array_values(array_map(fn ($id): int => (int) $id, $this->validated('ordered_appointment_ids')));
    }
}
