import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import {
    decideAfterFailure,
    OTP_MAX_AGE_MS,
    SEND_GAP_MS,
} from '../src/message-policy.ts';

// Harapan dari domains/12-whatsapp-service/spec.md §4.4 (kode galat sementara),
// §4.11 (coba ulang OTP langsung, +5 dtk, +15 dtk), §4.12 (pemberitahuan
// langsung, +1 menit, +5 menit), §4.13 (jeda per nomor), D-731 dan D-734.
void describe('OPS-03, D-731, D-734: angka antrean', () => {
    void test('jeda antarpesan per nomor 4 detik dan umur OTP paling lama 5 menit', () => {
        assert.equal(SEND_GAP_MS, 4_000);
        assert.equal(OTP_MAX_AGE_MS, 300_000);
    });
});

void describe('AUTH-11: coba ulang OTP setelah send_failed', () => {
    void test('percobaan 1 gagal → +5 dtk, percobaan 2 gagal → +15 dtk, percobaan 3 gagal → final failed', () => {
        assert.deepEqual(decideAfterFailure('otp', 1, 'send_failed'), {
            action: 'retry',
            delayMs: 5_000,
        });
        assert.deepEqual(decideAfterFailure('otp', 2, 'send_failed'), {
            action: 'retry',
            delayMs: 15_000,
        });
        assert.deepEqual(decideAfterFailure('otp', 3, 'send_failed'), {
            action: 'final',
            state: 'failed',
        });
    });
});

void describe('OPS-03: coba ulang pemberitahuan setelah send_failed', () => {
    void test('percobaan 1 gagal → +1 menit, percobaan 2 gagal → +5 menit, percobaan 3 gagal → final failed', () => {
        assert.deepEqual(decideAfterFailure('notification', 1, 'send_failed'), {
            action: 'retry',
            delayMs: 60_000,
        });
        assert.deepEqual(decideAfterFailure('notification', 2, 'send_failed'), {
            action: 'retry',
            delayMs: 300_000,
        });
        assert.deepEqual(decideAfterFailure('notification', 3, 'send_failed'), {
            action: 'final',
            state: 'failed',
        });
    });
});

void describe('D-734: send_timeout', () => {
    void test('OTP yang melewati batas kirim langsung final failed di percobaan mana pun', () => {
        for (const attempt of [1, 2, 3]) {
            assert.deepEqual(
                decideAfterFailure('otp', attempt, 'send_timeout'),
                { action: 'final', state: 'failed' },
                String(attempt),
            );
        }
    });

    void test('pemberitahuan send_timeout dicoba ulang seperti send_failed', () => {
        assert.deepEqual(
            decideAfterFailure('notification', 1, 'send_timeout'),
            { action: 'retry', delayMs: 60_000 },
        );
        assert.deepEqual(
            decideAfterFailure('notification', 2, 'send_timeout'),
            { action: 'retry', delayMs: 300_000 },
        );
        assert.deepEqual(
            decideAfterFailure('notification', 3, 'send_timeout'),
            { action: 'final', state: 'failed' },
        );
    });
});

void describe('AUTH-11, domains/12-whatsapp-service/spec.md §4.4: OTP saat nomor utama tidak tersambung', () => {
    void test('disconnected dicoba ulang +5, +15 dtk, lalu final connection_disconnected', () => {
        assert.deepEqual(decideAfterFailure('otp', 1, 'disconnected'), {
            action: 'retry',
            delayMs: 5_000,
        });
        assert.deepEqual(decideAfterFailure('otp', 2, 'disconnected'), {
            action: 'retry',
            delayMs: 15_000,
        });
        assert.deepEqual(decideAfterFailure('otp', 3, 'disconnected'), {
            action: 'final',
            state: 'connection_disconnected',
        });
    });

    void test('needs_pairing tidak dicoba ulang: langsung final connection_disconnected', () => {
        assert.deepEqual(decideAfterFailure('otp', 1, 'needs_pairing'), {
            action: 'final',
            state: 'connection_disconnected',
        });
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.10: pemberitahuan tidak gagal karena sambungan', () => {
    void test('disconnected atau needs_pairing untuk pemberitahuan adalah galat pemanggil', () => {
        for (const code of ['disconnected', 'needs_pairing'] as const) {
            assert.throws(() => decideAfterFailure('notification', 1, code));
        }
    });
});
