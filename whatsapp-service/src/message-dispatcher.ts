import { databaseErrorFields } from './http-routes.ts';
import { maskPhone } from './mask-phone.ts';
import { decideAfterFailure } from './message-policy.ts';
import type { AttemptErrorCode, FinalFailureState } from './message-policy.ts';
import { MessageNotAttemptedError } from './message-store.ts';
import type {
    ClaimedMessage,
    ExpiredMessage,
    FinalErrorCode,
    MessageState,
    MessageStore,
} from './message-store.ts';
import type { Log, WhatsappConnection } from './whatsapp-connection.ts';

// Pengirim antrean: domains/12-whatsapp-service/spec.md §4.10–§4.13 dan §4.16.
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

function errorClass(error: unknown): string {
    return error instanceof Error ? error.name : 'unknown';
}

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
            const written = await record(() =>
                store.returnToQueue(message.requestId, nowMs()),
            );

            if (written) {
                logAttempt(message, 'queued', 'disconnected');
            }

            return;
        }

        await applyFailure(message, 'send_failed');
    };

    const processSender = async (sender: string): Promise<void> => {
        const connection = getConnection(sender);

        if (connection === null) {
            await closeWaiting(sender);

            return;
        }

        const state = connection.getState();
        let message: ClaimedMessage | null;

        try {
            message = await store.claimNext(
                sender,
                state === 'connected',
                nowMs(),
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

        // Hanya OTP yang diambil saat tidak tersambung; dihitung satu percobaan gagal.
        if (state !== 'connected') {
            await applyFailure(
                message,
                state === 'needs_pairing' ? 'needs_pairing' : 'disconnected',
            );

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
        wake: () => {
            void runTick();
        },
        stop: async () => {
            stopping = true;
            clearTimeout(pollTimer);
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
