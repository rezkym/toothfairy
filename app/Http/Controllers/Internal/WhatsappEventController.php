<?php

namespace App\Http\Controllers\Internal;

use App\Actions\Whatsapp\CheckWhatsappMessage;
use App\Actions\Whatsapp\RecordWhatsappFinalResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\StoreWhatsappCheckRequest;
use App\Http\Requests\Internal\StoreWhatsappEventRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Penerima peristiwa dari service WhatsApp pada satu rute (domains/12-whatsapp-service/backend.md §1): `message.final` (laporan hasil akhir, dijawab 204, domains/12-whatsapp-service/spec.md §4.14)
 * dan `message.check` (pertanyaan "boleh kirim?" tepat sebelum kirim, dijawab 200, domains/12-whatsapp-service/spec.md §4.20). Bentuk dipilih dari `event`; peristiwa lain ditolak 422 oleh
 * `StoreWhatsappEventRequest`.
 */
class WhatsappEventController extends Controller
{
    public function store(Request $request, RecordWhatsappFinalResult $recordWhatsappFinalResult, CheckWhatsappMessage $checkWhatsappMessage): Response|JsonResponse
    {
        if ($request->input('event') === StoreWhatsappCheckRequest::EVENT) {
            $question = app(StoreWhatsappCheckRequest::class);
            $reason = $checkWhatsappMessage->handle($question->string('request_id')->toString(), $question->string('phone')->toString());

            return response()->json($reason === null ? ['send' => true] : ['send' => false, 'reason' => $reason->value])->header('Cache-Control', 'no-store');
        }

        $recordWhatsappFinalResult->handle(app(StoreWhatsappEventRequest::class)->report());

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
