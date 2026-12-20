<?php

namespace App\Http\Requests\Admin;

use App\Models\AppointmentWhatsappMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ManageWhatsappMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var AppointmentWhatsappMessage $message */
        $message = $this->route('message');
        $message->loadMissing('session.branch');
        Gate::authorize('manage-whatsapp-branch', $message->session->branch);

        return true;
    }
}
