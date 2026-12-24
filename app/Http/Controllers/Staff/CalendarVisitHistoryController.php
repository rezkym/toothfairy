<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalRecords\LogSuperadminMedicalRead;
use App\Enums\MedicalReadSource;
use App\Http\Controllers\Controller;
use App\Http\Resources\CalendarVisitHistoryResource;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CalendarVisitHistoryController extends Controller
{
    /** Jumlah kunjungan terbaru yang dikirim (D-311 (3)); `total` memuat seluruhnya. */
    private const LIMIT = 10;

    /**
     * Riwayat kunjungan pasien untuk panel ketiga kalender (D-311 (3), MED-11, ACCESS-12): kunjungan pasien pendaftaran ini
     * yang boleh dibaca petugas (`clinicallyViewableBy`), tanpa kunjungan pendaftaran ini, terbaru dulu. Izin `viewForStaff` dan
     * `medical-records.view` dipasang di route.
     */
    public function index(Request $request, Appointment $appointment, LogSuperadminMedicalRead $logSuperadminMedicalRead): JsonResponse
    {
        $visits = Visit::query()->clinicallyViewableBy($request->user())
            ->where('patient_id', $appointment->patient_id)->where('appointment_id', '!=', $appointment->id);
        $latest = (clone $visits)->with(['doctor', 'branch'])->orderByDesc('started_at')->orderByDesc('id')->limit(self::LIMIT)->get();
        $records = MedicalRecord::query()->whereIn('visit_id', $latest->modelKeys())->with('currentTreatments')->get()->keyBy('visit_id');
        $logSuperadminMedicalRead->handle($request->user(), MedicalReadSource::CalendarHistory, $appointment->patient, $appointment->patient_id,
            $latest->map(fn (Visit $visit): int => $visit->id)->all());

        return response()->json([
            'visits' => $latest->map(fn (Visit $visit): array => (new CalendarVisitHistoryResource($visit, $records->get($visit->id)))->resolve($request))->all(),
            'total' => $visits->count(),
        ]);
    }
}
