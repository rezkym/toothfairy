<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Reports\BuildOperationalReport;
use App\Actions\Reports\ExportOperationalReport;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ReportExportRequest;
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
use Illuminate\Http\Response as FileResponse;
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

    /** Unduh PDF/XLSX/CSV dengan filter dan angka yang sama dengan halaman; izin `reports.export`, tercatat di log `reports` [REPORT-06/10, D-211]. */
    public function export(ReportExportRequest $request, ExportOperationalReport $exportOperationalReport): FileResponse
    {
        $filters = $request->filters();
        $format = $request->exportFormat();
        $content = $exportOperationalReport->handle($filters, $format, $request->user());

        $response = new FileResponse($content, 200, [
            'Content-Type' => match ($format) {
                'pdf' => 'application/pdf',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'csv' => 'text/csv; charset=UTF-8',
            },
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
        // Tanpa nama dokter/cabang/pasien: hanya rentang tanggal terpakai.
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition('attachment', 'laporan-operasional-'.$filters['date_from'].'-'.$filters['date_to'].'.'.$format));

        return $response;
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
