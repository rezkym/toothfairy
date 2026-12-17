import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { readCallbackConfig } from '../src/callback-config.ts';

// Harapan dari domains/12-whatsapp-service/spec.md §4.14 dan backend.md §7.
void describe('D-747: alamat laporan ke aplikasi', () => {
    void test('http atau https tanpa kredensial diterima apa adanya', () => {
        for (const url of [
            'http://127.0.0.1:8000/internal/whatsapp/events',
            'http://web:8081/internal/whatsapp/events',
            'https://klinik.test/internal/whatsapp/events',
        ]) {
            assert.deepEqual(
                readCallbackConfig({ WHATSAPP_CALLBACK_URL: url }),
                { ok: true, url },
            );
        }
    });

    void test('kosong, bukan URL, skema lain, spasi, atau memuat kredensial: callback_url_invalid', () => {
        for (const url of [
            undefined,
            '',
            '   ',
            'web:8081/internal',
            '/internal/whatsapp/events',
            'http:web',
            'http://',
            'ftp://web/internal',
            'file:///etc/hosts',
            ' http://web/internal',
            'http://web/inter nal',
            'http://akun:sandi@web/internal',
            'http://akun@web/internal',
        ]) {
            assert.deepEqual(
                readCallbackConfig({ WHATSAPP_CALLBACK_URL: url }),
                { ok: false, errorCode: 'callback_url_invalid' },
                String(url),
            );
        }
    });
});
