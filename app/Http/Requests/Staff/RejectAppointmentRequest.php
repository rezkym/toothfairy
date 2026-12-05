<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RejectAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('reject', $this->route('appointment'))->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['rejection_reason' => ['required', 'string', 'max:255']];
    }
}
