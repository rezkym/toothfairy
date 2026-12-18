<?php

namespace App\Integrations;

use App\Enums\WhatsappConnectionState;
use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Support\WhatsappSignature;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Klien HTTP ke whatsapp-service (domains/12-whatsapp-service/backend.md §3, D-198, D-800). Rute antrean dan sesi
 * ditandatangani `WhatsappSignature::compute` atas metode, jalur persis yang dikirim, dan body persis yang dikirim (D-751).
 * Tidak menulis log dan tidak mengulang request: retry adalah urusan Job.
 */
final class WhatsappServiceClient
{
    /** Kunci sesi nomor utama (domains/12-whatsapp-service/spec.md §4.10). */
    public const string MAIN_SESSION = 'main';

    private const string QR_PREFIX = 'data:image/png;base64,';

    private const string RESET_FAILED_CODE = 'reset_failed';

    private const string QUEUE_UNAVAILABLE_CODE = 'queue_unavailable';

    private const string MESSAGE_NOT_FOUND_CODE = 'message_not_found';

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
            $this->legacySignedRequest($body, 'send_timeout')->withBody($body, 'application/json'),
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
     * Status koneksi + akun pengirim nomor utama (D-241 butir 2, D-801): sesi `main` dari `sessions()`.
     *
     * @throws WhatsappServiceUnavailable
     */
    public function status(): WhatsappServiceStatus
    {
        return $this->sessions()[self::MAIN_SESSION] ?? throw WhatsappServiceUnavailable::unexpectedResponse();
    }

    /**
     * Semua sesi layanan, berkunci `key`, urutan jawaban layanan. `account` tak ada atau berbentuk tak valid dibaca sebagai
     * tanpa akun (bukan error); `key` dan `connection` menentukan keabsahan jawaban.
     *
     * @return array<string, WhatsappServiceStatus>
     *
     * @throws WhatsappServiceUnavailable
     */
    public function sessions(): array
    {
        $data = $this->successBody($this->signedSend('GET', '/internal/sessions', '', 'status_timeout'));
        $sessions = $data['sessions'] ?? null;

        if (! is_array($sessions) || ! array_is_list($sessions)) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        $result = [];

        foreach ($sessions as $session) {
            if (! is_array($session) || ! is_string($session['key'] ?? null) || ! is_string($session['connection'] ?? null)) {
                throw WhatsappServiceUnavailable::unexpectedResponse();
            }

            $state = WhatsappConnectionState::tryFrom($session['connection']) ?? throw WhatsappServiceUnavailable::unexpectedResponse();
            $result[$session['key']] = new WhatsappServiceStatus($state, $this->account($session['account'] ?? null));
        }

        return $result;
    }

    /**
     * Masukkan satu pesan ke antrean layanan (D-801). Jawaban 202 dengan `request_id` yang sama berarti pesan diterima antrean.
     *
     * @throws WhatsappServiceUnavailable
     */
    public function enqueueMessage(string $requestId, string $sender, WhatsappMessageKind $kind, string $phone, string $message): void
    {
        $body = json_encode([
            'request_id' => $requestId,
            'sender' => $sender,
            'kind' => $kind->value,
            'phone' => $phone,
            'message' => $message,
        ], JSON_THROW_ON_ERROR);

        $response = $this->signedSend('POST', '/internal/messages', $body, 'status_timeout');
        $this->rejectQueueFailure($response);
        $data = $response->json();

        if ($response->status() !== 202 || ! is_array($data) || ! $this->sameRequestId($data['request_id'] ?? null, $requestId)) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }
    }

    /**
     * Status satu pesan di antrean layanan (D-801).
     *
     * @return WhatsappMessageStatus|null null bila layanan tidak mengenal pesan itu (404 `message_not_found`)
     *
     * @throws WhatsappServiceUnavailable
     */
    public function messageStatus(string $requestId): ?WhatsappMessageStatus
    {
        $response = $this->signedSend('GET', '/internal/messages/'.rawurlencode($requestId), '', 'status_timeout');
        $this->rejectQueueFailure($response);

        if ($response->status() === 404 && $this->errorCode($response) === self::MESSAGE_NOT_FOUND_CODE) {
            return null;
        }

        $data = $this->successBody($response);
        $state = is_string($data['state'] ?? null) ? WhatsappDeliveryState::tryFrom($data['state']) : null;
        $attempt = $data['attempt'] ?? null;
        $errorCode = $data['error_code'] ?? null;

        if (
            $state === null
            || ! is_int($attempt)
            || $attempt < 0
            || ! array_key_exists('error_code', $data)
            || ($errorCode !== null && (! is_string($errorCode) || preg_match(self::ERROR_CODE_FORMAT, $errorCode) !== 1))
            || ! $this->sameRequestId($data['request_id'] ?? null, $requestId)
        ) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        return new WhatsappMessageStatus($state, $attempt, $errorCode);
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
        $data = $this->successBody($this->signedSend('GET', '/internal/sessions/'.self::MAIN_SESSION.'/pairing-qr', '', 'status_timeout'));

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
     * Paksa pairing ulang nomor utama (D-202, D-800): service memutus tautan perangkat (best-effort), memindahkan sesi lama,
     * dan menyiapkan QR baru. POST tanpa body; jawaban memuat keadaan sesi sebenarnya sesudah reset.
     *
     * @return bool `device_unlinked`: false = tautan di ponsel belum terhapus (operator menghapusnya manual)
     *
     * @throws WhatsappServiceUnavailable
     */
    public function resetPairing(): bool
    {
        $response = $this->signedSend('POST', '/internal/sessions/'.self::MAIN_SESSION.'/reset', '', 'reset_timeout');

        if ($response->status() === 500 && $this->errorCode($response) === self::RESET_FAILED_CODE) {
            throw WhatsappServiceUnavailable::resetFailed();
        }

        $data = $this->successBody($response);
        $connection = $data['connection'] ?? null;
        $unlinked = $data['device_unlinked'] ?? null;

        if (
            ($data['key'] ?? null) !== self::MAIN_SESSION
            || ! is_string($connection)
            || WhatsappConnectionState::tryFrom($connection) === null
            || ! is_bool($unlinked)
        ) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        return $unlinked;
    }

    /**
     * Kirim ke rute antrean atau sesi; tanda tangan atas metode, `$path` (jalur persis yang dikirim) dan `$body`
     * (string persis yang dikirim; kosong untuk permintaan tanpa body) (D-751).
     */
    private function signedSend(string $method, string $path, string $body, string $timeoutKey): Response
    {
        $timestamp = (string) now()->getTimestamp();
        $request = $this->pendingRequest($timeoutKey)->withHeaders([
            'X-Timestamp' => $timestamp,
            'X-Signature' => WhatsappSignature::compute($this->secret(), $timestamp, $method, $path, $body),
        ]);

        if ($body !== '') {
            $request = $request->withBody($body, 'application/json');
        }

        return $this->send($request, $method, $path);
    }

    /** Tanda tangan bentuk lama `timestamp + "." + body` hanya untuk `sendOtp()`; dihapus bersama `sendOtp()` (D-570). */
    private function legacySignedRequest(string $body, string $timeoutKey): PendingRequest
    {
        $timestamp = (string) now()->getTimestamp();

        return $this->pendingRequest($timeoutKey)->withHeaders([
            'X-Timestamp' => $timestamp,
            'X-Signature' => hash_hmac('sha256', $timestamp.'.'.$body, $this->secret()),
        ]);
    }

    private function pendingRequest(string $timeoutKey): PendingRequest
    {
        return Http::acceptJson()
            ->connectTimeout((int) config('services.whatsapp.connect_timeout'))
            ->timeout((int) config('services.whatsapp.'.$timeoutKey));
    }

    /** 401 dan 503 `queue_unavailable` dari rute antrean (domains/12-whatsapp-service/backend.md §7 A). */
    private function rejectQueueFailure(Response $response): void
    {
        if ($response->status() === 401) {
            throw WhatsappServiceUnavailable::invalidSignature();
        }

        if ($response->status() === 503 && $this->errorCode($response) === self::QUEUE_UNAVAILABLE_CODE) {
            throw WhatsappServiceUnavailable::queueUnavailable();
        }
    }

    private function errorCode(Response $response): ?string
    {
        $data = $response->json();

        return is_array($data) && is_string($data['error_code'] ?? null) ? $data['error_code'] : null;
    }

    /** Layanan menyimpan `request_id` huruf kecil dan menganggap huruf besar dan kecil sama (domains/12-whatsapp-service/data.md §1). */
    private function sameRequestId(mixed $answered, string $requested): bool
    {
        return is_string($answered) && strtolower($answered) === strtolower($requested);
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
