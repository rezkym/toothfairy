<?php

namespace App\Http\Requests\Staff;

use App\Support\WhatsappSendChoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class MarkAppointmentNoShowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('markNoShow', $this->route('appointment'))->allowed();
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
