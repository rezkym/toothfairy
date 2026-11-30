<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use Illuminate\Http\JsonResponse;

class CalendarVisitHistoryController extends Controller
{
    /** Riwayat kunjungan pasien untuk panel ketiga (D-311 (3)); izin `viewForStaff` dan `medical-records.view` dipasang di route. */
    public function index(Appointment $appointment): JsonResponse
    {
        return response()->json(['visits' => [], 'total' => 0]);
    }
}
