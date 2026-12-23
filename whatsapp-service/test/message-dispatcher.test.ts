import assert from 'node:assert/strict';
import { randomInt, randomUUID } from 'node:crypto';
import { mkdirSync, mkdtempSync, rmSync } from 'node:fs';
import { basename, join } from 'node:path';
import { after, before, describe, test } from 'node:test';
import type { TestContext } from 'node:test';
import { fileURLToPath } from 'node:url';

import { ensureSchema } from '../src/database.ts';
import type { DatabasePool } from '../src/database.ts';
import type { CheckOutcome, MessageChecker } from '../src/message-check.ts';
import { createMessageDispatcher } from '../src/message-dispatcher.ts';
import type {
    MessageDispatcher,
    SenderConnection,
} from '../src/message-dispatcher.ts';
import { createMessageStore } from '../src/message-store.ts';
import type { EnqueueInput, MessageStore } from '../src/message-store.ts';
import { createSessionRegistry } from '../src/session-registry.ts';
import type { SessionRegistry } from '../src/session-registry.ts';
import type {
    ConnectionState,
    StartedConnection,
} from '../src/whatsapp-connection.ts';
import {
    deleteRowsOfSenders,
    holdFailInterruptedLock,
    openTestPool,
    uniqueSenderPrefix,
} from './support/test-database.ts';

// Harapan dari domains/12-whatsapp-service/spec.md §4.4, §4.10–§4.13 (Contoh A–D),
// §4.16 (log), D-733 (send_interrupted), D-734 (batas kirim OTP). Database dan
// store nyata; koneksi WhatsApp selalu palsu; jam disuntik.
// 18 Des 2026 10.00.00 WIB = 03.00.00 UTC.
const T0 = Date.UTC(2026, 11, 18, 3, 0, 0);
const SECOND = 1_000;
const MINUTE = 60 * SECOND;
const OTP_CODE = '482913';
const OTP_BODY = `Kode pemulihan ${OTP_CODE}. Jangan berikan kode ini.`;
const NOTIFICATION_BODY = 'Jadwal Budi berubah ke 19 Des 2026 10.00.';
const OTP_PHONE = '6281234567890';
const NOTIFICATION_PHONE = '6285711112222';
const POLL_MS = 5;
const SHORT_TIMEOUT_MS = 50;

const prefix = uniqueSenderPrefix();
let senderCount = 0;

function newSender(): string {
    senderCount += 1;

    return `${prefix}-${senderCount}`;
}

// Kunci sesi cabang yang sah untuk test lewat registry; awalan acak per berkas.
const branchPrefix = `branch:${randomInt(100_000_000, 999_999_999)}`;
let branchCount = 0;

function newBranch(): string {
    branchCount += 1;

    return `${branchPrefix}${branchCount}`;
}

const pool: DatabasePool = openTestPool();
const realStore: MessageStore = createMessageStore(pool);
// Hanya nomor milik berkas ini yang dilihat dispatcher di test.
const store: MessageStore = {
    ...realStore,
    sendersWithQueued: async () =>
        (await realStore.sendersWithQueued()).filter(
            (sender) =>
                sender.startsWith(prefix) || sender.startsWith(branchPrefix),
        ),
};
const allLogs: string[] = [];
let releaseLock: () => Promise<void> = () => Promise.resolve();

before(async () => {
    await ensureSchema(pool);
    releaseLock = await holdFailInterruptedLock(pool);
});

after(async () => {
    await deleteRowsOfSenders(pool, prefix);
    await deleteRowsOfSenders(pool, branchPrefix);
    await releaseLock();
    await pool.end();
});

type FakeConnection = SenderConnection & {
    state: ConnectionState;
    calls: { phone: string; message: string }[];
    behavior: () => Promise<void>;
};

function fakeConnection(state: ConnectionState = 'connected'): FakeConnection {
    const fake: FakeConnection = {
        state,
        calls: [],
        behavior: () => Promise.resolve(),
        getState: () => fake.state,
        sendText: (phone, message) => {
            fake.calls.push({ phone, message });

            return fake.behavior();
        },
    };

    return fake;
}

const alwaysSendChecker: MessageChecker = {
    check: () => Promise.resolve<CheckOutcome>({ result: 'send' }),
};

type Harness = {
    clock: { now: number };
    logs: string[];
    connections: Map<string, FakeConnection>;
    dispatcher: MessageDispatcher;
};

type HarnessOptions = {
    /** Pemeriksa palsu; bawaan selalu menjawab boleh (test lama tidak membahas pertanyaan). */
    checker?: MessageChecker;
    store?: MessageStore;
    prepare?: () => Promise<void>;
    sendTimeoutMs?: number;
    clock?: { now: number };
    registry?: SessionRegistry;
};

function startDispatcher(options: HarnessOptions = {}): Harness {
    const clock = options.clock ?? { now: T0 };
    const logs: string[] = [];
    const connections = new Map<string, FakeConnection>();
    const dispatcher = createMessageDispatcher({
        store: options.store ?? store,
        prepare: options.prepare ?? (() => ensureSchema(pool)),
        checker: options.checker ?? alwaysSendChecker,
        getConnection: (sender) =>
            options.registry === undefined
                ? (connections.get(sender) ?? null)
                : options.registry.get(sender),
        nowMs: () => clock.now,
        log: (level, event, fields) => {
            const line = JSON.stringify({ level, event, ...fields });
            logs.push(line);
            allLogs.push(line);
        },
        pollIntervalMs: POLL_MS,
        sendTimeoutMs: options.sendTimeoutMs ?? SHORT_TIMEOUT_MS,
    });

    dispatcher.start();

    return { clock, logs, connections, dispatcher };
}

function otp(sender: string, nowMs = T0): EnqueueInput {
    return {
        requestId: randomUUID(),
        sender,
        kind: 'otp',
        phone: OTP_PHONE,
        body: OTP_BODY,
        nowMs,
    };
}

function notification(sender: string, nowMs = T0): EnqueueInput {
    return {
        ...otp(sender, nowMs),
        kind: 'notification',
        phone: NOTIFICATION_PHONE,
        body: NOTIFICATION_BODY,
    };
}

type Row = {
    state: string;
    attempt: number;
    error_code: string | null;
    body: string | null;
    scheduled_at: Date;
};

async function rowOf(requestId: string): Promise<Row> {
    const [rows] = await pool.query(
        'SELECT state, attempt, error_code, body, scheduled_at FROM outbound_messages WHERE request_id = ?',
        [requestId.toLowerCase()],
    );
    const [row] = rows as Row[];

    assert.ok(row, `baris ${requestId} tidak ada`);

    return row;
}

async function until(
    predicate: () => boolean | Promise<boolean>,
    label: string,
    timeoutMs = 5_000,
): Promise<void> {
    const deadline = Date.now() + timeoutMs;

    while (Date.now() < deadline) {
        if (await predicate()) {
            return;
        }

        await new Promise((resolve) => setTimeout(resolve, POLL_MS));
    }

    assert.fail(`tidak terpenuhi: ${label}`);
}

function pause(ms: number): Promise<void> {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

async function stateBecomes(
    requestId: string,
    state: string,
    timeoutMs?: number,
): Promise<Row> {
    await until(
        async () => (await rowOf(requestId)).state === state,
        `${requestId} → ${state}`,
        timeoutMs,
    );

    return rowOf(requestId);
}

void describe('D-733, Contoh A: kiriman yang hasilnya tidak tercatat tidak dikirim ulang', () => {
    void test('sendText sudah dipanggil, dispatcher dibuang tanpa mencatat; dispatcher baru: tetap sekali kirim dan baris send_interrupted', async () => {
        const sender = newSender();
        const input = otp(sender);
        const first = startDispatcher({ sendTimeoutMs: 20_000 });
        const connection = fakeConnection();
        connection.behavior = () => new Promise<void>(() => undefined);
        first.connections.set(sender, connection);

        await store.enqueue(input);
        first.dispatcher.wake();
        await until(() => connection.calls.length === 1, 'sendText dipanggil');
        await first.dispatcher.stop();

        assert.equal((await rowOf(input.requestId)).state, 'attempted');

        const clock = { now: T0 + 2 * MINUTE };
        const second = startDispatcher({
            clock,
            prepare: async () => {
                await ensureSchema(pool);
                await store.failInterrupted(clock.now);
            },
        });
        second.connections.set(sender, connection);

        try {
            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(row.error_code, 'send_interrupted');
            assert.equal(row.body, null);
            assert.equal(
                await store.enqueue({ ...input, nowMs: clock.now }),
                T0,
            );
            await pause(50);
            assert.equal(connection.calls.length, 1);
        } finally {
            await second.dispatcher.stop();
        }
    });
});

void describe('AUTH-11, OPS-03, Contoh D: coba ulang dengan jam palsu', () => {
    void test('OTP gagal 10.00.00, ulang 10.00.05, gagal, ulang 10.00.20, gagal → final failed', async () => {
        const h = startDispatcher();
        const sender = newSender();
        const connection = fakeConnection();
        connection.behavior = () => Promise.reject(new Error('gagal kirim'));
        h.connections.set(sender, connection);
        const input = otp(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(
                async () =>
                    (await rowOf(input.requestId)).attempt === 1 &&
                    (await rowOf(input.requestId)).state === 'queued',
                'percobaan 1 tercatat',
            );
            assert.equal(
                (await rowOf(input.requestId)).scheduled_at.getTime(),
                T0 + 5 * SECOND,
            );

            h.clock.now = T0 + 5 * SECOND;
            await until(
                async () =>
                    (await rowOf(input.requestId)).attempt === 2 &&
                    (await rowOf(input.requestId)).state === 'queued',
                'percobaan 2 tercatat',
            );
            assert.equal(
                (await rowOf(input.requestId)).scheduled_at.getTime(),
                T0 + 20 * SECOND,
            );

            h.clock.now = T0 + 20 * SECOND;
            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(row.attempt, 3);
            assert.equal(row.error_code, 'send_failed');
            assert.equal(connection.calls.length, 3);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('pemberitahuan: langsung, +1 menit setelah gagal pertama, +5 menit setelah gagal kedua, lalu final', async () => {
        const h = startDispatcher();
        const sender = newSender();
        const connection = fakeConnection();
        connection.behavior = () => Promise.reject(new Error('gagal kirim'));
        h.connections.set(sender, connection);
        const input = notification(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(
                async () =>
                    (await rowOf(input.requestId)).attempt === 1 &&
                    (await rowOf(input.requestId)).state === 'queued',
                'percobaan 1',
            );
            assert.equal(
                (await rowOf(input.requestId)).scheduled_at.getTime(),
                T0 + MINUTE,
            );

            h.clock.now = T0 + MINUTE;
            await until(
                async () =>
                    (await rowOf(input.requestId)).attempt === 2 &&
                    (await rowOf(input.requestId)).state === 'queued',
                'percobaan 2',
            );
            assert.equal(
                (await rowOf(input.requestId)).scheduled_at.getTime(),
                T0 + 6 * MINUTE,
            );

            h.clock.now = T0 + 6 * MINUTE;
            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(row.attempt, 3);
            assert.equal(connection.calls.length, 3);
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.10: nomor cabang terputus', () => {
    void test('pemberitahuan menunggu selama terputus, lalu terkirim sekali setelah tersambung', async () => {
        const h = startDispatcher();
        const sender = newSender();
        const connection = fakeConnection('disconnected');
        h.connections.set(sender, connection);
        const input = notification(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await pause(50);

            const waiting = await rowOf(input.requestId);

            assert.equal(waiting.state, 'queued');
            assert.equal(waiting.attempt, 0);
            assert.equal(connection.calls.length, 0);

            connection.state = 'connected';
            h.dispatcher.wake();
            await stateBecomes(input.requestId, 'accepted_by_client');
            await pause(50);

            assert.deepEqual(connection.calls, [
                { phone: NOTIFICATION_PHONE, message: NOTIFICATION_BODY },
            ]);
        } finally {
            await h.dispatcher.stop();
        }
    });

    // Menggantikan harapan tugas 1 ("nomor tanpa sesi diperlakukan terputus"):
    // D-743, keputusan user 17 Des 2026.
    void test('D-743: nomor tanpa sesi (getConnection null): pesan menunggu ditutup failed session_deleted, isi kosong, satu log warn tanpa isi', async () => {
        const h = startDispatcher();
        const sender = newSender();
        const input = notification(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(row.error_code, 'session_deleted');
            assert.equal(row.body, null);
            assert.equal(row.attempt, 0);
            await pause(50);

            const lines = h.logs
                .map((line) => JSON.parse(line) as Record<string, unknown>)
                .filter((line) => line.sender === sender);

            assert.deepEqual(lines, [
                {
                    level: 'warn',
                    event: 'message_attempt',
                    request_id: input.requestId.toLowerCase(),
                    sender,
                    kind: 'notification',
                    phone: '6285****2222',
                    attempt: 0,
                    state: 'failed',
                    error_code: 'session_deleted',
                },
            ]);
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('AUTH-11, domains/12-whatsapp-service/spec.md §4.4: OTP saat nomor utama tidak tersambung', () => {
    void test('disconnected: tiga percobaan lalu connection_disconnected tanpa memanggil sendText', async () => {
        const h = startDispatcher();
        const sender = newSender();
        const connection = fakeConnection('disconnected');
        h.connections.set(sender, connection);
        const input = otp(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(
                async () =>
                    (await rowOf(input.requestId)).attempt === 1 &&
                    (await rowOf(input.requestId)).state === 'queued',
                'percobaan 1',
            );
            h.clock.now = T0 + 5 * SECOND;
            await until(
                async () =>
                    (await rowOf(input.requestId)).attempt === 2 &&
                    (await rowOf(input.requestId)).state === 'queued',
                'percobaan 2',
            );
            h.clock.now = T0 + 20 * SECOND;
            const row = await stateBecomes(
                input.requestId,
                'connection_disconnected',
            );

            assert.equal(row.attempt, 3);
            assert.equal(row.error_code, 'disconnected');
            assert.equal(connection.calls.length, 0);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('needs_pairing: satu percobaan lalu connection_disconnected', async () => {
        const h = startDispatcher();
        const sender = newSender();
        const connection = fakeConnection('needs_pairing');
        h.connections.set(sender, connection);
        const input = otp(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            const row = await stateBecomes(
                input.requestId,
                'connection_disconnected',
            );

            assert.equal(row.attempt, 1);
            assert.equal(row.error_code, 'needs_pairing');
            assert.equal(connection.calls.length, 0);
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.10: sambungan putus di tengah kirim pemberitahuan', () => {
    void test('kembali ke antrean tanpa menambah attempt', async () => {
        const h = startDispatcher();
        const sender = newSender();
        const connection = fakeConnection();
        connection.behavior = () => {
            connection.state = 'disconnected';

            return Promise.reject(new Error('socket tertutup'));
        };
        h.connections.set(sender, connection);
        const input = notification(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(() => connection.calls.length === 1, 'kirim dicoba');
            await until(
                async () => (await rowOf(input.requestId)).state === 'queued',
                'kembali ke antrean',
            );

            const row = await rowOf(input.requestId);

            assert.equal(row.attempt, 0);
            assert.equal(row.body, NOTIFICATION_BODY);
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('D-734: batas kirim 20 detik', () => {
    void test('OTP melewati batas kirim langsung final failed send_timeout; sukses terlambat tidak mengubah baris', async () => {
        const h = startDispatcher();
        const sender = newSender();
        const connection = fakeConnection();
        let finish: () => void = () => undefined;
        connection.behavior = () =>
            new Promise<void>((resolve) => {
                finish = resolve;
            });
        h.connections.set(sender, connection);
        const input = otp(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(row.error_code, 'send_timeout');
            assert.equal(row.attempt, 1);

            finish();
            await until(
                () =>
                    h.logs.some((line) => line.includes('late_result_ignored')),
                'sukses terlambat dicatat di log',
            );
            assert.equal((await rowOf(input.requestId)).state, 'failed');
            assert.equal(connection.calls.length, 1);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('pemberitahuan lewat batas lalu ternyata sukses: accepted_by_client tanpa kirim ulang, nomor itu tertahan selama menunggu', async () => {
        const h = startDispatcher();
        const sender = newSender();
        const connection = fakeConnection();
        let finish: () => void = () => undefined;
        // Hanya kiriman pertama yang menggantung; kiriman berikutnya langsung diterima.
        connection.behavior = () =>
            connection.calls.length === 1
                ? new Promise<void>((resolve) => {
                      finish = resolve;
                  })
                : Promise.resolve();
        h.connections.set(sender, connection);
        const slow = notification(sender);
        const next = notification(sender);

        try {
            await store.enqueue(slow);
            await store.enqueue(next);
            h.dispatcher.wake();
            await until(() => connection.calls.length === 1, 'kirim pertama');
            await pause(SHORT_TIMEOUT_MS * 3);
            // Lewat jeda 4 dtk dan jadwal pesan kedua, tetapi kiriman lama masih menggantung.
            h.clock.now = T0 + 10 * SECOND;
            await pause(50);

            assert.equal((await rowOf(slow.requestId)).state, 'attempted');
            assert.equal(connection.calls.length, 1, 'nomor itu tertahan');

            finish();
            const row = await stateBecomes(
                slow.requestId,
                'accepted_by_client',
            );

            assert.equal(row.attempt, 1);
            assert.equal(row.body, null);
            await stateBecomes(next.requestId, 'accepted_by_client');
            assert.equal(connection.calls.length, 2);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('pemberitahuan lewat batas dan hasilnya tidak pernah datang: saat jam coba ulang tiba ditutup failed send_timeout', async () => {
        const h = startDispatcher();
        const sender = newSender();
        const connection = fakeConnection();
        connection.behavior = () => new Promise<void>(() => undefined);
        h.connections.set(sender, connection);
        const input = notification(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(() => connection.calls.length === 1, 'kirim pertama');
            await pause(SHORT_TIMEOUT_MS * 3);
            h.clock.now = T0 + MINUTE - 1;
            await pause(50);

            assert.equal((await rowOf(input.requestId)).state, 'attempted');

            h.clock.now = T0 + MINUTE;
            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(row.error_code, 'send_timeout');
            assert.equal(row.body, null);
            assert.equal(connection.calls.length, 1);
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.13: database mati', () => {
    void test('database mati tepat setelah kirim: pencatatan diulang, sendText tetap sekali', async () => {
        let failures = 1;
        const flaky: MessageStore = {
            ...store,
            markAccepted: (requestId, nowMs) => {
                if (failures > 0) {
                    failures -= 1;

                    return Promise.reject(new DatabaseDownError());
                }

                return store.markAccepted(requestId, nowMs);
            },
        };
        const h = startDispatcher({ store: flaky });
        const sender = newSender();
        const connection = fakeConnection();
        h.connections.set(sender, connection);
        const input = otp(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await stateBecomes(input.requestId, 'accepted_by_client', 5_000);

            assert.equal(connection.calls.length, 1);
            assert.equal(
                h.logs.some(
                    (line) =>
                        line.includes('queue_database_unavailable') &&
                        line.includes('"error_class":"DatabaseDownError"'),
                ),
                true,
            );
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('D-752: galat database berkode: kodenya ikut dicatat, pesannya tidak', async () => {
        let failures = 1;
        const h = startDispatcher({
            prepare: async () => {
                if (failures > 0) {
                    failures -= 1;
                    throw Object.assign(new DatabaseDownError(), {
                        code: 'HANDSHAKE_NO_SSL_SUPPORT',
                    });
                }

                await ensureSchema(pool);
            },
        });

        try {
            await until(
                () =>
                    h.logs.some(
                        (line) =>
                            line.includes('queue_database_unavailable') &&
                            line.includes(
                                '"error_code":"HANDSHAKE_NO_SSL_SUPPORT"',
                            ),
                    ),
                'log database tidak tersedia memuat kode galat',
            );

            assert.equal(
                h.logs.some((line) => line.includes(OTP_PHONE)),
                false,
            );
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('database mati saat mulai: log jelas, lalu berjalan setelah pulih', async () => {
        let failures = 1;
        const h = startDispatcher({
            prepare: async () => {
                if (failures > 0) {
                    failures -= 1;
                    throw new DatabaseDownError();
                }

                await ensureSchema(pool);
            },
        });
        const sender = newSender();
        const connection = fakeConnection();
        h.connections.set(sender, connection);
        const input = otp(sender);

        try {
            await store.enqueue(input);
            await until(
                () =>
                    h.logs.some((line) =>
                        line.includes('queue_database_unavailable'),
                    ),
                'log database tidak tersedia',
            );

            assert.equal(connection.calls.length, 0);

            await stateBecomes(input.requestId, 'accepted_by_client', 5_000);
            assert.equal(connection.calls.length, 1);
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('OPS-03: satu kiriman berjalan per nomor, nomor lain tidak menunggu', () => {
    void test('nomor yang menggantung tidak menahan nomor lain', async () => {
        const h = startDispatcher();
        const stuckSender = newSender();
        const otherSender = newSender();
        const stuck = fakeConnection();
        stuck.behavior = () => new Promise<void>(() => undefined);
        const other = fakeConnection();
        h.connections.set(stuckSender, stuck);
        h.connections.set(otherSender, other);
        const blocked = notification(stuckSender);
        const free = otp(otherSender);

        try {
            await store.enqueue(blocked);
            h.dispatcher.wake();
            await until(
                () => stuck.calls.length === 1,
                'nomor pertama mengirim',
            );
            await store.enqueue(free);
            h.dispatcher.wake();
            await stateBecomes(free.requestId, 'accepted_by_client');

            assert.equal((await rowOf(blocked.requestId)).state, 'attempted');
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.13: berhenti', () => {
    void test('stop() menunggu kiriman yang berjalan dan pencatatannya', async () => {
        const h = startDispatcher({ sendTimeoutMs: 20_000 });
        const sender = newSender();
        const connection = fakeConnection();
        connection.behavior = () => pause(100);
        h.connections.set(sender, connection);
        const input = otp(sender);

        await store.enqueue(input);
        h.dispatcher.wake();
        await until(() => connection.calls.length === 1, 'kirim berjalan');
        await h.dispatcher.stop();

        assert.equal(
            (await rowOf(input.requestId)).state,
            'accepted_by_client',
        );
    });

    void test('setelah stop() tidak ada pesan baru yang diambil', async () => {
        const h = startDispatcher();
        const sender = newSender();
        const connection = fakeConnection();
        h.connections.set(sender, connection);
        const input = otp(sender);

        await h.dispatcher.stop();
        await store.enqueue(input);
        h.dispatcher.wake();
        await pause(50);

        assert.equal((await rowOf(input.requestId)).state, 'queued');
        assert.equal(connection.calls.length, 0);
        await deleteRowsOfSenders(pool, sender);
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.16: log per kiriman', () => {
    void test('message_attempt memuat request_id, sender, kind, nomor tersamar, attempt, state, error_code', async () => {
        const h = startDispatcher();
        const sender = newSender();
        h.connections.set(sender, fakeConnection());
        const input = otp(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await stateBecomes(input.requestId, 'accepted_by_client');
            await until(
                () => h.logs.some((line) => line.includes('message_attempt')),
                'log message_attempt',
            );

            const line = h.logs.find((item) =>
                item.includes('message_attempt'),
            );

            assert.deepEqual(JSON.parse(line ?? '{}'), {
                level: 'info',
                event: 'message_attempt',
                request_id: input.requestId,
                sender,
                kind: 'otp',
                phone: '6281****7890',
                attempt: 1,
                state: 'accepted_by_client',
                error_code: null,
            });
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('D-734: tiap OTP yang ditutup otp_expired meninggalkan satu log warn tanpa isi', async () => {
        const clock = { now: T0 + 5 * MINUTE };
        const sender = newSender();
        const inputs = [otp(sender), otp(sender)];

        for (const input of inputs) {
            await store.enqueue(input);
        }

        const h = startDispatcher({ clock });
        const connection = fakeConnection();
        h.connections.set(sender, connection);

        try {
            for (const input of inputs) {
                const row = await stateBecomes(input.requestId, 'failed');

                assert.equal(row.error_code, 'otp_expired');
            }

            await pause(50);

            const lines = h.logs
                .map((line) => JSON.parse(line) as Record<string, unknown>)
                .filter((line) => line.sender === sender);

            assert.deepEqual(
                lines,
                inputs.map((input) => ({
                    level: 'warn',
                    event: 'message_attempt',
                    request_id: input.requestId,
                    sender,
                    kind: 'otp',
                    phone: '6281****7890',
                    attempt: 0,
                    state: 'failed',
                    error_code: 'otp_expired',
                })),
            );
            assert.equal(connection.calls.length, 0);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('log semua skenario berkas ini tanpa isi pesan, kode OTP, atau nomor lengkap', () => {
        const output = allLogs.join('\n');

        assert.notEqual(output, '');
        assert.equal(output.includes(OTP_BODY), false, 'isi OTP');
        assert.equal(output.includes(OTP_CODE), false, 'kode OTP');
        assert.equal(
            output.includes(NOTIFICATION_BODY),
            false,
            'isi pemberitahuan',
        );
        assert.equal(output.includes('Budi'), false, 'nama di isi pesan');
        assert.equal(output.includes(OTP_PHONE), false, 'nomor OTP lengkap');
        assert.equal(
            output.includes(NOTIFICATION_PHONE),
            false,
            'nomor pemberitahuan lengkap',
        );
        assert.equal(output.includes('gagal kirim'), false, 'pesan galat');
    });
});

class DatabaseDownError extends Error {
    constructor() {
        super(`database mati saat menulis ${OTP_PHONE}`);
        this.name = 'DatabaseDownError';
    }
}

// D-743 (keputusan user 17 Des 2026), domains/12-whatsapp-service/spec.md §4.10:
// banyak sesi lewat registry. Folder sesi di storage/test-<acak>; koneksi palsu.
const storageRoot = fileURLToPath(new URL('../storage', import.meta.url));

type RegistryHarness = {
    root: string;
    registry: SessionRegistry;
    /** Koneksi palsu per kunci; dibuat saat registry membuka sesi itu. */
    fakes: Map<string, FakeConnection>;
};

function asStarted(fake: FakeConnection): StartedConnection {
    return {
        ...fake,
        getState: () => fake.state,
        sendText: (phone, message) => fake.sendText(phone, message),
        getQr: () => null,
        getAccount: () => null,
        getLastConnectedAt: () => null,
        resetPairing: () =>
            Promise.resolve({ ok: true, deviceUnlinked: false }),
        discardSession: () =>
            Promise.resolve({ ok: true, deviceUnlinked: false }),
        stop: () => Promise.resolve(),
    };
}

/** Registry nyata atas folder test; `stored` = folder sesi cabang yang sudah ada. */
function createTestRegistry(
    t: TestContext,
    stored: string[],
    states: Record<string, ConnectionState> = {},
    root?: string,
): RegistryHarness {
    const rootDir = root ?? createRoot(t);

    for (const key of stored) {
        mkdirSync(join(rootDir, key), { recursive: true, mode: 0o700 });
    }

    const fakes = new Map<string, FakeConnection>();
    const registry = createSessionRegistry({
        rootDir,
        log: () => undefined,
        startConnection: ({ authDir }) => {
            const key = basename(authDir);
            const fake = fakeConnection(states[key] ?? 'connected');
            fakes.set(key, fake);

            return asStarted(fake);
        },
    });

    return { root: rootDir, registry, fakes };
}

function createRoot(t: TestContext): string {
    mkdirSync(storageRoot, { recursive: true });
    const root = mkdtempSync(join(storageRoot, 'test-'));

    t.after(() => {
        rmSync(root, { recursive: true, force: true });
    });

    return root;
}

function fakeOf(r: RegistryHarness, key: string): FakeConnection {
    const fake = r.fakes.get(key);
    assert.ok(fake, `sesi ${key} belum dibuka`);

    return fake;
}

// Hanya log message_attempt: log message_check (pertanyaan ke aplikasi) punya
// request_id yang sama dan diperiksa di test-nya sendiri.
function logsOf(h: Harness, requestId: string): Record<string, unknown>[] {
    return h.logs
        .map((line) => JSON.parse(line) as Record<string, unknown>)
        .filter(
            (line) =>
                line.event === 'message_attempt' &&
                line.request_id === requestId.toLowerCase(),
        );
}

void describe('domains/12-whatsapp-service/spec.md §4.10: banyak sesi lewat registry', () => {
    void test('satu cabang terputus, cabang lain tetap mengirim', async (t) => {
        const down = newBranch();
        const up = newBranch();
        const r = createTestRegistry(t, [down, up], { [down]: 'disconnected' });
        await r.registry.start();
        const h = startDispatcher({ registry: r.registry });
        const waiting = notification(down);
        const sent = notification(up);

        try {
            await store.enqueue(waiting);
            await store.enqueue(sent);
            h.dispatcher.wake();
            await stateBecomes(sent.requestId, 'accepted_by_client');
            await pause(50);

            const row = await rowOf(waiting.requestId);

            assert.equal(row.state, 'queued');
            assert.equal(row.attempt, 0);
            assert.equal(row.body, NOTIFICATION_BODY);
            assert.equal(fakeOf(r, down).calls.length, 0);
            assert.equal(fakeOf(r, up).calls.length, 1);
        } finally {
            await h.dispatcher.stop();
            await r.registry.stop();
        }
    });
});

void describe('D-743, Contoh E: sesi cabang dihapus saat pesannya sedang dikirim', () => {
    void test('kiriman gagal setelah sesi dihapus: failed session_deleted langsung, isi kosong, tidak lewat queued', async (t) => {
        const branch = newBranch();
        const r = createTestRegistry(t, [branch]);
        await r.registry.start();
        const h = startDispatcher({
            registry: r.registry,
            sendTimeoutMs: 20_000,
        });
        const fake = fakeOf(r, branch);
        let fail: (error: Error) => void = () => undefined;
        fake.behavior = () =>
            new Promise<void>((_resolve, reject) => {
                fail = reject;
            });
        const input = notification(branch);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(
                () => fake.calls.length === 1,
                'kirim berjalan (09.00.00)',
            );
            await r.registry.remove(branch);
            fail(new Error('gagal kirim'));

            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(row.error_code, 'session_deleted');
            assert.equal(row.body, null);
            assert.equal(row.attempt, 1);
            await pause(50);
            assert.deepEqual(
                logsOf(h, input.requestId).map((line) => [
                    line.state,
                    line.error_code,
                ]),
                [['failed', 'session_deleted']],
            );
        } finally {
            await h.dispatcher.stop();
            await r.registry.stop();
        }
    });

    void test('kiriman berhasil setelah sesi dihapus: tetap accepted_by_client', async (t) => {
        const branch = newBranch();
        const r = createTestRegistry(t, [branch]);
        await r.registry.start();
        const h = startDispatcher({
            registry: r.registry,
            sendTimeoutMs: 20_000,
        });
        const fake = fakeOf(r, branch);
        let finish: () => void = () => undefined;
        fake.behavior = () =>
            new Promise<void>((resolve) => {
                finish = resolve;
            });
        const input = notification(branch);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(() => fake.calls.length === 1, 'kirim berjalan');
            await r.registry.remove(branch);
            finish();

            const row = await stateBecomes(
                input.requestId,
                'accepted_by_client',
            );

            assert.equal(row.body, null);
        } finally {
            await h.dispatcher.stop();
            await r.registry.stop();
        }
    });
});

void describe('D-743, D-734: sesi dihapus saat menunggu hasil kiriman yang lewat 20 detik', () => {
    async function timedOutThenRemoved(t: TestContext): Promise<{
        h: Harness;
        r: RegistryHarness;
        input: EnqueueInput;
        settle: { resolve: () => void; reject: (error: Error) => void };
    }> {
        const branch = newBranch();
        const r = createTestRegistry(t, [branch]);
        await r.registry.start();
        const h = startDispatcher({ registry: r.registry });
        const fake = fakeOf(r, branch);
        const settle = {
            resolve: (): void => undefined,
            reject: (_error: Error): void => undefined,
        };
        fake.behavior = () =>
            new Promise<void>((resolve, reject) => {
                settle.resolve = resolve;
                settle.reject = reject;
            });
        const input = notification(branch);

        await store.enqueue(input);
        h.dispatcher.wake();
        await until(() => fake.calls.length === 1, 'kirim pertama');
        await pause(SHORT_TIMEOUT_MS * 3);
        assert.equal((await rowOf(input.requestId)).state, 'attempted');
        await r.registry.remove(branch);

        return { h, r, input, settle };
    }

    void test('hasil gagal datang: failed session_deleted, tidak dijadwalkan ulang', async (t) => {
        const { h, r, input, settle } = await timedOutThenRemoved(t);

        try {
            settle.reject(new Error('gagal kirim'));
            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(row.error_code, 'session_deleted');
            assert.equal(row.body, null);
        } finally {
            await h.dispatcher.stop();
            await r.registry.stop();
        }
    });

    void test('hasil sukses datang: accepted_by_client', async (t) => {
        const { h, r, input, settle } = await timedOutThenRemoved(t);

        try {
            settle.resolve();
            await stateBecomes(input.requestId, 'accepted_by_client');
        } finally {
            await h.dispatcher.stop();
            await r.registry.stop();
        }
    });

    void test('hasil tidak pernah datang: saat jam coba ulang tiba ditutup failed session_deleted; sukses sesudahnya hanya di log', async (t) => {
        const { h, r, input, settle } = await timedOutThenRemoved(t);

        try {
            h.clock.now = T0 + MINUTE - 1;
            await pause(50);
            assert.equal((await rowOf(input.requestId)).state, 'attempted');

            h.clock.now = T0 + MINUTE;
            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(row.error_code, 'session_deleted');
            assert.equal(row.body, null);

            settle.resolve();
            await until(
                () =>
                    h.logs.some((line) => line.includes('late_result_ignored')),
                'sukses terlambat dicatat di log',
            );
            assert.equal((await rowOf(input.requestId)).state, 'failed');
        } finally {
            await h.dispatcher.stop();
            await r.registry.stop();
        }
    });
});

void describe('D-743: service dimulai ulang', () => {
    void test('service mati setelah folder dihapus: pesan cabang itu ditutup session_deleted, cabang dengan sesi tersimpan tidak', async (t) => {
        const deleted = newBranch();
        const kept = newBranch();
        // Folder sesi deleted sudah tidak ada; kept masih tersimpan dan terputus.
        const r = createTestRegistry(t, [kept], { [kept]: 'disconnected' });
        const closed = notification(deleted);
        const waiting = notification(kept);
        await store.enqueue(closed);
        await store.enqueue(waiting);
        await r.registry.start();
        const h = startDispatcher({ registry: r.registry });

        try {
            const row = await stateBecomes(closed.requestId, 'failed');

            assert.equal(row.error_code, 'session_deleted');
            assert.equal(row.body, null);
            await pause(50);
            assert.equal((await rowOf(waiting.requestId)).state, 'queued');
        } finally {
            await h.dispatcher.stop();
            await r.registry.stop();
        }
    });

    void test('WhatsApp memutus tautan cabang lalu service mulai ulang dengan folder sesi kosong: tetap terdaftar, pesan tetap queued', async (t) => {
        const branch = newBranch();
        const r = createTestRegistry(t, [branch], {
            [branch]: 'needs_pairing',
        });
        const input = notification(branch);
        await store.enqueue(input);
        await r.registry.start();
        const h = startDispatcher({ registry: r.registry });

        try {
            assert.notEqual(r.registry.get(branch), null);
            h.dispatcher.wake();
            await pause(100);

            const row = await rowOf(input.requestId);

            assert.equal(row.state, 'queued');
            assert.equal(row.attempt, 0);
            assert.equal(row.body, NOTIFICATION_BODY);
        } finally {
            await h.dispatcher.stop();
            await r.registry.stop();
        }
    });

    void test('tidak ada pesan cabang ditutup sebelum daftar sesi dimuat: dispatcher dinyalakan setelah start() selesai', async (t) => {
        const branch = newBranch();
        const r = createTestRegistry(t, [branch], { [branch]: 'disconnected' });
        const input = notification(branch);
        await store.enqueue(input);

        assert.equal(
            r.registry.get(branch),
            null,
            'sebelum start: belum dimuat',
        );

        await r.registry.start();

        assert.notEqual(r.registry.get(branch), null, 'segera setelah start');

        const h = startDispatcher({ registry: r.registry });

        try {
            await pause(100);
            assert.equal((await rowOf(input.requestId)).state, 'queued');
        } finally {
            await h.dispatcher.stop();
            await r.registry.stop();
        }
    });
});

// G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20, D-960 sampai D-964:
// tepat sebelum setiap percobaan kirim pemberitahuan, pengirim bertanya ke
// aplikasi (pemeriksa palsu di sini) dan hanya mengirim bila dijawab boleh.
const OTHER_PHONE = '6285733334444';
const CHECK_RETRY_GAPS_S = [1, 2, 4, 8, 16, 30, 30];
const UNSENDABLE_CODES = [
    'superseded',
    'appointment_changed',
    'session_passed',
    'delay_changed',
    'recipient_missing',
    'recipient_changed',
    'message_unknown',
] as const;

type CheckCall = { requestId: string; phone: string };

type FakeChecker = MessageChecker & {
    calls: CheckCall[];
    /** Jam palsu saat tiap pertanyaan diajukan. */
    callTimes: number[];
    inFlight: number;
    maxInFlight: number;
    /** Jawaban untuk satu pertanyaan; bawaan boleh. Promise yang tidak selesai = menggantung. */
    answer: (call: CheckCall) => CheckOutcome | Promise<CheckOutcome>;
};

const UNANSWERED: CheckOutcome = { result: 'unanswered', httpStatus: 500 };
const HANG = (): Promise<CheckOutcome> =>
    new Promise<CheckOutcome>(() => undefined);

function fakeChecker(clock: { now: number }): FakeChecker {
    const fake: FakeChecker = {
        calls: [],
        callTimes: [],
        inFlight: 0,
        maxInFlight: 0,
        answer: () => ({ result: 'send' }),
        check: (requestId, phone, signal) => {
            const call = { requestId, phone };
            fake.calls.push(call);
            fake.callTimes.push(clock.now);
            fake.inFlight += 1;
            fake.maxInFlight = Math.max(fake.maxInFlight, fake.inFlight);

            return new Promise<CheckOutcome>((resolve) => {
                signal.addEventListener(
                    'abort',
                    () => {
                        resolve({
                            result: 'unanswered',
                            errorClass: 'AbortError',
                        });
                    },
                    { once: true },
                );
                void Promise.resolve(fake.answer(call)).then(resolve);
            }).finally(() => {
                fake.inFlight -= 1;
            });
        },
    };

    return fake;
}

/** Jawaban yang baru dilepas test: pertanyaan menggantung sampai `release`. */
function gate(): {
    promise: Promise<CheckOutcome>;
    release: (outcome: CheckOutcome) => void;
} {
    let release: (outcome: CheckOutcome) => void = () => undefined;
    const promise = new Promise<CheckOutcome>((resolve) => {
        release = resolve;
    });

    return { promise, release };
}

function checkLogs(h: Harness): Record<string, unknown>[] {
    return h.logs
        .map((line) => JSON.parse(line) as Record<string, unknown>)
        .filter((entry) => entry.event === 'message_check');
}

async function setUp(
    options: { state?: ConnectionState; sendTimeoutMs?: number } = {},
): Promise<{
    h: Harness;
    checker: FakeChecker;
    clock: { now: number };
    sender: string;
    connection: FakeConnection;
}> {
    const clock = { now: T0 };
    const checker = fakeChecker(clock);
    const h = startDispatcher({
        clock,
        checker,
        sendTimeoutMs: options.sendTimeoutMs,
    });
    const sender = newSender();
    const connection = fakeConnection(options.state ?? 'connected');
    h.connections.set(sender, connection);

    return { h, checker, clock, sender, connection };
}

void describe('G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20 Contoh A: nomor terputus lalu tersambung, jadwal mundur sudah berubah', () => {
    void test('terputus: tidak bertanya apa pun dan pesan tetap queued; tersambung: ditanyakan sekali, delay_changed menutup pesan tanpa sendText', async () => {
        const { h, checker, clock, sender, connection } = await setUp({
            state: 'disconnected',
        });
        const input = notification(sender);
        checker.answer = () => ({ result: 'reject', reason: 'delay_changed' });

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            clock.now = T0 + 2 * 60 * MINUTE;
            await pause(100);

            assert.equal(
                checker.calls.length,
                0,
                'tidak bertanya saat terputus',
            );
            assert.equal((await rowOf(input.requestId)).state, 'queued');

            connection.state = 'connected';
            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(checker.calls.length, 1);
            assert.deepEqual(checker.calls[0], {
                requestId: input.requestId.toLowerCase(),
                phone: NOTIFICATION_PHONE,
            });
            assert.equal(row.error_code, 'delay_changed');
            assert.equal(row.body, null);
            assert.equal(row.attempt, 0);
            assert.equal(connection.calls.length, 0);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('perlu scan QR: juga tidak bertanya', async () => {
        const { h, checker, clock, sender } = await setUp({
            state: 'needs_pairing',
        });
        const input = notification(sender);

        try {
            await store.enqueue(input);
            clock.now = T0 + MINUTE;
            h.dispatcher.wake();
            await pause(100);

            assert.equal(checker.calls.length, 0);
            assert.equal((await rowOf(input.requestId)).state, 'queued');
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20, D-963: jawaban tidak boleh', () => {
    for (const code of UNSENDABLE_CODES) {
        void test(`jawaban ${code}: sendText tidak dipanggil; pesan failed dengan kode itu dan isi kosong`, async () => {
            const { h, checker, sender, connection } = await setUp();
            const input = notification(sender);
            checker.answer = () => ({ result: 'reject', reason: code });

            try {
                await store.enqueue(input);
                h.dispatcher.wake();
                const row = await stateBecomes(input.requestId, 'failed');

                assert.equal(row.error_code, code);
                assert.equal(row.body, null);
                assert.equal(row.attempt, 0);
                await pause(50);
                assert.equal(connection.calls.length, 0);
                assert.equal(checker.calls.length, 1);
            } finally {
                await h.dispatcher.stop();
            }
        });
    }
});

void describe('G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20, D-960: jawaban boleh', () => {
    void test('terkirim tepat satu kali dengan nomor dan isi semula; pemeriksa dipanggil tepat sekali', async () => {
        const { h, checker, sender, connection } = await setUp();
        const input = notification(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            const row = await stateBecomes(
                input.requestId,
                'accepted_by_client',
            );

            assert.equal(row.attempt, 1);
            assert.deepEqual(connection.calls, [
                { phone: NOTIFICATION_PHONE, message: NOTIFICATION_BODY },
            ]);
            await pause(50);
            assert.equal(checker.calls.length, 1);
            assert.equal(connection.calls.length, 1);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('OTP tidak pernah ditanyakan dan tetap terkirim', async () => {
        const { h, checker, sender, connection } = await setUp();
        const input = otp(sender);

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await stateBecomes(input.requestId, 'accepted_by_client');

            assert.equal(checker.calls.length, 0);
            assert.equal(connection.calls.length, 1);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('nomor tanpa sesi: ditutup session_deleted tanpa bertanya', async () => {
        const clock = { now: T0 };
        const checker = fakeChecker(clock);
        const h = startDispatcher({ clock, checker });
        const input = notification(newSender());

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(row.error_code, 'session_deleted');
            assert.equal(checker.calls.length, 0);
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20, D-960: coba ulang dan kembali ke antrean, percobaan berikutnya ditanyakan lagi', () => {
    void test('gagal sekali (send_failed) lalu +1 menit: ditanyakan lagi sebelum percobaan ke-2; superseded menutup dengan attempt 1', async () => {
        const { h, checker, clock, sender, connection } = await setUp();
        const input = notification(sender);
        connection.behavior = () => Promise.reject(new Error('gagal kirim'));

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(async () => {
                const row = await rowOf(input.requestId);

                return row.attempt === 1 && row.state === 'queued';
            }, 'percobaan 1 gagal dan dijadwalkan ulang');
            assert.equal(checker.calls.length, 1);

            checker.answer = () => ({ result: 'reject', reason: 'superseded' });
            clock.now = T0 + MINUTE;
            const row = await stateBecomes(input.requestId, 'failed');

            assert.equal(row.error_code, 'superseded');
            assert.equal(row.attempt, 1);
            assert.equal(checker.calls.length, 2);
            assert.equal(connection.calls.length, 1);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('kiriman dikembalikan ke antrean karena nomor terputus di tengah kirim: ditanyakan lagi sebelum dikirim ulang', async () => {
        const { h, checker, clock, sender, connection } = await setUp();
        const input = notification(sender);
        const events: string[] = [];
        checker.answer = () => {
            events.push('tanya');

            return { result: 'send' };
        };
        connection.behavior = () => {
            events.push('kirim');

            if (connection.calls.length === 1) {
                connection.state = 'disconnected';

                return Promise.reject(new Error('putus'));
            }

            return Promise.resolve();
        };

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(async () => {
                const row = await rowOf(input.requestId);

                return (
                    connection.calls.length === 1 &&
                    row.state === 'queued' &&
                    row.attempt === 0
                );
            }, 'kiriman dikembalikan ke antrean');

            connection.state = 'connected';
            clock.now = T0 + 5 * SECOND;
            await stateBecomes(input.requestId, 'accepted_by_client');

            assert.deepEqual(events, ['tanya', 'kirim', 'tanya', 'kirim']);
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20 Contoh B, D-962: aplikasi tidak menjawab', () => {
    void test('pesan tetap queued dan ditanyakan lagi tepat pada +1, +2, +4, +8, +16, +30, +30 dtk; lalu boleh dan terkirim sekali', async () => {
        const { h, checker, clock, sender, connection } = await setUp();
        const input = notification(sender);
        checker.answer = () =>
            checker.calls.length > CHECK_RETRY_GAPS_S.length
                ? { result: 'send' }
                : UNANSWERED;

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            let at = T0;
            let asked = 1;
            await until(
                () => checkLogs(h).length === asked,
                'pertanyaan 1 selesai',
            );

            for (const gap of CHECK_RETRY_GAPS_S) {
                const next = at + gap * SECOND;
                clock.now = next - 1;
                await pause(60);
                assert.equal(
                    checker.calls.length,
                    asked,
                    `belum ${String(gap)} dtk`,
                );
                assert.equal((await rowOf(input.requestId)).state, 'queued');
                assert.equal((await rowOf(input.requestId)).attempt, 0);

                clock.now = next;
                asked += 1;
                await until(
                    () => checkLogs(h).length === asked,
                    `pertanyaan ${String(asked)} selesai`,
                );
                assert.equal(checker.callTimes.at(-1), next);
                at = next;
            }

            await stateBecomes(input.requestId, 'accepted_by_client');
            assert.equal(connection.calls.length, 1);
            assert.equal(checker.calls.length, CHECK_RETRY_GAPS_S.length + 1);
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20 Contoh D: satu pesan yang galat tidak menahan pesan di belakangnya', () => {
    void test('A tidak pernah terjawab dan B boleh: B terkirim, A tetap queued dan ditanyakan menurut jedanya sendiri; tidak pernah dua pertanyaan serentak', async () => {
        const { h, checker, clock, sender, connection } = await setUp();
        const a = notification(sender);
        const b = { ...notification(sender), phone: OTHER_PHONE };
        checker.answer = (call) =>
            call.requestId === a.requestId.toLowerCase()
                ? UNANSWERED
                : { result: 'send' };

        try {
            await store.enqueue(a);
            await store.enqueue(b);
            h.dispatcher.wake();
            await until(() => checkLogs(h).length === 1, 'A ditanyakan');

            // Jadwal B tiba (T0 + 4 dtk) dan jeda A (1 dtk) sudah lewat.
            clock.now = T0 + 4 * SECOND;
            await stateBecomes(b.requestId, 'accepted_by_client');

            assert.deepEqual(connection.calls, [
                { phone: OTHER_PHONE, message: NOTIFICATION_BODY },
            ]);
            const rowA = await rowOf(a.requestId);

            assert.equal(rowA.state, 'queued');
            assert.equal(rowA.attempt, 0);
            assert.equal(rowA.error_code, null);

            clock.now = T0 + 10 * SECOND;
            await until(
                () =>
                    checker.calls.filter(
                        (call) => call.requestId === a.requestId.toLowerCase(),
                    ).length >= 3,
                'A ditanyakan lagi menurut jedanya',
            );

            const times = checker.calls
                .map((call, index) => [
                    call.requestId,
                    checker.callTimes[index],
                ])
                .filter(
                    ([requestId]) => requestId === a.requestId.toLowerCase(),
                )
                .map(([, time]) => time);

            assert.deepEqual(times.slice(0, 3), [
                T0,
                T0 + 4 * SECOND,
                T0 + 10 * SECOND,
            ]);
            assert.equal(
                checker.calls.filter(
                    (call) => call.requestId === b.requestId.toLowerCase(),
                ).length,
                1,
            );
            assert.equal(checker.maxInFlight, 1);
            assert.equal((await rowOf(a.requestId)).attempt, 0);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('aplikasi mati total dengan tiga pemberitahuan di satu nomor: tiap pesan menunggu jedanya sendiri tanpa berputar; setelah aplikasi hidup ketiganya terkirim sekali berjarak 4 dtk', async () => {
        const { h, checker, clock, sender, connection } = await setUp();
        const inputs = [
            notification(sender),
            notification(sender),
            notification(sender),
        ];
        checker.answer = () => UNANSWERED;
        // Ketiganya sudah jatuh tempo sejak sebelum dispatcher bertanya.
        const base = T0 + 8 * SECOND;
        clock.now = base;

        try {
            for (const input of inputs) {
                await store.enqueue(input);
            }

            h.dispatcher.wake();
            await until(
                () => checkLogs(h).length === 3,
                'tiga pertanyaan pertama',
            );
            const thresholds = [0, 1, 3, 7, 15];

            for (let offset = 1; offset <= 16; offset += 1) {
                clock.now = base + offset * SECOND;
                const expected =
                    3 *
                    thresholds.filter((threshold) => threshold <= offset)
                        .length;
                await until(
                    () => checkLogs(h).length === expected,
                    `${String(expected)} pertanyaan pada +${String(offset)} dtk`,
                );
                await pause(30);
                assert.equal(
                    checker.calls.length,
                    expected,
                    `tanpa tambahan pada +${String(offset)} dtk`,
                );
            }

            assert.equal(connection.calls.length, 0);

            checker.answer = () => ({ result: 'send' });
            clock.now = base + 31 * SECOND;

            for (let sent = 1; sent <= 3; sent += 1) {
                await until(
                    () => connection.calls.length === sent,
                    `kiriman ke-${String(sent)}`,
                );
                await pause(50);
                assert.equal(connection.calls.length, sent, 'jeda 4 dtk');
                clock.now += 4 * SECOND;
            }

            for (const input of inputs) {
                assert.equal(
                    (await stateBecomes(input.requestId, 'accepted_by_client'))
                        .attempt,
                    1,
                );
            }
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('G5-periksa-kirim: umur jawaban boleh', () => {
    /** N dijawab boleh pada T0, tetapi OTP mengambil giliran lebih dulu. */
    async function answeredThenOtpFirst(): Promise<{
        h: Harness;
        checker: FakeChecker;
        clock: { now: number };
        connection: FakeConnection;
        waiting: EnqueueInput;
    }> {
        const { h, checker, clock, sender, connection } = await setUp();
        const waiting = notification(sender);
        const held = gate();
        checker.answer = (call) =>
            call.requestId === waiting.requestId.toLowerCase()
                ? held.promise
                : { result: 'send' };
        await store.enqueue(waiting);
        h.dispatcher.wake();
        await until(() => checker.calls.length === 1, 'pertanyaan berjalan');

        await store.enqueue(otp(sender));
        held.release({ result: 'send' });
        await until(
            () => connection.calls.length === 1,
            'OTP mengambil giliran',
        );

        assert.equal(connection.calls[0]?.phone, OTP_PHONE);
        assert.equal((await rowOf(waiting.requestId)).state, 'queued');

        return { h, checker, clock, connection, waiting };
    }

    void test('berumur 5.001 md saat giliran tiba: ditanyakan lagi sebelum dikirim', async () => {
        const { h, checker, clock, connection, waiting } =
            await answeredThenOtpFirst();

        try {
            clock.now = T0 + 5_001;
            await stateBecomes(waiting.requestId, 'accepted_by_client');

            assert.equal(checker.calls.length, 2);
            assert.equal(connection.calls.length, 2);
            assert.equal(connection.calls[1]?.phone, NOTIFICATION_PHONE);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('berumur tepat 5.000 md: masih dipakai tanpa bertanya lagi', async () => {
        const { h, checker, clock, connection, waiting } =
            await answeredThenOtpFirst();

        try {
            clock.now = T0 + 5_000;
            await stateBecomes(waiting.requestId, 'accepted_by_client');

            assert.equal(checker.calls.length, 1);
            assert.equal(connection.calls.length, 2);
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20 Contoh C, D-964: pertanyaan tidak menahan OTP dan nomor lain', () => {
    void test('pertanyaan pemberitahuan menggantung: OTP nomor itu terkirim tanpa menunggu; sesudah jawaban boleh, pemberitahuan terkirim setelah jeda 4 dtk', async () => {
        const { h, checker, clock, sender, connection } = await setUp();
        const waiting = notification(sender);
        const code = otp(sender);
        const held = gate();
        checker.answer = () => held.promise;

        try {
            await store.enqueue(waiting);
            h.dispatcher.wake();
            await until(
                () => checker.calls.length === 1,
                'pertanyaan menggantung',
            );

            await store.enqueue(code);
            await stateBecomes(code.requestId, 'accepted_by_client');
            assert.deepEqual(
                connection.calls.map((call) => call.phone),
                [OTP_PHONE],
            );

            held.release({ result: 'send' });
            await pause(60);
            assert.equal(connection.calls.length, 1, 'jeda 4 dtk setelah OTP');

            clock.now = T0 + 4 * SECOND;
            await stateBecomes(waiting.requestId, 'accepted_by_client');

            assert.deepEqual(
                connection.calls.map((call) => call.phone),
                [OTP_PHONE, NOTIFICATION_PHONE],
            );
            assert.equal(checker.calls.length, 1);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('satu nomor menggantung tidak menahan nomor lain', async () => {
        const clock = { now: T0 };
        const checker = fakeChecker(clock);
        const h = startDispatcher({ clock, checker });
        const stuck = notification(newSender());
        const free = notification(newSender());
        const stuckConnection = fakeConnection();
        const freeConnection = fakeConnection();
        h.connections.set(stuck.sender, stuckConnection);
        h.connections.set(free.sender, freeConnection);
        checker.answer = (call) =>
            call.requestId === stuck.requestId.toLowerCase()
                ? HANG()
                : { result: 'send' };

        try {
            await store.enqueue(stuck);
            await store.enqueue(free);
            h.dispatcher.wake();
            await stateBecomes(free.requestId, 'accepted_by_client');

            assert.equal(freeConnection.calls.length, 1);
            assert.equal(stuckConnection.calls.length, 0);
            assert.equal((await rowOf(stuck.requestId)).state, 'queued');
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('selama kiriman satu nomor berjalan, pemeriksa tidak dipanggil untuk nomor itu; nomor lain tetap ditanyai', async () => {
        const { h, checker, clock, sender, connection } = await setUp({
            sendTimeoutMs: 20_000,
        });
        const first = notification(sender);
        const second = notification(sender);
        const other = notification(newSender());
        const otherConnection = fakeConnection();
        h.connections.set(other.sender, otherConnection);
        connection.behavior = () => new Promise<void>(() => undefined);

        try {
            await store.enqueue(first);
            await store.enqueue(second);
            h.dispatcher.wake();
            await until(
                () => connection.calls.length === 1,
                'kiriman pertama berjalan',
            );

            clock.now = T0 + 4 * SECOND;
            await store.enqueue(other);
            await stateBecomes(other.requestId, 'accepted_by_client');
            await pause(100);

            assert.deepEqual(
                checker.calls.map((call) => call.requestId),
                [first.requestId.toLowerCase(), other.requestId.toLowerCase()],
            );
            assert.equal((await rowOf(second.requestId)).state, 'queued');
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('G5-periksa-kirim: pesan basi ditutup beruntun', () => {
    void test('30 pesan basi ditutup berturut-turut tanpa jeda 4 dtk; pesan ke-31 yang boleh terkirim tanpa menunggu 30 x 4 dtk; next_send_at hanya bergeser oleh kiriman sungguhan', async () => {
        const { h, checker, clock, sender, connection } = await setUp();
        const stale = Array.from({ length: 30 }, () => notification(sender));
        const staleIds = new Set(
            stale.map((input) => input.requestId.toLowerCase()),
        );
        checker.answer = (call) =>
            staleIds.has(call.requestId)
                ? { result: 'reject', reason: 'superseded' }
                : { result: 'send' };

        try {
            for (const input of stale) {
                await store.enqueue(input);
            }

            clock.now = T0 + 120 * SECOND;
            h.dispatcher.wake();

            for (const input of stale) {
                await until(
                    async () =>
                        (await rowOf(input.requestId)).state === 'failed',
                    `${input.requestId} ditutup`,
                    20_000,
                );
            }

            const [slot] = (
                await pool.query(
                    'SELECT next_send_at FROM sender_slots WHERE sender = ?',
                    [sender],
                )
            )[0] as { next_send_at: Date }[];

            assert.equal(
                slot?.next_send_at.getTime(),
                T0,
                'giliran tidak bergeser',
            );
            assert.equal(connection.calls.length, 0);

            const fresh = notification(sender, clock.now);
            await store.enqueue(fresh);
            await stateBecomes(fresh.requestId, 'accepted_by_client');

            assert.equal(connection.calls.length, 1);
            const [after] = (
                await pool.query(
                    'SELECT next_send_at FROM sender_slots WHERE sender = ?',
                    [sender],
                )
            )[0] as { next_send_at: Date }[];

            assert.equal(after?.next_send_at.getTime(), clock.now + 4 * SECOND);
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('G5-periksa-kirim: berhenti dan mulai ulang', () => {
    void test('stop() saat pertanyaan berjalan: pesan tetap queued tanpa kode galat; dispatcher baru bertanya lagi tanpa send_interrupted dan mengirim tepat sekali', async () => {
        const { h, checker, sender, connection } = await setUp();
        const input = notification(sender);
        checker.answer = () => HANG();

        await store.enqueue(input);
        h.dispatcher.wake();

        try {
            await until(
                () => checker.calls.length === 1,
                'pertanyaan berjalan',
            );
        } finally {
            await h.dispatcher.stop();
        }

        const stopped = await rowOf(input.requestId);

        assert.equal(stopped.state, 'queued');
        assert.equal(stopped.attempt, 0);
        assert.equal(stopped.error_code, null);

        const clock = { now: T0 + 2 * MINUTE };
        const second = startDispatcher({
            clock,
            prepare: async () => {
                await ensureSchema(pool);
                await store.failInterrupted(clock.now);
            },
        });
        second.connections.set(sender, connection);

        try {
            const row = await stateBecomes(
                input.requestId,
                'accepted_by_client',
            );

            assert.equal(row.error_code, null);
            assert.equal(connection.calls.length, 1);
        } finally {
            await second.dispatcher.stop();
        }
    });

    void test('"Kirim sekarang" memajukan pesan B saat pertanyaan untuk A berjalan: B tidak terkirim tanpa ditanyai', async () => {
        const { h, checker, clock, sender, connection } = await setUp();
        const a = notification(sender);
        const b = { ...notification(sender), phone: OTHER_PHONE };
        const events: string[] = [];
        const held = gate();
        checker.answer = (call) => {
            events.push(`tanya:${call.phone}`);

            return call.requestId === a.requestId.toLowerCase()
                ? held.promise
                : { result: 'send' };
        };
        connection.behavior = () => {
            events.push(`kirim:${String(connection.calls.at(-1)?.phone)}`);

            return Promise.resolve();
        };

        try {
            await store.enqueue(a);
            await store.enqueue(b);
            h.dispatcher.wake();
            await until(() => checker.calls.length === 1, 'A ditanyakan');

            await store.promote(b.requestId, T0);
            held.release({ result: 'send' });
            await until(() => connection.calls.length === 1, 'A terkirim');
            clock.now = T0 + 4 * SECOND;
            await stateBecomes(b.requestId, 'accepted_by_client');

            assert.deepEqual(events, [
                `tanya:${NOTIFICATION_PHONE}`,
                `kirim:${NOTIFICATION_PHONE}`,
                `tanya:${OTHER_PHONE}`,
                `kirim:${OTHER_PHONE}`,
            ]);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('jawaban boleh yang datang setelah pesan ditutup session_deleted tidak mengirim apa pun', async () => {
        const { h, checker, sender, connection } = await setUp();
        const input = notification(sender);
        const held = gate();
        checker.answer = () => held.promise;

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(
                () => checker.calls.length === 1,
                'pertanyaan berjalan',
            );

            h.connections.delete(sender);
            const closed = await stateBecomes(input.requestId, 'failed');
            held.release({ result: 'send' });
            await pause(100);

            assert.equal(closed.error_code, 'session_deleted');
            assert.equal(connection.calls.length, 0);
            assert.equal((await rowOf(input.requestId)).state, 'failed');
        } finally {
            await h.dispatcher.stop();
        }
    });
});

void describe('G5-periksa-kirim: satu pertanyaan per nomor dan log message_check', () => {
    void test('paling banyak satu pertanyaan berjalan per nomor pada satu waktu', async () => {
        const { h, checker, clock, sender } = await setUp();
        checker.answer = async () => {
            await pause(20);

            return UNANSWERED;
        };

        // Jadwal ketiga pesan (T0, +4, +8 dtk) sudah tiba sebelum bertanya.
        clock.now = T0 + 8 * SECOND;

        try {
            for (let index = 0; index < 3; index += 1) {
                await store.enqueue(notification(sender));
            }

            h.dispatcher.wake();
            await until(() => checker.calls.length >= 3, 'tiga pertanyaan');
            await pause(100);

            assert.equal(checker.maxInFlight, 1);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('log message_check untuk send, reject, dan unanswered memuat kolomnya saja, tanpa nomor (lengkap atau tersamar) dan tanpa isi pesan', async () => {
        const clock = { now: T0 };
        const checker = fakeChecker(clock);
        const h = startDispatcher({ clock, checker });
        const allowed = notification(newSender());
        const rejected = notification(newSender());
        const silent = notification(newSender());
        const timedOut = notification(newSender());

        for (const input of [allowed, rejected, silent, timedOut]) {
            h.connections.set(input.sender, fakeConnection());
        }

        checker.answer = (call) => {
            switch (call.requestId) {
                case allowed.requestId.toLowerCase():
                    return { result: 'send' };
                case rejected.requestId.toLowerCase():
                    return { result: 'reject', reason: 'recipient_changed' };
                case silent.requestId.toLowerCase():
                    return { result: 'unanswered', httpStatus: 404 };
                default:
                    return { result: 'unanswered', errorClass: 'TimeoutError' };
            }
        };

        try {
            for (const input of [allowed, rejected, silent, timedOut]) {
                await store.enqueue(input);
            }

            h.dispatcher.wake();
            await until(
                () => checkLogs(h).length >= 4,
                'empat jawaban dicatat',
            );

            const byRequest = new Map(
                checkLogs(h).map((entry) => [entry.request_id, entry]),
            );

            assert.deepEqual(byRequest.get(allowed.requestId.toLowerCase()), {
                level: 'info',
                event: 'message_check',
                sender: allowed.sender,
                request_id: allowed.requestId.toLowerCase(),
                result: 'send',
            });
            assert.deepEqual(byRequest.get(rejected.requestId.toLowerCase()), {
                level: 'info',
                event: 'message_check',
                sender: rejected.sender,
                request_id: rejected.requestId.toLowerCase(),
                result: 'reject',
                reason: 'recipient_changed',
            });
            assert.deepEqual(byRequest.get(silent.requestId.toLowerCase()), {
                level: 'warn',
                event: 'message_check',
                sender: silent.sender,
                request_id: silent.requestId.toLowerCase(),
                result: 'unanswered',
                http_status: 404,
                retry_in_ms: 1_000,
            });
            assert.deepEqual(byRequest.get(timedOut.requestId.toLowerCase()), {
                level: 'warn',
                event: 'message_check',
                sender: timedOut.sender,
                request_id: timedOut.requestId.toLowerCase(),
                result: 'unanswered',
                error_class: 'TimeoutError',
                retry_in_ms: 1_000,
            });

            const lines = h.logs.filter((line) =>
                line.includes('"event":"message_check"'),
            );

            for (const line of lines) {
                assert.equal(
                    line.includes(NOTIFICATION_PHONE),
                    false,
                    'nomor lengkap',
                );
                assert.equal(
                    line.includes('6285****2222'),
                    false,
                    'nomor tersamar',
                );
                assert.equal(
                    line.includes(NOTIFICATION_BODY),
                    false,
                    'isi pesan',
                );
            }
        } finally {
            await h.dispatcher.stop();
        }
    });
});

// G5-tutup A1, domains/12-whatsapp-service/spec.md §4.20 (Jawaban boleh berlaku
// 5 dtk dan sekali pakai): umur jawaban boleh diperiksa lagi sesudah pesan
// didapat. Pengambilan yang tertahan dibuat dengan membungkus claimNext: pesan
// diambil dari database nyata, lalu jam palsu digeser sebesar `slow.ms`.
type SlowClaim = { ms: number };

function slowClaimStore(clock: { now: number }, slow: SlowClaim): MessageStore {
    return {
        ...store,
        claimNext: async (...args) => {
            const claimed = await store.claimNext(...args);

            if (claimed !== null) {
                clock.now += slow.ms;
            }

            return claimed;
        },
    };
}

type FinalColumns = { final_at: Date | null; report_due_at: Date | null };

async function finalColumnsOf(requestId: string): Promise<FinalColumns> {
    const [rows] = await pool.query(
        'SELECT final_at, report_due_at FROM outbound_messages WHERE request_id = ?',
        [requestId.toLowerCase()],
    );
    const [row] = rows as FinalColumns[];

    assert.ok(row, `baris ${requestId} tidak ada`);

    return row;
}

async function setUpSlowClaim(
    options: { store?: (inner: MessageStore) => MessageStore } = {},
): Promise<{
    h: Harness;
    checker: FakeChecker;
    clock: { now: number };
    slow: SlowClaim;
    sender: string;
    connection: FakeConnection;
}> {
    const clock = { now: T0 };
    const checker = fakeChecker(clock);
    const slow: SlowClaim = { ms: 0 };
    const slowStore = slowClaimStore(clock, slow);
    const h = startDispatcher({
        clock,
        checker,
        store:
            options.store === undefined ? slowStore : options.store(slowStore),
    });
    const sender = newSender();
    const connection = fakeConnection();
    h.connections.set(sender, connection);

    return { h, checker, clock, slow, sender, connection };
}

/** Pengambilan sudah selesai (jam sudah bergeser) dan pesan tidak lagi attempted. */
async function afterSlowClaim(
    clock: { now: number },
    atMs: number,
    requestId: string,
    label: string,
): Promise<Row> {
    await until(
        async () =>
            clock.now === atMs &&
            (await rowOf(requestId)).state !== 'attempted',
        label,
    );

    return rowOf(requestId);
}

void describe('G5-tutup A1, domains/12-whatsapp-service/spec.md §4.20: umur jawaban boleh diperiksa lagi sesudah pesan didapat', () => {
    void test('pengambilan tertunda sampai jawaban berumur 5.001 md: tidak dikirim, kembali queued dengan attempt semula tanpa message.final, ditanyakan lagi, lalu boleh dan terkirim tepat sekali', async () => {
        const { h, checker, clock, slow, sender, connection } =
            await setUpSlowClaim();
        const input = notification(sender);
        slow.ms = 5_001;

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            const returned = await afterSlowClaim(
                clock,
                T0 + 5_001,
                input.requestId,
                'pengambilan tertunda selesai',
            );

            assert.equal(connection.calls.length, 0, 'tidak ada sendText');
            assert.equal(returned.state, 'queued');
            assert.equal(returned.attempt, 0);
            assert.equal(returned.error_code, null);

            const columns = await finalColumnsOf(input.requestId);

            assert.equal(columns.final_at, null);
            assert.equal(columns.report_due_at, null);

            slow.ms = 0;
            clock.now = T0 + 5_001 + 1_000;
            await stateBecomes(input.requestId, 'accepted_by_client');

            assert.equal(checker.calls.length, 2);
            assert.deepEqual(
                checker.calls.map((call) => call.requestId),
                [input.requestId.toLowerCase(), input.requestId.toLowerCase()],
            );
            assert.equal(connection.calls.length, 1);
            assert.equal((await rowOf(input.requestId)).attempt, 1);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('jawaban basi lalu jawaban kedua appointment_changed: ditutup failed appointment_changed, percobaan 0, isi kosong, tidak pernah dikirim', async () => {
        const { h, checker, clock, slow, sender, connection } =
            await setUpSlowClaim();
        const input = notification(sender);
        checker.answer = () =>
            checker.calls.length === 1
                ? { result: 'send' }
                : { result: 'reject', reason: 'appointment_changed' };
        slow.ms = 5_001;

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await afterSlowClaim(
                clock,
                T0 + 5_001,
                input.requestId,
                'pengambilan tertunda selesai',
            );

            assert.equal(connection.calls.length, 0, 'tidak ada sendText');

            slow.ms = 0;
            clock.now = T0 + 5_001 + 1_000;
            const row = await stateBecomes(input.requestId, 'failed');
            await pause(50);

            assert.equal(row.error_code, 'appointment_changed');
            assert.equal(row.attempt, 0);
            assert.equal(row.body, null);
            assert.equal(connection.calls.length, 0);
            assert.equal(checker.calls.length, 2);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('penjaga batas: pengambilan tertunda sampai jawaban berumur tepat 5.000 md masih berlaku, terkirim satu kali tanpa bertanya lagi', async () => {
        const { h, checker, slow, sender, connection } = await setUpSlowClaim();
        const input = notification(sender);
        slow.ms = 5_000;

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await stateBecomes(input.requestId, 'accepted_by_client');
            await pause(50);

            assert.equal(connection.calls.length, 1);
            assert.equal(checker.calls.length, 1);
            assert.equal((await rowOf(input.requestId)).attempt, 1);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('penjaga OTP: pengambilan tertunda 30 dtk tidak menahan OTP dan pemeriksa tidak pernah dipanggil', async () => {
        const { h, checker, slow, sender, connection } = await setUpSlowClaim();
        const input = otp(sender);
        slow.ms = 30 * SECOND;

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await stateBecomes(input.requestId, 'accepted_by_client');

            assert.equal(connection.calls.length, 1);
            assert.equal(connection.calls[0]?.phone, OTP_PHONE);
            assert.equal(checker.calls.length, 0);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('returnToQueue gagal karena database saat jawaban basi: tidak dikirim, baris tetap attempted selama galat, lalu queued dengan attempt semula setelah database pulih dan ditanyakan lagi', async () => {
        let failures = 1;
        const { h, checker, clock, slow, sender, connection } =
            await setUpSlowClaim({
                store: (inner) => ({
                    ...inner,
                    returnToQueue: (requestId, nowMs) => {
                        if (failures > 0) {
                            failures -= 1;

                            return Promise.reject(
                                Object.assign(new DatabaseDownError(), {
                                    code: 'ECONNREFUSED',
                                }),
                            );
                        }

                        return store.returnToQueue(requestId, nowMs);
                    },
                }),
            });
        const input = notification(sender);
        slow.ms = 5_001;

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(
                () =>
                    connection.calls.length > 0 ||
                    h.logs.some(
                        (line) =>
                            line.includes('queue_database_unavailable') &&
                            line.includes('"error_code":"ECONNREFUSED"'),
                    ),
                'galat database tercatat atau pesan terkirim',
            );

            assert.equal(connection.calls.length, 0, 'tidak ada sendText');
            assert.equal((await rowOf(input.requestId)).state, 'attempted');
            assert.equal((await rowOf(input.requestId)).attempt, 1);

            slow.ms = 0;
            const row = await stateBecomes(input.requestId, 'queued', 5_000);

            assert.equal(row.attempt, 0);
            assert.equal(connection.calls.length, 0);

            clock.now = T0 + 5_001 + 1_000;
            await stateBecomes(input.requestId, 'accepted_by_client');

            assert.equal(checker.calls.length, 2);
            assert.equal(connection.calls.length, 1);
        } finally {
            await h.dispatcher.stop();
        }
    });

    void test('returnToQueue gagal terus lalu stop(): tidak dikirim, baris tetap attempted dan menjadi send_interrupted saat dimulai ulang', async () => {
        const { h, slow, sender, connection } = await setUpSlowClaim({
            store: (inner) => ({
                ...inner,
                returnToQueue: () =>
                    Promise.reject(
                        Object.assign(new DatabaseDownError(), {
                            code: 'ECONNREFUSED',
                        }),
                    ),
            }),
        });
        const input = notification(sender);
        slow.ms = 5_001;
        let second: Harness | null = null;

        try {
            await store.enqueue(input);
            h.dispatcher.wake();
            await until(
                () =>
                    connection.calls.length > 0 ||
                    h.logs.some((line) =>
                        line.includes('queue_database_unavailable'),
                    ),
                'galat database tercatat atau pesan terkirim',
            );
            await h.dispatcher.stop();

            assert.equal(connection.calls.length, 0);
            assert.equal((await rowOf(input.requestId)).state, 'attempted');

            const clock = { now: T0 + MINUTE };
            second = startDispatcher({
                clock,
                prepare: async () => {
                    await ensureSchema(pool);
                    await store.failInterrupted(clock.now);
                },
            });
            second.connections.set(sender, connection);
            const row = await stateBecomes(input.requestId, 'failed');
            await pause(50);

            assert.equal(row.error_code, 'send_interrupted');
            assert.equal(connection.calls.length, 0);
        } finally {
            await h.dispatcher.stop();
            await second?.dispatcher.stop();
        }
    });

    void test('database selalu lambat: tidak berputar, pesan yang sama tidak ditanyakan sebelum 1 dtk sesudah dikembalikan, dan tidak pernah dikirim', async () => {
        const { h, checker, clock, slow, sender, connection } =
            await setUpSlowClaim();
        const input = notification(sender);
        slow.ms = 5_001;

        try {
            await store.enqueue(input);
            h.dispatcher.wake();

            let returnedAt = T0 + 5_001;
            await afterSlowClaim(
                clock,
                returnedAt,
                input.requestId,
                'pengambilan 1 selesai',
            );
            await pause(60);

            assert.equal(checker.calls.length, 1, 'tidak berputar tanpa jeda');
            assert.equal(connection.calls.length, 0);

            for (let round = 2; round <= 4; round += 1) {
                const askAt = returnedAt + 1_000;
                clock.now = askAt - 1;
                await pause(60);

                assert.equal(
                    checker.calls.length,
                    round - 1,
                    `belum 1 dtk sesudah pengembalian ${String(round - 1)}`,
                );

                clock.now = askAt;
                returnedAt = askAt + 5_001;
                const row = await afterSlowClaim(
                    clock,
                    returnedAt,
                    input.requestId,
                    `pengambilan ${String(round)} selesai`,
                );

                assert.equal(checker.calls.length, round);
                assert.equal(checker.callTimes.at(-1), askAt);
                assert.equal(row.state, 'queued');
                assert.equal(row.attempt, 0);
                assert.equal(connection.calls.length, 0);
            }
        } finally {
            await h.dispatcher.stop();
        }
    });
});
