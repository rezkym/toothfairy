import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { after, before, describe, test } from 'node:test';

import { ensureSchema } from '../src/database.ts';
import type { DatabasePool } from '../src/database.ts';
import {
    createMessageStore,
    MessageNotAttemptedError,
} from '../src/message-store.ts';
import type { EnqueueInput, MessageStore } from '../src/message-store.ts';
import { claimHead } from './support/claim-head.ts';
import {
    deleteRowsOfSenders,
    holdFailInterruptedLock,
    openTestPool,
    uniqueSenderPrefix,
} from './support/test-database.ts';

// Harapan dari domains/12-whatsapp-service/spec.md §4.10–§4.13, data.md (tabel
// outbound_messages dan sender_slots), D-731 (jeda 4 dtk), D-733 (send_interrupted),
// D-734 (OTP kedaluwarsa 5 menit). Semua waktu disuntik; tidak ada NOW().
// 18 Des 2026 09.00.00 WIB = 02.00.00 UTC.
const T0 = Date.UTC(2026, 11, 18, 2, 0, 0);
const SECOND = 1_000;
const MINUTE = 60 * SECOND;
const OTP_BODY = 'Kode pemulihan 482913. Jangan berikan kode ini.';
const NOTIFICATION_BODY = 'Jadwal Budi berubah ke 19 Des 2026 10.00.';

const prefix = uniqueSenderPrefix();
let senderCount = 0;

function newSender(): string {
    senderCount += 1;

    return `${prefix}-${senderCount}`;
}

const pool: DatabasePool = openTestPool();
const store: MessageStore = createMessageStore(pool);
let releaseLock: () => Promise<void> = () => Promise.resolve();

before(async () => {
    await ensureSchema(pool);
    // failInterrupted menyentuh semua baris attempted: berkas test yang memakainya
    // tidak boleh berjalan bersamaan (lihat test/support/test-database.ts).
    releaseLock = await holdFailInterruptedLock(pool);
});

after(async () => {
    await deleteRowsOfSenders(pool, prefix);
    await releaseLock();
    await pool.end();
});

function otp(
    sender: string,
    nowMs: number,
    overrides: Partial<EnqueueInput> = {},
): EnqueueInput {
    return {
        requestId: randomUUID(),
        sender,
        kind: 'otp',
        phone: '6281234567890',
        body: OTP_BODY,
        nowMs,
        ...overrides,
    };
}

function notification(
    sender: string,
    nowMs: number,
    overrides: Partial<EnqueueInput> = {},
): EnqueueInput {
    return {
        ...otp(sender, nowMs),
        kind: 'notification',
        phone: '6285711112222',
        body: NOTIFICATION_BODY,
        ...overrides,
    };
}

const CONCURRENT_ROUNDS = 20;

function failureCodes(results: PromiseSettledResult<unknown>[]): string[] {
    return results
        .filter((result) => result.status === 'rejected')
        .map((result) => String((result.reason as { code?: string }).code));
}

type Row = {
    request_id: string;
    sender: string;
    kind: string;
    phone: string;
    body: string | null;
    priority_rank: number;
    state: string;
    attempt: number;
    first_scheduled_at: Date;
    scheduled_at: Date;
    error_code: string | null;
    created_at: Date;
    final_at: Date | null;
    promoted_at: Date | null;
    reported_at: Date | null;
    report_attempts: number;
    report_due_at: Date | null;
};

async function rowsOf(requestId: string): Promise<Row[]> {
    const [rows] = await pool.query(
        'SELECT * FROM outbound_messages WHERE request_id = ?',
        [requestId.toLowerCase()],
    );

    return rows as Row[];
}

async function rowOf(requestId: string): Promise<Row> {
    const [row] = await rowsOf(requestId);

    assert.ok(row, `baris ${requestId} tidak ada`);

    return row;
}

void describe('OPS-03, domains/12-whatsapp-service/spec.md §4.13: idempotensi request_id', () => {
    void test('request_id sama dua kali, huruf besar/kecil, nomor dan isi berbeda: satu baris dan jawaban pertama', async () => {
        const sender = newSender();
        const first = notification(sender, T0);

        const answer = await store.enqueue(first);
        const again = await store.enqueue({
            ...first,
            requestId: first.requestId.toUpperCase(),
            phone: '6289999999999',
            body: 'isi lain',
            nowMs: T0 + MINUTE,
        });
        const rows = await rowsOf(first.requestId);

        assert.equal(answer, T0);
        assert.equal(again, T0);
        assert.equal(rows.length, 1);
        assert.equal(rows[0]?.request_id, first.requestId.toLowerCase());
        assert.equal(rows[0]?.phone, '6285711112222');
        assert.equal(rows[0]?.body, NOTIFICATION_BODY);
    });

    void test('request_id disimpan huruf kecil walau dikirim huruf besar', async () => {
        const input = otp(newSender(), T0, {
            requestId: randomUUID().toUpperCase(),
        });

        await store.enqueue(input);

        assert.equal(
            (await rowOf(input.requestId)).request_id,
            input.requestId.toLowerCase(),
        );
    });

    void test('dua enqueue bersamaan dengan request_id sama lewat dua sambungan: satu baris, jawaban sama', async () => {
        const otherPool = openTestPool();
        const otherStore = createMessageStore(otherPool);
        const input = notification(newSender(), T0);

        try {
            const [one, two] = await Promise.all([
                store.enqueue(input),
                otherStore.enqueue({ ...input, nowMs: T0 + SECOND }),
            ]);

            assert.equal(one, two);
            assert.equal((await rowsOf(input.requestId)).length, 1);
        } finally {
            await otherPool.end();
        }
    });

    void test('jawaban pertama tetap sama setelah coba ulang dan setelah final', async () => {
        const sender = newSender();
        const input = otp(sender, T0);

        await store.enqueue(input);
        await store.claimNext(sender, true, T0, null);
        await store.markRetry(input.requestId, T0 + 5 * SECOND, 'send_failed');

        assert.equal(await store.enqueue({ ...input, nowMs: T0 + SECOND }), T0);

        await store.claimNext(sender, true, T0 + 5 * SECOND, null);
        await store.markFinal(
            input.requestId,
            'failed',
            'send_timeout',
            T0 + 25 * SECOND,
        );

        assert.equal(
            await store.enqueue({ ...input, nowMs: T0 + 30 * SECOND }),
            T0,
        );
        assert.equal((await rowOf(input.requestId)).attempt, 2);
    });
});

void describe('D-731, domains/12-whatsapp-service/spec.md §4.12: jadwal antre per nomor', () => {
    void test('Contoh B: 30 pesan satu nomor cabang pada 09.00.00 dijadwalkan 09.00.00, 09.00.04, …, 09.01.56', async () => {
        const sender = newSender();
        const schedules: number[] = [];

        for (let index = 0; index < 30; index += 1) {
            schedules.push(await store.enqueue(notification(sender, T0)));
        }

        assert.deepEqual(
            schedules.map((ms) => (ms - T0) / SECOND),
            Array.from({ length: 30 }, (_value, index) => index * 4),
        );
        assert.equal(schedules.at(-1), T0 + MINUTE + 56 * SECOND);
    });

    void test('pesan yang menunggu coba ulang 5 menit tidak menunda jadwal pesan baru', async () => {
        const sender = newSender();
        const waiting = notification(sender, T0);

        await store.enqueue(waiting);
        await claimHead(store, sender, true, T0);
        await store.markRetry(
            waiting.requestId,
            T0 + 5 * MINUTE,
            'send_failed',
        );

        const fresh = await store.enqueue(notification(sender, T0 + SECOND));

        // Hanya jeda dari kiriman terakhir (09.00.00 + 4 dtk), bukan 09.05.04.
        assert.equal(fresh, T0 + 4 * SECOND);
    });

    void test('Contoh C: OTP di nomor utama dengan 10 pemberitahuan menunggu jalan di giliran berikutnya, tetap setelah jeda 4 dtk', async () => {
        const sender = newSender();
        const waiting: EnqueueInput[] = [];

        for (let index = 0; index < 10; index += 1) {
            const input = notification(sender, T0);
            waiting.push(input);
            await store.enqueue(input);
        }

        const sent = await claimHead(store, sender, true, T0);
        const code = otp(sender, T0 + SECOND);
        const scheduled = await store.enqueue(code);

        assert.equal(sent?.requestId, waiting[0]?.requestId);
        assert.equal(scheduled, T0 + 4 * SECOND);

        const next = await claimHead(store, sender, true, T0 + 4 * SECOND);

        assert.equal(next?.requestId, code.requestId.toLowerCase());
        assert.equal(next?.kind, 'otp');
    });

    void test('jeda 3.999 ms belum boleh mengambil, 4.000 ms boleh', async () => {
        const sender = newSender();
        const first = otp(sender, T0);
        const second = otp(sender, T0);

        await store.enqueue(first);
        await store.enqueue(second);
        await store.claimNext(sender, true, T0, null);

        assert.equal(
            await store.claimNext(sender, true, T0 + 3_999, null),
            null,
        );
        assert.equal(
            (await store.claimNext(sender, true, T0 + 4_000, null))?.requestId,
            second.requestId.toLowerCase(),
        );
    });
});

void describe('OPS-03, domains/12-whatsapp-service/data.md: ambil pesan berikutnya per nomor', () => {
    void test('hasil claimNext: attempted, attempt naik, isi dan nomor ikut', async () => {
        const sender = newSender();
        const input = otp(sender, T0);

        await store.enqueue(input);
        const claimed = await store.claimNext(sender, true, T0, null);
        const row = await rowOf(input.requestId);

        assert.deepEqual(claimed, {
            requestId: input.requestId.toLowerCase(),
            sender,
            kind: 'otp',
            phone: '6281234567890',
            body: OTP_BODY,
            attempt: 1,
        });
        assert.equal(row.state, 'attempted');
        assert.equal(row.attempt, 1);
    });

    void test('pesan yang jadwalnya belum tiba tidak diambil', async () => {
        const sender = newSender();
        const input = notification(sender, T0);

        await store.enqueue(input);
        await claimHead(store, sender, true, T0);
        await store.markRetry(input.requestId, T0 + MINUTE, 'send_failed');

        assert.equal(
            await claimHead(store, sender, true, T0 + MINUTE - 1),
            null,
        );
        assert.notEqual(
            await claimHead(store, sender, true, T0 + MINUTE),
            null,
        );
    });

    void test('dua claimNext bersamaan untuk satu nomor: hanya satu yang mendapat pesan', async () => {
        const otherPool = openTestPool();
        const otherStore = createMessageStore(otherPool);
        const sender = newSender();

        try {
            await store.enqueue(notification(sender, T0));
            const results = await Promise.all([
                claimHead(store, sender, true, T0),
                claimHead(otherStore, sender, true, T0),
            ]);

            assert.equal(results.filter((item) => item !== null).length, 1);
        } finally {
            await otherPool.end();
        }
    });

    void test('dua nomor tidak saling menunggu: nomor B tetap diambil saat baris nomor A terkunci', async () => {
        const senderA = newSender();
        const senderB = newSender();
        const input = notification(senderB, T0);

        await store.enqueue(notification(senderA, T0));
        await store.enqueue(input);

        const blocker = await pool.getConnection();

        try {
            await blocker.beginTransaction();
            await blocker.query(
                'SELECT next_send_at FROM sender_slots WHERE sender = ? FOR UPDATE',
                [senderA],
            );

            let timer: NodeJS.Timeout | undefined;
            const claimed = await Promise.race([
                claimHead(store, senderB, true, T0),
                new Promise<'menunggu'>((resolve) => {
                    timer = setTimeout(() => {
                        resolve('menunggu');
                    }, 3_000);
                }),
            ]);

            clearTimeout(timer);
            assert.notEqual(claimed, 'menunggu');
            assert.equal(
                claimed === 'menunggu' ? null : claimed?.requestId,
                input.requestId.toLowerCase(),
            );
        } finally {
            await blocker.rollback();
            blocker.release();
        }
    });

    void test('20 putaran enqueue serentak dari 4 nomor berbeda: semua berhasil dan satu baris per pesan', async () => {
        const senders = [newSender(), newSender(), newSender(), newSender()];
        const failures: string[] = [];

        for (let round = 0; round < CONCURRENT_ROUNDS; round += 1) {
            const results = await Promise.allSettled(
                senders.map((sender) =>
                    store.enqueue(notification(sender, T0)),
                ),
            );
            failures.push(...failureCodes(results));
        }

        const [rows] = await pool.query(
            'SELECT COUNT(*) AS total FROM outbound_messages WHERE sender IN (?)',
            [senders],
        );

        assert.deepEqual(failures, []);
        assert.equal(
            (rows as { total: number }[])[0]?.total,
            CONCURRENT_ROUNDS * senders.length,
        );
    });

    void test('20 putaran enqueue nomor B serentak dengan claimNext nomor A: semua berhasil dan tiap giliran mendapat pesan', async () => {
        const senderA = newSender();
        const senderB = newSender();
        const failures: string[] = [];
        let claimed = 0;

        for (let round = 0; round < CONCURRENT_ROUNDS; round += 1) {
            await store.enqueue(notification(senderA, T0));
        }

        for (let round = 0; round < CONCURRENT_ROUNDS; round += 1) {
            const [enqueued, claim] = await Promise.allSettled([
                store.enqueue(notification(senderB, T0)),
                claimHead(store, senderA, true, T0 + round * 4 * SECOND),
            ]);
            failures.push(...failureCodes([enqueued, claim]));

            if (claim.status === 'fulfilled' && claim.value !== null) {
                claimed += 1;
            }
        }

        assert.deepEqual(failures, []);
        assert.equal(claimed, CONCURRENT_ROUNDS);
    });

    void test('nomor tidak tersambung: pemberitahuan tidak diambil dan attempt tetap 0, OTP tetap diambil', async () => {
        const sender = newSender();
        const waiting = notification(sender, T0);
        const code = otp(sender, T0);

        await store.enqueue(waiting);
        const first = await claimHead(store, sender, false, T0);

        assert.equal(first, null);
        assert.equal((await rowOf(waiting.requestId)).attempt, 0);
        assert.equal((await rowOf(waiting.requestId)).state, 'queued');

        await store.enqueue(code);
        const claimed = await claimHead(store, sender, false, T0);

        assert.equal(claimed?.requestId, code.requestId.toLowerCase());
        assert.equal((await rowOf(waiting.requestId)).attempt, 0);
    });

    void test('ambil saat tidak tersambung tidak memajukan jeda nomor itu', async () => {
        const sender = newSender();
        const first = otp(sender, T0);
        const second = otp(sender, T0);

        await store.enqueue(first);
        await store.enqueue(second);
        await store.claimNext(sender, false, T0, null);

        assert.equal(
            (await store.claimNext(sender, false, T0, null))?.requestId,
            second.requestId.toLowerCase(),
        );
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.13: isi pesan dikosongkan', () => {
    void test('isi kosong setelah accepted_by_client', async () => {
        const sender = newSender();
        const input = otp(sender, T0);

        await store.enqueue(input);
        await store.claimNext(sender, true, T0, null);
        await store.markAccepted(input.requestId, T0 + SECOND);
        const row = await rowOf(input.requestId);

        assert.equal(row.state, 'accepted_by_client');
        assert.equal(row.body, null);
        assert.equal(row.final_at?.getTime(), T0 + SECOND);
    });

    void test('isi tetap ada selama menunggu coba ulang, kosong setelah gagal final', async () => {
        const sender = newSender();
        const input = notification(sender, T0);

        await store.enqueue(input);
        await claimHead(store, sender, true, T0);
        await store.markRetry(input.requestId, T0 + MINUTE, 'send_failed');
        const waiting = await rowOf(input.requestId);

        assert.equal(waiting.state, 'queued');
        assert.equal(waiting.body, NOTIFICATION_BODY);
        assert.equal(waiting.error_code, 'send_failed');
        assert.equal(waiting.scheduled_at.getTime(), T0 + MINUTE);
        assert.equal(waiting.first_scheduled_at.getTime(), T0);
        assert.equal(waiting.final_at, null);

        await claimHead(store, sender, true, T0 + MINUTE);
        await store.markFinal(
            input.requestId,
            'failed',
            'send_failed',
            T0 + 2 * MINUTE,
        );
        const final = await rowOf(input.requestId);

        assert.equal(final.state, 'failed');
        assert.equal(final.body, null);
        assert.equal(final.error_code, 'send_failed');
        assert.equal(final.final_at?.getTime(), T0 + 2 * MINUTE);
    });

    void test('D-734: OTP berumur 299.999 ms masih diambil, 300.000 ms ditutup otp_expired dengan isi kosong', async () => {
        const sender = newSender();
        const fresh = otp(sender, T0);
        const old = otp(sender, T0);

        await store.enqueue(fresh);
        assert.equal(
            (await store.claimNext(sender, false, T0 + 299_999, null))
                ?.requestId,
            fresh.requestId.toLowerCase(),
        );

        await store.enqueue(old);
        assert.equal(
            await store.claimNext(sender, false, T0 + 300_000, null),
            null,
        );

        const row = await rowOf(old.requestId);

        assert.equal(row.state, 'failed');
        assert.equal(row.error_code, 'otp_expired');
        assert.equal(row.body, null);
        assert.equal(row.final_at?.getTime(), T0 + 300_000);
    });
});

void describe('D-733: hasil kiriman yang tidak diketahui setelah service mati', () => {
    void test('failInterrupted menutup attempted menjadi failed send_interrupted dan membiarkan queued', async () => {
        const sender = newSender();
        const sent = notification(sender, T0);
        const waiting = notification(sender, T0);

        await store.enqueue(sent);
        await store.enqueue(waiting);
        await claimHead(store, sender, true, T0);

        const closed = await store.failInterrupted(T0 + 2 * MINUTE);
        const sentRow = await rowOf(sent.requestId);
        const waitingRow = await rowOf(waiting.requestId);

        assert.ok(closed >= 1);
        assert.equal(sentRow.state, 'failed');
        assert.equal(sentRow.error_code, 'send_interrupted');
        assert.equal(sentRow.body, null);
        assert.equal(sentRow.final_at?.getTime(), T0 + 2 * MINUTE);
        assert.equal(waitingRow.state, 'queued');
        assert.equal(waitingRow.body, NOTIFICATION_BODY);
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.10: kembali ke antrean', () => {
    void test('returnToQueue: attempt dikurangi satu, jadwal = sekarang, isi tetap', async () => {
        const sender = newSender();
        const input = notification(sender, T0);

        await store.enqueue(input);
        await claimHead(store, sender, true, T0);
        await store.returnToQueue(input.requestId, T0 + 3 * SECOND);
        const row = await rowOf(input.requestId);

        assert.equal(row.state, 'queued');
        assert.equal(row.attempt, 0);
        assert.equal(row.scheduled_at.getTime(), T0 + 3 * SECOND);
        assert.equal(row.body, NOTIFICATION_BODY);
    });
});

void describe('domains/12-whatsapp-service/data.md: penanda hasil hanya untuk baris attempted', () => {
    void test('menandai baris queued, final, atau tidak ada melempar galat dan tidak mengubah baris', async () => {
        const sender = newSender();
        const queued = notification(sender, T0);
        const finished = otp(sender, T0);

        await store.enqueue(finished);
        await claimHead(store, sender, true, T0);
        await store.markAccepted(finished.requestId, T0 + SECOND);
        await store.enqueue(queued);

        for (const requestId of [
            queued.requestId,
            finished.requestId,
            randomUUID(),
        ]) {
            await assert.rejects(
                () => store.markAccepted(requestId, T0),
                MessageNotAttemptedError,
            );
            await assert.rejects(
                () => store.markRetry(requestId, T0 + MINUTE, 'send_failed'),
                MessageNotAttemptedError,
            );
            await assert.rejects(
                () => store.markFinal(requestId, 'failed', 'send_failed', T0),
                MessageNotAttemptedError,
            );
            await assert.rejects(
                () => store.returnToQueue(requestId, T0),
                MessageNotAttemptedError,
            );
        }

        assert.equal((await rowOf(queued.requestId)).state, 'queued');
        assert.equal(
            (await rowOf(finished.requestId)).state,
            'accepted_by_client',
        );
    });
});

void describe('OPS-03: nomor yang punya pesan menunggu', () => {
    void test('sendersWithQueued memuat nomor dengan pesan queued saja', async () => {
        const waitingSender = newSender();
        const doneSender = newSender();
        const done = otp(doneSender, T0);

        await store.enqueue(notification(waitingSender, T0));
        await store.enqueue(done);
        await claimHead(store, doneSender, true, T0);
        await store.markAccepted(done.requestId, T0 + SECOND);

        const senders = await store.sendersWithQueued();

        assert.equal(senders.includes(waitingSender), true);
        assert.equal(senders.includes(doneSender), false);
    });
});

// D-743 (keputusan user 17 Des 2026): pesan menunggu milik nomor cabang yang
// sesinya dihapus ditutup gagal session_deleted dan tidak pindah ke nomor utama.
void describe('D-743, Contoh D: pesan menunggu ditutup saat sesi dihapus', () => {
    void test('failWaiting menutup semua queued nomor itu dengan isi kosong; attempted dan nomor lain tidak berubah', async () => {
        const sender = newSender();
        const other = newSender();
        const retrying = notification(sender, T0);
        const sending = notification(sender, T0);
        const third = notification(sender, T0);
        const fourth = otp(sender, T0 + SECOND);
        const elsewhere = notification(other, T0);

        for (const input of [retrying, sending, third, elsewhere]) {
            await store.enqueue(input);
        }

        // retrying menunggu coba ulang (attempt 1); OTP fourth sedang dikirim (attempted).
        await claimHead(store, sender, true, T0);
        await store.markRetry(retrying.requestId, T0 + MINUTE, 'send_failed');
        await store.enqueue(fourth);
        const claimed = await claimHead(store, sender, true, T0 + 4 * SECOND);

        assert.equal(claimed?.requestId, fourth.requestId.toLowerCase());

        const closedAt = T0 + 5 * SECOND;
        const closed = await store.failWaiting(sender, closedAt);

        assert.deepEqual(closed, [
            {
                requestId: retrying.requestId.toLowerCase(),
                sender,
                kind: 'notification',
                phone: '6285711112222',
                attempt: 1,
            },
            {
                requestId: sending.requestId.toLowerCase(),
                sender,
                kind: 'notification',
                phone: '6285711112222',
                attempt: 0,
            },
            {
                requestId: third.requestId.toLowerCase(),
                sender,
                kind: 'notification',
                phone: '6285711112222',
                attempt: 0,
            },
        ]);

        for (const input of [retrying, sending, third]) {
            const row = await rowOf(input.requestId);

            assert.equal(row.state, 'failed');
            assert.equal(row.error_code, 'session_deleted');
            assert.equal(row.body, null);
            assert.equal(row.final_at?.getTime(), closedAt);
        }

        const attempted = await rowOf(fourth.requestId);

        assert.equal(attempted.state, 'attempted');
        assert.equal(attempted.body, OTP_BODY);
        assert.equal(attempted.final_at, null);

        const untouched = await rowOf(elsewhere.requestId);

        assert.equal(untouched.state, 'queued');
        assert.equal(untouched.body, NOTIFICATION_BODY);
        assert.deepEqual(await store.failWaiting(sender, closedAt), []);
    });

    void test('failWaiting menunggu kunci sender_slots nomor itu', async () => {
        const sender = newSender();
        const input = notification(sender, T0);

        await store.enqueue(input);

        const blocker = await pool.getConnection();
        let settled = false;
        let pending: Promise<unknown> = Promise.resolve();

        try {
            await blocker.beginTransaction();
            await blocker.query(
                'SELECT next_send_at FROM sender_slots WHERE sender = ? FOR UPDATE',
                [sender],
            );

            pending = store.failWaiting(sender, T0 + SECOND).finally(() => {
                settled = true;
            });
            await new Promise((resolve) => setTimeout(resolve, 200));

            assert.equal(settled, false, 'menunggu kunci');
            assert.equal((await rowOf(input.requestId)).state, 'queued');
        } finally {
            await blocker.rollback();
            blocker.release();
        }

        await pending;
        assert.equal((await rowOf(input.requestId)).state, 'failed');
    });
});

// D-746: pesan yang dimajukan petugas mendahului pesan biasa nomor itu menurut
// urutan ditekan, tetap lewat jeda 4 dtk, dan tidak mendahului OTP.
void describe('D-746, Contoh C: kirim sekarang', () => {
    async function enqueueMany(
        sender: string,
        count: number,
    ): Promise<EnqueueInput[]> {
        const inputs: EnqueueInput[] = [];

        for (let index = 0; index < count; index += 1) {
            const input = notification(sender, T0);
            inputs.push(input);
            await store.enqueue(input);
        }

        return inputs;
    }

    function idOf(input: EnqueueInput | undefined): string {
        assert.ok(input);

        return input.requestId.toLowerCase();
    }

    void test('pesan ke-15 dari 20 dikirim pada giliran berikutnya, tetap setelah jeda 4 dtk; attempt tidak berubah', async () => {
        const sender = newSender();
        const inputs = await enqueueMany(sender, 20);
        await claimHead(store, sender, true, T0);
        const target = inputs[14];

        assert.deepEqual(await store.promote(idOf(target), T0 + SECOND), {
            status: 'promoted',
            scheduledAtMs: T0 + 4 * SECOND,
        });

        const row = await rowOf(idOf(target));

        assert.equal(row.priority_rank, 1);
        assert.equal(row.promoted_at?.getTime(), T0 + SECOND);
        assert.equal(row.attempt, 0);
        assert.equal(
            row.first_scheduled_at.getTime(),
            T0 + 14 * 4 * SECOND,
            'jawaban pertama tidak berubah',
        );
        assert.equal(await claimHead(store, sender, true, T0 + 3_999), null);
        assert.equal(
            (await claimHead(store, sender, true, T0 + 4_000))?.requestId,
            idOf(target),
        );
        assert.equal(
            (await claimHead(store, sender, true, T0 + 8_000))?.requestId,
            idOf(inputs[1]),
            'sesudahnya kembali ke urutan biasa',
        );
    });

    void test('pesan ke-15 ditekan lebih dulu lalu pesan ke-10: ke-15 terkirim lebih dulu, juga bila ditekan ulang', async () => {
        const sender = newSender();
        const inputs = await enqueueMany(sender, 20);
        await claimHead(store, sender, true, T0);

        await store.promote(idOf(inputs[14]), T0 + SECOND);
        await store.promote(idOf(inputs[9]), T0 + 2 * SECOND);
        await store.promote(idOf(inputs[14]), T0 + 3 * SECOND);

        assert.equal(
            (await rowOf(idOf(inputs[14]))).promoted_at?.getTime(),
            T0 + SECOND,
            'ditekan ulang tidak mengubah giliran',
        );
        assert.equal(
            (await claimHead(store, sender, true, T0 + 4 * SECOND))?.requestId,
            idOf(inputs[14]),
        );
        assert.equal(
            (await claimHead(store, sender, true, T0 + 8 * SECOND))?.requestId,
            idOf(inputs[9]),
        );
    });

    void test('OTP tetap mendahului pesan yang dimajukan; OTP yang dimajukan tetap peringkat 2', async () => {
        const sender = newSender();
        const [, second] = await enqueueMany(sender, 2);
        await claimHead(store, sender, true, T0);
        await store.promote(idOf(second), T0 + SECOND);
        const code = otp(sender, T0 + 2 * SECOND);
        await store.enqueue(code);
        await store.promote(code.requestId, T0 + 3 * SECOND);

        const row = await rowOf(code.requestId);

        assert.equal(row.priority_rank, 2);
        assert.equal(row.promoted_at, null);
        assert.equal(
            (await claimHead(store, sender, true, T0 + 4 * SECOND))?.requestId,
            code.requestId.toLowerCase(),
        );
        assert.equal(
            (await claimHead(store, sender, true, T0 + 8 * SECOND))?.requestId,
            idOf(second),
        );
    });

    void test('pesan yang menunggu coba ulang dimajukan ke sekarang tanpa mengubah attempt', async () => {
        const sender = newSender();
        const [input] = await enqueueMany(sender, 1);
        await claimHead(store, sender, true, T0);
        await store.markRetry(idOf(input), T0 + 5 * MINUTE, 'send_failed');

        assert.deepEqual(await store.promote(idOf(input), T0 + MINUTE), {
            status: 'promoted',
            scheduledAtMs: T0 + MINUTE,
        });
        assert.equal((await rowOf(idOf(input))).attempt, 1);
    });

    void test('pesan attempted, final, dan tidak dikenal tidak dimajukan', async () => {
        const sender = newSender();
        const [input] = await enqueueMany(sender, 1);
        await claimHead(store, sender, true, T0);

        assert.deepEqual(await store.promote(idOf(input), T0 + SECOND), {
            status: 'not_waiting',
        });
        await store.markAccepted(idOf(input), T0 + SECOND);
        assert.deepEqual(await store.promote(idOf(input), T0 + SECOND), {
            status: 'not_waiting',
        });
        assert.equal((await rowOf(idOf(input))).priority_rank, 0);
        assert.deepEqual(await store.promote(randomUUID(), T0), {
            status: 'not_found',
        });
    });

    void test('promote menunggu kunci sender_slots nomor itu', async () => {
        const sender = newSender();
        const [input] = await enqueueMany(sender, 1);
        const blocker = await pool.getConnection();
        let settled = false;
        let pending: Promise<unknown> = Promise.resolve();

        try {
            await blocker.beginTransaction();
            await blocker.query(
                'SELECT next_send_at FROM sender_slots WHERE sender = ? FOR UPDATE',
                [sender],
            );
            pending = store.promote(idOf(input), T0 + SECOND).finally(() => {
                settled = true;
            });
            await new Promise((resolve) => setTimeout(resolve, 200));

            assert.equal(settled, false, 'menunggu kunci');
        } finally {
            await blocker.rollback();
            blocker.release();
        }

        await pending;
        assert.equal((await rowOf(idOf(input))).priority_rank, 1);
    });
});

void describe('domains/12-whatsapp-service/backend.md §1: status dan daftar antrean', () => {
    void test('statusOf: state, attempt, error_code; null bila tidak dikenal', async () => {
        const sender = newSender();
        const input = notification(sender, T0);
        await store.enqueue(input);

        assert.deepEqual(await store.statusOf(input.requestId.toUpperCase()), {
            requestId: input.requestId.toLowerCase(),
            state: 'queued',
            attempt: 0,
            errorCode: null,
        });

        await claimHead(store, sender, true, T0);
        await store.markRetry(input.requestId, T0 + MINUTE, 'send_failed');

        assert.deepEqual(await store.statusOf(input.requestId), {
            requestId: input.requestId.toLowerCase(),
            state: 'queued',
            attempt: 1,
            errorCode: 'send_failed',
        });
        assert.equal(await store.statusOf(randomUUID()), null);
    });

    void test('gagal sekali lalu diterima: error_code kosong', async () => {
        const sender = newSender();
        const input = notification(sender, T0);
        await store.enqueue(input);
        await claimHead(store, sender, true, T0);
        await store.markRetry(input.requestId, T0 + MINUTE, 'send_failed');
        await claimHead(store, sender, true, T0 + MINUTE);
        await store.markAccepted(input.requestId, T0 + MINUTE + SECOND);

        assert.deepEqual(await store.statusOf(input.requestId), {
            requestId: input.requestId.toLowerCase(),
            state: 'accepted_by_client',
            attempt: 2,
            errorCode: null,
        });
    });

    void test('listWaiting sama dengan urutan ambil: attempted, dimajukan, biasa, lalu coba ulang yang belum tiba; nomor lain dan final tidak ikut', async () => {
        const sender = newSender();
        const retrying = otp(sender, T0);
        const sending = notification(sender, T0);
        const normal = notification(sender, T0);
        const promoted = notification(sender, T0);
        const done = otp(sender, T0);

        await store.enqueue(done);
        await claimHead(store, sender, true, T0);
        await store.markAccepted(done.requestId, T0);
        await store.enqueue(retrying);
        await claimHead(store, sender, true, T0 + 4 * SECOND);
        await store.markRetry(
            retrying.requestId,
            T0 + 30 * SECOND,
            'send_failed',
        );

        for (const input of [sending, normal, promoted]) {
            await store.enqueue({ ...input, nowMs: T0 });
        }

        await store.enqueue(notification(newSender(), T0));
        const claimed = await claimHead(store, sender, true, T0 + 8 * SECOND);
        assert.equal(claimed?.requestId, sending.requestId);
        await store.promote(promoted.requestId, T0 + 9 * SECOND);

        const nowMs = T0 + 12 * SECOND;
        const listed = await store.listWaiting(sender, nowMs);

        assert.deepEqual(
            listed.map((item) => [item.requestId, item.state]),
            [
                [sending.requestId, 'attempted'],
                [promoted.requestId, 'queued'],
                [normal.requestId, 'queued'],
                [retrying.requestId, 'queued'],
            ],
        );
        assert.deepEqual(listed[1], {
            requestId: promoted.requestId,
            kind: 'notification',
            sender,
            phone: '6285711112222',
            state: 'queued',
            attempt: 0,
            scheduledAtMs: T0 + 12 * SECOND,
        });

        // Pembanding: pengambilan nyata mengikuti daftar yang sama.
        const order: (string | undefined)[] = [];

        for (const seconds of [12, 16, 30]) {
            order.push(
                (await claimHead(store, sender, true, T0 + seconds * SECOND))
                    ?.requestId,
            );
        }

        assert.deepEqual(
            order,
            listed.slice(1).map((item) => item.requestId),
        );
    });

    void test('findFirstSchedule: jadwal jawaban pertama, atau null', async () => {
        const input = notification(newSender(), T0);

        assert.equal(await store.findFirstSchedule(input.requestId), null);
        await store.enqueue(input);
        assert.equal(
            await store.findFirstSchedule(input.requestId.toUpperCase()),
            T0,
        );
    });
});

// D-747: hasil akhir disimpan sebagai kewajiban lapor bersama perubahan statusnya.
void describe('D-747: tiap jalan menuju final membuat satu laporan jatuh tempo', () => {
    async function assertDue(
        input: EnqueueInput,
        finalAtMs: number,
    ): Promise<void> {
        const row = await rowOf(input.requestId);

        assert.equal(row.final_at?.getTime(), finalAtMs);
        assert.equal(row.report_due_at?.getTime(), finalAtMs);
        assert.equal(row.reported_at, null);
        assert.equal(row.report_attempts, 0);
        assert.equal(row.body, null);
        assert.equal(row.phone, input.phone, 'D-744: nomor tetap tersimpan');
    }

    void test('markAccepted, markFinal, failInterrupted, failWaiting, dan OTP kedaluwarsa', async () => {
        const accepted = otp(newSender(), T0);
        await store.enqueue(accepted);
        await claimHead(store, accepted.sender, true, T0);
        await store.markAccepted(accepted.requestId, T0 + SECOND);
        await assertDue(accepted, T0 + SECOND);

        const failed = otp(newSender(), T0);
        await store.enqueue(failed);
        await claimHead(store, failed.sender, true, T0);
        await store.markFinal(
            failed.requestId,
            'failed',
            'send_timeout',
            T0 + 2 * SECOND,
        );
        await assertDue(failed, T0 + 2 * SECOND);

        const interrupted = otp(newSender(), T0);
        await store.enqueue(interrupted);
        await claimHead(store, interrupted.sender, true, T0);
        await store.failInterrupted(T0 + 3 * SECOND);
        await assertDue(interrupted, T0 + 3 * SECOND);

        const waiting = notification(newSender(), T0);
        await store.enqueue(waiting);
        await store.failWaiting(waiting.sender, T0 + 4 * SECOND);
        await assertDue(waiting, T0 + 4 * SECOND);

        const expired = otp(newSender(), T0);
        await store.enqueue(expired);
        await claimHead(store, expired.sender, true, T0 + 5 * MINUTE);
        await assertDue(expired, T0 + 5 * MINUTE);
    });

    void test('pesan yang belum final tidak punya laporan', async () => {
        const input = notification(newSender(), T0);
        await store.enqueue(input);
        await claimHead(store, input.sender, true, T0);
        await store.markRetry(input.requestId, T0 + MINUTE, 'send_failed');

        assert.equal((await rowOf(input.requestId)).report_due_at, null);
    });
});

// G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20 dan domains/12-whatsapp-service/data.md §2 dan
// §3: pemberitahuan hanya diambil bila sudah dijawab boleh; pesan yang dijawab
// tidak boleh ditutup tanpa dikirim.
void describe('G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20: pengambilan hanya untuk pemberitahuan yang dijawab boleh', () => {
    void test('claimNext dengan null tidak mengambil pemberitahuan yang jadwalnya tiba, tetapi mengambil OTP nomor itu', async () => {
        const sender = newSender();
        const waiting = notification(sender, T0);
        const code = otp(sender, T0);

        await store.enqueue(waiting);
        await store.enqueue(code);
        const before = await rowOf(waiting.requestId);

        const claimed = await store.claimNext(sender, true, T0, null);
        const after = await rowOf(waiting.requestId);

        assert.equal(claimed?.requestId, code.requestId.toLowerCase());
        assert.equal(after.state, 'queued');
        assert.equal(after.attempt, 0);
        assert.equal(
            after.scheduled_at.getTime(),
            before.scheduled_at.getTime(),
        );
        assert.equal(
            await store.claimNext(sender, true, T0 + 4 * SECOND, null),
            null,
            'tanpa jawaban boleh pemberitahuan tidak pernah diambil',
        );
        assert.equal((await rowOf(waiting.requestId)).state, 'queued');
    });

    void test('claimNext dengan request_id pemberitahuan A mengambil A dan tidak mengambil B yang lebih dulu antre', async () => {
        const sender = newSender();
        const first = notification(sender, T0);
        const second = notification(sender, T0);

        await store.enqueue(first);
        await store.enqueue(second);

        const claimed = await store.claimNext(
            sender,
            true,
            T0 + 4 * SECOND,
            second.requestId,
        );

        assert.equal(claimed?.requestId, second.requestId.toLowerCase());
        assert.equal(claimed?.attempt, 1);
        assert.equal((await rowOf(first.requestId)).state, 'queued');
        assert.equal((await rowOf(first.requestId)).attempt, 0);
        assert.equal((await rowOf(second.requestId)).state, 'attempted');
    });

    void test('OTP yang jadwalnya tiba diambil lebih dulu daripada pemberitahuan yang dijawab boleh; pemberitahuan lain yang belum dijawab tidak pernah diambil walau di depan', async () => {
        const sender = newSender();
        const unanswered = notification(sender, T0);
        const answered = notification(sender, T0);
        const code = otp(sender, T0 + SECOND);

        await store.enqueue(unanswered);
        await store.enqueue(answered);
        await store.enqueue(code);

        assert.equal(
            (
                await store.claimNext(
                    sender,
                    true,
                    T0 + 5 * SECOND,
                    answered.requestId,
                )
            )?.requestId,
            code.requestId.toLowerCase(),
        );
        assert.equal(
            (
                await store.claimNext(
                    sender,
                    true,
                    T0 + 9 * SECOND,
                    answered.requestId,
                )
            )?.requestId,
            answered.requestId.toLowerCase(),
        );
        assert.equal(
            await store.claimNext(sender, true, T0 + 13 * SECOND, null),
            null,
        );
        assert.equal((await rowOf(unanswered.requestId)).state, 'queued');
        assert.equal((await rowOf(unanswered.requestId)).attempt, 0);
    });

    void test('jawaban boleh untuk pesan yang sudah bukan queued tidak mengambil apa pun', async () => {
        const sender = newSender();
        const input = notification(sender, T0);

        await store.enqueue(input);
        await store.claimNext(sender, true, T0, input.requestId);
        await store.markAccepted(input.requestId, T0 + SECOND);

        assert.equal(
            await store.claimNext(
                sender,
                true,
                T0 + 8 * SECOND,
                input.requestId,
            ),
            null,
        );
        assert.equal(
            (await rowOf(input.requestId)).state,
            'accepted_by_client',
        );
    });
});

void describe('G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20: nextNotificationToCheck membaca tanpa mengubah', () => {
    async function snapshot(sender: string): Promise<unknown> {
        const [rows] = await pool.query(
            'SELECT * FROM outbound_messages WHERE sender = ? ORDER BY id',
            [sender],
        );
        const [slots] = await pool.query(
            'SELECT * FROM sender_slots WHERE sender = ?',
            [sender],
        );

        return [rows, slots];
    }

    void test('pemberitahuan terdepan menurut urutan giliran: ke-15 lalu ke-10 dari 20 yang dimajukan "Kirim sekarang"', async () => {
        const sender = newSender();
        const inputs: EnqueueInput[] = [];

        for (let index = 0; index < 20; index += 1) {
            const input = notification(sender, T0);
            inputs.push(input);
            await store.enqueue(input);
        }

        await store.claimNext(sender, true, T0, inputs[0]?.requestId ?? null);
        await store.promote(inputs[14]?.requestId ?? '', T0 + SECOND);
        await store.promote(inputs[9]?.requestId ?? '', T0 + 2 * SECOND);

        assert.equal(
            (await store.nextNotificationToCheck(sender, T0 + 4 * SECOND, []))
                ?.requestId,
            inputs[14]?.requestId.toLowerCase(),
        );
        assert.equal(
            (
                await store.nextNotificationToCheck(sender, T0 + 4 * SECOND, [
                    inputs[14]?.requestId.toLowerCase() ?? '',
                ])
            )?.requestId,
            inputs[9]?.requestId.toLowerCase(),
            'yang dilewati tidak menahan yang berikutnya',
        );
        assert.equal(
            (
                await store.nextNotificationToCheck(sender, T0 + 4 * SECOND, [
                    inputs[14]?.requestId.toLowerCase() ?? '',
                    inputs[9]?.requestId.toLowerCase() ?? '',
                ])
            )?.requestId,
            inputs[1]?.requestId.toLowerCase(),
            'sesudahnya kembali ke urutan biasa',
        );
    });

    void test('memberi request_id dan nomor tujuan pemberitahuan terdepan, bukan OTP', async () => {
        const sender = newSender();
        const waiting = notification(sender, T0);

        await store.enqueue(otp(sender, T0));
        await store.enqueue(waiting);

        assert.deepEqual(
            await store.nextNotificationToCheck(sender, T0 + 4 * SECOND, []),
            {
                requestId: waiting.requestId.toLowerCase(),
                phone: '6285711112222',
            },
        );
    });

    void test('null sebelum next_send_at nomor itu, sebelum jadwal pesan tiba, dan bila semua yang tiba dilewati', async () => {
        const sender = newSender();
        const first = notification(sender, T0);
        const second = notification(sender, T0);

        await store.enqueue(first);
        await store.enqueue(second);
        await store.claimNext(sender, true, T0, first.requestId);

        // Giliran nomor baru tiba pada T0 + 4 dtk.
        assert.equal(
            await store.nextNotificationToCheck(sender, T0 + 3_999, []),
            null,
        );
        // Jadwal pesan kedua T0 + 4 dtk.
        assert.equal(
            (await store.nextNotificationToCheck(sender, T0 + 4_000, []))
                ?.requestId,
            second.requestId.toLowerCase(),
        );
        assert.equal(
            await store.nextNotificationToCheck(sender, T0 + 4_000, [
                second.requestId.toLowerCase(),
            ]),
            null,
        );

        const later = newSender();
        await store.enqueue(notification(later, T0 + 10 * SECOND));
        await store.enqueue(notification(later, T0 + 10 * SECOND));

        assert.equal(
            await store.nextNotificationToCheck(later, T0 + 9 * SECOND, []),
            null,
            'jadwal pesan belum tiba',
        );
    });

    void test('tidak mengubah baris atau giliran nomor itu', async () => {
        const sender = newSender();

        await store.enqueue(notification(sender, T0));
        await store.enqueue(otp(sender, T0 + SECOND));
        const before = await snapshot(sender);

        await store.nextNotificationToCheck(sender, T0 + 8 * SECOND, []);

        assert.deepEqual(await snapshot(sender), before);
    });

    void test('pemberitahuan yang menunggu coba ulang dan jadwalnya belum tiba tidak ditanyakan', async () => {
        const sender = newSender();
        const input = notification(sender, T0);

        await store.enqueue(input);
        await store.claimNext(sender, true, T0, input.requestId);
        await store.markRetry(input.requestId, T0 + MINUTE, 'send_failed');

        assert.equal(
            await store.nextNotificationToCheck(sender, T0 + MINUTE - 1, []),
            null,
        );
        assert.equal(
            (await store.nextNotificationToCheck(sender, T0 + MINUTE, []))
                ?.requestId,
            input.requestId.toLowerCase(),
        );
    });
});

void describe('G5-periksa-kirim, domains/12-whatsapp-service/data.md §2 dan §3: closeUnsendable', () => {
    for (const attempt of [0, 1]) {
        void test(`pesan queued dengan attempt ${String(attempt)}: failed dengan kode alasan, isi kosong, laporan jatuh tempo, attempt dan jadwal tidak berubah`, async () => {
            const sender = newSender();
            const input = notification(sender, T0);

            await store.enqueue(input);

            if (attempt === 1) {
                await store.claimNext(sender, true, T0, input.requestId);
                await store.markRetry(
                    input.requestId,
                    T0 + MINUTE,
                    'send_failed',
                );
            }

            const before = await rowOf(input.requestId);
            const [slotBefore] = (
                await pool.query(
                    'SELECT next_send_at FROM sender_slots WHERE sender = ?',
                    [sender],
                )
            )[0] as { next_send_at: Date }[];
            const closedAt = T0 + 2 * MINUTE;

            const closed = await store.closeUnsendable(
                input.requestId,
                'delay_changed',
                closedAt,
            );
            const row = await rowOf(input.requestId);
            const [slotAfter] = (
                await pool.query(
                    'SELECT next_send_at FROM sender_slots WHERE sender = ?',
                    [sender],
                )
            )[0] as { next_send_at: Date }[];

            assert.deepEqual(closed, {
                requestId: input.requestId.toLowerCase(),
                sender,
                kind: 'notification',
                phone: '6285711112222',
                attempt,
            });
            assert.equal(row.state, 'failed');
            assert.equal(row.error_code, 'delay_changed');
            assert.equal(row.body, null);
            assert.equal(row.attempt, attempt);
            assert.equal(row.final_at?.getTime(), closedAt);
            assert.equal(row.report_due_at?.getTime(), closedAt);
            assert.equal(row.reported_at, null);
            assert.equal(
                row.scheduled_at.getTime(),
                before.scheduled_at.getTime(),
            );
            assert.equal(
                slotAfter?.next_send_at.getTime(),
                slotBefore?.next_send_at.getTime(),
            );
            assert.deepEqual(await store.statusOf(input.requestId), {
                requestId: input.requestId.toLowerCase(),
                state: 'failed',
                attempt,
                errorCode: 'delay_changed',
            });
        });
    }

    void test('pesan attempted, accepted_by_client, failed, dan request_id tak dikenal tidak diubah dan hasilnya null', async () => {
        const sender = newSender();
        const attempted = notification(sender, T0);
        const accepted = notification(sender, T0);
        const failed = notification(sender, T0);

        for (const input of [attempted, accepted, failed]) {
            await store.enqueue(input);
        }

        await store.claimNext(sender, true, T0, attempted.requestId);
        await store.claimNext(
            sender,
            true,
            T0 + 4 * SECOND,
            accepted.requestId,
        );
        await store.markAccepted(accepted.requestId, T0 + 5 * SECOND);
        await store.claimNext(sender, true, T0 + 8 * SECOND, failed.requestId);
        await store.markFinal(
            failed.requestId,
            'failed',
            'send_failed',
            T0 + 9 * SECOND,
        );

        for (const input of [attempted, accepted, failed]) {
            const before = await rowOf(input.requestId);

            assert.equal(
                await store.closeUnsendable(
                    input.requestId,
                    'superseded',
                    T0 + MINUTE,
                ),
                null,
            );
            assert.deepEqual(await rowOf(input.requestId), before);
        }

        assert.equal(
            await store.closeUnsendable(
                randomUUID(),
                'superseded',
                T0 + MINUTE,
            ),
            null,
        );
    });

    void test('closeUnsendable menunggu kunci sender_slots nomor itu', async () => {
        const sender = newSender();
        const input = notification(sender, T0);

        await store.enqueue(input);

        const blocker = await pool.getConnection();
        let settled = false;
        let pending: Promise<unknown> = Promise.resolve();

        try {
            await blocker.beginTransaction();
            await blocker.query(
                'SELECT next_send_at FROM sender_slots WHERE sender = ? FOR UPDATE',
                [sender],
            );

            pending = store
                .closeUnsendable(
                    input.requestId,
                    'recipient_changed',
                    T0 + SECOND,
                )
                .finally(() => {
                    settled = true;
                });
            await new Promise((resolve) => setTimeout(resolve, 200));

            assert.equal(settled, false, 'menunggu kunci');
            assert.equal((await rowOf(input.requestId)).state, 'queued');
        } finally {
            await blocker.rollback();
            blocker.release();
        }

        await pending;
        assert.equal(
            (await rowOf(input.requestId)).error_code,
            'recipient_changed',
        );
    });

    void test('closeUnsendable dan claimNext serentak untuk nomor yang sama berurutan lewat kunci: pesan diambil atau ditutup, tidak keduanya', async () => {
        for (let round = 0; round < 5; round += 1) {
            const sender = newSender();
            const input = notification(sender, T0);

            await store.enqueue(input);

            const [claimed, closed] = await Promise.all([
                store.claimNext(sender, true, T0, input.requestId),
                store.closeUnsendable(input.requestId, 'superseded', T0),
            ]);
            const row = await rowOf(input.requestId);

            assert.equal(
                (claimed === null) !== (closed === null),
                true,
                'tepat satu yang berhasil',
            );
            assert.equal(row.state, claimed === null ? 'failed' : 'attempted');
        }
    });
});
