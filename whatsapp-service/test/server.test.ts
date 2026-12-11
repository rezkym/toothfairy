import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import type { AddressInfo } from 'node:net';
import { describe, test } from 'node:test';
import type { TestContext } from 'node:test';

import { createServer, readConfig } from '../src/server.ts';
import type {
    ConnectionState,
    ConnectionAccount,
    PairingResetResult,
    WhatsappConnection,
} from '../src/whatsapp-connection.ts';

// Harapan diambil dari domains/12-whatsapp-service/backend.md §1 (kontrak endpoint, HMAC,
// idempotensi 10 menit, log tanpa message/nomor lengkap) dan keputusan D-196.
// Koneksi WhatsApp selalu palsu: tidak ada Baileys dan tidak ada jaringan.
const secret = 'rahasia-uji-server';
const requestId = '3f2b8c1e-6d4a-4b7e-9c10-2a5d7e8f9b01';
const phone = '6281234567890';
const message = 'Kode OTP RAHASIA-123456 untuk reset password';
const startMs = 1_800_000_000_000;
const ttlMs = 10 * 60 * 1000;
const maxBodyBytes = 16 * 1024;

type FakeConnection = WhatsappConnection & {
    state: ConnectionState;
    qr: string | null;
    calls: { phone: string; message: string }[];
    behavior: () => Promise<void>;
    resetCalls: number;
    resetBehavior: () => Promise<PairingResetResult>;
    account: ConnectionAccount | null;
};

function createFakeConnection(): FakeConnection {
    const fake: FakeConnection = {
        state: 'connected',
        qr: null,
        calls: [],
        behavior: () => Promise.resolve(),
        resetCalls: 0,
        resetBehavior: () =>
            Promise.resolve({ ok: true, deviceUnlinked: true }),
        getState: () => fake.state,
        account: null,
        getAccount: () => fake.account,
        getQr: () => fake.qr,
        sendText: (to, text) => {
            fake.calls.push({ phone: to, message: text });

            return fake.behavior();
        },
        resetPairing: () => {
            fake.resetCalls += 1;

            return fake.resetBehavior();
        },
    };

    return fake;
}

type Context = {
    baseUrl: string;
    connection: FakeConnection;
    clock: { nowMs: number };
    logs: string[];
};

async function startTestServer(
    t: TestContext,
    options: { sendTimeoutMs?: number } = {},
): Promise<Context> {
    const connection = createFakeConnection();
    const clock = { nowMs: startMs };
    const logs: string[] = [];
    const server = createServer({
        secret,
        connection,
        nowMs: () => clock.nowMs,
        log: (level, event, fields) => {
            logs.push(JSON.stringify({ level, event, ...fields }));
        },
        ...options,
    });

    await new Promise<void>((resolve) => {
        server.listen(0, '127.0.0.1', resolve);
    });
    t.after(async () => {
        server.closeAllConnections();
        await new Promise<void>((resolve) => {
            server.close(() => {
                resolve();
            });
        });
    });

    const { port } = server.address() as AddressInfo;

    return { baseUrl: `http://127.0.0.1:${port}`, connection, clock, logs };
}

function sign(timestamp: string, rawBody: Buffer, key = secret): string {
    return createHmac('sha256', key)
        .update(Buffer.concat([Buffer.from(`${timestamp}.`), rawBody]))
        .digest('hex');
}

type CallOptions = {
    method?: string;
    body?: string;
    signed?: boolean;
    timestamp?: string;
    signature?: string;
};

type CallResult = { status: number; headers: Headers; json: unknown };

async function call(
    ctx: Context,
    path: string,
    options: CallOptions = {},
): Promise<CallResult> {
    const rawBody = Buffer.from(options.body ?? '');
    const timestamp =
        options.timestamp ?? String(Math.floor(ctx.clock.nowMs / 1000));
    const headers: Record<string, string> = {};

    if (options.signed !== false) {
        headers['x-timestamp'] = timestamp;
        headers['x-signature'] = options.signature ?? sign(timestamp, rawBody);
    }

    const response = await fetch(`${ctx.baseUrl}${path}`, {
        method: options.method ?? 'GET',
        headers,
        ...(options.body === undefined ? {} : { body: rawBody }),
    });
    const text = await response.text();

    return {
        status: response.status,
        headers: response.headers,
        json: text === '' ? null : JSON.parse(text),
    };
}

function sendOtp(
    ctx: Context,
    payload: Record<string, unknown> = {},
    options: CallOptions = {},
): Promise<CallResult> {
    return call(ctx, '/internal/messages/send-otp', {
        method: 'POST',
        body: JSON.stringify({
            request_id: requestId,
            phone,
            message,
            ...payload,
        }),
        ...options,
    });
}

async function until(predicate: () => boolean): Promise<void> {
    const deadline = Date.now() + 2000;

    while (!predicate() && Date.now() < deadline) {
        await new Promise((resolve) => setTimeout(resolve, 1));
    }

    assert.equal(predicate(), true, 'kondisi tidak terpenuhi dalam 2 detik');
}

const accepted = { request_id: requestId, state: 'accepted_by_client' };

void describe('OPS-01, DL-23: endpoint health dan pairing-qr', () => {
    void test('GET /internal/health mengembalikan status koneksi tiap state', async (t) => {
        const ctx = await startTestServer(t);
        const states: ConnectionState[] = [
            'connected',
            'disconnected',
            'needs_pairing',
        ];

        for (const state of states) {
            ctx.connection.state = state;
            const response = await call(ctx, '/internal/health');

            assert.equal(response.status, 200, state);
            assert.deepEqual(
                response.json,
                { connection: state, account: null },
                state,
            );
            assert.equal(
                response.headers.get('content-type'),
                'application/json; charset=utf-8',
            );
            assert.equal(response.headers.get('cache-control'), 'no-store');
        }
    });

    void test('OPS-04: GET /internal/pairing-qr mengembalikan null bila belum ada QR', async (t) => {
        const ctx = await startTestServer(t);

        const response = await call(ctx, '/internal/pairing-qr');

        assert.equal(response.status, 200);
        assert.deepEqual(response.json, { qr: null });
    });

    void test('OPS-04: GET /internal/pairing-qr mengembalikan data URL PNG dari QR terakhir', async (t) => {
        const ctx = await startTestServer(t);
        ctx.connection.qr = '2@contoh-string-qr-baileys,kunci,kunci';

        const response = await call(ctx, '/internal/pairing-qr');
        const prefix = 'data:image/png;base64,';
        const { qr } = response.json as { qr: string };

        assert.equal(response.status, 200);
        assert.equal(qr.startsWith(prefix), true);
        // Delapan byte pertama setiap berkas PNG yang sah.
        assert.deepEqual(
            [...Buffer.from(qr.slice(prefix.length), 'base64').subarray(0, 8)],
            [0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a],
        );
        assert.equal(response.headers.get('cache-control'), 'no-store');
    });
});

void describe('OPS-01, DL-23: signature di semua endpoint', () => {
    void test('menolak tanpa signature, signature salah, secret lain, body diubah, dan timestamp basi', async (t) => {
        const ctx = await startTestServer(t);
        const now = String(Math.floor(startMs / 1000));
        const body = JSON.stringify({ request_id: requestId, phone, message });
        const targets = [
            { path: '/internal/health', method: 'GET', body: undefined },
            { path: '/internal/pairing-qr', method: 'GET', body: undefined },
            {
                path: '/internal/pairing/reset',
                method: 'POST',
                body: undefined,
            },
            { path: '/internal/messages/send-otp', method: 'POST', body },
        ];

        for (const target of targets) {
            const raw = Buffer.from(target.body ?? '');
            const variants: Record<string, CallOptions> = {
                'tanpa header': { signed: false },
                'signature salah': { signature: 'a'.repeat(64) },
                'secret lain': { signature: sign(now, raw, 'secret-lain') },
                'body berbeda': {
                    signature: sign(now, Buffer.from('lain')),
                },
                'timestamp 301 dtk lampau': {
                    timestamp: String(Number(now) - 301),
                    signature: sign(String(Number(now) - 301), raw),
                },
            };

            for (const [label, variant] of Object.entries(variants)) {
                const response = await call(ctx, target.path, {
                    method: target.method,
                    ...(target.body === undefined ? {} : { body: target.body }),
                    ...variant,
                });
                const where = `${target.path} — ${label}`;

                assert.equal(response.status, 401, where);
                assert.deepEqual(
                    response.json,
                    { error_code: 'invalid_signature' },
                    where,
                );
            }
        }

        assert.equal(ctx.connection.calls.length, 0);
        assert.equal(ctx.connection.resetCalls, 0);
        // Pembanding: body yang sama dengan signature benar diterima.
        assert.equal((await sendOtp(ctx)).status, 200);
    });
});

void describe('OPS-01: routing', () => {
    void test('path tak dikenal menjawab 404 tanpa memeriksa signature', async (t) => {
        const ctx = await startTestServer(t);

        const response = await call(ctx, '/internal/lain', { signed: false });

        assert.equal(response.status, 404);
        assert.deepEqual(response.json, { error_code: 'not_found' });
    });

    void test('method salah pada path dikenal menjawab 405 dengan header Allow', async (t) => {
        const ctx = await startTestServer(t);
        const cases = [
            {
                path: '/internal/messages/send-otp',
                method: 'GET',
                allow: 'POST',
            },
            { path: '/internal/health', method: 'POST', allow: 'GET' },
            { path: '/internal/pairing-qr', method: 'DELETE', allow: 'GET' },
            { path: '/internal/pairing/reset', method: 'GET', allow: 'POST' },
        ];

        for (const item of cases) {
            const response = await call(ctx, item.path, {
                method: item.method,
            });

            assert.equal(response.status, 405, item.path);
            assert.equal(response.headers.get('allow'), item.allow, item.path);
            assert.deepEqual(response.json, {
                error_code: 'method_not_allowed',
            });
        }
    });
});

void describe('OPS-04, D-202: POST /internal/pairing/reset', () => {
    const reset = (ctx: Context): Promise<CallResult> =>
        call(ctx, '/internal/pairing/reset', { method: 'POST' });

    void test('sukses → 200 needs_pairing dengan device_unlinked dari koneksi, no-store', async (t) => {
        const ctx = await startTestServer(t);

        const linked = await reset(ctx);

        assert.equal(linked.status, 200);
        assert.deepEqual(linked.json, {
            connection: 'needs_pairing',
            device_unlinked: true,
        });
        assert.equal(linked.headers.get('cache-control'), 'no-store');

        ctx.connection.resetBehavior = () =>
            Promise.resolve({ ok: true, deviceUnlinked: false });
        const notLinked = await reset(ctx);

        assert.equal(notLinked.status, 200);
        assert.deepEqual(notLinked.json, {
            connection: 'needs_pairing',
            device_unlinked: false,
        });
        assert.equal(ctx.connection.resetCalls, 2);
    });

    void test('sesi gagal dipindah → 500 reset_failed', async (t) => {
        const ctx = await startTestServer(t);
        ctx.connection.resetBehavior = () => Promise.resolve({ ok: false });

        const response = await reset(ctx);

        assert.equal(response.status, 500);
        assert.deepEqual(response.json, { error_code: 'reset_failed' });
    });

    void test('log tidak memuat QR, nomor, atau rahasia', async (t) => {
        const ctx = await startTestServer(t);
        ctx.connection.qr = '2@string-qr-rahasia,kunci-publik,kunci-privat';

        await reset(ctx);
        ctx.connection.resetBehavior = () => Promise.resolve({ ok: false });
        await reset(ctx);

        const output = ctx.logs.join('\n');

        assert.notEqual(output, '');
        assert.equal(output.includes('string-qr-rahasia'), false);
        assert.equal(output.includes(secret), false);
        assert.equal(output.includes(phone), false);
    });
});

void describe('OPS-01, DL-23: validasi body send-otp', () => {
    void test('JSON rusak atau bukan objek → 400 invalid_json', async (t) => {
        const ctx = await startTestServer(t);

        for (const body of ['{rusak', '[]', '"teks"', 'null', '']) {
            const response = await call(ctx, '/internal/messages/send-otp', {
                method: 'POST',
                body,
            });

            assert.equal(response.status, 400, body);
            assert.deepEqual(response.json, {
                state: 'failed',
                error_code: 'invalid_json',
            });
        }

        assert.equal(ctx.connection.calls.length, 0);
    });

    void test('request_id bukan UUID → 422 invalid_request_id tanpa memantulkan nilainya', async (t) => {
        const ctx = await startTestServer(t);
        const invalid = [
            'abc',
            '',
            123,
            null,
            '3f2b8c1e-6d4a-4b7e-9c10-2a5d7e8f9b0',
        ];

        for (const value of invalid) {
            const response = await sendOtp(ctx, { request_id: value });

            assert.equal(response.status, 422, String(value));
            assert.deepEqual(response.json, {
                state: 'failed',
                error_code: 'invalid_request_id',
            });
        }

        const missing = await call(ctx, '/internal/messages/send-otp', {
            method: 'POST',
            body: JSON.stringify({ phone, message }),
        });

        assert.equal(missing.status, 422);
        assert.equal(ctx.connection.calls.length, 0);
    });

    void test('phone bukan format 62 + 8 sampai 13 digit → 422 invalid_phone', async (t) => {
        const ctx = await startTestServer(t);
        const invalid = [
            '081234567890',
            '+6281234567890',
            '62 812 3456 7890',
            '6281234',
            '628123456789012345',
            'abc',
            '',
            62812345678,
        ];

        for (const value of invalid) {
            const response = await sendOtp(ctx, { phone: value });

            assert.equal(response.status, 422, String(value));
            assert.deepEqual(response.json, {
                request_id: requestId,
                state: 'failed',
                error_code: 'invalid_phone',
            });
        }

        // Batas pola 62 + 8 sampai 13 digit: 9 digit total ditolak, 10 dan 15 sah, 16 ditolak.
        assert.equal(
            (await sendOtp(ctx, { phone: '62' + '1'.repeat(7) })).status,
            422,
        );
        assert.equal(
            (
                await sendOtp(ctx, {
                    request_id: '11111111-1111-4111-8111-111111111111',
                    phone: '62' + '1'.repeat(8),
                })
            ).status,
            200,
        );
        assert.equal(
            (
                await sendOtp(ctx, {
                    request_id: '22222222-2222-4222-8222-222222222222',
                    phone: '62' + '1'.repeat(13),
                })
            ).status,
            200,
        );
        assert.equal(
            (
                await sendOtp(ctx, {
                    request_id: '33333333-3333-4333-8333-333333333333',
                    phone: '62' + '1'.repeat(14),
                })
            ).status,
            422,
        );
    });

    void test('message kosong, hanya spasi, atau bukan string → 422 invalid_message', async (t) => {
        const ctx = await startTestServer(t);

        for (const value of ['', '   ', 123, null]) {
            const response = await sendOtp(ctx, { message: value });

            assert.equal(response.status, 422, String(value));
            assert.deepEqual(response.json, {
                request_id: requestId,
                state: 'failed',
                error_code: 'invalid_message',
            });
        }

        const missing = await call(ctx, '/internal/messages/send-otp', {
            method: 'POST',
            body: JSON.stringify({ request_id: requestId, phone }),
        });

        assert.equal(missing.status, 422);
        assert.equal(ctx.connection.calls.length, 0);
    });

    void test('body lebih dari 16 KiB → 413 payload_too_large', async (t) => {
        const ctx = await startTestServer(t);

        const response = await call(ctx, '/internal/messages/send-otp', {
            method: 'POST',
            body: 'x'.repeat(maxBodyBytes + 1),
        });

        assert.equal(response.status, 413);
        assert.deepEqual(response.json, {
            state: 'failed',
            error_code: 'payload_too_large',
        });
        assert.equal(ctx.connection.calls.length, 0);
    });
});

void describe('OPS-01, OPS-03: pengiriman send-otp', () => {
    void test('sukses → 200 accepted_by_client dan pesan diteruskan apa adanya ke nomor', async (t) => {
        const ctx = await startTestServer(t);

        const response = await sendOtp(ctx);

        assert.equal(response.status, 200);
        assert.deepEqual(response.json, accepted);
        assert.deepEqual(ctx.connection.calls, [{ phone, message }]);
    });

    void test('koneksi disconnected atau needs_pairing → 503 connection_disconnected tanpa mengirim', async (t) => {
        const ctx = await startTestServer(t);
        const cases: [ConnectionState, string][] = [
            ['disconnected', 'disconnected'],
            ['needs_pairing', 'needs_pairing'],
        ];

        for (const [state, errorCode] of cases) {
            ctx.connection.state = state;
            const response = await sendOtp(ctx);

            assert.equal(response.status, 503, state);
            assert.deepEqual(
                response.json,
                {
                    request_id: requestId,
                    state: 'connection_disconnected',
                    error_code: errorCode,
                },
                state,
            );
        }

        assert.equal(ctx.connection.calls.length, 0);
    });

    void test('kegagalan kirim → 502 failed send_failed', async (t) => {
        const ctx = await startTestServer(t);
        ctx.connection.behavior = () => Promise.reject(new Error('gagal'));

        const response = await sendOtp(ctx);

        assert.equal(response.status, 502);
        assert.deepEqual(response.json, {
            request_id: requestId,
            state: 'failed',
            error_code: 'send_failed',
        });
    });

    void test('kirim yang tidak selesai dalam batas waktu → 504 failed send_timeout', async (t) => {
        const ctx = await startTestServer(t, { sendTimeoutMs: 20 });
        ctx.connection.behavior = () => new Promise<void>(() => undefined);

        const response = await sendOtp(ctx);

        assert.equal(response.status, 504);
        assert.deepEqual(response.json, {
            request_id: requestId,
            state: 'failed',
            error_code: 'send_timeout',
        });
    });
});

void describe('OPS-01, DL-23: idempotensi request_id (Map in-memory, TTL 10 menit)', () => {
    void test('request_id sama setelah sukses tidak mengirim pesan kedua dan memberi respons yang sama', async (t) => {
        const ctx = await startTestServer(t);

        const first = await sendOtp(ctx);
        const second = await sendOtp(ctx);

        assert.equal(first.status, 200);
        assert.equal(second.status, 200);
        assert.deepEqual(second.json, first.json);
        assert.equal(ctx.connection.calls.length, 1);
    });

    void test('request_id huruf besar dianggap sama dengan huruf kecil', async (t) => {
        const ctx = await startTestServer(t);

        await sendOtp(ctx);
        const second = await sendOtp(ctx, {
            request_id: requestId.toUpperCase(),
        });

        assert.equal(second.status, 200);
        assert.equal(ctx.connection.calls.length, 1);
    });

    void test('request_id sama dengan phone/message berbeda mengembalikan hasil pertama tanpa kirim', async (t) => {
        const ctx = await startTestServer(t);

        await sendOtp(ctx);
        const second = await sendOtp(ctx, {
            phone: '6285555555555',
            message: 'pesan lain',
        });

        assert.equal(second.status, 200);
        assert.deepEqual(second.json, accepted);
        assert.deepEqual(ctx.connection.calls, [{ phone, message }]);
    });

    void test('entri kedaluwarsa tepat saat now >= waktu sukses + 10 menit', async (t) => {
        const ctx = await startTestServer(t);

        await sendOtp(ctx);
        ctx.clock.nowMs = startMs + ttlMs - 1;
        await sendOtp(ctx);

        assert.equal(
            ctx.connection.calls.length,
            1,
            '599.999 ms masih tersimpan',
        );

        ctx.clock.nowMs = startMs + ttlMs;
        const after = await sendOtp(ctx);

        assert.equal(after.status, 200);
        assert.equal(
            ctx.connection.calls.length,
            2,
            '600.000 ms sudah kedaluwarsa',
        );
    });

    void test('kegagalan tidak disimpan: percobaan ulang dengan request_id sama benar-benar mengirim', async (t) => {
        const ctx = await startTestServer(t);
        ctx.connection.behavior = () =>
            ctx.connection.calls.length === 1
                ? Promise.reject(new Error('gagal sementara'))
                : Promise.resolve();

        const first = await sendOtp(ctx);
        const retry = await sendOtp(ctx);

        assert.equal(first.status, 502);
        assert.equal(retry.status, 200);
        assert.deepEqual(retry.json, accepted);
        assert.equal(ctx.connection.calls.length, 2);
    });

    void test('koneksi terputus tidak disimpan: setelah tersambung, request_id sama terkirim', async (t) => {
        const ctx = await startTestServer(t);
        ctx.connection.state = 'disconnected';

        const down = await sendOtp(ctx);
        ctx.connection.state = 'connected';
        const up = await sendOtp(ctx);

        assert.equal(down.status, 503);
        assert.equal(up.status, 200);
        assert.equal(ctx.connection.calls.length, 1);
    });

    void test('dua request bersamaan dengan request_id sama hanya mengirim sekali dan sama-sama sukses', async (t) => {
        const ctx = await startTestServer(t);
        let release: () => void = () => undefined;
        ctx.connection.behavior = () =>
            new Promise<void>((resolve) => {
                release = resolve;
            });

        const first = sendOtp(ctx);
        await until(() => ctx.connection.calls.length === 1);
        const second = sendOtp(ctx);
        // Request kedua sudah menempel ke pengiriman yang sedang berjalan.
        await until(() =>
            ctx.logs.some((line) => line.includes('send_otp_shared')),
        );
        release();

        const [one, two] = await Promise.all([first, second]);

        assert.equal(one.status, 200);
        assert.equal(two.status, 200);
        assert.deepEqual(two.json, one.json);
        assert.equal(ctx.connection.calls.length, 1);
    });
});

void describe('OPS-01, domains/12-whatsapp-service/backend.md §1: log tidak memuat isi pesan, nomor lengkap, atau rahasia', () => {
    void test('semua jalur (sukses, ulang, 401, 422, 503, 502) tidak membocorkan data sensitif', async (t) => {
        const ctx = await startTestServer(t);
        ctx.connection.qr = '2@string-qr-rahasia,kunci-publik,kunci-privat';

        await sendOtp(ctx);
        await sendOtp(ctx);
        await sendOtp(ctx, {}, { signature: 'b'.repeat(64) });
        await sendOtp(ctx, { phone: '0812' });
        await sendOtp(ctx, { message: '' });
        await call(ctx, '/internal/pairing-qr');
        await call(ctx, '/internal/health');
        ctx.connection.state = 'disconnected';
        await sendOtp(ctx, {
            request_id: '44444444-4444-4444-8444-444444444444',
        });
        ctx.connection.state = 'connected';
        ctx.connection.behavior = () =>
            Promise.reject(new Error(`gagal ${phone} ${message}`));
        await sendOtp(ctx, {
            request_id: '55555555-5555-4555-8555-555555555555',
        });

        const output = ctx.logs.join('\n');

        assert.notEqual(output, '');
        assert.equal(output.includes('RAHASIA-123456'), false, 'isi pesan/OTP');
        assert.equal(output.includes('Kode OTP'), false, 'isi pesan');
        assert.equal(output.includes(phone), false, 'nomor lengkap');
        assert.equal(output.includes(secret), false, 'secret');
        assert.equal(output.includes('string-qr-rahasia'), false, 'string QR');
        assert.equal(output.includes('gagal'), false, 'error.message');
        assert.equal(/[0-9a-f]{64}/.test(output), false, 'signature');
        assert.equal(
            output.includes('6281****7890'),
            true,
            'nomor tersamar tercatat',
        );
    });
});

void describe('OPS-01, D-196: konfigurasi saat start', () => {
    void test('menolak start bila secret kosong, tidak ada, atau hanya spasi', () => {
        for (const value of [undefined, '', '   ']) {
            assert.deepEqual(
                readConfig({ WHATSAPP_SERVICE_SECRET: value, PORT: '3001' }),
                { ok: false, errorCode: 'secret_missing' },
                String(value),
            );
        }
    });

    void test('PORT default 3001, boleh 1–65535, selain itu ditolak', () => {
        assert.deepEqual(readConfig({ WHATSAPP_SERVICE_SECRET: 'abc' }), {
            ok: true,
            secret: 'abc',
            port: 3001,
            host: '127.0.0.1',
        });
        assert.deepEqual(
            readConfig({ WHATSAPP_SERVICE_SECRET: 'abc', PORT: '4000' }),
            { ok: true, secret: 'abc', port: 4000, host: '127.0.0.1' },
        );

        for (const port of ['0', '65536', 'abc', '30.5', '-1', '3001x']) {
            assert.deepEqual(
                readConfig({ WHATSAPP_SERVICE_SECRET: 'abc', PORT: port }),
                { ok: false, errorCode: 'port_invalid' },
                port,
            );
        }
    });
});

// D-394 butir 4: HOST dari env; bawaan tetap 127.0.0.1 (DL-23), di container staging 0.0.0.0.
void describe('D-394: HOST dari environment', () => {
    void test('HOST tidak ada atau kosong → bawaan 127.0.0.1', () => {
        for (const value of [undefined, '']) {
            assert.deepEqual(
                readConfig({ WHATSAPP_SERVICE_SECRET: 'abc', HOST: value }),
                { ok: true, secret: 'abc', port: 3001, host: '127.0.0.1' },
                String(value),
            );
        }
    });

    void test('HOST alamat IPv4, IPv6, atau nama host dipakai apa adanya', () => {
        for (const host of ['0.0.0.0', '127.0.0.1', '::1', 'whatsapp']) {
            assert.deepEqual(
                readConfig({
                    WHATSAPP_SERVICE_SECRET: 'abc',
                    PORT: '4000',
                    HOST: host,
                }),
                { ok: true, secret: 'abc', port: 4000, host },
                host,
            );
        }
    });

    void test('HOST berisi spasi, skema, atau port ditolak host_invalid', () => {
        for (const host of [
            '   ',
            '0.0.0.0 ',
            'a b',
            'http://x',
            '0.0.0.0:3001',
        ]) {
            assert.deepEqual(
                readConfig({ WHATSAPP_SERVICE_SECRET: 'abc', HOST: host }),
                { ok: false, errorCode: 'host_invalid' },
                host,
            );
        }
    });

    void test('secret kosong tetap menang atas HOST yang salah', () => {
        assert.deepEqual(readConfig({ HOST: 'a b', PORT: '3001' }), {
            ok: false,
            errorCode: 'secret_missing',
        });
    });
});

// MT-T11.2-01 (OPS-02, D-241 butir 2): `GET /internal/health` = `{connection, account}`.
void describe('OPS-02, D-241: health memuat identitas akun pengirim', () => {
    void test('tersambung dengan akun → {connection, account: {phone, name}}', async (t) => {
        const ctx = await startTestServer(t);
        ctx.connection.account = {
            phone: '6281234567890',
            name: 'Klinik Edrizal',
        };

        const response = await call(ctx, '/internal/health');

        assert.equal(response.status, 200);
        assert.deepEqual(response.json, {
            connection: 'connected',
            account: { phone: '6281234567890', name: 'Klinik Edrizal' },
        });
    });

    void test('tidak tersambung → account null; field connection tetap persis', async (t) => {
        const ctx = await startTestServer(t);
        ctx.connection.state = 'needs_pairing';

        const response = await call(ctx, '/internal/health');

        assert.deepEqual(response.json, {
            connection: 'needs_pairing',
            account: null,
        });
    });

    void test('HMAC tetap wajib: health tanpa tanda tangan ditolak 401 tanpa account', async (t) => {
        const ctx = await startTestServer(t);
        ctx.connection.account = {
            phone: '6281234567890',
            name: 'Klinik Edrizal',
        };

        const response = await fetch(`${ctx.baseUrl}/internal/health`);
        const text = await response.text();

        assert.equal(response.status, 401);
        assert.equal(text.includes('6281234567890'), false);
        assert.equal(text.includes('Klinik Edrizal'), false);
    });

    void test('nomor dan nama akun tidak pernah masuk log server', async (t) => {
        const ctx = await startTestServer(t);
        ctx.connection.account = {
            phone: '6281234567890',
            name: 'Klinik Edrizal',
        };

        await call(ctx, '/internal/health');

        const text = ctx.logs.join('\n');
        assert.equal(text.includes('6281234567890'), false);
        assert.equal(text.includes('Klinik Edrizal'), false);
    });
});
