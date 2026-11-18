<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ListAuditLogs;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexAuditLogRequest;
use App\Http\Resources\AuditLogResource;
use App\Support\Audit\AuditLogViewerScope;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(IndexAuditLogRequest $request, ListAuditLogs $listAuditLogs): Response
    {
        $filters = [
            'log_name' => $request->validated('log_name'), 'causer' => $request->validated('causer'),
            'date_from' => $request->validated('date_from'), 'date_to' => $request->validated('date_to'),
        ];
        $viewer = $request->user();
        $scope = AuditLogViewerScope::for($viewer);
        $logs = $listAuditLogs->handle($filters, $viewer);

        return Inertia::render('admin/audit-log', [
            'logs' => AuditLogResource::collection($logs->getCollection())->resolve($request),
            'filters' => $filters,
            'pagination' => [
                'current_page' => $logs->currentPage(), 'last_page' => $logs->lastPage(), 'per_page' => $logs->perPage(),
                'total' => $logs->total(), 'from' => $logs->firstItem(), 'to' => $logs->lastItem(),
            ],
            'options' => [
                'log_names' => collect(trans('audit-log.logs'))->only($request->allowedLogNames())
                    ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                    ->sortBy('label')->values()->all(),
            ],
            'scope' => $scope->kind(),
            'practice_roles' => $scope->practiceRoles(),
            'can_view_medical_logs' => $scope->canViewMedicalLogs(),
            // Dipertahankan sementara untuk Vitest lama; dihapus di MT-T11.8-02.
            'scoped_to_branches' => $scope->includesBranches(),
            'property_labels' => trans('audit-log.properties'),
        ]);
    }
}
