<?php

namespace App\Http\Requests\Admin;

use Illuminate\Support\Facades\Gate;

/** Halaman status WhatsApp: Superadmin (role dan izin `whatsapp.manage`) atau Admin cabang untuk cabangnya [D-439, D-583, D-880]. */
class ShowWhatsappConnectionRequest extends PagedSearchListRequest
{
    public function authorize(): bool
    {
        Gate::authorize('view-whatsapp');

        return true;
    }
}
