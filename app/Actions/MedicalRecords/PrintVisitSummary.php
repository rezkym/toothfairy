<?php

namespace App\Actions\MedicalRecords;

use App\Models\User;
use App\Models\Visit;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

/**
 * Membuat PDF ringkasan kunjungan + odontogram [ODONTO-09, D-193] dan mencatat cetaknya [domains/10-reports-audit/spec-audit-aksi.md §4.3, D-28]. PDF dibuat lebih dulu; lalu log
 * ditulis (log baca lintas dokter ACCESS-12 bila pencetak dokter lain, lalu `print_visit_summary`) dalam satu transaksi. Gagal log =
 * tidak ada PDF yang keluar dan tidak ada log tersisa; gagal render = tidak ada log palsu [D-191 (c)].
 */
class PrintVisitSummary
{
    public function __construct(private readonly LogCrossDoctorHistoryRead $logCrossDoctorHistoryRead) {}

    /**
     * @param  array<string, mixed>  $summary  hasil `StaffVisitSummaryResource` untuk pencetak yang sama
     * @return string isi berkas PDF
     */
    public function handle(Visit $visit, User $printer, array $summary): string
    {
        $pdf = Pdf::loadView('pdf.visit-summary', ['summary' => $summary])->setPaper('a4')->output();

        DB::transaction(function () use ($visit, $printer): void {
            // Cetak membawa keluar isi kunjungan dokter lain; `latest` kosong karena odontogram cetak hanya milik kunjungan ini.
            $this->logCrossDoctorHistoryRead->handle($printer, $visit, collect());

            activity('medical-records')->causedBy($printer)->performedOn($visit)
                ->withProperties(['patient_id' => $visit->patient_id])->log('print_visit_summary');
        });

        return $pdf;
    }
}
