<?php

namespace App\Http\Requests\Admin;

use App\Models\SystemSetting;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/** Kuota satu cabang: Superadmin semua cabang, Admin cabang hanya cabangnya (cabang lain 404) [D-625]. */
class UpdateBranchSessionQuotaRequest extends SessionQuotaRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('updateSessionQuota', [SystemSetting::class, $this->route('branch')]);
    }
}
