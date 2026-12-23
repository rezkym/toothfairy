import type {
    PoolConnection,
    ResultSetHeader,
    RowDataPacket,
} from 'mysql2/promise';

import type { DatabasePool } from './database.ts';
import { OTP_MAX_AGE_MS, SEND_GAP_MS } from './message-policy.ts';
import type {
    AttemptErrorCode,
    FinalFailureState,
    MessageKind,
    UnsendableReason,
} from './message-policy.ts';

// Antrean pesan di database service: domains/12-whatsapp-service/data.md (tabel,
// invarian, kunci sender_slots) dan spec.md §4.10–§4.13. Semua waktu dari
// pemanggil (nowMs) agar dapat diuji; NOW() MySQL tidak dipakai.
const PRIORITY_HIGH = 2;
const PRIORITY_PROMOTED = 1;
const PRIORITY_NORMAL = 0;

// Urutan giliran satu nomor, dipakai pengambilan pesan dan daftar antrean
// (D-746). promoted_at hanya terisi untuk peringkat dimajukan.
const TURN_ORDER = 'priority_rank DESC, promoted_at, scheduled_at, id';

// Setiap jalan menuju final mengosongkan isi dan membuat laporan jatuh tempo
// dalam pernyataan yang sama (D-747); nomor tujuan tetap tersimpan (D-744).
const CLOSE_MESSAGE = 'body = NULL, final_at = ?, report_due_at = ?';

function closedAt(nowMs: number): [Date, Date] {
    return [new Date(nowMs), new Date(nowMs)];
}

export type MessageState =
    | 'queued'
    | 'attempted'
    | 'accepted_by_client'
    | 'failed'
    | 'connection_disconnected';

export type FinalErrorCode =
    | AttemptErrorCode
    | UnsendableReason
    | 'otp_expired'
    | 'session_deleted';

/** Semua kode yang dapat tersimpan di kolom error_code. */
export type StoredErrorCode = FinalErrorCode | 'send_interrupted';

export type EnqueueInput = {
    requestId: string;
    sender: string;
    kind: MessageKind;
    phone: string;
    body: string;
    nowMs: number;
};

export type ClaimedMessage = {
    requestId: string;
    sender: string;
    kind: MessageKind;
    phone: string;
    body: string;
    attempt: number;
};

/** Pesan yang ditutup tanpa dikirim (otp_expired, session_deleted, tidak boleh dikirim); isinya sudah dikosongkan. */
export type ExpiredMessage = Omit<ClaimedMessage, 'body'>;

export type MessageStatus = {
    requestId: string;
    state: MessageState;
    attempt: number;
    errorCode: StoredErrorCode | null;
};

/** Pesan di antrean tanpa isinya; `phone` masih nomor lengkap. */
export type WaitingMessage = {
    requestId: string;
    kind: MessageKind;
    sender: string;
    phone: string;
    state: MessageState;
    attempt: number;
    scheduledAtMs: number;
};

/** Pesan final yang laporannya jatuh tempo (D-747, D-748); `phone` nomor lengkap. */
export type DueReport = MessageStatus & {
    kind: MessageKind;
    sender: string;
    phone: string;
    finalAtMs: number;
    /** Jumlah laporan yang sudah dicoba. */
    reportAttempts: number;
};

/** Pemberitahuan terdepan yang perlu ditanyakan ke aplikasi (domains/12-whatsapp-service/spec.md §4.20). */
export type NotificationToCheck = { requestId: string; phone: string };

export type PromoteResult =
    | { status: 'promoted'; scheduledAtMs: number }
    | { status: 'not_found' }
    | { status: 'not_waiting' };

export interface MessageStore {
    /** Jadwal pertama (ms UTC) untuk request_id ini; request_id lama tidak mengubah apa pun. */
    enqueue(input: EnqueueInput): Promise<number>;
    /** Jadwal di jawaban pertama; null = request_id belum pernah diterima. */
    findFirstSchedule(requestId: string): Promise<number | null>;
    statusOf(requestId: string): Promise<MessageStatus | null>;
    /** Pesan queued dan attempted satu nomor, urut giliran kirim. */
    listWaiting(sender: string, nowMs: number): Promise<WaitingMessage[]>;
    /** "Kirim sekarang" (D-746): hanya pesan queued, tetap lewat jeda nomor itu. */
    promote(requestId: string, nowMs: number): Promise<PromoteResult>;
    /**
     * Mengambil yang terdepan menurut urutan giliran di antara OTP dan
     * pemberitahuan ber-request_id `answeredRequestId` (yang sudah dijawab boleh
     * oleh aplikasi, domains/12-whatsapp-service/spec.md §4.20); `null` = tidak ada. Pemberitahuan lain tidak
     * pernah diambil. `onExpired` dipanggil per OTP yang ditutup otp_expired,
     * setelah tersimpan.
     */
    claimNext(
        sender: string,
        connected: boolean,
        nowMs: number,
        answeredRequestId: string | null,
        onExpired?: (message: ExpiredMessage) => void,
    ): Promise<ClaimedMessage | null>;
    /**
     * Pemberitahuan queued terdepan yang jadwal dan giliran nomornya sudah tiba,
     * tanpa `skipRequestIds`; dibaca tanpa kunci dan tidak mengubah apa pun.
     */
    nextNotificationToCheck(
        sender: string,
        nowMs: number,
        skipRequestIds: readonly string[],
    ): Promise<NotificationToCheck | null>;
    /**
     * Jawaban aplikasi "tidak boleh dikirim": menutup pesan yang masih queued
     * menjadi failed dengan kode alasan, tanpa mengubah attempt, jadwal, atau
     * giliran nomor itu; null bila pesan tidak ada atau sudah bukan queued.
     */
    closeUnsendable(
        requestId: string,
        reason: UnsendableReason,
        nowMs: number,
    ): Promise<ExpiredMessage | null>;
    markAccepted(requestId: string, nowMs: number): Promise<void>;
    markRetry(
        requestId: string,
        scheduledAtMs: number,
        errorCode: AttemptErrorCode,
    ): Promise<void>;
    markFinal(
        requestId: string,
        state: FinalFailureState,
        errorCode: FinalErrorCode,
        nowMs: number,
    ): Promise<void>;
    returnToQueue(requestId: string, nowMs: number): Promise<void>;
    failInterrupted(nowMs: number): Promise<number>;
    /**
     * Sesi nomor itu sudah tidak ada (D-743): semua pesan queued-nya ditutup
     * failed session_deleted dengan isi kosong; baris attempted tidak disentuh.
     */
    failWaiting(sender: string, nowMs: number): Promise<ExpiredMessage[]>;
    sendersWithQueued(): Promise<string[]>;
    /** Laporan jatuh tempo paling lama yang belum diterima aplikasi; null = tidak ada. */
    nextDueReport(nowMs: number): Promise<DueReport | null>;
    markReported(requestId: string, nowMs: number): Promise<void>;
    postponeReport(requestId: string, dueAtMs: number): Promise<void>;
}

/** Baris tidak (lagi) berstatus attempted: hasil kiriman tidak boleh ditulis. */
export class MessageNotAttemptedError extends Error {
    constructor() {
        super('message is not attempted');
        this.name = 'MessageNotAttemptedError';
    }
}

const DUPLICATE_ENTRY = 'ER_DUP_ENTRY';

function isDuplicateEntry(error: unknown): boolean {
    return (
        typeof error === 'object' &&
        error !== null &&
        'code' in error &&
        error.code === DUPLICATE_ENTRY
    );
}

async function inTransaction<T>(
    pool: DatabasePool,
    work: (connection: PoolConnection) => Promise<T>,
): Promise<T> {
    const connection = await pool.getConnection();
    let broken = false;

    try {
        // READ COMMITTED: tanpa gap lock, sehingga enqueue serentak dari nomor
        // berbeda tidak saling mengunci (domains/12-whatsapp-service/data.md §3).
        // Pernyataan ini hanya berlaku untuk transaksi berikutnya.
        await connection.query(
            'SET TRANSACTION ISOLATION LEVEL READ COMMITTED',
        );
        await connection.beginTransaction();
        const result = await work(connection);
        await connection.commit();

        return result;
    } catch (error) {
        // Sambungan yang gagal rollback tidak dikembalikan ke pool.
        await connection.rollback().catch(() => {
            broken = true;
        });
        throw error;
    } finally {
        if (broken) {
            connection.destroy();
        } else {
            connection.release();
        }
    }
}

/**
 * Mengunci baris sender_slots milik nomor itu (dibuat bila belum ada). Satu
 * pernyataan upsert langsung mengambil kunci eksklusif, seperti pola
 * 03-data-model.md §5; hasilnya next_send_at dalam ms.
 */
async function lockSenderSlot(
    connection: PoolConnection,
    sender: string,
    nowMs: number,
): Promise<number> {
    await connection.query(
        `INSERT INTO sender_slots (sender, next_send_at) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE sender = sender`,
        [sender, new Date(nowMs)],
    );
    const [rows] = await connection.query<RowDataPacket[]>(
        'SELECT next_send_at FROM sender_slots WHERE sender = ? FOR UPDATE',
        [sender],
    );

    const nextSendAt = rows[0]?.next_send_at as Date | undefined;

    if (nextSendAt === undefined) {
        throw new Error('sender slot missing after upsert');
    }

    return nextSendAt.getTime();
}

async function firstScheduleOf(
    connection: PoolConnection | DatabasePool,
    requestId: string,
): Promise<number | null> {
    const [rows] = await connection.query<RowDataPacket[]>(
        'SELECT first_scheduled_at FROM outbound_messages WHERE request_id = ?',
        [requestId],
    );
    const scheduled = rows[0]?.first_scheduled_at as Date | undefined;

    return scheduled === undefined ? null : scheduled.getTime();
}

async function lastWaitingSchedule(
    connection: PoolConnection,
    sender: string,
): Promise<number | null> {
    // Hanya pesan yang belum pernah dicoba: pesan yang menunggu coba ulang tidak
    // menunda pesan baru.
    const [rows] = await connection.query<RowDataPacket[]>(
        `SELECT MAX(scheduled_at) AS last_scheduled FROM outbound_messages
          WHERE sender = ? AND state = 'queued' AND attempt = 0`,
        [sender],
    );
    const last = rows[0]?.last_scheduled as Date | null | undefined;

    return last ? last.getTime() : null;
}

async function scheduleFor(
    connection: PoolConnection,
    input: EnqueueInput,
    nextSendAtMs: number,
): Promise<number> {
    const earliest = Math.max(input.nowMs, nextSendAtMs);

    if (input.kind === 'otp') {
        return earliest;
    }

    const last = await lastWaitingSchedule(connection, input.sender);

    return last === null ? earliest : Math.max(earliest, last + SEND_GAP_MS);
}

async function insertMessage(
    connection: PoolConnection,
    input: EnqueueInput,
    requestId: string,
    scheduledAtMs: number,
): Promise<void> {
    const scheduledAt = new Date(scheduledAtMs);

    await connection.query(
        `INSERT INTO outbound_messages
            (request_id, sender, kind, phone, body, priority_rank, state, attempt,
             first_scheduled_at, scheduled_at, created_at)
         VALUES (?, ?, ?, ?, ?, ?, 'queued', 0, ?, ?, ?)`,
        [
            requestId,
            input.sender,
            input.kind,
            input.phone,
            input.body,
            input.kind === 'otp' ? PRIORITY_HIGH : PRIORITY_NORMAL,
            scheduledAt,
            scheduledAt,
            new Date(input.nowMs),
        ],
    );
}

async function enqueueLocked(
    connection: PoolConnection,
    input: EnqueueInput,
    requestId: string,
): Promise<number> {
    const nextSendAtMs = await lockSenderSlot(
        connection,
        input.sender,
        input.nowMs,
    );
    const existing = await firstScheduleOf(connection, requestId);

    if (existing !== null) {
        return existing;
    }

    const scheduledAtMs = await scheduleFor(connection, input, nextSendAtMs);
    await insertMessage(connection, input, requestId, scheduledAtMs);

    return scheduledAtMs;
}

async function expireOldOtps(
    connection: PoolConnection,
    sender: string,
    nowMs: number,
): Promise<ExpiredMessage[]> {
    const [rows] = await connection.query<RowDataPacket[]>(
        `SELECT id, request_id, phone, attempt FROM outbound_messages
          WHERE sender = ? AND state = 'queued' AND kind = 'otp' AND created_at <= ?
          ORDER BY id FOR UPDATE`,
        [sender, new Date(nowMs - OTP_MAX_AGE_MS)],
    );

    if (rows.length === 0) {
        return [];
    }

    await connection.query(
        `UPDATE outbound_messages
            SET state = 'failed', error_code = 'otp_expired', ${CLOSE_MESSAGE}
          WHERE id IN (?)`,
        [...closedAt(nowMs), rows.map((row) => row.id as number)],
    );

    return rows.map((row) => ({
        requestId: row.request_id as string,
        sender,
        kind: 'otp',
        phone: row.phone as string,
        attempt: row.attempt as number,
    }));
}

async function pickNext(
    connection: PoolConnection,
    sender: string,
    connected: boolean,
    nowMs: number,
    answeredRequestId: string | null,
): Promise<RowDataPacket | null> {
    // Tidak tersambung: hanya OTP yang dihitung sebagai percobaan
    // (domains/12-whatsapp-service/spec.md §4.10, §4.11). Pemberitahuan hanya
    // yang dijawab boleh oleh aplikasi (domains/12-whatsapp-service/spec.md §4.20); request_id NULL tidak
    // cocok dengan baris mana pun.
    const kindFilter = connected ? '' : "AND kind = 'otp'";
    const [rows] = await connection.query<RowDataPacket[]>(
        `SELECT id, request_id, kind, phone, body, attempt FROM outbound_messages
          WHERE sender = ? AND state = 'queued' AND scheduled_at <= ?
            AND (kind = 'otp' OR request_id = ?) ${kindFilter}
          ORDER BY ${TURN_ORDER}
          LIMIT 1 FOR UPDATE`,
        [sender, new Date(nowMs), answeredRequestId],
    );

    return rows[0] ?? null;
}

async function closeUnsendableLocked(
    connection: PoolConnection,
    sender: string,
    requestId: string,
    reason: UnsendableReason,
    nowMs: number,
): Promise<ExpiredMessage | null> {
    // Hanya mengunci giliran nomor itu agar berurutan dengan claimNext; tidak menulisnya.
    await lockSenderSlot(connection, sender, nowMs);
    const [rows] = await connection.query<RowDataPacket[]>(
        `SELECT id, kind, phone, attempt FROM outbound_messages
          WHERE request_id = ? AND state = 'queued' FOR UPDATE`,
        [requestId],
    );
    const row = rows[0];

    if (row === undefined) {
        return null;
    }

    await connection.query(
        `UPDATE outbound_messages
            SET state = 'failed', error_code = ?, ${CLOSE_MESSAGE} WHERE id = ?`,
        [reason, ...closedAt(nowMs), row.id],
    );

    return {
        requestId,
        sender,
        kind: row.kind as MessageKind,
        phone: row.phone as string,
        attempt: row.attempt as number,
    };
}

async function nextNotificationToCheckOf(
    pool: DatabasePool,
    sender: string,
    nowMs: number,
    skipRequestIds: readonly string[],
): Promise<NotificationToCheck | null> {
    const [slots] = await pool.query<RowDataPacket[]>(
        'SELECT next_send_at FROM sender_slots WHERE sender = ?',
        [sender],
    );
    const nextSendAt = slots[0]?.next_send_at as Date | undefined;

    if (nextSendAt !== undefined && nowMs < nextSendAt.getTime()) {
        return null;
    }

    const skipFilter =
        skipRequestIds.length === 0 ? '' : 'AND request_id NOT IN (?)';
    const [rows] = await pool.query<RowDataPacket[]>(
        `SELECT request_id, phone FROM outbound_messages
          WHERE sender = ? AND state = 'queued' AND kind = 'notification'
            AND scheduled_at <= ? ${skipFilter}
          ORDER BY ${TURN_ORDER}
          LIMIT 1`,
        skipRequestIds.length === 0
            ? [sender, new Date(nowMs)]
            : [sender, new Date(nowMs), skipRequestIds],
    );
    const row = rows[0];

    return row === undefined
        ? null
        : { requestId: row.request_id as string, phone: row.phone as string };
}

async function failWaitingLocked(
    connection: PoolConnection,
    sender: string,
    nowMs: number,
): Promise<ExpiredMessage[]> {
    await lockSenderSlot(connection, sender, nowMs);
    const [rows] = await connection.query<RowDataPacket[]>(
        `SELECT id, request_id, kind, phone, attempt FROM outbound_messages
          WHERE sender = ? AND state = 'queued'
          ORDER BY id FOR UPDATE`,
        [sender],
    );

    if (rows.length === 0) {
        return [];
    }

    await connection.query(
        `UPDATE outbound_messages
            SET state = 'failed', error_code = 'session_deleted', ${CLOSE_MESSAGE}
          WHERE id IN (?)`,
        [...closedAt(nowMs), rows.map((row) => row.id as number)],
    );

    return rows.map((row) => ({
        requestId: row.request_id as string,
        sender,
        kind: row.kind as MessageKind,
        phone: row.phone as string,
        attempt: row.attempt as number,
    }));
}

async function promoteLocked(
    connection: PoolConnection,
    sender: string,
    requestId: string,
    nowMs: number,
): Promise<PromoteResult> {
    const nextSendAtMs = await lockSenderSlot(connection, sender, nowMs);
    const [rows] = await connection.query<RowDataPacket[]>(
        `SELECT id, priority_rank, promoted_at FROM outbound_messages
          WHERE request_id = ? AND state = 'queued' FOR UPDATE`,
        [requestId],
    );
    const row = rows[0];

    if (row === undefined) {
        return { status: 'not_waiting' };
    }

    const scheduledAtMs = Math.max(nowMs, nextSendAtMs);
    const isOtp = row.priority_rank === PRIORITY_HIGH;
    // Ditekan ulang: giliran pertama dipertahankan.
    const promotedAt = isOtp
        ? null
        : ((row.promoted_at as Date | null) ?? new Date(nowMs));

    await connection.query(
        `UPDATE outbound_messages
            SET priority_rank = ?, promoted_at = ?, scheduled_at = ? WHERE id = ?`,
        [
            isOtp ? PRIORITY_HIGH : PRIORITY_PROMOTED,
            promotedAt,
            new Date(scheduledAtMs),
            row.id,
        ],
    );

    return { status: 'promoted', scheduledAtMs };
}

async function nextTurnAt(
    pool: DatabasePool,
    sender: string,
    nowMs: number,
): Promise<number> {
    const [rows] = await pool.query<RowDataPacket[]>(
        'SELECT next_send_at FROM sender_slots WHERE sender = ?',
        [sender],
    );
    const nextSendAt = rows[0]?.next_send_at as Date | undefined;

    return Math.max(nowMs, nextSendAt?.getTime() ?? nowMs);
}

async function listWaitingOf(
    pool: DatabasePool,
    sender: string,
    nowMs: number,
): Promise<WaitingMessage[]> {
    const turnAt = new Date(await nextTurnAt(pool, sender, nowMs));
    // Yang sedang dikirim, lalu yang jadwalnya sudah tiba pada giliran
    // berikutnya menurut urutan ambil, lalu sisanya menurut jadwal.
    const [rows] = await pool.query<RowDataPacket[]>(
        `SELECT request_id, kind, phone, state, attempt, scheduled_at
           FROM outbound_messages
          WHERE sender = ? AND state IN ('queued', 'attempted')
          ORDER BY state = 'attempted' DESC,
                   CASE WHEN scheduled_at > ? THEN scheduled_at END,
                   ${TURN_ORDER}`,
        [sender, turnAt],
    );

    return rows.map((row) => ({
        requestId: row.request_id as string,
        kind: row.kind as MessageKind,
        sender,
        phone: row.phone as string,
        state: row.state as MessageState,
        attempt: row.attempt as number,
        scheduledAtMs: (row.scheduled_at as Date).getTime(),
    }));
}

async function nextDueReportOf(
    pool: DatabasePool,
    nowMs: number,
): Promise<DueReport | null> {
    const [rows] = await pool.query<RowDataPacket[]>(
        `SELECT request_id, kind, sender, phone, state, attempt, error_code,
                final_at, report_attempts
           FROM outbound_messages
          WHERE reported_at IS NULL AND report_due_at <= ?
          ORDER BY report_due_at, id LIMIT 1`,
        [new Date(nowMs)],
    );
    const row = rows[0];

    return row === undefined
        ? null
        : {
              requestId: row.request_id as string,
              kind: row.kind as MessageKind,
              sender: row.sender as string,
              phone: row.phone as string,
              state: row.state as MessageState,
              attempt: row.attempt as number,
              errorCode: row.error_code as StoredErrorCode | null,
              finalAtMs: (row.final_at as Date).getTime(),
              reportAttempts: row.report_attempts as number,
          };
}

type ClaimResult = {
    claimed: ClaimedMessage | null;
    expired: ExpiredMessage[];
};

async function claimLocked(
    connection: PoolConnection,
    sender: string,
    connected: boolean,
    nowMs: number,
    answeredRequestId: string | null,
): Promise<ClaimResult> {
    const nextSendAtMs = await lockSenderSlot(connection, sender, nowMs);

    if (nowMs < nextSendAtMs) {
        return { claimed: null, expired: [] };
    }

    const expired = await expireOldOtps(connection, sender, nowMs);
    const row = await pickNext(
        connection,
        sender,
        connected,
        nowMs,
        answeredRequestId,
    );

    if (row === null) {
        return { claimed: null, expired };
    }

    await connection.query(
        "UPDATE outbound_messages SET state = 'attempted', attempt = attempt + 1 WHERE id = ?",
        [row.id],
    );

    if (connected) {
        await connection.query(
            'UPDATE sender_slots SET next_send_at = ? WHERE sender = ?',
            [new Date(nowMs + SEND_GAP_MS), sender],
        );
    }

    return {
        claimed: {
            requestId: row.request_id as string,
            sender,
            kind: row.kind as MessageKind,
            phone: row.phone as string,
            body: row.body as string,
            attempt: (row.attempt as number) + 1,
        },
        expired,
    };
}

export function createMessageStore(pool: DatabasePool): MessageStore {
    /** Perubahan hasil hanya untuk baris attempted; tidak ada baris berubah = galat pemanggil. */
    const updateAttempted = async (
        requestId: string,
        assignments: string,
        values: unknown[],
    ): Promise<void> => {
        const [result] = await pool.query<ResultSetHeader>(
            `UPDATE outbound_messages SET ${assignments}
              WHERE request_id = ? AND state = 'attempted'`,
            [...values, requestId.toLowerCase()],
        );

        if (result.affectedRows !== 1) {
            throw new MessageNotAttemptedError();
        }
    };

    return {
        enqueue: async (input) => {
            const requestId = input.requestId.toLowerCase();

            try {
                return await inTransaction(pool, (connection) =>
                    enqueueLocked(connection, input, requestId),
                );
            } catch (error) {
                // request_id sama dari nomor lain: baris pertama yang menang.
                const existing = isDuplicateEntry(error)
                    ? await firstScheduleOf(pool, requestId)
                    : null;

                if (existing === null) {
                    throw error;
                }

                return existing;
            }
        },
        findFirstSchedule: (requestId) =>
            firstScheduleOf(pool, requestId.toLowerCase()),
        statusOf: async (requestId) => {
            const [rows] = await pool.query<RowDataPacket[]>(
                `SELECT request_id, state, attempt, error_code
                   FROM outbound_messages WHERE request_id = ?`,
                [requestId.toLowerCase()],
            );
            const row = rows[0];

            return row === undefined
                ? null
                : {
                      requestId: row.request_id as string,
                      state: row.state as MessageState,
                      attempt: row.attempt as number,
                      errorCode: row.error_code as StoredErrorCode | null,
                  };
        },
        listWaiting: (sender, nowMs) => listWaitingOf(pool, sender, nowMs),
        promote: async (requestId, nowMs) => {
            const id = requestId.toLowerCase();
            // sender tidak pernah berubah, jadi aman dibaca sebelum kuncinya diambil.
            const [rows] = await pool.query<RowDataPacket[]>(
                'SELECT sender FROM outbound_messages WHERE request_id = ?',
                [id],
            );
            const sender = rows[0]?.sender as string | undefined;

            return sender === undefined
                ? { status: 'not_found' }
                : inTransaction(pool, (connection) =>
                      promoteLocked(connection, sender, id, nowMs),
                  );
        },
        claimNext: async (
            sender,
            connected,
            nowMs,
            answeredRequestId,
            onExpired,
        ) => {
            const { claimed, expired } = await inTransaction(
                pool,
                (connection) =>
                    claimLocked(
                        connection,
                        sender,
                        connected,
                        nowMs,
                        answeredRequestId,
                    ),
            );

            for (const message of expired) {
                onExpired?.(message);
            }

            return claimed;
        },
        nextNotificationToCheck: (sender, nowMs, skipRequestIds) =>
            nextNotificationToCheckOf(pool, sender, nowMs, skipRequestIds),
        closeUnsendable: async (requestId, reason, nowMs) => {
            const id = requestId.toLowerCase();
            // sender tidak pernah berubah, jadi aman dibaca sebelum kuncinya diambil.
            const [rows] = await pool.query<RowDataPacket[]>(
                'SELECT sender FROM outbound_messages WHERE request_id = ?',
                [id],
            );
            const sender = rows[0]?.sender as string | undefined;

            return sender === undefined
                ? null
                : inTransaction(pool, (connection) =>
                      closeUnsendableLocked(
                          connection,
                          sender,
                          id,
                          reason,
                          nowMs,
                      ),
                  );
        },
        markAccepted: (requestId, nowMs) =>
            updateAttempted(
                requestId,
                `state = 'accepted_by_client', error_code = NULL, ${CLOSE_MESSAGE}`,
                closedAt(nowMs),
            ),
        markRetry: (requestId, scheduledAtMs, errorCode) =>
            updateAttempted(
                requestId,
                "state = 'queued', scheduled_at = ?, error_code = ?",
                [new Date(scheduledAtMs), errorCode],
            ),
        markFinal: (requestId, state, errorCode, nowMs) =>
            updateAttempted(
                requestId,
                `state = ?, error_code = ?, ${CLOSE_MESSAGE}`,
                [state, errorCode, ...closedAt(nowMs)],
            ),
        returnToQueue: (requestId, nowMs) =>
            updateAttempted(
                requestId,
                "state = 'queued', attempt = attempt - 1, scheduled_at = ?",
                [new Date(nowMs)],
            ),
        failInterrupted: async (nowMs) => {
            const [result] = await pool.query<ResultSetHeader>(
                `UPDATE outbound_messages
                    SET state = 'failed', error_code = 'send_interrupted', ${CLOSE_MESSAGE}
                  WHERE state = 'attempted'`,
                closedAt(nowMs),
            );

            return result.affectedRows;
        },
        failWaiting: (sender, nowMs) =>
            inTransaction(pool, (connection) =>
                failWaitingLocked(connection, sender, nowMs),
            ),
        sendersWithQueued: async () => {
            const [rows] = await pool.query<RowDataPacket[]>(
                "SELECT DISTINCT sender FROM outbound_messages WHERE state = 'queued'",
            );

            return rows.map((row) => row.sender as string);
        },
        nextDueReport: (nowMs) => nextDueReportOf(pool, nowMs),
        markReported: async (requestId, nowMs) => {
            await pool.query(
                `UPDATE outbound_messages
                    SET reported_at = ?, report_attempts = report_attempts + 1
                  WHERE request_id = ?`,
                [new Date(nowMs), requestId],
            );
        },
        postponeReport: async (requestId, dueAtMs) => {
            await pool.query(
                `UPDATE outbound_messages
                    SET report_due_at = ?, report_attempts = report_attempts + 1
                  WHERE request_id = ?`,
                [new Date(dueAtMs), requestId],
            );
        },
    };
}
