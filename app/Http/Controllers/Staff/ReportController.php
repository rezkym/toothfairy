<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Reports\BuildOperationalReport;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ReportIndexRequest;
use App\Http\Resources\BranchOptionResource;
use App\Http\Resources\EnumOptionResource;
use App\Http\Resources\OperationalReportResource;
use App\Http\Resources\ReportDoctorOptionResource;
use App\Http\Resources\ReportFiltersResource;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(ReportIndexRequest $request, BuildOperationalReport $buildOperationalReport): Response
    {
        $report = $buildOperationalReport->handle($request->filters(), $request->user());

        return Inertia::render('staff/reports/index', [
            'filters' => ReportFiltersResource::make($report['filters'])->resolve($request),
            'report' => OperationalReportResource::make($report)->resolve($request),
            'options' => $this->options($request, $request->user()),
        ]);
    }

    /** @return array<string, mixed> */
    private function options(ReportIndexRequest $request, User $user): array
    {
        $branches = Branch::query()->orderBy('name')->orderBy('id');
        $doctors = Doctor::query()->orderBy('display_name')->orderBy('id');
        if (! $user->hasRole('superadmin')) {
            $practices = DoctorBranch::query()->operableBy($user, 'reports.view');
            $branches->whereIn('id', (clone $practices)->select('doctor_branches.branch_id'));
            $doctors->whereIn('id', $practices->select('doctor_branches.doctor_id'));
        }

        return [
            'branches' => BranchOptionResource::collection($branches->get())->resolve($request),
            'doctors' => ReportDoctorOptionResource::collection($doctors->get())->resolve($request),
            'statuses' => EnumOptionResource::collection(AppointmentStatus::cases())->resolve($request),
            'sources' => EnumOptionResource::collection(AppointmentSource::cases())->resolve($request),
        ];
    }
}
