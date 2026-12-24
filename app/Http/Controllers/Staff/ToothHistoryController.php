<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalRecords\LogCrossDoctorHistoryRead;
use App\Actions\MedicalRecords\LogSuperadminMedicalRead;
use App\Enums\MedicalReadSource;
use App\Http\Controllers\Controller;
use App\Http\Resources\ToothHistoryVisitResource;
use App\Models\Visit;
use App\Support\ToothHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ToothHistoryController extends Controller
{
    /**
     * Riwayat satu gigi pasien kunjungan ini (domains/07-odontogram/spec.md §4.12, ACCESS-12). Izin `view` kunjungan dipasang di
     * route; pembacaan dicatat sebelum jawaban dikirim, sehingga gagal mencatat menggagalkan permintaan.
     */
    public function show(Request $request, Visit $visit, string $tooth, LogSuperadminMedicalRead $logSuperadminMedicalRead,
        LogCrossDoctorHistoryRead $logCrossDoctorHistoryRead): JsonResponse
    {
        $before = $request->validate(['before' => ['sometimes', 'integer', 'min:1']])['before'] ?? null;
        $history = ToothHistory::forVisit($visit, (int) $tooth, $request->user(), $before === null ? null : (int) $before);
        $sent = collect($history['rows'])->pluck('visit');

        $logSuperadminMedicalRead->handle($request->user(), MedicalReadSource::ToothHistory, $visit, $visit->patient_id, $sent->pluck('id')->all());
        $logCrossDoctorHistoryRead->forToothHistory($request->user(), $visit, $sent->pluck('doctor_id')->all());

        return response()->json([
            'tooth_number' => (int) $tooth,
            'visits' => array_map(fn (array $row): array => (new ToothHistoryVisitResource($row['visit'], $row['visit']->is($visit), $row['unchanged']))
                ->resolve($request), $history['rows']),
            'next_before' => $history['next_before'],
        ], 200, ['Cache-Control' => 'private, no-store']);
    }
}
