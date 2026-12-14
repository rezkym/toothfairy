<?php

namespace App\Http\Requests\Admin;

use Illuminate\Support\Facades\Gate;

/** Halaman status WhatsApp: ability `manage-whatsapp` (role Superadmin dan izin `whatsapp.manage`) [D-439, D-583]. */
class ShowWhatsappConnectionRequest extends PagedSearchListRequest
{
    public function authorize(): bool
    {
        return Gate::inspect('manage-whatsapp')->allowed();
    }
}
