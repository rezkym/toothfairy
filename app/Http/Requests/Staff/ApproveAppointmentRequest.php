<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ApproveAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('approve', $this->route('appointment'))->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [];
    }
}
