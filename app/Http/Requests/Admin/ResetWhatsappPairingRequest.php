<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** "Paksa pairing ulang" WhatsApp: role Superadmin dan izin `whatsapp.manage` [D-439, D-577, D-578]. */
class ResetWhatsappPairingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('superadmin') === true && $this->user()->can('whatsapp.manage');
    }

    /** @return array<string, never> */
    public function rules(): array
    {
        return [];
    }
}
