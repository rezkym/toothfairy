<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalRecords\PrintVisitSummary;
use App\Http\Controllers\Controller;
use App\Http\Resources\StaffVisitSummaryResource;
use App\Models\Visit;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Cetak PDF ringkasan kunjungan + odontogram, internal [ODONTO-09, D-193]; izin lewat Policy `view` di route (sama dengan halaman kunjungan). */
class VisitSummaryPdfController extends Controller
{
    public function __invoke(Request $request, Visit $visit, PrintVisitSummary $printVisitSummary): Response
    {
        $visit->load(['patient', 'doctor', 'branch']);
        $summary = (new StaffVisitSummaryResource($visit))->resolve($request);
        $pdf = $printVisitSummary->handle($visit, $request->user(), $summary);

        $response = new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition('inline', $this->fileName($visit)));

        return $response;
    }

    /** Tanpa nama pasien: No. RM + tanggal kunjungan di zona cabang. */
    private function fileName(Visit $visit): string
    {
        $date = ClinicClock::toBranchTimezone(CarbonImmutable::instance($visit->started_at), $visit->branch->timezone)->toDateString();

        return 'ringkasan-kunjungan-'.$visit->patient->medical_record_number.'-'.$date.'.pdf';
    }
}
