<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\UpdateAuditRetention;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAuditRetentionRequest;
use App\Support\Audit\AuditRetention;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class AuditRetentionController extends Controller
{
    public function update(UpdateAuditRetentionRequest $request, UpdateAuditRetention $updateAuditRetention): RedirectResponse
    {
        $logName = $request->validated('log_name');
        $updateAuditRetention->handle($logName, $request->years(), $request->boolean('confirm_shorten'), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('system-settings.audit_retention_saved', ['group' => AuditRetention::rowLabel($logName)])]);

        return to_route('admin.settings.index');
    }
}
