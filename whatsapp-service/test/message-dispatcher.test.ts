import assert from 'node:assert/strict';
import { randomInt, randomUUID } from 'node:crypto';
import { mkdirSync, mkdtempSync, rmSync } from 'node:fs';
import { basename, join } from 'node:path';
import { after, before, describe, test } from 'node:test';
import type { TestContext } from 'node:test';
import { fileURLToPath } from 'node:url';

import { ensureSchema } from '../src/database.ts';
import type { DatabasePool } from '../src/database.ts';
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

type Harness = {
    clock: { now: number };
    logs: string[];
    connections: Map<string, FakeConnection>;
    dispatcher: MessageDispatcher;
};

type HarnessOptions = {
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

function logsOf(h: Harness, requestId: string): Record<string, unknown>[] {
    return h.logs
        .map((line) => JSON.parse(line) as Record<string, unknown>)
        .filter((line) => line.request_id === requestId.toLowerCase());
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
