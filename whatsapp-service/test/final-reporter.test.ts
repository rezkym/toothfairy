import assert from 'node:assert/strict';
import { createHmac, randomUUID } from 'node:crypto';
import { createServer } from 'node:http';
import type { IncomingHttpHeaders } from 'node:http';
import type { AddressInfo } from 'node:net';
import { after, before, beforeEach, describe, test } from 'node:test';
import type { TestContext } from 'node:test';

import { ensureSchema } from '../src/database.ts';
import { createFinalReporter } from '../src/final-reporter.ts';
import type { ReportStore } from '../src/final-reporter.ts';
import { createMessageStore } from '../src/message-store.ts';
import { claimHead } from './support/claim-head.ts';
import {
    deleteRowsOfSenders,
    holdFailInterruptedLock,
    openTestPool,
    uniqueSenderPrefix,
} from './support/test-database.ts';

// Harapan dari domains/12-whatsapp-service/spec.md §4.14 (Contoh B), backend.md §1,
// D-744, D-747, D-748, D-751. Database dan server penerima nyata di 127.0.0.1; jam disuntik.
// 18 Des 2026 09.00.00 WIB = 02.00.00 UTC.
const T0 = Date.UTC(2026, 11, 18, 2, 0, 0);
const SECOND = 1_000;
const SECRET = 'rahasia-uji-laporan';
const PHONE = '6281234567890';
const OTP_CODE = '482913';
const OTP_BODY = `Kode pemulihan ${OTP_CODE}. Jangan berikan kode ini.`;
const POLL_MS = 5;
const SHORT_TIMEOUT_MS = 50;
// Cukup untuk belasan pemeriksaan: membuktikan tidak ada laporan tambahan.
const QUIET_MS = 100;
const WAIT_LIMIT_MS = 5_000;
const PATH = '/internal/whatsapp/events';

const pool = openTestPool();
const store = createMessageStore(pool);
const prefix = uniqueSenderPrefix();
const SENDER = `${prefix}-1`;
let releaseLock: () => Promise<void> = () => Promise.resolve();

before(async () => {
    await ensureSchema(pool);
    releaseLock = await holdFailInterruptedLock(pool);
});

beforeEach(() => deleteRowsOfSenders(pool, prefix));

after(async () => {
    await deleteRowsOfSenders(pool, prefix);
    await releaseLock();
    await pool.end();
});

type Received = {
    method: string;
    url: string;
    headers: IncomingHttpHeaders;
    rawBody: Buffer;
    body: Record<string, unknown>;
};

/** Jawaban aplikasi palsu; 'hang' = tidak pernah menjawab. */
type Answer = number | 'hang';

type Receiver = {
    url: string;
    received: Received[];
    answer: (report: Received) => Answer;
};

async function startReceiver(t: TestContext): Promise<Receiver> {
    const receiver: Receiver = { url: '', received: [], answer: () => 204 };
    const server = createServer((req, res) => {
        const chunks: Buffer[] = [];
        req.on('data', (chunk: Buffer) => {
            chunks.push(chunk);
        });
        req.on('end', () => {
            const rawBody = Buffer.concat(chunks);
            const report: Received = {
                method: req.method ?? '',
                url: req.url ?? '',
                headers: req.headers,
                rawBody,
                body:
                    rawBody.length === 0
                        ? {}
                        : (JSON.parse(rawBody.toString('utf8')) as Record<
                              string,
                              unknown
                          >),
            };
            receiver.received.push(report);
            const answer = receiver.answer(report);

            if (answer === 'hang') {
                return;
            }

            const redirected = answer >= 300 && answer < 400;
            res.writeHead(
                answer,
                redirected ? { location: `${receiver.url}/pindah` } : {},
            );
            // Jawaban yang memuat nomor tidak boleh masuk log service.
            res.end(answer === 204 ? undefined : `galat ${PHONE} ${OTP_BODY}`);
        });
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
    receiver.url = `http://127.0.0.1:${(server.address() as AddressInfo).port}${PATH}`;

    return receiver;
}

/** Alamat yang menolak sambungan: port yang baru saja ditutup. */
async function closedUrl(): Promise<string> {
    const server = createServer();
    await new Promise<void>((resolve) => {
        server.listen(0, '127.0.0.1', resolve);
    });
    const { port } = server.address() as AddressInfo;
    await new Promise<void>((resolve) => {
        server.close(() => {
            resolve();
        });
    });

    return `http://127.0.0.1:${port}${PATH}`;
}

type Harness = { clock: { now: number }; logs: Record<string, unknown>[] };

function startReporter(
    t: TestContext,
    url: string,
    options: { store?: ReportStore; now?: number } = {},
): Harness & { stop: () => Promise<void> } {
    const clock = { now: options.now ?? T0 };
    const logs: Harness['logs'] = [];
    const reporter = createFinalReporter({
        store: options.store ?? store,
        prepare: () => ensureSchema(pool),
        url,
        secret: SECRET,
        nowMs: () => clock.now,
        log: (level, event, fields) => {
            logs.push({ level, event, ...fields });
        },
        requestTimeoutMs: SHORT_TIMEOUT_MS,
        pollIntervalMs: POLL_MS,
    });
    reporter.start();
    t.after(() => reporter.stop());

    return { clock, logs, stop: () => reporter.stop() };
}

async function waitUntil(
    condition: () => boolean | Promise<boolean>,
    label: string,
): Promise<void> {
    const deadline = Date.now() + WAIT_LIMIT_MS;

    while (!(await condition())) {
        assert.equal(Date.now() < deadline, true, `habis waktu: ${label}`);
        await new Promise((resolve) => setTimeout(resolve, POLL_MS));
    }
}

const quiet = (): Promise<void> =>
    new Promise((resolve) => setTimeout(resolve, QUIET_MS));

type ReportRow = {
    body: string | null;
    phone: string;
    reported_at: Date | null;
    report_attempts: number;
    report_due_at: Date | null;
};

async function rowOf(requestId: string): Promise<ReportRow> {
    const [rows] = await pool.query(
        `SELECT body, phone, reported_at, report_attempts, report_due_at
           FROM outbound_messages WHERE request_id = ?`,
        [requestId],
    );
    const row = (rows as ReportRow[])[0];
    assert.ok(row, 'baris ada');

    return row;
}

async function enqueue(
    options: {
        sender?: string;
        kind?: 'otp' | 'notification';
        now?: number;
    } = {},
): Promise<string> {
    const requestId = randomUUID();
    await store.enqueue({
        requestId,
        sender: options.sender ?? SENDER,
        kind: options.kind ?? 'otp',
        phone: PHONE,
        body: OTP_BODY,
        nowMs: options.now ?? T0,
    });

    return requestId;
}

/** Pesan yang diterima WhatsApp pada `at`. */
async function accepted(sender = SENDER, at = T0): Promise<string> {
    const requestId = await enqueue({ sender, now: at });
    assert.equal(
        (await store.claimNext(sender, true, at, null))?.requestId,
        requestId,
    );
    await store.markAccepted(requestId, at);

    return requestId;
}

/** Pemeriksaan penerima: metode dan jalur mentah yang ia terima, rumus backend.md §1. */
function receiverSignature(report: Received): string {
    return createHmac('sha256', SECRET)
        .update(
            Buffer.concat([
                Buffer.from(
                    `${String(report.headers['x-timestamp'])}.${report.method}.${report.url}.`,
                ),
                report.rawBody,
            ]),
        )
        .digest('hex');
}

const idsOf = (receiver: Receiver): unknown[] =>
    receiver.received.map((report) => report.body.request_id);

void describe('D-748: isi dan tanda tangan message.final', () => {
    void test('gagal sekali lalu diterima: body persis, error_code null, tanda tangan atas byte yang dikirim', async (t) => {
        const receiver = await startReceiver(t);
        const requestId = await enqueue({ kind: 'notification' });
        await claimHead(store, SENDER, true, T0);
        await store.markRetry(requestId, T0 + 60 * SECOND, 'send_failed');
        await claimHead(store, SENDER, true, T0 + 60 * SECOND);
        await store.markAccepted(requestId, T0 + 61 * SECOND);

        startReporter(t, receiver.url, { now: T0 + 62 * SECOND });
        await waitUntil(() => receiver.received.length > 0, 'laporan');

        const report = receiver.received[0];
        assert.ok(report);
        assert.deepEqual(report.body, {
            event: 'message.final',
            request_id: requestId,
            kind: 'notification',
            sender: SENDER,
            phone: PHONE,
            state: 'accepted_by_client',
            attempts: 2,
            error_code: null,
            final_at: '2026-12-18T02:01:01.000Z',
        });
        assert.equal(report.method, 'POST');
        assert.equal(report.url, PATH);
        assert.equal(report.headers['content-type'], 'application/json');

        const timestamp = String((T0 + 62 * SECOND) / 1000);
        assert.equal(report.headers['x-timestamp'], timestamp);
        assert.equal(report.headers['x-signature'], receiverSignature(report));
    });

    void test('D-751: alamat ber-query ditandatangani dengan query; fragmen tidak dikirim dan tidak ikut', async (t) => {
        const receiver = await startReceiver(t);
        await accepted();

        startReporter(t, `${receiver.url}?sumber=layanan&x=1#bagian`);
        await waitUntil(() => receiver.received.length > 0, 'laporan');

        const report = receiver.received[0];
        assert.ok(report);
        assert.equal(report.url, `${PATH}?sumber=layanan&x=1`);
        assert.equal(report.headers['x-signature'], receiverSignature(report));
        assert.notEqual(
            report.headers['x-signature'],
            receiverSignature({ ...report, url: PATH }),
            'jalur tanpa query tidak cocok',
        );
    });

    void test('tiap jalan menuju final menghasilkan tepat satu laporan dengan hasilnya', async (t) => {
        const receiver = await startReceiver(t);
        const sender = (index: number): string => `${prefix}-jalan-${index}`;
        const expected = new Map<string, [string, string | null]>();

        expected.set(await accepted(sender(1)), ['accepted_by_client', null]);

        for (const [index, state, errorCode] of [
            [2, 'failed', 'send_failed'],
            [3, 'connection_disconnected', 'disconnected'],
        ] as const) {
            const id = await enqueue({ sender: sender(index) });
            await store.claimNext(sender(index), true, T0, null);
            await store.markFinal(id, state, errorCode, T0);
            expected.set(id, [state, errorCode]);
        }

        const expired = await enqueue({
            sender: sender(4),
            now: T0 - 300 * SECOND,
        });
        await store.claimNext(sender(4), true, T0, null);
        expected.set(expired, ['failed', 'otp_expired']);

        const deleted = await enqueue({ sender: sender(5) });
        await store.failWaiting(sender(5), T0);
        expected.set(deleted, ['failed', 'session_deleted']);

        const interrupted = await enqueue({ sender: sender(6) });
        await store.claimNext(sender(6), true, T0, null);
        await store.failInterrupted(T0);
        expected.set(interrupted, ['failed', 'send_interrupted']);

        startReporter(t, receiver.url);
        await waitUntil(
            () => receiver.received.length >= expected.size,
            'semua laporan',
        );
        await quiet();

        assert.equal(receiver.received.length, expected.size);
        assert.deepEqual(
            new Map(
                receiver.received.map((report) => [
                    report.body.request_id,
                    [report.body.state, report.body.error_code],
                ]),
            ),
            new Map<unknown, unknown>(expected),
        );
    });

    void test('pesan yang belum final tidak dilaporkan', async (t) => {
        const receiver = await startReceiver(t);
        await enqueue();
        await enqueue({ sender: `${prefix}-2` });
        await store.claimNext(`${prefix}-2`, true, T0, null);

        startReporter(t, receiver.url);
        await quiet();

        assert.deepEqual(receiver.received, []);
    });
});

void describe('D-747: laporan diulang sampai diterima', () => {
    void test('Contoh B: 500, 4xx, pengalihan, dan batas waktu diulang setelah 1, 2, 4, 8 dtk dengan tanda tangan baru, lalu diterima sekali', async (t) => {
        const receiver = await startReceiver(t);
        const answers: Answer[] = [500, 422, 302, 'hang', 204];
        receiver.answer = () => answers[receiver.received.length - 1] ?? 204;
        const requestId = await accepted();
        const h = startReporter(t, receiver.url);
        let dueAt = T0;

        for (const [index, delaySeconds] of [1, 2, 4, 8].entries()) {
            const done = index + 1;
            await waitUntil(
                async () => (await rowOf(requestId)).report_attempts === done,
                `percobaan ${done}`,
            );
            const row = await rowOf(requestId);
            assert.equal(row.reported_at, null);
            assert.equal(
                row.report_due_at?.getTime(),
                dueAt + delaySeconds * SECOND,
            );

            h.clock.now = dueAt + delaySeconds * SECOND - 1;
            await quiet();
            assert.equal(receiver.received.length, done, 'belum waktunya');

            dueAt += delaySeconds * SECOND;
            h.clock.now = dueAt;
        }

        await waitUntil(
            async () => (await rowOf(requestId)).reported_at !== null,
            'diterima',
        );
        h.clock.now = dueAt + 3_600 * SECOND;
        await quiet();

        assert.equal(receiver.received.length, 5, 'pengalihan tidak diikuti');
        assert.deepEqual(
            receiver.received.map((report) => report.headers['x-timestamp']),
            [0, 1, 3, 7, 15].map((seconds) => String(T0 / 1000 + seconds)),
        );
        assert.equal(
            new Set(
                receiver.received.map((report) =>
                    report.rawBody.toString('utf8'),
                ),
            ).size,
            1,
            'isi laporan tidak berubah',
        );

        const row = await rowOf(requestId);
        assert.equal(row.reported_at?.getTime(), dueAt);
        assert.equal(row.report_attempts, 5);
        assert.equal(row.body, null, 'isi pesan kosong');
        assert.equal(row.phone, PHONE, 'D-744: nomor tetap tersimpan');
    });

    void test('jeda berlipat dua sampai paling lama 300 dtk, tanpa batas jumlah', async (t) => {
        const receiver = await startReceiver(t);
        receiver.answer = () => 503;
        const requestId = await accepted();
        const h = startReporter(t, receiver.url);

        for (const [attemptsBefore, delaySeconds] of [
            [7, 128],
            [8, 256],
            [9, 300],
            [10, 300],
            [5_000, 300],
        ] as const) {
            const dueAt = h.clock.now + 3_600 * SECOND;
            await pool.query(
                'UPDATE outbound_messages SET report_attempts = ?, report_due_at = ? WHERE request_id = ?',
                [attemptsBefore, new Date(dueAt), requestId],
            );
            h.clock.now = dueAt;
            await waitUntil(
                async () =>
                    (await rowOf(requestId)).report_attempts ===
                    attemptsBefore + 1,
                `percobaan ke-${attemptsBefore + 1}`,
            );

            assert.equal(
                (await rowOf(requestId)).report_due_at?.getTime(),
                dueAt + delaySeconds * SECOND,
            );
        }
    });

    void test('sambungan ditolak, layanan dimulai ulang, lalu aplikasi hidup: laporan sampai sekali', async (t) => {
        const requestId = await accepted();
        const first = startReporter(t, await closedUrl());
        await waitUntil(
            async () => (await rowOf(requestId)).report_attempts === 1,
            'percobaan gagal',
        );
        await first.stop();

        const receiver = await startReceiver(t);
        startReporter(t, receiver.url, { now: T0 + 180 * SECOND });
        await waitUntil(
            async () => (await rowOf(requestId)).reported_at !== null,
            'diterima',
        );
        await quiet();

        assert.deepEqual(idsOf(receiver), [requestId]);
    });

    void test('satu laporan yang terus gagal tidak menahan laporan lain', async (t) => {
        const receiver = await startReceiver(t);
        const stuck = await accepted(`${prefix}-a`);
        const second = await accepted(`${prefix}-b`, T0 + 1);
        receiver.answer = (report) =>
            report.body.request_id === stuck ? 'hang' : 204;

        startReporter(t, receiver.url, { now: T0 + 1 });
        await waitUntil(
            async () => (await rowOf(second)).reported_at !== null,
            'laporan kedua',
        );

        assert.deepEqual(idsOf(receiver), [stuck, second], 'urut jatuh tempo');
        assert.equal((await rowOf(stuck)).reported_at, null);
    });

    void test('database antrean putus: dicoba lagi sendiri, hanya kelas galat yang dicatat', async (t) => {
        const receiver = await startReceiver(t);
        const requestId = await accepted();
        let failures = 1;
        const flaky: ReportStore = {
            ...store,
            nextDueReport: (nowMs) => {
                if (failures > 0) {
                    failures -= 1;

                    return Promise.reject(new Error(`galat ${PHONE}`));
                }

                return store.nextDueReport(nowMs);
            },
        };
        const h = startReporter(t, receiver.url, { store: flaky });

        await waitUntil(
            async () => (await rowOf(requestId)).reported_at !== null,
            'diterima setelah database pulih',
        );

        assert.deepEqual(h.logs[0], {
            level: 'error',
            event: 'queue_database_unavailable',
            error_class: 'Error',
        });
    });

    void test('D-752: galat database berkode: kodenya ikut dicatat, pesannya tidak', async (t) => {
        const receiver = await startReceiver(t);
        const requestId = await accepted();
        let failures = 1;
        const flaky: ReportStore = {
            ...store,
            nextDueReport: (nowMs) => {
                if (failures > 0) {
                    failures -= 1;

                    return Promise.reject(
                        Object.assign(new Error(`galat ${PHONE}`), {
                            code: 'HANDSHAKE_NO_SSL_SUPPORT',
                        }),
                    );
                }

                return store.nextDueReport(nowMs);
            },
        };
        const h = startReporter(t, receiver.url, { store: flaky });

        await waitUntil(
            async () => (await rowOf(requestId)).reported_at !== null,
            'diterima setelah database pulih',
        );

        assert.deepEqual(h.logs[0], {
            level: 'error',
            event: 'queue_database_unavailable',
            error_class: 'Error',
            error_code: 'HANDSHAKE_NO_SSL_SUPPORT',
        });
        assert.equal(JSON.stringify(h.logs).includes(PHONE), false);
    });

    void test('stop() menunggu laporan berjalan dan tidak mengirim lagi', async (t) => {
        const receiver = await startReceiver(t);
        receiver.answer = () => 'hang';
        const requestId = await accepted();
        const h = startReporter(t, receiver.url);
        await waitUntil(() => receiver.received.length === 1, 'laporan jalan');

        await h.stop();
        assert.equal((await rowOf(requestId)).report_attempts, 1);

        h.clock.now = T0 + 3_600 * SECOND;
        await quiet();
        assert.equal(receiver.received.length, 1);
    });
});

void describe('04-security-privacy.md §Privasi (WhatsApp): log final_report', () => {
    void test('status HTTP membedakan penolakan aplikasi dari aplikasi yang mati; tanpa isi, kode OTP, dan nomor lengkap', async (t) => {
        const receiver = await startReceiver(t);
        const answers: Answer[] = [401, 'hang', 200];
        receiver.answer = () => answers[receiver.received.length - 1] ?? 200;
        const requestId = await accepted();
        const h = startReporter(t, receiver.url);

        for (const [attempts, now] of [
            [1, T0 + SECOND],
            [2, T0 + 3 * SECOND],
            [3, T0 + 3 * SECOND],
        ] as const) {
            await waitUntil(
                async () =>
                    (await rowOf(requestId)).report_attempts === attempts,
                `percobaan ${attempts}`,
            );
            h.clock.now = now;
        }

        await h.stop();

        const deadId = await accepted(`${prefix}-mati`);
        const dead = startReporter(t, await closedUrl());
        await waitUntil(
            async () => (await rowOf(deadId)).report_attempts === 1,
            'aplikasi mati',
        );
        await dead.stop();

        const entry = (
            level: string,
            request_id: string,
            report_attempt: number,
            outcome: Record<string, unknown>,
        ): unknown => ({
            level,
            event: 'final_report',
            request_id,
            state: 'accepted_by_client',
            report_attempt,
            ...outcome,
        });

        assert.deepEqual(h.logs, [
            entry('warn', requestId, 1, { http_status: 401 }),
            entry('warn', requestId, 2, { error_class: 'TimeoutError' }),
            entry('info', requestId, 3, { http_status: 200 }),
        ]);
        assert.deepEqual(dead.logs, [
            entry('warn', deadId, 1, { error_class: 'TypeError' }),
        ]);

        const output = JSON.stringify([h.logs, dead.logs]);

        for (const secretText of [PHONE, OTP_CODE, 'Kode pemulihan', SECRET]) {
            assert.equal(output.includes(secretText), false, secretText);
        }
    });
});

// G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20 dan §4.14: pesan
// yang ditutup karena aplikasi menjawab tidak boleh dikirim dilaporkan seperti
// hasil akhir biasa.
void describe('G5-periksa-kirim: laporan pesan yang ditutup karena jawaban tidak boleh', () => {
    for (const attempts of [0, 1]) {
        void test(`attempt ${String(attempts)}: satu laporan failed dengan attempts ${String(attempts)} dan kode alasan; tanpa isi pesan`, async (t) => {
            const receiver = await startReceiver(t);
            const requestId = await enqueue({ kind: 'notification' });

            if (attempts === 1) {
                await claimHead(store, SENDER, true, T0);
                await store.markRetry(
                    requestId,
                    T0 + 60 * SECOND,
                    'send_failed',
                );
            }

            await store.closeUnsendable(
                requestId,
                'appointment_changed',
                T0 + 61 * SECOND,
            );

            startReporter(t, receiver.url, { now: T0 + 62 * SECOND });
            await waitUntil(() => receiver.received.length > 0, 'laporan');
            await quiet();

            assert.equal(receiver.received.length, 1);
            assert.deepEqual(receiver.received[0]?.body, {
                event: 'message.final',
                request_id: requestId,
                kind: 'notification',
                sender: SENDER,
                phone: PHONE,
                state: 'failed',
                attempts,
                error_code: 'appointment_changed',
                final_at: '2026-12-18T02:01:01.000Z',
            });
            assert.equal(
                receiver.received[0]?.rawBody
                    .toString('utf8')
                    .includes(OTP_BODY),
                false,
                'isi pesan tidak ikut',
            );
            await waitUntil(
                async () => (await rowOf(requestId)).reported_at !== null,
                'laporan diterima aplikasi',
            );
        });
    }
});
