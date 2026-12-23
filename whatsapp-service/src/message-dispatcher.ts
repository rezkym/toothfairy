import { databaseErrorFields, errorClass } from './http-routes.ts';
import { maskPhone } from './mask-phone.ts';
import type { CheckOutcome, MessageChecker } from './message-check.ts';
import {
    checkRetryDelayMs,
    decideAfterFailure,
    isCheckAnswerExpired,
} from './message-policy.ts';
import type { AttemptErrorCode, FinalFailureState } from './message-policy.ts';
import { MessageNotAttemptedError } from './message-store.ts';
import type {
    ClaimedMessage,
    ExpiredMessage,
    FinalErrorCode,
    MessageState,
    MessageStore,
    NotificationToCheck,
} from './message-store.ts';
import type { Log, WhatsappConnection } from './whatsapp-connection.ts';

// Pengirim antrean: domains/12-whatsapp-service/spec.md §4.10–§4.13, §4.16, dan
// §4.20 (pertanyaan ke aplikasi tepat sebelum kirim pemberitahuan).
// Hasil kiriman yang tidak diketahui tidak pernah dikirim ulang (D-733); batas
// kirim OTP D-734.
const SEND_TIMEOUT_MS = 20_000;
const POLL_INTERVAL_MS = 1_000;
const STOP_WAIT_MS = 5_000;
const BASE_BACKOFF_MS = 1_000;
const MAX_BACKOFF_MS = 30_000;

export type SenderConnection = Pick<
    WhatsappConnection,
    'getState' | 'sendText'
>;

export type DispatcherDeps = {
    store: MessageStore;
    /** ensureSchema lalu failInterrupted; wajib berhasil sekali sebelum mengambil pesan. */
    prepare: () => Promise<void>;
    /** Pertanyaan message.check ke aplikasi; hanya untuk pemberitahuan, tidak pernah OTP. */
    checker: MessageChecker;
    /**
     * null = nomor itu tidak punya sesi (sesi cabang dihapus atau folder sesinya
     * hilang): pesan menunggunya ditutup failed session_deleted (D-743).
     */
    getConnection: (sender: string) => SenderConnection | null;
    nowMs: () => number;
    log: Log;
    sendTimeoutMs?: number;
    pollIntervalMs?: number;
};

export type MessageDispatcher = {
    start(): void;
    wake(): void;
    stop(): Promise<void>;
};

type Settled = { ok: true } | { ok: false; error: unknown };

type SendResult =
    | { timedOut: false; settled: Settled }
    | { timedOut: true; late: Promise<Settled> };

type LogState = MessageState | 'queued';

type CheckAnswer = { requestId: string; answeredAtMs: number };

// Sebab pesan dikembalikan ke antrean tanpa menambah percobaan (kode log).
type ReturnReason = 'disconnected' | 'answer_expired';

function backoffMs(failures: number): number {
    return Math.min(BASE_BACKOFF_MS * 2 ** failures, MAX_BACKOFF_MS);
}

function settle(run: () => Promise<void>): Promise<Settled> {
    return Promise.resolve()
        .then(run)
        .then(
            (): Settled => ({ ok: true }),
            (error: unknown): Settled => ({ ok: false, error }),
        );
}

export function createMessageDispatcher(
    deps: DispatcherDeps,
): MessageDispatcher {
    const {
        store,
        prepare,
        checker,
        getConnection,
        nowMs,
        log,
        sendTimeoutMs = SEND_TIMEOUT_MS,
        pollIntervalMs = POLL_INTERVAL_MS,
    } = deps;

    let started = false;
    let ready = false;
    // stopping: tidak mengambil pesan baru; halted: batas tunggu stop() habis,
    // tidak ada lagi yang ditulis ke database.
    let stopping = false;
    let halted = false;
    let ticking = false;
    let tickAgain = false;
    let pollTimer: NodeJS.Timeout | undefined;
    const busySenders = new Set<string>();
    // Nomor yang pertanyaannya sedang berjalan; terpisah dari busySenders agar
    // OTP nomor itu tidak menunggu jawaban aplikasi (D-964).
    const checkingSenders = new Set<string>();
    // Jawaban boleh yang belum dipakai: satu per nomor, berumur paling lama
    // CHECK_ANSWER_VALID_MS, dipakai sekali oleh pengambilan pesannya.
    const answers = new Map<string, CheckAnswer>();
    // Pesan yang tidak terjawab menunggu jeda tanya ulang; hilang saat mulai ulang.
    const retries = new Map<
        string,
        { failures: number; nextAskAtMs: number }
    >();
    const checkAbort = new AbortController();
    const running = new Set<Promise<void>>();
    const sleepers = new Set<{ timer: NodeJS.Timeout; resolve: () => void }>();
    const sendTimers = new Set<NodeJS.Timeout>();

    const sleep = (ms: number): Promise<void> => {
        if (stopping) {
            return Promise.resolve();
        }

        return new Promise((resolve) => {
            const entry = {
                timer: setTimeout(() => {
                    sleepers.delete(entry);
                    resolve();
                }, ms),
                resolve,
            };
            sleepers.add(entry);
        });
    };

    const wakeSleepers = (): void => {
        for (const entry of sleepers) {
            clearTimeout(entry.timer);
            entry.resolve();
        }

        sleepers.clear();
    };

    const logDatabaseError = (error: unknown): void => {
        // Pesan galat MySQL bisa memuat nilai kolom: hanya kelas dan kodenya.
        log('error', 'queue_database_unavailable', databaseErrorFields(error));
    };

    const logAttempt = (
        message: ExpiredMessage,
        state: LogState,
        errorCode: string | null,
    ): void => {
        log(
            state === 'accepted_by_client' ? 'info' : 'warn',
            'message_attempt',
            {
                request_id: message.requestId,
                sender: message.sender,
                kind: message.kind,
                phone: maskPhone(message.phone),
                attempt: message.attempt,
                state,
                error_code: errorCode,
            },
        );
    };

    /** Menulis hasil sampai berhasil (sender tertahan); false bila tidak ditulis. */
    const record = async (write: () => Promise<void>): Promise<boolean> => {
        for (let failures = 0; !halted; failures += 1) {
            try {
                await write();

                return true;
            } catch (error) {
                if (error instanceof MessageNotAttemptedError) {
                    log('error', 'message_state_conflict', {});

                    return false;
                }

                logDatabaseError(error);

                if (stopping) {
                    return false;
                }

                await sleep(backoffMs(failures));
            }
        }

        return false;
    };

    const recordAccepted = async (message: ClaimedMessage): Promise<void> => {
        if (
            await record(() => store.markAccepted(message.requestId, nowMs()))
        ) {
            logAttempt(message, 'accepted_by_client', null);
        }
    };

    const recordFinal = async (
        message: ClaimedMessage,
        state: FinalFailureState,
        errorCode: FinalErrorCode,
    ): Promise<void> => {
        const written = await record(() =>
            store.markFinal(message.requestId, state, errorCode, nowMs()),
        );

        if (written) {
            logAttempt(message, state, errorCode);
        }
    };

    const recordRetry = async (
        message: ClaimedMessage,
        scheduledAtMs: number,
        errorCode: AttemptErrorCode,
    ): Promise<void> => {
        const written = await record(() =>
            store.markRetry(message.requestId, scheduledAtMs, errorCode),
        );

        if (written) {
            logAttempt(message, 'queued', errorCode);
        }
    };

    const applyFailure = async (
        message: ClaimedMessage,
        errorCode: AttemptErrorCode,
    ): Promise<void> => {
        const decision = decideAfterFailure(
            message.kind,
            message.attempt,
            errorCode,
        );

        if (decision.action === 'final') {
            await recordFinal(message, decision.state, errorCode);

            return;
        }

        await recordRetry(message, nowMs() + decision.delayMs, errorCode);
    };

    // D-743 (keputusan user 17 Des 2026): pesan nomor yang sesinya sudah tidak
    // ada ditutup gagal dan tidak pindah ke nomor utama.
    const sessionGone = (sender: string): boolean =>
        getConnection(sender) === null;

    const closeWaiting = async (sender: string): Promise<void> => {
        let closed: ExpiredMessage[];

        try {
            closed = await store.failWaiting(sender, nowMs());
        } catch (error) {
            logDatabaseError(error);

            return;
        }

        for (const message of closed) {
            retries.delete(message.requestId);
            logAttempt(message, 'failed', 'session_deleted');
        }
    };

    const ignoreLateResult = (
        message: ClaimedMessage,
        late: Promise<Settled>,
    ): void => {
        void late.then((settled) => {
            if (settled.ok) {
                logAttempt(
                    message,
                    'accepted_by_client',
                    'late_result_ignored',
                );
            }
        });
    };

    const sendWithTimeout = async (
        connection: SenderConnection,
        message: ClaimedMessage,
    ): Promise<SendResult> => {
        const result = settle(() =>
            connection.sendText(message.phone, message.body),
        );
        const timeout = new Promise<'timeout'>((resolve) => {
            const timer = setTimeout(() => {
                resolve('timeout');
            }, sendTimeoutMs);
            sendTimers.add(timer);
            void result.then(() => {
                clearTimeout(timer);
                sendTimers.delete(timer);
            });
        });
        const first = await Promise.race([result, timeout]);

        return first === 'timeout'
            ? { timedOut: true, late: result }
            : { timedOut: false, settled: first };
    };

    /** Menunggu hasil kiriman lama sampai jam coba ulang (jam disuntik). */
    const waitForLateResult = async (
        late: Promise<Settled>,
        retryAtMs: number,
    ): Promise<Settled | 'expired' | 'stopping'> => {
        const holder: { settled: Settled | null } = { settled: null };
        void late.then((settled) => {
            holder.settled = settled;
        });

        while (holder.settled === null) {
            if (stopping) {
                return 'stopping';
            }

            if (nowMs() >= retryAtMs) {
                return 'expired';
            }

            await sleep(pollIntervalMs);
        }

        return holder.settled;
    };

    const handleTimeout = async (
        message: ClaimedMessage,
        late: Promise<Settled>,
    ): Promise<void> => {
        const decision = decideAfterFailure(
            message.kind,
            message.attempt,
            'send_timeout',
        );

        if (decision.action === 'final') {
            if (sessionGone(message.sender)) {
                await recordFinal(message, 'failed', 'session_deleted');
            } else {
                await recordFinal(message, decision.state, 'send_timeout');
            }

            ignoreLateResult(message, late);

            return;
        }

        // Baris tetap attempted dan nomor itu tertahan: kiriman lama bisa saja sampai.
        const retryAtMs = nowMs() + decision.delayMs;
        const outcome = await waitForLateResult(late, retryAtMs);

        if (outcome === 'stopping') {
            return;
        }

        if (outcome !== 'expired' && outcome.ok) {
            await recordAccepted(message);

            return;
        }

        if (sessionGone(message.sender)) {
            await recordFinal(message, 'failed', 'session_deleted');
        } else if (outcome === 'expired') {
            await recordFinal(message, 'failed', 'send_timeout');
        } else {
            await recordRetry(message, retryAtMs, 'send_failed');
        }

        if (outcome === 'expired') {
            ignoreLateResult(message, late);
        }
    };

    /** Mengembalikan pesan ke antrean tanpa menambah percobaan; true bila tertulis. */
    const returnToQueue = async (
        message: ClaimedMessage,
        reason: ReturnReason,
    ): Promise<boolean> => {
        const written = await record(() =>
            store.returnToQueue(message.requestId, nowMs()),
        );

        if (written) {
            logAttempt(message, 'queued', reason);
        }

        return written;
    };

    const deliver = async (
        connection: SenderConnection,
        message: ClaimedMessage,
    ): Promise<void> => {
        const result = await sendWithTimeout(connection, message);

        if (result.timedOut) {
            await handleTimeout(message, result.late);

            return;
        }

        if (result.settled.ok) {
            await recordAccepted(message);

            return;
        }

        log('warn', 'send_failed', {
            error_class: errorClass(result.settled.error),
        });

        if (sessionGone(message.sender)) {
            await recordFinal(message, 'failed', 'session_deleted');

            return;
        }

        // Sambungan putus di tengah kirim pemberitahuan: tidak dihitung percobaan.
        if (
            message.kind === 'notification' &&
            connection.getState() !== 'connected'
        ) {
            await returnToQueue(message, 'disconnected');

            return;
        }

        await applyFailure(message, 'send_failed');
    };

    /** Jawaban boleh yang masih berlaku untuk nomor itu; yang basi dibuang. */
    const validAnswer = (sender: string): CheckAnswer | null => {
        const answer = answers.get(sender);

        if (answer === undefined) {
            return null;
        }

        if (isCheckAnswerExpired(answer.answeredAtMs, nowMs())) {
            answers.delete(sender);

            return null;
        }

        return answer;
    };

    const logCheck = (
        sender: string,
        requestId: string,
        outcome: CheckOutcome,
        retryInMs: number | null,
    ): void => {
        // Tanpa nomor (lengkap maupun tersamar) dan tanpa isi pesan.
        const base = { sender, request_id: requestId, result: outcome.result };

        if (outcome.result === 'reject') {
            log('info', 'message_check', { ...base, reason: outcome.reason });
        } else if (outcome.result === 'send') {
            log('info', 'message_check', base);
        } else {
            log('warn', 'message_check', {
                ...base,
                ...('httpStatus' in outcome
                    ? { http_status: outcome.httpStatus }
                    : { error_class: outcome.errorClass }),
                retry_in_ms: retryInMs,
            });
        }
    };

    /** Jeda tanya ulang request_id yang belum waktunya ditanyakan lagi. */
    const waitingToAsk = (): string[] => {
        const now = nowMs();

        return [...retries]
            .filter(([, retry]) => retry.nextAskAtMs > now)
            .map(([requestId]) => requestId);
    };

    /** Hasilnya true bila ada jawaban yang mengubah antrean (boleh atau ditutup). */
    const askAboutNext = async (sender: string): Promise<boolean> => {
        let next: NotificationToCheck | null;

        try {
            next = await store.nextNotificationToCheck(
                sender,
                nowMs(),
                waitingToAsk(),
            );
        } catch (error) {
            logDatabaseError(error);

            return false;
        }

        if (next === null) {
            return false;
        }

        const outcome = await checker.check(
            next.requestId,
            next.phone,
            checkAbort.signal,
        );

        if (stopping) {
            return false;
        }

        if (outcome.result === 'send') {
            retries.delete(next.requestId);
            answers.set(sender, {
                requestId: next.requestId,
                answeredAtMs: nowMs(),
            });
            logCheck(sender, next.requestId, outcome, null);

            return true;
        }

        if (outcome.result === 'reject') {
            retries.delete(next.requestId);
            logCheck(sender, next.requestId, outcome, null);

            try {
                const closed = await store.closeUnsendable(
                    next.requestId,
                    outcome.reason,
                    nowMs(),
                );

                if (closed !== null) {
                    logAttempt(closed, 'failed', outcome.reason);
                }
            } catch (error) {
                logDatabaseError(error);

                return false;
            }

            return true;
        }

        const failures = (retries.get(next.requestId)?.failures ?? 0) + 1;
        const delayMs = checkRetryDelayMs(failures);
        retries.set(next.requestId, {
            failures,
            nextAskAtMs: nowMs() + delayMs,
        });
        logCheck(sender, next.requestId, outcome, delayMs);

        return false;
    };

    const launchCheck = (sender: string): void => {
        checkingSenders.add(sender);
        const run: Promise<void> = askAboutNext(sender)
            .catch((error: unknown) => {
                log('error', 'dispatch_failed', {
                    error_class: errorClass(error),
                });

                return false;
            })
            .then((changed) => {
                checkingSenders.delete(sender);
                running.delete(run);

                if (changed && !stopping) {
                    wake();
                }
            });
        running.add(run);
    };

    /** Pertanyaan hanya untuk nomor yang tersambung, tidak sedang mengirim, dan belum punya jawaban boleh. */
    const maybeAsk = (sender: string): void => {
        const connection = getConnection(sender);

        if (
            stopping ||
            checkingSenders.has(sender) ||
            busySenders.has(sender) ||
            connection === null ||
            connection.getState() !== 'connected' ||
            validAnswer(sender) !== null
        ) {
            return;
        }

        launchCheck(sender);
    };

    const processSender = async (sender: string): Promise<void> => {
        const connection = getConnection(sender);

        if (connection === null) {
            await closeWaiting(sender);

            return;
        }

        const state = connection.getState();
        // Jawaban yang dipakai mengambil disimpan sebelum await: umurnya diukur
        // lagi sesudah pesan didapat, bukan dari peta yang bisa berubah.
        const answer = validAnswer(sender);
        let message: ClaimedMessage | null;

        try {
            message = await store.claimNext(
                sender,
                state === 'connected',
                nowMs(),
                answer?.requestId ?? null,
                (expired) => {
                    logAttempt(expired, 'failed', 'otp_expired');
                },
            );
        } catch (error) {
            logDatabaseError(error);

            return;
        }

        if (message === null) {
            return;
        }

        // Jawaban boleh dipakai sekali, oleh pengambilan pesannya.
        if (
            answer?.requestId === message.requestId &&
            answers.get(sender) === answer
        ) {
            answers.delete(sender);
        }

        // Hanya OTP yang diambil saat tidak tersambung; dihitung satu percobaan gagal.
        if (state !== 'connected') {
            await applyFailure(
                message,
                state === 'needs_pairing' ? 'needs_pairing' : 'disconnected',
            );

            return;
        }

        // Pengambilan bisa tertahan: jawaban yang sudah lewat 5 dtk saat pesan
        // didapat tidak dipakai (domains/12-whatsapp-service/spec.md §4.20).
        // Tepat sesudah ini pesan diserahkan ke WhatsApp tanpa await lain.
        if (
            message.kind === 'notification' &&
            answer !== null &&
            isCheckAnswerExpired(answer.answeredAtMs, nowMs())
        ) {
            if (await returnToQueue(message, 'answer_expired')) {
                retries.set(message.requestId, {
                    failures: 1,
                    nextAskAtMs: nowMs() + checkRetryDelayMs(1),
                });
            }

            return;
        }

        await deliver(connection, message);
    };

    const launch = (sender: string): void => {
        busySenders.add(sender);
        const run = processSender(sender)
            .catch((error: unknown) => {
                log('error', 'dispatch_failed', {
                    error_class: errorClass(error),
                });
            })
            .finally(() => {
                busySenders.delete(sender);
                running.delete(run);
            });
        running.add(run);
    };

    const tick = async (): Promise<void> => {
        let senders: string[];

        try {
            senders = await store.sendersWithQueued();
        } catch (error) {
            logDatabaseError(error);

            return;
        }

        for (const sender of senders) {
            // Bertanya lebih dulu: launch() menandai nomor itu sibuk.
            maybeAsk(sender);

            if (!stopping && !busySenders.has(sender)) {
                launch(sender);
            }
        }
    };

    const runTick = async (): Promise<void> => {
        if (!ready || stopping) {
            return;
        }

        if (ticking) {
            tickAgain = true;

            return;
        }

        ticking = true;

        do {
            tickAgain = false;
            await tick();
        } while (tickAgain && !stopping);

        ticking = false;
    };

    const wake = (): void => {
        void runTick();
    };

    const schedulePoll = (): void => {
        if (stopping) {
            return;
        }

        pollTimer = setTimeout(() => {
            void runTick().finally(schedulePoll);
        }, pollIntervalMs);
    };

    const prepareUntilReady = async (): Promise<boolean> => {
        for (let failures = 0; !stopping; failures += 1) {
            try {
                await prepare();

                return true;
            } catch (error) {
                logDatabaseError(error);
                await sleep(backoffMs(failures));
            }
        }

        return false;
    };

    return {
        start: () => {
            if (started) {
                return;
            }

            started = true;
            void prepareUntilReady().then((prepared) => {
                if (prepared && !stopping) {
                    ready = true;
                    void runTick();
                    schedulePoll();
                }
            });
        },
        wake,
        stop: async () => {
            stopping = true;
            clearTimeout(pollTimer);
            // Pertanyaan yang berjalan dibatalkan; pesannya tetap queued.
            checkAbort.abort();
            wakeSleepers();

            let timer: NodeJS.Timeout | undefined;
            await Promise.race([
                Promise.all(running),
                new Promise<void>((resolve) => {
                    timer = setTimeout(resolve, STOP_WAIT_MS);
                }),
            ]);
            clearTimeout(timer);

            halted = true;

            for (const sendTimer of sendTimers) {
                clearTimeout(sendTimer);
            }

            sendTimers.clear();
        },
    };
}
