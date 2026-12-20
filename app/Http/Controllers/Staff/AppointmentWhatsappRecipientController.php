<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\WhatsappRecipientPreviewRequest;
use App\Http\Resources\WhatsappRecipientPreviewResource;
use App\Models\Appointment;
use Illuminate\Http\JsonResponse;

/** D-853: pop-up Kirim WhatsApp memuat nama dan nomor tujuan sebelum petugas menyimpan aksi pendaftaran. */
class AppointmentWhatsappRecipientController extends Controller
{
    public function index(WhatsappRecipientPreviewRequest $request): JsonResponse
    {
        $ids = $request->ids();
        $appointments = Appointment::query()->operableBy($request->user(), $request->permission())->whereIn('id', $ids)
            ->with('patient.accountUser')->orderBy('id')->get();

        // Id yang tidak ada dan yang di luar lingkup dihitung bersama, supaya keberadaan baris tidak bocor.
        return response()->json([
            'recipients' => WhatsappRecipientPreviewResource::collection($appointments)->resolve($request),
            'not_found_count' => count($ids) - $appointments->count(),
        ]);
    }
}
