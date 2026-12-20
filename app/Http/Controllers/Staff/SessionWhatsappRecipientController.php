<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Appointments\CancelSessionAppointments;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SessionWhatsappRecipientPreviewRequest;
use App\Http\Resources\WhatsappRecipientPreviewResource;
use App\Models\AppointmentSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** D-853: pop-up Kirim WhatsApp pada ubah jam dan batal sesi memuat penerima pesan. Route dijaga `can:update,session` (403 tanpa izin, 404 di luar lingkup). */
class SessionWhatsappRecipientController extends Controller
{
    public function index(SessionWhatsappRecipientPreviewRequest $request, AppointmentSession $session): JsonResponse
    {
        $appointments = $session->appointments()->with('patient.accountUser')->orderBy('id')
            ->when($request->isCancel(),
                fn (Builder $query) => $query->whereIn('status', CancelSessionAppointments::CANCELLED_STATUSES),
                fn (Builder $query) => $query->consumingCapacity())
            ->get();

        return response()->json([
            'recipients' => WhatsappRecipientPreviewResource::collection($appointments)->resolve($request),
            'not_found_count' => 0,
        ]);
    }
}
