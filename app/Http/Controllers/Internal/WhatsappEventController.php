<?php

namespace App\Http\Controllers\Internal;

use App\Actions\Whatsapp\RecordWhatsappFinalResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\StoreWhatsappEventRequest;
use Illuminate\Http\Response;

/** Penerima laporan hasil akhir pesan dari service WhatsApp (domains/12-whatsapp-service/backend.md §1, spec.md §4.14). */
class WhatsappEventController extends Controller
{
    public function store(StoreWhatsappEventRequest $request, RecordWhatsappFinalResult $recordWhatsappFinalResult): Response
    {
        $recordWhatsappFinalResult->handle($request->report());

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
