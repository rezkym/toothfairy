<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ListAuditRetention;
use App\Actions\Admin\UpdateSystemSetting;
use App\Enums\SystemSettingKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSystemSettingRequest;
use App\Http\Resources\AuditRetentionResource;
use App\Http\Resources\HelpContactResource;
use App\Http\Resources\SystemSettingResource;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingController extends Controller
{
    public function index(Request $request, ListAuditRetention $listAuditRetention): Response
    {
        Gate::authorize('viewAny', SystemSetting::class);

        return Inertia::render('admin/settings', [
            'systemSettings' => (new SystemSettingResource(SystemSetting::query()
                ->findOrFail(SystemSettingKey::DefaultSessionCapacity->value)))->resolve($request),
            'auditRetention' => AuditRetentionResource::collection($listAuditRetention->handle())->resolve($request),
            'helpContact' => (new HelpContactResource(SystemSetting::query()
                ->whereIn('key', [SystemSettingKey::HelpContactPhone->value, SystemSettingKey::HelpContactHours->value])
                ->get()->keyBy('key')))->resolve($request),
        ]);
    }

    public function update(UpdateSystemSettingRequest $request, UpdateSystemSetting $updateSystemSetting): RedirectResponse
    {
        $updateSystemSetting->handle(
            SystemSettingKey::from($request->validated('key')),
            (int) $request->validated('value'),
            $request->user(),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('system-settings.saved')]);

        return to_route('admin.settings.index');
    }
}
