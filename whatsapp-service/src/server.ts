import { createServer as createHttpServer } from 'node:http';
import type { IncomingMessage, Server, ServerResponse } from 'node:http';
import { isIP } from 'node:net';
import { fileURLToPath } from 'node:url';

import QRCode from 'qrcode';

import { readCallbackConfig } from './callback-config.ts';
import {
    createDatabasePool,
    ensureSchema,
    readDatabaseConfig,
} from './database.ts';
import { createFinalReporter } from './final-reporter.ts';
import {
    errorClass,
    findRoute,
    parseJsonObject,
    PHONE_FORMAT,
    UUID_FORMAT,
} from './http-routes.ts';
import type { Route } from './http-routes.ts';
import { maskPhone } from './mask-phone.ts';
import { createMessageDispatcher } from './message-dispatcher.ts';
import { createMessageStore } from './message-store.ts';
import { createQueueRoutes } from './queue-routes.ts';
import { MAIN_SESSION } from './session-key.ts';
import { createSessionRoutes } from './session-routes.ts';
import { verifySignature } from './signature.ts';
import type { Log, WhatsappConnection } from './whatsapp-connection.ts';

// Kontrak endpoint: domains/12-whatsapp-service/backend.md §1 [DL-23]. Status HTTP, error_code (§7),
// batas dan perilaku idempotensi: D-196.
const DEFAULT_HOST = '127.0.0.1';
const DEFAULT_PORT = 3001;
// Alamat bind: IP (v4/v6) atau nama host; tanpa spasi, skema, atau port.
const HOSTNAME_FORMAT = /^[A-Za-z0-9.-]+$/;
const MAX_BODY_BYTES = 16 * 1024;
const IDEMPOTENCY_TTL_MS = 10 * 60 * 1000;
const SEND_TIMEOUT_MS = 20_000;
const REQUEST_TIMEOUT_MS = 10_000;

const SEND_OTP_PATH = '/internal/messages/send-otp';
const PAIRING_RESET_PATH = '/internal/pairing/reset';
const ROUTES: ReadonlyMap<string, 'GET' | 'POST'> = new Map([
    [SEND_OTP_PATH, 'POST'],
    ['/internal/health', 'GET'],
    ['/internal/pairing-qr', 'GET'],
    [PAIRING_RESET_PATH, 'POST'],
]);

type JsonBody = Record<string, string | boolean | null>;
type SendResponse = { status: number; body: JsonBody };

type IdempotencyEntry =
    | { kind: 'done'; expiresAtMs: number; response: SendResponse }
    | { kind: 'pending'; promise: Promise<SendResponse> };

export type ServerDeps = {
    secret: string;
    connection: WhatsappConnection;
    nowMs: () => number;
    log: Log;
    renderQr?: (qr: string) => Promise<string>;
    sendTimeoutMs?: number;
    /** Rute antrean dan sesi; jalur rute lama di atas tetap diperiksa lebih dulu. */
    routes?: readonly Route[];
};

export type Config =
    | { ok: true; secret: string; port: number; host: string }
    | {
          ok: false;
          errorCode: 'secret_missing' | 'port_invalid' | 'host_invalid';
      };

class SendTimeoutError extends Error {
    constructor() {
        super('send timeout');
        this.name = 'SendTimeoutError';
    }
}

export function renderQrDataUrl(qr: string): Promise<string> {
    return QRCode.toDataURL(qr, { margin: 2, width: 320 });
}

/** Konfigurasi dari environment; secret kosong = menolak start (06 Bagian D). */
export function readConfig(env: Record<string, string | undefined>): Config {
    const secret = env.WHATSAPP_SERVICE_SECRET ?? '';

    if (secret.trim() === '') {
        return { ok: false, errorCode: 'secret_missing' };
    }

    const rawPort = env.PORT ?? '';
    const port = rawPort === '' ? DEFAULT_PORT : Number(rawPort);

    if (
        rawPort !== '' &&
        (!/^\d+$/.test(rawPort) || port < 1 || port > 65535)
    ) {
        return { ok: false, errorCode: 'port_invalid' };
    }

    // D-394: kosong = bawaan 127.0.0.1; container staging memakai 0.0.0.0.
    const rawHost = env.HOST ?? '';

    if (
        rawHost !== '' &&
        isIP(rawHost) === 0 &&
        !HOSTNAME_FORMAT.test(rawHost)
    ) {
        return { ok: false, errorCode: 'host_invalid' };
    }

    return {
        ok: true,
        secret,
        port,
        host: rawHost === '' ? DEFAULT_HOST : rawHost,
    };
}

function writeJson(
    res: ServerResponse,
    status: number,
    body: unknown,
    headers: Record<string, string> = {},
): void {
    const payload = Buffer.from(JSON.stringify(body));

    res.writeHead(status, {
        'Content-Type': 'application/json; charset=utf-8',
        'Content-Length': payload.length,
        'Cache-Control': 'no-store',
        ...headers,
    });
    res.end(payload);
}

function readBody(req: IncomingMessage): Promise<Buffer | 'too_large'> {
    return new Promise((resolve, reject) => {
        const chunks: Buffer[] = [];
        let size = 0;
        let settled = false;

        req.on('data', (chunk: Buffer) => {
            if (settled) {
                return;
            }

            size += chunk.length;

            if (size > MAX_BODY_BYTES) {
                settled = true;
                resolve('too_large');

                return;
            }

            chunks.push(chunk);
        });
        req.on('end', () => {
            if (!settled) {
                settled = true;
                resolve(Buffer.concat(chunks));
            }
        });
        req.on('error', (error) => {
            if (!settled) {
                settled = true;
                reject(error);
            }
        });
    });
}

function singleHeader(req: IncomingMessage, name: string): string | undefined {
    const value = req.headers[name];

    return typeof value === 'string' ? value : undefined;
}

function withTimeout<T>(promise: Promise<T>, ms: number): Promise<T> {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => {
            reject(new SendTimeoutError());
        }, ms);

        promise.then(
            (value) => {
                clearTimeout(timer);
                resolve(value);
            },
            (error: unknown) => {
                clearTimeout(timer);
                reject(
                    error instanceof Error ? error : new Error('send failed'),
                );
            },
        );
    });
}

type ParsedSendOtp =
    | { ok: true; requestId: string; phone: string; message: string }
    | { ok: false; status: number; body: JsonBody };

function rejectSendOtp(
    status: number,
    errorCode: string,
    requestId?: string,
): ParsedSendOtp {
    return {
        ok: false,
        status,
        body: {
            ...(requestId === undefined ? {} : { request_id: requestId }),
            state: 'failed',
            error_code: errorCode,
        },
    };
}

function parseSendOtp(rawBody: Buffer): ParsedSendOtp {
    const parsed = parseJsonObject(rawBody);

    if (parsed === null) {
        return rejectSendOtp(400, 'invalid_json');
    }

    const requestId: unknown = Reflect.get(parsed, 'request_id');
    const phone: unknown = Reflect.get(parsed, 'phone');
    const message: unknown = Reflect.get(parsed, 'message');

    if (typeof requestId !== 'string' || !UUID_FORMAT.test(requestId)) {
        return rejectSendOtp(422, 'invalid_request_id');
    }

    if (typeof phone !== 'string' || !PHONE_FORMAT.test(phone)) {
        return rejectSendOtp(422, 'invalid_phone', requestId);
    }

    if (typeof message !== 'string' || message.trim() === '') {
        return rejectSendOtp(422, 'invalid_message', requestId);
    }

    return { ok: true, requestId, phone, message };
}

type RequestTarget = { path: string; legacy: boolean };

/** Hanya rute lama yang menyertakan `state` pada 413 dan 500 umum. */
function failureBody(target: RequestTarget, errorCode: string): unknown {
    return target.legacy
        ? { state: 'failed', error_code: errorCode }
        : { error_code: errorCode };
}

export function createRequestHandler(
    deps: ServerDeps,
): (req: IncomingMessage, res: ServerResponse) => void {
    const {
        secret,
        connection,
        nowMs,
        log,
        renderQr = renderQrDataUrl,
        sendTimeoutMs = SEND_TIMEOUT_MS,
        routes = [],
    } = deps;
    // Idempotensi in-memory (domains/12-whatsapp-service/spec.md §A. Keadaan sekarang (kode), butir 4.2): hanya sukses yang disimpan; kegagalan
    // melepas kunci karena percobaan ulang memakai request_id yang sama.
    const entries = new Map<string, IdempotencyEntry>();

    const attemptSend = async (
        requestId: string,
        phone: string,
        message: string,
    ): Promise<SendResponse> => {
        const state = connection.getState();
        let response: SendResponse;

        if (state !== 'connected') {
            response = {
                status: 503,
                body: {
                    request_id: requestId,
                    state: 'connection_disconnected',
                    error_code: state,
                },
            };
        } else {
            try {
                await withTimeout(
                    connection.sendText(phone, message),
                    sendTimeoutMs,
                );
                response = {
                    status: 200,
                    body: {
                        request_id: requestId,
                        state: 'accepted_by_client',
                    },
                };
            } catch (error) {
                const timedOut = error instanceof SendTimeoutError;

                log('error', 'send_failed', { error_class: errorClass(error) });
                response = {
                    status: timedOut ? 504 : 502,
                    body: {
                        request_id: requestId,
                        state: 'failed',
                        error_code: timedOut ? 'send_timeout' : 'send_failed',
                    },
                };
            }
        }

        log(response.status === 200 ? 'info' : 'warn', 'send_otp', {
            request_id: requestId,
            phone: maskPhone(phone),
            http_status: response.status,
            state: response.body.state ?? null,
            error_code: response.body.error_code ?? null,
        });

        return response;
    };

    const sendOnce = async (
        requestId: string,
        phone: string,
        message: string,
    ): Promise<SendResponse> => {
        const now = nowMs();

        for (const [key, entry] of entries) {
            if (entry.kind === 'done' && now >= entry.expiresAtMs) {
                entries.delete(key);
            }
        }

        const key = requestId.toLowerCase();
        const existing = entries.get(key);

        if (existing?.kind === 'done') {
            log('info', 'send_otp_replayed', { request_id: requestId });

            return existing.response;
        }

        if (existing?.kind === 'pending') {
            log('info', 'send_otp_shared', { request_id: requestId });

            return existing.promise;
        }

        const promise = attemptSend(requestId, phone, message);
        entries.set(key, { kind: 'pending', promise });

        const response = await promise;

        if (response.status === 200) {
            entries.set(key, {
                kind: 'done',
                expiresAtMs: nowMs() + IDEMPOTENCY_TTL_MS,
                response,
            });
        } else {
            entries.delete(key);
        }

        return response;
    };

    const handle = async (
        req: IncomingMessage,
        res: ServerResponse,
        target: RequestTarget,
    ): Promise<void> => {
        const url = req.url ?? '';
        const queryStart = url.indexOf('?');
        const path = queryStart === -1 ? url : url.slice(0, queryStart);
        const legacyMethod = ROUTES.get(path);
        const match =
            legacyMethod === undefined ? findRoute(routes, path) : null;
        const expectedMethod = legacyMethod ?? match?.route.method;

        if (expectedMethod === undefined) {
            writeJson(res, 404, { error_code: 'not_found' });

            return;
        }

        // Pola jalur, bukan nilai yang dikirim, yang masuk log.
        target.path = match?.route.pattern ?? path;
        target.legacy = match === null;

        if (req.method !== expectedMethod) {
            writeJson(
                res,
                405,
                { error_code: 'method_not_allowed' },
                { Allow: expectedMethod },
            );

            return;
        }

        const rawBody = await readBody(req);

        if (rawBody === 'too_large') {
            writeJson(res, 413, failureBody(target, 'payload_too_large'), {
                Connection: 'close',
            });
            res.once('finish', () => {
                req.destroy();
            });

            return;
        }

        const signed = verifySignature({
            secret,
            timestamp: singleHeader(req, 'x-timestamp'),
            signature: singleHeader(req, 'x-signature'),
            rawBody,
            nowSeconds: Math.floor(nowMs() / 1000),
            // Rute baru: metode dan jalur mentah seperti diterima [D-751].
            request: target.legacy
                ? null
                : { method: req.method ?? '', path: url },
        });

        if (!signed) {
            log('warn', 'signature_rejected', { path: target.path });
            writeJson(res, 401, { error_code: 'invalid_signature' });

            return;
        }

        if (match !== null) {
            const response = await match.route.handle({
                params: match.params,
                query: new URLSearchParams(
                    queryStart === -1 ? '' : url.slice(queryStart + 1),
                ),
                rawBody,
            });

            writeJson(res, response.status, response.body);

            return;
        }

        if (path === '/internal/health') {
            // OPS-02, D-241 butir 2: `account` = {phone, name} bila tersambung, selain itu null.
            writeJson(res, 200, {
                connection: connection.getState(),
                account: connection.getAccount(),
            });

            return;
        }

        if (path === '/internal/pairing-qr') {
            const qr = connection.getQr();

            writeJson(res, 200, {
                qr: qr === null ? null : await renderQr(qr),
            });

            return;
        }

        if (path === PAIRING_RESET_PATH) {
            // Reset pairing eksplisit Superadmin (D-202); body diabaikan (tetap ikut signature).
            const result = await connection.resetPairing();

            if (!result.ok) {
                writeJson(res, 500, { error_code: 'reset_failed' });

                return;
            }

            writeJson(res, 200, {
                connection: 'needs_pairing',
                device_unlinked: result.deviceUnlinked,
            });

            return;
        }

        const parsed = parseSendOtp(rawBody);

        if (!parsed.ok) {
            log('warn', 'send_otp_rejected', {
                error_code: parsed.body.error_code ?? null,
            });
            writeJson(res, parsed.status, parsed.body);

            return;
        }

        const response = await sendOnce(
            parsed.requestId,
            parsed.phone,
            parsed.message,
        );

        writeJson(res, response.status, response.body);
    };

    return (req, res) => {
        const startedAt = nowMs();
        const target: RequestTarget = { path: 'unknown', legacy: false };

        res.on('finish', () => {
            log('info', 'request', {
                method: req.method ?? '',
                path: target.path,
                status: res.statusCode,
                duration_ms: nowMs() - startedAt,
            });
        });

        handle(req, res, target).catch((error: unknown) => {
            log('error', 'request_failed', { error_class: errorClass(error) });

            if (!res.headersSent) {
                writeJson(res, 500, failureBody(target, 'internal_error'));
            }
        });
    };
}

export function createServer(deps: ServerDeps): Server {
    return createHttpServer(
        {
            requestTimeout: REQUEST_TIMEOUT_MS,
            headersTimeout: REQUEST_TIMEOUT_MS,
        },
        createRequestHandler(deps),
    );
}

const consoleLog: Log = (level, event, fields) => {
    const line = JSON.stringify({
        time: new Date().toISOString(),
        level,
        event,
        ...fields,
    });

    if (level === 'info') {
        console.log(line);
    } else {
        console.error(line);
    }
};

function rejectConfig(errorCode: string): void {
    consoleLog('error', 'config_invalid', { error_code: errorCode });
    process.exitCode = 1;
}

async function main(): Promise<void> {
    const config = readConfig(process.env);

    if (!config.ok) {
        rejectConfig(config.errorCode);

        return;
    }

    // D-740: tanpa konfigurasi database yang sah service menolak menyala.
    const databaseConfig = readDatabaseConfig(process.env);

    if (!databaseConfig.ok) {
        rejectConfig(databaseConfig.errorCode);

        return;
    }

    // Tanpa alamat laporan, hasil kiriman tidak pernah sampai ke aplikasi (D-747).
    const callbackConfig = readCallbackConfig(process.env);

    if (!callbackConfig.ok) {
        rejectConfig(callbackConfig.errorCode);

        return;
    }

    // File sesi dibuat hanya-pemilik (04-security-privacy.md §Secret).
    process.umask(0o077);

    // Baileys baru dimuat setelah konfigurasi lolos; test server tidak memuatnya.
    const { startWhatsappConnection } =
        await import('./whatsapp-connection.ts');
    const { createSessionRegistry } = await import('./session-registry.ts');
    // Banyak sesi: storage/auth/<kunci>/ (domains/12-whatsapp-service/spec.md §4.10).
    const registry = createSessionRegistry({
        rootDir: fileURLToPath(new URL('../storage/auth', import.meta.url)),
        log: consoleLog,
        startConnection: startWhatsappConnection,
    });

    // Sesi versi lama gagal dipindah (D-742): log session_migration_failed sudah
    // ditulis; tanpa koneksi, server HTTP, maupun dispatcher.
    if (!(await registry.start()).ok) {
        process.exitCode = 1;

        return;
    }

    // Rute lama memakai objek koneksi main yang sama, juga setelah reset dan hapus sesi.
    const connection = registry.get(MAIN_SESSION);

    if (connection === null) {
        throw new Error('main session missing after registry start');
    }

    // Pool tidak menyambung sampai dipakai: database mati tidak menahan server
    // HTTP dan jalur OTP lama; dispatcher mencoba menyambung lagi sendiri (D-740).
    const pool = createDatabasePool(databaseConfig.config);
    const store = createMessageStore(pool);
    const dispatcher = createMessageDispatcher({
        store,
        prepare: async () => {
            await ensureSchema(pool);
            await store.failInterrupted(Date.now());
        },
        // Daftar sesi sudah dimuat (registry.start di atas) sebelum dispatcher
        // menyala: pesan cabang yang sesinya tersimpan tidak ditutup (D-743).
        getConnection: (sender) => registry.get(sender),
        nowMs: () => Date.now(),
        log: consoleLog,
    });
    const reporter = createFinalReporter({
        store,
        prepare: () => ensureSchema(pool),
        url: callbackConfig.url,
        secret: config.secret,
        nowMs: () => Date.now(),
        log: consoleLog,
    });
    const server = createServer({
        secret: config.secret,
        connection,
        nowMs: () => Date.now(),
        log: consoleLog,
        routes: [
            ...createQueueRoutes({
                store,
                hasSession: (key) => registry.get(key) !== null,
                wake: () => {
                    dispatcher.wake();
                },
                nowMs: () => Date.now(),
                log: consoleLog,
            }),
            ...createSessionRoutes({
                registry,
                renderQr: renderQrDataUrl,
                log: consoleLog,
            }),
        ],
    });

    let stopping: Promise<void> | null = null;
    const stop = (): Promise<void> => {
        stopping ??= (async () => {
            server.close();
            server.closeIdleConnections();
            await Promise.all([dispatcher.stop(), reporter.stop()]);
            await registry.stop();

            try {
                await pool.end();
            } catch (error) {
                consoleLog('error', 'database_close_failed', {
                    error_class: errorClass(error),
                });
            }
        })();

        return stopping;
    };

    server.on('error', (error) => {
        consoleLog('error', 'server_failed', {
            error_class: errorClass(error),
        });
        process.exitCode = 1;
        void stop();
    });
    server.listen(config.port, config.host, () => {
        consoleLog('info', 'server_started', { port: config.port });
    });
    dispatcher.start();
    reporter.start();

    const shutdown = (signal: string): void => {
        consoleLog('info', 'shutdown', { signal });
        void stop().then(() => {
            process.exit(0);
        });
    };

    process.once('SIGINT', () => {
        shutdown('SIGINT');
    });
    process.once('SIGTERM', () => {
        shutdown('SIGTERM');
    });
}

if (import.meta.main) {
    try {
        await main();
    } catch (error) {
        consoleLog('error', 'startup_failed', {
            error_class: errorClass(error),
        });
        process.exitCode = 1;
    }
}
