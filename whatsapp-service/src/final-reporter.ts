import { databaseErrorFields, errorClass } from './http-routes.ts';
import type { DueReport, MessageStore } from './message-store.ts';
import { createSignature } from './signature.ts';
import type { Log } from './whatsapp-connection.ts';

// Laporan message.final ke aplikasi: domains/12-whatsapp-service/spec.md §4.14.
// Kewajiban lapor tersimpan di database, jadi tahan restart (D-747).
const REQUEST_TIMEOUT_MS = 5_000;
const POLL_INTERVAL_MS = 1_000;
const BASE_RETRY_MS = 1_000;
const MAX_REPORT_RETRY_MS = 300_000;
const MAX_DATABASE_RETRY_MS = 30_000;

export type ReportStore = Pick<
    MessageStore,
    'nextDueReport' | 'markReported' | 'postponeReport'
>;

export type FinalReporterDeps = {
    store: ReportStore;
    /** ensureSchema; wajib berhasil sekali sebelum membaca laporan. */
    prepare: () => Promise<void>;
    url: string;
    secret: string;
    nowMs: () => number;
    log: Log;
    requestTimeoutMs?: number;
    pollIntervalMs?: number;
};

export type FinalReporter = {
    start(): void;
    stop(): Promise<void>;
};

type Delivery = {
    accepted: boolean;
    outcome: { http_status: number } | { error_class: string };
};

/** 1, 2, 4 dtk dan seterusnya sampai `maxMs`. */
function doublingDelayMs(previousFailures: number, maxMs: number): number {
    return Math.min(BASE_RETRY_MS * 2 ** previousFailures, maxMs);
}

function reportBody(report: DueReport): Buffer<ArrayBuffer> {
    return Buffer.from(
        JSON.stringify({
            event: 'message.final',
            request_id: report.requestId,
            kind: report.kind,
            sender: report.sender,
            phone: report.phone,
            state: report.state,
            attempts: report.attempt,
            error_code: report.errorCode,
            final_at: new Date(report.finalAtMs).toISOString(),
        }),
    );
}

export function createFinalReporter(deps: FinalReporterDeps): FinalReporter {
    const {
        store,
        prepare,
        url,
        secret,
        nowMs,
        log,
        requestTimeoutMs = REQUEST_TIMEOUT_MS,
        pollIntervalMs = POLL_INTERVAL_MS,
    } = deps;

    // Jalur dan query persis seperti dikirim fetch; fragmen tidak dikirim [D-751].
    const { pathname, search } = new URL(url);
    const signedRequest = { method: 'POST', path: `${pathname}${search}` };
    let started = false;
    let prepared = false;
    let stopping = false;
    let databaseFailures = 0;
    let pollTimer: NodeJS.Timeout | undefined;
    let running: Promise<void> = Promise.resolve();

    const deliver = async (report: DueReport): Promise<Delivery> => {
        const rawBody = reportBody(report);
        // Waktu tanda tangan baru tiap percobaan: yang lama kedaluwarsa 300 dtk.
        const timestamp = String(Math.floor(nowMs() / 1000));

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'content-type': 'application/json',
                    'x-timestamp': timestamp,
                    'x-signature': createSignature(
                        secret,
                        timestamp,
                        signedRequest,
                        rawBody,
                    ),
                },
                body: rawBody,
                redirect: 'manual',
                signal: AbortSignal.timeout(requestTimeoutMs),
            });
            // Isi jawaban tidak dibaca: bisa memuat nomor atau isi pesan.
            await response.body?.cancel();

            return {
                accepted: response.ok,
                outcome: { http_status: response.status },
            };
        } catch (error) {
            return {
                accepted: false,
                outcome: { error_class: errorClass(error) },
            };
        }
    };

    const send = async (report: DueReport): Promise<void> => {
        const { accepted, outcome } = await deliver(report);

        log(accepted ? 'info' : 'warn', 'final_report', {
            request_id: report.requestId,
            state: report.state,
            report_attempt: report.reportAttempts + 1,
            ...outcome,
        });

        if (accepted) {
            await store.markReported(report.requestId, nowMs());

            return;
        }

        await store.postponeReport(
            report.requestId,
            nowMs() +
                doublingDelayMs(report.reportAttempts, MAX_REPORT_RETRY_MS),
        );
    };

    const sendDueReports = async (): Promise<void> => {
        if (!prepared) {
            await prepare();
            prepared = true;
        }

        while (!stopping) {
            const report = await store.nextDueReport(nowMs());

            if (report === null) {
                return;
            }

            await send(report);
        }
    };

    /** Hasilnya jeda sampai pemeriksaan berikutnya. */
    const runOnce = async (): Promise<number> => {
        try {
            await sendDueReports();
            databaseFailures = 0;

            return pollIntervalMs;
        } catch (error) {
            // Pesan galat MySQL bisa memuat nilai kolom: hanya kelas dan kodenya.
            log(
                'error',
                'queue_database_unavailable',
                databaseErrorFields(error),
            );
            databaseFailures += 1;

            return doublingDelayMs(databaseFailures - 1, MAX_DATABASE_RETRY_MS);
        }
    };

    const run = (): void => {
        running = runOnce().then((delayMs) => {
            if (!stopping) {
                pollTimer = setTimeout(run, delayMs);
            }
        });
    };

    return {
        start: () => {
            if (!started) {
                started = true;
                run();
            }
        },
        stop: async () => {
            stopping = true;
            clearTimeout(pollTimer);
            // Paling lama satu batas waktu permintaan.
            await running;
        },
    };
}
