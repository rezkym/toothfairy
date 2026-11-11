<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CallNextAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('callNext', $this->route('session'))->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [];
    }
}
