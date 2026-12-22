import assert from 'node:assert/strict';
import { randomInt } from 'node:crypto';
import { after, before, beforeEach, describe, test } from 'node:test';
import type { TestContext } from 'node:test';

import { createDatabasePool, ensureSchema } from '../src/database.ts';
import { createMessageStore } from '../src/message-store.ts';
import type { MessageStore } from '../src/message-store.ts';
import { createQueueRoutes } from '../src/queue-routes.ts';
import {
    call,
    json,
    signRequest,
    startRouteServer,
} from './support/http-client.ts';
import type { CallResult, TestServer } from './support/http-client.ts';
import { claimHead } from './support/claim-head.ts';
import {
    deleteRowsOfSenders,
    holdFailInterruptedLock,
    openTestPool,
    TEST_DATABASE,
} from './support/test-database.ts';

// Harapan dari domains/12-whatsapp-service/backend.md §1 dan spec.md §4.1, §4.10,
// §4.13 (Contoh A, C, D), D-745, D-746, D-751. Store dan database nyata, jam disuntik.
// 18 Des 2026 09.00.00 WIB = 02.00.00 UTC.
const T0 = Date.UTC(2026, 11, 18, 2, 0, 0);
const SECOND = 1_000;
const PHONE = '6281234567890';
const OTP_CODE = '482913';
const OTP_BODY = `Kode pemulihan ${OTP_CODE}. Jangan berikan kode ini.`;
const NOTIFICATION_BODY = 'Jadwal Budi berubah ke 19 Des 2026 10.00.';
const UNKNOWN_ID = 'ffffffff-ffff-4fff-8fff-ffffffffffff';

// UUID tetap per urutan; barisnya dihapus sebelum tiap test.
function uuid(index: number): string {
    return `aaaaaaaa-0000-4000-8000-${String(index).padStart(12, '0')}`;
}

const pool = openTestPool();
const store = createMessageStore(pool);
// Kunci cabang sah dengan id acak per berkas.
const branchPrefix = `branch:${randomInt(100_000_000, 999_999_999)}`;
const BRANCH = `${branchPrefix}1`;
const OTHER_BRANCH = `${branchPrefix}2`;
let releaseLock: () => Promise<void> = () => Promise.resolve();

async function clean(): Promise<void> {
    await deleteRowsOfSenders(pool, 'main');
    await deleteRowsOfSenders(pool, branchPrefix);
}

before(async () => {
    await ensureSchema(pool);
    releaseLock = await holdFailInterruptedLock(pool);
});

beforeEach(clean);

after(async () => {
    await clean();
    await releaseLock();
    await pool.end();
});

type Harness = { server: TestServer; sessions: Set<string>; wakes: number[] };

async function start(
    t: TestContext,
    options: { store?: MessageStore } = {},
): Promise<Harness> {
    const sessions = new Set(['main', BRANCH, OTHER_BRANCH]);
    const wakes: number[] = [];
    const server = await startRouteServer(t, T0, ({ clock, log }) =>
        createQueueRoutes({
            store: options.store ?? store,
            hasSession: (key) => sessions.has(key),
            wake: () => {
                wakes.push(clock.now);
            },
            nowMs: () => clock.now,
            log,
        }),
    );

    return { server, sessions, wakes };
}

function payload(overrides: Record<string, unknown> = {}): string {
    return JSON.stringify({
        request_id: uuid(1),
        sender: BRANCH,
        kind: 'notification',
        phone: PHONE,
        message: NOTIFICATION_BODY,
        ...overrides,
    });
}

function enqueue(
    h: Harness,
    overrides: Record<string, unknown> = {},
): Promise<CallResult> {
    return call(h.server, 'POST', '/internal/messages', {
        body: payload(overrides),
    });
}

async function countRows(): Promise<number> {
    const [rows] = await pool.query(
        "SELECT COUNT(*) AS total FROM outbound_messages WHERE sender = 'main' OR sender LIKE ?",
        [`${branchPrefix}%`],
    );

    return (rows as { total: number }[])[0]?.total ?? -1;
}

void test('D-816: jalur send-otp hanya cocok dengan pola status, tanpa pengiriman', async (t) => {
    const h = await start(t);
    const path = '/internal/messages/send-otp';
    const body = JSON.stringify({
        request_id: uuid(9),
        phone: PHONE,
        message: OTP_BODY,
    });

    for (const options of [
        { body, signedAs: 'legacy' },
        { body },
        { body, signed: false },
    ] as const) {
        const result = await call(h.server, 'POST', path, options);

        assert.deepEqual(
            [result.status, result.text, result.headers.get('allow')],
            [405, '{"error_code":"method_not_allowed"}', 'GET'],
        );
    }

    const status = await call(h.server, 'GET', path);
    const rejected = await call(h.server, 'GET', path, { signedAs: 'legacy' });

    assert.deepEqual(
        [status.status, status.text],
        [404, '{"error_code":"message_not_found"}'],
    );
    assert.deepEqual(
        [rejected.status, rejected.text],
        [401, '{"error_code":"invalid_signature"}'],
    );
    assert.equal(await countRows(), 0);
    assert.deepEqual(h.wakes, []);
});

void describe('D-745: POST /internal/messages', () => {
    void test('OTP menerima 62 diikuti 8 sampai 13 digit dan menolak UUID terpotong', async (t) => {
        const h = await start(t);
        const otp = { sender: 'main', kind: 'otp', message: OTP_BODY };
        const invalidId = await enqueue(h, {
            ...otp,
            request_id: uuid(1).slice(0, -1),
        });

        assert.equal(invalidId.status, 422);
        assert.deepEqual(json(invalidId), { error_code: 'invalid_request_id' });

        for (const phone of [
            '62 812 3456 7890',
            '628123456789012345',
            'abc',
            '',
            '62' + '1'.repeat(7),
            '62' + '1'.repeat(14),
        ]) {
            const response = await enqueue(h, { ...otp, phone });

            assert.equal(response.status, 422);
            assert.deepEqual(json(response), { error_code: 'invalid_phone' });
        }

        assert.equal(await countRows(), 0);
        for (const length of [8, 13]) {
            const response = await enqueue(h, {
                ...otp,
                request_id: uuid(length),
                phone: '62' + '1'.repeat(length),
            });

            assert.equal(response.status, 202);
        }
        assert.equal(await countRows(), 2);
    });

    void test('diterima: 202 queued dengan jadwal ISO UTC, tersimpan, dispatcher dibangunkan', async (t) => {
        const h = await start(t);

        const response = await enqueue(h);

        assert.equal(response.status, 202);
        assert.deepEqual(json(response), {
            request_id: uuid(1),
            state: 'queued',
            scheduled_at: '2026-12-18T02:00:00.000Z',
        });
        assert.equal(response.headers.get('cache-control'), 'no-store');
        assert.equal(h.wakes.length, 1);

        const claimed = await claimHead(store, BRANCH, true, T0);

        assert.equal(claimed?.phone, PHONE);
        assert.equal(claimed?.body, NOTIFICATION_BODY);
        assert.equal(claimed?.kind, 'notification');
    });

    void test('Contoh A: titip dua kali dengan request_id sama dijawab sama persis dan tersimpan sekali', async (t) => {
        const h = await start(t);

        const first = await enqueue(h);
        h.server.clock.now = T0 + 30 * SECOND;
        const again = await enqueue(h, { request_id: uuid(1).toUpperCase() });
        const parallel = await Promise.all(
            [1, 2, 3].map(() => enqueue(h, { request_id: uuid(2) })),
        );

        assert.equal(again.status, 202);
        assert.equal(again.text, first.text);
        assert.equal(new Set(parallel.map((item) => item.text)).size, 1);
        assert.deepEqual(
            parallel.map((item) => item.status),
            [202, 202, 202],
        );
        assert.equal(await countRows(), 2);
    });

    void test('jawaban tetap sama setelah pesan terkirim, store dibuat ulang, dan sesinya tidak ada lagi', async (t) => {
        const h = await start(t);
        const first = await enqueue(h);
        await claimHead(store, BRANCH, true, T0);
        await store.markAccepted(uuid(1), T0 + SECOND);

        const otherPool = openTestPool();
        t.after(() => otherPool.end());
        const restarted = await start(t, {
            store: createMessageStore(otherPool),
        });
        restarted.sessions.clear();
        restarted.server.clock.now = T0 + 60 * SECOND;

        const again = await enqueue(restarted);

        assert.equal(again.status, 202);
        assert.equal(again.text, first.text);
        assert.equal(await countRows(), 1);
    });

    void test('JSON rusak atau bukan objek: 400 invalid_json', async (t) => {
        const h = await start(t);

        for (const body of ['{rusak', '[]', '"teks"', 'null', '']) {
            const response = await call(
                h.server,
                'POST',
                '/internal/messages',
                { body },
            );

            assert.equal(response.status, 400, body);
            assert.equal(response.text, '{"error_code":"invalid_json"}', body);
        }
    });

    void test('tiap isian yang salah: 422 dengan kodenya, tanpa memantulkan nilai dan tanpa menyimpan', async (t) => {
        const h = await start(t);
        const cases: [string, unknown[], string][] = [
            ['request_id', ['abc', '', 123, null], 'invalid_request_id'],
            [
                'sender',
                ['branch:0', 'branch:1/../main', 'MAIN', '', 3, null],
                'invalid_sender',
            ],
            ['kind', ['sms', '', 1, null], 'invalid_kind'],
            [
                'phone',
                ['081234567890', '+6281234567890', '6281234', 62812345678],
                'invalid_phone',
            ],
            ['message', ['', '   ', 123, null], 'invalid_message'],
        ];

        for (const [field, values, errorCode] of cases) {
            for (const value of [...values, undefined]) {
                const response = await enqueue(h, { [field]: value });
                const label = `${field}=${JSON.stringify(value)}`;

                assert.equal(response.status, 422, label);
                assert.equal(
                    response.text,
                    `{"error_code":"${errorCode}"}`,
                    label,
                );
            }
        }

        assert.equal(await countRows(), 0);
        assert.deepEqual(h.wakes, []);
    });

    void test('domains/12-whatsapp-service/spec.md §4.10: OTP dari nomor cabang ditolak invalid_sender; OTP dari main dan pemberitahuan dari main diterima', async (t) => {
        const h = await start(t);

        const branch = await enqueue(h, { kind: 'otp', message: OTP_BODY });

        assert.equal(branch.status, 422);
        assert.equal(branch.text, '{"error_code":"invalid_sender"}');

        for (const [index, kind] of ['otp', 'notification'].entries()) {
            const response = await enqueue(h, {
                request_id: uuid(index + 1),
                sender: 'main',
                kind,
            });

            assert.equal(response.status, 202, kind);
        }
    });

    void test('cabang tanpa sesi: 422 session_not_found dan pesan tidak disimpan', async (t) => {
        const h = await start(t);
        h.sessions.delete(BRANCH);

        const response = await enqueue(h);

        assert.equal(response.status, 422);
        assert.equal(response.text, '{"error_code":"session_not_found"}');
        assert.equal(await countRows(), 0);
        assert.deepEqual(h.wakes, []);
    });
});

void describe('domains/12-whatsapp-service/backend.md §1: GET /internal/messages/{request_id}', () => {
    const status = (h: Harness, id: string): Promise<CallResult> =>
        call(h.server, 'GET', `/internal/messages/${id}`);

    void test('status untuk tiap state; diterima setelah gagal sekali tanpa error_code', async (t) => {
        const h = await start(t);
        const body = (
            state: string,
            attempt: number,
            error_code: string | null,
        ): unknown => ({ request_id: uuid(1), state, attempt, error_code });

        await enqueue(h);
        assert.deepEqual(
            json(await status(h, uuid(1).toUpperCase())),
            body('queued', 0, null),
        );

        await claimHead(store, BRANCH, true, T0);
        assert.deepEqual(
            json(await status(h, uuid(1))),
            body('attempted', 1, null),
        );

        await store.markRetry(uuid(1), T0 + 60 * SECOND, 'send_failed');
        assert.deepEqual(
            json(await status(h, uuid(1))),
            body('queued', 1, 'send_failed'),
        );

        await claimHead(store, BRANCH, true, T0 + 60 * SECOND);
        await store.markAccepted(uuid(1), T0 + 61 * SECOND);
        assert.deepEqual(
            json(await status(h, uuid(1))),
            body('accepted_by_client', 2, null),
        );

        for (const [index, state] of [
            'failed',
            'connection_disconnected',
        ].entries()) {
            const id = uuid(index + 2);
            const at = T0 + (70 + index * 10) * SECOND;
            h.server.clock.now = at;
            await enqueue(h, { request_id: id });
            await claimHead(store, BRANCH, true, at);
            await store.markFinal(
                id,
                state as 'failed' | 'connection_disconnected',
                'send_failed',
                at,
            );
            assert.deepEqual(json(await status(h, id)), {
                request_id: id,
                state,
                attempt: 1,
                error_code: 'send_failed',
            });
        }
    });

    void test('tidak dikenal atau bukan UUID: 404 message_not_found', async (t) => {
        const h = await start(t);

        for (const id of [UNKNOWN_ID, 'abc', '%20']) {
            const response = await status(h, id);

            assert.equal(response.status, 404, id);
            assert.equal(response.text, '{"error_code":"message_not_found"}');
        }
    });
});

void describe('D-571: GET /internal/queue', () => {
    const queue = (h: Harness, query: string): Promise<CallResult> =>
        call(h.server, 'GET', `/internal/queue${query}`);

    void test('urut giliran, hanya nomor itu, tanpa isi dan tanpa nomor lengkap', async (t) => {
        const h = await start(t);

        for (const index of [1, 2, 3]) {
            await enqueue(h, { request_id: uuid(index) });
        }

        await enqueue(h, { request_id: uuid(4), sender: OTHER_BRANCH });
        await claimHead(store, BRANCH, true, T0);
        await call(h.server, 'POST', `/internal/messages/${uuid(3)}/send-now`);

        const response = await queue(h, `?sender=${BRANCH}`);
        const item = (
            index: number,
            state: string,
            attempt: number,
            scheduled_at: string,
        ): unknown => ({
            request_id: uuid(index),
            kind: 'notification',
            sender: BRANCH,
            phone: '6281****7890',
            state,
            attempt,
            scheduled_at,
        });

        assert.equal(response.status, 200);
        assert.deepEqual(json(response), {
            messages: [
                item(1, 'attempted', 1, '2026-12-18T02:00:00.000Z'),
                item(3, 'queued', 0, '2026-12-18T02:00:04.000Z'),
                item(2, 'queued', 0, '2026-12-18T02:00:04.000Z'),
            ],
        });
        assert.equal(response.text.includes(PHONE), false);
        assert.equal(response.text.includes('Budi'), false);
    });

    void test('antrean kosong, juga untuk cabang tanpa sesi: daftar kosong', async (t) => {
        const h = await start(t);
        h.sessions.delete(BRANCH);

        const response = await queue(h, `?sender=${BRANCH}`);

        assert.equal(response.status, 200);
        assert.deepEqual(json(response), { messages: [] });
    });

    void test('sender tidak ada, tidak sah, atau ganda: 422 invalid_sender', async (t) => {
        const h = await start(t);

        for (const query of [
            '',
            '?sender=',
            '?sender=branch:0',
            '?sender=..%2Fmain',
            `?sender=main&sender=${BRANCH}`,
        ]) {
            const response = await queue(h, query);

            assert.equal(response.status, 422, query);
            assert.equal(response.text, '{"error_code":"invalid_sender"}');
        }
    });
});

void describe('D-746: POST /internal/messages/{request_id}/send-now', () => {
    const sendNow = (h: Harness, id: string): Promise<CallResult> =>
        call(h.server, 'POST', `/internal/messages/${id}/send-now`);

    void test('Contoh C: pesan ke-15 dari 20, lalu ke-10, jalan menurut urutan ditekan setelah jeda 4 dtk', async (t) => {
        const h = await start(t);

        for (let index = 1; index <= 20; index += 1) {
            await enqueue(h, { request_id: uuid(index) });
        }

        await claimHead(store, BRANCH, true, T0);
        h.server.clock.now = T0 + SECOND;
        const wakesBefore = h.wakes.length;
        const first = await sendNow(h, uuid(15));
        h.server.clock.now = T0 + 2 * SECOND;
        await sendNow(h, uuid(10));

        assert.equal(first.status, 200);
        assert.deepEqual(json(first), {
            request_id: uuid(15),
            state: 'queued',
            scheduled_at: '2026-12-18T02:00:04.000Z',
        });
        assert.equal(h.wakes.length, wakesBefore + 2);
        assert.equal(await claimHead(store, BRANCH, true, T0 + 3_999), null);

        const order: (string | undefined)[] = [];

        for (const seconds of [4, 8, 12]) {
            order.push(
                (await claimHead(store, BRANCH, true, T0 + seconds * SECOND))
                    ?.requestId,
            );
        }

        assert.deepEqual(order, [uuid(15), uuid(10), uuid(2)]);
    });

    void test('OTP di nomor utama tetap lebih dulu daripada pesan yang dimajukan', async (t) => {
        const h = await start(t);

        for (const index of [1, 2]) {
            await enqueue(h, { request_id: uuid(index), sender: 'main' });
        }

        await claimHead(store, 'main', true, T0);
        await sendNow(h, uuid(2));
        await enqueue(h, {
            request_id: uuid(3),
            sender: 'main',
            kind: 'otp',
            message: OTP_BODY,
        });

        assert.equal(
            (await claimHead(store, 'main', true, T0 + 4 * SECOND))?.requestId,
            uuid(3),
        );
        assert.equal(
            (await claimHead(store, 'main', true, T0 + 8 * SECOND))?.requestId,
            uuid(2),
        );
    });

    void test('pesan attempted dan final: 409 message_not_waiting; tidak dikenal atau bukan UUID: 404', async (t) => {
        const h = await start(t);
        await enqueue(h);
        await claimHead(store, BRANCH, true, T0);
        const attempted = await sendNow(h, uuid(1));
        await store.markAccepted(uuid(1), T0 + SECOND);
        const final = await sendNow(h, uuid(1));

        for (const response of [attempted, final]) {
            assert.equal(response.status, 409);
            assert.equal(response.text, '{"error_code":"message_not_waiting"}');
        }

        for (const id of [UNKNOWN_ID, 'abc']) {
            const response = await sendNow(h, id);

            assert.equal(response.status, 404, id);
            assert.equal(response.text, '{"error_code":"message_not_found"}');
        }
    });
});

void describe('D-752: log galat database memuat kodenya', () => {
    void test('database tidak terjangkau: log queue_database_unavailable memuat error_code, bukan pesannya', async (t) => {
        const deadPool = createDatabasePool({
            host: '127.0.0.1',
            port: 1,
            database: TEST_DATABASE,
            user: 'tidak_ada',
            password: 'tidak-ada',
        });
        t.after(() => deadPool.end());
        const h = await start(t, { store: createMessageStore(deadPool) });

        const response = await call(
            h.server,
            'GET',
            `/internal/messages/${uuid(1)}`,
        );

        assert.equal(response.status, 503);

        const lines = h.server.logs.filter((line) =>
            line.includes('queue_database_unavailable'),
        );

        assert.equal(lines.length, 1);
        assert.equal(lines[0]?.includes('"error_code":"ECONNREFUSED"'), true);
    });
});

void describe('Contoh D: database antrean mati', () => {
    void test('semua rute antrean termasuk OTP menjawab 503 queue_unavailable tanpa membangunkan dispatcher', async (t) => {
        const deadPool = createDatabasePool({
            host: '127.0.0.1',
            port: 1,
            database: TEST_DATABASE,
            user: 'tidak_ada',
            password: 'tidak-ada',
        });
        t.after(() => deadPool.end());
        const h = await start(t, { store: createMessageStore(deadPool) });

        for (const response of [
            await enqueue(h),
            await enqueue(h, {
                sender: 'main',
                kind: 'otp',
                message: OTP_BODY,
            }),
            await call(h.server, 'GET', `/internal/messages/${uuid(1)}`),
            await call(h.server, 'GET', `/internal/queue?sender=${BRANCH}`),
            await call(
                h.server,
                'POST',
                `/internal/messages/${uuid(1)}/send-now`,
            ),
        ]) {
            assert.equal(response.status, 503);
            assert.equal(response.text, '{"error_code":"queue_unavailable"}');
        }

        assert.deepEqual(h.wakes, []);
        assert.equal(
            h.server.logs.filter((line) =>
                line.includes('queue_database_unavailable'),
            ).length,
            5,
        );
    });
});

void describe('D-751: tanda tangan rute antrean terikat metode dan jalur', () => {
    const rejected = (response: CallResult, label: string): void => {
        assert.deepEqual(
            [response.status, response.text],
            [401, '{"error_code":"invalid_signature"}'],
            label,
        );
    };

    void test('tanda tangan status pesan lain dan bentuk lama ditolak di keempat rute antrean; antrean tidak berubah', async (t) => {
        const h = await start(t);
        await enqueue(h);
        await enqueue(h, { request_id: uuid(2) });
        const before = (
            await call(h.server, 'GET', `/internal/queue?sender=${BRANCH}`)
        ).text;
        const timestamp = String(Math.floor(T0 / 1000));
        const path = `/internal/messages/${uuid(2)}`;
        const stolen = {
            timestamp,
            signature: signRequest(timestamp, Buffer.alloc(0), {
                method: 'GET',
                path,
            }),
        };

        assert.equal(
            (await call(h.server, 'GET', path, stolen)).status,
            200,
            'pembanding: sah untuk pesan kedua',
        );

        for (const options of [stolen, { signedAs: 'legacy' as const }]) {
            rejected(
                await call(
                    h.server,
                    'GET',
                    `/internal/messages/${uuid(1)}`,
                    options,
                ),
                'status',
            );
            rejected(
                await call(
                    h.server,
                    'GET',
                    `/internal/queue?sender=${BRANCH}`,
                    options,
                ),
                'daftar',
            );
            rejected(
                await call(
                    h.server,
                    'POST',
                    `/internal/messages/${uuid(2)}/send-now`,
                    options,
                ),
                'kirim sekarang',
            );
            rejected(
                await call(h.server, 'POST', '/internal/messages', {
                    body: payload({ request_id: uuid(3) }),
                    ...options,
                }),
                'titip',
            );
        }

        assert.equal(await countRows(), 2);
        assert.equal(h.wakes.length, 2, 'dispatcher tidak dibangunkan lagi');
        assert.equal(
            (await call(h.server, 'GET', `/internal/queue?sender=${BRANCH}`))
                .text,
            before,
        );
    });

    void test('Contoh B: tanda tangan daftar antrean nomor utama ditolak untuk cabang', async (t) => {
        const h = await start(t);
        await enqueue(h);
        const mainQueue = {
            method: 'GET',
            path: '/internal/queue?sender=main',
        };

        rejected(
            await call(h.server, 'GET', `/internal/queue?sender=${BRANCH}`, {
                signedAs: mainQueue,
            }),
            'cabang',
        );
        assert.equal(
            (
                await call(h.server, 'GET', '/internal/queue?sender=main', {
                    signedAs: mainQueue,
                })
            ).status,
            200,
            'pembanding: sah untuk nomor utama',
        );
    });

    void test('tanda tangan kirim sekarang untuk satu pesan ditolak untuk pesan lain', async (t) => {
        const h = await start(t);
        await enqueue(h);
        await enqueue(h, { request_id: uuid(2) });

        rejected(
            await call(
                h.server,
                'POST',
                `/internal/messages/${uuid(2)}/send-now`,
                {
                    signedAs: {
                        method: 'POST',
                        path: `/internal/messages/${uuid(1)}/send-now`,
                    },
                },
            ),
            'pesan lain',
        );
        assert.equal(h.wakes.length, 2);
    });
});

void describe('04-security-privacy.md §Privasi (WhatsApp): log rute antrean', () => {
    void test('sukses, ulangan, penolakan, dan galat database yang memuat nomor: log tanpa isi, kode, dan nomor lengkap', async (t) => {
        const failing: MessageStore = {
            ...store,
            statusOf: () =>
                Promise.reject(new Error(`galat ${PHONE} ${OTP_BODY}`)),
        };
        const h = await start(t, { store: failing });
        const otp = { sender: 'main', kind: 'otp', message: OTP_BODY };

        await enqueue(h, otp);
        await enqueue(h, otp);
        await enqueue(h, { ...otp, request_id: PHONE });
        await enqueue(h, { ...otp, sender: PHONE });
        await enqueue(h, { ...otp, message: '' });
        await call(h.server, 'GET', `/internal/messages/${uuid(1)}`);
        await call(h.server, 'GET', `/internal/messages/${PHONE}`);
        await call(h.server, 'GET', `/internal/queue?sender=${PHONE}`);
        await call(h.server, 'GET', '/internal/queue?sender=main');
        await call(h.server, 'POST', `/internal/messages/${uuid(1)}/send-now`);

        const output = h.server.logs.join('\n');

        assert.equal(
            output.includes('queue_database_unavailable'),
            true,
            'galat database tercatat',
        );
        assert.equal(output.includes('/internal/messages/{request_id}'), true);
        assert.equal(output.includes(PHONE), false, 'nomor lengkap');
        assert.equal(output.includes(OTP_CODE), false, 'kode OTP');
        assert.equal(output.includes('Kode pemulihan'), false, 'isi pesan');
        assert.equal(output.includes('galat'), false, 'pesan galat');
    });
});
