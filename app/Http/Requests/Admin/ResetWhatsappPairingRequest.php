<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** "Paksa pairing ulang" WhatsApp: ability `manage-whatsapp` (role Superadmin dan izin `whatsapp.manage`) [D-439, D-583]. */
class ResetWhatsappPairingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::inspect('manage-whatsapp')->allowed();
    }

    /** @return array<string, never> */
    public function rules(): array
    {
        return [];
    }
}
