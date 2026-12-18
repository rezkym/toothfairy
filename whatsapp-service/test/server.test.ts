import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import type { Route } from '../src/http-routes.ts';
import { readConfig, renderQrDataUrl } from '../src/server.ts';
import {
    call,
    json,
    signRequest,
    startRouteServer,
    TEST_SECRET,
} from './support/http-client.ts';

const startMs = 1_800_000_000_000;

void test('OPS-04: QR sesi memakai data URL dengan delapan byte awal PNG', async () => {
    const qr = await renderQrDataUrl('2@contoh-string-qr-baileys,kunci,kunci');
    const prefix = 'data:image/png;base64,';

    assert.equal(qr.startsWith(prefix), true);
    assert.deepEqual(
        [...Buffer.from(qr.slice(prefix.length), 'base64').subarray(0, 8)],
        [0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a],
    );
});

void describe('OPS-01: routing', () => {
    const path = '/internal/messages';
    const routes: Route[] = [
        {
            method: 'POST',
            pattern: path,
            handle: () => Promise.resolve({ status: 202, body: {} }),
        },
    ];

    void test('path tak dikenal menjawab 404 tanpa memeriksa signature', async (t) => {
        const server = await startRouteServer(t, startMs, () => []);
        const response = await call(server, 'GET', '/internal/lain', {
            signed: false,
        });

        assert.equal(response.status, 404);
        assert.deepEqual(json(response), { error_code: 'not_found' });
    });

    void test('method salah pada path dikenal menjawab 405 dengan header Allow', async (t) => {
        const server = await startRouteServer(t, startMs, () => routes);

        for (const method of ['GET', 'DELETE']) {
            const response = await call(server, method, path);

            assert.equal(response.status, 405);
            assert.equal(response.headers.get('allow'), 'POST');
            assert.deepEqual(json(response), {
                error_code: 'method_not_allowed',
            });
        }
    });

    void test('body yang berubah ditolak tanpa membocorkan data di log', async (t) => {
        const body = '{"message":"Kode OTP 482913","phone":"6281234567890"}';
        const server = await startRouteServer(t, startMs, () => routes);
        const signature = signRequest(
            String(startMs / 1000),
            Buffer.from(body),
            {
                method: 'POST',
                path,
            },
        );
        const rejected = await call(server, 'POST', path, {
            body: body + ' ',
            signature,
        });

        assert.equal(rejected.status, 401);
        assert.deepEqual(json(rejected), { error_code: 'invalid_signature' });
        const accepted = await call(server, 'POST', path, { body, signature });

        assert.equal(accepted.status, 202);
        assert.equal(
            accepted.headers.get('content-type'),
            'application/json; charset=utf-8',
        );
        assert.equal(accepted.headers.get('cache-control'), 'no-store');
        const output = server.logs.join('\n');

        assert.notEqual(output, '');
        for (const value of [
            TEST_SECRET,
            signature,
            '482913',
            'Kode OTP',
            '6281234567890',
        ]) {
            assert.equal(output.includes(value), false);
        }
        assert.equal(/[0-9a-f]{64}/.test(output), false);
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
