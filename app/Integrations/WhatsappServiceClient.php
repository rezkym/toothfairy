<?php

namespace App\Integrations;

use App\Enums\WhatsappConnectionState;
use App\Enums\WhatsappDeliveryState;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Klien HTTP ke whatsapp-service (domains/12-whatsapp-service/backend.md §3, D-198). Setiap request ditandatangani
 * HMAC-SHA256(secret, timestamp + "." + rawBody); body dikirim persis string yang ditandatangani.
 * Tidak menulis log dan tidak mengulang request: retry adalah urusan Job.
 */
final class WhatsappServiceClient
{
    private const string QR_PREFIX = 'data:image/png;base64,';

    private const string RESET_FAILED_CODE = 'reset_failed';

    /** Nomor tersimpan domains/01-auth-account/spec.md §6 / D-196 (`PhoneNumber::NORMALIZED_PATTERN`). */
    private const string PHONE_FORMAT = '/^62\d{8,13}$/';

    private const string ERROR_CODE_FORMAT = '/^[a-z_]{1,50}$/';

    /** Status error yang tertulis di domains/12-whatsapp-service/backend.md §7 / D-196 (selain 401, yang dinilai terpisah). */
    private const array ERROR_STATUSES = [400, 413, 422, 500, 502, 503, 504];

    /** Kegagalan sementara menurut domains/12-whatsapp-service/backend.md §7; selain ini tidak di-retry. */
    private const array RETRYABLE_ERROR_CODES = ['disconnected', 'send_failed', 'send_timeout'];

    /** @throws WhatsappServiceUnavailable */
    public function sendOtp(string $requestId, string $phone, string $message): WhatsappSendResult
    {
        $body = json_encode([
            'request_id' => $requestId,
            'phone' => $phone,
            'message' => $message,
        ], JSON_THROW_ON_ERROR);

        $response = $this->send(
            $this->signedRequest($body, 'send_timeout')->withBody($body, 'application/json'),
            'POST',
            '/internal/messages/send-otp',
        );

        return $this->sendResult($response);
    }

    /** @throws WhatsappServiceUnavailable */
    public function health(): WhatsappConnectionState
    {
        return $this->status()->state;
    }

    /**
     * Status koneksi + akun pengirim (D-241 butir 2). Jawaban lama tanpa `account`, atau `account` berbentuk tak valid,
     * dibaca sebagai tanpa akun (bukan error): hanya `connection` yang menentukan keabsahan jawaban.
     *
     * @throws WhatsappServiceUnavailable
     */
    public function status(): WhatsappServiceStatus
    {
        $data = $this->successBody($this->get('/internal/health'));
        $connection = $data['connection'] ?? null;

        if (! is_string($connection)) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        $state = WhatsappConnectionState::tryFrom($connection) ?? throw WhatsappServiceUnavailable::unexpectedResponse();

        return new WhatsappServiceStatus($state, $this->account($data['account'] ?? null));
    }

    private function account(mixed $account): ?WhatsappAccount
    {
        if (! is_array($account) || ! array_key_exists('phone', $account) || ! array_key_exists('name', $account)) {
            return null;
        }

        $phone = $account['phone'];
        $name = $account['name'];

        if (($phone !== null && (! is_string($phone) || preg_match(self::PHONE_FORMAT, $phone) !== 1)) || ($name !== null && ! is_string($name))) {
            return null;
        }

        return new WhatsappAccount($phone, $name);
    }

    /**
     * @return string|null data URL PNG QR pairing, atau null bila belum ada QR
     *
     * @throws WhatsappServiceUnavailable
     */
    public function pairingQr(): ?string
    {
        $data = $this->successBody($this->get('/internal/pairing-qr'));

        if (! array_key_exists('qr', $data)) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        $qr = $data['qr'];

        if ($qr === null) {
            return null;
        }

        if (! is_string($qr) || ! str_starts_with($qr, self::QR_PREFIX)) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        return $qr;
    }

    /**
     * Paksa pairing ulang (D-202): service memutus tautan perangkat (best-effort), memindahkan sesi lama, dan
     * menyiapkan QR baru. POST tanpa body (signature atas `timestamp + "."`, seperti GET).
     *
     * @return bool `device_unlinked`: false = tautan di ponsel belum terhapus (operator menghapusnya manual)
     *
     * @throws WhatsappServiceUnavailable
     */
    public function resetPairing(): bool
    {
        $response = $this->send($this->signedRequest('', 'reset_timeout'), 'POST', '/internal/pairing/reset');

        if ($response->status() === 500 && is_array($response->json()) && ($response->json()['error_code'] ?? null) === self::RESET_FAILED_CODE) {
            throw WhatsappServiceUnavailable::resetFailed();
        }

        $data = $this->successBody($response);
        $unlinked = $data['device_unlinked'] ?? null;

        if (($data['connection'] ?? null) !== WhatsappConnectionState::NeedsPairing->value || ! is_bool($unlinked)) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        return $unlinked;
    }

    private function get(string $path): Response
    {
        return $this->send($this->signedRequest('', 'status_timeout'), 'GET', $path);
    }

    /** Header tanda tangan dihitung atas `$body`, string yang sama yang nanti dikirim. */
    private function signedRequest(string $body, string $timeoutKey): PendingRequest
    {
        $timestamp = (string) now()->getTimestamp();

        return Http::acceptJson()
            ->connectTimeout((int) config('services.whatsapp.connect_timeout'))
            ->timeout((int) config('services.whatsapp.'.$timeoutKey))
            ->withHeaders([
                'X-Timestamp' => $timestamp,
                'X-Signature' => hash_hmac('sha256', $timestamp.'.'.$body, $this->secret()),
            ]);
    }

    private function send(PendingRequest $request, string $method, string $path): Response
    {
        try {
            return $request->send($method, $this->baseUrl().$path);
        } catch (ConnectionException $e) {
            throw WhatsappServiceUnavailable::connectionFailed($e);
        }
    }

    private function sendResult(Response $response): WhatsappSendResult
    {
        $status = $response->status();
        $data = $response->json();

        if ($status === 401) {
            throw WhatsappServiceUnavailable::invalidSignature();
        }

        if (! is_array($data)) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        $state = $data['state'] ?? null;

        if ($status === 200 && $state === WhatsappDeliveryState::AcceptedByClient->value) {
            return new WhatsappSendResult(WhatsappDeliveryState::AcceptedByClient, null, false);
        }

        $errorCode = $data['error_code'] ?? null;
        $failedState = $state === WhatsappDeliveryState::Failed->value || $state === WhatsappDeliveryState::ConnectionDisconnected->value
            ? WhatsappDeliveryState::from($state)
            : null;

        if (
            ! in_array($status, self::ERROR_STATUSES, true)
            || $failedState === null
            || ! is_string($errorCode)
            || preg_match(self::ERROR_CODE_FORMAT, $errorCode) !== 1
        ) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        return new WhatsappSendResult(
            $failedState,
            $errorCode,
            in_array($errorCode, self::RETRYABLE_ERROR_CODES, true),
        );
    }

    /** @return array<mixed> */
    private function successBody(Response $response): array
    {
        if ($response->status() === 401) {
            throw WhatsappServiceUnavailable::invalidSignature();
        }

        $data = $response->json();

        if ($response->status() !== 200 || ! is_array($data)) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        return $data;
    }

    private function baseUrl(): string
    {
        $url = config('services.whatsapp.url');

        if (! is_string($url) || trim($url) === '') {
            throw WhatsappServiceUnavailable::notConfigured();
        }

        return rtrim($url, '/');
    }

    private function secret(): string
    {
        $secret = config('services.whatsapp.secret');

        if (! is_string($secret) || $secret === '') {
            throw WhatsappServiceUnavailable::notConfigured();
        }

        return $secret;
    }
}
