import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { databaseErrorFields, findRoute } from '../src/http-routes.ts';
import type { Route } from '../src/http-routes.ts';
import {
    call,
    json,
    signRequest,
    startRouteServer,
} from './support/http-client.ts';

// Harapan dari domains/12-whatsapp-service/backend.md §1 dan spec.md §4.1: urutan
// 404, 405, 413, 401, lalu rute; jawaban no-store; galat tanpa nilai masukan;
// D-751: bentuk tanda tangan ditentukan rute.
const T0 = Date.UTC(2026, 11, 18, 2, 0, 0);
const ID = '3f2b8c1e-6d4a-4b7e-9c10-2a5d7e8f9b01';
const MAX_BODY_BYTES = 16 * 1024;

function probeRoutes(calls: Record<string, string>[]): Route[] {
    const handle: Route['handle'] = ({ params }) => {
        calls.push(params);

        return Promise.resolve({ status: 200, body: { ok: true } });
    };

    return [
        { method: 'GET', pattern: '/internal/items/{item_id}', handle },
        { method: 'POST', pattern: '/internal/items/{item_id}/push', handle },
        {
            method: 'GET',
            pattern: '/internal/broken',
            handle: () => Promise.reject(new Error(`rusak ${ID}`)),
        },
    ];
}

void describe('domains/12-whatsapp-service/backend.md §1: pencocokan jalur', () => {
    const routes = probeRoutes([]);

    void test('segmen dinamis di-decode; jumlah segmen harus sama', () => {
        assert.deepEqual(
            findRoute(routes, '/internal/items/branch%3A3')?.params,
            { item_id: 'branch:3' },
        );
        assert.equal(
            findRoute(routes, '/internal/items/a/push')?.route.pattern,
            '/internal/items/{item_id}/push',
        );

        for (const path of [
            '/internal/items',
            '/internal/items/',
            '/internal/items//push',
            '/internal/items/a/b/push',
            '/internal/items/a/',
            '/internal/items/a/lain',
            '/lain/items/a',
            '',
        ]) {
            assert.equal(findRoute(routes, path), null, path);
        }
    });

    void test('segmen yang tidak bisa di-decode dianggap tidak ada', () => {
        assert.equal(findRoute(routes, '/internal/items/%E0%A4%A'), null);
        assert.equal(findRoute(routes, '/internal/items/%'), null);
    });
});

void describe('D-196: urutan pemeriksaan untuk rute dinamis', () => {
    void test('404 lebih dulu, lalu 405 dengan Allow, lalu 413, lalu 401', async (t) => {
        const calls: Record<string, string>[] = [];
        const server = await startRouteServer(t, T0, () => probeRoutes(calls));
        const unsigned = { signed: false };
        const tooLarge = {
            signed: false,
            body: 'x'.repeat(MAX_BODY_BYTES + 1),
        };

        const missing = await call(
            server,
            'POST',
            `/internal/items/${ID}/lain`,
            unsigned,
        );
        const broken = await call(server, 'GET', '/internal/items/%', unsigned);
        const method = await call(
            server,
            'GET',
            `/internal/items/${ID}/push`,
            unsigned,
        );
        const large = await call(
            server,
            'POST',
            `/internal/items/${ID}/push`,
            tooLarge,
        );
        const rejected = await call(
            server,
            'POST',
            `/internal/items/${ID}/push`,
            unsigned,
        );

        assert.deepEqual(
            [missing.status, missing.text],
            [404, '{"error_code":"not_found"}'],
        );
        assert.deepEqual(
            [broken.status, broken.text],
            [404, '{"error_code":"not_found"}'],
        );
        assert.deepEqual(
            [method.status, method.text, method.headers.get('allow')],
            [405, '{"error_code":"method_not_allowed"}', 'POST'],
        );
        assert.deepEqual(
            [large.status, large.text],
            [413, '{"error_code":"payload_too_large"}'],
        );
        assert.deepEqual(
            [rejected.status, rejected.text],
            [401, '{"error_code":"invalid_signature"}'],
        );
        assert.deepEqual(calls, [], 'rute tidak dijalankan');
    });

    void test('semua penolakan tanda tangan menjawab 401 dengan body sama persis', async (t) => {
        const calls: Record<string, string>[] = [];
        const server = await startRouteServer(t, T0, () => probeRoutes(calls));
        const now = Math.floor(T0 / 1000);
        const empty = Buffer.alloc(0);

        for (const options of [
            { signed: false },
            { signature: 'a'.repeat(64) },
            {
                signature: signRequest(
                    String(now),
                    empty,
                    { method: 'GET', path: `/internal/items/${ID}` },
                    'secret-lain',
                ),
            },
            { timestamp: String(now - 301) },
            { timestamp: String(now + 301) },
        ]) {
            const response = await call(
                server,
                'GET',
                `/internal/items/${ID}`,
                options,
            );

            assert.equal(response.status, 401);
            assert.equal(response.text, '{"error_code":"invalid_signature"}');
        }

        assert.deepEqual(calls, []);
        assert.equal(
            (
                await call(server, 'GET', `/internal/items/${ID}`, {
                    timestamp: String(now - 300),
                })
            ).status,
            200,
            'pembanding: 300 detik diterima',
        );
    });

    void test('jawaban no-store; galat tak terduga 500 internal_error; log memuat pola jalur tanpa nilai masukan', async (t) => {
        const server = await startRouteServer(t, T0, () => probeRoutes([]));

        const ok = await call(server, 'GET', `/internal/items/${ID}`);
        const broken = await call(server, 'GET', '/internal/broken');
        await call(server, 'GET', `/internal/items/${ID}`, { signed: false });

        assert.equal(ok.headers.get('cache-control'), 'no-store');
        assert.equal(broken.status, 500);
        assert.deepEqual(json(broken), { error_code: 'internal_error' });

        const output = server.logs.join('\n');

        assert.equal(output.includes('/internal/items/{item_id}'), true);
        assert.equal(output.includes(ID), false);
    });
});

void describe('D-751: bentuk tanda tangan ditentukan rute', () => {
    const OTP_REQUEST = JSON.stringify({
        request_id: ID,
        phone: '6281234567890',
        message: 'Kode pemulihan 482913.',
    });

    void test('empat rute lama: bentuk baru ditolak, bentuk lama tetap diterima', async (t) => {
        const server = await startRouteServer(t, T0, () => probeRoutes([]));

        for (const [method, path, body] of [
            ['GET', '/internal/health', undefined],
            ['GET', '/internal/pairing-qr', undefined],
            ['POST', '/internal/pairing/reset', ''],
            ['POST', '/internal/messages/send-otp', OTP_REQUEST],
        ] as const) {
            const scoped = await call(server, method, path, { body });
            const legacy = await call(server, method, path, {
                body,
                signedAs: 'legacy',
            });

            assert.deepEqual(
                [scoped.status, scoped.text],
                [401, '{"error_code":"invalid_signature"}'],
                `${method} ${path} bentuk baru`,
            );
            assert.equal(legacy.status, 200, `${method} ${path} bentuk lama`);
        }

        assert.equal(server.sent.length, 1, 'OTP terkirim sekali');
    });

    void test('rute baru: bentuk lama, metode lain, jalur lain, atau query lain ditolak', async (t) => {
        const calls: Record<string, string>[] = [];
        const server = await startRouteServer(t, T0, () => probeRoutes(calls));
        const item = `/internal/items/${ID}`;

        for (const [path, signedAs] of [
            [item, 'legacy'],
            [item, { method: 'POST', path: item }],
            [item, { method: 'GET', path: '/internal/items/lain' }],
            [`${item}?x=1`, { method: 'GET', path: item }],
            [`${item}?x=2`, { method: 'GET', path: `${item}?x=1` }],
            [item, { method: 'GET', path: `${item}?x=1` }],
        ] as const) {
            const response = await call(server, 'GET', path, { signedAs });

            assert.deepEqual(
                [response.status, response.text],
                [401, '{"error_code":"invalid_signature"}'],
                `${path} ${JSON.stringify(signedAs)}`,
            );
        }

        assert.deepEqual(calls, [], 'rute tidak dijalankan');
        assert.equal(
            (await call(server, 'GET', `${item}?x=1`)).status,
            200,
            'pembanding: jalur dengan query yang sama diterima',
        );
    });

    void test('jalur ter-encode ditandatangani persis seperti dikirim', async (t) => {
        const calls: Record<string, string>[] = [];
        const server = await startRouteServer(t, T0, () => probeRoutes(calls));
        const sent = '/internal/items/branch%3A3';

        const decoded = await call(server, 'GET', sent, {
            signedAs: { method: 'GET', path: '/internal/items/branch:3' },
        });
        const exact = await call(server, 'GET', sent, {
            signedAs: { method: 'GET', path: sent },
        });

        assert.equal(decoded.status, 401);
        assert.equal(exact.status, 200);
        assert.deepEqual(calls, [{ item_id: 'branch:3' }]);
    });
});

void describe('D-752: kode galat database di log tanpa pesannya', () => {
    const withCode = (code: unknown): Error =>
        Object.assign(new Error(`galat berisi 6281234567890 dan sandi`), {
            code,
        });

    void test('kode huruf besar, angka, dan garis bawah dicatat berdampingan dengan kelas galat', () => {
        for (const code of [
            'ECONNREFUSED',
            'HANDSHAKE_NO_SSL_SUPPORT',
            'PUBLIC_KEY_RETRIEVAL_NOT_ALLOWED',
            'ER_ACCESS_DENIED_ERROR',
            'ERR_TLS_CERT_ALTNAME_INVALID',
        ]) {
            assert.deepEqual(databaseErrorFields(withCode(code)), {
                error_class: 'Error',
                error_code: code,
            });
        }
    });

    void test('kode yang tidak cocok pola dihilangkan: huruf kecil, spasi, kosong, terlalu panjang, bukan teks', () => {
        for (const code of [
            'econnrefused',
            'ER ACCESS DENIED',
            'Akses ditolak untuk 6281234567890',
            '',
            'A'.repeat(65),
            42,
            null,
            undefined,
        ]) {
            assert.deepEqual(
                databaseErrorFields(withCode(code)),
                { error_class: 'Error' },
                String(code),
            );
        }
    });

    void test('pesan galat tidak pernah ikut; yang bukan galat memakai unknown', () => {
        const fields = databaseErrorFields(withCode('ECONNREFUSED'));

        assert.equal(JSON.stringify(fields).includes('6281234567890'), false);
        assert.deepEqual(databaseErrorFields('teks'), {
            error_class: 'unknown',
        });
        assert.deepEqual(databaseErrorFields(null), {
            error_class: 'unknown',
        });
    });
});
