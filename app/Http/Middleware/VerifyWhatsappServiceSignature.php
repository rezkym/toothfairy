<?php

namespace App\Http\Middleware;

use App\Support\WhatsappSignature;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memeriksa tanda tangan laporan service WhatsApp (domains/12-whatsapp-service/backend.md §1, 04-security-privacy.md §Service WhatsApp):
 * `X-Timestamp` selisih paling banyak 300 detik dari waktu aplikasi dan `X-Signature` = HMAC atas waktu, metode, jalur mentah (termasuk query), dan
 * isi mentah. Semua penolakan memakai satu jawaban agar penyebab tidak bocor; dicek sebelum isi divalidasi.
 */
class VerifyWhatsappServiceSignature
{
    private const int MAX_SKEW_SECONDS = 300;

    private const string TIMESTAMP_FORMAT = '/^\d{1,15}$/D';

    public function handle(Request $request, Closure $next): Response
    {
        return $this->isValid($request) ? $next($request) : $this->rejected();
    }

    private function isValid(Request $request): bool
    {
        $secret = config('services.whatsapp.secret');
        $timestamp = $request->header('X-Timestamp');
        $signature = $request->header('X-Signature');

        if (! is_string($secret) || $secret === '' || ! is_string($timestamp) || ! is_string($signature) || preg_match(self::TIMESTAMP_FORMAT, $timestamp) !== 1) {
            return false;
        }

        if (abs(now()->getTimestamp() - (int) $timestamp) > self::MAX_SKEW_SECONDS) {
            return false;
        }

        $expected = WhatsappSignature::compute(
            $secret,
            $timestamp,
            $request->getRealMethod(),
            $request->server->getString('REQUEST_URI'),
            $request->getContent(),
        );

        return hash_equals($expected, $signature);
    }

    private function rejected(): JsonResponse
    {
        return response()->json(['error_code' => 'invalid_signature'], 401);
    }
}
