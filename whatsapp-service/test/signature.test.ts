import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { describe, test } from 'node:test';

import { verifySignature } from '../src/signature.ts';

// Harapan dihitung dari rumus domains/12-whatsapp-service/backend.md §1 [DL-23]:
// hex HMAC-SHA256(secret, timestamp + "." + rawBody), toleransi 300 detik.
const secret = 'rahasia-uji-bersama';
const now = 1_800_000_000;

function sign(key: string, timestamp: string, rawBody: Buffer): string {
    return createHmac('sha256', key)
        .update(Buffer.concat([Buffer.from(`${timestamp}.`), rawBody]))
        .digest('hex');
}

function check(
    overrides: Partial<Parameters<typeof verifySignature>[0]> = {},
): boolean {
    const rawBody = Buffer.from('{"request_id":"abc","phone":"6281234567890"}');
    const timestamp = String(now);

    return verifySignature({
        secret,
        timestamp,
        signature: sign(secret, timestamp, rawBody),
        rawBody,
        nowSeconds: now,
        ...overrides,
    });
}

void describe('OPS-01, DL-23: verifikasi signature HMAC', () => {
    void test('menerima signature yang benar', () => {
        assert.equal(check(), true);
    });

    void test('menerima body non-ASCII yang ditandatangani atas byte mentahnya', () => {
        const utf8Body = Buffer.from('{"message":"é"}', 'utf8');
        const latin1Body = Buffer.from('{"message":"é"}', 'latin1');
        const timestamp = String(now);

        assert.equal(
            check({
                rawBody: utf8Body,
                signature: sign(secret, timestamp, utf8Body),
            }),
            true,
        );
        // Byte 0xE9 bukan UTF-8 sah: lolos hanya bila byte dipakai apa adanya.
        assert.equal(
            check({
                rawBody: latin1Body,
                signature: sign(secret, timestamp, latin1Body),
            }),
            true,
        );
        // Signature atas byte UTF-8 tidak berlaku untuk byte Latin-1.
        assert.equal(
            check({
                rawBody: latin1Body,
                signature: sign(secret, timestamp, utf8Body),
            }),
            false,
        );
    });

    void test('menolak signature yang salah satu karakternya diubah', () => {
        const rawBody = Buffer.from('{"a":1}');
        const valid = sign(secret, String(now), rawBody);
        const tampered = `${valid.startsWith('0') ? '1' : '0'}${valid.slice(1)}`;

        assert.equal(check({ rawBody, signature: tampered }), false);
    });

    void test('menolak signature milik body lain', () => {
        const signature = sign(secret, String(now), Buffer.from('{"a":1}'));

        assert.equal(
            check({ rawBody: Buffer.from('{"a":2}'), signature }),
            false,
        );
    });

    void test('menolak signature yang dibuat dengan secret lain', () => {
        const rawBody = Buffer.from('{"a":1}');
        const signature = sign('secret-lain', String(now), rawBody);

        assert.equal(check({ rawBody, signature }), false);
    });

    void test('menolak timestamp yang diubah setelah ditandatangani', () => {
        const rawBody = Buffer.from('{"a":1}');
        const signature = sign(secret, String(now), rawBody);

        assert.equal(
            check({ rawBody, signature, timestamp: String(now + 1) }),
            false,
        );
    });

    void test('menolak secret kosong walau signature cocok dengan secret kosong', () => {
        const rawBody = Buffer.from('{"a":1}');
        const signature = sign('', String(now), rawBody);

        assert.equal(check({ secret: '', rawBody, signature }), false);
    });
});

void describe('OPS-01, DL-23: batas waktu 300 detik', () => {
    function checkAt(timestampSeconds: number): boolean {
        const rawBody = Buffer.from('{"a":1}');
        const timestamp = String(timestampSeconds);

        return check({
            rawBody,
            timestamp,
            signature: sign(secret, timestamp, rawBody),
        });
    }

    void test('menerima selisih tepat 300 detik (masa lalu dan masa depan)', () => {
        assert.equal(checkAt(now - 300), true);
        assert.equal(checkAt(now + 300), true);
    });

    void test('menolak selisih 301 detik di masa lalu', () => {
        assert.equal(checkAt(now - 301), false);
    });

    void test('menolak selisih 301 detik di masa depan', () => {
        assert.equal(checkAt(now + 301), false);
    });
});

void describe('OPS-01, DL-23: format signature dan timestamp', () => {
    const rawBody = Buffer.from('{"a":1}');
    const validSignature = sign(secret, String(now), rawBody);

    void test('menolak signature dengan panjang atau format salah tanpa melempar error', () => {
        const badSignatures: Array<string | undefined> = [
            undefined,
            '',
            validSignature.slice(0, 62),
            `${validSignature}00`,
            'z'.repeat(64),
            validSignature.toUpperCase(),
            ` ${validSignature.slice(1)}`,
        ];

        for (const signature of badSignatures) {
            assert.doesNotThrow(() => check({ rawBody, signature }));
            assert.equal(
                check({ rawBody, signature }),
                false,
                `signature: ${JSON.stringify(signature)}`,
            );
        }
    });

    void test('menolak header timestamp kosong atau bukan bilangan bulat tak bertanda', () => {
        const badTimestamps: Array<string | undefined> = [
            undefined,
            '',
            'abc',
            '-5',
            '1.5',
            '1e3',
            ` ${now}`,
            `${now} `,
            '0x10',
            '+1800000000',
        ];

        for (const timestamp of badTimestamps) {
            const signature = sign(secret, timestamp ?? '', rawBody);

            assert.doesNotThrow(() => check({ rawBody, timestamp, signature }));
            assert.equal(
                check({ rawBody, timestamp, signature }),
                false,
                `timestamp: ${JSON.stringify(timestamp)}`,
            );
        }
    });
});
