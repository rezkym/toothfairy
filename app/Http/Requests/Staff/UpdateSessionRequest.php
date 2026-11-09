<?php

namespace App\Http\Requests\Staff;

use App\Enums\SessionState;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('update', $this->route('session'))->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'date' => ['bail', 'sometimes', 'required', 'date_format:Y-m-d'],
            'start_time' => ['bail', 'sometimes', 'required', 'date_format:H:i'],
            'end_time' => ['bail', 'sometimes', 'required', 'date_format:H:i'],
            'capacity' => ['bail', 'sometimes', 'required', 'integer', 'min:1', 'max:65535'],
            'state' => ['sometimes', 'required', Rule::enum(SessionState::class)],
        ];
    }
}
