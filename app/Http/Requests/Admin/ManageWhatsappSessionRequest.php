<?php

namespace App\Http\Requests\Admin;

use App\Models\Branch;
use Illuminate\Support\Facades\Gate;

/**
 * Aksi atas satu sesi WhatsApp (QR, sambung ulang, hubungkan, hapus) [D-880, D-881]. Rute `main/*` memeriksa hak nomor utama (hanya
 * Superadmin, selain itu 403); rute `branches/{branch}/*` memeriksa hak cabang itu (cabang lain 404). Penolakan tetap 403 atau 404
 * karena `Gate::authorize` melempar penolakan Policy dengan status aslinya. Satu kelas untuk semua rute sesi karena aturan haknya sama; kueri `q` dan
 * `page` dipakai halaman QR, yang merender halaman status yang sama.
 */
class ManageWhatsappSessionRequest extends PagedSearchListRequest
{
    public function authorize(): bool
    {
        $branch = $this->branch();

        $branch === null ? Gate::authorize('manage-whatsapp-main') : Gate::authorize('manage-whatsapp-branch', $branch);

        return true;
    }

    /** Cabang pada rute; null untuk rute nomor utama. */
    public function branch(): ?Branch
    {
        $branch = $this->route('branch');

        return $branch instanceof Branch ? $branch : null;
    }
}
