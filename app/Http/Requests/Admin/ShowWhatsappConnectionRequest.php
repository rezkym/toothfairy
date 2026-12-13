<?php

namespace App\Http\Requests\Admin;

/** Halaman status WhatsApp: role Superadmin dan izin `whatsapp.manage` [D-439, D-577, D-578]. */
class ShowWhatsappConnectionRequest extends PagedSearchListRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('superadmin') === true && $this->user()->can('whatsapp.manage');
    }
}
