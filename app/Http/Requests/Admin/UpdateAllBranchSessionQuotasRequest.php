<?php

namespace App\Http\Requests\Admin;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Gate;

/** "Terapkan ke semua cabang": hanya Superadmin [D-625]. */
class UpdateAllBranchSessionQuotasRequest extends SessionQuotaRequest
{
    public function authorize(): bool
    {
        return Gate::allows('updateAllSessionQuotas', SystemSetting::class);
    }
}
