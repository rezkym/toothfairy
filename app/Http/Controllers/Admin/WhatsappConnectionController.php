<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ResetWhatsappPairing;
use App\Enums\WhatsappConnectionState;
use App\Http\Controllers\Controller;
use App\Http\Resources\WhatsappDeliveryAttemptResource;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class WhatsappConnectionController extends Controller
{
    private const int DELIVERY_LIMIT = 10;

    /**
     * Status koneksi + QR pairing + pengiriman terakhir [D-202]. Read-only; service dihubungi setiap halaman dibuka
     * (tanpa cache). `no-store` karena QR adalah kredensial pairing akun WhatsApp klinik.
     */
    public function show(Request $request, WhatsappServiceClient $whatsappServiceClient): Response
    {
        $connection = null;
        $qr = null;
        $serviceError = null;

        try {
            $state = $whatsappServiceClient->health();
            $connection = ['state' => $state->value, 'label' => $state->label()];

            if ($state === WhatsappConnectionState::NeedsPairing) {
                $qr = $whatsappServiceClient->pairingQr();
            }
        } catch (WhatsappServiceUnavailable $unavailable) {
            $serviceError = ['code' => $unavailable->errorCode, 'message' => $unavailable->getMessage()];
        }

        $deliveries = WhatsappDeliveryAttempt::query()
            ->with('otpChallenge:id,phone')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::DELIVERY_LIMIT)
            ->get();

        $response = Inertia::render('admin/whatsapp', [
            'connection' => $connection,
            'qr' => $qr,
            'serviceError' => $serviceError,
            'checkedAt' => now()->toISOString(),
            'deliveries' => WhatsappDeliveryAttemptResource::collection($deliveries)->resolve($request),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * "Paksa pairing ulang" [D-202]: service memutus sesi lama dan menyiapkan QR baru. Hasil aksi = toast; masalah
     * layanan selanjutnya tampil in-place lewat `serviceError` pada halaman status.
     */
    public function resetPairing(Request $request, ResetWhatsappPairing $resetWhatsappPairing): RedirectResponse
    {
        try {
            $deviceUnlinked = $resetWhatsappPairing->handle($request->user());
        } catch (WhatsappServiceUnavailable) {
            Inertia::flash('toast', ['type' => 'error', 'message' => trans('whatsapp.pairing_reset_failed')]);

            return to_route('admin.whatsapp.show');
        }

        Inertia::flash('toast', $deviceUnlinked
            ? ['type' => 'success', 'message' => trans('whatsapp.pairing_reset_started')]
            : ['type' => 'warning', 'message' => trans('whatsapp.pairing_reset_device_not_unlinked')]);

        return to_route('admin.whatsapp.show');
    }
}
