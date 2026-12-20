<?php

namespace App\Http\Requests\Staff;

use App\Support\WhatsappSendChoice;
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
        return WhatsappSendChoice::singleRules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return WhatsappSendChoice::messages();
    }
}
