<?php

namespace App\Actions\Reports;

use App\Exports\OperationalReportExport;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use App\Support\ClinicClock;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Membuat isi berkas ekspor laporan operasional (PDF/XLSX/CSV, sinkron [DL-19]) dari Action laporan yang sama dengan layar dan mencatatnya
 * di activitylog `reports` [REPORT-10, D-211]. Berkas dibuat lebih dulu; log ditulis dalam transaksi sebelum isi dikembalikan: gagal log =
 * tidak ada berkas dan tidak ada log tersisa; gagal render = tidak ada log palsu (pola PrintVisitSummary).
 *
 * @phpstan-import-type ReportFilters from BuildOperationalReport
 */
class ExportOperationalReport
{
    public const FORMATS = ['pdf', 'xlsx', 'csv'];

    public function __construct(private readonly BuildOperationalReport $buildOperationalReport) {}

    /**
     * @param  ReportFilters  $filters  nilai tervalidasi (ReportIndexRequest::filters()), scope sudah diperiksa pemanggil
     * @param  'pdf'|'xlsx'|'csv'  $format
     * @return string isi berkas
     */
    public function handle(array $filters, string $format, User $actor): string
    {
        Gate::forUser($actor)->authorize('reports.export');
        $report = $this->buildOperationalReport->handle($filters, $actor);
        $createdAt = ClinicClock::toBranchTimezone(CarbonImmutable::now('UTC'), $report['timezone'])->translatedFormat('l, j F Y H.i T');
        $export = new OperationalReportExport(
            $report,
            $filters['branch_id'] === null ? null : Branch::query()->whereKey($filters['branch_id'])->value('name'),
            $filters['doctor_id'] === null ? null : Doctor::query()->whereKey($filters['doctor_id'])->value('display_name'),
            $actor->name,
            $createdAt,
        );
        $content = match ($format) {
            'pdf' => Pdf::loadView('pdf.operational-report', ['sections' => $export->sections(), 'created_by' => $actor->name, 'created_at' => $createdAt])
                ->setPaper('a4')->output(),
            'xlsx' => Excel::raw($export, ExcelFormat::XLSX),
            'csv' => Excel::raw($export, ExcelFormat::CSV),
        };

        DB::transaction(function () use ($actor, $filters, $format, $report): void {
            activity('reports')->causedBy($actor)->withProperties([
                'filters' => $filters, 'format' => $format, 'includes_treatments' => $report['can_view_treatments'],
            ])->log('export_operational_report');
        });

        return $content;
    }
}
