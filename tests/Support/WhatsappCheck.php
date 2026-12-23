<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;

/** Pertanyaan `message.check` bertanda tangan persis seperti layanan (domains/12-whatsapp-service/backend.md §1), dipakai test pemeriksaan sebelum kirim. */
final class WhatsappCheck
{
    public const string SECRET = 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21';

    public const string PATH = '/internal/whatsapp/events';

    /** @return array<string, string> */
    public static function question(string $requestId, string $phone = '6281234567890'): array
    {
        return ['event' => 'message.check', 'request_id' => $requestId, 'phone' => $phone];
    }

    /** @param  array<string, mixed>  $payload */
    public static function post(object $test, array $payload, bool $signed = true): TestResponse
    {
        config(['services.whatsapp.secret' => self::SECRET]);
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->getTimestamp();
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($signed) {
            $server += ['HTTP_X_TIMESTAMP' => $timestamp, 'HTTP_X_SIGNATURE' => hash_hmac('sha256', implode('.', [$timestamp, 'POST', self::PATH, $body]), self::SECRET)];
        }

        return $test->call('POST', self::PATH, [], [], [], $server, $body);
    }

    public static function ask(object $test, string $requestId, string $phone): TestResponse
    {
        return self::post($test, self::question($requestId, $phone));
    }
}
