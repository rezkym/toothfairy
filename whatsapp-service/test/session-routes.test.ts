import assert from 'node:assert/strict';
import { describe, test } from 'node:test';
import type { TestContext } from 'node:test';

import type {
    SessionCommandResult,
    SessionRegistry,
    SessionSummary,
} from '../src/session-registry.ts';
import { createSessionRoutes } from '../src/session-routes.ts';
import { renderQrDataUrl } from '../src/server.ts';
import type {
    ConnectionState,
    StartedConnection,
} from '../src/whatsapp-connection.ts';
import {
    call,
    callRawPath,
    json,
    signRequest,
    startRouteServer,
} from './support/http-client.ts';
import type { TestServer } from './support/http-client.ts';

// Harapan dari domains/12-whatsapp-service/backend.md §1 dan spec.md §4.1, §4.10,
// D-743, D-751.
// Registry palsu: perilaku registry nyata diuji di session-registry.test.ts.
const T0 = Date.UTC(2026, 11, 18, 2, 0, 0);
const QR = '2@string-qr-rahasia,kunci-publik,kunci-privat';
const ACCOUNT = { phone: '6281200001111', name: 'Klinik Cabang Tiga' };
const PNG_PREFIX = 'data:image/png;base64,';

type FakeSession = { state: ConnectionState; qr: string | null };

type Harness = {
    server: TestServer;
    sessions: Map<string, FakeSession>;
    commands: string[];
    result: { next: SessionCommandResult | null };
};

async function start(
    t: TestContext,
    renderQr: (qr: string) => Promise<string> = renderQrDataUrl,
): Promise<Harness> {
    const sessions = new Map<string, FakeSession>([
        ['main', { state: 'connected', qr: null }],
        ['branch:3', { state: 'needs_pairing', qr: QR }],
    ]);
    const commands: string[] = [];
    const result: Harness['result'] = { next: null };
    const isValid = (key: string): boolean =>
        /^(main|branch:[1-9]\d{0,19})$/.test(key);
    const connectionOf = (session: FakeSession): StartedConnection => ({
        getState: () => session.state,
        getQr: () => session.qr,
        getAccount: () => null,
        getLastConnectedAt: () => null,
        sendText: () => Promise.resolve(),
        resetPairing: () => Promise.resolve({ ok: false }),
        discardSession: () => Promise.resolve({ ok: false }),
        stop: () => Promise.resolve(),
    });
    const registry: SessionRegistry = {
        start: () => Promise.resolve({ ok: true }),
        stop: () => Promise.resolve(),
        get: (key) => {
            const session = sessions.get(key);

            return session === undefined ? null : connectionOf(session);
        },
        list: () =>
            [...sessions].map(([key, session]) => ({
                key: key as SessionSummary['key'],
                state: session.state,
                account: key === 'main' ? ACCOUNT : null,
                lastConnectedAt:
                    key === 'main' ? new Date('2026-12-18T01:00:00Z') : null,
            })),
        reset: (key) => {
            commands.push(`reset ${key}`);

            if (!isValid(key)) {
                return Promise.resolve({ ok: false, notFound: true });
            }

            if (result.next !== null) {
                return Promise.resolve(result.next);
            }

            const existed = sessions.has(key);
            sessions.set(key, {
                state: existed ? 'needs_pairing' : 'disconnected',
                qr: null,
            });

            return Promise.resolve({ ok: true, deviceUnlinked: existed });
        },
        remove: (key) => {
            commands.push(`remove ${key}`);

            if (!sessions.has(key)) {
                return Promise.resolve({ ok: false, notFound: true });
            }

            if (result.next !== null) {
                return Promise.resolve(result.next);
            }

            sessions.delete(key);

            return Promise.resolve({ ok: true, deviceUnlinked: true });
        },
    };
    const server = await startRouteServer(t, T0, ({ log }) =>
        createSessionRoutes({ registry, renderQr, log }),
    );

    return { server, sessions, commands, result };
}

void describe('OPS-02: GET /internal/sessions', () => {
    void test('daftar sesi dengan akun dan waktu tersambung terakhir ISO atau null', async (t) => {
        const h = await start(t);

        const response = await call(h.server, 'GET', '/internal/sessions');

        assert.equal(response.status, 200);
        assert.deepEqual(json(response), {
            sessions: [
                {
                    key: 'main',
                    connection: 'connected',
                    account: ACCOUNT,
                    last_connected_at: '2026-12-18T01:00:00.000Z',
                },
                {
                    key: 'branch:3',
                    connection: 'needs_pairing',
                    account: null,
                    last_connected_at: null,
                },
            ],
        });
        assert.equal(response.headers.get('cache-control'), 'no-store');
    });
});

void describe('OPS-04: GET /internal/sessions/{key}/pairing-qr', () => {
    void test('QR sesi itu sebagai data URL PNG; null bila belum ada', async (t) => {
        const h = await start(t);

        const branch = await call(
            h.server,
            'GET',
            '/internal/sessions/branch:3/pairing-qr',
        );
        const main = await call(
            h.server,
            'GET',
            '/internal/sessions/main/pairing-qr',
        );

        assert.equal(branch.status, 200);
        assert.deepEqual(json(branch), { qr: await renderQrDataUrl(QR) });
        assert.equal(
            (json(branch) as { qr: string }).qr.startsWith(PNG_PREFIX),
            true,
        );
        assert.deepEqual(json(main), { qr: null });
    });

    void test('sesi tidak ada: 404 session_not_found; QR gagal dibuat: 500 qr_render_failed tanpa QR di log', async (t) => {
        const h = await start(t, () =>
            Promise.reject(new Error(`rusak ${QR}`)),
        );

        const missing = await call(
            h.server,
            'GET',
            '/internal/sessions/branch:9/pairing-qr',
        );
        const broken = await call(
            h.server,
            'GET',
            '/internal/sessions/branch%3A3/pairing-qr',
        );

        assert.equal(missing.status, 404);
        assert.equal(missing.text, '{"error_code":"session_not_found"}');
        assert.equal(broken.status, 500);
        assert.equal(broken.text, '{"error_code":"qr_render_failed"}');
        assert.equal(
            h.server.logs.some((line) => line.includes('qr_render_failed')),
            true,
        );
        assert.equal(h.server.logs.join('\n').includes('string-qr'), false);
    });
});

void describe('D-743: POST /internal/sessions/{key}/reset', () => {
    void test('sesi yang ada: needs_pairing; cabang baru dibuat dan menjawab keadaan sebenarnya', async (t) => {
        const h = await start(t);

        const existing = await call(
            h.server,
            'POST',
            '/internal/sessions/branch:3/reset',
        );
        const created = await call(
            h.server,
            'POST',
            '/internal/sessions/branch:7/reset',
        );

        assert.equal(existing.status, 200);
        assert.deepEqual(json(existing), {
            key: 'branch:3',
            connection: 'needs_pairing',
            device_unlinked: true,
        });
        assert.equal(created.status, 200);
        assert.deepEqual(json(created), {
            key: 'branch:7',
            connection: 'disconnected',
            device_unlinked: false,
        });
        assert.equal(h.sessions.has('branch:7'), true);
    });

    void test('gagal memindah sesi: 500 reset_failed', async (t) => {
        const h = await start(t);
        h.result.next = { ok: false };

        const response = await call(
            h.server,
            'POST',
            '/internal/sessions/branch:3/reset',
        );

        assert.equal(response.status, 500);
        assert.equal(response.text, '{"error_code":"reset_failed"}');
    });
});

void describe('D-743: DELETE /internal/sessions/{key}', () => {
    void test('dihapus: 200 dengan device_unlinked; tidak ada: 404; gagal: 500 delete_failed', async (t) => {
        const h = await start(t);

        const removed = await call(
            h.server,
            'DELETE',
            '/internal/sessions/branch:3',
        );
        const missing = await call(
            h.server,
            'DELETE',
            '/internal/sessions/branch:3',
        );
        h.result.next = { ok: false };
        const failed = await call(
            h.server,
            'DELETE',
            '/internal/sessions/main',
        );

        assert.equal(removed.status, 200);
        assert.deepEqual(json(removed), {
            key: 'branch:3',
            device_unlinked: true,
        });
        assert.equal(missing.status, 404);
        assert.equal(missing.text, '{"error_code":"session_not_found"}');
        assert.equal(failed.status, 500);
        assert.equal(failed.text, '{"error_code":"delete_failed"}');
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.10: kunci sesi tidak sah', () => {
    void test('kunci ter-encode yang tidak sah: 404 session_not_found tanpa menyentuh sesi lain', async (t) => {
        const h = await start(t);

        for (const key of ['branch%3A1%2F..%2Fmain', 'branch:0', 'MAIN']) {
            for (const [method, suffix] of [
                ['GET', '/pairing-qr'],
                ['POST', '/reset'],
                ['DELETE', ''],
            ] as const) {
                const response = await call(
                    h.server,
                    method,
                    `/internal/sessions/${key}${suffix}`,
                );

                assert.equal(response.status, 404, `${method} ${key}`);
                assert.equal(
                    response.text,
                    '{"error_code":"session_not_found"}',
                );
            }
        }

        assert.deepEqual([...h.sessions.keys()], ['main', 'branch:3']);
    });

    void test('jalur mentah branch:1/../main: 404 not_found, tidak ada perintah sampai ke registry', async (t) => {
        const h = await start(t);

        for (const [method, suffix] of [
            ['POST', '/reset'],
            ['DELETE', ''],
        ] as const) {
            const response = await callRawPath(
                h.server,
                method,
                `/internal/sessions/branch:1/../main${suffix}`,
            );

            assert.equal(response.status, 404);
            assert.equal(response.text, '{"error_code":"not_found"}');
        }

        assert.deepEqual(h.commands, []);
    });
});

void describe('D-751, Contoh A: tanda tangan satu perintah tidak berlaku di perintah lain', () => {
    void test('tanda tangan perintah lain ditolak di keempat rute sesi dan sesi tetap utuh', async (t) => {
        const h = await start(t);
        const timestamp = String(Math.floor(T0 / 1000));
        const list = '/internal/sessions';
        const qr = '/internal/sessions/main/pairing-qr';

        for (const [source, method, path] of [
            [list, 'DELETE', '/internal/sessions/main'],
            [list, 'POST', '/internal/sessions/main/reset'],
            [qr, 'GET', list],
            [list, 'GET', qr],
        ] as const) {
            const signature = signRequest(timestamp, Buffer.alloc(0), {
                method: 'GET',
                path: source,
            });
            const stolen = { timestamp, signature };

            assert.equal(
                (await call(h.server, 'GET', source, stolen)).status,
                200,
                `pembanding: sah di ${source}`,
            );
            const response = await call(h.server, method, path, stolen);

            assert.deepEqual(
                [response.status, response.text],
                [401, '{"error_code":"invalid_signature"}'],
                `${method} ${path}`,
            );
        }

        assert.deepEqual(h.commands, []);
        assert.deepEqual([...h.sessions.keys()], ['main', 'branch:3']);
        assert.equal(h.sessions.get('main')?.state, 'connected');
    });

    void test('bentuk lama ditolak di keempat rute sesi', async (t) => {
        const h = await start(t);

        for (const [method, path] of [
            ['GET', '/internal/sessions'],
            ['GET', '/internal/sessions/branch:3/pairing-qr'],
            ['POST', '/internal/sessions/branch:3/reset'],
            ['DELETE', '/internal/sessions/branch:3'],
        ] as const) {
            const response = await call(h.server, method, path, {
                signedAs: 'legacy',
            });

            assert.deepEqual(
                [response.status, response.text],
                [401, '{"error_code":"invalid_signature"}'],
                `${method} ${path}`,
            );
        }

        assert.deepEqual(h.commands, []);
    });

    void test('tanda tangan perintah untuk cabang 3 ditolak bila dipakai untuk nomor utama', async (t) => {
        const h = await start(t);

        for (const [method, suffix] of [
            ['POST', '/reset'],
            ['DELETE', ''],
        ] as const) {
            const response = await call(
                h.server,
                method,
                `/internal/sessions/main${suffix}`,
                {
                    signedAs: {
                        method,
                        path: `/internal/sessions/branch:3${suffix}`,
                    },
                },
            );

            assert.equal(response.status, 401, `${method} ${suffix}`);
        }

        assert.deepEqual(h.commands, []);
        assert.equal(h.sessions.get('main')?.state, 'connected');
    });
});

void describe('04-security-privacy.md §Privasi (WhatsApp): log rute sesi', () => {
    void test('tanpa nomor, nama akun, atau QR', async (t) => {
        const h = await start(t);

        await call(h.server, 'GET', '/internal/sessions');
        await call(h.server, 'GET', '/internal/sessions/branch:3/pairing-qr');
        await call(h.server, 'POST', '/internal/sessions/branch:3/reset');
        await call(h.server, 'DELETE', '/internal/sessions/main');

        const output = h.server.logs.join('\n');

        assert.equal(output.includes('/internal/sessions/{key}/reset'), true);
        assert.equal(output.includes(ACCOUNT.phone), false);
        assert.equal(output.includes(ACCOUNT.name), false);
        assert.equal(output.includes('string-qr'), false);
    });
});
