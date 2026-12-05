<?php

namespace App\Http\Controllers\Polling;

use App\Http\Controllers\Controller;
use App\Models\AppointmentSession;
use App\Support\StaffQueueData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffQueueController extends Controller
{
    public function show(Request $request, AppointmentSession $session, StaffQueueData $queueData): JsonResponse
    {
        // D-156: scope dan opsi halaman diperiksa sebelum evaluasi Terlambat yang dapat menulis data.
        $selectedSession = $queueData->optionSessions($request->user())->whereKey($session->id)->firstOrFail();

        return response()->json($queueData->buildProps($request, $selectedSession));
    }
}
