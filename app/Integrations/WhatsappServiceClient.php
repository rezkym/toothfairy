<?php

namespace App\Integrations;

use App\Enums\WhatsappConnectionState;
use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Support\WhatsappSignature;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Klien HTTP ke whatsapp-service (domains/12-whatsapp-service/backend.md §3, D-198, D-800). Rute antrean dan sesi
 * ditandatangani `WhatsappSignature::compute` atas metode, jalur persis yang dikirim, dan body persis yang dikirim (D-751).
 * Klien tidak menulis log atau mengulang permintaan. Layanan menangani coba ulang pengiriman.
 */
final class WhatsappServiceClient
{
    /** Kunci sesi nomor utama (domains/12-whatsapp-service/spec.md §4.10). */
    public const string MAIN_SESSION = 'main';

    /** Awalan kunci sesi nomor cabang: `branch:<id>` (domains/12-whatsapp-service/spec.md §4.10). */
    private const string BRANCH_SESSION_PREFIX = 'branch:';

    /** Pola kunci sesi yang sama dengan layanan (`whatsapp-service/src/session-key.ts`); kunci lain tidak pernah menjadi jalur permintaan. */
    private const string SESSION_KEY_FORMAT = '/^(main|branch:[1-9]\d{0,19})$/D';

    private const string QR_PREFIX = 'data:image/png;base64,';

    private const string RESET_FAILED_CODE = 'reset_failed';

    private const string QUEUE_UNAVAILABLE_CODE = 'queue_unavailable';

    private const string SESSION_NOT_FOUND_CODE = 'session_not_found';

    private const string DELETE_FAILED_CODE = 'delete_failed';

    private const string MESSAGE_NOT_FOUND_CODE = 'message_not_found';

    /** Nomor tersimpan domains/01-auth-account/spec.md §6 / D-196 (`PhoneNumber::NORMALIZED_PATTERN`). */
    private const string PHONE_FORMAT = '/^62\d{8,13}$/';

    private const string ERROR_CODE_FORMAT = '/^[a-z_]{1,50}$/';

    /** @throws WhatsappServiceUnavailable */
    public function health(): WhatsappConnectionState
    {
        return $this->status()->state;
    }

    /** Kunci sesi nomor satu cabang (D-882). */
    public function branchSession(int $branchId): string
    {
        return self::BRANCH_SESSION_PREFIX.$branchId;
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
     * Semua sesi layanan, berkunci `key`, urutan jawaban layanan; kunci ganda memakai entri pertama. `account` tak ada atau berbentuk
     * tak valid dibaca sebagai tanpa akun, dan `last_connected_at` yang bukan waktu ISO sah dibaca sebagai tanpa waktu (bukan error);
     * `key` dan `connection` menentukan keabsahan jawaban.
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
            $result[$session['key']] ??= new WhatsappServiceStatus($state, $this->account($session['account'] ?? null), $this->lastConnectedAt($session['last_connected_at'] ?? null));
        }

        return $result;
    }

    /** @return list<WhatsappQueuedMessage> */
    public function queue(string $sender): array
    {
        if (preg_match(self::SESSION_KEY_FORMAT, $sender) !== 1) {
            throw new InvalidArgumentException('Kunci sesi WhatsApp tidak sah.');
        }
        $response = $this->signedSend('GET', '/internal/queue?sender='.rawurlencode($sender), '', 'status_timeout');
        $this->rejectQueueFailure($response);
        $messages = $this->successBody($response)['messages'] ?? null;
        if (! is_array($messages) || ! array_is_list($messages)) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        $rows = [];
        foreach ($messages as $message) {
            if (! is_array($message) || ! is_string($message['request_id'] ?? null) || ! Str::isUuid($message['request_id'])
                || ($message['sender'] ?? null) !== $sender || ! is_string($message['kind'] ?? null)
                || ! in_array($message['state'] ?? null, ['queued', 'attempted'], true)
                || ! is_int($message['attempt'] ?? null) || $message['attempt'] < 0) {
                throw WhatsappServiceUnavailable::unexpectedResponse();
            }
            $date = $message['scheduled_at'] ?? null;
            if (! is_string($date) || ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,6})?(?:Z|[+-]\d\d:\d\d)$/D', $date)
                || date_parse($date)['warning_count'] || date_parse($date)['error_count']) {
                throw WhatsappServiceUnavailable::unexpectedResponse();
            }
            $rows[] = new WhatsappQueuedMessage(
                $message['request_id'],
                WhatsappMessageKind::tryFrom($message['kind']) ?? throw WhatsappServiceUnavailable::unexpectedResponse(),
                $sender, WhatsappDeliveryState::from($message['state']), $message['attempt'], CarbonImmutable::parse($date)->utc(),
            );
        }

        return $rows;
    }

    public function sendNow(string $requestId): void
    {
        $response = $this->signedSend('POST', '/internal/messages/'.rawurlencode($requestId).'/send-now', '', 'status_timeout');
        $this->rejectQueueFailure($response);
        if ($response->status() === 404 && $this->errorCode($response) === WhatsappServiceUnavailable::MESSAGE_NOT_FOUND) {
            throw WhatsappServiceUnavailable::messageNotFound();
        }
        if ($response->status() === 409 && $this->errorCode($response) === WhatsappServiceUnavailable::MESSAGE_NOT_WAITING) {
            throw WhatsappServiceUnavailable::messageNotWaiting();
        }
        $data = $this->successBody($response);
        if (! $this->sameRequestId($data['request_id'] ?? null, $requestId) || ($data['state'] ?? null) !== 'queued') {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }
    }

    /**
     * Masukkan satu pesan ke antrean layanan (D-801). Jawaban 202 dengan `request_id` yang sama berarti pesan diterima antrean.
     * Klien tidak mengulang: permintaan OTP memakai metode ini juga. `WhatsappServiceUnavailable::isOutcomeUnknown()` memberi tahu pemanggil
     * apakah pesan mungkin sudah tersimpan (waktu habis, jawaban tak dikenal) atau pasti ditolak (4xx), D-948.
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
        if ($response->clientError()) {
            throw WhatsappServiceUnavailable::rejectedByService();
        }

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

    private function lastConnectedAt(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat(DATE_RFC3339_EXTENDED, $value)->utc();
        } catch (InvalidFormatException) {
            return null;
        }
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
     * @return string|null data URL PNG QR pairing sesi `$key`, atau null bila belum ada QR
     *
     * @throws WhatsappServiceUnavailable
     * @throws InvalidArgumentException kunci sesi tidak sah
     */
    public function pairingQr(string $key = self::MAIN_SESSION): ?string
    {
        $data = $this->successBody($this->signedSend('GET', $this->sessionPath($key, '/pairing-qr'), '', 'status_timeout'));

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
     * Paksa pairing ulang satu sesi (D-202, D-800, D-882): service memutus tautan perangkat (best-effort), memindahkan sesi lama,
     * dan menyiapkan QR baru; untuk cabang tanpa sesi, membuat sesinya. POST tanpa body; jawaban memuat keadaan sesi sebenarnya
     * sesudah reset dan harus berkunci sama dengan yang diminta.
     *
     * @return bool `device_unlinked`: false = tautan di ponsel belum terhapus (operator menghapusnya manual)
     *
     * @throws WhatsappServiceUnavailable
     * @throws InvalidArgumentException kunci sesi tidak sah
     */
    public function resetPairing(string $key = self::MAIN_SESSION): bool
    {
        $response = $this->signedSend('POST', $this->sessionPath($key, '/reset'), '', 'reset_timeout');

        if ($response->status() === 500 && $this->errorCode($response) === self::RESET_FAILED_CODE) {
            throw WhatsappServiceUnavailable::resetFailed();
        }

        $this->rejectMissingBranchSession($response, $key);
        $data = $this->successBody($response);
        $connection = $data['connection'] ?? null;
        $unlinked = $data['device_unlinked'] ?? null;

        if (
            ($data['key'] ?? null) !== $key
            || ! is_string($connection)
            || WhatsappConnectionState::tryFrom($connection) === null
            || ! is_bool($unlinked)
        ) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        return $unlinked;
    }

    /**
     * Hapus satu sesi di layanan (D-800, D-882): menutup pesan yang menunggu dan, bila nomor utama, membukanya ulang dengan QR baru.
     *
     * @return bool `device_unlinked`: false = tautan di ponsel belum terhapus (operator menghapusnya manual)
     *
     * @throws WhatsappServiceUnavailable
     * @throws InvalidArgumentException kunci sesi tidak sah
     */
    public function deleteSession(string $key): bool
    {
        $response = $this->signedSend('DELETE', $this->sessionPath($key), '', 'reset_timeout');

        if ($response->status() === 500 && $this->errorCode($response) === self::DELETE_FAILED_CODE) {
            throw WhatsappServiceUnavailable::deleteFailed();
        }

        $this->rejectMissingBranchSession($response, $key);
        $data = $this->successBody($response);
        $unlinked = $data['device_unlinked'] ?? null;

        if (($data['key'] ?? null) !== $key || ! is_bool($unlinked)) {
            throw WhatsappServiceUnavailable::unexpectedResponse();
        }

        return $unlinked;
    }

    /** Jalur sesi dengan kunci ter-encode (`branch%3A3`); kunci yang tidak lolos pola layanan ditolak sebelum permintaan keluar. */
    private function sessionPath(string $key, string $suffix = ''): string
    {
        if (preg_match(self::SESSION_KEY_FORMAT, $key) !== 1) {
            throw new InvalidArgumentException('Kunci sesi WhatsApp tidak sah.');
        }

        return '/internal/sessions/'.rawurlencode($key).$suffix;
    }

    /** 404 `session_not_found` untuk sesi cabang yang diminta; sesi `main` selalu ada, jadi 404-nya jawaban tak dikenal. */
    private function rejectMissingBranchSession(Response $response, string $key): void
    {
        if ($key !== self::MAIN_SESSION && $response->status() === 404 && $this->errorCode($response) === self::SESSION_NOT_FOUND_CODE) {
            throw WhatsappServiceUnavailable::sessionNotFound();
        }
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
