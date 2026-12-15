<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ListAuditRetention;
use App\Enums\SystemSettingKey;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditRetentionResource;
use App\Http\Resources\BranchSessionQuotaResource;
use App\Http\Resources\HelpContactResource;
use App\Models\Branch;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\BranchSessionQuotas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingController extends Controller
{
    /**
     * Superadmin: kuota semua cabang beserta bawaannya, masa simpan, dan Kontak bantuan. Admin cabang: hanya kuota cabangnya; bawaan
     * kuota dan data seksi lain tidak dikirim [D-625].
     */
    public function index(Request $request, ListAuditRetention $listAuditRetention): Response
    {
        Gate::authorize('viewAny', SystemSetting::class);

        $isSuperadmin = Gate::allows('update', SystemSetting::class);
        /** @var User $user */
        $user = $request->user();
        $branches = Branch::query()->with('sessionQuota.updatedBy')->orderBy('name')->orderBy('id');
        if (! $isSuperadmin) {
            $branches->whereIn('id', $user->adminBranches->modelKeys());
        }

        return Inertia::render('admin/settings', [
            'sessionQuotas' => BranchSessionQuotaResource::collection($branches->get())->resolve($request),
            'canApplyToAll' => Gate::allows('updateAllSessionQuotas', SystemSetting::class),
            ...($isSuperadmin ? [
                'quotaDefaults' => BranchSessionQuotas::defaults(),
                'auditRetention' => AuditRetentionResource::collection($listAuditRetention->handle())->resolve($request),
                'helpContact' => (new HelpContactResource(SystemSetting::query()
                    ->whereIn('key', [SystemSettingKey::HelpContactPhone->value, SystemSettingKey::HelpContactHours->value])
                    ->get()->keyBy('key')))->resolve($request),
            ] : []),
        ]);
    }
}
