<?php

namespace App\Http\Requests\Staff;

use App\Support\WhatsappSendChoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CancelAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('cancelForStaff', $this->route('appointment'))->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['cancellation_reason' => ['required', 'string', 'max:255'], ...WhatsappSendChoice::singleRules()];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return WhatsappSendChoice::messages();
    }
}
