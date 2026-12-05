<?php

namespace App\Http\Requests\Staff;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreManualSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAny', AppointmentSession::class)->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'doctor_id' => ['bail', 'required', 'integer'],
            'branch_id' => ['bail', 'required', 'integer'],
            'date' => ['bail', 'required', 'date_format:Y-m-d'],
            'start_time' => ['bail', 'required', 'date_format:H:i'],
            'end_time' => ['bail', 'required', 'date_format:H:i'],
            'capacity' => ['bail', 'required', 'integer', 'min:1', 'max:65535'],
            'state' => ['sometimes', 'required', Rule::enum(SessionState::class)],
        ];
    }
}
