<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ApplySessionQuotaToAllBranches;
use App\Actions\Admin\UpdateBranchSessionQuota;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAllBranchSessionQuotasRequest;
use App\Http\Requests\Admin\UpdateBranchSessionQuotaRequest;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** Kuota awal dan batas maksimal sesi per cabang di Pengaturan sistem [D-623, D-625]. */
class BranchSessionQuotaController extends Controller
{
    public function update(UpdateBranchSessionQuotaRequest $request, Branch $branch, UpdateBranchSessionQuota $updateQuota): RedirectResponse
    {
        $updateQuota->handle($branch, $request->quota(), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('system-settings.session_quota_saved', ['name' => $branch->name])]);

        return to_route('admin.settings.index');
    }

    public function updateAll(UpdateAllBranchSessionQuotasRequest $request, ApplySessionQuotaToAllBranches $applyToAll): RedirectResponse
    {
        $applyToAll->handle($request->quota(), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('system-settings.session_quota_all_saved')]);

        return to_route('admin.settings.index');
    }
}
